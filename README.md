# ToxiAi

**Em uma emergência, ninguém deveria precisar preencher um formulário.**

O ToxiAi encurta o caminho entre o susto e o atendimento em acidentes com animais peçonhentos (escorpião, serpentes, aranhas,
abelhas e lagartas). A pessoa conta o que aconteceu com a própria voz, confere um resumo que preserva a dúvida ("acho que foi
um escorpião") e envia para uma **central com login**, que acompanha o caso, indica os hospitais de referência mais próximos,
avisa a unidade e responde para a pessoa no mesmo site.

[![Assista ao pitch do ToxiAi (2:41)](docs/img/pitch-thumb.jpg)](https://youtu.be/oOBRv5rDmwM)

▶️ **[Assista ao pitch e à demo no YouTube (2:41)](https://youtu.be/oOBRv5rDmwM)** · 🌐 **[Teste o site no ar](https://nikollyamancio1797426544159.1430095.meusitehostgator.com.br/toxiai/)** (central em `/toxiai/central/`)

> Projeto do 1º Hackathon Tech Girls (Saúde Pública no Brasil). **Casos, pessoas e estoques são fictícios. Os hospitais são reais, da lista pública do Ministério da Saúde, e não recebem nada deste sistema.**
> O ToxiAi não faz diagnóstico nem triagem e não substitui profissionais de saúde. Em emergência real, ligue **192**.

## O problema

- Em 2026 o Brasil já registrou **347.593 acidentes com animais peçonhentos**, mais de mil por dia, e o ano ainda não acabou.
- Foram **557 mortes**. 215 por escorpião, 30 delas de crianças de 0 a 9 anos.
- **1 em cada 3** pessoas picadas por escorpião demorou mais de 1 hora para ser atendida.

Fonte: Ministério da Saúde, [Sinan/TabNet (DATASUS)](http://tabnet.datasus.gov.br/cgi/deftohtm.exe?sinannet/cnv/animaisbr.def), casos notificados em 2026, atualizados em 19/11/2026 e sujeitos a revisão.

Nesse tipo de acidente, tempo é tudo. Mas quem está ao lado da vítima está assustado: não sabe o que fazer, não sabe qual
hospital tem o soro e, quando consegue pedir ajuda, a informação chega solta e precisa ser repetida a cada etapa.

## O que a gente construiu

| Passo | O que acontece |
|---|---|
| 1. **Contar** | No site, a pessoa grava a voz, digita ou usa um áudio de exemplo. Sem cadastro, sem menus, sem campos obrigatórios. |
| 2. **Conferir** | A IA transcreve e organiza **só o que foi dito**: idade, animal, local da picada, tempo, município. O "acho que" continua marcado como dúvida. A pessoa corrige o que quiser e confirma. |
| 3. **Acompanhar** | A ficha chega pronta na central, sem ninguém redigitar. A equipe define a prioridade, vê os hospitais de referência mais próximos para aquele animal e manda um pré-aviso para a unidade. **A ficha chega antes da vítima.** |
| 4. **Responder** | A central muda o status e manda mensagem. A resposta aparece no celular da pessoa, no mesmo site, com o hospital indicado e o lembrete do 192. |

E, para quem só precisa saber para onde ir, o **mapa de soro** mostra os hospitais de referência mais perto, com 2.271 hospitais
e unidades reais dos 27 estados. O site ainda traz primeiros socorros e um **guia dos animais peçonhentos**, com fotos, perigos
e prevenção.

### IA com responsabilidade

- A IA (Whisper e GPT-OSS 20B pela Groq) organiza o relato, mas **não diagnostica, não indica soro e não escolhe hospital**. Quem decide é sempre a equipe de saúde.
- O sistema confere a resposta da IA: números por extenso, município na lista do IBGE, estado só se foi dito, trechos de dúvida que existam no texto.
- Sem chave, com falha ou acima do limite, entram as regras de `app/lib/Extrator.php` e nada trava. O áudio não é guardado.

### Conectado ao SUS

A proposta é ligar o ToxiAi ao **SAMU 192**, ao **CIATox**, ao **SINAN** e ao **CNES**. No protótipo, cada ponte tem uma interface
própria: SAMU, CIATox e SINAN funcionam em modo simulado, o CNES usa os dados abertos do Ministério da Saúde e o pré-aviso a
hospital ou UPA funciona de verdade na central, com unidades fictícias. Detalhes em [docs/INTEGRACOES.md](docs/INTEGRACOES.md).

## O que tem aqui

| Parte | Onde | O que faz |
|---|---|---|
| Site do cidadão | `index.html` | Guia de orientação (192, primeiros socorros, onde tem soro, guia dos bichos) e o fluxo "contar o que aconteceu", que envia o relato de verdade para a central e mostra as respostas. Foto do animal opcional. |
| Central | `central/` | Login por perfil, fila de casos, ficha conferida, prioridade definida por humano, pré-aviso à unidade, mensagens para a pessoa, estoque de soro, mapa, notificações SINAN, indicadores, consulta CNES, log de integrações, usuários e auditoria. |
| API | `api/` | `relatos.php` (envio e acompanhamento por protocolo + token), `extrair.php` (campos com dúvida preservada), `unidades.php` (hospitais reais mais próximos para o animal), `municipios.php` (cidades por estado), `hospitais.php` (pontos e fichas do mapa). |
| Pontes com o governo | `app/integracoes/` | Uma interface por sistema (SINAN, CIATox, SAMU/Regulação, CNES). Implementações simuladas, CNES por dados abertos e ponto de encaixe para conectores oficiais. |

## Perfis

| Perfil | Pode |
|---|---|
| Central de regulação (`operador`) | Ver e conduzir casos, mudar status e prioridade, falar com a pessoa, enviar pré-aviso, acionar SAMU e CIATox (simulados), criar rascunho SINAN, revisar foto. |
| Unidade de saúde (`hospital`) | Responder pré-avisos da própria unidade, ver os casos destinados a ela, atualizar o próprio estoque de soro. |
| Vigilância (`vigilancia`) | Indicadores, exportação CSV sem dados pessoais, notificações SINAN (enviar), log de integrações, consulta CNES, importação de séries do TabNet. |
| Gestão (`admin`) | Tudo, mais usuários, auditoria e teste das pontes. |

Logins de demonstração aparecem na tela de entrada enquanto `modo_demo` estiver ligado. A senha do admin é gerada na instalação.

## Como testar em 1 minuto

1. Abra o [site](https://nikollyamancio1797426544159.1430095.meusitehostgator.com.br/toxiai/#simulacao), vá em **Simulação** e toque em **Contar o que aconteceu**.
2. Escolha um **Áudio exemplo**, toque em **Organizar meu relato**, confira o resumo e envie. Guarde o protocolo.
3. Em outra aba, abra a [central](https://nikollyamancio1797426544159.1430095.meusitehostgator.com.br/toxiai/central/), entre com o login de demonstração da central de regulação e abra a ficha.
4. Marque como recebida, defina a prioridade, indique um hospital e mande uma mensagem. Volte à primeira aba: a resposta aparece sozinha.

## Rodar no computador (2 minutos)

Precisa de PHP 8.1 ou mais novo com `pdo_sqlite`.

```bash
cp app/config.sample.php app/config.php   # já vem com SQLite
php install.php                           # cria o banco e mostra a senha do admin
php -S 127.0.0.1:8080                     # abra http://127.0.0.1:8080
bash tests/smoke.sh http://127.0.0.1:8080 # teste do fluxo completo (cerca de 50 verificações)
```

## Publicar na HostGator

Passo a passo em [docs/INSTALACAO.md](docs/INSTALACAO.md).

## Segurança

Senhas com `password_hash` (bcrypt), sessão com cookie HttpOnly/SameSite e troca de ID no login, saída automática por inatividade,
CSRF em todos os formulários, bloqueio após 5 tentativas de login em 15 minutos, consultas preparadas (PDO), permissões por perfil
checadas no servidor, trilha de auditoria, fotos fora do acesso público, pastas internas bloqueadas por `.htaccess`, limite de
envios por IP na API pública e exportação sem o texto livre do relato.

## Tecnologias

PHP 8 sem dependências, MySQL (HostGator) ou SQLite, HTML/CSS/JS puro. Mapa 3D com MapLibre GL 5.24.2, ruas e prédios do
OpenFreeMap/OpenStreetMap e relevo do Terrain Tiles (AWS), sem chave. Reserva em 2D com Leaflet 1.9.4; sem internet, entra um desenho próprio do Brasil. **IA pela Groq** (`app/lib/IA.php`), ligada quando há chave em `app/config.php`:
Whisper transcreve a voz gravada no site e o GPT-OSS 20B organiza o relato em campos, preservando a dúvida.
Próximas etapas: modelo de visão para a foto e busca vetorial de imagens de referência.

## Hospitais reais

- 2.271 hospitais e unidades dos 27 estados, com endereço, telefone, atendimentos informados e localização (`app/dados/hospitais.json`).
- Base: listas por estado dos hospitais de referência (PESA), página do Ministério da Saúde atualizada em 24/07/2026. Conferência de
  cadastro e coordenadas pelo CNES (API de dados abertos), consultado em 17/12/2026. Municípios e contornos: IBGE.
- A lista diz **quais acidentes** cada hospital atende, **não a quantidade de soro**. O sistema nunca mostra estoque de hospital real e
  sempre pede para confirmar por telefone ou pelo 192.
- 82 registros têm localização aproximada (centro do município), 81 têm alguma pendência no CNES e 51 não trazem soro listado. Isso aparece na tela.
- Distâncias em linha reta, a partir do centro do município.
- Pré-aviso e estoque funcionam só nas 2 unidades de demonstração, que são fictícias.

## Fontes de dados públicos
- Ministério da Saúde, [Sinan/TabNet (DATASUS)](http://tabnet.datasus.gov.br/cgi/deftohtm.exe?sinannet/cnv/animaisbr.def): números nacionais de 2026, parciais, atualizados em 19/11/2026.
- [Hospitais de referência para atendimento (PESA)](https://www.gov.br/saude/pt-br/assuntos/saude-de-a-a-z/a/animais-peconhentos/hospitais-de-referencia/hospitais-de-referencia-para-atendimento), gov.br.
- CNES, API de dados abertos do Ministério da Saúde (`apidadosabertos.saude.gov.br`).
- TabNet/DATASUS (SINAN) para séries históricas importadas pela vigilância.

## Sobre o vídeo

O pitch foi montado a partir do site no ar: a demo é uma gravação real do fluxo (relato TX-00013, fictício), os gráficos foram
animados em HTML e a narração foi gerada com a voz clonada da autora (ElevenLabs).
