<?php
declare(strict_types=1);
/* Início comum das APIs públicas (site do cidadão). Sem sessão, sem cookies. */
require_once __DIR__ . '/../app/bootstrap.php';
header('Cache-Control: no-store');
// Mesmo domínio por padrão. Se o site do cidadão ficar em outro domínio, libere aqui.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
try { db()->query('SELECT 1 FROM ocorrencias LIMIT 1'); }
catch (Throwable) { json_saida(['erro' => 'sistema_indisponivel', 'mensagem' => 'Sistema em manutenção. Em emergência, ligue 192.'], 503); }
