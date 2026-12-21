<?php
declare(strict_types=1);
require __DIR__ . '/../app/central.php';
$u = Auth::exigir('auditoria');
$lista = db()->query('SELECT a.*, u.nome FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id ORDER BY a.id DESC LIMIT 300')->fetchAll();
Visao::cabecalho('Auditoria', $u, 'auditoria');
?>
<section class="card">
  <p class="mut peq" style="margin-top:0">Últimas 300 ações: entradas, tentativas falhas, mudanças de status, estoque, pré-avisos, notificações e exportações.</p>
  <div class="scroll"><table>
    <thead><tr><th>Quando</th><th>Quem</th><th>Ação</th><th>Alvo</th><th>Detalhes</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($lista as $a): ?>
      <tr class="peq"><td><?= e(data_br($a['criado_em'])) ?></td><td><?= e($a['nome'] ?? '—') ?></td><td><b><?= e($a['acao']) ?></b></td><td><?= e($a['alvo'] ?? '') ?></td><td><?= e($a['detalhes'] ?? '') ?></td><td class="mut"><?= e($a['ip']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table></div>
</section>
<?php Visao::rodape(); ?>
