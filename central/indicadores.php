<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('indicadores');

$arqPublico = TX_RAIZ . '/data/tabnet.json';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    if (($_POST['acao'] ?? '') === 'remover') { @unlink($arqPublico); flash('Série pública removida.'); redirecionar('central/indicadores.php'); }
    $f = $_FILES['csv'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 1024 * 1024) { flash('Envie um arquivo CSV de até 1 MB.', 'erro'); redirecionar('central/indicadores.php'); }
    $txt = (string)file_get_contents($f['tmp_name']);
    if (!mb_check_encoding($txt, 'UTF-8')) $txt = mb_convert_encoding($txt, 'UTF-8', 'ISO-8859-1'); // TabNet exporta em Latin-1
    $linhas = [];
    foreach (preg_split('/\r\n|\r|\n/', $txt) as $l) {
        $cols = str_getcsv($l, str_contains($l, ';') ? ';' : ',');
        if (count($cols) < 2) continue;
        $rot = trim((string)$cols[0], " \"\t");
        $val = trim((string)end($cols), " \"\t");
        $val = str_replace('.', '', $val);
        if ($rot === '' || !preg_match('/^\d+$/', $val) || stripos($rot, 'total') === 0) continue;
        $linhas[] = ['m' => mb_substr($rot, 0, 60), 'n' => (int)$val];
        if (count($linhas) >= 40) break;
    }
    if (!$linhas) { flash('Não encontrei linhas no formato "rótulo;valor". Exporte do TabNet como CSV (separador ";").', 'erro'); redirecionar('central/indicadores.php'); }
    file_put_contents($arqPublico, json_encode(['titulo' => texto_limpo($_POST['titulo'] ?? 'Série pública importada', 120), 'fonte' => texto_limpo($_POST['fonte'] ?? '', 200), 'linhas' => $linhas, 'em' => agora()], JSON_UNESCAPED_UNICODE));
    Auditoria::registrar((int)$u['id'], 'importar_tabnet', null, count($linhas) . ' linhas');
    flash('Série pública importada com ' . count($linhas) . ' linhas.');
    redirecionar('central/indicadores.php');
}

$periodos = ['7' => 'Últimos 7 dias', '30' => 'Últimos 30 dias', '365' => 'Último ano', '' => 'Tudo'];
$p = (string)($_GET['p'] ?? '30');
if (!isset($periodos[$p])) $p = '30';
$desde = $p !== '' ? date('Y-m-d H:i:s', strtotime("-$p days")) : null;

$st = db()->prepare('SELECT campos, status, criado_em, recebido_em, encerrado_em FROM ocorrencias' . ($desde ? ' WHERE criado_em >= ?' : ''));
$st->execute($desde ? [$desde] : []);
$todos = $st->fetchAll();
$faixas = ['0 a 9 anos' => 0, '10 a 19' => 0, '20 a 39' => 0, '40 a 59' => 0, '60 ou mais' => 0, 'Não informada' => 0];
$incertos = 0;
foreach ($todos as $r) {
    $c = json_decode($r['campos'], true) ?: [];
    $i = (int)preg_replace('/\D/', '', $c['idade']['v'] ?? '');
    $k = ($c['idade']['v'] ?? '') === '' ? 'Não informada' : ($i < 10 ? '0 a 9 anos' : ($i < 20 ? '10 a 19' : ($i < 40 ? '20 a 39' : ($i < 60 ? '40 a 59' : '60 ou mais'))));
    $faixas[$k]++;
    if (($c['animal']['f'] ?? '') === 'incerto') $incertos++;
}
$publico = is_file($arqPublico) ? json_decode((string)file_get_contents($arqPublico), true) : null;
$tm = Indicadores::tempoMedioRecebimento($desde);

Visao::cabecalho('Indicadores', $u, 'indicadores');
?>
<form class="filtros" method="get">
  <div><label for="p">Período</label><select id="p" name="p" onchange="this.form.submit()"><?php foreach ($periodos as $k => $r): ?><option value="<?= e($k) ?>" <?= $k === $p ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach ?></select></div>
  <noscript><button class="btn">Ver</button></noscript>
  <?php if (Auth::pode('exportar', $u)): ?><a class="btn" href="<?= e(url('central/exportar.php?p=' . $p)) ?>">Baixar casos (CSV, sem dados pessoais)</a><?php endif ?>
