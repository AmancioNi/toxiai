<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('exportar');

$p = (string)($_GET['p'] ?? '');
$desde = preg_match('/^\d+$/', $p) ? date('Y-m-d H:i:s', strtotime("-$p days")) : null;
$lista = Ocorrencias::listar($desde ? ['desde' => $desde] : [], 1000);
Auditoria::registrar((int)$u['id'], 'exportar', null, count($lista) . ' casos');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="toxiai-casos-' . date('Ymd-Hi') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel abrir acentos
fputcsv($out, ['protocolo', 'canal', 'status', 'prioridade', 'grupo_animal', 'animal_relatado', 'animal_com_duvida', 'idade', 'local_picada', 'tempo', 'municipio', 'unidade_destino', 'criado_em', 'recebido_em', 'encerrado_em', 'minutos_ate_recebimento'], ';');
$seguro = fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], '=+-@\t\r') !== false ? "'" . $v : $v; // evita fórmulas no Excel
foreach ($lista as $o) {
    $c = $o['campos'];
    fputcsv($out, array_map($seguro, [$o['protocolo'], $o['canal'], $o['status'], $o['prioridade'], $o['animal_grupo'], $c['animal']['v'] ?? '', ($c['animal']['f'] ?? '') === 'incerto' ? 'sim' : 'nao',
        $c['idade']['v'] ?? '', $c['local']['v'] ?? '', $c['tempo']['v'] ?? '', $o['municipio'] ?? '', $o['unidade_nome'] ?? '',
        $o['criado_em'], $o['recebido_em'], $o['encerrado_em'], minutos_entre($o['criado_em'], $o['recebido_em'])]), ';');
}
