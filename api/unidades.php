<?php
declare(strict_types=1);
/*
 * GET /api/unidades.php?animal=escorpiao&ibge=3143302        (ou &local=Montes Claros/MG)
 * Hospitais reais da lista oficial (PESA) para aquele animal, do mais perto para o mais longe, em linha reta.
 * Não há informação de estoque: a pessoa sempre precisa confirmar.
 */
require __DIR__ . '/_publico.php';
$animal = texto_limpo($_GET['animal'] ?? '', 120);
$grupo = Catalogo::grupoProcurado($animal) || isset(Catalogo::GRUPOS[$animal]) ? $animal : Catalogo::grupoDoTexto($animal);
$local = texto_limpo($_GET['local'] ?? '', 120);
$ibge = (int)($_GET['ibge'] ?? 0);
$origem = $ibge ? Regiao::porIbge($ibge) : Regiao::localizar($local);
$duvida = !$origem && $local !== '' ? array_map(fn($m) => ['ibge' => (int)$m['ibge'], 'nome' => $m['nome'] . '/' . $m['uf']], Regiao::candidatos($local)) : [];
$at = Catalogo::atendimentosDoGrupo($grupo);
$r = Unidades::proximas($grupo, $origem, max(1, min(10, (int)($_GET['limite'] ?? 5))));
json_saida([
    'grupo' => $grupo,
    'tem_soro' => (bool)$at,
    'atendimentos' => array_map(fn($s) => Catalogo::ATENDE[$s], $at),
    'origem' => $origem,
    'duvida' => $duvida,
    'unidades' => array_map(fn($l) => Unidades::publico($l['unidade'], $l['soros'], $l['km']), $r['lista']),
    'fonte' => Catalogo::FONTE,
    'fonte_url' => Catalogo::FONTE_URL,
    'aviso' => 'A lista não informa se há soro em estoque agora. Confirme por telefone ou pelo 192. Quem indica o soro e o destino é a equipe de saúde.',
]);
