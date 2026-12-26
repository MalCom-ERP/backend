<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PromotionUsage extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $table = 'promotion_usages';

    protected $fillable = [
        'promotion_id',
        'boutique_id',
        'vente_id',
        'client_id',
        'user_id',
        'montant_remise',
        'created_at',
    ];

    protected $casts = [
        'montant_remise' => 'float',
        'created_at' => 'datetime',
    ];

    public function promotion()
    {
        return $this->belongsTo(Promotion::class);
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
