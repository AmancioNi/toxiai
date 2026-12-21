<?php
declare(strict_types=1);
/*
 * POST /api/transcrever.php (multipart, campo "audio") → {texto}
 * Transcreve a voz com Whisper pela Groq. O áudio não é guardado: o PHP apaga o arquivo temporário ao fim do pedido.
 * GET  /api/transcrever.php → {ia, voz} diz ao site se a IA e a gravação estão ligadas.
 */
require __DIR__ . '/_publico.php';
$voz = IA::ligada() && (bool)cfg('groq.voz', true);
if ($_SERVER['REQUEST_METHOD'] === 'GET') json_saida(['ia' => IA::ligada(), 'voz' => $voz]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_saida(['erro' => 'metodo'], 405);
if (!$voz) json_saida(['erro' => 'desligada', 'mensagem' => 'A gravação de voz está desligada. Digite o relato.'], 503);

$chave = 'ia-voz:' . ip_cliente();
if (limite_excedido($chave, (int)cfg('groq.audios_por_hora_ip', 20), 3600)) {
    json_saida(['erro' => 'limite', 'mensagem' => 'Muitas gravações deste aparelho. Digite o relato. Em emergência, ligue 192.'], 429);
}
$f = $_FILES['audio'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] < 500) json_saida(['erro' => 'audio', 'mensagem' => 'Não recebi o áudio. Tente gravar de novo ou digite o relato.'], 422);
if ($f['size'] > 10 * 1024 * 1024) json_saida(['erro' => 'audio', 'mensagem' => 'O áudio ficou grande demais. Grave até 1 minuto.'], 422);

// Confere o tipo pelo conteúdo do arquivo, não pelo nome.
$mime = function_exists('finfo_open') ? (string)finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : '';
$tipos = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'video/ogg' => 'ogg', 'application/ogg' => 'ogg',
          'audio/mp4' => 'm4a', 'video/mp4' => 'mp4', 'audio/x-m4a' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav',
          'audio/x-wav' => 'wav', 'audio/wave' => 'wav', 'audio/vnd.wave' => 'wav'];
$ext = $tipos[$mime] ?? null;
if (!$ext) json_saida(['erro' => 'audio', 'mensagem' => 'Formato de áudio não aceito. Tente de novo ou digite o relato.'], 422);

limite_registrar($chave);
$texto = IA::transcrever($f['tmp_name'], 'relato.' . $ext, $mime);
@unlink($f['tmp_name']);
if ($texto === null) json_saida(['erro' => 'ia', 'mensagem' => 'Não consegui transformar o áudio em texto agora. Digite o relato.'], 502);
if ($texto === '') json_saida(['erro' => 'mudo', 'mensagem' => 'Não deu para ouvir nada no áudio. Fale mais perto do microfone ou digite.'], 422);
json_saida(['texto' => $texto]);