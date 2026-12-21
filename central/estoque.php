<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('estoque.ver');

$podeTudo = $u['perfil'] === 'admin';
$podePropria = Auth::pode('estoque.editar_propria', $u) && $u['unidade_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $uid = (int)($_POST['unidade_id'] ?? 0);
    if (!$podeTudo && !($podePropria && $uid === (int)$u['unidade_id'])) { flash('Você só pode atualizar o estoque da sua unidade.', 'erro'); redirecionar('central/estoque.php'); }
    foreach (Catalogo::SOROS as $s => $_) {
        if (isset($_POST['soro'][$s]) && $_POST['soro'][$s] !== '') Unidades::salvarEstoque($uid, $s, (int)$_POST['soro'][$s], (int)$u['id']);
    }
    flash('Estoque da unidade de demonstração atualizado.');
    redirecionar('central/estoque.php');
}

$unidades = Unidades::demo();
$est = Unidades::estoque();
Visao::cabecalho('Estoque de soro', $u, 'estoque');
?>
<section class="card">
  <p class="mut peq" style="margin-top:0">Demonstração: cada unidade atualizaria o próprio estoque. Só as unidades fictícias aparecem aqui, porque não existe fonte pública com a quantidade de soro dos hospitais reais.</p>
  <div class="scroll"><table class="estq">
    <thead><tr><th>Unidade</th><?php foreach (Catalogo::SOROS as $s => $nome): ?><th title="<?= e($nome) ?>" style="text-align:center"><?= e($s) ?></th><?php endforeach ?><th>Atualizado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($unidades as $un): $id = (int)$un['id']; $edit = $podeTudo || ($podePropria && $id === (int)$u['unidade_id']);
        $ult = max(array_merge([''], array_column($est[$id] ?? [], 'atualizado_em'))); ?>
      <tr>
        <td><b><?= e($un['nome']) ?></b><br><span class="mut peq"><?= e($un['municipio']) ?> · CNES <?= e($un['cnes']) ?><?= $un['referencia_soro'] ? ' · referência' : '' ?></span></td>
        <?php if ($edit): ?>
          <?php foreach (Catalogo::SOROS as $s => $nome): ?><td class="n"><input form="f<?= $id ?>" type="number" min="0" max="9999" name="soro[<?= e($s) ?>]" value="<?= isset($est[$id][$s]) ? (int)$est[$id][$s]['ampolas'] : '' ?>" aria-label="<?= e($nome) ?> em <?= e($un['nome']) ?>"></td><?php endforeach ?>
          <td class="peq"><?= e(data_br($ult ?: null)) ?></td>
          <td><form id="f<?= $id ?>" method="post"><?= csrf_campo() ?><input type="hidden" name="unidade_id" value="<?= $id ?>"><button class="btn pri sm">Salvar</button></form></td>
        <?php else: ?>
          <?php foreach (Catalogo::SOROS as $s => $nome): $q = $est[$id][$s]['ampolas'] ?? null; ?><td class="n"><?= $q === null ? '<span class="mut">·</span>' : ($q === 0 ? '<span class="chip zero">0</span>' : (int)$q) ?></td><?php endforeach ?>
          <td class="peq"><?= e(data_br($ult ?: null)) ?></td><td></td>
        <?php endif ?>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <p class="peq mut"><?php foreach (Catalogo::SOROS as $s => $n): ?><b><?= e($s) ?></b> <?= e($n) ?> · <?php endforeach ?></p>
</section>
<?php Visao::rodape(); ?>