</form>
<div class="kpis">
  <div><b><?= count($todos) ?></b><span>relatos no período</span></div>
  <div><b><?= $tm !== null ? e(str_replace('.', ',', (string)$tm)) . ' min' : '—' ?></b><span>tempo médio até o recebimento</span></div>
  <div><b><?= $incertos ?></b><span>com animal relatado com dúvida</span></div>
  <div><b><?= Indicadores::sinanPendentes() ?></b><span>encerrados sem notificação SINAN</span></div>
</div>
<div class="grid g3">
  <section class="card"><h2>Por animal</h2><?= Indicadores::barras(Indicadores::porGrupo($desde), 'g', fn($g) => Catalogo::grupo($g)) ?></section>
  <section class="card"><h2>Por município</h2><?= Indicadores::barras(Indicadores::porMunicipio($desde), 'm', fn($m) => $m) ?></section>
  <section class="card"><h2>Por faixa etária</h2><?= Indicadores::barras(array_map(fn($k, $n) => ['f' => $k, 'n' => $n], array_keys($faixas), $faixas), 'f', fn($f) => $f) ?></section>
</div>
<p class="mut peq">Indicadores calculados sobre os casos fictícios do sistema.</p>

<section class="card">
  <h2>Dados públicos oficiais</h2>
  <?php $n = Indicadores::NACIONAL; ?>
  <div class="kpis">
    <div><b><?= number_format($n['acidentes'], 0, ',', '.') ?></b><span>acidentes no Brasil em <?= e($n['ano']) ?></span></div>
    <div><b><?= number_format($n['escorpiao'], 0, ',', '.') ?></b><span>por escorpião</span></div>
    <div><b><?= $n['obitos_escorpiao_0a9'] ?> de <?= $n['obitos_escorpiao'] ?></b><span>óbitos por escorpião em crianças de 0 a 9 anos</span></div>
  </div>
  <p class="mut peq">Fonte: <?= e($n['fonte']) ?>.</p>

  <h3>Série do TabNet / DATASUS</h3>
  <?php if ($publico): ?>
    <p class="peq"><b><?= e($publico['titulo']) ?></b><?= $publico['fonte'] ? ' · Fonte: ' . e($publico['fonte']) : '' ?> <span class="mut">(importado em <?= e(data_br($publico['em'])) ?>)</span></p>
    <?= Indicadores::barras($publico['linhas'], 'm', fn($m) => $m) ?>
    <form method="post" style="margin-top:8px"><?= csrf_campo() ?><input type="hidden" name="acao" value="remover"><button class="lnk peq">Remover esta série</button></form>
  <?php else: ?>
    <p class="peq">Importe uma tabela do TabNet (SINAN, "Acidente por animais peçonhentos"), por exemplo casos por município ou por ano, exportada em CSV. A central mostra o gráfico ao lado dos casos do sistema.</p>
  <?php endif ?>
  <form method="post" enctype="multipart/form-data" class="filtros" style="margin-top:10px"><?= csrf_campo() ?>
    <div><label for="titulo">Título</label><input type="text" id="titulo" name="titulo" maxlength="120" placeholder="Casos por ano, Brasil"></div>
    <div><label for="fonte">Fonte</label><input type="text" id="fonte" name="fonte" maxlength="200" placeholder="SINAN/TabNet, acesso em 12/2026"></div>
    <div><label for="csv">Arquivo CSV</label><input type="file" id="csv" name="csv" accept=".csv,text/csv" required></div>
    <div><button class="btn">Importar</button></div>
  </form>
  <p class="peq"><a href="https://datasus.saude.gov.br/informacoes-de-saude-tabnet/" target="_blank" rel="noopener">Abrir o TabNet (DATASUS)</a></p>
</section>
<?php Visao::rodape(); ?>
