<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComptaAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'compta_audit_logs';

    protected $fillable = [
        'boutique_id',
        'user_id',
        'action',
        'cible_type',
        'cible_id',
        'details',
        'created_at',
    ];

    protected $casts = [
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
