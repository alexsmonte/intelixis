<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;

/** Contexto de auditoria da operacao, limitado a conexao e transacao de escrita. */
final class ContextoAuditoria
{
    public static function executar(Connection $connection, int $usuarioId, callable $operacao): mixed
    {
        if ($usuarioId <= 0 || $usuarioId > 2147483647) {
            throw new \InvalidArgumentException('Usuario de auditoria invalido.');
        }

        return $connection->transactional(static function (Connection $db) use ($usuarioId, $operacao): mixed {
            $anterior = $db->execute(
                "SELECT COALESCE(current_setting('intelixis.usuario_id', true), '') AS ator"
            )->fetch('assoc');
            $db->execute(
                "SELECT set_config('intelixis.usuario_id', :usuario, true)",
                ['usuario' => (string)$usuarioId]
            );

            // Se a operacao lancar excecao, transactional() realiza o rollback.
            // Nao executar SQL de restauracao dentro de uma transacao abortada.
            $resultado = $operacao($db);

            // Necessario tambem quando o chamador ja possui uma transacao.
            $db->execute(
                "SELECT set_config('intelixis.usuario_id', :usuario, true)",
                ['usuario' => (string)$anterior['ator']]
            );

            return $resultado;
        });
    }
}
