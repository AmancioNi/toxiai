<?php
declare(strict_types=1);

/* Regras de negócio das ocorrências (relatos que chegam à central). */
final class Ocorrencias
{
    /** Cria uma ocorrência a partir do relato conferido pelo cidadão. */
    public static function criar(array $campos, string $relato, string $canal = 'site', ?string $foto = null): array
    {
        $campos = Extrator::normalizar($campos);
        $grupo = Catalogo::grupoDoTexto($campos['animal']['v']);
        $mun = $campos['mun']['v'] ? (Regiao::localizar($campos['mun']['v'])['nome'] ?? mb_substr($campos['mun']['v'], 0, 80)) : null;
        $token = bin2hex(random_bytes(16));
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $agora = agora();
            $pdo->prepare('INSERT INTO ocorrencias (protocolo, token_acesso, canal, status, relato, campos, animal_grupo, municipio, foto, criado_em, atualizado_em)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute(['TMP' . bin2hex(random_bytes(4)), $token, $canal, 'aguardando', texto_limpo($relato, 4000),
                           json_encode($campos, JSON_UNESCAPED_UNICODE), $grupo, $mun, $foto, $agora, $agora]);
            $id = (int)$pdo->lastInsertId();
            $protocolo = sprintf('TX-%05d', $id);
            $pdo->prepare('UPDATE ocorrencias SET protocolo = ? WHERE id = ?')->execute([$protocolo, $id]);
            self::evento($id, 'criada', 'Relato confirmado pela pessoa e enviado à central pelo canal ' . $canal . '.', false, null);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return ['id' => $id, 'protocolo' => $protocolo, 'token' => $token];
    }

    public static function buscar(int $id): ?array
    {
        $st = db()->prepare('SELECT o.*, u.nome AS unidade_nome, u.telefone AS unidade_tel, op.nome AS operador_nome
                             FROM ocorrencias o
                             LEFT JOIN unidades u ON u.id = o.unidade_destino_id
                             LEFT JOIN usuarios op ON op.id = o.operador_id
                             WHERE o.id = ?');
        $st->execute([$id]);
        $o = $st->fetch();
        if (!$o) return null;
        $o['campos'] = json_decode($o['campos'], true) ?: [];
        $o['foto_sugestao'] = $o['foto_sugestao'] ? json_decode($o['foto_sugestao'], true) : null;
        return $o;
    }

    public static function buscarPorProtocolo(string $protocolo, string $token): ?array
    {
        $st = db()->prepare('SELECT id, token_acesso FROM ocorrencias WHERE protocolo = ?');
        $st->execute([strtoupper(trim($protocolo))]);
        $r = $st->fetch();
        if (!$r || !hash_equals($r['token_acesso'], $token)) return null;
        return self::buscar((int)$r['id']);
    }

    /** Lista com filtros simples. */
    public static function listar(array $f = [], int $limite = 200): array
    {
        $w = [];
        $p = [];
        if (!empty($f['status'])) {
            if ($f['status'] === 'abertas') { $w[] = "o.status <> 'encerrada'"; }
            elseif (isset(Catalogo::STATUS[$f['status']])) { $w[] = 'o.status = ?'; $p[] = $f['status']; }
        }
        if (!empty($f['grupo']) && isset(Catalogo::GRUPOS[$f['grupo']])) { $w[] = 'o.animal_grupo = ?'; $p[] = $f['grupo']; }
        if (!empty($f['municipio'])) { $w[] = 'o.municipio = ?'; $p[] = $f['municipio']; }
        if (!empty($f['unidade_id'])) { $w[] = 'o.unidade_destino_id = ?'; $p[] = (int)$f['unidade_id']; }
        if (!empty($f['busca'])) { $w[] = '(o.protocolo LIKE ? OR o.relato LIKE ?)'; $p[] = '%' . $f['busca'] . '%'; $p[] = '%' . $f['busca'] . '%'; }
        if (!empty($f['desde'])) { $w[] = 'o.criado_em >= ?'; $p[] = $f['desde']; }
        $sql = 'SELECT o.*, u.nome AS unidade_nome, op.nome AS operador_nome FROM ocorrencias o
                LEFT JOIN unidades u ON u.id = o.unidade_destino_id
                LEFT JOIN usuarios op ON op.id = o.operador_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '')
            . " ORDER BY CASE o.status WHEN 'aguardando' THEN 0 WHEN 'recebida' THEN 1 WHEN 'acompanhamento' THEN 2 ELSE 3 END, o.criado_em DESC
                LIMIT " . max(1, min(1000, $limite));
        $st = db()->prepare($sql);
        $st->execute($p);
        $lista = $st->fetchAll();
        foreach ($lista as &$o) $o['campos'] = json_decode($o['campos'], true) ?: [];
        return $lista;
    }

    public static function eventos(int $id, bool $soCidadao = false): array
    {
        $st = db()->prepare('SELECT e.*, u.nome AS usuario_nome FROM eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id
                             WHERE e.ocorrencia_id = ?' . ($soCidadao ? ' AND e.visivel_cidadao = 1' : '') . ' ORDER BY e.id');
        $st->execute([$id]);
        return $st->fetchAll();
    }

    public static function evento(int $id, string $tipo, string $texto, bool $cidadao, ?int $usuarioId): void
    {
        db()->prepare('INSERT INTO eventos (ocorrencia_id, tipo, texto, visivel_cidadao, usuario_id, criado_em) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $tipo, $texto, $cidadao ? 1 : 0, $usuarioId, agora()]);
        db()->prepare('UPDATE ocorrencias SET atualizado_em = ? WHERE id = ?')->execute([agora(), $id]);
    }

    private const MSG_STATUS = [
        'recebida'       => 'A central recebeu o seu relato %s e já está olhando o caso.',
        'acompanhamento' => 'Uma pessoa da central está acompanhando o relato %s.',
        'encerrada'      => 'O relato %s foi encerrado pela central. Se algo mudar ou piorar, ligue 192.',
    ];

    public static function mudarStatus(array $o, string $novo, array $u): void
    {
        if (!isset(Catalogo::STATUS[$novo]) || $novo === $o['status']) return;
        $sets = ['status = ?'];
        $p = [$novo];
        if ($novo !== 'aguardando' && !$o['recebido_em']) { $sets[] = 'recebido_em = ?'; $p[] = agora(); }
        if ($novo === 'encerrada') { $sets[] = 'encerrado_em = ?'; $p[] = agora(); }
        if (!$o['operador_id'] && $u['perfil'] !== 'hospital') { $sets[] = 'operador_id = ?'; $p[] = $u['id']; }
        $p[] = $o['id'];
        db()->prepare('UPDATE ocorrencias SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($p);
        self::evento((int)$o['id'], 'status', 'Status: ' . Catalogo::STATUS[$o['status']] . ' → ' . Catalogo::STATUS[$novo], false, (int)$u['id']);
        if (isset(self::MSG_STATUS[$novo])) {
            self::evento((int)$o['id'], 'mensagem', sprintf(self::MSG_STATUS[$novo], $o['protocolo']), true, (int)$u['id']);
        }
        Auditoria::registrar((int)$u['id'], 'status', $o['protocolo'], $novo);
    }

    /** Campo completado pela central (por telefone, por exemplo). Guarda o valor anterior no histórico. */
    public static function completarCampo(array $o, string $campo, string $valor, array $u): void
    {
        if (!isset(Catalogo::CAMPOS[$campo])) return;
        $c = $o['campos'];
        $antes = $c[$campo]['v'] ?? '';
        $c[$campo] = ['v' => texto_limpo($valor, 160), 'f' => 'central'];
        $extra = [];
        $p = [json_encode($c, JSON_UNESCAPED_UNICODE)];
        if ($campo === 'animal') { $extra[] = 'animal_grupo = ?'; $p[] = Catalogo::grupoDoTexto($valor); }
        if ($campo === 'mun') { $extra[] = 'municipio = ?'; $p[] = Regiao::localizar($valor)['nome'] ?? (texto_limpo($valor, 80) ?: null); }
        $p[] = $o['id'];
        db()->prepare('UPDATE ocorrencias SET campos = ?' . ($extra ? ', ' . implode(', ', $extra) : '') . ' WHERE id = ?')->execute($p);
        self::evento((int)$o['id'], 'campo', Catalogo::CAMPOS[$campo] . ': "' . ($antes ?: 'vazio') . '" → "' . $valor . '" (completado pela central)', false, (int)$u['id']);
    }

    /** Hospitais reais da lista oficial para o grupo do animal, do mais perto para o mais longe. */
    public static function unidadesSugeridas(array $o): array
    {
        return Unidades::proximas($o['animal_grupo'], Regiao::localizar(($o['campos']['mun']['v'] ?? '') ?: (string)$o['municipio']));
    }

    /** A central indica um hospital real à pessoa. Nada é enviado ao hospital. */
    public static function indicar(array $o, int $unidadeId, array $u): ?string
    {
        $un = Unidades::buscar($unidadeId);
        if (!$un || $un['ficticia']) return 'Hospital não encontrado na lista oficial.';
        db()->prepare('UPDATE ocorrencias SET unidade_destino_id = ? WHERE id = ?')->execute([$unidadeId, $o['id']]);
        self::evento((int)$o['id'], 'mensagem', 'Hospital de referência indicado pela central: ' . $un['nome'] . ', ' . ($un['endereco'] ? $un['endereco'] . ', ' : '') . $un['municipio'] . '/' . $un['uf'] . '.'
            . ($un['telefone'] ? ' Telefone: ' . $un['telefone'] . '.' : '') . ' Confirme antes se há soro, por telefone ou pelo 192. (Simulação: o hospital não foi avisado.)', true, (int)$u['id']);
        Auditoria::registrar((int)$u['id'], 'indicar_hospital', $o['protocolo'], $un['nome']);
        return null;
    }

    /** Resumo curto para pré-aviso e para o SAMU. Não inclui nome nem dado pessoal. */
    public static function resumo(array $o): string
    {
        $c = $o['campos'];
        $linhas = [];
        foreach (Catalogo::CAMPOS as $k => $rot) {
            $v = $c[$k]['v'] ?? '';
            $b = $c[$k]['f'] ?? 'ausente';
            $linhas[] = $rot . ': ' . ($v !== '' ? $v : 'não informado') . ($b === 'incerto' ? ' (com dúvida)' : '');
        }
        return $o['protocolo'] . "\n" . implode("\n", $linhas);
    }

    public static function contarPorStatus(): array
    {
        $r = array_fill_keys(array_keys(Catalogo::STATUS), 0);
        foreach (db()->query('SELECT status, COUNT(*) n FROM ocorrencias GROUP BY status') as $l) $r[$l['status']] = (int)$l['n'];
        return $r;
    }
}
