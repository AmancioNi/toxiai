"""Gera index.html (site do cidadão) a partir do protótipo aprovado, ligando o envio à central real.
Uso: python3 tools/gerar_site_cidadao.py caminho/do/prototipo/index.html index.html
"""
import sys

src, dst = sys.argv[1], sys.argv[2]
s = open(src, encoding='utf-8').read()

def troca(a, b, n=1):
    global s
    assert s.count(a) >= 1, 'não achei: ' + a[:80]
    s = s.replace(a, b, n)

troca('<title>Protótipo ToxiAi</title>', '<title>ToxiAi · Picada de animal peçonhento: o que fazer</title>')
# Link da central no menu superior
troca('<a href="#simulacao" data-v="sim">Simulação</a></div>',
      '<a href="#simulacao" data-v="sim">Simulação</a><a href="central/" class="ir-central">Central ↗</a></div>')
# Textos que mudam porque agora o relato é gravado na central de demonstração
troca('Os casos são fictícios e nada sai desta página.',
      'O relato vai de verdade para a central de demonstração: abra a <a href="central/" target="_blank" rel="noopener">central</a> em outra aba, entre com o login de demonstração da operadora e mude o status para ver a resposta voltar aqui. Use só casos fictícios.')
troca('Nada é gravado neste protótipo.', 'Os relatos de teste ficam gravados na central de demonstração.')
troca("['p','Painel da central']", "['p','Acompanhar na central']")

# O painel local vira um cartão que explica a central real
troca('<div class="ph">Painel da central <small>computador</small><span id="np"></span></div>\n    <div class="panel" id="ps"></div>',
      '''<div class="ph">Central de demonstração <small>com login</small><span id="np"></span></div>
    <div class="panel" id="ps"><div class="realc">
      <h3>O relato chega numa central de verdade</h3>
      <p>Quando você confirma o resumo no celular ao lado, a ficha é gravada na central do ToxiAi. Lá, cada perfil tem o seu login:</p>
      <ul><li><b>Central de regulação</b> recebe a ficha, define a prioridade, sugere unidades com o soro e responde para a pessoa.</li>
      <li><b>Unidade de saúde</b> recebe o pré-aviso, confirma se pode atender e atualiza o estoque de soro.</li>
      <li><b>Vigilância</b> acompanha os indicadores e prepara a notificação SINAN.</li></ul>
      <p>As pontes com SINAN, CIATox e SAMU funcionam em modo simulado; a consulta ao CNES pode usar os dados abertos do Ministério da Saúde.</p>
      <a class="btn pri" href="central/" target="_blank" rel="noopener">Abrir a central</a>
      <p class="mut" style="margin-top:12px">Os logins de demonstração aparecem na tela de entrada. Todos os casos, unidades e estoques são fictícios.</p>
    </div></div>''')
troca('function rp(){', 'function rp(){return;')

# Foto opcional no passo de conferência
troca('''    </div><div class="sticky"><button class="btn pri" data-a="c-send">Confirmar e enviar à central</button>''',
      '''    <div class="fld"><div class="fl"><span class="lab">Foto do animal (opcional)</span></div>
      <input type="file" id="c-foto" accept="image/jpeg,image/png,image/webp" capture="environment" aria-label="Foto do animal">
      ${c.foto?`<p class="mut" style="margin:6px 0 0">Foto anexada: ${esc(c.foto.name)} <button class="lnk" data-a="c-nofoto">remover</button></p>`:'<p class="mut" style="margin:6px 0 0">Ajuda a central a identificar o animal. Não chegue perto do bicho para fotografar.</p>'}</div>
    </div><div class="sticky"><button class="btn pri" data-a="c-send">Confirmar e enviar à central</button>''')

# Envio real para a API + acompanhamento do status
troca("""    c.step='gravando';R('c');
    setTimeout(()=>{const o=newOcc('Site',c.tx,c.ia,c.fields,c.mode);c.prot=o.id;c.step='enviado';R('cp')},1000);break}""",
      """    c.step='gravando';R('c');enviarReal(c);break}""")
