<?php
declare(strict_types=1);

/*
 * Unidades de saúde.
 *  - Hospitais reais (ficticia = 0): lista PESA do Ministério da Saúde, conferida no CNES. Sabemos QUAIS acidentes cada um atende,
 *    nunca quantas ampolas tem. Não recebem nada deste sistema.
 *  - Unidades de demonstração (ficticia = 1): usadas para mostrar o pré-aviso e o estoque.
 */
final class Unidades
{
    public static function todas(bool $soAtivas = true): array
    {
        return db()->query('SELECT * FROM unidades' . ($soAtivas ? ' WHERE ativo = 1' : '') . ' ORDER BY municipio, nome')->fetchAll();
    }

    /** Unidades fictícias, as únicas que recebem pré-aviso e têm estoque. */
    public static function demo(): array
    {
        return db()->query('SELECT * FROM unidades WHERE ativo = 1 AND ficticia = 1 ORDER BY id')->fetchAll();
    }

    public static function buscar(int $id): ?array
    {
        $st = db()->prepare('SELECT * FROM unidades WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** [unidade_id => [soro => ['ampolas'=>, 'atualizado_em'=>]]] */
    public static function estoque(): array
    {
        $r = [];
        foreach (db()->query('SELECT * FROM estoque_soro') as $l) {
            $r[(int)$l['unidade_id']][$l['soro']] = ['ampolas' => (int)$l['ampolas'], 'atualizado_em' => $l['atualizado_em']];
        }
        return $r;
    }

    public static function salvarEstoque(int $unidadeId, string $soro, int $ampolas, int $usuarioId): void
    {
        if (!isset(Catalogo::SOROS[$soro])) return;
        $ampolas = max(0, min(9999, $ampolas));
        $pdo = db();
        $st = $pdo->prepare('SELECT ampolas FROM estoque_soro WHERE unidade_id = ? AND soro = ?');
        $st->execute([$unidadeId, $soro]);
        $antes = $st->fetchColumn();
        if ($antes === false) {
            $pdo->prepare('INSERT INTO estoque_soro (unidade_id, soro, ampolas, atualizado_em, atualizado_por) VALUES (?,?,?,?,?)')
                ->execute([$unidadeId, $soro, $ampolas, agora(), $usuarioId]);
        } elseif ((int)$antes !== $ampolas) {
            $pdo->prepare('UPDATE estoque_soro SET ampolas = ?, atualizado_em = ?, atualizado_por = ? WHERE unidade_id = ? AND soro = ?')
                ->execute([$ampolas, agora(), $usuarioId, $unidadeId, $soro]);
        } else {
            return;
        }
        Auditoria::registrar($usuarioId, 'estoque', 'unidade ' . $unidadeId, "$soro: " . ($antes === false ? '—' : $antes) . " → $ampolas");
    }

    /** Hospitais reais da lista oficial que atendem o grupo, do mais perto para o mais longe (linha reta). */
    public static function proximas(string $grupo, ?array $origem, int $limite = 5): array
    {
        $soros = Catalogo::atendimentosDoGrupo($grupo);
        if (!$soros || !$origem) return ['origem' => $origem, 'lista' => []];
        $st = db()->prepare('SELECT u.id, u.lat, u.lng FROM unidades u WHERE u.ficticia = 0 AND u.ativo = 1 AND EXISTS
                             (SELECT 1 FROM unidade_soros s WHERE s.unidade_id = u.id AND s.soro IN (' . implode(',', array_fill(0, count($soros), '?')) . '))');
        $st->execute($soros);
        $d = [];
        foreach ($st as $u) $d[(int)$u['id']] = Regiao::km($origem['lat'], $origem['lng'], (float)$u['lat'], (float)$u['lng']);
        asort($d);
        $lista = [];
        foreach (array_slice($d, 0, max(1, min(20, $limite)), true) as $id => $km) {
            $s = db()->prepare('SELECT soro FROM unidade_soros WHERE unidade_id = ?');
            $s->execute([$id]);
            $tem = $s->fetchAll(PDO::FETCH_COLUMN);
            $lista[] = ['unidade' => self::buscar($id), 'soros' => array_values(array_intersect($soros, $tem)), 'km' => (int)round($km)];
        }
        return ['origem' => $origem, 'lista' => $lista];
    }

    /** Dados de um hospital real para o site (API pública). */
    public static function publico(array $u, array $soros, ?int $km = null): array
    {
        return ['id' => (int)$u['id'], 'nome' => $u['nome'], 'municipio' => $u['municipio'], 'uf' => $u['uf'], 'endereco' => $u['endereco'],
            'telefone' => $u['telefone'], 'cnes' => $u['cnes'], 'lat' => (float)$u['lat'], 'lng' => (float)$u['lng'], 'aprox' => (bool)$u['local_aprox'], 'km' => $km,
            'atende' => array_map(fn($s) => Catalogo::ATENDE[$s], $soros), 'avisos' => self::avisos($u)];
    }

    /** Avisos que precisam aparecer junto de um hospital real. */
    public static function avisos(array $u): array
    {
        $a = [];
        if ($u['cadastro_pendente']) $a[] = 'Consta com pendência no CNES: ligue antes de ir.';
        if ($u['rede_frio']) $a[] = 'Recebe parte dos soros da rede de frio quando há necessidade.';
        if ($u['local_aprox']) $a[] = 'Localização aproximada (centro do município).';
        return $a;
    }

    public static function totalReais(): int
    {
        return (int)db()->query('SELECT COUNT(*) FROM unidades WHERE ficticia = 0 AND ativo = 1')->fetchColumn();
    }
}