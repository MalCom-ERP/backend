<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    use HasFactory;
    // protected $fillable = ['produit_id','quantite','type','description','date'];
    protected $guarded = [];

    protected $casts = [
        'quantite' => 'float',
        'quantite_reservee' => 'float',
        'quantite_reserve' => 'float',
        'seuil_alerte' => 'float',
        'seuil_rayon' => 'float',
        'stock_min' => 'float',
        'stock_max' => 'float',
        'prix_vente' => 'float',
        'prix_achat' => 'float',
        'prix_demi_gros' => 'float',
        'prix_gros' => 'float',
    ];

    protected $appends = [
        'quantite_disponible',
        'quantite_rayon',
    ];

    public function getQuantiteDisponibleAttribute(): float
    {
        $physique = (float) ($this->quantite ?? 0);
        $reservee = (float) ($this->quantite_reservee ?? 0);
        return max(0.0, round($physique - $reservee, 3));
    }

    public function getQuantiteRayonAttribute(): float
    {
        $physique = (float) ($this->quantite ?? 0);
        $reserve = (float) ($this->quantite_reserve ?? 0);
        return max(0.0, round($physique - $reserve, 3));
    }
    // On definit la relation entre les stocks et les produits
    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function rayon()
    {
        return $this->belongsTo(Rayon::class, 'rayon_id');
    }
}
