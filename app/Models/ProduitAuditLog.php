<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProduitAuditLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'produit_audit_logs';

    protected $fillable = [
        'boutique_id',
        'produit_id',
        'user_id',
        'action',
        'changements_json',
        'created_at',
    ];

    protected $casts = [
        'changements_json' => 'array',
        'created_at' => 'datetime',
    ];

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
