<?php
declare(strict_types=1);
require __DIR__ . '/../../app/central.php';
$u = Auth::exigirApi('painel');
$pdo = db();
$r = [
    'aguardando' => (int)$pdo->query("SELECT COUNT(*) FROM ocorrencias WHERE status = 'aguardando'")->fetchColumn(),
    'ultimo_id' => (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM ocorrencias')->fetchColumn(),
];
if ($u['perfil'] === 'hospital' && $u['unidade_id']) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM pre_avisos WHERE unidade_id = ? AND status = 'enviado'");
    $st->execute([$u['unidade_id']]);
    $r['pre_avisos_pendentes'] = (int)$st->fetchColumn();
    $r['aguardando'] = $r['pre_avisos_pendentes'];
}
json_saida($r);
