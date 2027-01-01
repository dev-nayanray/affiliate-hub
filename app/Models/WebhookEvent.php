<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    protected $guarded = [];

    protected $casts = ['headers' => 'array', 'query' => 'array', 'verified' => 'boolean', 'processed_at' => 'datetime'];
}
