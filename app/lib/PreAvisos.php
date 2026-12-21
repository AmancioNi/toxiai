<?php
declare(strict_types=1);

/* Pré-aviso: a central avisa a unidade de destino antes de a pessoa chegar. */
final class PreAvisos
{
    public const STATUS = [
        'enviado'  => 'Aguardando a unidade',
        'ciente'   => 'Soro confirmado, aguardando o paciente',
        'sem_soro' => 'Unidade sem condição de receber',
    ];

    public static function enviar(array $o, int $unidadeId, array $u): ?string
    {
        $un = Unidades::buscar($unidadeId);
        if (!$un) return 'Unidade não encontrada.';
        if (!$un['ficticia']) return 'Hospitais reais não recebem pré-aviso deste protótipo. Use uma unidade de demonstração.';
        $pdo = db();
        $st = $pdo->prepare("SELECT COUNT(*) FROM pre_avisos WHERE ocorrencia_id = ? AND unidade_id = ? AND status <> 'sem_soro'");
        $st->execute([$o['id'], $unidadeId]);
        if ((int)$st->fetchColumn() > 0) return 'Essa unidade já recebeu o pré-aviso deste caso.';
        $pdo->prepare('INSERT INTO pre_avisos (ocorrencia_id, unidade_id, status, resumo, enviado_por, criado_em) VALUES (?,?,?,?,?,?)')
            ->execute([$o['id'], $unidadeId, 'enviado', Ocorrencias::resumo($o), $u['id'], agora()]);
        $pdo->prepare('UPDATE ocorrencias SET unidade_destino_id = ? WHERE id = ?')->execute([$unidadeId, $o['id']]);
        Ocorrencias::evento((int)$o['id'], 'pre_aviso', 'Pré-aviso enviado para ' . $un['nome'] . '.', false, (int)$u['id']);
        Auditoria::registrar((int)$u['id'], 'pre_aviso', $o['protocolo'], $un['nome']);
        return null;
    }

    /** Soros de referência do animal que a unidade tem em estoque agora: [['soro' => nome, 'ampolas' => n]]. */
    public static function sorosDaUnidade(int $unidadeId, string $grupo): array
    {
        $est = Unidades::estoque()[$unidadeId] ?? [];
        $r = [];
        foreach (Catalogo::sorosDoGrupo($grupo) as $s) {
            $r[] = ['codigo' => $s, 'soro' => Catalogo::SOROS[$s] ?? $s, 'ampolas' => (int)($est[$s]['ampolas'] ?? 0)];
        }
        return $r;
    }

    /** Nomes dos soros confirmados (em estoque) para a mensagem à pessoa. */
    public static function sorosConfirmados(int $unidadeId, string $grupo): array
    {
        return array_values(array_map(fn($x) => $x['soro'], array_filter(self::sorosDaUnidade($unidadeId, $grupo), fn($x) => $x['ampolas'] > 0)));
    }

    public static function daOcorrencia(int $ocorrenciaId): array
    {
        $st = db()->prepare('SELECT p.*, u.nome AS unidade_nome, u.telefone AS unidade_tel, r.nome AS respondido_nome
                             FROM pre_avisos p JOIN unidades u ON u.id = p.unidade_id LEFT JOIN usuarios r ON r.id = p.respondido_por
                             WHERE p.ocorrencia_id = ? ORDER BY p.id');
        $st->execute([$ocorrenciaId]);
        return $st->fetchAll();
    }

    public static function daUnidade(int $unidadeId, bool $soPendentes = false): array
    {
        $st = db()->prepare('SELECT p.*, o.protocolo, o.animal_grupo, o.status AS oc_status FROM pre_avisos p
                             JOIN ocorrencias o ON o.id = p.ocorrencia_id
                             WHERE p.unidade_id = ?' . ($soPendentes ? " AND p.status = 'enviado'" : '') . ' ORDER BY p.id DESC LIMIT 100');
        $st->execute([$unidadeId]);
        return $st->fetchAll();
    }

    public static function responder(int $id, string $status, string $resposta, array $u): ?string
    {
        if (!in_array($status, ['ciente', 'sem_soro'], true)) return 'Resposta inválida.';
        $st = db()->prepare('SELECT p.*, o.protocolo, o.animal_grupo FROM pre_avisos p JOIN ocorrencias o ON o.id = p.ocorrencia_id WHERE p.id = ?');
        $st->execute([$id]);
        $p = $st->fetch();
        if (!$p) return 'Pré-aviso não encontrado.';
        if ($u['perfil'] === 'hospital' && (int)$u['unidade_id'] !== (int)$p['unidade_id']) return 'Este pré-aviso é de outra unidade.';
        db()->prepare('UPDATE pre_avisos SET status = ?, resposta = ?, respondido_em = ?, respondido_por = ? WHERE id = ?')
            ->execute([$status, texto_limpo($resposta, 300) ?: null, agora(), $u['id'], $id]);
        $un = Unidades::buscar((int)$p['unidade_id']);
        if ($status === 'ciente') {
            $soros = self::sorosConfirmados((int)$p['unidade_id'], (string)$p['animal_grupo']);
            $qual = $soros ? 'o soro ' . implode(' ou ', $soros) : 'o soro para este caso';
            Ocorrencias::evento((int)$p['ocorrencia_id'], 'pre_aviso', $un['nome'] . ' confirmou que tem ' . $qual . ' e aguarda o paciente.' . ($resposta ? ' Obs.: ' . $resposta : ''), false, (int)$u['id']);
            Ocorrencias::evento((int)$p['ocorrencia_id'], 'mensagem', $un['nome'] . ' confirmou que tem ' . $qual . ' e está esperando por você.' . ($un['telefone'] ? ' Telefone: ' . $un['telefone'] . '.' : '') . ' Quem decide o tratamento é a equipe do hospital.', true, (int)$u['id']);
        } else {
            Ocorrencias::evento((int)$p['ocorrencia_id'], 'pre_aviso', $un['nome'] . ' informou que não pode receber.' . ($resposta ? ' Motivo: ' . $resposta : '') . ' Escolha outra unidade.', false, (int)$u['id']);
            db()->prepare('UPDATE ocorrencias SET unidade_destino_id = NULL WHERE id = ? AND unidade_destino_id = ?')->execute([$p['ocorrencia_id'], $p['unidade_id']]);
        }
        Auditoria::registrar((int)$u['id'], 'pre_aviso_resposta', $p['protocolo'], $status);
        return null;
    }
}
