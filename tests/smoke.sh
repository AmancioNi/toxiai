#!/usr/bin/env bash
# Teste de fumaça do ToxiAi: percorre o fluxo cidadão -> central -> hospital -> vigilância.
# Uso: bash tests/smoke.sh http://127.0.0.1:8088
set -u
B="${1:-http://127.0.0.1:8088}"
T=$(mktemp -d)
FAL=0
ok(){ echo "  ok   $1"; }
ruim(){ echo "  FALHA $1"; FAL=$((FAL+1)); }
checa(){ if grep -q -- "$2" "$3"; then ok "$1"; else ruim "$1 (esperava: $2)"; fi; }

login(){ # $1 jar  $2 email  $3 senha
  curl -s -c "$1" -b "$1" "$B/central/login.php" -o "$T/l.html"
  local tok; tok=$(grep -o 'name="_csrf" value="[^"]*"' "$T/l.html" | head -1 | sed 's/.*value="//;s/"//')
  curl -s -c "$1" -b "$1" -o /dev/null -w '%{redirect_url}' --data-urlencode "_csrf=$tok" --data-urlencode "email=$2" --data-urlencode "senha=$3" "$B/central/login.php"
}
csrf(){ grep -o 'name="csrf" content="[^"]*"' "$1" | head -1 | sed 's/.*content="//;s/"//'; }

echo "1. Site do cidadão / API pública"
curl -s -X POST -H 'Content-Type: application/json' -d '{"texto":"Meu filho tem cinco anos, acho que foi um escorpião no pé faz uns dez minutos. Estamos em Montes Claros, MG."}' "$B/api/extrair.php" > "$T/ex.json"
checa "extração preserva dúvida" '"incerto"' "$T/ex.json"
checa "extração reconhece cidade e estado" 'Montes Claros.*/MG' "$T/ex.json"
curl -s -X POST -H 'Content-Type: application/json' -d '{"relato":"Meu filho tem cinco anos, acho que foi um escorpião no pé faz uns dez minutos. Estamos em Montes Claros, MG.","campos":'"$(php -r '$d=json_decode(file_get_contents($argv[1]),true);echo json_encode($d["campos"]);' "$T/ex.json")"'}' "$B/api/relatos.php" > "$T/rel.json"
checa "relato criado com protocolo" '"protocolo":"TX-' "$T/rel.json"
PROT=$(php -r '$d=json_decode(file_get_contents($argv[1]),true);echo $d["protocolo"]??"";' "$T/rel.json")
TOK=$(php -r '$d=json_decode(file_get_contents($argv[1]),true);echo $d["token"]??"";' "$T/rel.json")
curl -s "$B/api/relatos.php?protocolo=$PROT&token=$TOK" > "$T/st.json"
checa "cidadão consulta status" 'Aguardando central' "$T/st.json"
curl -s -o /dev/null -w '%{http_code}' "$B/api/relatos.php?protocolo=$PROT&token=errado" | grep -q 404 && ok "token errado é recusado" || ruim "token errado deveria dar 404"
curl -s "$B/api/unidades.php?animal=escorpiao&local=Montes%20Claros%2FMG" > "$T/un.json"
checa "consulta traz hospital real da cidade" 'Clemente de Faria' "$T/un.json"
checa "consulta informa a fonte" 'Ministério da Saúde' "$T/un.json"
grep -qi 'ampolas\|frascos' "$T/un.json" && ruim "consulta não pode informar quantidade de soro" || ok "consulta não inventa estoque"
curl -s "$B/api/unidades.php?animal=coral&local=Bom%20Jesus" > "$T/dv.json"
checa "cidade repetida pede o estado" 'Bom Jesus.*/PI' "$T/dv.json"
checa "cidade repetida não chuta hospital" '"unidades":\[\]' "$T/dv.json"
curl -s "$B/api/unidades.php?animal=abelha&local=Curitiba%2FPR" > "$T/ab.json"
checa "abelha não tem soro" '"tem_soro":false' "$T/ab.json"
curl -s "$B/api/hospitais.php" > "$T/pt.json"
[ "$(grep -o '\[[0-9]*,-\?[0-9.]*,-[0-9.]*,[0-9]*,[01]\]' "$T/pt.json" | wc -l)" = "2271" ] && ok "mapa recebe os 2.271 pontos" || ruim "pontos do mapa"
curl -s "$B/api/hospitais.php?ids=1,2" > "$T/fi.json"
checa "unidade fictícia não aparece no mapa" '"unidades":\[\]' "$T/fi.json"
FU=0; for uf in AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO; do
  curl -s "$B/api/municipios.php?uf=$uf" | grep -q '"municipios":\[\[' || { FU=1; echo "    sem municípios: $uf"; }
