<?php
declare(strict_types=1);

/* Login, sessão e permissões por perfil. */
final class Auth
{
    public const PERFIS = [
        'admin'      => 'Gestão (administração)',
        'operador'   => 'Central de regulação',
        'hospital'   => 'Unidade de saúde',
        'vigilancia' => 'Vigilância epidemiológica',
    ];

    /** O que cada perfil pode fazer. */
    private const PERMISSOES = [
        'admin'      => ['*'],
        'operador'   => ['painel', 'ocorrencias.ver', 'ocorrencias.editar', 'pre_aviso.enviar', 'samu', 'ciatox',
                         'estoque.ver', 'mapa', 'sinan.ver', 'sinan.rascunho', 'foto.revisar'],
        'hospital'   => ['painel', 'pre_aviso.responder', 'ocorrencias.ver_destino', 'estoque.ver', 'estoque.editar_propria', 'mapa'],
        'vigilancia' => ['painel', 'ocorrencias.ver', 'estoque.ver', 'mapa', 'sinan.ver', 'sinan.rascunho', 'sinan.enviar',
                         'indicadores', 'exportar', 'integracoes.ver'],
    ];

    public static function iniciarSessao(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('TXSESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();

        // Encerra sessão parada há muito tempo.
        $lim = (int)cfg('sessao_minutos', 30) * 60;
        if (!empty($_SESSION['uid']) && isset($_SESSION['ultimo']) && time() - $_SESSION['ultimo'] > $lim) {
            self::sair();
            session_start();
            flash('Sua sessão expirou por inatividade. Entre de novo.', 'aviso');
        }
        $_SESSION['ultimo'] = time();
    }

    /** Tenta entrar. Devolve mensagem de erro ou null se deu certo. */
    public static function entrar(string $email, string $senha): ?string
    {
        $email = mb_strtolower(trim($email));
        $chave = 'login:' . $email . '|' . ip_cliente();
        $max = (int)cfg('login_max_tentativas', 5);
        if (limite_excedido($chave, $max, 900)) {
            Auditoria::registrar(null, 'login_bloqueado', $email);
            return 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
        }
        $st = db()->prepare('SELECT * FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        $u = $st->fetch();
        // Compara mesmo sem usuário para não revelar quais e-mails existem.
        $hash = $u['senha_hash'] ?? '$2y$10$usuarioinexistenteXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXXX';
        $ok = password_verify($senha, $hash);
        if (!$u || !$ok || !(int)$u['ativo']) {
            limite_registrar($chave);
            Auditoria::registrar($u['id'] ?? null, 'login_falhou', $email);
            return 'E-mail ou senha incorretos.';
        }
        limite_limpar($chave);
        if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')->execute([password_hash($senha, PASSWORD_DEFAULT), $u['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        db()->prepare('UPDATE usuarios SET ultimo_login = ? WHERE id = ?')->execute([agora(), $u['id']]);
        Auditoria::registrar((int)$u['id'], 'login', $email);
        return null;
    }

    public static function sair(): void
    {
        if (!empty($_SESSION['uid'])) Auditoria::registrar((int)$_SESSION['uid'], 'logout');
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
    }

    private static ?array $usuario = null;

    public static function usuario(): ?array
    {
        if (self::$usuario !== null) return self::$usuario;
        if (empty($_SESSION['uid'])) return null;
        $st = db()->prepare('SELECT u.*, un.nome AS unidade_nome FROM usuarios u LEFT JOIN unidades un ON un.id = u.unidade_id WHERE u.id = ? AND u.ativo = 1');
        $st->execute([$_SESSION['uid']]);
        $u = $st->fetch() ?: null;
        if (!$u) { unset($_SESSION['uid']); return null; }
        return self::$usuario = $u;
    }

    public static function pode(string $permissao, ?array $u = null): bool
    {
        $u ??= self::usuario();
        if (!$u) return false;
        $lista = self::PERMISSOES[$u['perfil']] ?? [];
        return in_array('*', $lista, true) || in_array($permissao, $lista, true);
    }

    /** Exige login (e opcionalmente uma permissão). Para páginas HTML. */
    public static function exigir(?string $permissao = null): array
    {
        $u = self::usuario();
        if (!$u) {
            $_SESSION['voltar'] = $_SERVER['REQUEST_URI'] ?? '';
            redirecionar('central/login.php');
        }
        if ((int)$u['trocar_senha'] && !str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', '/perfil.php')) {
            flash('Defina uma nova senha antes de continuar.', 'aviso');
            redirecionar('central/perfil.php');
        }
        if ($permissao && !self::pode($permissao, $u)) {
            http_response_code(403);
            Visao::cabecalho('Acesso negado', $u);
            echo '<div class="card"><h2>Acesso negado</h2><p>Seu perfil (' . e(self::PERFIS[$u['perfil']] ?? $u['perfil']) . ') não tem acesso a esta área.</p><a class="btn" href="' . e(url('central/')) . '">Voltar ao painel</a></div>';
            Visao::rodape();
            exit;
        }
        return $u;
    }

    /** Versão para APIs JSON. */
    public static function exigirApi(?string $permissao = null): array
    {
        $u = self::usuario();
        if (!$u) json_saida(['erro' => 'nao_autenticado'], 401);
        if ($permissao && !self::pode($permissao, $u)) json_saida(['erro' => 'sem_permissao'], 403);
        return $u;
    }

    public static function validarSenhaNova(string $senha): ?string
    {
        if (mb_strlen($senha) < 10) return 'A senha precisa ter pelo menos 10 caracteres.';
        if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) return 'Use letras e números na senha.';
        return null;
    }
}
