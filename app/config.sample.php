<?php
/*
 * ToxiAi — configuração.
 * Copie este arquivo para app/config.php e preencha. NUNCA envie app/config.php ao GitHub.
 */
return [
    // URL base onde o sistema fica (sem barra no fim). Ex.: 'https://seudominio.com.br/toxiai'
    'url_base' => '',

    // Banco de dados. Na HostGator use MySQL (crie o banco e o usuário no cPanel > Bancos de dados MySQL).
    // Para testar no computador, 'sqlite' funciona sem instalar nada.
    'db' => [
        'driver'   => 'sqlite',                 // 'mysql' ou 'sqlite'
        'sqlite'   => __DIR__ . '/../data/toxiai.sqlite',
        'host'     => 'localhost',
        'porta'    => 3306,
        'nome'     => 'cpaneluser_toxiai',
        'usuario'  => 'cpaneluser_toxiai',
        'senha'    => '',
    ],

    // Modo demonstração: mostra os logins de teste na tela de login. Desligue depois da avaliação.
    'modo_demo' => true,

    // Chave usada só pelo instalador web (install.php). Troque por um texto longo e aleatório.
    'chave_instalacao' => 'troque-esta-chave',

    // Inteligência artificial (Groq). Sem chave, o sistema usa a extração por regras e pula voz/foto por IA.
    'groq' => [
        'chave'         => '',                       // gsk_...
        'modelo_texto'  => 'openai/gpt-oss-20b',
        'modelo_voz'    => 'whisper-large-v3-turbo',
        'modelo_visao'  => 'qwen/qwen3.8-27b',
        'timeout'       => 25,
        'voz'           => true,                     // gravação de voz no site (precisa de HTTPS fora do computador local)
        'pedidos_por_hora_ip' => 40,               // organização por IA; acima disso usa as regras
        'audios_por_hora_ip'  => 20,
    ],

    // Pontes com sistemas do governo.
    //  'simulado'  = responde com dados fictícios e registra tudo no log de integrações.
    //  'dados_abertos' (só CNES) = consulta a API pública de dados abertos do Ministério da Saúde.
    //  'real'      = conector oficial; exige credenciamento junto ao órgão (ver docs/INTEGRACOES.md).
    'integracoes' => [
        'cnes'      => 'dados_abertos', // 'simulado' | 'dados_abertos'
        'sinan'     => 'simulado',      // 'simulado' | 'real'
        'ciatox'    => 'simulado',      // 'simulado' | 'real'
        'regulacao' => 'simulado',      // SAMU 192: 'simulado' | 'real'
        'cnes_api_url' => 'https://apidadosabertos.saude.gov.br/cnes/estabelecimentos',
    ],

    // Segurança
    'sessao_minutos'      => 30,   // sai sozinho depois de X minutos parado
    'login_max_tentativas'=> 5,    // por e-mail + IP, a cada 15 minutos
    'relatos_por_hora_ip' => 12,   // limite de envio de relatos pelo site do cidadão
    'foto_max_mb'         => 4,
];
