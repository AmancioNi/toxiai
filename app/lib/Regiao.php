<?php
declare(strict_types=1);

/*
 * Localização: acha o município citado no relato e mede distâncias.
 * Municípios e coordenadas: tabela municipios (IBGE), carregada de app/dados/municipios.json.
 */
final class Regiao
{
    public const UFS = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal',
        'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará',
        'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul',
        'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins'];

    private const ACENTOS = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'î' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c'];

    /** Minúsculas, sem acento nem pontuação: "Ji-Paraná" vira "ji parana". */
    public static function norma(string $t): string
    {
        $t = strtr(mb_strtolower($t), self::ACENTOS);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $t) ?? '');
    }

    /** Separa "Montes Claros/MG", "Montes Claros, Minas Gerais" ou "Montes Claros MG" em [nome, UF ou null]. */
    public static function separar(string $t): array
    {
        $n = self::norma($t);
        foreach (self::UFS as $uf => $estado) {
            foreach ([self::norma($estado), strtolower($uf)] as $s) {
                foreach ([' ' . $s, ' no ' . $s, ' na ' . $s, ' em ' . $s] as $fim) {
                    if (!str_ends_with($n, $fim)) continue;
                    $nome = trim(preg_replace('/ (no|na|em)$/', '', substr($n, 0, -strlen($fim))) ?? '');
                    // "Mato Grosso do Sul" também termina em nomes menores; aceita só se o município existir na UF.
                    if ($nome !== '' && ($uf === 'DF' || self::consultar($nome, $uf))) return [$nome, $uf];
                }
            }
        }
        return [$n, null];
    }

    private static function consultar(string $nome, ?string $uf): array
    {
        $st = db()->prepare('SELECT * FROM municipios WHERE busca = ?' . ($uf ? ' AND uf = ?' : '') . ' ORDER BY uf');
        $st->execute($uf ? [$nome, $uf] : [$nome]);
        return $st->fetchAll();
    }

    /** Municípios que combinam com o texto. Mais de um = nome repetido em vários estados. */
    public static function candidatos(string $texto): array
    {
        $n = self::norma($texto);
        if ($n === '') return [];
        $r = self::consultar($n, null);
        if ($r) return $r;
        [$nome, $uf] = self::separar($texto);
        if ($uf === 'DF') $nome = 'brasilia';
        return $uf ? self::consultar($nome, $uf) : [];
    }

    private static function ponto(array $m): array
    {
        return ['ibge' => (int)$m['ibge'], 'nome' => $m['nome'] . '/' . $m['uf'], 'uf' => $m['uf'], 'lat' => (float)$m['lat'], 'lng' => (float)$m['lng']];
    }

    /** Só devolve o ponto quando não há dúvida sobre qual é o município. */
    public static function localizar(string $mun): ?array
    {
        $c = self::candidatos($mun);
        return count($c) === 1 ? self::ponto($c[0]) : null;
    }

    public static function porIbge(int $ibge): ?array
    {
        $st = db()->prepare('SELECT * FROM municipios WHERE ibge = ?');
        $st->execute([$ibge]);
        $m = $st->fetch();
        return $m ? self::ponto($m) : null;
    }

    public static function daUf(string $uf): array
    {
        $st = db()->prepare('SELECT ibge, nome FROM municipios WHERE uf = ? ORDER BY busca');
        $st->execute([$uf]);
        return $st->fetchAll();
    }

    /** Distância em linha reta (km). Não é a distância por estrada. */
    public static function km(float $la1, float $lo1, float $la2, float $lo2): float
    {
        $h = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2;
        return 12742 * asin(min(1, sqrt($h)));
    }
}