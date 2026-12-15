<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExerciceComptable extends Model
{
    use HasFactory;

    protected $table = 'exercices_comptables';

    protected $fillable = [
        'boutique_id',
        'code',
        'libelle',
        'date_debut',
        'date_fin',
        'statut',
        'date_verrouillage',
        'cloture_par_user_id',
        'cloture_at',
        'resultat_cloture',
    ];

    protected $casts = [
        'date_debut' => 'date',
        'date_fin' => 'date',
        'date_verrouillage' => 'date',
        'cloture_at' => 'datetime',
        'resultat_cloture' => 'float',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function cloturePar()
    {
        return $this->belongsTo(User::class, 'cloture_par_user_id');
    }
}
