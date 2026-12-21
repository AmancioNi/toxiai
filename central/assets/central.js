/* Central ToxiAi: comportamentos leves, sem bibliotecas. */
(() => {
  const base = document.querySelector('meta[name=base]')?.content || '/';
  const $ = (s, r = document) => r.querySelector(s);

  // Menu no celular
  document.addEventListener('click', ev => {
    const lado = $('#lado');
    if (ev.target.closest('[data-menu]')) { lado?.classList.toggle('aberto'); return; }
    if (lado?.classList.contains('aberto') && !ev.target.closest('#lado')) lado.classList.remove('aberto');
  });

  // Linhas de tabela clicáveis
  document.addEventListener('click', ev => {
    const tr = ev.target.closest('tr[data-href]');
    if (tr && !ev.target.closest('a,button,input,select,form')) location.href = tr.dataset.href;
  });

  // Confirmação antes de ações importantes
  document.addEventListener('submit', ev => {
    const msg = ev.target.dataset.confirm;
    if (msg && !confirm(msg)) ev.preventDefault();
  });

  // Preenche login de demonstração
  document.addEventListener('click', ev => {
    const b = ev.target.closest('[data-demo]');
    if (!b) return;
    $('#email').value = b.dataset.demo;
    $('#senha').value = b.dataset.senha;
    $('#senha').focus();
  });

  // Aviso de novas ocorrências (consulta leve a cada 10 s)
  const badge = $('#badge-novas');
  if (badge) {
    let ultimo = null;
    const tick = async () => {
      try {
        const r = await fetch(base + 'api/central/resumo.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (r.status === 401) { location.reload(); return; }
        if (!r.ok) return;
        const d = await r.json();
        badge.hidden = !d.aguardando;
        badge.textContent = d.aguardando;
        if (ultimo !== null && d.ultimo_id > ultimo) {
          document.title = '(' + d.aguardando + ') ' + document.title.replace(/^\(\d+\) /, '');
          const aviso = $('#aviso-nova');
          if (aviso) aviso.hidden = false;
          if (document.body.dataset.autoRefresh) location.reload();
        }
        ultimo = d.ultimo_id;
      } catch (e) { /* sem rede: tenta de novo depois */ }
    };
    tick();
    setInterval(tick, 10000);
  }
})();
