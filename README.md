# ToxiAi

Serviço educativo para acidentes com animais peçonhentos (escorpião, serpentes, aranhas, abelhas e lagartas).
A pessoa conta o que aconteceu, confere um resumo que preserva a dúvida ("acho que foi um escorpião") e envia
para uma **central com login**, que acompanha o caso, indica os hospitais de referência mais próximos e prepara a
notificação ao SINAN.

> Projeto do 1º Hackathon Tech Girls (Saúde Pública no Brasil). **Casos, pessoas e estoques são fictícios. Os hospitais são reais, da lista pública do Ministério da Saúde, e não recebem nada deste sistema.**
> O ToxiAi não faz diagnóstico nem triagem e não substitui profissionais de saúde. Em emergência real, ligue **192**.

**Site de demonstração no ar:** https://nikollyamancio1797426544159.1430095.meusitehostgator.com.br/toxiai/ (central em `/toxiai/central/`)

## O que tem aqui

| Parte | Onde | O que faz |
|---|---|---|
| Site do cidadão | `index.html` | Guia de orientação (192, primeiros socorros, onde tem soro, guia dos bichos) e o fluxo "contar o que aconteceu", que envia o relato de verdade para a central e mostra as respostas. Foto do animal opcional. |
| Central | `central/` | Login por perfil, fila de casos, ficha conferida, prioridade definida por humano, pré-aviso à unidade, mensagens para a pessoa, estoque de soro, mapa, notificações SINAN, indicadores, consulta CNES, log de integrações, usuários e auditoria. |
| API | `api/` | `relatos.php` (envio e acompanhamento por protocolo + token), `extrair.php` (campos com dúvida preservada), `unidades.php` (hospitais reais mais próximos para o animal), `municipios.php` (cidades por estado), `hospitais.php` (pontos e fichas do mapa). |
| Pontes com o governo | `app/integracoes/` | Uma interface por sistema (SINAN, CIATox, SAMU/Regulação, CNES). Implementações simuladas, CNES por dados abertos e ponto de encaixe para conectores oficiais. Detalhes em [docs/INTEGRACOES.md](docs/INTEGRACOES.md). |

## Perfis

| Perfil | Pode |
|---|---|
| Central de regulação (`operador`) | Ver e conduzir casos, mudar status e prioridade, falar com a pessoa, enviar pré-aviso, acionar SAMU e CIATox (simulados), criar rascunho SINAN, revisar foto. |
| Unidade de saúde (`hospital`) | Responder pré-avisos da própria unidade, ver os casos destinados a ela, atualizar o próprio estoque de soro. |
| Vigilância (`vigilancia`) | Indicadores, exportação CSV sem dados pessoais, notificações SINAN (enviar), log de integrações, consulta CNES, importação de séries do TabNet. |
| Gestão (`admin`) | Tudo, mais usuários, auditoria e teste das pontes. |

Logins de demonstração aparecem na tela de entrada enquanto `modo_demo` estiver ligado. A senha do admin é gerada na instalação.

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
Whisper transcreve a voz gravada no site e o GPT-OSS 20B organiza o relato em campos, preservando a dúvida. O sistema confere a
resposta da IA (números por extenso, município na lista do IBGE, estado só se foi dito, trechos de dúvida que existam no texto) e,
sem chave, com falha ou acima do limite por aparelho, usa as regras de `app/lib/Extrator.php`. O áudio não é guardado.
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
