<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/*
 * Regulação / SAMU 192 simulada. O número do chamado carrega a hora de abertura,
 * e a situação avança com o tempo para a demonstração parecer viva.
 */
final class RegulacaoSimulada implements RegulacaoGateway
{
    private const ETAPAS = [
        [0, 'em_regulacao', 'Chamado em análise pela regulação médica (simulado).'],
        [2, 'viatura_designada', 'Viatura designada (simulado).'],
        [6, 'a_caminho', 'Viatura a caminho (simulado).'],
        [15, 'no_local', 'Equipe no local (simulado).'],
    ];

    public function abrirChamado(array $caso): array
    {
        Pontes::latencia();
        $chamado = 'SIM192-' . base_convert((string)time(), 10, 36) . '-' . random_int(10, 99);
        return ['chamado' => $chamado, 'situacao' => 'em_regulacao', 'previsao_min' => random_int(12, 35),
                'mensagem' => 'Chamado aberto no ambiente simulado. O SAMU real NÃO foi acionado.'];
    }

    public function consultarChamado(string $chamado): array
    {
        Pontes::latencia();
        $partes = explode('-', $chamado);
        $aberto = isset($partes[1]) ? (int)base_convert($partes[1], 36, 10) : time();
        $min = (time() - $aberto) / 60;
        $et = self::ETAPAS[0];
        foreach (self::ETAPAS as $e) if ($min >= $e[0]) $et = $e;
        return ['chamado' => $chamado, 'situacao' => $et[1], 'mensagem' => $et[2], 'minutos_desde_abertura' => (int)$min];
    }
}
