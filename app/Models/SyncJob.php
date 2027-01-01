<?php

namespace App\Models;

use Cron\CronExpression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncJob extends Model
{
    public const TYPES = ['transactions' => 'Transactions', 'programs' => 'Programs'];

    protected $guarded = [];

    protected $attributes = ['cron' => '15 2 * * *', 'window_days' => 30, 'paused' => false];

    protected $casts = [
        'cursor' => 'array',
        'paused' => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function scheduleNext(): void
    {
        $this->next_run_at = (new CronExpression($this->cron))->getNextRunDate(now())->format('Y-m-d H:i:s');
    }

    public function isDue(): bool
    {
        return ! $this->paused && ($this->next_run_at === null || $this->next_run_at->lte(now()));
    }
}
