<?php
declare(strict_types=1);

/*
 * Rascunho da ficha de notificação de acidente por animal peçonhento (SINAN), versão simplificada.
 * O sistema pré-preenche o que já sabe; a equipe completa e confere antes de enviar.
 */
final class Sinan
{
    /** campo => [rótulo, quem preenche] */
    public const CAMPOS = [
        'data_notificacao'      => ['Data da notificação', 'sistema'],
        'municipio_notificacao' => ['Município de notificação', 'sistema'],
        'unidade_notificadora'  => ['Unidade notificadora', 'sistema'],
        'data_acidente'         => ['Data do acidente', 'sistema'],
        'idade'                 => ['Idade', 'relato'],
        'sexo'                  => ['Sexo', 'unidade'],
        'municipio_ocorrencia'  => ['Município de ocorrência', 'relato'],
        'zona'                  => ['Zona de ocorrência (urbana/rural)', 'unidade'],
        'tipo_acidente'         => ['Tipo de acidente', 'relato'],
        'local_picada'          => ['Local da picada', 'relato'],
        'tempo_atendimento'     => ['Tempo entre picada e atendimento', 'relato'],
        'manifestacoes_locais'  => ['Manifestações locais', 'unidade'],
        'classificacao'         => ['Classificação do caso (leve/moderado/grave)', 'unidade'],
        'soroterapia'           => ['Soroterapia (soro e nº de ampolas)', 'unidade'],
        'evolucao'              => ['Evolução do caso', 'unidade'],
    ];

    public const TIPOS = ['1' => 'Serpente', '2' => 'Aranha', '3' => 'Escorpião', '4' => 'Lagarta', '5' => 'Abelha', '6' => 'Outros', '9' => 'Ignorado'];

    public static function fichaDe(array $o): array
    {
        $c = $o['campos'];
        $tipo = Catalogo::GRUPOS[$o['animal_grupo']][2] ?? '9';
        $un = $o['unidade_destino_id'] ? Unidades::buscar((int)$o['unidade_destino_id']) : null;
        return [
            'protocolo_toxiai'      => $o['protocolo'],
            'data_notificacao'      => date('Y-m-d'),
            'municipio_notificacao' => $un['municipio'] ?? '',
            'unidade_notificadora'  => $un ? $un['nome'] . ($un['cnes'] ? ' (CNES ' . $un['cnes'] . ')' : '') : '',
            'data_acidente'         => substr($o['criado_em'], 0, 10),
            'idade'                 => $c['idade']['v'] ?? '',
            'sexo'                  => '',
            'municipio_ocorrencia'  => $c['mun']['v'] ?? ($o['municipio'] ?? ''),
            'zona'                  => '',
            'tipo_acidente'         => $tipo . ' - ' . self::TIPOS[$tipo],
            'local_picada'          => $c['local']['v'] ?? '',
            'tempo_atendimento'     => $c['tempo']['v'] ?? '',
            'manifestacoes_locais'  => '',
            'classificacao'         => '',
            'soroterapia'           => '',
            'evolucao'              => $o['status'] === 'encerrada' ? 'A confirmar pela unidade' : '',
        ];
    }

    public static function daOcorrencia(int $ocorrenciaId): ?array
    {
        $st = db()->prepare('SELECT * FROM notificacoes_sinan WHERE ocorrencia_id = ? ORDER BY id DESC LIMIT 1');
        $st->execute([$ocorrenciaId]);
        $n = $st->fetch();
        if ($n) $n['dados'] = json_decode($n['dados'], true) ?: [];
        return $n ?: null;
    }

    public static function buscar(int $id): ?array
    {
        $st = db()->prepare('SELECT n.*, o.protocolo FROM notificacoes_sinan n JOIN ocorrencias o ON o.id = n.ocorrencia_id WHERE n.id = ?');
        $st->execute([$id]);
        $n = $st->fetch();
        if ($n) $n['dados'] = json_decode($n['dados'], true) ?: [];
        return $n ?: null;
    }

    public static function criarRascunho(array $o, array $u): int
    {
        $existente = self::daOcorrencia((int)$o['id']);
        if ($existente) return (int)$existente['id'];
        db()->prepare('INSERT INTO notificacoes_sinan (ocorrencia_id, status, dados, criado_por, criado_em) VALUES (?,?,?,?,?)')
            ->execute([$o['id'], 'rascunho', json_encode(self::fichaDe($o), JSON_UNESCAPED_UNICODE), $u['id'], agora()]);
        $id = (int)db()->lastInsertId();
        Ocorrencias::evento((int)$o['id'], 'sinan', 'Rascunho da ficha SINAN criado.', false, (int)$u['id']);
        Auditoria::registrar((int)$u['id'], 'sinan_rascunho', $o['protocolo']);
        return $id;
    }

    public static function salvar(int $id, array $entrada, array $u): void
    {
        $n = self::buscar($id);
        if (!$n || $n['status'] !== 'rascunho') return;
        $d = $n['dados'];
        foreach (array_keys(self::CAMPOS) as $k) if (array_key_exists($k, $entrada)) $d[$k] = texto_limpo($entrada[$k], 200);
        db()->prepare('UPDATE notificacoes_sinan SET dados = ? WHERE id = ?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $id]);
        Auditoria::registrar((int)$u['id'], 'sinan_editar', $n['protocolo']);
    }

    /** Envia pela ponte do SINAN. Devolve mensagem de erro ou null. */
    public static function enviar(int $id, array $u): ?string
    {
        $n = self::buscar($id);
        if (!$n) return 'Notificação não encontrada.';
        if ($n['status'] !== 'rascunho') return 'Esta notificação já foi enviada.';
        $r = Pontes::chamar('sinan', 'enviarNotificacao', $n['dados'], fn() => Pontes::sinan()->enviarNotificacao($n['dados']), (int)$n['ocorrencia_id']);
        if (!$r['ok']) return $r['erro'];
        db()->prepare('UPDATE notificacoes_sinan SET status = ?, numero = ?, enviado_em = ? WHERE id = ?')
            ->execute(['enviada', $r['dados']['numero'], agora(), $id]);
        Ocorrencias::evento((int)$n['ocorrencia_id'], 'integracao', 'Notificação SINAN enviada (' . Pontes::modo('sinan') . '). Número: ' . $r['dados']['numero'], false, (int)$u['id']);
        Auditoria::registrar((int)$u['id'], 'sinan_enviar', $n['protocolo'], $r['dados']['numero']);
        return null;
    }
}
