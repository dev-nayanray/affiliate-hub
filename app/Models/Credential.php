<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Credential extends Model
{
    protected $guarded = [];

    // The encrypted value never leaves the model when it is turned into an array or JSON.
    protected $hidden = ['ciphertext'];

    protected $casts = [
        'expires_at' => 'datetime',
        'rotate_by' => 'date',
        'last_used_at' => 'datetime',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }
}
