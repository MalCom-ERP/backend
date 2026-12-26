<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventairePhysique extends Model
{
    use HasFactory;

    protected $table = 'inventaires_physiques';

    protected $fillable = [
        'boutique_id',
        'reference',
        'zone',
        'rayon_id',
        'statut',
        'cree_par_user_id',
        'valide_par_user_id',
        'valide_at',
        'valeur_ecart_total',
        'note',
        'codes_inconnus_json',
    ];

    protected $casts = [
        'valide_at' => 'datetime',
        'valeur_ecart_total' => 'float',
        'codes_inconnus_json' => 'array',
    ];

    public function rayon()
    {
        return $this->belongsTo(Rayon::class, 'rayon_id');
    }

    public function lignes()
    {
        return $this->hasMany(InventairePhysiqueLigne::class, 'inventaire_physique_id');
    }

    public function creePar()
    {
        return $this->belongsTo(User::class, 'cree_par_user_id');
    }

    public function validePar()
    {
        return $this->belongsTo(User::class, 'valide_par_user_id');
    }
}
