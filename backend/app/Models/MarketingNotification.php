<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketingNotification extends Model
{
    protected $fillable = [
        'title',
        'body',
        'audience',
        'route',
        'image_url',
        'status',
        'recipients_count',
        'failed_count',
        'sent_at',
        'created_by',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];
}
