<?php

namespace App\Console\Commands;

use App\Models\AdminAccessKey;
use App\Models\AdminTrustedBrowser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;

class ManageAdminAccessKeyCommand extends Command
{
    protected $signature = 'admin:access-key
        {--ensure : Crée une clé chiffrée en BDD uniquement si aucune clé active n\'existe}
        {--rotate : Génère une nouvelle clé chiffrée et désactive les précédentes}
        {--revoke-browsers : Révoque aussi tous les navigateurs déjà autorisés lors d\'une rotation}
        {--show : Affiche (après déchiffrement) la clé active actuelle}';

    protected $description = 'Gère la clé d\'accès chiffrée protégeant le panneau SuperAdmin contre les navigateurs inconnus.';

    public function handle(): int
    {
        if ($this->option('rotate')) {
            $res = AdminAccessKey::generateAndStore();
            if ($this->option('revoke-browsers')) {
                $revoked = AdminTrustedBrowser::whereNull('revoked_at')->update(['revoked_at' => now()]);
                $this->warn("Navigateurs révoqués : {$revoked}");
            }
            $this->info('Nouvelle clé administrateur générée, hachée et chiffrée (AES-256) en base de données.');
            $this->line('CLÉ_ACCÈS_ADMIN=' . $res['plain_key']);
            return self::SUCCESS;
        }

        $active = AdminAccessKey::where('is_active', true)->latest('id')->first();

        if ($this->option('ensure')) {
            if (!$active) {
                $res = AdminAccessKey::generateAndStore();
                $this->info('Clé administrateur initialisée, hachée et chiffrée (AES-256) en base de données.');
                $this->line('CLÉ_ACCÈS_ADMIN=' . $res['plain_key']);
                return self::SUCCESS;
            }

            $this->info('Une clé active existe déjà (' . ($active->key_hint ?? 'masquée') . ').');
            if ($this->option('show')) {
                $this->line('CLÉ_ACCÈS_ADMIN=' . Crypt::decryptString($active->key_encrypted));
            }
            return self::SUCCESS;
        }

        if ($this->option('show')) {
            if (!$active) {
                $this->error('Aucune clé administrateur active en base de données.');
                return self::FAILURE;
            }
            $this->line('CLÉ_ACCÈS_ADMIN=' . Crypt::decryptString($active->key_encrypted));
            return self::SUCCESS;
        }

        $this->line('Utilisez --ensure, --rotate [--revoke-browsers] ou --show.');
        return self::SUCCESS;
    }
}
