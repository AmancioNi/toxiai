/* Mapa 3D: MapLibre GL + OpenFreeMap (ruas e prédios) + relevo público Terrain Tiles (AWS). Sem chave e sem custo.
   Chamado por mapa-soro.js; se algo falhar, o mapa 2D assume. */
(function () {
  const CDN = 'https://unpkg.com/maplibre-gl@5.24.2/dist/maplibre-gl', COR = '#0b6e78';
  const SRI = { js: 'sha256-6ZgdNFWrBbxJPxG37BYUjURFM1ci3B9I7/uKvM+Jbbk=', css: 'sha256-qx5w1Z7EBGW65+cDDaLzzPKBM/1QLmK9WY7vut/XpzI=' };
  let lib;
  const carregar = () => lib ||= new Promise((ok, falha) => {
    const c = document.createElement('link'); c.rel = 'stylesheet'; c.href = CDN + '.css'; c.crossOrigin = ''; c.integrity = SRI.css;
    const s = document.createElement('script'); s.src = CDN + '.js'; s.crossOrigin = ''; s.integrity = SRI.js;
    c.onload = () => document.head.append(s); s.onload = () => ok(window.maplibregl); c.onerror = s.onerror = falha; document.head.append(c);
  });
  const temWebGL = () => { try { return !!document.createElement('canvas').getContext('webgl2'); } catch (e) { return false; } };
  const fc = f => ({ type: 'FeatureCollection', features: f });
  const CB = [-74.2, -34, -34.5, 5.5];

  /* Agrupa os hospitais em colunas hexagonais: a altura mostra quantos hospitais atendem naquela região. */
  function colunas(pts) {
    const R = .62, W = Math.sqrt(3) * R, H = 1.5 * R, caixas = new Map();
    for (const p of pts) {
      const x = p[2], y = p[1]; let melhor = null;
      const l0 = Math.round(y / H);
      for (const l of [l0 - 1, l0, l0 + 1]) { const d = l & 1 ? W / 2 : 0, c = Math.round((x - d) / W), cx = c * W + d, cy = l * H, q = (x - cx) ** 2 + (y - cy) ** 2; if (!melhor || q < melhor[0]) melhor = [q, cx, cy]; }
      const k = melhor[1].toFixed(3) + '|' + melhor[2].toFixed(3), b = caixas.get(k) || { x: melhor[1], y: melhor[2], n: 0 }; b.n++; caixas.set(k, b);
    }
    const max = Math.max(1, ...[...caixas.values()].map(b => b.n));
    return fc([...caixas.values()].map(b => {
      const a = []; for (let i = 0; i <= 6; i++) { const t = Math.PI / 180 * (60 * (i % 6) + 30); a.push([b.x + R * .86 * Math.cos(t), b.y + R * .86 * Math.sin(t)]); }
      return { type: 'Feature', properties: { n: b.n, x: b.x, y: b.y, h: 15000 + b.n / max * 520000, t: b.n / max }, geometry: { type: 'Polygon', coordinates: [a] } };
    }));
  }

  /* ctx: {dados, geo, masc, ficha, detalhes, ufEm, limites(uf), aoUF, falhou} */
  async function criar(el, ctx) {
    if (!temWebGL()) throw new Error('sem WebGL');
    const [G, estilo] = await Promise.all([carregar(), fetch('https://tiles.openfreemap.org/styles/liberty').then(r => { if (!r.ok) throw new Error('estilo'); return r.json(); })]);
    for (const c of estilo.layers) if (c.layout && JSON.stringify(c.layout['text-field'] || '').includes('name_en')) c.layout['text-field'] = ['coalesce', ['get', 'name:pt'], ['get', 'name']];
    const d = document.createElement('div'); d.className = 'lf m3'; d.setAttribute('role', 'region'); d.setAttribute('aria-label', 'Mapa em 3D com os hospitais de referência. Use a lista para o mesmo conteúdo em texto.');
    el.append(d);
    let M;
    try {
      M = new G.Map({ container: d, style: estilo, bounds: CB, fitBoundsOptions: { padding: 10 }, pitch: 30, maxPitch: 75, minZoom: 1.5, maxZoom: 18.5, cooperativeGestures: true, attributionControl: { compact: true },
        locale: { 'CooperativeGesturesHandler.WindowsHelpText': 'Segure Ctrl e use a roda do mouse para aproximar', 'CooperativeGesturesHandler.MacHelpText': 'Segure ⌘ e role para aproximar', 'CooperativeGesturesHandler.MobileHelpText': 'Use dois dedos para mover o mapa',
          'NavigationControl.ZoomIn': 'Aproximar', 'NavigationControl.ZoomOut': 'Afastar', 'NavigationControl.ResetBearing': 'Arraste para girar, clique para voltar ao norte', 'AttributionControl.ToggleAttribution': 'Créditos do mapa', 'Popup.Close': 'Fechar' } });
    } catch (e) { d.remove(); throw e; }
    M.addControl(new G.NavigationControl({ visualizePitch: true }), 'top-left');
    M.addControl(new G.ScaleControl({ unit: 'metric' }), 'bottom-left');
    try {
      await new Promise((ok, falha) => { const t = setTimeout(() => falha(new Error('tempo')), 20000); M.once('style.load', () => { clearTimeout(t); ok(); }); });
    } catch (e) { M.remove(); d.remove(); throw e; }
    M.getCanvas().addEventListener('webglcontextlost', () => ctx.falhou());

    M.once('idle', () => { const cr = d.querySelector('.maplibregl-ctrl-attrib'); if (cr) { cr.classList.remove('maplibregl-compact-show'); cr.removeAttribute('open'); } });
    M.setProjection({ type: 'globe' });
    M.setSky({ 'sky-color': '#8cc4dd', 'horizon-color': '#e8f4f6', 'fog-color': '#eef4f2', 'sky-horizon-blend': .6, 'horizon-fog-blend': .6, 'fog-ground-blend': .7, 'atmosphere-blend': ['interpolate', ['linear'], ['zoom'], 0, 1, 6, .6, 8, 0] });
    const dem = { type: 'raster-dem', tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'], encoding: 'terrarium', tileSize: 256, maxzoom: 13, attribution: 'Relevo: <a href="https://registry.opendata.aws/terrain-tiles/" target="_blank" rel="noopener">Terrain Tiles</a>' };
    M.addSource('relevo', dem); M.addSource('sombra', { ...dem, attribution: '' });
    M.setTerrain({ source: 'relevo', exaggeration: 1.5 });
    const ruas = M.getStyle().layers.find(c => /^(road|tunnel|highway)/.test(c.id)), texto = M.getStyle().layers.find(c => c.type === 'symbol');
    M.addLayer({ id: 'sombra', type: 'hillshade', source: 'sombra', paint: { 'hillshade-exaggeration': .35, 'hillshade-shadow-color': '#4a5d57' } }, ruas && ruas.id);
    M.addSource('ufs', { type: 'geojson', data: fc(ctx.geo) });
    M.addLayer({ id: 'uf-on', type: 'fill', source: 'ufs', filter: ['==', ['get', 'uf'], ''], paint: { 'fill-color': COR, 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 5, .16, 9, 0] } }, texto && texto.id);
    M.addLayer({ id: 'uf-li', type: 'line', source: 'ufs', paint: { 'line-color': '#4f7a74', 'line-width': 1.2, 'line-opacity': ['interpolate', ['linear'], ['zoom'], 7, .8, 9, 0] } }, texto && texto.id);
    for (const s of ['cols', 'pts', 'lin']) M.addSource(s, { type: 'geojson', data: fc([]) });
    M.addLayer({ id: 'lin', type: 'line', source: 'lin', layout: { 'line-cap': 'round' }, paint: { 'line-color': COR, 'line-width': 3, 'line-dasharray': [1.5, 1.8] } });
    M.addLayer({ id: 'pts', type: 'circle', source: 'pts', minzoom: 4.6, paint: { 'circle-radius': ['interpolate', ['linear'], ['zoom'], 5, 3.2, 9, 7, 14, 10], 'circle-color': ['case', ['get', 'sim'], COR, '#8d9a9e'], 'circle-stroke-color': '#fff', 'circle-stroke-width': 1.4 } });
    M.addLayer({ id: 'cols', type: 'fill-extrusion', source: 'cols', maxzoom: 5, paint: { 'fill-extrusion-height': ['get', 'h'], 'fill-extrusion-color': ['interpolate', ['linear'], ['get', 't'], 0, '#8fd0cf', .35, '#2b98a0', 1, '#064b54'], 'fill-extrusion-opacity': .92 } });

    let marcas = [], pop = null, atual = null;
    const abrir = (ll, html) => { pop && pop.remove(); return pop = new G.Popup({ maxWidth: '280px', offset: 14 }).setLngLat(ll).setHTML(html).addTo(M); };
    M.on('click', async e => {
      if (e.originalEvent.target.closest && e.originalEvent.target.closest('.maplibregl-marker')) return;
      const f = M.queryRenderedFeatures(e.point, { layers: ['pts', 'cols'].filter(i => M.getLayer(i)) })[0];
      if (f && f.layer.id === 'pts') {
        const p = abrir(f.geometry.coordinates, 'Carregando…');
        try { p.setHTML(ctx.ficha((await ctx.detalhes([f.properties.id]))[0])); } catch (x) { p.setHTML('Não foi possível carregar agora. Em emergência, ligue 192.'); }
        return;
      }
      if (M.getZoom() > 7 || (atual && atual.res)) return;
      const q = f ? { lng: f.properties.x, lat: f.properties.y } : e.lngLat, uf = ctx.ufEm(q);
      if (uf && (!atual || uf !== atual.uf)) ctx.aoUF && ctx.aoUF(uf);
    });
    const dica = new G.Popup({ closeButton: false, closeOnClick: false, offset: 10, className: 'm3-dica' });
    M.on('mousemove', 'cols', e => { const n = e.features[0].properties.n; M.getCanvas().style.cursor = 'pointer'; dica.setLngLat(e.lngLat).setHTML(`<b>${n}</b> ${n === 1 ? 'hospital atende' : 'hospitais atendem'} nesta área`).addTo(M); });
    M.on('mouseleave', 'cols', () => { M.getCanvas().style.cursor = ''; dica.remove(); });
    M.on('mouseenter', 'pts', () => { M.getCanvas().style.cursor = 'pointer'; }); M.on('mouseleave', 'pts', () => { M.getCanvas().style.cursor = ''; });
    new ResizeObserver(() => M.resize()).observe(d);

    return {
      el: d, mapa: M,
      pintar(op, animar = true) {
        atual = op; pop && pop.remove(); dica.remove(); marcas.forEach(m => m.remove()); marcas = [];
        const m = ctx.masc(op.grupo), r = op.res && op.res.origem ? op.res : null, uf = r ? r.origem.uf : op.uf, num = new Set(r ? r.unidades.map(u => u.id) : []), duracao = animar ? 2600 : 0;
        const sim = p => !!(m ? p[3] & m : 1);
        M.getSource('pts').setData(fc(ctx.dados.filter(p => !num.has(p[0])).map(p => ({ type: 'Feature', properties: { id: p[0], sim: sim(p) }, geometry: { type: 'Point', coordinates: [p[2], p[1]] } }))));
        M.getSource('cols').setData(colunas(ctx.dados.filter(sim)));
        M.setLayoutProperty('cols', 'visibility', uf || r ? 'none' : 'visible');
        M.setLayerZoomRange('pts', uf || r ? 0 : 4.6, 24);
        M.setFilter('uf-on', ['==', ['get', 'uf'], uf || '']);
        M.getSource('lin').setData(fc(r ? r.unidades.map(u => ({ type: 'Feature', properties: {}, geometry: { type: 'LineString', coordinates: [[r.origem.lng, r.origem.lat], [u.lng, u.lat]] } })) : []));
        if (!r) { M.fitBounds(uf ? ctx.limites(uf) : CB, { padding: uf ? 30 : 10, pitch: uf ? 50 : 30, bearing: uf ? -12 : 0, duration: duracao }); return; }
        const i0 = document.createElement('i'); i0.className = 'lf-o'; marcas.push(new G.Marker({ element: i0 }).setLngLat([r.origem.lng, r.origem.lat]).addTo(M));
        const lim = new G.LngLatBounds([r.origem.lng, r.origem.lat], [r.origem.lng, r.origem.lat]);
        r.unidades.map((u, i) => [u, i]).reverse().forEach(([u, i]) => {
          lim.extend([u.lng, u.lat]);
          const b = document.createElement('button'); b.type = 'button'; b.className = 'm3-pin'; b.innerHTML = `<b class="lf-n">${i + 1}</b><i></i>`; b.title = u.nome; b.setAttribute('aria-label', `${i + 1}. ${u.nome}`);
          const k = new G.Marker({ element: b, anchor: 'bottom' }).setLngLat([u.lng, u.lat]).addTo(M); k.u = u; marcas[i + 1] = k;
          b.addEventListener('click', e => { e.stopPropagation(); abrir([u.lng, u.lat], ctx.ficha(u)).setOffset(50); });
        });
        M.fitBounds(lim, { padding: { top: 80, bottom: 50, left: 55, right: 55 }, maxZoom: 13, pitch: 55, bearing: -18, duration: duracao });
      },
      focar(i) {
        const k = marcas[i + 1]; if (!k) return false; const u = k.u;
        M.flyTo({ center: [u.lng, u.lat], zoom: u.aprox ? 13 : 16.3, pitch: 62, bearing: 25, duration: 3200, offset: [0, 90] }); abrir([u.lng, u.lat], ctx.ficha(u)).setOffset(50); return true;
      },
      remover() { M.remove(); d.remove(); }
    };
  }
  window.TXMapa3D = { criar };
})();