<?php
declare(strict_types=1);

/*
 * Extração por regras: transforma o relato em campos, preservando a dúvida.
 * Não é diagnóstico nem triagem. Quando houver chave da Groq, a extração por IA
 * pode substituir esta classe (mesmo formato de saída: campo => ['v' => valor, 'f' => bandeira]).
 */
final class Extrator
{
    private const NUM = ['um' => 1, 'uma' => 1, 'dois' => 2, 'duas' => 2, 'três' => 3, 'tres' => 3, 'quatro' => 4, 'cinco' => 5,
        'seis' => 6, 'sete' => 7, 'oito' => 8, 'nove' => 9, 'dez' => 10, 'onze' => 11, 'doze' => 12, 'quinze' => 15, 'vinte' => 20,
        'trinta' => 30, 'quarenta' => 40, 'cinquenta' => 50, 'sessenta' => 60, 'setenta' => 70, 'oitenta' => 80, 'noventa' => 90, 'meia' => 0.5];

    private const APROX = '(uns|umas|mais ou menos|cerca de|quase)\s+\S+\s+';

    private static function num(string $w): ?float
    {
        if (preg_match('/^\d+$/', $w)) return (float)$w;
        // Números compostos: "sessenta e dois", "trinta e cinco".
        if (preg_match('/^(\S+)\s+e\s+(\S+)$/u', $w, $m) && isset(self::NUM[$m[1]], self::NUM[$m[2]])) {
            return self::NUM[$m[1]] + self::NUM[$m[2]];
        }
        return self::NUM[$w] ?? null;
    }

    public static function extrair(string $texto): array
    {
        $low = mb_strtolower($texto);
        $f = [];

        // Idade
        if (preg_match('/(\d{1,3}|(?:[a-zçãéêõ]+\s+e\s+)?[a-zçãéêõ]+)\s+anos/u', $low, $m) && ($n = self::num($m[1]))) {
            $f['idade'] = ['v' => ((int)$n) . ' anos', 'f' => preg_match('/' . self::APROX . 'anos/u', $low) ? 'incerto' : 'dito'];
        } else {
            $f['idade'] = ['v' => '', 'f' => 'ausente'];
        }

        // Animal (com dúvida preservada)
        $an = [['escorpi', 'escorpião'], ['jararaca', 'jararaca'], ['cascavel', 'cascavel'], ['coral', 'cobra-coral'], ['cobra', 'cobra'],
               ['serpente', 'serpente'], ['armadeira', 'aranha-armadeira'], ['aranha-marrom', 'aranha-marrom'], ['aranha marrom', 'aranha-marrom'], ['aranha', 'aranha'], ['abelha', 'abelha'], ['vespa', 'vespa'],
               ['marimbondo', 'marimbondo'], ['taturana', 'taturana (lagarta)'], ['lagarta', 'lagarta']];
        $achado = null;
        foreach ($an as [$k, $nome]) if (str_contains($low, $k)) { $achado = $nome; break; }
        $duvida = (bool)preg_match('/(acho|acha|parece|talvez|não sei|nao sei|pode ser|acredito|não deu pra ver|nao deu pra ver)/u', $low);
        if ($achado) {
            $f['animal'] = $duvida ? ['v' => 'Possivelmente ' . $achado . ', sem confirmação', 'f' => 'incerto']
                                   : ['v' => mb_strtoupper(mb_substr($achado, 0, 1)) . mb_substr($achado, 1), 'f' => 'dito'];
        } else {
            $f['animal'] = ['v' => '', 'f' => 'ausente'];
        }

        // Parte do corpo
        $partes = ['pé', 'mão', 'braço', 'perna', 'dedo', 'tornozelo', 'rosto', 'pescoço', 'costas', 'barriga', 'joelho', 'ombro', 'cabeça', 'canela', 'coxa'];
        $f['local'] = ['v' => '', 'f' => 'ausente'];
        foreach ($partes as $p) {
            if (preg_match('/(^|[^\p{L}])' . preg_quote($p, '/') . '($|[^\p{L}])/u', $low)) {
                $f['local'] = ['v' => mb_strtoupper(mb_substr($p, 0, 1)) . mb_substr($p, 1), 'f' => 'dito'];
                break;
            }
        }

        // Tempo
        if (preg_match('/(\d{1,3}|(?:[a-zçãéêõ]+\s+e\s+)?[a-zçãéêõ]+)\s+(minutos?|horas?)/u', $low, $m) && ($n = self::num($m[1]))) {
            $ap = (bool)preg_match('/' . self::APROX . '(minutos?|horas?)/u', $low);
            $v = $n == 0.5 ? '30 minutos' : ((int)$n) . ' ' . $m[2];
            $f['tempo'] = ['v' => ($ap ? 'Aproximadamente ' : '') . $v, 'f' => $ap ? 'incerto' : 'dito'];
        } else {
            $f['tempo'] = ['v' => '', 'f' => 'ausente'];
        }

        // Referência de local e município
        $P = "[A-ZÁÉÍÓÚÂÊÔÃÕÇ][\\wÀ-ú]*(?:['’-][\\wÀ-ú]+)*"; // aceita Ji-Paraná e Santa Bárbara d'Oeste
        $N = "($P(?:\\s+(?:d[aoe]s?\\s+|d['’])?$P)*)";
        $f['ref'] = ['v' => '', 'f' => 'ausente'];
        if (preg_match('/(Fazenda|Sítio|Sitio|Chácara|Rua|Escola|Bairro|Comunidade|Aldeia|Assentamento|fazenda|sítio|sitio|chácara|rua|escola|bairro|comunidade|aldeia)\s+' . $N . '/u', $texto, $m)) {
            $f['ref'] = ['v' => mb_strtoupper(mb_substr($m[1], 0, 1)) . mb_substr($m[1], 1) . ' ' . $m[2], 'f' => 'dito'];
        }
        $f['mun'] = ['v' => '', 'f' => 'ausente'];
        $ufs = array_merge(Regiao::UFS, array_keys(Regiao::UFS));
        usort($ufs, fn($a, $b) => strlen($b) <=> strlen($a)); // Mato Grosso do Sul antes de Mato Grosso
        $UF = '(?:(?:\s*[,\/]\s*|\s+[-–]\s+)(?:no |na |em )?(' . implode('|', $ufs) . ')(?![\wÀ-ú]))?';
        if (preg_match('/(?:cidade de|município de|moro em|mora em|estamos em|estou em|\bem)\s+' . $N . $UF . '/u', $texto, $m)
            && !preg_match('/^(Fazenda|Sítio|Sitio|Chácara|Rua|Escola|Bairro)/u', $m[1])) {
            $uf = $m[2] ?? '';
            $uf = (array_search($uf, Regiao::UFS, true) ?: $uf);
            $f['mun'] = ['v' => $m[1] . ($uf ? '/' . $uf : ''), 'f' => 'dito'];
        }
        return $f;
    }

    /** Valida campos que vieram do navegador (o cidadão pode corrigir antes de enviar). */
    public static function normalizar(array $campos): array
    {
        $saida = [];
        foreach (array_keys(Catalogo::CAMPOS) as $k) {
            $v = texto_limpo($campos[$k]['v'] ?? '', 160);
            $b = $campos[$k]['f'] ?? 'ausente';
            if (!isset(Catalogo::BANDEIRAS[$b])) $b = 'dito';
            if ($v === '') $b = 'ausente';
            $saida[$k] = ['v' => $v, 'f' => $b];
        }
        return $saida;
    }
}
