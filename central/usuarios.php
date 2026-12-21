<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('usuarios');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'criar') {
        $nome = texto_limpo($_POST['nome'] ?? '', 120);
        $email = mb_strtolower(texto_limpo($_POST['email'] ?? '', 160));
        $perfil = (string)($_POST['perfil'] ?? '');
        $unid = (int)($_POST['unidade_id'] ?? 0) ?: null;
        $senha = (string)($_POST['senha'] ?? '');
        $erro = null;
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $erro = 'Informe nome e um e-mail válido.';
        elseif (!isset(Auth::PERFIS[$perfil])) $erro = 'Perfil inválido.';
        elseif ($perfil === 'hospital' && !$unid) $erro = 'Usuário de unidade de saúde precisa de uma unidade.';
        elseif ($e = Auth::validarSenhaNova($senha)) $erro = $e;
        if (!$erro) {
            try {
                db()->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, unidade_id, ativo, trocar_senha, criado_em) VALUES (?,?,?,?,?,1,1,?)')
                    ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT), $perfil, $perfil === 'hospital' ? $unid : null, agora()]);
                Auditoria::registrar((int)$u['id'], 'usuario_criar', $email, $perfil);
                flash('Usuário criado. Na primeira entrada, a pessoa vai definir uma senha nova.');
            } catch (PDOException) {
                $erro = 'Já existe um usuário com esse e-mail.';
            }
        }
        if ($erro) flash($erro, 'erro');
    } elseif ($acao === 'ativo' || $acao === 'senha') {
        $alvo = (int)($_POST['id'] ?? 0);
        if ($alvo === (int)$u['id']) { flash('Você não pode alterar a própria conta por aqui.', 'erro'); redirecionar('central/usuarios.php'); }
        if ($acao === 'ativo') {
            db()->prepare('UPDATE usuarios SET ativo = 1 - ativo WHERE id = ?')->execute([$alvo]);
            Auditoria::registrar((int)$u['id'], 'usuario_ativo', 'id ' . $alvo);
            flash('Situação do usuário alterada.');
        } else {
            $nova = (string)($_POST['senha'] ?? '');
            if ($e = Auth::validarSenhaNova($nova)) { flash($e, 'erro'); }
            else {
                db()->prepare('UPDATE usuarios SET senha_hash = ?, trocar_senha = 1 WHERE id = ?')->execute([password_hash($nova, PASSWORD_DEFAULT), $alvo]);
                Auditoria::registrar((int)$u['id'], 'usuario_senha', 'id ' . $alvo);
                flash('Senha provisória definida. A pessoa troca na próxima entrada.');
            }
        }
    }
    redirecionar('central/usuarios.php');
}

$lista = db()->query('SELECT u.*, un.nome AS unidade_nome FROM usuarios u LEFT JOIN unidades un ON un.id = u.unidade_id ORDER BY u.ativo DESC, u.perfil, u.nome')->fetchAll();
$unidades = Unidades::demo();
Visao::cabecalho('Usuários', $u, 'usuarios');
?>
<div class="grid g-oc">
  <section class="card">
    <div class="scroll"><table>
      <thead><tr><th>Nome</th><th>Perfil</th><th>Último acesso</th><th>Situação</th><th></th></tr></thead>
      <tbody><?php foreach ($lista as $l): ?>
        <tr>
          <td><b><?= e($l['nome']) ?></b><br><span class="mut peq"><?= e($l['email']) ?></span></td>
          <td class="peq"><?= e(Auth::PERFIS[$l['perfil']] ?? $l['perfil']) ?><?= $l['unidade_nome'] ? '<br><span class="mut">' . e($l['unidade_nome']) . '</span>' : '' ?></td>
          <td class="peq"><?= e(data_br($l['ultimo_login'])) ?></td>
          <td><?= $l['ativo'] ? '<span class="pill st-acompanhamento">ativo</span>' : '<span class="pill st-encerrada">inativo</span>' ?></td>
          <td><?php if ((int)$l['id'] !== (int)$u['id']): ?>
            <form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="acao" value="ativo"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn sm"><?= $l['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
            <details style="margin-top:4px"><summary class="peq mut">Senha provisória</summary>
              <form method="post" class="acoes" style="margin-top:4px"><?= csrf_campo() ?><input type="hidden" name="acao" value="senha"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <input type="password" name="senha" minlength="10" required autocomplete="new-password" aria-label="Senha provisória" style="max-width:180px"><button class="btn sm">Definir</button></form></details>
          <?php else: ?><span class="mut peq">você</span><?php endif ?></td>
        </tr>
      <?php endforeach ?></tbody>
    </table></div>
  </section>
  <form class="card" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="criar">
    <h2>Novo usuário</h2>
    <div class="campo"><label for="nome">Nome</label><input type="text" id="nome" name="nome" required maxlength="120"></div>
    <div class="campo"><label for="email">E-mail</label><input type="email" id="email" name="email" required maxlength="160"></div>
    <div class="campo"><label for="perfil">Perfil</label><select id="perfil" name="perfil"><?php foreach (Auth::PERFIS as $k => $r): ?><option value="<?= e($k) ?>"><?= e($r) ?></option><?php endforeach ?></select></div>
    <div class="campo"><label for="unidade_id">Unidade (só para perfil Unidade de saúde)</label><select id="unidade_id" name="unidade_id"><option value="">—</option><?php foreach ($unidades as $un): ?><option value="<?= (int)$un['id'] ?>"><?= e($un['nome']) ?></option><?php endforeach ?></select></div>
    <div class="campo"><label for="senha">Senha provisória</label><input type="password" id="senha" name="senha" required minlength="10" autocomplete="new-password"><span class="mut peq">10+ caracteres, com letras e números. A pessoa troca no primeiro acesso.</span></div>
    <button class="btn pri">Criar usuário</button>
  </form>
</div>
<?php Visao::rodape(); ?>
