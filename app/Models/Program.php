<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Program extends Model
{
    protected $guarded = [];

    protected $casts = ['raw' => 'array'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }
}
