<?php

namespace App\Models;

use App\Adapters\NetworkAdapter;
use App\Support\CredentialVault;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use InvalidArgumentException;

class Connection extends Model
{
    protected $guarded = [];

    protected $casts = [
        'settings' => 'array',
        'last_verified_at' => 'datetime',
        'last_success_at' => 'datetime',
    ];

    public function publisherAccount(): BelongsTo
    {
        return $this->belongsTo(PublisherAccount::class);
    }

    public function network(): HasOneThrough
    {
        return $this->hasOneThrough(Network::class, PublisherAccount::class, 'id', 'id', 'publisher_account_id', 'network_id');
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(Credential::class);
    }

    public function syncJobs(): HasMany
    {
        return $this->hasMany(SyncJob::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function errorLogs(): HasMany
    {
        return $this->hasMany(ErrorLog::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function networkId(): int
    {
        return (int) $this->publisherAccount->network_id;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    /** Decrypts one secret for the request being made. Never pass the result to views or logs. */
    public function secret(string $key): ?string
    {
        $credential = $this->credentials->firstWhere('key', $key)
            ?? $this->credentials()->where('key', $key)->first();

        if (! $credential) {
            return null;
        }

        $credential->forceFill(['last_used_at' => now()])->saveQuietly();

        return app(CredentialVault::class)->decrypt($credential->ciphertext, $credential->key_version);
    }

    /** Stores or replaces a secret; only the last 4 characters are kept readable. */
    public function storeSecret(string $key, string $value, string $kind = 'api_key', array $extra = []): Credential
    {
        $vault = app(CredentialVault::class);
        [$ciphertext, $version] = $vault->encrypt($value);

        return $this->credentials()->updateOrCreate(['key' => $key], array_merge([
            'kind' => $kind,
            'ciphertext' => $ciphertext,
            'key_version' => $version,
            'masked_hint' => CredentialVault::mask($value),
        ], $extra));
    }

    public function adapter(): NetworkAdapter
    {
        $class = config("hub.drivers.{$this->driver}");
        if (! $class) {
            throw new InvalidArgumentException("No adapter for driver [{$this->driver}].");
        }

        return app($class);
    }
}
