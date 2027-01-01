<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlertEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['channels' => 'array'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }
}
