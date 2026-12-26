<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProduitBarcode extends Model
{
    use HasFactory;

    protected $table = 'produit_barcodes';

    protected $fillable = [
        'boutique_id',
        'produit_id',
        'code',
        'format',
        'is_internal',
        'is_primary',
        'libelle_conditionnement',
        'facteur_conversion',
        'prix_vente_override',
        'prix_achat_override',
        'is_active',
    ];

    protected $casts = [
        'is_internal' => 'boolean',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
        'facteur_conversion' => 'float',
        'prix_vente_override' => 'float',
        'prix_achat_override' => 'float',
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
