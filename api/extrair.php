<?php
declare(strict_types=1);
/*
 * POST /api/extrair.php {texto} → campos com a dúvida preservada.
 * Com a chave da Groq, a IA organiza o relato; sem chave, com falha ou acima do limite, usa as regras.
 * Resposta: {campos, metodo: "ia"|"regras", duvidas: [trechos exatos], rotulos}
 */
require __DIR__ . '/_publico.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_saida(['erro' => 'metodo'], 405);
$t = texto_limpo(json_entrada()['texto'] ?? '', 4000);
if ($t === '') json_saida(['erro' => 'vazio'], 422);

$ia = null;
$chave = 'ia-texto:' . ip_cliente();
if (IA::ligada() && !limite_excedido($chave, (int)cfg('groq.pedidos_por_hora_ip', 40), 3600)) {
    limite_registrar($chave);
    $ia = IA::organizar($t);
}
json_saida($ia
    ? ['campos' => $ia['campos'], 'metodo' => 'ia', 'duvidas' => $ia['duvidas'], 'rotulos' => Catalogo::CAMPOS]
    : ['campos' => Extrator::extrair($t), 'metodo' => 'regras', 'duvidas' => [], 'rotulos' => Catalogo::CAMPOS]);