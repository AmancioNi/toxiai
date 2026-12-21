<?php
declare(strict_types=1);
/*
 * POST /api/relatos.php  — o cidadão envia o relato conferido.
 *   JSON: {relato, campos:{idade:{v,f},...}, canal?}  ou  multipart com campo "dados" (JSON) + "foto" (opcional)
 *   Resposta: {protocolo, token}
 * GET  /api/relatos.php?protocolo=TX-00001&token=...  — acompanha o status e as mensagens da central.
 */
require __DIR__ . '/_publico.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $o = Ocorrencias::buscarPorProtocolo((string)($_GET['protocolo'] ?? ''), (string)($_GET['token'] ?? ''));
    if (!$o) json_saida(['erro' => 'nao_encontrado'], 404);
    $msgs = array_map(fn($e) => ['hora' => hora_br($e['criado_em']), 'em' => $e['criado_em'], 'texto' => $e['texto']], Ocorrencias::eventos((int)$o['id'], true));
    $destino = null;
    foreach (PreAvisos::daOcorrencia((int)$o['id']) as $p) if ($p['status'] === 'ciente') $destino = ['nome' => $p['unidade_nome'], 'telefone' => $p['unidade_tel'], 'soro' => PreAvisos::sorosConfirmados((int)$p['unidade_id'], (string)$o['animal_grupo']), 'confirmado_em' => hora_br((string)$p['respondido_em'])];
    json_saida([
        'protocolo' => $o['protocolo'],
        'status' => $o['status'],
        'status_texto' => Catalogo::STATUS[$o['status']],
        'mensagens' => $msgs,
        'destino' => $destino,
        'aviso' => 'Em emergência real, ligue 192.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_saida(['erro' => 'metodo'], 405);

$chave = 'relato:' . ip_cliente();
if (limite_excedido($chave, (int)cfg('relatos_por_hora_ip', 12), 3600)) {
    json_saida(['erro' => 'limite', 'mensagem' => 'Muitos envios deste aparelho. Em emergência, ligue 192.'], 429);
}

$ehMultipart = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/');
$d = $ehMultipart ? (json_decode((string)($_POST['dados'] ?? ''), true) ?: []) : json_entrada();
$relato = texto_limpo($d['relato'] ?? '', 4000);
$campos = is_array($d['campos'] ?? null) ? $d['campos'] : Extrator::extrair($relato);
$canal = in_array($d['canal'] ?? 'site', ['site', 'telefone'], true) ? $d['canal'] ?? 'site' : 'site';
if ($relato === '' && empty(array_filter(array_map(fn($c) => $c['v'] ?? '', $campos)))) {
    json_saida(['erro' => 'vazio', 'mensagem' => 'Conte o que aconteceu antes de enviar.'], 422);
}

// Foto opcional: só JPG, PNG ou WEBP, verificada pelo conteúdo, salva fora do acesso público.
$foto = null;
if ($ehMultipart && isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['foto'];
    $max = (int)cfg('foto_max_mb', 4) * 1024 * 1024;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > $max) json_saida(['erro' => 'foto', 'mensagem' => 'A foto precisa ter até ' . cfg('foto_max_mb', 4) . ' MB.'], 422);
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$ext) json_saida(['erro' => 'foto', 'mensagem' => 'Envie a foto em JPG, PNG ou WEBP.'], 422);
    $pasta = TX_RAIZ . '/data/fotos';
    if (!is_dir($pasta)) mkdir($pasta, 0750, true);
    $foto = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$pasta/$foto")) json_saida(['erro' => 'foto', 'mensagem' => 'Não foi possível salvar a foto.'], 500);
}

limite_registrar($chave);
$r = Ocorrencias::criar($campos, $relato, $canal, $foto);
if (($d['metodo'] ?? '') === 'ia') {
    $voz = ($d['modo'] ?? '') === 'voz';
    Ocorrencias::evento($r['id'], 'ia', ($voz ? 'Relato gravado por voz e transcrito pela IA (Whisper, Groq). ' : '') . 'Resumo organizado pela IA (GPT-OSS, Groq) e conferido pela pessoa antes do envio.', false, null);
}if ($foto) Ocorrencias::evento($r['id'], 'foto', 'A pessoa anexou uma foto do animal para ajudar na identificação.', false, null);
json_saida(['protocolo' => $r['protocolo'], 'token' => $r['token'], 'status_texto' => Catalogo::STATUS['aguardando']], 201);
