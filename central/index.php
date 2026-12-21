<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('painel');

$hoje = date('Y-m-d 00:00:00');
$cont = Ocorrencias::contarPorStatus();
$abertas = $cont['aguardando'] + $cont['recebida'] + $cont['acompanhamento'];
$tm = Indicadores::tempoMedioRecebimento();

Visao::cabecalho('Painel', $u, 'painel');
?>
<div id="aviso-nova" class="alerta aviso" hidden>Chegou um relato novo. <a href="<?= e(url('central/ocorrencias.php')) ?>">Abrir a fila</a></div>

<?php if ($u['perfil'] === 'hospital'):
    $pend = $u['unidade_id'] ? PreAvisos::daUnidade((int)$u['unidade_id'], true) : [];
    $est = Unidades::estoque()[(int)$u['unidade_id']] ?? [];
?>
  <div class="kpis">
    <div class="<?= $pend ? 'alerta-k' : '' ?>"><b><?= count($pend) ?></b><span>pré-avisos esperando resposta</span></div>
    <div><b><?= array_sum(array_column($est, 'ampolas')) ?></b><span>ampolas de soro registradas</span></div>
  </div>
  <div class="grid g2">
    <section class="card">
      <h2>Pré-avisos para <?= e($u['unidade_nome'] ?? 'sua unidade') ?></h2>
      <?php if (!$pend): ?><p class="mut">Nenhum pré-aviso pendente agora.</p>
      <?php else: foreach ($pend as $p): ?>
        <div class="card" style="box-shadow:none">
          <div class="acoes" style="justify-content:space-between"><b><?= e($p['protocolo']) ?> · <?= e(Catalogo::grupo($p['animal_grupo'])) ?></b><span class="mut peq"><?= e(Visao::tempoRelativo($p['criado_em'])) ?></span></div>
          <pre class="relato" style="white-space:pre-wrap;font:inherit;margin:8px 0"><?= e($p['resumo']) ?></pre>
          <a class="btn pri sm" href="<?= e(url('central/pre-avisos.php')) ?>">Responder</a>
        </div>
      <?php endforeach; endif ?>
    </section>
    <section class="card">
      <h2>Estoque de soro da unidade</h2>
      <?php if (!$est): ?><p class="mut">Nenhum soro registrado.</p><?php else: ?>
        <?php foreach ($est as $s => $q): ?><span class="chip <?= $q['ampolas'] ? 'ok' : 'zero' ?>"><?= e(Catalogo::SOROS[$s] ?? $s) ?>: <?= (int)$q['ampolas'] ?></span><?php endforeach ?>
      <?php endif ?>
      <p style="margin-top:12px"><a class="btn sm" href="<?= e(url('central/estoque.php')) ?>">Atualizar estoque</a></p>
    </section>
  </div>

<?php else: ?>
  <div class="kpis">
    <div class="<?= $cont['aguardando'] ? 'alerta-k' : '' ?>"><b><?= $cont['aguardando'] ?></b><span>aguardando a central</span></div>
    <div><b><?= $abertas ?></b><span>casos em aberto</span></div>
    <div><b><?= $tm !== null ? e(str_replace('.', ',', (string)$tm)) . ' min' : '—' ?></b><span>tempo médio até o recebimento</span></div>
    <div><b><?= Indicadores::camposIncompletos() ?></b><span>casos abertos com dado faltando</span></div>
    <div><b><?= Indicadores::preAvisosPendentes() ?></b><span>pré-avisos sem resposta</span></div>
    <?php if (Auth::pode('sinan.ver', $u)): ?><div><b><?= Indicadores::sinanPendentes() ?></b><span>encerrados sem notificação SINAN</span></div><?php endif ?>
  </div>

  <div class="grid g-oc">
    <section class="card">
      <div class="acoes" style="justify-content:space-between"><h2 style="margin:0">Fila da central</h2><a class="btn sm" href="<?= e(url('central/ocorrencias.php')) ?>">Ver todas</a></div>
      <?php $fila = Ocorrencias::listar(['status' => 'abertas'], 12); ?>
      <?php if (!$fila): ?><div class="vazio-box">Nenhum caso em aberto.</div><?php else: ?>
      <div class="scroll"><table>
        <thead><tr><th>Protocolo</th><th>Animal</th><th>Município</th><th>Status</th><th>Chegou</th></tr></thead>
        <tbody>
        <?php foreach ($fila as $o): ?>
          <tr class="link <?= $o['status'] === 'aguardando' ? 'nova' : '' ?>" data-href="<?= e(url('central/ocorrencia.php?id=' . $o['id'])) ?>">
            <td><a href="<?= e(url('central/ocorrencia.php?id=' . $o['id'])) ?>"><b><?= e($o['protocolo']) ?></b></a><br><span class="mut peq"><?= e($o['canal']) ?></span></td>
            <td><?= e(Catalogo::grupo($o['animal_grupo'])) ?><?php if (($o['campos']['animal']['f'] ?? '') === 'incerto'): ?><?= Visao::pilulaBandeira('incerto') ?><?php endif ?></td>
            <td><?= e($o['municipio'] ?: '—') ?></td>
            <td><?= Visao::pilulaStatus($o['status']) ?></td>
            <td class="peq"><?= e(Visao::tempoRelativo($o['criado_em'])) ?></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table></div>
      <?php endif ?>
    </section>

    <div class="grid">
      <section class="card">
        <h2>Casos por animal (todos)</h2>
        <?= Indicadores::barras(Indicadores::porGrupo(), 'g', fn($g) => Catalogo::grupo($g)) ?>
      </section>
      <section class="card">
        <h2>Soro baixo ou zerado (demonstração)</h2>
        <?php $baixo = Indicadores::estoqueBaixo(); ?>
        <?php if (!$baixo): ?><p class="mut">Nenhuma unidade com estoque baixo.</p><?php else: ?>
          <ul class="peq" style="margin:0;padding-left:18px">
          <?php foreach ($baixo as $b): ?><li><?= e($b['nome']) ?>: <?= e(Catalogo::SOROS[$b['soro']] ?? $b['soro']) ?> · <b><?= (int)$b['ampolas'] ?></b> ampola(s)</li><?php endforeach ?>
          </ul>
        <?php endif ?>
        <p class="mut peq" style="margin-bottom:0">Estoques fictícios das unidades de demonstração. Os hospitais reais não têm estoque divulgado.</p>
      </section>
      <section class="card">
        <h2>Contexto nacional</h2>
        <?php $n = Indicadores::NACIONAL; ?>
        <p class="peq" style="margin:0 0 6px"><b><?= number_format($n['acidentes'], 0, ',', '.') ?></b> acidentes por animais peçonhentos no Brasil em <?= e($n['ano']) ?>, sendo <b><?= number_format($n['escorpiao'], 0, ',', '.') ?></b> por escorpião. Dos <?= $n['obitos_escorpiao'] ?> óbitos por escorpião, <?= $n['obitos_escorpiao_0a9'] ?> foram de crianças de 0 a 9 anos.</p>
        <p class="mut peq" style="margin:0">Fonte: <?= e($n['fonte']) ?>. Dado público oficial, não vem do sistema.</p>
      </section>
    </div>
  </div>
<?php endif ?>
<?php Visao::rodape(); ?>
