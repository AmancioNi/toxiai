<?php
declare(strict_types=1);

require_once __DIR__ . '/Contratos.php';

/* CNES simulado: responde com as unidades cadastradas no próprio sistema. */
final class CnesSimulado implements CnesGateway
{
    public function buscarPorCodigo(string $cnes): ?array
    {
        $st = db()->prepare('SELECT * FROM unidades WHERE cnes = ?');
        $st->execute([preg_replace('/\D/', '', $cnes)]);
        $u = $st->fetch();
        return $u ? self::formatar($u) : null;
    }

    public function listarPorMunicipio(string $codigoMunicipio, int $limite = 20): array
    {
        // Na simulação, o "código" é o nome do município.
        $st = db()->prepare('SELECT * FROM unidades WHERE municipio = ? OR ? = \'\' ORDER BY nome LIMIT ' . max(1, min(100, $limite)));
        $st->execute([$codigoMunicipio, $codigoMunicipio]);
        return array_map([self::class, 'formatar'], $st->fetchAll());
    }

    private static function formatar(array $u): array
    {
        return ['cnes' => $u['cnes'], 'nome' => $u['nome'], 'tipo' => $u['tipo'], 'municipio' => $u['municipio'],
                'uf' => $u['uf'], 'endereco' => $u['endereco'], 'telefone' => $u['telefone'],
                'lat' => $u['lat'], 'lng' => $u['lng'], 'fonte' => $u['ficticia'] ? 'Unidade fictícia do ToxiAi' : 'Lista PESA carregada no ToxiAi'];
    }
}
