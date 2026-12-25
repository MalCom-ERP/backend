<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFactory;
    protected $guarded = [];

    protected $casts = [
        'boutique_id' => 'integer',
        'afficher_infos_documents' => 'boolean',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function factures()
    {
        return $this->hasMany(Facture::class);
    }
    public function ventes()
    {
        return $this->hasMany(Vente::class);
    }
}
