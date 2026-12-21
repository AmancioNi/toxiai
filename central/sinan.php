<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('sinan.ver');

$id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id) {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    if ($acao === 'salvar' || $acao === 'enviar') {
        if (!Auth::pode('sinan.rascunho', $u)) { flash('Sem permissão.', 'erro'); redirecionar('central/sinan.php?id=' . $id); }
        Sinan::salvar($id, $_POST['f'] ?? [], $u);
        if ($acao === 'enviar') {
            if (!Auth::pode('sinan.enviar', $u)) { flash('Rascunho salvo. O envio é feito pela vigilância epidemiológica.', 'aviso'); redirecionar('central/sinan.php?id=' . $id); }
            $erro = Sinan::enviar($id, $u);
            flash($erro ?? 'Notificação enviada (' . Pontes::modo('sinan') . ').', $erro ? 'erro' : 'ok');
        } else {
            flash('Rascunho salvo.');
        }
    }
    redirecionar('central/sinan.php?id=' . $id);
}

if ($id) {
    $n = Sinan::buscar($id);
    if (!$n) redirecionar('central/sinan.php');
    $editavel = $n['status'] === 'rascunho' && Auth::pode('sinan.rascunho', $u);
    Visao::cabecalho('Ficha SINAN · ' . $n['protocolo'], $u, 'sinan');
    ?>
    <div class="acoes nao-imprimir" style="margin-bottom:12px">
      <a class="btn sm" href="<?= e(url('central/sinan.php')) ?>">← Todas as notificações</a>
      <a class="btn sm" href="<?= e(url('central/ocorrencia.php?id=' . $n['ocorrencia_id'])) ?>">Abrir o caso</a>
      <button class="btn sm" type="button" onclick="print()">Imprimir</button>
    </div>
    <section class="card">
      <div class="acoes" style="justify-content:space-between"><h2 style="margin:0">Acidente por animal peçonhento</h2>
        <span class="pill <?= $n['status'] === 'enviada' ? 'st-acompanhamento' : 'st-recebida' ?>"><?= e($n['status'] === 'enviada' ? 'Enviada · nº ' . $n['numero'] : 'Rascunho') ?></span></div>
      <p class="mut peq">Versão simplificada da ficha de notificação. Campos marcados "unidade" são preenchidos pela equipe que atendeu. Obrigatórios para envio: <?= e(implode(', ', SinanSimulado::OBRIGATORIOS)) ?>.</p>
      <form method="post"><?= csrf_campo() ?>
        <div class="grid g2">
        <?php foreach (Sinan::CAMPOS as $k => [$rot, $quem]): $v = $n['dados'][$k] ?? ''; ?>
          <div class="campo"><label for="f-<?= e($k) ?>"><?= e($rot) ?> <span class="mut">(<?= e($quem) ?>)</span><?= isset(SinanSimulado::OBRIGATORIOS[$k]) ? ' *' : '' ?></label>
          <?php if ($k === 'tipo_acidente' && $editavel): ?>
            <select id="f-<?= e($k) ?>" name="f[<?= e($k) ?>]"><?php foreach (Sinan::TIPOS as $c => $t): $op = $c . ' - ' . $t; ?><option <?= $op === $v ? 'selected' : '' ?>><?= e($op) ?></option><?php endforeach ?></select>
          <?php else: ?>
            <input type="text" id="f-<?= e($k) ?>" name="f[<?= e($k) ?>]" value="<?= e($v) ?>" maxlength="200" <?= $editavel ? '' : 'readonly' ?>>
          <?php endif ?></div>
        <?php endforeach ?>
        </div>
        <?php if ($editavel): ?>
        <div class="acoes nao-imprimir">
          <button class="btn sm" name="acao" value="salvar">Salvar rascunho</button>
          <?php if (Auth::pode('sinan.enviar', $u)): ?><button class="btn pri sm" name="acao" value="enviar">Salvar e enviar ao SINAN (<?= e(Pontes::modo('sinan')) ?>)</button><?php endif ?>
        </div>
        <?php endif ?>
      </form>
      <p class="aviso-ia">No modo simulado, o envio valida os campos obrigatórios e devolve um número fictício (prefixo SIM). Nenhum dado vai ao Ministério da Saúde.</p>
    </section>
    <?php
    Visao::rodape();
    exit;
}

$lista = db()->query('SELECT n.*, o.protocolo, o.animal_grupo, o.municipio FROM notificacoes_sinan n JOIN ocorrencias o ON o.id = n.ocorrencia_id ORDER BY n.id DESC LIMIT 300')->fetchAll();
$semFicha = db()->query("SELECT o.id, o.protocolo, o.animal_grupo, o.encerrado_em FROM ocorrencias o WHERE o.status = 'encerrada' AND NOT EXISTS (SELECT 1 FROM notificacoes_sinan n WHERE n.ocorrencia_id = o.id) ORDER BY o.encerrado_em DESC LIMIT 50")->fetchAll();
Visao::cabecalho('Notificações SINAN', $u, 'sinan');
?>
<?php if ($semFicha): ?>
<section class="card">
  <h2>Casos encerrados sem ficha</h2>
  <p class="mut peq" style="margin-top:0">Acidente por animal peçonhento é de notificação compulsória. Abra o caso e gere o rascunho.</p>
  <?php foreach ($semFicha as $s): ?><a class="chip" href="<?= e(url('central/ocorrencia.php?id=' . $s['id'])) ?>"><?= e($s['protocolo']) ?> · <?= e(Catalogo::grupo($s['animal_grupo'])) ?></a><?php endforeach ?>
</section>
<?php endif ?>
<section class="card">
  <?php if (!$lista): ?><div class="vazio-box">Nenhuma notificação ainda.</div><?php else: ?>
  <div class="scroll"><table>
    <thead><tr><th>Caso</th><th>Animal</th><th>Município</th><th>Situação</th><th>Número</th><th>Criada</th></tr></thead>
    <tbody><?php foreach ($lista as $n): ?>
      <tr class="link" data-href="<?= e(url('central/sinan.php?id=' . $n['id'])) ?>">
        <td><a href="<?= e(url('central/sinan.php?id=' . $n['id'])) ?>"><?= e($n['protocolo']) ?></a></td><td><?= e(Catalogo::grupo($n['animal_grupo'])) ?></td><td><?= e($n['municipio'] ?: '—') ?></td>
        <td><span class="pill <?= $n['status'] === 'enviada' ? 'st-acompanhamento' : 'st-recebida' ?>"><?= e($n['status']) ?></span></td>
        <td><?= e($n['numero'] ?? '—') ?></td><td class="peq"><?= e(data_br($n['criado_em'])) ?></td>
      </tr><?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>
<?php Visao::rodape(); ?>
