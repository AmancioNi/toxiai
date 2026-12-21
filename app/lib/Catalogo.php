<?php
declare(strict_types=1);

/*
 * Tabelas de referência: grupos de animais, soros e status.
 * Informação geral com base no Ministério da Saúde. O soro é sempre indicado por profissional de saúde.
 */
final class Catalogo
{
    public const SOROS = [
        'SAEsc' => 'Antiescorpiônico',
        'SAAr'  => 'Antiaracnídico',
        'SALox' => 'Antiloxoscélico',
        'SAB'   => 'Antibotrópico',
        'SAC'   => 'Anticrotálico',
        'SABC'  => 'Antibotrópico-crotálico',
        'SABL'  => 'Antibotrópico-laquético',
        'SAEl'  => 'Antielapídico',
        'SALon' => 'Antilonômico',
    ];

    /** Como a lista oficial (PESA) descreve o atendimento ligado a cada soro. */
    public const ATENDE = ['SAEsc' => 'Escorpiônico', 'SAAr' => 'Aracnídico', 'SALox' => 'Loxoscélico', 'SAB' => 'Botrópico', 'SAC' => 'Crotálico',
                           'SABC' => 'Botrópico-crotálico', 'SABL' => 'Laquético', 'SAEl' => 'Elapídico', 'SALon' => 'Lonômico'];

    public const FONTE = 'Ministério da Saúde, hospitais de referência (PESA), página atualizada em 24/07/2026, e CNES';
    public const FONTE_URL = 'https://www.gov.br/saude/pt-br/assuntos/saude-de-a-a-z/a/animais-peconhentos/hospitais-de-referencia/hospitais-de-referencia-para-atendimento';

    /** Atendimentos procurados na lista oficial para cada grupo (só o que é específico do animal). */
    private const PROCURA = ['escorpiao' => ['SAEsc'], 'serpente' => ['SAB', 'SAC', 'SABC', 'SABL', 'SAEl'], 'jararaca' => ['SAB', 'SABC'], 'cascavel' => ['SAC', 'SABC'],
                             'coral' => ['SAEl'], 'aranha' => ['SAAr', 'SALox'], 'armadeira' => ['SAAr'], 'aranha-marrom' => ['SALox', 'SAAr'], 'lagarta' => ['SALon']];

    /** grupo => [rótulo, soros de referência (decisão médica), código do campo "Tipo de acidente" da ficha SINAN: 1 serpente, 2 aranha, 3 escorpião, 4 lagarta, 5 abelha, 6 outros, 9 ignorado] */
    public const GRUPOS = [
        'escorpiao'   => ['Escorpião', ['SAEsc', 'SAAr'], '3'],
        'serpente'    => ['Serpente', ['SAB', 'SAC', 'SABC', 'SABL', 'SAEl'], '1'],
        'jararaca'    => ['Serpente (jararaca)', ['SAB', 'SABC'], '1'],
        'cascavel'    => ['Serpente (cascavel)', ['SAC', 'SABC'], '1'],
        'coral'       => ['Serpente (coral)', ['SAEl'], '1'],
        'aranha'      => ['Aranha', ['SAAr', 'SALox'], '2'],
        'abelha'      => ['Abelha ou vespa', [], '5'],
        'lagarta'     => ['Lagarta (taturana)', ['SALon'], '4'],
        'outro'       => ['Outro animal', [], '6'],
        'desconhecido'=> ['Não identificado', [], '9'],
    ];

    public const STATUS = [
        'aguardando'    => 'Aguardando central',
        'recebida'      => 'Recebida',
        'acompanhamento'=> 'Em acompanhamento',
        'encerrada'     => 'Encerrada',
    ];

    public const PRIORIDADES = [
        'nao_definida' => 'Não definida',
        'baixa' => 'Baixa',
        'media' => 'Média',
        'alta'  => 'Alta',
    ];

    public const CAMPOS = [
        'idade'  => 'Idade relatada',
        'animal' => 'Animal mencionado',
        'local'  => 'Local da picada',
        'tempo'  => 'Tempo desde o acidente',
        'ref'    => 'Referência de localização',
        'mun'    => 'Município',
    ];

    public const BANDEIRAS = [
        'dito'    => 'Dito pela pessoa',
        'incerto' => 'Com dúvida',
        'ausente' => 'Não informado',
        'pessoa'  => 'Corrigido pela pessoa',
        'central' => 'Completado pela central',
    ];

    public static function grupo(string $g): string
    {
        return self::GRUPOS[$g][0] ?? 'Não identificado';
    }

    public static function sorosDoGrupo(string $g): array
    {
        return self::GRUPOS[$g][1] ?? [];
    }

    public static function atendimentosDoGrupo(string $g): array
    {
        return self::PROCURA[$g] ?? [];
    }

    public static function grupoProcurado(string $g): bool
    {
        return isset(self::PROCURA[$g]);
    }

    /** Descobre o grupo a partir de um texto livre (ex.: "possivelmente escorpião"). */
    public static function grupoDoTexto(string $t): string
    {
        $t = mb_strtolower($t);
        $mapa = ['escorpi' => 'escorpiao', 'jararaca' => 'jararaca', 'cascavel' => 'cascavel', 'coral' => 'coral',
                 'cobra' => 'serpente', 'serpente' => 'serpente', 'aranha' => 'aranha', 'armadeira' => 'aranha',
                 'abelha' => 'abelha', 'vespa' => 'abelha', 'marimbondo' => 'abelha', 'taturana' => 'lagarta', 'lagarta' => 'lagarta'];
        foreach ($mapa as $k => $g) if (str_contains($t, $k)) return $g;
        return trim($t) === '' ? 'desconhecido' : 'outro';
    }
}
