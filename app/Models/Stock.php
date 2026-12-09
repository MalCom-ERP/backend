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
        'seuil_alerte' => 'float',
        'prix_vente' => 'float',
        'prix_achat' => 'float',
        'prix_demi_gros' => 'float',
        'prix_gros' => 'float',
    ];
    // On definit la relation entre les stocks et les produits
    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }
}
