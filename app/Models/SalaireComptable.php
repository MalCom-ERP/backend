<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalaireComptable extends Model
{
    use HasFactory;

    protected $table = 'salaires_comptables';

    protected $fillable = [
        'boutique_id',
        'employe_nom',
        'poste',
        'periode',
        'date_paiement',
        'salaire_brut',
        'primes',
        'avances_deduites',
        'retenues_sociales',
        'charges_patronales',
        'net_a_payer',
        'moyen_paiement',
        'statut',
        'ecriture_id',
        'user_id',
        'note',
    ];

    protected $casts = [
        'date_paiement' => 'date',
        'salaire_brut' => 'float',
        'primes' => 'float',
        'avances_deduites' => 'float',
        'retenues_sociales' => 'float',
        'charges_patronales' => 'float',
        'net_a_payer' => 'float',
    ];

    public function ecriture()
    {
        return $this->belongsTo(EcritureComptable::class, 'ecriture_id');
    }
}
