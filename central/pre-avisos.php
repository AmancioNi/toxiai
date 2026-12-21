<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir();
if (!Auth::pode('pre_aviso.responder', $u) && !Auth::pode('pre_aviso.enviar', $u)) Auth::exigir('pre_aviso.responder');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    if (!Auth::pode('pre_aviso.responder', $u)) { flash('Sem permissão.', 'erro'); redirecionar('central/pre-avisos.php'); }
    $erro = PreAvisos::responder((int)$_POST['id'], (string)$_POST['status'], (string)($_POST['resposta'] ?? ''), $u);
    flash($erro ?? 'Resposta enviada à central.', $erro ? 'erro' : 'ok');
    redirecionar('central/pre-avisos.php');
}

// Hospital vê a própria unidade. Admin escolhe a unidade.
$unidades = Unidades::demo();
$unidadeId = $u['perfil'] === 'hospital' ? (int)$u['unidade_id'] : (int)($_GET['unidade'] ?? ($unidades[0]['id'] ?? 0));
$lista = $unidadeId ? PreAvisos::daUnidade($unidadeId) : [];

Visao::cabecalho('Pré-avisos', $u, 'pre-avisos');
?>
<?php if ($u['perfil'] !== 'hospital'): ?>
<form class="filtros card" method="get"><div><label for="unidade">Unidade</label><select id="unidade" name="unidade" onchange="this.form.submit()">
  <?php foreach ($unidades as $un): ?><option value="<?= (int)$un['id'] ?>" <?= (int)$un['id'] === $unidadeId ? 'selected' : '' ?>><?= e($un['nome']) ?></option><?php endforeach ?>
</select></div><noscript><button class="btn">Ver</button></noscript></form>
<?php endif ?>
<div id="aviso-nova" class="alerta aviso" hidden>Chegou um pré-aviso novo. <a href="">Atualizar</a></div>
<section class="card">
  <p class="mut peq" style="margin-top:0">A central avisa a unidade antes de a pessoa chegar, com o resumo conferido. Confira o estoque e confirme se tem o soro. A pessoa vê na hora que o hospital confirmou e para onde ir. A decisão de usar o soro continua sendo da equipe médica.</p>
  <?php if (!$lista): ?><div class="vazio-box">Nenhum pré-aviso para esta unidade.</div><?php endif ?>
  <?php foreach ($lista as $p): ?>
  <div class="card" style="box-shadow:none">
    <div class="acoes" style="justify-content:space-between">
      <b><a href="<?= e(url('central/ocorrencia.php?id=' . $p['ocorrencia_id'])) ?>"><?= e($p['protocolo']) ?></a> · <?= e(Catalogo::grupo($p['animal_grupo'])) ?></b>
      <span><span class="pill <?= $p['status'] === 'enviado' ? 'st-aguardando' : ($p['status'] === 'ciente' ? 'st-acompanhamento' : 'st-encerrada') ?>"><?= e(PreAvisos::STATUS[$p['status']]) ?></span> <span class="mut peq"><?= e(data_br($p['criado_em'])) ?></span></span>
    </div>
    <pre class="relato" style="white-space:pre-wrap;font:inherit;margin:10px 0"><?= e($p['resumo']) ?></pre>
    <?php $sor = PreAvisos::sorosDaUnidade($unidadeId, (string)$p['animal_grupo']); if ($sor): ?>
    <p class="peq" style="margin:0 0 10px"><b>Soros de referência para este animal, no estoque desta unidade:</b>
      <?php foreach ($sor as $i => $s): ?><?= $i ? ' · ' : ' ' ?><span class="<?= $s['ampolas'] > 0 ? '' : 'mut' ?>"><?= e($s['soro']) ?>: <b><?= (int)$s['ampolas'] ?></b> ampola<?= $s['ampolas'] === 1 ? '' : 's' ?></span><?php endforeach ?>
    </p>
    <?php endif ?>
    <?php if ($p['status'] === 'enviado' && Auth::pode('pre_aviso.responder', $u)): ?>
    <form method="post" class="acoes"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <input type="text" name="resposta" maxlength="300" placeholder="Observação (opcional): leito, equipe, falta de soro…" style="flex:1;min-width:220px" aria-label="Observação">
      <button class="btn pri sm" name="status" value="ciente">Temos o soro, pode vir</button>
      <button class="btn sm" name="status" value="sem_soro">Sem soro / não podemos receber</button>
    </form>
    <?php elseif ($p['resposta']): ?><p class="peq mut" style="margin:0">Resposta: <?= e($p['resposta']) ?></p><?php endif ?>
  </div>
  <?php endforeach ?>
</section>
<?php Visao::rodape(); ?>
