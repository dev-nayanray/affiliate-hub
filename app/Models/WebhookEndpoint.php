<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    protected $guarded = [];

    protected $hidden = ['secret_ciphertext'];

    protected $casts = ['last_received_at' => 'datetime'];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }
}
