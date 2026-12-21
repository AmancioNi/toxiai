<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/* Fábrica das pontes + registro de cada chamada. */
final class Pontes
{
    public const SISTEMAS = [
        'sinan'     => ['SINAN', 'Notificação compulsória (Ministério da Saúde)', ['simulado', 'real']],
        'ciatox'    => ['CIATox', 'Teleconsultoria toxicológica', ['simulado', 'real']],
        'regulacao' => ['SAMU 192 / Regulação', 'Abertura e acompanhamento de chamado', ['simulado', 'real']],
        'cnes'      => ['CNES', 'Cadastro de estabelecimentos de saúde', ['simulado', 'dados_abertos']],
    ];

    public static function modo(string $sistema): string
    {
        $m = (string)cfg("integracoes.$sistema", 'simulado');
        return in_array($m, self::SISTEMAS[$sistema][2] ?? ['simulado'], true) ? $m : 'simulado';
    }

    public static function sinan(): SinanGateway
    {
        return self::modo('sinan') === 'real' ? new ConectorReal('sinan') : new SinanSimulado();
    }

    public static function ciatox(): CiatoxGateway
    {
        return self::modo('ciatox') === 'real' ? new ConectorReal('ciatox') : new CiatoxSimulado();
    }

    public static function regulacao(): RegulacaoGateway
    {
        return self::modo('regulacao') === 'real' ? new ConectorReal('regulacao') : new RegulacaoSimulada();
    }

    public static function cnes(): CnesGateway
    {
        return self::modo('cnes') === 'dados_abertos'
            ? new CnesDadosAbertos((string)cfg('integracoes.cnes_api_url'))
            : new CnesSimulado();
    }

    /**
     * Executa a chamada, mede o tempo e grava no log.
     * @return array{ok:bool, dados:mixed, erro:?string}
     */
    public static function chamar(string $sistema, string $operacao, array $requisicao, callable $fn, ?int $ocorrenciaId = null): array
    {
        $ini = microtime(true);
        $ok = true;
        $erro = null;
        $dados = null;
        try {
            $dados = $fn();
        } catch (IntegracaoErro $e) {
            $ok = false;
            $erro = $e->getMessage();
        } catch (Throwable $e) {
            $ok = false;
            $erro = 'Falha inesperada na integração: ' . $e->getMessage();
        }
        $ms = (int)round((microtime(true) - $ini) * 1000);
        try {
            db()->prepare('INSERT INTO integracao_log (sistema, operacao, modo, ocorrencia_id, requisicao, resposta, sucesso, duracao_ms, criado_em) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$sistema, $operacao, self::modo($sistema), $ocorrenciaId,
                           json_encode($requisicao, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                           json_encode($ok ? $dados : ['erro' => $erro], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                           $ok ? 1 : 0, $ms, agora()]);
        } catch (Throwable) {}
        return ['ok' => $ok, 'dados' => $dados, 'erro' => $erro];
    }

    /** Pequena espera para a simulação parecer uma chamada de rede (mantida curta). */
    public static function latencia(): void
    {
        usleep(random_int(120, 380) * 1000);
    }
}
