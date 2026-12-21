<?php
declare(strict_types=1);

/*
 * Dados iniciais: hospitais e municípios REAIS (app/dados) e usuários, estoque e casos FICTÍCIOS para demonstração.
 * Senhas são gravadas apenas como hash (password_hash).
 */
final class Semente
{
    /** Usuários de demonstração (perfil => [nome, e-mail, senha, cnes da unidade]). O admin recebe senha aleatória. */
    public const USUARIOS = [
        ['Gestora Demo', 'admin@toxiai.test', null, 'admin', null],
        ['Ana (operadora fictícia)', 'operadora@toxiai.test', 'Central@Demo2026', 'operador', null],
        ['Dr. Bruno (plantão fictício)', 'hospital@toxiai.test', 'Hospital@Demo2026', 'hospital', '9000011'],
        ['Equipe da UPA (fictícia)', 'upa@toxiai.test', 'Upa@Demo2026x', 'hospital', '9000022'],
        ['Carla (vigilância fictícia)', 'vigilancia@toxiai.test', 'Vigilancia@Demo2026', 'vigilancia', null],
    ];

    /** Únicas unidades fictícias: recebem pré-aviso e têm estoque de mentira. Os hospitais reais vêm de app/dados/hospitais.json. */
    public const UNIDADES = [
        ['9000011', 'Hospital de Demonstração (fictício)', 'Hospital geral'],
        ['9000022', 'UPA de Demonstração (fictícia)', 'Pronto atendimento'],
    ];

    public const ESTOQUE = [
        '9000011' => ['SAB' => 12, 'SAC' => 4, 'SABC' => 3, 'SAEl' => 2, 'SAAr' => 3, 'SAEsc' => 2, 'SALox' => 2, 'SALon' => 2],
        '9000022' => ['SAEsc' => 6, 'SAB' => 0],
    ];

    /** Casos fictícios em municípios reais: [minutos atrás, status, canal, relato, recebido após X min] */
    private const CASOS = [
        [6, 'aguardando', 'site', 'Meu filho tem cinco anos, acho que foi um escorpião que picou ele no pé faz uns quinze minutos. A gente está em Montes Claros, MG.', null],
        [14, 'aguardando', 'site', 'Minha vizinha tem uns trinta anos. Ela acha que foi uma aranha que picou o braço dela durante a noite. Só percebeu quando acordou, faz umas duas horas.', null],
        [38, 'acompanhamento', 'site', 'Meu pai tem sessenta e dois anos e foi mordido por uma cobra na mão quando mexia na lenha. Foi agora há pouco, uns dez minutos. Não deu pra ver direito a cobra. Estamos no Sítio Boa Vista, em Feira de Santana, BA.', 3],
        [95, 'recebida', 'telefone', 'Minha filha de oito anos foi picada por uma abelha, talvez mais de uma, no braço faz uns vinte minutos. Estamos na Escola Girassol, em Ribeirão Preto, SP.', 4],
        [60 * 26, 'encerrada', 'site', 'Fui picado por um escorpião no dedo faz dez minutos. Tenho quarenta anos. Estou em Goiânia, GO.', 2],
        [60 * 50, 'encerrada', 'site', 'Encostei numa taturana no braço faz meia hora. Tenho vinte anos. Moro em Chapecó, SC.', 5],
        [60 * 75, 'encerrada', 'site', 'Escorpião picou minha mãe no pé, ela tem setenta anos, faz uns quinze minutos. Estamos em Caruaru, PE.', 3],
        [60 * 120, 'encerrada', 'telefone', 'Uma jararaca mordeu meu tio na perna faz uns quarenta minutos, ele tem cinquenta anos. Estamos em Santarém, PA.', 2],
        [60 * 150, 'encerrada', 'site', 'Meu filho de três anos foi picado por escorpião no pé faz cinco minutos. Estamos em Ribeirão Preto, SP.', 1],
        [60 * 200, 'encerrada', 'site', 'Acho que foi uma aranha-marrom, apareceu uma mancha na perna. Tenho trinta e cinco anos. Moro em Curitiba, PR.', 9],
    ];

    /** Lê um arquivo de app/dados. */
    private static function dados(string $arq): array
    {
        $d = json_decode((string)file_get_contents(TX_APP . '/dados/' . $arq), true);
        if (!is_array($d)) throw new RuntimeException("Arquivo app/dados/$arq ausente ou inválido.");
        return $d;
    }

