<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'permissions',
        'boutique_id',
        'is_active',
        'boutique_limit'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    public function isAdminRole(): bool
    {
        return in_array(strtolower(trim((string) $this->role)), ['admin', 'admin1', 'super_admin'], true);
    }

    public function isGestionnaireRole(): bool
    {
        return strtolower(trim((string) $this->role)) === 'gestionnaire';
    }

    public function canEditProducts(): bool
    {
        return $this->isAdminRole();
    }

    public function canManageReappro(): bool
    {
        return $this->isAdminRole();
    }

    /**
     * Catalogue central des permissions granulaires (RBAC fin) organisées par domaine.
     * Rétrocompatibilité totale : si une clé n'est pas définie dans $user->permissions,
     * hasPermission() retombe sur les droits historiques du rôle.
     */
    public const PERMISSIONS_CATALOG = [
        'can_reappro' => ['category' => 'stock', 'label' => 'Réapprovisionnement de stock'],
        'can_change_prices' => ['category' => 'stock', 'label' => 'Modification des prix'],
        'can_edit_products' => ['category' => 'stock', 'label' => 'Modifier / supprimer des produits'],
        'can_apply_discount' => ['category' => 'vente', 'label' => 'Accorder des remises en caisse'],
        'can_cancel_sale' => ['category' => 'vente', 'label' => 'Annuler une vente'],
        'can_edit_invoice' => ['category' => 'vente', 'label' => 'Modifier une facture émise'],
        'can_sell_credit' => ['category' => 'vente', 'label' => 'Vendre à crédit'],
        'can_sell_out_of_stock' => ['category' => 'vente', 'label' => 'Vendre hors-stock'],
        'can_view_ca' => ['category' => 'finance', 'label' => 'Voir le Chiffre d\'Affaires'],
        'can_view_margins' => ['category' => 'finance', 'label' => 'Voir les marges & prix d\'achat'],
        'can_manage_expenses' => ['category' => 'finance', 'label' => 'Créer / gérer les dépenses'],
        'can_manage_suppliers' => ['category' => 'finance', 'label' => 'Gérer fournisseurs & achats'],
        'can_export_data' => ['category' => 'admin', 'label' => 'Exporter CSV / PDF / données'],
        'can_view_audit_logs' => ['category' => 'admin', 'label' => 'Consulter le journal d\'audit'],
    ];

    public function getEffectivePermissions(): array
    {
        $perms = is_array($this->permissions) ? $this->permissions : [];

        // Résoudre explicitement chaque permission du catalogue pour le frontend
        $resolved = [];
        foreach (array_keys(self::PERMISSIONS_CATALOG) as $key) {
            $resolved[$key] = $this->hasPermission($key);
        }
        $resolved['max_discount_pct'] = $this->getMaxDiscountPct();

        if ($this->isGestionnaireRole()) {
            $resolved['can_reappro'] = false;
            $resolved['can_change_prices'] = false;
            $resolved['can_edit_products'] = false;
        }

        return array_merge($perms, $resolved);
    }

    public function getMaxDiscountPct(): float
    {
        if ($this->isAdminRole()) {
            return 100.0;
        }
        $perms = is_array($this->permissions) ? $this->permissions : [];
        if (array_key_exists('max_discount_pct', $perms) && is_numeric($perms['max_discount_pct'])) {
            return max(0.0, min(100.0, (float) $perms['max_discount_pct']));
        }
        $role = strtolower(trim((string) $this->role));
        return $role === 'gestionnaire' ? 20.0 : ($role === 'vendeur' ? 5.0 : 0.0);
    }

    /**
     * Vérifie si l'utilisateur possède une permission spécifique (par son rôle par défaut ou par délégation).
     */
    public function hasPermission(string $permission): bool
    {
        $role = strtolower(trim((string) $this->role));

        if ($this->isAdminRole()) {
            return true;
        }

        if ($this->isGestionnaireRole() && in_array($permission, ['can_reappro', 'can_change_prices', 'can_edit_products'], true)) {
            return false;
        }

        $perms = is_array($this->permissions) ? $this->permissions : [];

        // Si l'admin a explicitement défini la permission (true ou false) pour cet utilisateur
        if (array_key_exists($permission, $perms)) {
            return (bool) $perms[$permission];
        }

        // Droits par défaut rétrocompatibles selon le rôle si non spécifié dans permissions
        return match ($permission) {
            'can_view_ca' => $role === 'comptable',
            'can_view_audit_logs' => $role === 'comptable',
            'can_manage_expenses' => in_array($role, ['gestionnaire', 'comptable'], true),
            'can_manage_suppliers' => in_array($role, ['gestionnaire', 'comptable'], true),
            'can_export_data' => in_array($role, ['gestionnaire', 'comptable'], true),
            'can_apply_discount' => in_array($role, ['gestionnaire', 'vendeur'], true),
            'can_sell_credit' => in_array($role, ['gestionnaire', 'vendeur'], true),
            'can_sell_out_of_stock' => $role === 'gestionnaire',
            'can_cancel_sale' => $role === 'gestionnaire',
            'can_edit_invoice' => $role === 'gestionnaire',
            default => false,
        };
    }

    /**
     * Compte SuperAdmin : e-mail déclaré dans SUPER_ADMIN_EMAILS, ou administrateur
     * « central » (rôle admin, rattaché à aucune boutique et propriétaire d'aucune boutique).
     */
    public function isSuperAdmin(): bool
    {
        if (strtolower(trim((string) $this->email)) !== '' &&
            in_array(strtolower(trim((string) $this->email)), (array) config('app.super_admin_emails', []), true)) {
            return true;
        }

        return $this->isAdminRole()
            && empty($this->boutique_id)
            && !Boutique::where('user_id', $this->id)->exists();
    }

    public function boutique()
    {
        return $this->belongsTo(Boutique::class);
    }
}
