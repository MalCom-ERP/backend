<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

class Inventaire extends Model
{
    use HasApiTokens;
    use HasFactory;
    protected $guarded = [];

    protected $casts = [
        'quantite' => 'float',
        'prix_achat' => 'float',
        'prix_vente' => 'float',
        'remise' => 'float',
        'surplus' => 'float',
    ];
    // On definit la relation entre les inventaires et les produits
    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class);
    }
}