    /** INSERT de várias linhas por vez (rápido também na hospedagem). */
    private static function emLotes(PDO $pdo, string $tabela, array $colunas, array $linhas): void
    {
        $n = intdiv(800, count($colunas));
        foreach (array_chunk($linhas, $n) as $lote) {
            $um = '(' . implode(',', array_fill(0, count($colunas), '?')) . ')';
            $pdo->prepare("INSERT INTO $tabela (" . implode(',', $colunas) . ') VALUES ' . implode(',', array_fill(0, count($lote), $um)))->execute(array_merge(...$lote));
        }
    }

    /** Municípios (IBGE) e hospitais reais (lista PESA do Ministério da Saúde + CNES). */
    private static function dadosPublicos(PDO $pdo): void
    {
        $mun = [];
        $lin = [];
        foreach (self::dados('municipios.json') as [$ibge, $nome, $uf, $la, $lo]) {
            $mun[$ibge] = [$nome, $uf];
            $lin[] = [$ibge, $nome, Regiao::norma($nome), $uf, $la, $lo];
        }
        self::emLotes($pdo, 'municipios', ['ibge', 'nome', 'busca', 'uf', 'lat', 'lng'], $lin);
        $un = [];
        $so = [];
        foreach (self::dados('hospitais.json') as $i => [$cnes, $nome, $ibge, $end, $tel, $la, $lo, $aprox, $soros, $frio, $pend]) {
            $id = 101 + $i;
            $un[] = [$id, $cnes, $nome, 'Referência (PESA)', $mun[$ibge][0], $mun[$ibge][1], $end ?: null, $tel ?: null, $ibge, $la, $lo, $aprox, $frio, $pend, 1, 0, 1];
            foreach ($soros as $s) $so[] = [$id, $s];
        }
        self::emLotes($pdo, 'unidades', ['id', 'cnes', 'nome', 'tipo', 'municipio', 'uf', 'endereco', 'telefone', 'ibge', 'lat', 'lng', 'local_aprox', 'rede_frio', 'cadastro_pendente', 'referencia_soro', 'ficticia', 'ativo'], $un);
        self::emLotes($pdo, 'unidade_soros', ['unidade_id', 'soro'], $so);
    }

