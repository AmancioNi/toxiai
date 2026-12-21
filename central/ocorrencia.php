<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir();

$id = (int)($_GET['id'] ?? 0);
$o = Ocorrencias::buscar($id);
if (!$o) { http_response_code(404); Visao::cabecalho('Caso não encontrado', $u); echo '<div class="card">Caso não encontrado.</div>'; Visao::rodape(); exit; }

// Hospital só vê casos destinados à própria unidade.
$podeVer = Auth::pode('ocorrencias.ver', $u)
    || (Auth::pode('ocorrencias.ver_destino', $u) && $u['unidade_id']
        && ((int)$o['unidade_destino_id'] === (int)$u['unidade_id']
            || in_array((int)$u['unidade_id'], array_map(fn($p) => (int)$p['unidade_id'], PreAvisos::daOcorrencia($id)), true)));
if (!$podeVer) Auth::exigir('ocorrencias.ver');
$edita = Auth::pode('ocorrencias.editar', $u);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $acao = (string)($_POST['acao'] ?? '');
    $volta = 'central/ocorrencia.php?id=' . $id;
    $exigeEdicao = ['status', 'prioridade', 'mensagem', 'nota', 'campo', 'pedir', 'desfecho', 'indicar'];
    if (in_array($acao, $exigeEdicao, true) && !$edita) { flash('Seu perfil não pode alterar este caso.', 'erro'); redirecionar($volta); }

    switch ($acao) {
        case 'status':
            Ocorrencias::mudarStatus($o, (string)$_POST['novo'], $u);
            flash('Status atualizado. A pessoa vê a mudança no site.');
            break;
        case 'prioridade':
            $p = (string)$_POST['prioridade'];
            if (isset(Catalogo::PRIORIDADES[$p])) {
                db()->prepare('UPDATE ocorrencias SET prioridade = ? WHERE id = ?')->execute([$p, $id]);
                Ocorrencias::evento($id, 'prioridade', 'Prioridade definida pela central: ' . Catalogo::PRIORIDADES[$p], false, (int)$u['id']);
                flash('Prioridade registrada.');
            }
            break;
        case 'mensagem':
            $t = texto_limpo($_POST['texto'] ?? '', 500);
            if ($t !== '') { Ocorrencias::evento($id, 'mensagem', $t, true, (int)$u['id']); Auditoria::registrar((int)$u['id'], 'mensagem', $o['protocolo']); flash('Mensagem enviada para a pessoa.'); }
            break;
        case 'pedir':
            $k = (string)$_POST['campo'];
            if (isset(Catalogo::CAMPOS[$k])) {
                Ocorrencias::evento($id, 'mensagem', 'A central pede: se souber, informe ' . mb_strtolower(Catalogo::CAMPOS[$k]) . '.', true, (int)$u['id']);
                flash('Pedido de informação enviado para a pessoa.');
            }
            break;
        case 'nota':
            $t = texto_limpo($_POST['texto'] ?? '', 1000);
            if ($t !== '') { Ocorrencias::evento($id, 'nota', $t, false, (int)$u['id']); flash('Nota interna registrada.'); }
            break;
        case 'campo':
            Ocorrencias::completarCampo($o, (string)$_POST['campo'], (string)$_POST['valor'], $u);
            flash('Campo atualizado.');
            break;
        case 'desfecho':
            $t = texto_limpo($_POST['texto'] ?? '', 200);
            db()->prepare('UPDATE ocorrencias SET desfecho = ? WHERE id = ?')->execute([$t ?: null, $id]);
            Ocorrencias::evento($id, 'nota', 'Desfecho registrado: ' . ($t ?: '(vazio)'), false, (int)$u['id']);
            flash('Desfecho registrado.');
            break;
        case 'pre_aviso':
            if (!Auth::pode('pre_aviso.enviar', $u)) { flash('Sem permissão.', 'erro'); break; }
            $erro = PreAvisos::enviar($o, (int)$_POST['unidade_id'], $u);
            flash($erro ?? 'Pré-aviso enviado. A unidade vê o resumo no painel dela.', $erro ? 'erro' : 'ok');
            break;
        case 'indicar':
            $erro = Ocorrencias::indicar($o, (int)($_POST['hospital_id'] ?? 0), $u);
            flash($erro ?? 'Hospital indicado. A pessoa vê o nome e o telefone no site. O hospital não foi avisado.', $erro ? 'erro' : 'ok');
            break;
        case 'samu':            if (!Auth::pode('samu', $u)) { flash('Sem permissão.', 'erro'); break; }
            $caso = ['protocolo' => $o['protocolo'], 'resumo' => Ocorrencias::resumo($o), 'grupo' => $o['animal_grupo'], 'prioridade_central' => $o['prioridade']];
            $r = Pontes::chamar('regulacao', 'abrirChamado', $caso, fn() => Pontes::regulacao()->abrirChamado($caso), $id);
            if ($r['ok']) {
                Ocorrencias::evento($id, 'integracao', 'SAMU 192 (' . Pontes::modo('regulacao') . '): chamado ' . $r['dados']['chamado'] . '. ' . $r['dados']['mensagem'], false, (int)$u['id']);
                flash('Chamado aberto: ' . $r['dados']['chamado'] . '. ' . $r['dados']['mensagem']);
            } else flash($r['erro'], 'erro');
            break;
        case 'samu_consultar':
            if (!Auth::pode('samu', $u)) break;
            $ch = texto_limpo($_POST['chamado'] ?? '', 40);
            $r = Pontes::chamar('regulacao', 'consultarChamado', ['chamado' => $ch], fn() => Pontes::regulacao()->consultarChamado($ch), $id);
            if ($r['ok']) { Ocorrencias::evento($id, 'integracao', 'SAMU 192: ' . $r['dados']['mensagem'], false, (int)$u['id']); flash($r['dados']['mensagem']); }
            else flash($r['erro'], 'erro');
            break;
        case 'ciatox':
            if (!Auth::pode('ciatox', $u)) { flash('Sem permissão.', 'erro'); break; }
            $caso = ['protocolo' => $o['protocolo'], 'grupo' => $o['animal_grupo'], 'idade' => $o['campos']['idade']['v'] ?? '', 'local' => $o['campos']['local']['v'] ?? '', 'tempo' => $o['campos']['tempo']['v'] ?? ''];
            $r = Pontes::chamar('ciatox', 'solicitarTeleconsultoria', $caso, fn() => Pontes::ciatox()->solicitarTeleconsultoria($caso), $id);
            if ($r['ok']) {
                $d = $r['dados'];
                Ocorrencias::evento($id, 'integracao', 'CIATox (' . Pontes::modo('ciatox') . ') protocolo ' . $d['protocolo'] . ': ' . $d['orientacao']
                    . ($d['soros_referencia'] ? ' Soros de referência (decisão médica): ' . implode(', ', $d['soros_referencia']) . '.' : ''), false, (int)$u['id']);
                flash('Teleconsultoria registrada na linha do tempo.');
            } else flash($r['erro'], 'erro');
            break;
        case 'sinan':
            if (!Auth::pode('sinan.rascunho', $u)) { flash('Sem permissão.', 'erro'); break; }
            $nid = Sinan::criarRascunho($o, $u);
            redirecionar('central/sinan.php?id=' . $nid);
        case 'foto_revisao':
            if (!Auth::pode('foto.revisar', $u)) break;
            $rev = (string)($_POST['revisao'] ?? '');
            $grupo = (string)($_POST['grupo'] ?? '');
            if ($rev === 'confirmada' && isset(Catalogo::GRUPOS[$grupo])) {
                db()->prepare('UPDATE ocorrencias SET foto_revisao = ?, animal_grupo = ? WHERE id = ?')->execute(['confirmada', $grupo, $id]);
                Ocorrencias::evento($id, 'foto', 'Foto revisada pela central: compatível com ' . Catalogo::grupo($grupo) . ' (revisão humana, não é diagnóstico).', false, (int)$u['id']);
            } elseif ($rev === 'inconclusiva') {
                db()->prepare('UPDATE ocorrencias SET foto_revisao = ? WHERE id = ?')->execute(['inconclusiva', $id]);
                Ocorrencias::evento($id, 'foto', 'Foto revisada pela central: inconclusiva.', false, (int)$u['id']);
            }
            flash('Revisão da foto registrada.');
            break;
    }
    redirecionar($volta);
}

