<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('integracoes.ver');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['perfil'] === 'admin') {
    csrf_verificar();
    $s = (string)($_POST['sistema'] ?? '');
    $teste = ['grupo' => 'escorpiao', 'protocolo' => 'TESTE', 'resumo' => 'Teste de conexão'];
    $r = match ($s) {
        'sinan' => Pontes::chamar('sinan', 'teste.consultarNotificacao', ['numero' => 'SIM0000000'], fn() => Pontes::sinan()->consultarNotificacao('SIM0000000')),
        'ciatox' => Pontes::chamar('ciatox', 'teste.teleconsultoria', $teste, fn() => Pontes::ciatox()->solicitarTeleconsultoria($teste)),
        'regulacao' => Pontes::chamar('regulacao', 'teste.consultarChamado', ['chamado' => 'SIM192-0-00'], fn() => Pontes::regulacao()->consultarChamado('SIM192-' . base_convert((string)time(), 10, 36) . '-00')),
        'cnes' => Pontes::modo('cnes') === 'dados_abertos'
            ? Pontes::chamar('cnes', 'teste.listarPorMunicipio', ['codigo_municipio' => '355030', 'limite' => 3], fn() => Pontes::cnes()->listarPorMunicipio('355030', 3))
            : Pontes::chamar('cnes', 'teste.buscarPorCodigo', ['cnes' => '9000011'], fn() => Pontes::cnes()->buscarPorCodigo('9000011')),
        default => ['ok' => false, 'erro' => 'Sistema desconhecido.'],
    };
    flash($r['ok'] ? 'Teste de ' . $s . ' respondeu.' : 'Teste de ' . $s . ' falhou: ' . $r['erro'], $r['ok'] ? 'ok' : 'erro');
    redirecionar('central/integracoes.php');
}

$sis = (string)($_GET['sistema'] ?? '');
$st = db()->prepare('SELECT l.*, o.protocolo FROM integracao_log l LEFT JOIN ocorrencias o ON o.id = l.ocorrencia_id' . ($sis ? ' WHERE l.sistema = ?' : '') . ' ORDER BY l.id DESC LIMIT 60');
$st->execute($sis ? [$sis] : []);
$log = $st->fetchAll();
$tot = [];
foreach (db()->query('SELECT sistema, COUNT(*) n, SUM(sucesso) ok, MAX(criado_em) ult FROM integracao_log GROUP BY sistema') as $r) $tot[$r['sistema']] = $r;

Visao::cabecalho('Integrações', $u, 'integracoes');
?>
<p class="mut" style="margin-top:0">Cada sistema do governo tem uma "ponte": a central conversa com uma interface, e a implementação (simulada, dados abertos ou real) é escolhida em <code>app/config.php</code>. Toda chamada fica registrada abaixo com o que foi enviado e o que voltou.</p>
<div class="grid g2">
<?php foreach (Pontes::SISTEMAS as $k => [$nome, $desc, $modos]): $m = Pontes::modo($k); $t = $tot[$k] ?? null; ?>
  <section class="card">
    <div class="acoes" style="justify-content:space-between"><h2 style="margin:0"><?= e($nome) ?></h2>
      <span class="pill <?= $m === 'simulado' ? 'st-recebida' : 'st-acompanhamento' ?>"><?= e($m === 'dados_abertos' ? 'dados abertos (real)' : $m) ?></span></div>
    <p class="peq mut"><?= e($desc) ?>. Modos possíveis: <?= e(implode(', ', $modos)) ?>.</p>
    <p class="peq"><?= $t ? (int)$t['n'] . ' chamada(s), ' . (int)$t['ok'] . ' com sucesso · última em ' . e(data_br($t['ult'])) : 'Nenhuma chamada ainda.' ?></p>
    <div class="acoes">
      <a class="btn sm" href="?sistema=<?= e($k) ?>">Ver log</a>
      <?php if ($u['perfil'] === 'admin'): ?><form method="post"><?= csrf_campo() ?><input type="hidden" name="sistema" value="<?= e($k) ?>"><button class="btn sm">Testar ponte</button></form><?php endif ?>
    </div>
  </section>
<?php endforeach ?>
</div>
<section class="card" style="margin-top:16px">
  <div class="acoes" style="justify-content:space-between"><h2 style="margin:0">Log de chamadas<?= $sis ? ' · ' . e(Pontes::SISTEMAS[$sis][0] ?? $sis) : '' ?></h2><?php if ($sis): ?><a class="btn sm" href="?">Ver todos</a><?php endif ?></div>
  <?php if (!$log): ?><div class="vazio-box">Nenhuma chamada registrada.</div><?php endif ?>
  <?php foreach ($log as $l): ?>
  <details style="padding:8px 0;border-bottom:1px solid var(--line)">
    <summary><span class="pill <?= $l['sucesso'] ? 'st-acompanhamento' : 'st-aguardando' ?>"><?= $l['sucesso'] ? 'ok' : 'falhou' ?></span>
      <?= e(Pontes::SISTEMAS[$l['sistema']][0] ?? $l['sistema']) ?> · <?= e($l['operacao']) ?> <span class="mut peq">· <?= e($l['modo']) ?> · <?= (int)$l['duracao_ms'] ?> ms · <?= e(data_br($l['criado_em'])) ?><?= $l['protocolo'] ? ' · ' . e($l['protocolo']) : '' ?></span></summary>
    <div class="grid g2"><div><b class="peq">Enviado</b><pre class="json"><?= e($l['requisicao']) ?></pre></div><div><b class="peq">Resposta</b><pre class="json"><?= e($l['resposta']) ?></pre></div></div>
  </details>
  <?php endforeach ?>
</section>
<?php Visao::rodape(); ?>
