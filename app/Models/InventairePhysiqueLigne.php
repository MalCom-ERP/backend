<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventairePhysiqueLigne extends Model
{
    use HasFactory;

    protected $table = 'inventaire_physique_lignes';

    protected $fillable = [
        'inventaire_physique_id',
        'produit_id',
        'emplacement',
        'quantite_theorique',
        'quantite_comptee',
        'ecart',
        'cout_unitaire',
        'valeur_ecart',
        'motif',
    ];

    protected $casts = [
        'quantite_theorique' => 'float',
        'quantite_comptee' => 'float',
        'ecart' => 'float',
        'cout_unitaire' => 'float',
        'valeur_ecart' => 'float',
    ];

    public function inventaire()
    {
        return $this->belongsTo(InventairePhysique::class, 'inventaire_physique_id');
    }

    public function produit()
    {
        return $this->belongsTo(Produit::class);
    }
}