$c = $o['campos'];
$eventos = Ocorrencias::eventos($id);
$pre = PreAvisos::daOcorrencia($id);
$sug = Ocorrencias::unidadesSugeridas($o);
$sinan = Sinan::daOcorrencia($id);
$chamados = [];
foreach ($eventos as $ev) if (preg_match('/chamado (SIM192-[a-z0-9]+-\d+)/', $ev['texto'], $m)) $chamados[] = $m[1];
$preUnidades = array_map(fn($p) => (int)$p['unidade_id'], array_filter($pre, fn($p) => $p['status'] !== 'sem_soro'));

Visao::cabecalho($o['protocolo'] . ' · ' . Catalogo::grupo($o['animal_grupo']), $u, Auth::pode('ocorrencias.ver', $u) ? 'ocorrencias' : 'pre-avisos');
?>
<div class="acoes" style="margin-bottom:14px">
  <?= Visao::pilulaStatus($o['status']) ?>
  <span class="pill pr-<?= e($o['prioridade']) ?>">Prioridade: <?= e(Catalogo::PRIORIDADES[$o['prioridade']]) ?></span>
  <span class="mut peq">Chegou <?= e(data_br($o['criado_em'])) ?> pelo canal <?= e($o['canal']) ?><?= $o['operador_nome'] ? ' · Responsável: ' . e($o['operador_nome']) : '' ?></span>
