<?php

namespace App\Core\Traits;

use App\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Trait Auditable
 *
 * Reusable Eloquent lifecycle observer trait for models that want automatic
 * created/updated/deleted audit trail entries without manual AuditLog::log() calls.
 * Do NOT attach to models whose services already record explicit AuditLog entries
 * for the same action, to prevent duplicate audit records.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            AuditLog::log(
                strtoupper(Str::snake(class_basename($model))) . '_CREATED',
                get_class($model),
                (string) $model->getKey(),
                null,
                $model->getAttributes(),
                null,
                $model->getAttribute('administrative_unit_id')
            );
        });

        static::updated(function (Model $model) {
            $dirty = $model->getDirty();
            unset($dirty['updated_at']);
            if (empty($dirty)) {
                return;
            }

            $old = [];
            foreach (array_keys($dirty) as $field) {
                $old[$field] = $model->getOriginal($field);
            }

            AuditLog::log(
                strtoupper(Str::snake(class_basename($model))) . '_UPDATED',
                get_class($model),
                (string) $model->getKey(),
                $old,
                $dirty,
                null,
                $model->getAttribute('administrative_unit_id')
            );
        });

        static::deleted(function (Model $model) {
            AuditLog::log(
                strtoupper(Str::snake(class_basename($model))) . '_DELETED',
                get_class($model),
                (string) $model->getKey(),
                $model->getOriginal(),
                null,
                null,
                $model->getAttribute('administrative_unit_id')
            );
        });
    }
}
