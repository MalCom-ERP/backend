<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuiviLivraisonLigne extends Model
{
    use HasFactory;

    protected $table = 'suivi_livraison_lignes';

    protected $fillable = [
        'suivi_livraison_id',
        'boutique_id',
        'ordre',
        'produit_id',
        'libelle',
        'quantite',
        'annulation',
        'quantite_nette',
        'prix_unitaire',
        'montant',
        'vendeur_id',
        'vendeur_nom',
        'livreur_id',
        'livreur_nom',
    ];

    protected $casts = [
        'ordre' => 'integer',
        'quantite' => 'float',
        'annulation' => 'float',
        'quantite_nette' => 'float',
        'prix_unitaire' => 'float',
        'montant' => 'float',
    ];

    public function suivi()
    {
        return $this->belongsTo(SuiviLivraison::class, 'suivi_livraison_id');
    }

    public function produit()
    {
        return $this->belongsTo(Produit::class, 'produit_id');
    }

    public function vendeur()
    {
        return $this->belongsTo(Personnel::class, 'vendeur_id');
    }

    public function livreur()
    {
        return $this->belongsTo(Personnel::class, 'livreur_id');
    }
}
