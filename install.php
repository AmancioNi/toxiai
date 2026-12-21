<?php
declare(strict_types=1);

/*
 * Instalador do ToxiAi: cria as tabelas, carrega hospitais e municípios reais (app/dados) e os casos fictícios de demonstração.
 *
 * Pelo terminal:    php install.php            (instala)
 *                   php install.php --reset    (APAGA tudo e reinstala; só no terminal)
 * Pelo navegador:   https://seusite/toxiai/install.php?chave=SUA_CHAVE_DE_INSTALACAO
 *                   (a chave fica em app/config.php; depois de instalar, o instalador se bloqueia)
 */
require __DIR__ . '/app/bootstrap.php';

$cli = PHP_SAPI === 'cli';
$trava = TX_RAIZ . '/data/.instalado';

function saida(string $m, bool $cli): void { echo $cli ? $m . PHP_EOL : '<p>' . e($m) . '</p>'; }

if (!$cli) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Instalação ToxiAi</title><body style="font:16px system-ui;max-width:640px;margin:40px auto;padding:0 16px">';
    echo '<h1>Instalação do ToxiAi</h1>';
    $chave = (string)cfg('chave_instalacao', '');
    if (!is_file(TX_APP . '/config.php')) { saida('Crie o arquivo app/config.php a partir de app/config.sample.php antes de instalar.', false); exit; }
    if ($chave === '' || $chave === 'troque-esta-chave' || strlen($chave) < 16) { saida('Defina uma chave_instalacao com 16 ou mais caracteres em app/config.php.', false); exit; }
    if (!hash_equals($chave, (string)($_GET['chave'] ?? ''))) { http_response_code(403); saida('Chave de instalação inválida.', false); exit; }
    if (is_file($trava)) { saida('O sistema já está instalado. Para reinstalar, apague o arquivo data/.instalado e todas as tabelas.', false); exit; }
}

$reset = $cli && in_array('--reset', $argv ?? [], true);

try {
    $pdo = db();
    if ($reset) {
        foreach (['referencias_imagem', 'auditoria', 'integracao_log', 'notificacoes_sinan', 'pre_avisos', 'eventos', 'ocorrencias', 'estoque_soro', 'tentativas', 'usuarios', 'unidade_soros', 'unidades', 'municipios'] as $t) {
            $pdo->exec("DROP TABLE IF EXISTS $t");
        }
        @unlink($trava);
        saida('Tabelas antigas apagadas.', $cli);
    }
    Db::criarTabelas();
    saida('Tabelas criadas (' . Db::driver() . ').', $cli);

    $n = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    if ($n > 0) {
        saida('Já existem usuários cadastrados; os dados de demonstração não foram carregados de novo.', $cli);
    } else {
        $r = Semente::rodar();
        saida('Hospitais reais da lista oficial e casos fictícios de demonstração carregados.', $cli);
        saida('Login de administração: admin@toxiai.test', $cli);
        saida('Senha de administração (anote agora, ela não aparece de novo): ' . $r['senha_admin'], $cli);
        saida('Os outros logins de demonstração aparecem na tela de login enquanto modo_demo estiver ligado.', $cli);
    }
    @file_put_contents($trava, date('c'));
    saida('Pronto. Acesse /central/ para entrar.', $cli);
} catch (Throwable $e) {
    if (!$cli) http_response_code(500);
    saida('Erro na instalação: ' . $e->getMessage(), $cli);
    exit(1);
}
