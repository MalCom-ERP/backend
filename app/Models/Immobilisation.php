<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Immobilisation extends Model
{
    use HasFactory;

    protected $table = 'immobilisations';

    protected $fillable = [
        'boutique_id',
        'code',
        'designation',
        'categorie',
        'compte_actif',
        'compte_amortissement',
        'compte_dotation',
        'date_acquisition',
        'date_mise_en_service',
        'valeur_acquisition',
        'valeur_residuelle',
        'duree_annees',
        'taux_amortissement',
        'amortissement_cumule',
        'statut',
        'date_derniere_dotation',
        'note',
        'user_id',
    ];

    protected $casts = [
        'date_acquisition' => 'date',
        'date_mise_en_service' => 'date',
        'date_derniere_dotation' => 'date',
        'valeur_acquisition' => 'float',
        'valeur_residuelle' => 'float',
        'taux_amortissement' => 'float',
        'amortissement_cumule' => 'float',
        'duree_annees' => 'integer',
    ];

    protected $appends = ['vnc'];

    public function getVncAttribute(): float
    {
        return max(0, round((float) $this->valeur_acquisition - (float) $this->amortissement_cumule, 2));
    }

    public function dotations()
    {
        return $this->hasMany(DotationAmortissement::class, 'immobilisation_id');
    }
}