done
[ $FU = 0 ] && ok "municípios dos 27 estados" || ruim "municípios dos 27 estados"
printf 'nao sou imagem' > "$T/falsa.jpg"
curl -s -F "dados={\"relato\":\"aranha no braço\"}" -F "foto=@$T/falsa.jpg;type=image/jpeg" "$B/api/relatos.php" > "$T/f.json"
checa "foto falsa é recusada" '"erro":"foto"' "$T/f.json"
php -r '$i=imagecreatetruecolor(20,20);imagejpeg($i,$argv[1]);' "$T/ok.jpg" 2>/dev/null || printf '\xff\xd8\xff\xe0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xff\xd9' > "$T/ok.jpg"
curl -s -F "dados={\"relato\":\"Acho que foi uma aranha no braço, tenho 30 anos\"}" -F "foto=@$T/ok.jpg;type=image/jpeg" "$B/api/relatos.php" > "$T/f2.json"
grep -q '"protocolo"' "$T/f2.json" && ok "relato com foto válida" || echo "  (aviso) foto válida não testada: $(cat "$T/f2.json")"

echo "2. Login e segurança"
J1="$T/op.jar"
R=$(login "$J1" operadora@toxiai.test 'senha-errada')
curl -s -b "$J1" "$B/central/login.php" > /dev/null
[ -z "$R" ] && ok "senha errada não entra" || ruim "senha errada entrou"
curl -s -o /dev/null -w '%{http_code}' "$B/central/index.php" | grep -q 302 && ok "painel exige login" || ruim "painel sem login"
curl -s -o /dev/null -w '%{http_code}' "$B/app/config.php" | grep -qE '403|404' && ok "app/ bloqueado" || echo "  (aviso) app/ só é bloqueado pelo .htaccess no Apache; o servidor embutido do PHP ignora .htaccess"
R=$(login "$J1" operadora@toxiai.test 'Central@Demo2026')
echo "$R" | grep -q '/central/' && ok "operadora entra" || ruim "operadora não entrou ($R)"

