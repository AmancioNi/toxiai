<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $atual = (string)($_POST['atual'] ?? '');
    $nova = (string)($_POST['nova'] ?? '');
    $conf = (string)($_POST['confirma'] ?? '');
    if (!password_verify($atual, $u['senha_hash'])) flash('A senha atual não confere.', 'erro');
    elseif ($nova !== $conf) flash('A confirmação é diferente da nova senha.', 'erro');
    elseif ($nova === $atual) flash('A nova senha precisa ser diferente da atual.', 'erro');
    elseif ($e = Auth::validarSenhaNova($nova)) flash($e, 'erro');
    else {
        db()->prepare('UPDATE usuarios SET senha_hash = ?, trocar_senha = 0 WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        Auditoria::registrar((int)$u['id'], 'senha_trocada');
        flash('Senha alterada.');
        redirecionar('central/');
    }
    redirecionar('central/perfil.php');
}
Visao::cabecalho('Minha senha', $u);
?>
<form class="card" method="post" style="max-width:460px"><?= csrf_campo() ?>
  <div class="campo"><label for="atual">Senha atual</label><input type="password" id="atual" name="atual" required autocomplete="current-password"></div>
  <div class="campo"><label for="nova">Nova senha</label><input type="password" id="nova" name="nova" required minlength="10" autocomplete="new-password"><span class="mut peq">10+ caracteres, com letras e números.</span></div>
  <div class="campo"><label for="confirma">Repita a nova senha</label><input type="password" id="confirma" name="confirma" required minlength="10" autocomplete="new-password"></div>
  <button class="btn pri">Salvar</button>
</form>
<?php Visao::rodape(); ?>
