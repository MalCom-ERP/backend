<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Détail produit d'une fournée ou d'une déclaration d'invendus/rassis.
 */
class FourneeLigne extends Model
{
    use HasFactory;

    protected $table = 'fournee_lignes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'quantite' => 'float',
            'stock_avant' => 'float',
            'stock_apres' => 'float',
            'cout_unitaire' => 'float',
            'prix_vente_unitaire' => 'float',
        ];
    }

    public function fournee()
    {
        return $this->belongsTo(Fournee::class, 'fournee_id');
    }

    public function produit()
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }
}
