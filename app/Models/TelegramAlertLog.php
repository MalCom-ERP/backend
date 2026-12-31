<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramAlertLog extends Model
{
    public $timestamps = false;

    protected $table = 'telegram_alert_logs';

    protected $fillable = [
        'level',
        'event_type',
        'title',
        'http_status',
        'route',
        'boutique_id',
        'user_id',
        'delivered',
        'response_summary',
        'created_at',
    ];

    protected $casts = [
        'delivered' => 'boolean',
        'created_at' => 'datetime',
    ];
}
