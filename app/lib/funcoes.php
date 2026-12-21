<?php
declare(strict_types=1);

/* Funções utilitárias usadas em todo o sistema. */

function cfg(string $chave, mixed $padrao = null): mixed
{
    $v = $GLOBALS['TX_CFG'];
    foreach (explode('.', $chave) as $p) {
        if (!is_array($v) || !array_key_exists($p, $v)) return $padrao;
        $v = $v[$p];
    }
    return $v;
}

function db(): PDO
{
    return Db::pdo();
}

/** Escapa texto para HTML. */
function e(mixed $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Caminho relativo à raiz do sistema, funciona em subpasta (ex.: /toxiai/central/). */
function url(string $caminho = ''): string
{
    $base = rtrim((string)cfg('url_base', ''), '/');
    if ($base === '') {
        // Descobre a pasta raiz a partir do script atual.
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $raizFs = str_replace('\\', '/', TX_RAIZ);
        $arquivo = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
        $rel = $arquivo !== '' && str_starts_with($arquivo, $raizFs) ? substr($arquivo, strlen($raizFs)) : '';
        $base = $rel !== '' && str_ends_with($script, $rel) ? substr($script, 0, -strlen($rel)) : '';
    }
    return $base . '/' . ltrim($caminho, '/');
}

function redirecionar(string $caminho): never
{
    header('Location: ' . (preg_match('~^https?://~', $caminho) ? $caminho : url($caminho)));
    exit;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function ip_cliente(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'cli'), 0, 45);
}

function flash(?string $msg = null, string $tipo = 'ok'): ?array
{
    if ($msg !== null) { $_SESSION['flash'][] = ['m' => $msg, 't' => $tipo]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verificar(): void
{
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(403);
        exit('Sessão expirada ou formulário inválido. Volte, recarregue a página e tente de novo.');
    }
}

/* ---------- JSON ---------- */
function json_saida(mixed $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_entrada(): array
{
    $bruto = file_get_contents('php://input') ?: '';
    $d = json_decode($bruto, true);
    return is_array($d) ? $d : [];
}

function texto_limpo(mixed $s, int $max = 2000): string
{
    $s = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$s) ?? '');
    return mb_substr($s, 0, $max);
}

function data_br(?string $dt, bool $hora = true): string
{
    if (!$dt) return '—';
    $t = strtotime($dt);
    return $t ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $t) : '—';
}

function hora_br(?string $dt): string
{
    return $dt ? date('H:i', strtotime($dt)) : '—';
}

function minutos_entre(?string $a, ?string $b): ?int
{
    if (!$a || !$b) return null;
    return (int)round((strtotime($b) - strtotime($a)) / 60);
}

/** Limite simples por chave (usa a tabela tentativas). */
function limite_excedido(string $chave, int $max, int $janelaSeg): bool
{
    $desde = date('Y-m-d H:i:s', time() - $janelaSeg);
    $st = db()->prepare('SELECT COUNT(*) FROM tentativas WHERE chave = ? AND criado_em >= ?');
    $st->execute([$chave, $desde]);
    return (int)$st->fetchColumn() >= $max;
}

function limite_registrar(string $chave): void
{
    db()->prepare('INSERT INTO tentativas (chave, criado_em) VALUES (?, ?)')->execute([$chave, agora()]);
}

function limite_limpar(string $chave): void
{
    db()->prepare('DELETE FROM tentativas WHERE chave = ?')->execute([$chave]);
}
