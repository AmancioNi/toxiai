<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('mapa');

$grupo = (string)($_GET['grupo'] ?? 'escorpiao');
if (!Catalogo::grupoProcurado($grupo)) $grupo = 'escorpiao';
$uf = strtoupper((string)($_GET['uf'] ?? ''));
if (!isset(Regiao::UFS[$uf])) $uf = '';
$origem = ($i = (int)($_GET['ibge'] ?? 0)) ? Regiao::porIbge($i) : null;
if ($origem && $uf !== '' && $origem['uf'] !== $uf) $origem = null;
$r = Unidades::proximas($grupo, $origem, 8);
$res = $origem ? ['origem' => $origem, 'unidades' => array_map(fn($l) => Unidades::publico($l['unidade'], $l['soros'], $l['km']), $r['lista'])] : null;
$animais = ['escorpiao' => 'Escorpião', 'serpente' => 'Serpente não identificada', 'jararaca' => 'Jararaca', 'cascavel' => 'Cascavel', 'coral' => 'Coral-verdadeira',
            'aranha' => 'Aranha não identificada', 'armadeira' => 'Aranha-armadeira', 'aranha-marrom' => 'Aranha-marrom', 'lagarta' => 'Taturana (lagarta)'];

Visao::cabecalho('Mapa de soro', $u, 'mapa');
?>
<form class="filtros card" method="get" id="f-mapa">
  <div><label for="grupo">Animal</label><select id="grupo" name="grupo">
    <?php foreach ($animais as $k => $n): ?><option value="<?= e($k) ?>" <?= $k === $grupo ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach ?>
  </select></div>
  <div><label for="uf">Estado</label><select id="uf" name="uf"><option value="">Brasil inteiro</option>
    <?php $o = Regiao::UFS; asort($o); foreach ($o as $k => $n): ?><option value="<?= e($k) ?>" <?= $k === $uf ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach ?>
  </select></div>
  <div><label for="ibge">Cidade</label><select id="ibge" name="ibge"><option value="">Todas</option>
    <?php if ($uf) foreach (Regiao::daUf($uf) as $m): ?><option value="<?= (int)$m['ibge'] ?>" <?= $origem && $origem['ibge'] === (int)$m['ibge'] ? 'selected' : '' ?>><?= e($m['nome']) ?></option><?php endforeach ?>
  </select></div>
  <button class="btn pri">Ver</button>
</form>
<div class="grid g-oc">
  <section class="card">
    <h2><?= $origem ? 'Perto de ' . e($origem['nome']) : ($uf ? e(Regiao::UFS[$uf]) : 'Brasil') ?></h2>
    <div class="mapa-cx" id="mapa-cx"><svg class="mapa-svg" id="mapa-br" viewBox="0 0 896 896" role="img" aria-label="Mapa com os hospitais de referência da lista oficial"></svg></div>
    <p class="mut peq">Verde: atende <?= e(mb_strtolower(implode(' ou ', array_map(fn($s) => Catalogo::ATENDE[$s], Catalogo::atendimentosDoGrupo($grupo))))) ?> segundo a lista oficial. Cinza: está na lista, mas para outros acidentes. Clique em um estado para aproximar ou em um hospital para ver os dados. No 3D do Brasil, colunas mais altas têm mais hospitais.</p>
  </section>
  <section class="card">
    <h2><?= $origem ? 'Hospitais mais próximos' : 'Hospitais de referência' ?></h2>
    <div class="alerta aviso">A lista não informa se há soro em estoque agora. Confirme por telefone antes de encaminhar.</div>
    <?php if (!$origem): ?>
      <p><b><?= number_format(Unidades::totalReais(), 0, ',', '.') ?></b> hospitais e unidades reais na lista. Escolha o estado e a cidade para ver os mais próximos.</p>
    <?php elseif (!$r['lista']): ?><p>Nenhum hospital da lista atende esse acidente.</p>
    <?php else: foreach ($r['lista'] as $n => $l): ?>
      <div style="padding:8px 0;border-bottom:1px solid var(--line)"><b><?= $n + 1 ?>. <?= Visao::hospital($l) ?></div>
    <?php endforeach; endif ?>
    <p class="mut peq">Distância em linha reta a partir do centro do município. Fonte: <a href="<?= e(Catalogo::FONTE_URL) ?>" target="_blank" rel="noopener"><?= e(Catalogo::FONTE) ?></a>. Municípios e contornos: IBGE.</p>
  </section>
</div>
<script src="<?= e(url('assets/brasil.js')) ?>?v=1"></script><script src="<?= e(url('assets/mapa-soro.js')) ?>?v=6"></script><script src="<?= e(url('assets/mapa-3d.js')) ?>?v=3"></script>
<script>
(() => {
  const f = document.getElementById('f-mapa'), cx = document.getElementById('mapa-cx');
  TXMapa.montar(cx, {grupo: <?= json_encode($grupo) ?>, uf: <?= json_encode($uf) ?>, res: <?= json_encode($res, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>}, u => { if (u !== f.uf.value) { f.uf.value = u; f.ibge.value = ''; f.submit(); } });
  f.uf.addEventListener('change', () => { f.ibge.value = ''; f.submit(); });
  f.grupo.addEventListener('change', () => f.submit()); f.ibge.addEventListener('change', () => f.submit());
})();
</script>
<?php Visao::rodape(); ?>
