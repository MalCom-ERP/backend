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
        'statut',
        'cree_par_user_id',
        'valide_par_user_id',
        'valide_at',
        'valeur_ecart_total',
        'note',
    ];

    protected $casts = [
        'valide_at' => 'datetime',
        'valeur_ecart_total' => 'float',
    ];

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
