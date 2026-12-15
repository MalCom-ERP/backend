<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DotationAmortissement extends Model
{
    use HasFactory;

    protected $table = 'dotations_amortissements';

    protected $fillable = [
        'immobilisation_id',
        'boutique_id',
        'exercice_code',
        'date_dotation',
        'montant',
        'ecriture_id',
        'user_id',
    ];

    protected $casts = [
        'date_dotation' => 'date',
        'montant' => 'float',
    ];

    public function immobilisation()
    {
        return $this->belongsTo(Immobilisation::class, 'immobilisation_id');
    }
}
