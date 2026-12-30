<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Personnel extends Model
{
    use HasFactory;

    protected $table = 'personnels';

    protected $fillable = [
        'boutique_id',
        'user_id',
        'nom',
        'telephone',
        'fonction',
        'poste_libelle',
        'taux_commission',
        'salaire_base',
        'actif',
        'notes',
    ];

    protected $casts = [
        'taux_commission' => 'float',
        'salaire_base' => 'float',
        'actif' => 'boolean',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function lignesVendeur()
    {
        return $this->hasMany(SuiviLivraisonLigne::class, 'vendeur_id');
    }

    public function lignesLivreur()
    {
        return $this->hasMany(SuiviLivraisonLigne::class, 'livreur_id');
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class, 'personnel_id');
    }
}
