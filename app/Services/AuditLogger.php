<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    // Kolom yang tidak pernah dicatat: rahasia dan penanda waktu otomatis.
    private const HIDDEN = ['password', 'remember_token', 'created_at', 'updated_at'];

    public static function record(string $action, Model $entity, ?array $old, ?array $new): void
    {
        // Perintah artisan (seeder, migrate, tinker) tidak dicatat, kecuali saat pengujian otomatis.
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }

        $old = $old === null ? null : Arr::except($old, self::HIDDEN);
        $new = $new === null ? null : Arr::except($new, self::HIDDEN);

        // Perubahan yang hanya menyentuh kolom tersembunyi (misalnya remember_token) diabaikan.
        if ($action === 'updated' && empty($new)) {
            return;
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'entity_type' => class_basename($entity),
            'entity_id' => $entity->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()?->ip(),
        ]);
    }
}