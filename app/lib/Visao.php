<?php
declare(strict_types=1);

/* Layout das páginas da central. */
final class Visao
{
    public static function cabecalho(string $titulo, ?array $u = null, string $ativo = ''): void
    {
        $menu = [
            ['index.php', 'painel', 'Painel', 'painel'],
            ['ocorrencias.php', 'ocorrencias', 'Ocorrências', 'ocorrencias.ver'],
            ['pre-avisos.php', 'pre-avisos', 'Pré-avisos', 'pre_aviso.responder'],
            ['estoque.php', 'estoque', 'Estoque de soro', 'estoque.ver'],
            ['mapa.php', 'mapa', 'Mapa de soro', 'mapa'],
            ['sinan.php', 'sinan', 'Notificações SINAN', 'sinan.ver'],
            ['indicadores.php', 'indicadores', 'Indicadores', 'indicadores'],
            ['cnes.php', 'cnes', 'Consulta CNES', 'integracoes.ver'],
            ['integracoes.php', 'integracoes', 'Integrações', 'integracoes.ver'],
            ['usuarios.php', 'usuarios', 'Usuários', 'usuarios'],
            ['auditoria.php', 'auditoria', 'Auditoria', 'auditoria'],
        ];
        $css = url('central/assets/central.css') . '?v=' . @filemtime(TX_RAIZ . '/central/assets/central.css');
        $js = url('central/assets/central.js') . '?v=' . @filemtime(TX_RAIZ . '/central/assets/central.js');
        ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="base" content="<?= e(url('')) ?>">
<title><?= e($titulo) ?> · Central ToxiAi</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%230b6e78'/><path d='M9 17l5 5 9-12' stroke='white' stroke-width='3.5' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="<?= e($css) ?>">
<script src="<?= e($js) ?>" defer></script>
</head>
<body class="<?= $u ? 'logado' : 'publico' ?>">
<div class="faixa">Ambiente de demonstração com casos fictícios. Em emergência real, ligue <a href="tel:192">192</a>.</div>
<?php if ($u): ?>
<div class="app">
  <aside class="lado" id="lado">
    <a class="marca" href="<?= e(url('central/')) ?>"><span class="logo">Tx</span><span><b>ToxiAi</b><small>Central</small></span></a>
    <nav>
      <?php foreach ($menu as [$arq, $id, $rot, $perm]):
          if (!Auth::pode($perm, $u)) continue; ?>
        <a href="<?= e(url('central/' . $arq)) ?>" class="<?= $ativo === $id ? 'on' : '' ?>"><?= e($rot) ?><?php if ($id === (Auth::pode('ocorrencias.ver', $u) ? 'ocorrencias' : 'pre-avisos')): ?><span class="badge" id="badge-novas" hidden></span><?php endif ?></a>
      <?php endforeach ?>
    </nav>
    <div class="quem">
      <b><?= e($u['nome']) ?></b>
      <span><?= e(Auth::PERFIS[$u['perfil']] ?? $u['perfil']) ?><?= $u['unidade_nome'] ? ' · ' . e($u['unidade_nome']) : '' ?></span>
      <div class="quem-acoes"><a href="<?= e(url('central/perfil.php')) ?>">Minha senha</a>
      <form method="post" action="<?= e(url('central/logout.php')) ?>"><?= csrf_campo() ?><button class="lnk">Sair</button></form></div>
    </div>
  </aside>
  <main class="conteudo">
    <header class="topo"><button class="menu-btn" type="button" data-menu aria-label="Abrir menu">☰</button><h1><?= e($titulo) ?></h1></header>
    <?php foreach (flash() ?? [] as $f): ?><div class="alerta <?= e($f['t']) ?>"><?= e($f['m']) ?></div><?php endforeach ?>
<?php else: ?>
<main class="solo">
<?php endif;
    }

    public static function rodape(?array $u = null): void
    {
        if (Auth::usuario()) echo '</main></div>'; else echo '</main>';
        echo '<footer class="rod">ToxiAi · protótipo para o 1º Hackathon Tech Girls · Casos, pessoas e estoques são fictícios. Hospitais: lista pública do Ministério da Saúde; nenhum deles recebe dados deste sistema. A central não faz diagnóstico nem substitui profissionais de saúde.</footer></body></html>';
    }

    /** Linha de um hospital real (item de Unidades::proximas). O <b> do nome já vem aberto por quem chama. */
    public static function hospital(array $l): string
    {
        $un = $l['unidade'];
        $h = e($un['nome']) . '</b> <span class="mut peq">· ' . e($un['municipio'] . '/' . $un['uf']) . ' · ' . ($l['km'] < 1 ? 'no município' : 'cerca de ' . (int)$l['km'] . ' km') . '</span><br>'
            . '<span class="peq">' . e($un['endereco'] ?: 'Endereço não informado') . ' · ' . e($un['telefone'] ?: 'telefone não informado') . '</span><br>';
        foreach ($l['soros'] as $s) $h .= '<span class="chip ok">' . e(Catalogo::ATENDE[$s]) . '</span>';
        foreach (Unidades::avisos($un) as $a) $h .= '<br><span class="mut peq">' . e($a) . '</span>';
        return $h;
    }

    public static function pilulaStatus(string $s): string
    {
        return '<span class="pill st-' . e($s) . '">' . e(Catalogo::STATUS[$s] ?? $s) . '</span>';
    }

    public static function pilulaBandeira(string $b): string
    {
        return '<span class="flag fl-' . e($b) . '">' . e(Catalogo::BANDEIRAS[$b] ?? $b) . '</span>';
    }

    public static function tempoRelativo(string $dt): string
    {
        $min = (int)floor((time() - strtotime($dt)) / 60);
        if ($min < 1) return 'agora';
        if ($min < 60) return "há $min min";
        $h = intdiv($min, 60);
        if ($h < 24) return "há {$h} h";
        return data_br($dt, false);
    }
}
