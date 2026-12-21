<?php
declare(strict_types=1);
/*
 * GET /api/hospitais.php            → todos os pontos do mapa: [id, lat, lng, atendimentos (bits, na ordem de Catalogo::ATENDE), aproximado]
 * GET /api/hospitais.php?ids=101,7  → dados de até 10 hospitais reais, na ordem pedida
 */
require __DIR__ . '/_publico.php';
$ordem = array_flip(array_keys(Catalogo::ATENDE));
if (isset($_GET['ids'])) {
    $lista = [];
    foreach (array_slice(array_unique(array_map('intval', explode(',', (string)$_GET['ids']))), 0, 10) as $id) {
        $u = Unidades::buscar($id);
        if (!$u || $u['ficticia'] || !$u['ativo']) continue;
        $s = db()->prepare('SELECT soro FROM unidade_soros WHERE unidade_id = ?');
        $s->execute([$id]);
        $lista[] = Unidades::publico($u, array_values(array_intersect(array_keys($ordem), $s->fetchAll(PDO::FETCH_COLUMN))));
    }
    json_saida(['unidades' => $lista]);
}
$bits = [];
foreach (db()->query('SELECT unidade_id, soro FROM unidade_soros') as $s) $bits[$s['unidade_id']] = ($bits[$s['unidade_id']] ?? 0) | (1 << $ordem[$s['soro']]);
$pontos = [];
foreach (db()->query('SELECT id, lat, lng, local_aprox FROM unidades WHERE ficticia = 0 AND ativo = 1 ORDER BY id') as $u) {
    $pontos[] = [(int)$u['id'], (float)$u['lat'], (float)$u['lng'], $bits[$u['id']] ?? 0, (int)$u['local_aprox']];
}
json_saida(['ordem' => array_keys($ordem), 'pontos' => $pontos]);
