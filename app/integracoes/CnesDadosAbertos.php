<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/*
 * CNES pela API pública de dados abertos do Ministério da Saúde (dados reais, só leitura).
 * Endpoint: GET {base}/{codigo_cnes}  e  GET {base}?codigo_municipio=XXXXXX&limit=N&offset=0
 * Usada apenas para CONSULTA de estabelecimentos. Casos e estoques de demonstração são fictícios.
 * Os nomes de campo da API variam entre versões; por isso o mapeamento aceita alternativas.
 */
final class CnesDadosAbertos implements CnesGateway
{
    public function __construct(private string $base) {}

    private function get(string $url): array
    {
        if (!function_exists('curl_init')) throw new IntegracaoErro('A extensão cURL do PHP não está ativa.');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'ToxiAi/1.0 (prototipo educativo)',
        ]);
        $corpo = curl_exec($ch);
        $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($corpo === false) throw new IntegracaoErro('Não foi possível falar com a API do CNES: ' . $err);
        if ($cod === 404) return [];
        if ($cod >= 400) throw new IntegracaoErro("A API do CNES respondeu com erro HTTP $cod.");
        $d = json_decode((string)$corpo, true);
        if (!is_array($d)) throw new IntegracaoErro('Resposta da API do CNES em formato inesperado.');
        return $d;
    }

    private static function campo(array $r, array $nomes): ?string
    {
        foreach ($nomes as $n) if (isset($r[$n]) && $r[$n] !== '' && $r[$n] !== null) return trim((string)$r[$n]);
        return null;
    }

    private static function formatar(array $r): array
    {
        $end = trim(implode(', ', array_filter([
            self::campo($r, ['endereco_estabelecimento', 'logradouro']),
            self::campo($r, ['numero_estabelecimento', 'numero']),
            self::campo($r, ['bairro_estabelecimento', 'bairro']),
        ])));
        return [
            'cnes' => self::campo($r, ['codigo_cnes', 'cnes', 'co_cnes']),
            'nome' => self::campo($r, ['nome_fantasia', 'no_fantasia', 'nome_razao_social']),
            'tipo' => self::campo($r, ['tipo_unidade', 'descricao_turno_atendimento']),
            'municipio' => self::campo($r, ['codigo_municipio', 'co_ibge']),
            'uf' => self::campo($r, ['codigo_uf', 'uf']),
            'endereco' => $end ?: null,
            'telefone' => self::campo($r, ['numero_telefone_estabelecimento', 'telefone']),
            'lat' => self::campo($r, ['latitude_estabelecimento_decimo_grau', 'latitude']),
            'lng' => self::campo($r, ['longitude_estabelecimento_decimo_grau', 'longitude']),
            'fonte' => 'CNES · dados abertos do Ministério da Saúde',
        ];
    }

    public function buscarPorCodigo(string $cnes): ?array
    {
        $cnes = preg_replace('/\D/', '', $cnes);
        if (strlen($cnes) !== 7) throw new IntegracaoErro('O código CNES tem 7 dígitos.');
        $d = $this->get(rtrim($this->base, '/') . '/' . (int)$cnes);
        if (!$d) return null;
        $r = $d['estabelecimento'] ?? $d;
        return is_array($r) ? self::formatar($r) : null;
    }

    public function listarPorMunicipio(string $codigoMunicipio, int $limite = 20): array
    {
        $cod = preg_replace('/\D/', '', $codigoMunicipio);
        if (strlen($cod) < 6) throw new IntegracaoErro('Informe o código IBGE do município (6 dígitos).');
        $cod = substr($cod, 0, 6);
        $d = $this->get(rtrim($this->base, '/') . '?' . http_build_query(['codigo_municipio' => $cod, 'limit' => max(1, min(20, $limite)), 'offset' => 0]));
        $lista = $d['estabelecimentos'] ?? (array_is_list($d) ? $d : []);
        return array_map([self::class, 'formatar'], array_filter($lista, 'is_array'));
    }
}
