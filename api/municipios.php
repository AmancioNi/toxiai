<?php
declare(strict_types=1);
/* GET /api/municipios.php?uf=MG → municípios do estado (IBGE), para o seletor. */
require __DIR__ . '/_publico.php';
$uf = strtoupper(texto_limpo($_GET['uf'] ?? '', 2));
if (!isset(Regiao::UFS[$uf])) json_saida(['erro' => 'uf'], 422);
json_saida(['uf' => $uf, 'municipios' => array_map(fn($m) => [(int)$m['ibge'], $m['nome']], Regiao::daUf($uf))]);
