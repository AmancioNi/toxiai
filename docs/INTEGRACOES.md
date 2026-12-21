# Pontes com os sistemas do governo

A central nunca fala direto com um sistema externo. Ela chama uma **interface** (`app/integracoes/Contratos.php`),
e a implementação é escolhida em `app/config.php`:

```php
'integracoes' => [
    'cnes'      => 'dados_abertos',  // ou 'simulado'
    'sinan'     => 'simulado',  // ou 'real'
    'ciatox'    => 'simulado',  // ou 'real'
    'regulacao' => 'simulado',  // ou 'real'
],
```

Toda chamada passa por `Pontes::chamar()`, que grava no banco o que foi enviado, o que voltou, o modo, o tempo e se deu certo.
Isso aparece na central em **Integrações**, para a banca ver a ponte funcionando.

| Sistema | Interface | Hoje | Para virar real |
|---|---|---|---|
| **CNES** (estabelecimentos de saúde) | `CnesGateway` | `CnesSimulado` (unidades já carregadas no sistema) e `CnesDadosAbertos` (API pública, dados reais, só leitura) | Já é real no modo `dados_abertos`. Testado em 17/12/2026. Usado para consulta na central e para conferir cadastro e coordenadas dos hospitais. Na HostGator, conferir em "Integrações → Testar ponte". |
| **SINAN** (notificação compulsória) | `SinanGateway` | `SinanSimulado` valida os campos obrigatórios e devolve número `SIM…` | Não há API pública. O caminho oficial é a secretaria de saúde notificar pelo e-SUS Sinan / RNDS, com credenciamento e certificado digital. A ficha gerada pela central já está no formato para conferência. |
| **CIATox** (teleconsultoria toxicológica) | `CiatoxGateway` | `CiatoxSimulado` devolve orientações gerais públicas e os soros de referência | Atendimento real é por telefone (Disque-Intoxicação 0800 722 6001) e por convênio com cada centro. Integração dependeria de acordo formal. |
| **SAMU 192 / Regulação** | `RegulacaoGateway` | `RegulacaoSimulada` abre chamado `SIM192-…` e a situação avança com o tempo | Depende do sistema de regulação usado pela central municipal/regional e de acordo com ela. |

No modo `real`, sem conector implementado, a chamada **falha com uma explicação** (`ConectorReal`). O sistema nunca finge uma conexão.

## Como escrever um conector real

1. Crie `app/integracoes/SinanRnds.php` com `final class SinanRnds implements SinanGateway`.
2. Implemente `enviarNotificacao(array $ficha): array` devolvendo `['numero' => ..., 'situacao' => ..., 'mensagem' => ...]`.
3. Em caso de erro, lance `IntegracaoErro` com uma mensagem que a operadora entenda.
4. Em `Pontes::sinan()`, troque `new ConectorReal('sinan')` por `new SinanRnds(...)`.

## Dados públicos usados

- **Números nacionais** (painel e indicadores): Sinan/TabNet (DATASUS), casos notificados em 2026, dados parciais atualizados em 19/11/2026. Para atualizar: consultar o TabNet e trocar os valores em `app/lib/Indicadores.php` e no topo do `index.html`.
- **Hospitais de referência / PESA**: 2.271 hospitais reais dos 27 estados, extraídos das listas oficiais do gov.br e conferidos no CNES (`app/dados/hospitais.json`). Sem quantidade de soro, porque não há fonte pública.
- **Séries do TabNet**: a vigilância importa um CSV exportado do TabNet (SINAN) em Indicadores e vê o gráfico ao lado dos casos do sistema.

## Identificação por foto (próxima etapa)

Hoje a pessoa pode anexar uma foto e a central faz a **revisão humana** (compatível com um grupo, ou inconclusiva).
A tabela `referencias_imagem` já guarda o banco de imagens de referência (as 8 fotos do guia) com os traços de cada animal e uma
coluna `vetor` para embeddings. O plano, a decidir com a Nikolly:

1. Gerar embeddings das imagens de referência (CLIP). Se o Oracle ADW for 23ai, usar AI Vector Search com o modelo ONNX dentro do banco, acessado pelo ORDS; a HostGator não roda CLIP.
2. Para cada foto recebida, buscar os 3 mais parecidos e mostrar "identificação provável" com o grau de similaridade.
3. Opcional: modelo de visão da Groq comparando a foto com as 3 referências.
4. Sempre "possível", nunca diagnóstico, com o aviso de que não substitui profissional e com revisão da central.

Para um banco real de referência, usar fotos com licença livre e crédito (iNaturalist, Wikimedia Commons).
