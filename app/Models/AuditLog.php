<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $guarded = [];

    public $timestamps = false;

    public static function logEvent(
        string $eventType,
        string $description,
        ?int $userId = null,
        ?string $actorUsername = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $targetEntity = null,
        string $sensitivityLevel = 'standard'
    ): void {
        self::create([
            'user_id' => $userId,
            'actor_username' => $actorUsername ?? (session('username') ?? ''),
            'event_type' => $eventType,
            'description' => $description,
            'old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'new_values' => $newValues === null ? null : json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'target_entity' => $targetEntity,
            'sensitivity_level' => $sensitivityLevel,
            'ip_address' => request()->ip() ?? '',
            'user_agent' => substr(request()->userAgent() ?? '', 0, 500),
            'created_at' => now(),
        ]);
    }
}
