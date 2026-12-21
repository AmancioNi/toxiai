<?php
declare(strict_types=1);

/* Números para o painel e para a vigilância. Tudo calculado sobre os casos fictícios do sistema. */
final class Indicadores
{
    public static function porGrupo(?string $desde = null): array
    {
        $st = db()->prepare('SELECT animal_grupo g, COUNT(*) n FROM ocorrencias' . ($desde ? ' WHERE criado_em >= ?' : '') . ' GROUP BY animal_grupo ORDER BY n DESC');
        $st->execute($desde ? [$desde] : []);
        return $st->fetchAll();
    }

    public static function porMunicipio(?string $desde = null): array
    {
        $st = db()->prepare("SELECT COALESCE(NULLIF(municipio, ''), 'Não informado') m, COUNT(*) n FROM ocorrencias" . ($desde ? ' WHERE criado_em >= ?' : '') . ' GROUP BY m ORDER BY n DESC');
        $st->execute($desde ? [$desde] : []);
        return $st->fetchAll();
    }

    /** Tempo médio (min) entre o envio do relato e o recebimento pela central. */
    public static function tempoMedioRecebimento(?string $desde = null): ?float
    {
        $st = db()->prepare('SELECT criado_em, recebido_em FROM ocorrencias WHERE recebido_em IS NOT NULL' . ($desde ? ' AND criado_em >= ?' : ''));
        $st->execute($desde ? [$desde] : []);
        $t = [];
        foreach ($st as $r) $t[] = minutos_entre($r['criado_em'], $r['recebido_em']);
        return $t ? round(array_sum($t) / count($t), 1) : null;
    }

    public static function camposIncompletos(): int
    {
        $n = 0;
        foreach (db()->query("SELECT campos FROM ocorrencias WHERE status <> 'encerrada'") as $r) {
            $c = json_decode($r['campos'], true) ?: [];
            foreach ($c as $v) if (($v['f'] ?? '') === 'ausente') { $n++; break; }
        }
        return $n;
    }

    /** Unidades com algum soro zerado ou baixo (até 2 ampolas) entre os que costumam ter. */
    public static function estoqueBaixo(int $limite = 2): array
    {
        return db()->query("SELECT u.nome, e.soro, e.ampolas FROM estoque_soro e JOIN unidades u ON u.id = e.unidade_id AND u.ficticia = 1 WHERE e.ampolas <= $limite ORDER BY e.ampolas, u.nome")->fetchAll();
    }

    public static function preAvisosPendentes(): int
    {
        return (int)db()->query("SELECT COUNT(*) FROM pre_avisos WHERE status = 'enviado'")->fetchColumn();
    }

    public static function sinanPendentes(): int
    {
        // Casos encerrados sem notificação enviada.
        return (int)db()->query("SELECT COUNT(*) FROM ocorrencias o WHERE o.status = 'encerrada' AND NOT EXISTS (SELECT 1 FROM notificacoes_sinan n WHERE n.ocorrencia_id = o.id AND n.status = 'enviada')")->fetchColumn();
    }

    public static function barras(array $linhas, string $chave, callable $rotulo): string
    {
        if (!$linhas) return '<p class="mut">Sem dados ainda.</p>';
        $max = max(array_column($linhas, 'n')) ?: 1;
        $h = '<div class="barras">';
        foreach ($linhas as $l) {
            $h .= '<div class="b"><span>' . e($rotulo($l[$chave])) . '</span><span class="t"><i style="width:' . round($l['n'] / $max * 100) . '%"></i></span><b>' . (int)$l['n'] . '</b></div>';
        }
        return $h . '</div>';
    }

    /** Contexto nacional: dados oficiais publicados pelo Ministério da Saúde (não são do sistema). */
    public const NACIONAL = [
        'fonte' => 'Ministério da Saúde, Sinan/TabNet (DATASUS), casos notificados em 2026, atualizados em 19/11/2026 e sujeitos a revisão',
        'ano' => '2026 (parcial)',
        'acidentes' => 347593,
        'escorpiao' => 210934,
        'obitos_escorpiao' => 215,
        'obitos_escorpiao_0a9' => 30,
    ];
}