echo "3. Central (operadora)"
curl -s -b "$J1" -c "$J1" "$B/central/" > "$T/p.html"
checa "painel mostra fila" 'Fila da central' "$T/p.html"
checa "painel mostra relato novo" "$PROT" "$T/p.html"
OID=$(grep -o "ocorrencia.php?id=[0-9]*\"><b>$PROT" "$T/p.html" | head -1 | sed 's/.*id=\([0-9]*\).*/\1/')
curl -s -b "$J1" -c "$J1" "$B/central/ocorrencia.php?id=$OID" > "$T/o.html"
checa "ficha do caso abre" 'Ficha conferida pela pessoa' "$T/o.html"
checa "sugere hospital real de referência" 'Clemente de Faria' "$T/o.html"
C=$(csrf "$T/o.html")
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=status&novo=recebida" "$B/central/ocorrencia.php?id=$OID"
curl -s -o /dev/null -w '%{http_code}' -b "$J1" -d "_csrf=errado&acao=status&novo=encerrada" "$B/central/ocorrencia.php?id=$OID" | grep -q 403 && ok "CSRF inválido recusado" || ruim "CSRF inválido aceito"
curl -s "$B/api/relatos.php?protocolo=$PROT&token=$TOK" > "$T/st2.json"
checa "cidadão vê 'Recebida'" '"status":"recebida"' "$T/st2.json"
UN=$(grep -o 'name="unidade_id" value="[0-9]*"' "$T/o.html" | head -1 | grep -o '[0-9]*')
HR=$(grep -o 'name="hospital_id" value="[0-9]*"' "$T/o.html" | head -1 | grep -o '[0-9]*')
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=pre_aviso&unidade_id=$HR" "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J1" -c "$J1" "$B/central/ocorrencia.php?id=$OID" > "$T/o1.html"
checa "pré-aviso a hospital real é recusado" 'Hospitais reais não recebem pré-aviso' "$T/o1.html"
grep -q 'Pré-aviso enviado para' "$T/o1.html" && ruim "pré-aviso gravado para hospital real" || ok "nada gravado para hospital real"
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=indicar&hospital_id=$HR" "$B/central/ocorrencia.php?id=$OID"
curl -s "$B/api/relatos.php?protocolo=$PROT&token=$TOK" > "$T/ind.json"
checa "pessoa recebe o hospital indicado" 'Clemente de Faria' "$T/ind.json"
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=pre_aviso&unidade_id=$UN" "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=samu" "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=ciatox" "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=mensagem&texto=Siga+para+a+UPA+indicada." "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J1" -c "$J1" "$B/central/ocorrencia.php?id=$OID" > "$T/o2.html"
checa "pré-aviso registrado" 'Pré-aviso enviado para' "$T/o2.html"
checa "SAMU simulado registrado" 'SIM192-' "$T/o2.html"
checa "CIATox simulado registrado" 'SIM-CIA-' "$T/o2.html"
curl -s "$B/api/relatos.php?protocolo=$PROT&token=$TOK" > "$T/st3.json"
checa "mensagem chega ao cidadão" 'Siga para a UPA' "$T/st3.json"
curl -s -o /dev/null -w '%{http_code}' -b "$J1" "$B/central/usuarios.php" | grep -q 403 && ok "operadora não acessa usuários" || ruim "operadora acessou usuários"
for pg in ocorrencias estoque mapa sinan; do
  curl -s -o "$T/pg.html" -w '%{http_code}' -b "$J1" "$B/central/$pg.php" | grep -q 200 && ok "página $pg abre" || ruim "página $pg"
  grep -qiE 'Fatal error|Warning:|Notice:|Deprecated:' "$T/pg.html" && ruim "erro PHP em $pg"
done

echo "4. Unidade de saúde"
J2="$T/h.jar"
if [ "$UN" = "2" ]; then HU=upa@toxiai.test; HS='Upa@Demo2026x'; else HU=hospital@toxiai.test; HS='Hospital@Demo2026'; fi
login "$J2" "$HU" "$HS" > /dev/null
curl -s -b "$J2" -c "$J2" "$B/central/pre-avisos.php" > "$T/pa.html"
checa "unidade vê o pré-aviso" "$PROT" "$T/pa.html"
PID=$(grep -o 'name="id" value="[0-9]*"' "$T/pa.html" | head -1 | grep -o '[0-9]*')
C2=$(csrf "$T/pa.html")
curl -s -b "$J2" -c "$J2" -o /dev/null -d "_csrf=$C2&id=$PID&status=ciente&resposta=Equipe+aguardando" "$B/central/pre-avisos.php"
curl -s "$B/api/relatos.php?protocolo=$PROT&token=$TOK" > "$T/st4.json"
checa "cidadão vê unidade de destino" '"destino":{"nome"' "$T/st4.json"
curl -s -o /dev/null -w '%{http_code}' -b "$J2" "$B/central/ocorrencias.php" | grep -q 403 && ok "unidade não vê a fila inteira" || ruim "unidade viu a fila inteira"
curl -s -b "$J2" "$B/central/estoque.php" > "$T/e.html"
checa "unidade edita só o próprio estoque" 'name="unidade_id"' "$T/e.html"
[ "$(grep -c 'name="unidade_id"' "$T/e.html")" = "1" ] && ok "apenas 1 linha editável" || ruim "mais de uma linha editável"

