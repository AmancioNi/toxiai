<?php
declare(strict_types=1);

/* Conexão PDO (MySQL na HostGator ou SQLite para testes) e criação das tabelas. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $c = cfg('db');
        $op = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        if (($c['driver'] ?? 'sqlite') === 'mysql') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int)($c['porta'] ?? 3306), $c['nome']);
            self::$pdo = new PDO($dsn, $c['usuario'], $c['senha'], $op);
            self::$pdo->exec("SET time_zone = '-03:00'");
        } else {
            $arq = $c['sqlite'];
            if (!is_dir(dirname($arq))) mkdir(dirname($arq), 0750, true);
            self::$pdo = new PDO('sqlite:' . $arq, null, null, $op);
            self::$pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 4000;');
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        return (cfg('db.driver') === 'mysql') ? 'mysql' : 'sqlite';
    }

    /** Lista de comandos CREATE TABLE no dialeto do banco configurado. */
    public static function esquema(?string $driver = null): array
    {
        $d = $driver ?? self::driver();
        $pk = $d === 'mysql' ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $fk = $d === 'mysql' ? 'INT UNSIGNED' : 'INTEGER';
        $txt = $d === 'mysql' ? 'MEDIUMTEXT' : 'TEXT';
        $fim = $d === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $sql = [];

        $sql[] = "CREATE TABLE IF NOT EXISTS unidades (
            id $pk,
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
        )$fim";

        // Atendimentos que a lista oficial informa para cada hospital (sem quantidade).
        $sql[] = "CREATE TABLE IF NOT EXISTS unidade_soros (
            unidade_id $fk NOT NULL,
            soro VARCHAR(10) NOT NULL,
            PRIMARY KEY (unidade_id, soro),
            FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS municipios (
            ibge INT NOT NULL PRIMARY KEY,
            nome VARCHAR(80) NOT NULL,
            busca VARCHAR(80) NOT NULL,
            uf CHAR(2) NOT NULL,
            lat DECIMAL(9,6) NOT NULL,
            lng DECIMAL(9,6) NOT NULL
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS usuarios (
            id $pk,
            nome VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL UNIQUE,
            senha_hash VARCHAR(255) NOT NULL,
            perfil VARCHAR(20) NOT NULL,
            unidade_id $fk NULL,
            ativo TINYINT NOT NULL DEFAULT 1,
            trocar_senha TINYINT NOT NULL DEFAULT 0,
            ultimo_login DATETIME NULL,
            criado_em DATETIME NOT NULL,
            FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS tentativas (
            id $pk,
            chave VARCHAR(200) NOT NULL,
            criado_em DATETIME NOT NULL
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS estoque_soro (
            unidade_id $fk NOT NULL,
            soro VARCHAR(10) NOT NULL,
            ampolas INT NOT NULL DEFAULT 0,
            atualizado_em DATETIME NOT NULL,
            atualizado_por $fk NULL,
            PRIMARY KEY (unidade_id, soro),
            FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS ocorrencias (
            id $pk,
            protocolo VARCHAR(12) NOT NULL UNIQUE,
            token_acesso VARCHAR(64) NOT NULL,
            canal VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL,
            prioridade VARCHAR(20) NOT NULL DEFAULT 'nao_definida',
            relato $txt NULL,
            campos $txt NOT NULL,
            animal_grupo VARCHAR(20) NOT NULL DEFAULT 'desconhecido',
            municipio VARCHAR(80) NULL,
            foto VARCHAR(80) NULL,
            foto_sugestao $txt NULL,
            foto_revisao VARCHAR(20) NULL,
            unidade_destino_id $fk NULL,
            operador_id $fk NULL,
            desfecho VARCHAR(200) NULL,
            criado_em DATETIME NOT NULL,
            recebido_em DATETIME NULL,
            encerrado_em DATETIME NULL,
            atualizado_em DATETIME NOT NULL,
            FOREIGN KEY (unidade_destino_id) REFERENCES unidades(id),
            FOREIGN KEY (operador_id) REFERENCES usuarios(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS eventos (
            id $pk,
            ocorrencia_id $fk NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            texto $txt NOT NULL,
            visivel_cidadao TINYINT NOT NULL DEFAULT 0,
            usuario_id $fk NULL,
            criado_em DATETIME NOT NULL,
            FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS pre_avisos (
            id $pk,
            ocorrencia_id $fk NOT NULL,
            unidade_id $fk NOT NULL,
            status VARCHAR(20) NOT NULL,
            resumo $txt NOT NULL,
            enviado_por $fk NULL,
            criado_em DATETIME NOT NULL,
            respondido_em DATETIME NULL,
            respondido_por $fk NULL,
            resposta VARCHAR(300) NULL,
            FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id),
            FOREIGN KEY (unidade_id) REFERENCES unidades(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS notificacoes_sinan (
            id $pk,
            ocorrencia_id $fk NOT NULL,
            numero VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL,
            dados $txt NOT NULL,
            criado_por $fk NULL,
            criado_em DATETIME NOT NULL,
            enviado_em DATETIME NULL,
            FOREIGN KEY (ocorrencia_id) REFERENCES ocorrencias(id)
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS integracao_log (
            id $pk,
            sistema VARCHAR(20) NOT NULL,
            operacao VARCHAR(60) NOT NULL,
            modo VARCHAR(20) NOT NULL,
            ocorrencia_id $fk NULL,
            requisicao $txt NULL,
            resposta $txt NULL,
            sucesso TINYINT NOT NULL,
            duracao_ms INT NOT NULL,
            criado_em DATETIME NOT NULL
        )$fim";

        $sql[] = "CREATE TABLE IF NOT EXISTS auditoria (
            id $pk,
            usuario_id $fk NULL,
            acao VARCHAR(60) NOT NULL,
            alvo VARCHAR(80) NULL,
            detalhes VARCHAR(500) NULL,
            ip VARCHAR(45) NULL,
            criado_em DATETIME NOT NULL
        )$fim";

        // Banco de imagens de referência para a identificação por foto (RAG visual).
        $sql[] = "CREATE TABLE IF NOT EXISTS referencias_imagem (
            id $pk,
            animal VARCHAR(40) NOT NULL,
            grupo VARCHAR(20) NOT NULL,
            arquivo VARCHAR(120) NOT NULL,
            tracos VARCHAR(500) NOT NULL,
            fonte VARCHAR(200) NOT NULL,
            licenca VARCHAR(60) NOT NULL,
            vetor $txt NULL
        )$fim";

        $sql[] = "CREATE INDEX idx_oc_status ON ocorrencias (status)";
        $sql[] = "CREATE INDEX idx_mun_busca ON municipios (busca)";
        $sql[] = "CREATE INDEX idx_mun_uf ON municipios (uf)";
        $sql[] = "CREATE INDEX idx_us_soro ON unidade_soros (soro)";
        $sql[] = "CREATE INDEX idx_ev_oc ON eventos (ocorrencia_id)";
        $sql[] = "CREATE INDEX idx_tent ON tentativas (chave, criado_em)";
        $sql[] = "CREATE INDEX idx_log_sis ON integracao_log (sistema, criado_em)";
        return $sql;
    }

    public static function criarTabelas(): void
    {
        $pdo = self::pdo();
        foreach (self::esquema() as $s) {
            try { $pdo->exec($s); } catch (PDOException $e) {
                // Índice já existe: ignora.
                if (!str_starts_with($s, 'CREATE INDEX')) throw $e;
            }
        }
    }
}
