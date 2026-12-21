-- ToxiAi: tabelas para MySQL (importe pelo phpMyAdmin se não usar install.php)
-- Só cria as tabelas. Os hospitais e municípios são carregados pelo install.php (app/dados).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS unidades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  cnes VARCHAR(7) NULL UNIQUE,
  nome VARCHAR(160) NOT NULL,
  tipo VARCHAR(60) NOT NULL,
  municipio VARCHAR(80) NOT NULL,
  uf CHAR(2) NOT NULL,
  endereco VARCHAR(200) NULL,
  telefone VARCHAR(80) NULL,
  ibge INT NULL,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  local_aprox TINYINT NOT NULL DEFAULT 0,
  rede_frio TINYINT NOT NULL DEFAULT 0,
  cadastro_pendente TINYINT NOT NULL DEFAULT 0,
  referencia_soro TINYINT NOT NULL DEFAULT 0,
  ficticia TINYINT NOT NULL DEFAULT 1,
  ativo TINYINT NOT NULL DEFAULT 1
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS unidade_soros (
  unidade_id INT UNSIGNED NOT NULL,
  soro VARCHAR(10) NOT NULL,
  PRIMARY KEY (unidade_id, soro),
  FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS municipios (
  ibge INT NOT NULL PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  busca VARCHAR(80) NOT NULL,
  uf CHAR(2) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  senha_hash VARCHAR(255) NOT NULL,
  perfil VARCHAR(20) NOT NULL,
  unidade_id INT UNSIGNED NULL,
  ativo TINYINT NOT NULL DEFAULT 1,
  trocar_senha TINYINT NOT NULL DEFAULT 0,
  ultimo_login DATETIME NULL,
  criado_em DATETIME NOT NULL,
  FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tentativas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  chave VARCHAR(200) NOT NULL,
  criado_em DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS estoque_soro (
  unidade_id INT UNSIGNED NOT NULL,
  soro VARCHAR(10) NOT NULL,
  ampolas INT NOT NULL DEFAULT 0,
  atualizado_em DATETIME NOT NULL,
  atualizado_por INT UNSIGNED NULL,
  PRIMARY KEY (unidade_id, soro),
  FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ocorrencias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  protocolo VARCHAR(12) NOT NULL UNIQUE,
  token_acesso VARCHAR(64) NOT NULL,
  canal VARCHAR(20) NOT NULL,
  status VARCHAR(20) NOT NULL,
  prioridade VARCHAR(20) NOT NULL DEFAULT 'nao_definida',
  relato MEDIUMTEXT NULL,
  campos MEDIUMTEXT NOT NULL,
  animal_grupo VARCHAR(20) NOT NULL DEFAULT 'desconhecido',
  municipio VARCHAR(80) NULL,
  foto VARCHAR(80) NULL,
  foto_sugestao MEDIUMTEXT NULL,
  foto_revisao VARCHAR(20) NULL,
  unidade_destino_id INT UNSIGNED NULL,
  operador_id INT UNSIGNED NULL,
  desfecho VARCHAR(200) NULL,
  criado_em DATETIME NOT NULL,
  recebido_em DATETIME NULL,
  encerrado_em DATETIME NULL,
  atualizado_em DATETIME NOT NULL,
  FOREIGN KEY (unidade_destino_id) REFERENCES unidades(id),
  FOREIGN KEY (operador_id) REFERENCES usuarios(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eventos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ocorrencia_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(30) NOT NULL,
  texto MEDIUMTEXT NOT NULL,
  visivel_cidadao TINYINT NOT NULL DEFAULT 0,
  usuario_id INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pre_avisos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ocorrencia_id INT UNSIGNED NOT NULL,
  unidade_id INT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL,
  resumo MEDIUMTEXT NOT NULL,
  enviado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  respondido_em DATETIME NULL,
  respondido_por INT UNSIGNED NULL,
  resposta VARCHAR(300) NULL,
  FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id),
  FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes_sinan (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ocorrencia_id INT UNSIGNED NOT NULL,
  numero VARCHAR(30) NULL,
  status VARCHAR(20) NOT NULL,
  dados MEDIUMTEXT NOT NULL,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  enviado_em DATETIME NULL,
  FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS integracao_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sistema VARCHAR(20) NOT NULL,
  operacao VARCHAR(60) NOT NULL,
  modo VARCHAR(20) NOT NULL,
  ocorrencia_id INT UNSIGNED NULL,
  requisicao MEDIUMTEXT NULL,
  resposta MEDIUMTEXT NULL,
  sucesso TINYINT NOT NULL,
  duracao_ms INT NOT NULL,
  criado_em DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auditoria (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NULL,
  acao VARCHAR(60) NOT NULL,
  alvo VARCHAR(80) NULL,
  detalhes VARCHAR(500) NULL,
  ip VARCHAR(45) NULL,
  criado_em DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS referencias_imagem (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  animal VARCHAR(40) NOT NULL,
  grupo VARCHAR(20) NOT NULL,
  arquivo VARCHAR(120) NOT NULL,
  tracos VARCHAR(500) NOT NULL,
  fonte VARCHAR(200) NOT NULL,
  licenca VARCHAR(60) NOT NULL,
  vetor MEDIUMTEXT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_oc_status ON ocorrencias (status);

CREATE INDEX idx_mun_busca ON municipios (busca);

CREATE INDEX idx_mun_uf ON municipios (uf);

CREATE INDEX idx_us_soro ON unidade_soros (soro);

CREATE INDEX idx_ev_oc ON eventos (ocorrencia_id);

CREATE INDEX idx_tent ON tentativas (chave, criado_em);

CREATE INDEX idx_log_sis ON integracao_log (sistema, criado_em);