echo "5. Vigilância e SINAN"
J3="$T/v.jar"
login "$J3" vigilancia@toxiai.test 'Vigilancia@Demo2026' > /dev/null
curl -s -b "$J1" -c "$J1" -o /dev/null -d "_csrf=$C&acao=status&novo=encerrada" "$B/central/ocorrencia.php?id=$OID"
curl -s -b "$J3" -c "$J3" "$B/central/ocorrencia.php?id=$OID" > "$T/vo.html"
C3=$(csrf "$T/vo.html")
NURL=$(curl -s -b "$J3" -c "$J3" -o /dev/null -w '%{redirect_url}' -d "_csrf=$C3&acao=sinan" "$B/central/ocorrencia.php?id=$OID")
echo "$NURL" | grep -q 'sinan.php?id=' && ok "rascunho SINAN criado" || ruim "rascunho SINAN ($NURL)"
NID=${NURL##*=}
curl -s -b "$J3" -c "$J3" -o /dev/null -d "_csrf=$C3&acao=enviar&f[local_picada]=" "$B/central/sinan.php?id=$NID"
curl -s -b "$J3" "$B/central/sinan.php?id=$NID" > "$T/sn.html"
checa "SINAN recusa sem obrigatórios" 'recusou: faltam' "$T/sn.html"
curl -s -b "$J3" -c "$J3" -o /dev/null --data-urlencode "_csrf=$C3" -d "acao=enviar" --data-urlencode "f[municipio_notificacao]=Montes Claros/MG" --data-urlencode "f[unidade_notificadora]=UPA de Demonstração (fictícia)" --data-urlencode "f[local_picada]=Pé" --data-urlencode "f[tempo_atendimento]=10 minutos" "$B/central/sinan.php?id=$NID"
curl -s -b "$J3" "$B/central/sinan.php?id=$NID" > "$T/sn2.html"
checa "SINAN simulado devolve número" 'Enviada · nº SIM' "$T/sn2.html"
for pg in indicadores integracoes cnes; do
  curl -s -o "$T/pg.html" -w '%{http_code}' -b "$J3" "$B/central/$pg.php" | grep -q 200 && ok "página $pg abre" || ruim "página $pg"
  grep -qiE 'Fatal error|Warning:|Notice:|Deprecated:' "$T/pg.html" && ruim "erro PHP em $pg"
done
curl -s -b "$J3" "$B/central/exportar.php?p=30" > "$T/x.csv"
checa "exporta CSV" 'protocolo;canal;status' "$T/x.csv"
grep -q "Meu filho" "$T/x.csv" && ruim "CSV contém o relato livre" || ok "CSV não leva o relato livre"

echo "6. Bloqueio por tentativas"
J4="$T/b.jar"
for i in 1 2 3 4 5; do login "$J4" bloqueio@toxiai.test errada > /dev/null; done
curl -s -c "$J4" -b "$J4" "$B/central/login.php" -o "$T/l.html"
tok=$(grep -o 'name="_csrf" value="[^"]*"' "$T/l.html" | head -1 | sed 's/.*value="//;s/"//')
curl -s -c "$J4" -b "$J4" --data-urlencode "_csrf=$tok" -d "email=bloqueio@toxiai.test&senha=x" "$B/central/login.php" > "$T/bl.html"
checa "bloqueia após 5 tentativas" 'Muitas tentativas' "$T/bl.html"

echo
if [ $FAL -eq 0 ]; then echo "TUDO OK"; else echo "$FAL FALHA(S)"; fi
rm -rf "$T"
exit $FAL
