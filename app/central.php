<?php
declare(strict_types=1);

/* Incluído no topo de cada página da central. */
require_once __DIR__ . '/bootstrap.php';
Auth::iniciarSessao();
header('Cache-Control: no-store');
try {
    db()->query('SELECT 1 FROM usuarios LIMIT 1');
} catch (Throwable $e) {
    http_response_code(503);
    exit('O banco de dados ainda não foi instalado ou está inacessível. Veja docs/INSTALACAO.md (passo "Instalar o banco").');
}
