<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Lot de production (fournée) ou déclaration d'invendus/rassis en boulangerie.
 */
class Fournee extends Model
{
    use HasFactory;

    protected $table = 'fournees';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date_fournee' => 'date:Y-m-d',
            'sacs_farine' => 'float',
            'cout_matieres' => 'float',
            'total_pieces' => 'float',
            'valeur_estimee' => 'float',
            'annulee_at' => 'datetime',
        ];
    }

    public function lignes()
    {
        return $this->hasMany(FourneeLigne::class, 'fournee_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function annulateur()
    {
        return $this->belongsTo(User::class, 'annulee_par');
    }
}
