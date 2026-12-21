<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('integracoes.ver');

$modo = Pontes::modo('cnes');
$res = null;
$erro = null;
$codigo = texto_limpo($_GET['cnes'] ?? '', 10);
$mun = texto_limpo($_GET['municipio'] ?? '', 60);
$munCod = preg_match('/^\d+$/', $mun) || $modo !== 'dados_abertos' ? $mun : (string)(Regiao::localizar($mun)['ibge'] ?? '');
if ($codigo !== '') {
    $r = Pontes::chamar('cnes', 'buscarPorCodigo', ['cnes' => $codigo], fn() => Pontes::cnes()->buscarPorCodigo($codigo));
    $r['ok'] ? ($res = $r['dados'] ? [$r['dados']] : []) : ($erro = $r['erro']);
} elseif ($mun !== '' && $munCod === '') {
    $erro = 'Cidade não reconhecida ou repetida em mais de um estado. Escreva com a sigla, por exemplo Montes Claros/MG.';
} elseif ($mun !== '') {
    $r = Pontes::chamar('cnes', 'listarPorMunicipio', ['municipio' => $munCod], fn() => Pontes::cnes()->listarPorMunicipio($munCod));
    $r['ok'] ? ($res = $r['dados']) : ($erro = $r['erro']);
}

Visao::cabecalho('Consulta CNES', $u, 'cnes');
?>
<div class="alerta <?= $modo === 'dados_abertos' ? 'info' : 'aviso' ?>">
  <?php if ($modo === 'dados_abertos'): ?>Modo <b>dados abertos</b>: consulta a API pública do Ministério da Saúde (dados reais de estabelecimentos, só leitura). Casos e estoques de demonstração são fictícios.
  <?php else: ?>Modo <b>simulado</b>: responde com as unidades cadastradas no sistema (lista PESA). Para consultar o CNES real, troque <code>'cnes' => 'dados_abertos'</code> em app/config.php.<?php endif ?>
</div>
<div class="grid g2">
  <form class="card" method="get"><h2>Por código CNES</h2>
    <div class="campo"><label for="cnes">Código (7 dígitos)</label><input type="text" id="cnes" name="cnes" inputmode="numeric" maxlength="10" value="<?= e($codigo) ?>" placeholder="<?= $modo === 'dados_abertos' ? '0000000' : '9000011' ?>"></div>
    <button class="btn pri">Consultar</button></form>
  <form class="card" method="get"><h2>Por município</h2>
    <div class="campo"><label for="municipio"><?= $modo === 'dados_abertos' ? 'Cidade e estado, ou código IBGE' : 'Nome do município' ?></label>
    <input type="text" id="municipio" name="municipio" maxlength="60" value="<?= e($mun) ?>" placeholder="<?= $modo === 'dados_abertos' ? 'Montes Claros/MG' : 'Montes Claros' ?>"></div>
    <button class="btn pri">Listar</button></form>
</div>
<?php if ($erro): ?><div class="alerta erro" style="margin-top:16px"><?= e($erro) ?></div><?php endif ?>
<?php if ($res !== null): ?>
<section class="card" style="margin-top:16px">
  <h2>Resultado</h2>
  <?php if (!$res): ?><p class="mut">Nenhum estabelecimento encontrado.</p><?php else: ?>
  <div class="scroll"><table><thead><tr><th>CNES</th><th>Nome</th><th>Endereço</th><th>Telefone</th><th>Fonte</th></tr></thead><tbody>
  <?php foreach ($res as $r): ?><tr><td><?= e($r['cnes']) ?></td><td><?= e($r['nome']) ?><br><span class="mut peq"><?= e($r['tipo'] ?? '') ?></span></td><td class="peq"><?= e($r['endereco'] ?? '—') ?></td><td class="peq"><?= e($r['telefone'] ?? '—') ?></td><td class="peq mut"><?= e($r['fonte']) ?></td></tr><?php endforeach ?>
  </tbody></table></div>
  <?php endif ?>
</section>
<?php endif ?>
<?php Visao::rodape(); ?>
