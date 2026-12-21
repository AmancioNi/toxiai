<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/*
 * SINAN simulado. Valida os campos obrigatórios como o sistema real faria e devolve
 * um número de notificação fictício (prefixo SIM). Nada sai do servidor.
 */
final class SinanSimulado implements SinanGateway
{
    public const OBRIGATORIOS = [
        'data_notificacao' => 'Data da notificação',
        'municipio_notificacao' => 'Município de notificação',
        'unidade_notificadora' => 'Unidade notificadora',
        'data_acidente' => 'Data do acidente',
        'tipo_acidente' => 'Tipo de acidente',
        'local_picada' => 'Local da picada',
        'tempo_atendimento' => 'Tempo entre picada e atendimento',
    ];

    public function enviarNotificacao(array $ficha): array
    {
        Pontes::latencia();
        $faltando = [];
        foreach (self::OBRIGATORIOS as $k => $rot) if (trim((string)($ficha[$k] ?? '')) === '') $faltando[] = $rot;
        if ($faltando) throw new IntegracaoErro('SINAN (simulado) recusou: faltam ' . implode(', ', $faltando) . '.');
        $numero = 'SIM' . str_pad((string)random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
        return ['numero' => $numero, 'situacao' => 'recebida', 'mensagem' => 'Notificação registrada no ambiente simulado. Nenhum dado foi enviado ao Ministério da Saúde.'];
    }

    public function consultarNotificacao(string $numero): array
    {
        Pontes::latencia();
        return ['numero' => $numero, 'situacao' => 'em_investigacao', 'mensagem' => 'Consulta simulada.'];
    }
}
