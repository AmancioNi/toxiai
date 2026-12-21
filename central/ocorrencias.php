<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('ocorrencias.ver');

$f = [
    'status' => (string)($_GET['status'] ?? 'abertas'),
    'grupo' => (string)($_GET['grupo'] ?? ''),
    'municipio' => (string)($_GET['municipio'] ?? ''),
    'busca' => texto_limpo($_GET['busca'] ?? '', 60),
];
$lista = Ocorrencias::listar($f);
$municipios = db()->query("SELECT DISTINCT municipio FROM ocorrencias WHERE municipio IS NOT NULL AND municipio <> '' ORDER BY municipio")->fetchAll(PDO::FETCH_COLUMN);

Visao::cabecalho('Ocorrências', $u, 'ocorrencias');
?>
<div id="aviso-nova" class="alerta aviso" hidden>Chegou um relato novo. <a href="">Atualizar a lista</a></div>
<form class="filtros card" method="get">
  <div><label for="status">Status</label><select id="status" name="status">
    <option value="abertas" <?= $f['status'] === 'abertas' ? 'selected' : '' ?>>Em aberto</option>
    <option value="" <?= $f['status'] === '' ? 'selected' : '' ?>>Todos</option>
    <?php foreach (Catalogo::STATUS as $k => $r): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach ?>
  </select></div>
  <div><label for="grupo">Animal</label><select id="grupo" name="grupo"><option value="">Todos</option>
    <?php foreach (Catalogo::GRUPOS as $k => $g): ?><option value="<?= e($k) ?>" <?= $f['grupo'] === $k ? 'selected' : '' ?>><?= e($g[0]) ?></option><?php endforeach ?>
  </select></div>
  <div><label for="municipio">Município</label><select id="municipio" name="municipio"><option value="">Todos</option>
    <?php foreach ($municipios as $m): ?><option <?= $f['municipio'] === $m ? 'selected' : '' ?>><?= e($m) ?></option><?php endforeach ?>
  </select></div>
  <div style="flex:1"><label for="busca">Protocolo ou palavra do relato</label><input type="search" id="busca" name="busca" value="<?= e($f['busca']) ?>" placeholder="TX-00001, escorpião…"></div>
  <div><button class="btn pri">Filtrar</button></div>
</form>

<section class="card">
  <p class="mut peq" style="margin-top:0"><?= count($lista) ?> caso(s). A lista avisa quando chega um relato novo. A ordem é por status e chegada: a central define a prioridade, o sistema não faz triagem.</p>
  <?php if (!$lista): ?><div class="vazio-box">Nenhum caso com esses filtros.</div><?php else: ?>
  <div class="scroll"><table>
    <thead><tr><th>Protocolo</th><th>Animal</th><th>Idade</th><th>Município</th><th>Prioridade</th><th>Status</th><th>Destino</th><th>Chegou</th></tr></thead>
    <tbody>
    <?php foreach ($lista as $o): $c = $o['campos']; ?>
      <tr class="link <?= $o['status'] === 'aguardando' ? 'nova' : '' ?>" data-href="<?= e(url('central/ocorrencia.php?id=' . $o['id'])) ?>">
        <td><a href="<?= e(url('central/ocorrencia.php?id=' . $o['id'])) ?>"><b><?= e($o['protocolo']) ?></b></a><br><span class="mut peq"><?= e($o['canal']) ?><?= $o['foto'] ? ' · com foto' : '' ?></span></td>
        <td><?= e(Catalogo::grupo($o['animal_grupo'])) ?><?php if (($c['animal']['f'] ?? '') === 'incerto'): ?><?= Visao::pilulaBandeira('incerto') ?><?php endif ?></td>
        <td><?= e(($c['idade']['v'] ?? '') ?: '—') ?></td>
        <td><?= e($o['municipio'] ?: '—') ?></td>
        <td><span class="pill pr-<?= e($o['prioridade']) ?>"><?= e(Catalogo::PRIORIDADES[$o['prioridade']] ?? '') ?></span></td>
        <td><?= Visao::pilulaStatus($o['status']) ?></td>
        <td class="peq"><?= e($o['unidade_nome'] ?? '—') ?></td>
        <td class="peq" title="<?= e(data_br($o['criado_em'])) ?>"><?= e(Visao::tempoRelativo($o['criado_em'])) ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table></div>
  <?php endif ?>
</section>
<?php Visao::rodape(); ?>