troca("  case 'c-reset':c.step='home';c.prot=null;R('c');break;",
      "  case 'c-reset':c.step='home';c.prot=null;c.foto=null;R('c');break;\n  case 'c-nofoto':c.foto=null;R('c');break;")
troca("let S=init();", r"""let S=init();

/* ---------- ligação com a central real (API) ---------- */
const MAP_ST={aguardando:0,recebida:1,acompanhamento:2,encerrada:3};
document.addEventListener('change',ev=>{if(ev.target.id==='c-foto'){const f=ev.target.files[0];if(f&&f.size>4*1024*1024){alert('A foto precisa ter até 4 MB.');ev.target.value='';return}S.c.foto=f||null;R('c')}});
async function enviarReal(c){
  const dados={relato:plain(c.tx),campos:c.fields,canal:'site'};
  let r,d;
  try{
    if(c.foto){const fd=new FormData();fd.append('dados',JSON.stringify(dados));fd.append('foto',c.foto);r=await fetch('api/relatos.php',{method:'POST',body:fd})}
    else r=await fetch('api/relatos.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(dados)});
    d=await r.json();
  }catch(e){d={mensagem:'Sem conexão com a central.'};r={ok:false}}
  if(!r.ok){c.step='conferir';R('c');alert((d&&d.mensagem?d.mensagem:'Não foi possível enviar agora.')+' O seu resumo continua aqui para tentar de novo. Em emergência real, ligue 192.');return}
  const o=newOcc('Site',c.tx,c.ia,c.fields,c.mode);
  o.id=d.protocolo;o.real={protocolo:d.protocolo,token:d.token};S.sel=o.id;c.prot=o.id;c.step='enviado';c.foto=null;
  try{sessionStorage.setItem('toxiai-ultimo',JSON.stringify(o.real))}catch(e){}
  R('c');acompanhar(o);
}
function acompanhar(o){
  const tick=async()=>{
    try{
      const r=await fetch('api/relatos.php?protocolo='+encodeURIComponent(o.real.protocolo)+'&token='+encodeURIComponent(o.real.token));
      if(!r.ok)return;const d=await r.json();
      const antes=o.status+'|'+o.msgs.length;
      o.status=ST[MAP_ST[d.status]??0];
      o.msgs=d.mensagens.map(m=>({h:m.hora,t:m.texto}));
      if(d.destino&&!o.msgs.some(m=>m.t.includes(d.destino.nome)))o.msgs.push({h:'',t:'Unidade de destino: '+d.destino.nome+(d.destino.telefone?' · '+d.destino.telefone:'')});
      if(antes!==o.status+'|'+o.msgs.length&&S.c.prot===o.id){bump('c');R('c')}
      if(d.status==='encerrada')clearInterval(o.rt);
    }catch(e){}
  };
  clearInterval(o.rt);o.rt=setInterval(tick,5000);tick();
}
""")
troca("<span>Protocolo da simulação</span>", "<span>Protocolo</span>")
troca("Registrado às ${o.hora}. Nenhum serviço real foi acionado.", "Registrado às ${o.hora} na central de demonstração. Nenhum serviço real foi acionado. Guarde este número.")
troca("'<p class=\"mut\">Aguardando a central de demonstração. Enquanto isso, siga as orientações abaixo.</p>'",
      "'<p class=\"mut\">Aguardando a central. Esta tela atualiza sozinha. Enquanto isso, siga as orientações abaixo.</p>'")
# O protótipo tenta desenhar um QR que não existe mais na página; protege para não travar o resto do script
troca(" $('qr').innerHTML=q+box(0,0)+box(14,0)+box(0,14)}", " if($('qr'))$('qr').innerHTML=q+box(0,0)+box(14,0)+box(0,14)}")
# Estilos extras
troca('</style>', '''.realc{padding:22px}.realc h3{margin:0 0 8px}.realc ul{padding-left:18px}.realc li{margin:6px 0}
.abas a.ir-central{color:var(--acc)}
#c-foto{width:100%;margin-top:6px}
</style>''', 1)
open(dst, 'w', encoding='utf-8').write(s)
print('ok', len(s))
