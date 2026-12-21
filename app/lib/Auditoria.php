<?php
declare(strict_types=1);

/* Registro de quem fez o quê (trilha de auditoria). */
final class Auditoria
{
    public static function registrar(?int $usuarioId, string $acao, ?string $alvo = null, ?string $detalhes = null): void
    {
        try {
            db()->prepare('INSERT INTO auditoria (usuario_id, acao, alvo, detalhes, ip, criado_em) VALUES (?,?,?,?,?,?)')
                ->execute([$usuarioId, $acao, $alvo !== null ? mb_substr($alvo, 0, 80) : null,
                           $detalhes !== null ? mb_substr($detalhes, 0, 500) : null, ip_cliente(), agora()]);
        } catch (Throwable) {
            // Auditoria nunca deve derrubar a página.
        }
    }
}
