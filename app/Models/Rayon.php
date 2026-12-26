<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Rayon extends Model
{
    use HasFactory;

    protected $table = 'rayons';

    protected $fillable = [
        'boutique_id',
        'code',
        'nom',
        'description',
        'icone',
        'couleur',
        'ordre',
        'is_active',
    ];

    protected $casts = [
        'ordre' => 'integer',
        'is_active' => 'boolean',
    ];

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, 'rayon_id');
    }
}