</div>

<div class="grid g-oc">
  <div class="grid">
    <section class="card">
      <h2>Ficha conferida pela pessoa</h2>
      <dl class="ficha" style="margin:0">
        <?php foreach (Catalogo::CAMPOS as $k => $rot): $v = $c[$k]['v'] ?? ''; $b = $c[$k]['f'] ?? 'ausente'; ?>
        <div>
          <dt><?= e($rot) ?></dt>
          <dd style="margin:0">
            <?= $v !== '' ? e($v) : '<span class="vazio">não informado</span>' ?><?= Visao::pilulaBandeira($b) ?>
            <?php if ($edita && $o['status'] !== 'encerrada'): ?>
            <details style="margin-top:4px"><summary class="peq mut">Completar ou pedir</summary>
              <form method="post" class="acoes" style="margin-top:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="campo"><input type="hidden" name="campo" value="<?= e($k) ?>">
                <input type="text" name="valor" value="<?= e($v) ?>" maxlength="160" style="max-width:260px" aria-label="Novo valor para <?= e($rot) ?>"><button class="btn sm">Salvar</button></form>
              <?php if ($b === 'ausente' || $b === 'incerto'): ?>
              <form method="post" style="margin-top:6px"><?= csrf_campo() ?><input type="hidden" name="acao" value="pedir"><input type="hidden" name="campo" value="<?= e($k) ?>"><button class="lnk peq">Pedir esta informação à pessoa</button></form>
              <?php endif ?>
            </details>
            <?php endif ?>
          </dd>
        </div>
        <?php endforeach ?>
      </dl>
    </section>

    <section class="card">
      <h2>Relato original</h2>
      <p class="relato"><?= nl2br(e($o['relato'] ?: '—')) ?></p>
      <p class="aviso-ia">Os campos acima foram extraídos do relato preservando a dúvida ("acho que", "uns") e conferidos pela própria pessoa antes do envio. Nada foi inventado; o sistema não faz diagnóstico nem triagem.</p>
    </section>

    <?php if ($o['foto']): ?>
    <section class="card">
      <h2>Foto enviada pela pessoa</h2>
      <img class="foto-caso" src="<?= e(url('central/foto.php?id=' . $id)) ?>" alt="Foto do animal enviada no relato <?= e($o['protocolo']) ?>">
      <?php if ($o['foto_revisao']): ?><p class="peq">Revisão da central: <b><?= e($o['foto_revisao']) ?></b></p><?php endif ?>
      <?php if (Auth::pode('foto.revisar', $u) && !$o['foto_revisao']): ?>
      <form method="post" class="acoes" style="margin-top:8px"><?= csrf_campo() ?><input type="hidden" name="acao" value="foto_revisao">
        <select name="grupo" aria-label="Grupo compatível com a foto" style="max-width:220px"><?php foreach (Catalogo::GRUPOS as $k => $g): ?><option value="<?= e($k) ?>" <?= $k === $o['animal_grupo'] ? 'selected' : '' ?>><?= e($g[0]) ?></option><?php endforeach ?></select>
        <button class="btn sm" name="revisao" value="confirmada">Compatível com este grupo</button>
        <button class="btn sm" name="revisao" value="inconclusiva">Inconclusiva</button>
      </form>
      <p class="aviso-ia">A identificação automática por imagem entra na próxima etapa. Hoje a foto é revisada por uma pessoa da central e nunca fecha diagnóstico.</p>
      <?php endif ?>
    </section>
    <?php endif ?>

    <section class="card">
      <h2>Linha do tempo</h2>
      <ul class="linha-tempo">
        <?php foreach ($eventos as $ev): ?>
          <li class="<?= $ev['visivel_cidadao'] ? 'cid' : ($ev['tipo'] === 'integracao' ? 'int' : '') ?>">
            <time><?= e(data_br($ev['criado_em'])) ?></time>
            <?php if ($ev['visivel_cidadao']): ?><b>Para a pessoa:</b> <?php elseif ($ev['tipo'] === 'nota'): ?><b>Nota interna:</b> <?php endif ?>
            <?= e($ev['texto']) ?><?= $ev['usuario_nome'] ? ' <span class="mut">· ' . e($ev['usuario_nome']) . '</span>' : '' ?>
          </li>
        <?php endforeach ?>
      </ul>
    </section>
  </div>

  <div class="grid">
    <?php if ($edita): ?>
    <section class="card">
      <h2>Andamento</h2>
      <form method="post" class="acoes"><?= csrf_campo() ?><input type="hidden" name="acao" value="status">
        <?php foreach (['recebida' => 'Marcar como recebida', 'acompanhamento' => 'Iniciar acompanhamento', 'encerrada' => 'Encerrar caso'] as $s => $rot):
            if ($s === $o['status']) continue; ?>
          <button class="btn <?= $s === 'recebida' && $o['status'] === 'aguardando' ? 'pri' : '' ?> sm" name="novo" value="<?= e($s) ?>"><?= e($rot) ?></button>
        <?php endforeach ?>
      </form>
      <form method="post" class="acoes" style="margin-top:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="prioridade">
        <label for="prioridade" style="margin:0">Prioridade (decisão da central)</label>
        <select id="prioridade" name="prioridade" style="max-width:160px"><?php foreach (Catalogo::PRIORIDADES as $k => $r): ?><option value="<?= e($k) ?>" <?= $k === $o['prioridade'] ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach ?></select>
        <button class="btn sm">Salvar</button>
      </form>
      <?php if ($o['status'] === 'encerrada'): ?>
      <form method="post" style="margin-top:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="desfecho">
        <label for="desfecho">Desfecho</label><input type="text" id="desfecho" name="texto" maxlength="200" value="<?= e($o['desfecho'] ?? '') ?>">
        <button class="btn sm" style="margin-top:6px">Salvar desfecho</button></form>
      <?php endif ?>
    </section>
    <?php endif ?>

    <section class="card">
      <h2>Hospitais de referência para <?= e(mb_strtolower(Catalogo::grupo($o['animal_grupo']))) ?></h2>
      <?php $at = Catalogo::atendimentosDoGrupo($o['animal_grupo']); $munTxt = ($c['mun']['v'] ?? '') ?: (string)$o['municipio']; ?>
      <?php if (!$at): ?>
        <p class="peq">Não há soro de uso comum para este grupo. Qualquer unidade de saúde faz o primeiro atendimento.</p>
      <?php elseif (empty($sug['origem'])): $cand = Regiao::candidatos($munTxt); ?>
        <div class="alerta aviso"><?php if ($munTxt === ''): ?>Falta o município. Complete o campo na ficha (exemplo: Montes Claros/MG) para ver os hospitais mais próximos.
          <?php elseif ($cand): ?>Existe mais de um município com esse nome. Corrija o campo com o estado: <?= e(implode(', ', array_map(fn($m) => $m['nome'] . '/' . $m['uf'], $cand))) ?>.
          <?php else: ?>Município "<?= e($munTxt) ?>" não reconhecido. Corrija o campo na ficha (exemplo: Montes Claros/MG).<?php endif ?></div>
      <?php else: ?>
        <p class="mut peq" style="margin-top:0">Distância em linha reta a partir do centro de <?= e($sug['origem']['nome']) ?>. A lista oficial não informa estoque: <b>confirme por telefone</b>. Quem indica o soro é a equipe médica.</p>
        <?php foreach ($sug['lista'] as $s): $un = $s['unidade']; ?>
          <div style="padding:8px 0;border-bottom:1px solid var(--line)"><b><?= Visao::hospital($s) ?>
            <?php if ($edita && $o['status'] !== 'encerrada'): ?><br>
              <?php if ((int)$o['unidade_destino_id'] === (int)$un['id']): ?><span class="chip">indicado à pessoa</span>
              <?php else: ?><form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="acao" value="indicar"><input type="hidden" name="hospital_id" value="<?= (int)$un['id'] ?>"><button class="btn sm">Indicar à pessoa</button></form><?php endif ?>
            <?php endif ?>
          </div>
        <?php endforeach ?>
        <p class="mut peq">Fonte: <a href="<?= e(Catalogo::FONTE_URL) ?>" target="_blank" rel="noopener"><?= e(Catalogo::FONTE) ?></a>. <a href="<?= e(url('central/mapa.php?' . http_build_query(['grupo' => $o['animal_grupo'], 'uf' => $sug['origem']['uf'], 'ibge' => $sug['origem']['ibge']]))) ?>">Ver no mapa</a></p>
      <?php endif ?>
      <?php if (Auth::pode('pre_aviso.enviar', $u) && $o['status'] !== 'encerrada'): ?>
        <h3 style="margin-top:14px">Pré-aviso (demonstração)</h3>
        <p class="mut peq" style="margin-top:0">Hospitais reais não são avisados por este protótipo. Para mostrar o fluxo, use uma unidade fictícia:</p>
        <?php foreach (Unidades::demo() as $un): ?>
          <div style="padding:4px 0"><span class="peq"><?= e($un['nome']) ?></span>
          <?php if (in_array((int)$un['id'], $preUnidades, true)): ?><span class="chip">pré-aviso enviado</span>
          <?php else: ?><form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="acao" value="pre_aviso"><input type="hidden" name="unidade_id" value="<?= (int)$un['id'] ?>"><button class="btn sm">Enviar pré-aviso</button></form><?php endif ?></div>
        <?php endforeach ?>
      <?php endif ?>
      <?php if ($pre): ?>
        <h3 style="margin-top:14px">Pré-avisos</h3>
        <ul class="peq" style="margin:0;padding-left:18px">
          <?php foreach ($pre as $p): ?><li><?= e($p['unidade_nome']) ?>: <b><?= e(PreAvisos::STATUS[$p['status']]) ?></b><?= $p['resposta'] ? ' · ' . e($p['resposta']) : '' ?> <span class="mut">(<?= e(hora_br($p['criado_em'])) ?>)</span></li><?php endforeach ?>
        </ul>
      <?php endif ?>
    </section>

    <?php if (Auth::pode('samu', $u) || Auth::pode('ciatox', $u) || Auth::pode('sinan.rascunho', $u)): ?>
    <section class="card">
      <h2>Pontes com o SUS</h2>
      <div class="grid" style="gap:10px">
        <?php if (Auth::pode('samu', $u)): ?>
        <form method="post" data-confirm="Abrir chamado no SAMU (<?= e(Pontes::modo('regulacao')) ?>)?"><?= csrf_campo() ?><input type="hidden" name="acao" value="samu">
          <button class="btn red sm">Abrir chamado SAMU 192</button> <span class="mut peq">modo <?= e(Pontes::modo('regulacao')) ?></span></form>
        <?php foreach (array_unique($chamados) as $ch): ?>
          <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="samu_consultar"><input type="hidden" name="chamado" value="<?= e($ch) ?>"><button class="lnk peq">Consultar andamento do chamado <?= e($ch) ?></button></form>
        <?php endforeach ?>
        <?php endif ?>
        <?php if (Auth::pode('ciatox', $u)): ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="ciatox"><button class="btn sm">Pedir teleconsultoria ao CIATox</button> <span class="mut peq">modo <?= e(Pontes::modo('ciatox')) ?></span></form>
        <?php endif ?>
        <?php if (Auth::pode('sinan.rascunho', $u)): ?>
          <?php if ($sinan): ?>
            <a class="btn sm" href="<?= e(url('central/sinan.php?id=' . $sinan['id'])) ?>">Ficha SINAN: <?= e($sinan['status']) ?><?= $sinan['numero'] ? ' nº ' . e($sinan['numero']) : '' ?></a>
          <?php else: ?>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="sinan"><button class="btn sm">Gerar rascunho da ficha SINAN</button></form>
          <?php endif ?>
        <?php endif ?>
      </div>
      <p class="aviso-ia">No modo simulado nada sai do servidor: as respostas são fictícias e ficam registradas em Integrações.</p>
    </section>
    <?php endif ?>

    <?php if ($edita && $o['status'] !== 'encerrada'): ?>
    <section class="card">
      <h2>Mensagem para a pessoa</h2>
      <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="mensagem">
        <textarea name="texto" maxlength="500" required aria-label="Mensagem para a pessoa" placeholder="Ex.: Siga para o hospital indicado e ligue antes para confirmar o soro."></textarea>
        <button class="btn pri sm" style="margin-top:6px">Enviar ao site da pessoa</button></form>
      <form method="post" style="margin-top:12px"><?= csrf_campo() ?><input type="hidden" name="acao" value="nota">
        <label for="nota">Nota interna (a pessoa não vê)</label><textarea id="nota" name="texto" maxlength="1000" required></textarea>
        <button class="btn sm" style="margin-top:6px">Registrar nota</button></form>
    </section>
    <?php endif ?>
  </div>
</div>
<?php Visao::rodape(); ?>
