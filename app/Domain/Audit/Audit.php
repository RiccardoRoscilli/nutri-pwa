<?php

namespace App\Domain\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Tracciabilità: chi ha fatto cosa e su quale entità.
 * I metadata devono essere minimizzati: niente valori clinici in chiaro oltre al necessario.
 */
class Audit
{
    private static ?string $requestId = null;

    public static function log(string $action, ?Model $entity = null, array $metadata = []): void
    {
        self::$requestId ??= request()?->header('X-Request-Id') ?: (string) Str::uuid();

        AuditLog::create([
            'actor_id' => auth()->id(),
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'occurred_at' => now(),
            'request_id' => self::$requestId,
            'metadata' => $metadata ?: null,
        ]);
    }
}
