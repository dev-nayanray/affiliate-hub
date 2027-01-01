<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Network extends Model
{
    protected $guarded = [];

    protected $casts = [
        'payout_methods' => 'array',
        'auth_types' => 'array',
        'has_product_feed' => 'boolean',
        'has_webhooks' => 'boolean',
        'payout_min' => 'decimal:2',
    ];

    public function countries(): HasMany
    {
        return $this->hasMany(NetworkCountry::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function categoryMaps(): HasMany
    {
        return $this->hasMany(NetworkCategoryMap::class);
    }

    public function rateLimitRules(): HasMany
    {
        return $this->hasMany(RateLimitRule::class);
    }

    public function publisherAccount(): HasOne
    {
        return $this->hasOne(PublisherAccount::class);
    }

    /** Connection status shown on directory cards. */
    public function connectionStatus(): string
    {
        $connections = $this->publisherAccount?->connections ?? collect();
        if ($connections->isEmpty()) {
            return 'not_connected';
        }
        foreach (['error', 'expired', 'verified', 'draft'] as $status) {
            if ($connections->contains('status', $status)) {
                return $status;
            }
        }

        return 'draft';
    }
}
