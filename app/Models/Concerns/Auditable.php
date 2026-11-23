<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/** Pasang di model mana pun: dibuat, diubah, dan dihapus otomatis tercatat di audit_logs. */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => AuditLogger::record('created', $model, null, $model->getAttributes()));

        static::updated(function (Model $model) {
            $changes = $model->getChanges();

            AuditLogger::record('updated', $model, Arr::only($model->getOriginal(), array_keys($changes)), $changes);
        });

        static::deleted(fn (Model $model) => AuditLogger::record('deleted', $model, $model->getOriginal(), null));
    }
}