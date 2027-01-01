<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublisherAccount extends Model
{
    public const STATUSES = [
        'not_applied' => 'Not applied',
        'applied' => 'Applied',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
        'closed' => 'Closed',
    ];

    protected $guarded = [];

    protected $casts = [
        'applied_at' => 'date',
        'approved_at' => 'date',
        'reminder_at' => 'date',
    ];

    public function network(): BelongsTo
    {
        return $this->belongsTo(Network::class);
    }

    public function connections(): HasMany
    {
        return $this->hasMany(Connection::class);
    }
}
