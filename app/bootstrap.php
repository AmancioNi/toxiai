<?php
declare(strict_types=1);

/* ToxiAi — inicialização comum a todas as páginas. */

define('TX_RAIZ', dirname(__DIR__));
define('TX_APP', __DIR__);

$cfgArquivo = TX_APP . '/config.php';
if (!is_file($cfgArquivo)) {
    $cfgArquivo = TX_APP . '/config.sample.php';
}
$GLOBALS['TX_CFG'] = require $cfgArquivo;

date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');

spl_autoload_register(function (string $classe): void {
    $classe = str_replace('\\', '/', $classe);
    foreach (['lib', 'integracoes'] as $pasta) {
        $f = TX_APP . "/$pasta/" . basename($classe) . '.php';
        if (is_file($f)) { require_once $f; return; }
    }
});

require_once TX_APP . '/lib/funcoes.php';

// Cabeçalhos de segurança básicos (a .htaccess reforça).
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(self)');
}
