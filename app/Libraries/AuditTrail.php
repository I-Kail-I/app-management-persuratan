<?php

namespace App\Libraries;

class AuditTrail
{
    public static function record(string $action, string $type, string $key, ?array $before = null, ?array $after = null): void
    {
        db_connect()->table('audit_events')->insert([
            'actor_user_id' => (int) (session()->get('auth_user')['id'] ?? 0) ?: null,
            'action' => $action,
            'record_type' => $type,
            'record_key' => $key,
            'before_data' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'after_data' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
