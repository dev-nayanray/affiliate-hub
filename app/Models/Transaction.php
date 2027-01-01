<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'reversed' => 'Reversed', 'paid' => 'Paid'];

    protected $guarded = [];

    protected $casts = [
        'raw' => 'array',
        'event_at' => 'datetime',
        'sale_amount' => 'decimal:4',
        'commission' => 'decimal:4',
        'commission_reporting' => 'decimal:4',
        'fx_rate' => 'decimal:8',
    ];

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function network(): BelongsTo
    {
        return $this->belongsTo(Network::class);
    }
}
