<?php
declare(strict_types=1);

namespace App\Core;

final class Audit
{
    public static function log(string $action, string $entity, ?int $entityId = null, array $details = []): void
    {
        DB::insert('audit_log', [
            'user_id' => $_SESSION['uid'] ?? null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }
}
