<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuiviLivraison extends Model
{
    use HasFactory;

    protected $table = 'suivi_livraisons';

    protected $fillable = [
        'boutique_id',
        'user_id',
        'reference',
        'date_suivi',
        'observations',
        'total_montant',
        'total_quantite_nette',
        'total_annulations',
        'statut',
        'vente_id',
        'converted_at',
        'converted_by',
    ];

    protected $casts = [
        'date_suivi' => 'date:Y-m-d',
        'total_montant' => 'float',
        'total_quantite_nette' => 'float',
        'total_annulations' => 'float',
        'converted_at' => 'datetime',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function vente()
    {
        return $this->belongsTo(Vente::class, 'vente_id');
    }

    public function lignes()
    {
        return $this->hasMany(SuiviLivraisonLigne::class, 'suivi_livraison_id')->orderBy('ordre');
    }
}
