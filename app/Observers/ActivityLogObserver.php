<?php

namespace App\Observers;

use App\Services\UserLogService;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

class ActivityLogObserver
{
    protected UserLogService $logService;

    protected WeakMap $snapshots;

    public function __construct(UserLogService $logService)
    {
        $this->logService = $logService;
        $this->snapshots = new WeakMap();
    }

    /**
     * CREATE
     */
    public function created(Model $model): void
    {
        $this->logService->auditModel(
            'CREATE',
            $model,
            null,
            $this->cleanValues($model->getAttributes())
        );
    }

    /**
     * Simpan data lama sebelum UPDATE.
     */
    public function updating(Model $model): void
    {
        $this->snapshots[$model] = $this->cleanValues(
            $model->getOriginal()
        );
    }

    /**
     * UPDATE
     */
    public function updated(Model $model): void
    {
        $oldValues = $this->snapshots[$model] ?? [];

        unset($this->snapshots[$model]);

        $changes = $this->cleanValues($model->getChanges());

        unset(
            $changes['updated_at'],
            $oldValues['updated_at']
        );

        if (empty($changes)) {
            return;
        }

        $newValues = [];

        foreach (array_keys($changes) as $field) {
            $newValues[$field] = $model->getAttribute($field);
        }

        $this->logService->auditModel(
            'UPDATE',
            $model,
            array_intersect_key($oldValues, $changes),
            $newValues
        );
    }

    /**
     * Simpan data lama sebelum DELETE.
     */
    public function deleting(Model $model): void
    {
        $this->snapshots[$model] = $this->cleanValues(
            $model->getOriginal()
        );
    }

    /**
     * DELETE / SOFT DELETE
     */
    public function deleted(Model $model): void
    {
        $oldValues = $this->snapshots[$model]
            ?? $this->cleanValues($model->getOriginal());

        unset($this->snapshots[$model]);

        $this->logService->auditModel(
            'DELETE',
            $model,
            $oldValues,
            null
        );
    }

    /**
     * Menghapus field sensitif dari audit.
     */
    private function cleanValues(array $values): array
    {
        $sensitiveFields = [
            'password',
            'access_token',
            'token_reset_password',
            'remember_token',
            'api_token',
        ];

        foreach ($sensitiveFields as $field) {
            unset($values[$field]);
        }

        return $values;
    }
}
