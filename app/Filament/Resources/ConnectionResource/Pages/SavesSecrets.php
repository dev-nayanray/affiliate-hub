<?php

namespace App\Filament\Resources\ConnectionResource\Pages;

use App\Filament\Resources\ConnectionResource;
use App\Models\Connection;

trait SavesSecrets
{
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->withAuthType($data);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->withAuthType($data);
    }

    private function withAuthType(array $data): array
    {
        $data['auth_type'] = ConnectionResource::AUTH_FOR_DRIVER[$data['driver']] ?? 'api_key';
        // Secrets are saved separately, encrypted, after the record (see storeSecrets).
        unset($data['secrets'], $data['rotate_by']);

        return $data;
    }

    /** Only newly typed values are saved; blank fields keep the stored secret. */
    protected function storeSecrets(Connection $connection): void
    {
        $class = config("hub.drivers.{$connection->driver}");
        $typed = $this->data['secrets'] ?? [];
        $rotateBy = $this->data['rotate_by'] ?? null;
        $kind = $connection->auth_type === 'basic' ? 'basic' : 'api_key';

        foreach (array_keys($class::credentialFields()) as $key) {
            if (filled($typed[$key] ?? null)) {
                $connection->storeSecret($key, trim($typed[$key]), $kind, ['rotate_by' => $rotateBy]);
            } elseif ($rotateBy) {
                $connection->credentials()->where('key', $key)->update(['rotate_by' => $rotateBy]);
            }
        }

        // Never keep typed secrets in the page state after saving.
        $this->data['secrets'] = [];
    }
}
