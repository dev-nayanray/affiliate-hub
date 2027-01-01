<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RateLimitRule extends Model
{
    protected $guarded = [];

    public function network(): BelongsTo
    {
        return $this->belongsTo(Network::class);
    }
}
