<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiTrafficBucket extends Model
{
    protected $table = 'api_traffic_buckets';

    protected $fillable = [
        'bucket_at',
        'total_requests',
        'status_2xx',
        'status_4xx',
        'status_5xx',
        'total_latency_ms',
        'max_latency_ms',
        'top_routes',
        'top_boutiques',
    ];

    protected $casts = [
        'bucket_at' => 'datetime',
        'top_routes' => 'array',
        'top_boutiques' => 'array',
    ];
}
