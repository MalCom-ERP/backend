<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class AdminAccessKey extends Model
{
    protected $table = 'admin_access_keys';

    protected $guarded = [];

    protected $hidden = [
        'key_encrypted',
        'key_hash',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    public function trustedBrowsers()
    {
        return $this->hasMany(AdminTrustedBrowser::class, 'admin_access_key_id');
    }

    /**
     * Génère une nouvelle clé haute entropie, la chiffre (Crypt::encryptString) et
     * la hache (Hash::make) avant enregistrement en base de données.
     *
     * @return array{model: self, plain_key: string}
     */
    public static function generateAndStore(string $label = 'Clé maître navigateur SuperAdmin', ?int $userId = null): array
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $maxIdx = strlen($alphabet) - 1;
        $groups = [];
        for ($g = 0; $g < 4; $g++) {
            $chunk = '';
            for ($i = 0; $i < 4; $i++) {
                $chunk .= $alphabet[random_int(0, $maxIdx)];
            }
            $groups[] = $chunk;
        }
        $plainKey = 'MC-ADM-' . implode('-', $groups);

        static::where('is_active', true)->update(['is_active' => false]);

        $model = static::create([
            'label' => $label,
            'key_encrypted' => Crypt::encryptString($plainKey),
            'key_hash' => Hash::make($plainKey),
            'key_hint' => 'MC-ADM-••••-' . $groups[3],
            'is_active' => true,
            'created_by_user_id' => $userId,
        ]);

        return [
            'model' => $model,
            'plain_key' => $plainKey,
        ];
    }

    /**
     * Vérifie la clé saisie par rapport au hash ET à la valeur chiffrée stockée en BDD.
     */
    public function matchesPlainKey(string $input): bool
    {
        $normalized = trim($input);
        if ($normalized === '' || !$this->is_active) {
            return false;
        }

        if (!Hash::check($normalized, (string) $this->key_hash)) {
            return false;
        }

        try {
            $decrypted = Crypt::decryptString((string) $this->key_encrypted);
            return hash_equals($decrypted, $normalized);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
