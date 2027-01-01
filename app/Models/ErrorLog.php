<?php

namespace App\Models;

use App\Support\Scrubber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorLog extends Model
{
    protected $guarded = [];

    protected $casts = ['context' => 'array'];

    protected static function booted(): void
    {
        // Last line of defence: secrets are stripped before anything is written.
        static::saving(function (ErrorLog $log) {
            $log->message = Scrubber::text((string) $log->message);
            $log->endpoint = $log->endpoint ? Scrubber::url($log->endpoint) : null;
            $log->context = $log->context ? Scrubber::array($log->context) : null;
        });
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function syncRun(): BelongsTo
    {
        return $this->belongsTo(SyncRun::class);
    }
}
