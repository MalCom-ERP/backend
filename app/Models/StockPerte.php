<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockPerte extends Model
{
    use HasFactory;

    protected $table = 'stock_pertes';

    protected $fillable = [
        'boutique_id',
        'produit_id',
        'stock_lot_id',
        'rayon_id',
        'user_id',
        'quantite',
        'cout_unitaire',
        'cout_total',
        'motif',
        'note',
        'justificatif_path',
        'date_perte',
        'ecriture_comptable_id',
    ];

    protected $casts = [
        'quantite' => 'float',
        'cout_unitaire' => 'float',
        'cout_total' => 'float',
        'date_perte' => 'date:Y-m-d',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }

    public function stockLot()
    {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }

    public function rayon()
    {
        return $this->belongsTo(Rayon::class, 'rayon_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
