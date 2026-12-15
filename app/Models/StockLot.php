<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockLot extends Model
{
    use HasFactory;

    protected $table = 'stock_lots';

    protected $fillable = [
        'boutique_id',
        'produit_id',
        'numero_lot',
        'date_expiration',
        'quantite_initiale',
        'quantite_restante',
        'prix_achat_unitaire',
        'emplacement',
        'fournisseur_id',
        'statut',
    ];

    protected $casts = [
        'date_expiration' => 'date',
        'quantite_initiale' => 'float',
        'quantite_restante' => 'float',
        'prix_achat_unitaire' => 'float',
    ];

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }
}
