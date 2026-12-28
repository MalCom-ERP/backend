<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
        'updated_by',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        try {
            if (!Schema::hasTable('system_settings')) {
                return $default;
            }
            $row = static::where('key', $key)->first();
            if (!$row || $row->value === null) {
                return $default;
            }
            if ($row->is_encrypted) {
                return Crypt::decryptString($row->value);
            }
            return $row->value;
        } catch (\Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, mixed $value, bool $encrypt = false, ?int $userId = null): void
    {
        $stored = $value === null ? null : (string) $value;
        if ($stored !== null && $encrypt) {
            $stored = Crypt::encryptString($stored);
        }

        static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'is_encrypted' => $encrypt,
                'updated_by' => $userId,
            ]
        );
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = static::getValue($key, $default ? '1' : '0');
        return in_array(strtolower((string) $val), ['1', 'true', 'yes', 'on'], true);
    }
}
