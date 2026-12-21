<?php
declare(strict_types=1);
/* Serve a foto de um caso só para quem pode ver o caso (as fotos ficam fora do acesso público). */
require __DIR__ . '/../app/central.php';
$u = Auth::exigir();
$o = Ocorrencias::buscar((int)($_GET['id'] ?? 0));
$pode = $o && (Auth::pode('ocorrencias.ver', $u) || ($u['unidade_id'] && (int)$o['unidade_destino_id'] === (int)$u['unidade_id']));
if (!$pode || !$o['foto'] || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $o['foto'])) { http_response_code(404); exit; }
$arq = TX_RAIZ . '/data/fotos/' . $o['foto'];
if (!is_file($arq)) { http_response_code(404); exit; }
$tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $tipos[pathinfo($arq, PATHINFO_EXTENSION)]);
header('Cache-Control: private, max-age=3600');
readfile($arq);
