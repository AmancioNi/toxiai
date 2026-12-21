<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';

if (Auth::usuario()) redirecionar('central/');

$erro = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $email = texto_limpo($_POST['email'] ?? '', 160);
    $erro = Auth::entrar($email, (string)($_POST['senha'] ?? ''));
    if (!$erro) {
        $voltar = $_SESSION['voltar'] ?? '';
        unset($_SESSION['voltar']);
        // Só volta para páginas da própria central.
        if (is_string($voltar) && preg_match('~^/[^/\\\\]~', $voltar) && str_contains($voltar, '/central/')) {
            header('Location: ' . $voltar);
            exit;
        }
        redirecionar('central/');
    }
}

$demo = [
    ['Central de regulação', 'operadora@toxiai.test', 'Central@Demo2026'],
    ['Hospital (fictício)', 'hospital@toxiai.test', 'Hospital@Demo2026'],
    ['UPA (fictícia)', 'upa@toxiai.test', 'Upa@Demo2026x'],
    ['Vigilância', 'vigilancia@toxiai.test', 'Vigilancia@Demo2026'],
];
Visao::cabecalho('Entrar');
?>
<div class="login-card">
  <div class="marca"><span class="logo">Tx</span><span><b>ToxiAi</b><small>Central de acidentes por animais peçonhentos</small></span></div>
  <?php foreach (flash() ?? [] as $f): ?><div class="alerta <?= e($f['t']) ?>"><?= e($f['m']) ?></div><?php endforeach ?>
  <?php if ($erro): ?><div class="alerta erro" role="alert"><?= e($erro) ?></div><?php endif ?>
  <form method="post" autocomplete="on">
    <?= csrf_campo() ?>
    <div class="campo"><label for="email">E-mail</label><input type="email" id="email" name="email" required value="<?= e($email) ?>" autocomplete="username"></div>
    <div class="campo"><label for="senha">Senha</label><input type="password" id="senha" name="senha" required autocomplete="current-password"></div>
    <button class="btn pri" style="width:100%">Entrar</button>
  </form>
  <?php if (cfg('modo_demo')): ?>
  <div class="demo">
    <b>Logins de demonstração</b> <span class="mut">(casos fictícios)</span>
    <table>
      <?php foreach ($demo as [$rot, $em, $se]): ?>
      <tr><td><?= e($rot) ?></td><td><button type="button" class="lnk" data-demo="<?= e($em) ?>" data-senha="<?= e($se) ?>">usar este</button></td></tr>
      <?php endforeach ?>
    </table>
  </div>
  <?php endif ?>
  <p class="mut peq" style="margin:14px 0 0"><a href="<?= e(url('')) ?>">← Voltar ao site do cidadão</a></p>
</div>
<?php Visao::rodape();
