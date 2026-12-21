/* Mapa de soro: desenha o Brasil com os hospitais da lista oficial. Usado no site e na central. Depende de brasil.js. */
(function () {
  const B = window.TX_BR, NS = 'non-scaling-stroke';
  const PROCURA = { escorpiao: ['SAEsc'], serpente: ['SAB', 'SAC', 'SABC', 'SABL', 'SAEl'], jararaca: ['SAB', 'SABC'], cascavel: ['SAC', 'SABC'], coral: ['SAEl'],
    aranha: ['SAAr', 'SALox'], armadeira: ['SAAr'], 'aranha-marrom': ['SALox', 'SAAr'], lagarta: ['SALon'] };
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const masc = g => (PROCURA[g] || []).reduce((m, s) => m | 1 << B.soros.indexOf(s), 0);
  const P = (lng, lat) => [(lng - B.x0) * B.e, (B.y0 - lat) * B.e];
  const ufs = Object.entries(B.ufs).map(([k, v]) => [k, v.n]).sort((a, b) => a[1].localeCompare(b[1], 'pt-BR'));

  function caixa(x0, y0, x1, y1, folga, min) {
    const w = Math.max(x1 - x0, y1 - y0, min) * (1 + folga);
    return [(x0 + x1) / 2 - w / 2, (y0 + y1) / 2 - w / 2, w, w];
  }

  /* op: {grupo, uf, res}. res = resposta de api/unidades.php */
  function desenhar(svg, op) {
    const m = masc(op.grupo), r = op.res && op.res.origem ? op.res : null, l = r ? r.unidades : [];
    let v = [0, 0, 896, 896];
    if (r) {
      const q = [P(r.origem.lng, r.origem.lat), ...l.map(u => P(u.lng, u.lat))], xs = q.map(a => a[0]), ys = q.map(a => a[1]);
      v = caixa(Math.min(...xs), Math.min(...ys), Math.max(...xs), Math.max(...ys), .35, 55);
    } else if (op.uf && B.ufs[op.uf]) v = caixa(...B.ufs[op.uf].b, .12, 20);
    const k = v[2] / 896, uf = r ? r.origem.uf : op.uf;
    let g = Object.entries(B.ufs).map(([s, u]) => `<path class="mp-uf${s === uf ? ' on' : ''}" data-uf="${s}" d="${u.d}" vector-effect="${NS}"><title>${esc(u.n)}</title></path>`).join('');
    const pts = f => B.pts.filter(f).map(p => `M${p[0]} ${p[1]}h0`).join('');
    const tam = r || op.uf ? 8 : 4.5;
    g += `<path class="mp-nao" d="${pts(p => m && !(p[2] & m))}" stroke-width="${tam * .7}" vector-effect="${NS}"/><path class="mp-sim" d="${pts(p => m ? p[2] & m : 1)}" stroke-width="${tam}" vector-effect="${NS}"/>`;
    if (r) {
      const o = P(r.origem.lng, r.origem.lat);
      g += l.map(u => { const a = P(u.lng, u.lat); return `<path class="mp-li" d="M${o}L${a}" vector-effect="${NS}"/>`; }).join('');
      g += l.map((u, i) => [u, i]).reverse().map(([u, i]) => { const a = P(u.lng, u.lat); return `<g transform="translate(${a}) scale(${k})"><title>${esc(u.nome)} · ${esc(u.municipio)}/${esc(u.uf)}</title><circle class="mp-n" r="21"/><text class="mp-nt" text-anchor="middle" y="8">${i + 1}</text></g>`; }).join('');
      g += `<g transform="translate(${o}) scale(${k * 1.5})"><title>${esc(r.origem.nome)} (centro do município)</title><path class="mp-o" d="M0 0C-6 -10 -14 -16 -14 -26A14 14 0 1 1 14 -26C14 -16 6 -10 0 0Z"/><circle r="5" cy="-26" fill="#fff"/></g>`;
    }
    svg.setAttribute('viewBox', v.map(n => +n.toFixed(2)).join(' '));
    svg.innerHTML = g;
  }

  const base = () => document.querySelector('meta[name=base]')?.content || '';
  const json = async u => { const r = await fetch(base() + u); if (!r.ok) throw new Error(r.status); return r.json(); };
  const memo = {};
  const municipios = uf => memo[uf] ||= json('api/municipios.php?uf=' + uf).then(d => d.municipios).catch(e => { delete memo[uf]; throw e; });
  const opcoesUF = sel => '<option value="">Escolha o estado</option>' + ufs.map(([k, n]) => `<option value="${k}" ${k === sel ? 'selected' : ''}>${esc(n)}</option>`).join('');
  async function encherMun(el, uf, sel) {
    el.dataset.uf = uf; // se a pessoa trocar de estado no meio, a resposta antiga é ignorada
    if (!uf) { el.innerHTML = '<option value="">Escolha o estado primeiro</option>'; el.disabled = true; return; }
    el.disabled = true; el.innerHTML = '<option value="">Carregando…</option>';
    try {
      const l = await municipios(uf);
      if (el.dataset.uf !== uf) return;
      el.innerHTML = '<option value="">Escolha a cidade</option>' + l.map(([i, n]) => `<option value="${i}" ${String(i) === String(sel) ? 'selected' : ''}>${esc(n)}</option>`).join('');
      el.disabled = false;
    } catch (e) { el.innerHTML = '<option value="">Não foi possível carregar as cidades</option>'; }
  }
  const consultar = (grupo, onde, limite = 5) => json('api/unidades.php?' + new URLSearchParams({ animal: grupo, limite, ...onde }));
  const fone = t => { const m = String(t || '').match(/\(?(\d{2})\)?\s*(\d{4,5})[-\s]?(\d{4})(?!\d)/); return m ? '0' + m[1] + m[2] + m[3] : ''; };
  const telHTML = t => !t ? 'Telefone não informado na lista' : fone(t) ? `<a href="tel:${fone(t)}">${esc(t)}</a>` : esc(t);

  /* ---------- mapa com ruas (Leaflet + OpenStreetMap). Enquanto não carrega, ou sem internet, vale o desenho acima. ---------- */
  const CDN = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet', COR = '#0b6e78';
  let lib;
  const leaflet = () => lib ||= new Promise((ok, falha) => {
    const c = document.createElement('link'); c.rel = 'stylesheet'; c.href = CDN + '.css'; c.crossOrigin = ''; c.integrity = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
    const s = document.createElement('script'); s.src = CDN + '.js'; s.crossOrigin = ''; s.integrity = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
    c.onload = () => document.head.append(s); s.onload = () => ok(window.L); c.onerror = s.onerror = falha; document.head.append(c);
  });
  let pts;
  const pontos = () => pts ||= json('api/hospitais.php').then(d => d.pontos).catch(e => { pts = null; throw e; });
  const detalhes = ids => json('api/hospitais.php?ids=' + ids.join(',')).then(d => d.unidades);
  const km = (a, b, c, d) => { const r = Math.PI / 180, h = Math.sin((c - a) * r / 2) ** 2 + Math.cos(a * r) * Math.cos(c * r) * Math.sin((d - b) * r / 2) ** 2; return 12742 * Math.asin(Math.sqrt(h)); };
  const rota = u => 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(u.aprox ? `${u.nome}, ${u.municipio} - ${u.uf}` : u.lat + ',' + u.lng);
  const ficha = u => `<b>${esc(u.nome)}</b><br>${esc(u.municipio)}/${esc(u.uf)}${u.km != null ? ' · ' + (u.km < 1 ? 'menos de 1 km' : 'cerca de ' + u.km + ' km') : ''}<br>${u.endereco ? esc(u.endereco) + '<br>' : ''}${telHTML(u.telefone)}<br>`
    + `<small>${u.atende.length ? 'Atendimento informado: ' + u.atende.map(esc).join(', ') : 'A lista não informa os atendimentos'}.${u.avisos.length ? ' ' + u.avisos.map(esc).join(' ') : ''} Ligue antes: não sabemos se há soro agora.</small><br><a href="${esc(rota(u))}" target="_blank" rel="noopener"><b>Como chegar</b></a>`;

  /* Hospitais mais próximos de uma coordenada. A conta é feita no aparelho: a localização da pessoa não vai para o servidor. */
  async function perto(grupo, lat, lng, n = 5) {
    const m = masc(grupo), l = (await pontos()).filter(p => p[3] & m).map(p => [p[0], km(lat, lng, p[1], p[2])]).sort((a, b) => a[1] - b[1]).slice(0, n);
    const d = l.length ? await detalhes(l.map(p => p[0])) : [], q = new Map(l);
    const soros = (PROCURA[grupo] || []);
    return { tem_soro: !!soros.length, duvida: [], origem: { nome: 'sua localização', uf: '', lat, lng, eu: true }, unidades: d.map(u => ({ ...u, km: Math.round(q.get(u.id)) })) };
  }

  /* el: caixa com o <svg>. aoUF(uf): chamado quando a pessoa clica em um estado. */
  function montar(el, op, aoUF) {
    const svg = el.querySelector('svg');
    let M, E = null, dados = null, modo = null, bot = null, marcas = [], camPts, camRes, camUF, semRuas = false, atual = op;
    const estado = e => { const u = e.target.dataset && e.target.dataset.uf; if (u && aoUF) aoUF(u); };
    svg.addEventListener('click', estado);
    desenhar(svg, op);
    const raio = () => { const z = M.getZoom(); return z < 5 ? 2.2 : z < 7 ? 4 : z < 10 ? 6 : 8; };

    function pintar(dados, enquadrar) {
      const L = window.L, m = masc(atual.grupo), r = atual.res && atual.res.origem ? atual.res : null, uf = r ? r.origem.uf : atual.uf;
      camPts.clearLayers(); camRes.clearLayers(); marcas = [];
      const num = new Set(r ? r.unidades.map(u => u.id) : []);
      for (const sim of [0, 1]) for (const p of dados) {
        if (num.has(p[0]) || !!(m ? p[3] & m : 1) !== !!sim) continue;
        const c = L.circleMarker([p[1], p[2]], { radius: raio() * (sim ? 1 : .75), weight: 1, color: '#fff', fillColor: sim ? COR : '#8d9a9e', fillOpacity: .9, bubblingMouseEvents: false });
        c.on('click', async () => {
          const pop = L.popup({ maxWidth: 270 }).setLatLng([p[1], p[2]]).setContent('Carregando…').openOn(M);
          try { pop.setContent(ficha((await detalhes([p[0]]))[0])); } catch (e) { pop.setContent('Não foi possível carregar agora. Em emergência, ligue 192.'); }
        });
        camPts.addLayer(c);
      }
      camUF.setStyle(f => ({ color: f.properties.uf === uf ? COR : '#6d8580', weight: f.properties.uf === uf ? 2.5 : 1, fillColor: COR, fillOpacity: f.properties.uf === uf ? .08 : .02 }));
      if (r) {
        const o = [r.origem.lat, r.origem.lng], lim = L.latLngBounds([o]);
        r.unidades.forEach(u => L.polyline([o, [u.lat, u.lng]], { color: COR, weight: 2, dashArray: '6 6', interactive: false }).addTo(camRes));
        L.marker(o, { icon: L.divIcon({ className: '', html: '<i class="lf-o"></i>', iconSize: [44, 44] }), interactive: false, keyboard: false }).addTo(camRes);
        r.unidades.forEach((u, i) => {
          lim.extend([u.lat, u.lng]);
          marcas.push(L.marker([u.lat, u.lng], { zIndexOffset: 1000 - i, title: u.nome, alt: `${i + 1}. ${u.nome}`, icon: L.divIcon({ className: '', html: `<b class="lf-n">${i + 1}</b>`, iconSize: [28, 28] }) }).bindPopup(ficha(u), { maxWidth: 270 }).addTo(camRes));
        });
        if (enquadrar) M.fitBounds(lim, { padding: [46, 46], maxZoom: 13 });
      } else if (enquadrar) {
        const b = atual.uf && B.ufs[atual.uf] ? B.ufs[atual.uf].b : [4, 0, 892, 887], g = (x, y) => [B.y0 - y / B.e, x / B.e + B.x0];
        M.fitBounds([g(b[0], b[1]), g(b[2], b[3])], { padding: [6, 6] });
      }
      contorno();
    }
    /* Contorno dos estados: ajuda de longe; de perto, as ruas bastam. */
    function contorno() { const ver = semRuas || M.getZoom() < 8; if (ver && !M.hasLayer(camUF)) camUF.addTo(M).bringToBack(); if (!ver && M.hasLayer(camUF)) camUF.remove(); }

    const geo = () => Object.entries(B.ufs).map(([uf, u]) => ({ type: 'Feature', properties: { uf, n: u.n }, geometry: { type: 'MultiPolygon', coordinates: u.d.split('Z').filter(Boolean).map(a => [a.slice(1).split('L').map(q => { const [x, y] = q.split(' ').map(Number); return [x / B.e + B.x0, B.y0 - y / B.e]; })]) } }));
    const limites = uf => { const b = B.ufs[uf].b; return [b[0] / B.e + B.x0, B.y0 - b[3] / B.e, b[2] / B.e + B.x0, B.y0 - b[1] / B.e]; };
    async function iniciar2D() {
      let L;
      try { [L, dados] = await Promise.all([leaflet(), pontos()]); } catch (e) { return false; }
      const d = document.createElement('div'); d.className = 'lf'; d.setAttribute('role', 'region'); d.setAttribute('aria-label', 'Mapa com os hospitais de referência. Use a lista para o mesmo conteúdo em texto.');
      svg.style.display = 'none'; el.append(d);
      const toque = matchMedia('(pointer:coarse)').matches;
      M = L.map(d, { preferCanvas: true, scrollWheelZoom: false, dragging: !toque, minZoom: 3, maxZoom: 18, zoomSnap: .5, zoomControl: false, maxBounds: [[-42, -90], [14, -22]] });
      M.setView([-15, -54], 4);
      M.attributionControl.setPrefix('<a href="https://leafletjs.com" target="_blank" rel="noopener">Leaflet</a>');
      L.control.zoom({ zoomInTitle: 'Aproximar', zoomOutTitle: 'Afastar' }).addTo(M);
      L.control.scale({ imperial: false }).addTo(M);
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>' })
        .on('tileerror', () => { if (!semRuas) { semRuas = true; contorno(); } }).addTo(M);
      M.createPane('uf').style.zIndex = 350;
      camUF = L.geoJSON(geo(), { pane: 'uf', renderer: L.svg({ pane: 'uf' }), onEachFeature: (f, c) => c.on('click', () => aoUF && aoUF(f.properties.uf)) });
      camPts = L.layerGroup().addTo(M); camRes = L.layerGroup().addTo(M);
      M.on('click', e => { M.scrollWheelZoom.enable(); if (aoUF && M.getZoom() < 7) { const u = ufEm(e.latlng); if (u && u !== atual.uf && !atual.res) aoUF(u); } });
      M.on('mouseout', () => M.scrollWheelZoom.disable());
      M.on('zoomend', () => { contorno(); const z = raio(); camPts.eachLayer(c => c.setRadius(c.options.fillColor === COR ? z : z * .75)); });
      const t = document.createElement('p'); t.className = 'lf-dica'; t.textContent = toque ? 'Use dois dedos para mover e aproximar' : 'Clique no mapa para usar a roda do mouse'; el.append(t);
      M.once(toque ? 'zoomstart' : 'click', () => t.remove()); setTimeout(() => t.remove(), 7000);
      new ResizeObserver(() => M.invalidateSize()).observe(d);
      pintar(dados, true);
      return true;
    }
    async function iniciar3D() {
      if (!window.TXMapa3D) return false;
      try {
        dados = await pontos();
        E = await window.TXMapa3D.criar(el, { dados, geo: geo(), masc, ficha, detalhes, ufEm, limites, aoUF: u => aoUF && aoUF(u), falhou: () => { if (E) { const x = E; E = null; x.el.remove(); sem3D = true; trocar('2d'); } } });
        E.pintar(atual, false);
        return true;
      } catch (e) { E = null; return false; }
    }
    /* 3D é o padrão; se o aparelho ou a rede não ajudarem, fica o 2D; sem rede nenhuma, o desenho. */
    let sem3D = false, trocando = false;
    async function trocar(m) {
      if (trocando || m === modo) return; trocando = true; el.classList.add('carregando');
      let ok = false;
      if (m === '3d') { ok = E ? true : await iniciar3D(); if (!ok) { sem3D = true; m = '2d'; } else if (modo) E.pintar(atual, false); }
      if (m === '2d') { ok = M ? true : await iniciar2D(); if (ok && modo) pintar(dados, true); }
      el.classList.remove('carregando'); trocando = false;
      if (!ok) return;
      modo = m; svg.style.display = 'none';
      if (E) E.el.style.display = m === '3d' ? '' : 'none';
      if (M) { M.getContainer().style.display = m === '2d' ? '' : 'none'; if (m === '2d') { M.invalidateSize(); pintar(dados, true); } }
      const dk = el.querySelector('.lf-dica'); if (dk) dk.style.display = m === '2d' ? '' : 'none';
      botoes();
    }
    function botoes() {
      if (!bot) { bot = document.createElement('div'); bot.className = 'lf-modo'; bot.setAttribute('role', 'group'); bot.setAttribute('aria-label', 'Tipo de mapa'); bot.innerHTML = '<button type="button" data-m="3d">3D</button><button type="button" data-m="2d">2D</button>';
        bot.addEventListener('click', e => { const m = e.target.dataset.m; if (m) { try { localStorage.setItem('toxiai-mapa', m); } catch (x) {} trocar(m); } }); el.append(bot); }
      bot.querySelectorAll('button').forEach(b => { b.setAttribute('aria-pressed', b.dataset.m === modo); if (b.dataset.m === '3d') b.disabled = sem3D; });
      if (sem3D) bot.title = 'O 3D não está disponível neste aparelho ou nesta conexão';
    }
    const iniciar = () => { let p = '3d'; try { p = localStorage.getItem('toxiai-mapa') || '3d'; } catch (e) {} return trocar(p); };
    /* O canvas dos pontos cobre os contornos; aqui achamos o estado pelo lugar do clique. */
    function ufEm(ll) {
      const [x, y] = P(ll.lng, ll.lat);
      for (const [uf, u] of Object.entries(B.ufs)) {
        if (x < u.b[0] || x > u.b[2] || y < u.b[1] || y > u.b[3]) continue;
        let dentro = false;
        for (const a of u.d.split('Z')) { if (!a) continue; const q = a.slice(1).split('L').map(s => s.split(' ').map(Number)); for (let i = 0, j = q.length - 1; i < q.length; j = i++) if ((q[i][1] > y) !== (q[j][1] > y) && x < (q[j][0] - q[i][0]) * (y - q[i][1]) / (q[j][1] - q[i][1]) + q[i][0]) dentro = !dentro; }
        if (dentro) return uf;
      }
    }
    const api = {
      atualizar(o) { atual = o; if (modo === '3d' && E) E.pintar(o); else if (modo === '2d') pintar(dados, true); else desenhar(svg, o); },
      focar(i) { if (modo === '3d' && E) return E.focar(i); const k = marcas[i]; if (!k) return false; M.setView(k.getLatLng(), Math.max(M.getZoom(), 14)); k.openPopup(); return true; }
    };
    const io = new IntersectionObserver(v => { if (v.some(e => e.isIntersecting)) { io.disconnect(); iniciar(); } }, { rootMargin: '600px' });
    io.observe(el);
    return api;
  }

  window.TXMapa = { ufs, esc, masc, desenhar, montar, perto, rota, municipios, opcoesUF, encherMun, consultar, telHTML };
})();