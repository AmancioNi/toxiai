# Instalar o ToxiAi na HostGator

Tempo estimado: 15 minutos. Tudo é feito pelo cPanel, sem terminal.

## 1. Conferir o PHP

cPanel → **Selecionar versão do PHP** (ou "MultiPHP Manager"): escolha **PHP 8.1 ou mais novo** para o domínio.
Confirme que as extensões `pdo_mysql`, `mbstring`, `curl` e `json` estão marcadas (normalmente já vêm).

## 2. Criar o banco MySQL

cPanel → **Bancos de dados MySQL**:

1. Crie um banco, por exemplo `toxiai` (o cPanel vai chamar de `seuusuario_toxiai`).
2. Crie um usuário com senha forte (ex.: `seuusuario_tx`).
3. Em "Adicionar usuário ao banco", ligue os dois e marque **Todos os privilégios**.

Anote nome do banco, usuário e senha.

## 3. Enviar os arquivos

cPanel → **Gerenciador de arquivos** → `public_html`:

1. Crie a pasta `toxiai` (ou use a raiz do domínio, se preferir).
2. Clique em **Carregar** e envie o arquivo `toxiai.zip`.
3. Clique com o botão direito no zip → **Extrair**. Confira que ficou `public_html/toxiai/index.html`, `public_html/toxiai/central/` etc.
4. Apague o zip.

> Arquivos ocultos: ative "Mostrar arquivos ocultos" nas Configurações do Gerenciador para ver os `.htaccess`. Eles precisam estar lá.

## 4. Configurar

Dentro de `toxiai/app/`, copie `config.sample.php` para **`config.php`** e edite:

```php
'db' => [
    'driver'  => 'mysql',
    'host'    => 'localhost',
    'porta'   => 3306,
    'nome'    => 'seuusuario_toxiai',
    'usuario' => 'seuusuario_tx',
    'senha'   => 'a senha do passo 2',
],
'chave_instalacao' => 'um-texto-longo-e-aleatorio-com-mais-de-16-letras',
```

Deixe `'modo_demo' => true` durante a avaliação do hackathon (mostra os logins de teste na tela de entrada).

## 5. Instalar o banco

No navegador, abra uma única vez:

```
https://seudominio.com.br/toxiai/install.php?chave=A_CHAVE_QUE_VOCE_COLOCOU
```

A página cria as tabelas, carrega os 2.271 hospitais reais, os municípios e os casos fictícios, e **mostra a senha do admin uma única vez**. Anote.
Depois disso o instalador se bloqueia sozinho (arquivo `data/.instalado`).

Alternativa: cPanel → phpMyAdmin → Importar `sql/schema.mysql.sql` cria só as tabelas (sem os hospitais nem os dados de demonstração, então o mapa fica vazio: prefira o instalador).

## 6. Testar

- Site do cidadão: `https://seudominio.com.br/toxiai/`
- Central: `https://seudominio.com.br/toxiai/central/`
- Teste de segurança rápido: `https://seudominio.com.br/toxiai/app/config.php` precisa dar **403 (proibido)**.
- **IA (opcional):** cole a chave da Groq em `'chave'` dentro de `'groq'` no `config.php` do servidor. Sem chave, o site funciona com as regras e o botão de gravar voz fica desligado. A gravação de voz só funciona com o site em **HTTPS** (cadeado no navegador); ative o SSL grátis da HostGator no cPanel.

Roteiro de 3 minutos para mostrar o fluxo:

1. No site, aba Simulação → "Contar o que aconteceu" → confirme o resumo e envie. Anote o protocolo.
2. Em outra aba, entre na central como **Central de regulação**. O caso aparece no topo da fila. Abra, clique em "Marcar como recebida" use "Indicar à pessoa" em um hospital real da lista e envie o pré-aviso para o Hospital de Demonstração.
3. Volte ao site: o status muda sozinho em até 5 segundos.
4. Entre como **Hospital (fictício)**, confirme o pré-aviso. O site da pessoa mostra a unidade de destino.
5. Como operadora, clique em "Encerrar caso". Depois entre como **Vigilância**, abra o caso, gere a ficha SINAN, complete e envie: volta um número simulado.

## 7. Depois da avaliação

- Troque `modo_demo` para `false`.
- Entre como admin e troque a senha em "Minha senha".
- Ative o HTTPS forçado descomentando as 3 linhas no `.htaccess` (depois que o SSL do domínio estiver ativo no cPanel).

## Problemas comuns

| Sintoma | Causa provável |
|---|---|
| "O banco de dados ainda não foi instalado" | Rode o passo 5, ou confira usuário/senha no `config.php`. |
| Erro 500 em todas as páginas | Versão do PHP abaixo de 8.1. |
| `app/config.php` abre no navegador | Os `.htaccess` não foram enviados (arquivos ocultos). |
| Consulta CNES em dados abertos falha | A API do Ministério pode estar fora do ar; volte `'cnes' => 'simulado'`. |
