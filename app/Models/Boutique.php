<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Boutique extends Model
{
    use HasFactory;

    protected $fillable = [
        'nom',
        'adresse',
        'telephone',
        'email',
        'is_active',
        'user_id',
        'parent_id',
        'logo',
        'description_facture',
        'description_bordereau',
        'description_recu',
        'footer_facture',
        'footer_bordereau',
        'footer_recu',
        'couleur_principale',
        'couleur_secondaire',
        'devise',
        'format_facture',
        'modele_facture',
        'nature_id',
        'type_etablissement',
        'tva_active',
        'taux_tva',
        'inventaire_permanent',
        'numero_nif',
        'numero_rccm',
        'compte_bancaire',
        'facture_config',
        'superette_config',
        'date_expiration_licence'
    ];

    protected $casts = [
        'date_expiration_licence' => 'datetime',
        'is_active' => 'boolean',
        'tva_active' => 'boolean',
        'taux_tva' => 'float',
        'inventaire_permanent' => 'boolean',
        'facture_config' => 'array',
        'superette_config' => 'array',
    ];

    public function getNifAttribute($value): ?string
    {
        return $value ?: ($this->attributes['numero_nif'] ?? null);
    }

    public function getRccmAttribute($value): ?string
    {
        return $value ?: ($this->attributes['numero_rccm'] ?? null);
    }

    /**
     * Nettoie/normalise le logo de la boutique (ignore les base64 tronqués et normalise /api/media).
     */
    public function getLogoAttribute($value): ?string
    {
        if (empty($value) || !is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'data:image/')) {
            return strlen($trimmed) > 260 ? $trimmed : null;
        }

        if (preg_match('#/(?:storage|api/media)/([^/]+)/([^?\#]+)#', $trimmed, $m)) {
            $base = (!app()->runningInConsole() && request())
                ? rtrim(request()->getSchemeAndHttpHost(), '/')
                : rtrim((string) config('app.url'), '/');

            return $base . '/api/media/' . $m[1] . '/' . $m[2];
        }

        if (!str_starts_with($trimmed, 'http') && str_contains($trimmed, '/')) {
            $base = (!app()->runningInConsole() && request())
                ? rtrim(request()->getSchemeAndHttpHost(), '/')
                : rtrim((string) config('app.url'), '/');

            return $base . '/api/media/' . ltrim($trimmed, '/');
        }

        return $trimmed;
    }

    /**
     * Retourne le logo de la boutique ou celui de la maison mère si la filiale n'a pas de logo propre.
     */
    public function getEffectiveLogo(): ?string
    {
        if (!empty($this->logo)) {
            return $this->logo;
        }

        if (method_exists($this, 'getRootBoutique')) {
            $root = $this->getRootBoutique();
            if ($root && $root->id !== $this->id && !empty($root->logo)) {
                return $root->logo;
            }
        }

        return null;
    }

    /**
     * Convertit le logo effectif en Data URI base64 pour DomPDF afin d'éviter les blocages réseau/HTTP locaux.
     */
    public function getLogoForPdf(): ?string
    {
        $logo = $this->getEffectiveLogo();
        if (empty($logo)) {
            return null;
        }

        if (str_starts_with($logo, 'data:image/')) {
            return $logo;
        }

        if (preg_match('#/(?:storage|api/media)/([^/]+)/([^?\#]+)#', $logo, $m)) {
            $folder = basename($m[1]);
            $filename = basename($m[2]);
            $candidates = [
                storage_path('app/public/' . $folder . '/' . $filename),
                public_path('storage/' . $folder . '/' . $filename),
            ];

            foreach ($candidates as $path) {
                if (is_file($path) && is_readable($path)) {
                    $mime = @mime_content_type($path) ?: 'image/png';
                    $content = @file_get_contents($path);
                    if ($content !== false) {
                        return 'data:' . $mime . ';base64,' . base64_encode($content);
                    }
                }
            }
        }

        return $logo;
    }

    public function licences()
    {
        return $this->hasMany(Licence::class)->orderByDesc('created_at');
    }

    public function parent()
    {
        return $this->belongsTo(Boutique::class, 'parent_id');
    }

    public function filiales()
    {
        return $this->hasMany(Boutique::class, 'parent_id');
    }

    /**
     * Retourne la boutique principale (racine du groupe d'établissements).
     * Si la boutique courante est déjà principale, elle se retourne elle-même.
     */
    public function getRootBoutique(): Boutique
    {
        if ($this->parent_id) {
            $parent = $this->parent ?: Boutique::find($this->parent_id);
            if ($parent && $parent->id !== $this->id) {
                return $parent->getRootBoutique();
            }
        }
        return $this;
    }

    /**
     * Indique si cette boutique est une filiale rattachée à une boutique principale
     */
    public function isFiliale(): bool
    {
        return !is_null($this->parent_id);
    }

    /**
     * Retourne tous les identifiants de boutiques du groupe (la racine et toutes les filiales)
     * @return int[]
     */
    public function getGroupBoutiqueIds(): array
    {
        $root = $this->getRootBoutique();
        $filialeIds = Boutique::where('parent_id', $root->id)->pluck('id')->toArray();
        return array_values(array_unique(array_merge([$root->id], $filialeIds)));
    }

    /**
     * Retourne la collection de toutes les boutiques du même groupe
     */
    public function getGroupBoutiques()
    {
        $ids = $this->getGroupBoutiqueIds();
        return Boutique::whereIn('id', $ids)->get();
    }

    /**
     * Vérifie si la boutique (ou sa boutique principale de groupe) a une licence illimitée active
     */
    public function hasUnlimitedLicence(): bool
    {
        $root = $this->getRootBoutique();
        if ($root->id !== $this->id) {
            return $root->hasUnlimitedLicence();
        }

        return $this->licences()
            ->where('statut', 'active')
            ->where('duree_jours', '>=', 90000)
            ->exists();
    }

    /**
     * Vérifie si la licence de la boutique (ou de son groupe) a expiré ou n'est plus valide.
     * Pour une filiale, la validité dépend STRICTEMENT de l'état de sa boutique principale.
     */
    public function isLicenceExpired(): bool
    {
        $root = $this->getRootBoutique();
        if ($root->id !== $this->id) {
            return $root->isLicenceExpired();
        }

        if (!$this->is_active) {
            return true;
        }

        // Si la boutique dispose d'une licence illimitée active
        if ($this->hasUnlimitedLicence()) {
            return false;
        }

        // Vérifier s'il existe au moins une licence active non révoquée
        $hasActiveLicence = $this->licences()
            ->where('statut', 'active')
            ->exists();

        if (!$hasActiveLicence) {
            return true;
        }

        // Si aucune date d'expiration n'est fixée
        if ($this->date_expiration_licence === null) {
            return true;
        }

        // Si la date d'expiration est dépassée par rapport à maintenant
        return now()->greaterThan($this->date_expiration_licence);
    }

    /**
     * Retourne le nombre de jours restants avant expiration (ou null si illimité)
     */
    public function joursRestants(): ?int
    {
        $root = $this->getRootBoutique();
        if ($root->id !== $this->id) {
            return $root->joursRestants();
        }

        if ($this->hasUnlimitedLicence()) {
            return null;
        }

        if ($this->date_expiration_licence === null || $this->isLicenceExpired()) {
            return 0;
        }

        $diffHours = now()->diffInHours($this->date_expiration_licence, false);
        if ($diffHours <= 0) {
            return 0;
        }

        return (int) ceil($diffHours / 24);
    }

    /**
     * Recalcule et synchronise l'état de la licence de la boutique principale,
     * et propage immédiatement l'état sur toutes ses filiales.
     */
    public function recalculerLicence(): void
    {
        $root = $this->getRootBoutique();
        if ($root->id !== $this->id) {
            $root->recalculerLicence();
            return;
        }

        // 1. Licence illimitée active ?
        if ($this->hasUnlimitedLicence()) {
            $this->date_expiration_licence = null;
            $this->save();
            $this->syncLicenceToFiliales();
            return;
        }

        // 2. Licences actives avec date d'expiration
        $activeLicences = $this->licences()
            ->where('statut', 'active')
            ->whereNotNull('date_expiration')
            ->get();

        if ($activeLicences->isEmpty()) {
            // Aucune licence active : date d'expiration passée pour bloquer l'accès
            $this->date_expiration_licence = now()->subMinute();
            $this->save();
            $this->syncLicenceToFiliales();
            return;
        }

        // 3. Calculer la date maximale parmi les licences actives
        $maxExp = $activeLicences->max('date_expiration');
        if ($maxExp) {
            $this->date_expiration_licence = $maxExp;
        } else {
            $this->date_expiration_licence = now()->subMinute();
        }

        $this->save();
        $this->syncLicenceToFiliales();
    }

    /**
     * Propage la date d'expiration et le statut actif sur l'ensemble des filiales
     */
    public function syncLicenceToFiliales(): void
    {
        $this->filiales()->update([
            'date_expiration_licence' => $this->date_expiration_licence,
            'is_active' => $this->is_active,
        ]);
    }

    /**
     * État de licence du réseau (calculé sur la boutique principale) — utilisé par la console SuperAdmin.
     *
     * @return array{key:string,label:string,tone:string,days:?int}
     */
    public function licenceState(): array
    {
        $root = $this->getRootBoutique();

        if (!$root->is_active) {
            return ['key' => 'suspendue', 'label' => 'Suspendue', 'tone' => 'slate', 'days' => null];
        }

        if ($root->hasUnlimitedLicence()) {
            return ['key' => 'illimitee', 'label' => 'À vie', 'tone' => 'violet', 'days' => null];
        }

        if ($root->isLicenceExpired()) {
            return ['key' => 'expiree', 'label' => 'Expirée', 'tone' => 'rose', 'days' => 0];
        }

        $days = $root->joursRestants();
        if ($days !== null && $days <= 15) {
            return ['key' => 'bientot', 'label' => "Expire dans {$days} j", 'tone' => 'amber', 'days' => $days];
        }

        return ['key' => 'active', 'label' => 'Active' . ($days !== null ? " · {$days} j" : ''), 'tone' => 'emerald', 'days' => $days];
    }

    public function nature()
    {
        return $this->belongsTo(Nature::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function ventes()
    {
        return $this->hasMany(Vente::class);
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class);
    }

    public function rayons()
    {
        return $this->hasMany(Rayon::class);
    }

    public function marques()
    {
        return $this->hasMany(Marque::class);
    }

    /**
     * Paramètres métier de la nature Superette fusionnés avec les valeurs par défaut.
     */
    public function getSuperetteSettings(): array
    {
        $defaults = [
            'enable_rayons' => true,
            'enable_lots_fefo' => true,
            'enable_expiry_alerts' => true,
            'expiry_alert_days' => [7, 15, 30, 60],
            'enable_multi_packaging' => true,
            'expired_sale_policy' => 'block', // block | warn_admin | allow
            'scanner_suffix' => 'Enter',      // Enter | Tab
            'scanner_min_length' => 3,
            'scanner_max_interval_ms' => 75,
            'scanner_debounce_ms' => 250,
            'scanner_sound_enabled' => true,
            'default_stock_alert_threshold' => 5,
            'label_default_format' => 'standard', // petite_rayon | standard | produit | promo
            'enable_promotions' => true,
            'allow_promotion_cumul' => false,
            'pos_shortcuts_enabled' => true,
            'pos_shortcuts' => [
                'search_product' => 'F2',
                'search_client' => 'F3',
                'hold_cart' => 'F4',
                'resume_cart' => 'F5',
                'apply_discount' => 'F6',
                'select_payment' => 'F8',
                'checkout' => 'F9',
                'cancel' => 'Escape',
            ],
            'reception_require_lot_for_perishables' => false,
            'caisses' => ['Caisse 1'],
        ];

        $saved = is_array($this->superette_config) ? $this->superette_config : [];
        $merged = array_merge($defaults, $saved);
        if (isset($saved['pos_shortcuts']) && is_array($saved['pos_shortcuts'])) {
            $merged['pos_shortcuts'] = array_merge($defaults['pos_shortcuts'], $saved['pos_shortcuts']);
        }
        if (empty($merged['caisses']) || !is_array($merged['caisses'])) {
            $merged['caisses'] = ['Caisse 1'];
        }
        if (empty($merged['expiry_alert_days']) || !is_array($merged['expiry_alert_days'])) {
            $merged['expiry_alert_days'] = [7, 15, 30, 60];
        }

        return $merged;
    }
}

