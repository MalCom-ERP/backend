<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    use HasFactory;

    protected $table = 'promotions';

    protected $fillable = [
        'boutique_id',
        'nom',
        'code',
        'type',
        'valeur',
        'quantite_min',
        'quantite_offerte',
        'date_debut',
        'date_fin',
        'priorite',
        'cumulable',
        'vip_uniquement',
        'limite_utilisations',
        'utilisations_actuelles',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'valeur' => 'float',
        'quantite_min' => 'float',
        'quantite_offerte' => 'float',
        'date_debut' => 'datetime',
        'date_fin' => 'datetime',
        'priorite' => 'integer',
        'cumulable' => 'boolean',
        'vip_uniquement' => 'boolean',
        'limite_utilisations' => 'integer',
        'utilisations_actuelles' => 'integer',
        'is_active' => 'boolean',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function produits()
    {
        return $this->belongsToMany(Produit::class, 'promotion_produits')
            ->withPivot('quantite_requise')
            ->withTimestamps();
    }

    public function categories()
    {
        return $this->belongsToMany(Categorie::class, 'promotion_categories')
            ->withTimestamps();
    }

    public function usages()
    {
        return $this->hasMany(PromotionUsage::class, 'promotion_id');
    }
}
