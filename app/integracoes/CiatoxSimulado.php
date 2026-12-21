<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/*
 * CIATox simulado: devolve orientações gerais públicas (Ministério da Saúde) para o grupo do animal.
 * No mundo real, a teleconsultoria é feita por toxicologistas e é dirigida a profissionais de saúde.
 */
final class CiatoxSimulado implements CiatoxGateway
{
    private const ORIENTACAO = [
        'escorpiao' => 'Dor local é o sintoma mais comum. Crianças e idosos merecem observação. Sinais sistêmicos (vômitos, sudorese, agitação) indicam avaliação médica imediata.',
        'serpente'  => 'Identificar o gênero quando possível pelos sinais clínicos. Não aplicar garrote. Avaliar coagulação. Soro conforme classificação médica.',
        'jararaca'  => 'Quadro local (dor, edema, equimose) e alterações de coagulação são frequentes. Soro conforme classificação médica.',
        'cascavel'  => 'Pouca dor local; observar sinais neurotóxicos (ptose palpebral, visão turva) e urina escura.',
        'coral'     => 'Todo acidente por coral verdadeira é potencialmente grave. Observar sinais neurotóxicos.',
        'aranha'    => 'Armadeira: dor intensa imediata. Aranha-marrom: lesão evolui em horas; reavaliar a pele.',
        'abelha'    => 'Remover ferrões raspando. Múltiplas picadas ou reação alérgica são emergência.',
        'lagarta'   => 'Lavar com água fria. Observar sangramentos (gengiva, urina) nas horas seguintes.',
    ];

    public function solicitarTeleconsultoria(array $caso): array
    {
        Pontes::latencia();
        $g = $caso['grupo'] ?? 'desconhecido';
        return [
            'protocolo' => 'SIM-CIA-' . strtoupper(bin2hex(random_bytes(3))),
            'orientacao' => self::ORIENTACAO[$g] ?? 'Grupo não identificado. Manter observação e reavaliar conforme os sinais clínicos.',
            'soros_referencia' => array_map(fn($s) => Catalogo::SOROS[$s], Catalogo::sorosDoGrupo($g)),
            'contato' => 'No mundo real: Disque-Intoxicação 0800 722 6001 (Anvisa) ou o CIATox da região.',
            'aviso' => 'Resposta simulada com orientações gerais públicas. Não substitui avaliação de profissional de saúde.',
        ];
    }
}