    public static function rodar(): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ids = [];
            $ins = $pdo->prepare('INSERT INTO unidades (cnes, nome, tipo, municipio, uf, referencia_soro, ficticia, ativo) VALUES (?,?,?,?,?,0,1,1)');
            foreach (self::UNIDADES as [$cnes, $nome, $tipo]) {
                $ins->execute([$cnes, $nome, $tipo, 'Demonstração', 'XX']);
                $ids[$cnes] = (int)$pdo->lastInsertId();
            }
            self::dadosPublicos($pdo);
            $est = $pdo->prepare('INSERT INTO estoque_soro (unidade_id, soro, ampolas, atualizado_em) VALUES (?,?,?,?)');
            foreach (self::ESTOQUE as $cnes => $soros) {
                foreach ($soros as $s => $n) $est->execute([$ids[$cnes], $s, $n, date('Y-m-d H:i:s', time() - random_int(1, 20) * 3600)]);
            }
            $senhaAdmin = self::senhaAleatoria();
            $uIns = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil, unidade_id, ativo, trocar_senha, criado_em) VALUES (?,?,?,?,?,1,0,?)');
            $uids = [];
            foreach (self::USUARIOS as [$nome, $email, $senha, $perfil, $cnes]) {
                $uIns->execute([$nome, $email, password_hash($senha ?? $senhaAdmin, PASSWORD_DEFAULT), $perfil, $cnes ? $ids[$cnes] : null, agora()]);
                $uids[$perfil] ??= (int)$pdo->lastInsertId();
            }

            self::referencias($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        self::casos($uids, $ids);
        return ['senha_admin' => $senhaAdmin];
    }

    private static function senhaAleatoria(): string
    {
        $c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $s = '';
        for ($i = 0; $i < 14; $i++) $s .= $c[random_int(0, strlen($c) - 1)];
        return $s . random_int(10, 99);
    }

    private static function casos(array $uids, array $unid): void
    {
        $pdo = db();
        $operador = ['id' => $uids['operador'], 'perfil' => 'operador'];
        foreach (self::CASOS as [$minAtras, $status, $canal, $relato, $recebeuApos]) {
            $campos = Extrator::extrair($relato);
            $r = Ocorrencias::criar($campos, $relato, $canal);
            $criado = date('Y-m-d H:i:s', time() - $minAtras * 60);
            $pdo->prepare('UPDATE ocorrencias SET criado_em = ?, atualizado_em = ? WHERE id = ?')->execute([$criado, $criado, $r['id']]);
            $pdo->prepare('UPDATE eventos SET criado_em = ? WHERE ocorrencia_id = ?')->execute([$criado, $r['id']]);
            if ($status === 'aguardando') continue;
            $receb = date('Y-m-d H:i:s', strtotime($criado) + $recebeuApos * 60);
            $o = Ocorrencias::buscar($r['id']);
            $grupo = $o['animal_grupo'];
            $destino = $unid['9000011']; // sempre a unidade fictícia: nenhum hospital real entra em caso inventado
            $enc = $status === 'encerrada' ? date('Y-m-d H:i:s', strtotime($criado) + random_int(50, 140) * 60) : null;
            $pdo->prepare('UPDATE ocorrencias SET status = ?, recebido_em = ?, encerrado_em = ?, operador_id = ?, unidade_destino_id = ?, prioridade = ?, desfecho = ? WHERE id = ?')
                ->execute([$status, $receb, $enc, $operador['id'], $destino, $grupo === 'serpente' || $grupo === 'jararaca' ? 'alta' : 'media',
                           $enc ? 'Paciente atendido na unidade de destino (desfecho fictício).' : null, $r['id']]);
            $ev = $pdo->prepare('INSERT INTO eventos (ocorrencia_id, tipo, texto, visivel_cidadao, usuario_id, criado_em) VALUES (?,?,?,?,?,?)');
            $ev->execute([$r['id'], 'status', 'Status: Aguardando central → Recebida', 0, $operador['id'], $receb]);
            $ev->execute([$r['id'], 'mensagem', "A central recebeu o seu relato {$o['protocolo']} e já está olhando o caso.", 1, $operador['id'], $receb]);
            $pdo->prepare('INSERT INTO pre_avisos (ocorrencia_id, unidade_id, status, resumo, enviado_por, criado_em, respondido_em, respondido_por) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$r['id'], $destino, $status === 'recebida' ? 'enviado' : 'ciente', Ocorrencias::resumo($o), $operador['id'],
                           date('Y-m-d H:i:s', strtotime($receb) + 120), $status === 'recebida' ? null : date('Y-m-d H:i:s', strtotime($receb) + 300),
                           $status === 'recebida' ? null : $uids['hospital']]);
            $ev->execute([$r['id'], 'pre_aviso', 'Pré-aviso enviado para a unidade de destino.', 0, $operador['id'], date('Y-m-d H:i:s', strtotime($receb) + 120)]);
            if ($enc) {
                $ev->execute([$r['id'], 'status', 'Status: Em acompanhamento → Encerrada', 0, $operador['id'], $enc]);
                if (random_int(0, 1)) {
                    $pdo->prepare('INSERT INTO notificacoes_sinan (ocorrencia_id, numero, status, dados, criado_por, criado_em, enviado_em) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$r['id'], 'SIM' . random_int(1000000, 9999999), 'enviada', json_encode(Sinan::fichaDe(Ocorrencias::buscar($r['id'])), JSON_UNESCAPED_UNICODE), $uids['vigilancia'], $enc, $enc]);
                }
            }
        }
    }

    /** Banco de imagens de referência (fotos do guia). A busca por similaridade virá na etapa de IA. */
    private static function referencias(PDO $pdo): void
    {
        $refs = [
            ['Escorpião-amarelo', 'escorpiao', 'escorpiao.webp', 'Corpo amarelo-claro, cauda com serrilha e ferrão; pinças finas.'],
            ['Jararaca', 'jararaca', 'jararaca.webp', 'Cabeça triangular, manchas em forma de "V" invertido no corpo marrom.'],
            ['Cascavel', 'cascavel', 'cascavel.webp', 'Chocalho na ponta da cauda, losangos claros no dorso.'],
            ['Coral-verdadeira', 'coral', 'coral.webp', 'Anéis vermelhos, pretos e brancos ou amarelos que dão a volta no corpo.'],
            ['Armadeira', 'aranha', 'armadeira.webp', 'Aranha grande e peluda, marrom-acinzentada; ergue as patas da frente.'],
            ['Aranha-marrom', 'aranha', 'aranha-marrom.webp', 'Pequena, marrom, patas longas e finas; mancha em forma de violino.'],
            ['Abelha', 'abelha', 'abelha.webp', 'Corpo com faixas amarelas e pretas, asas transparentes.'],
            ['Taturana', 'lagarta', 'taturana.webp', 'Lagarta com cerdas em forma de pinheirinho, verde-amarronzada.'],
        ];
        $st = $pdo->prepare('INSERT INTO referencias_imagem (animal, grupo, arquivo, tracos, fonte, licenca) VALUES (?,?,?,?,?,?)');
        foreach ($refs as [$a, $g, $arq, $t]) $st->execute([$a, $g, 'img/' . $arq, $t, 'Ilustração gerada para o ToxiAi (guia)', 'Uso no projeto']);
    }
}
