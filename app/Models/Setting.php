<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = Cache::remember(
            "setting:{$key}",
            now()->addHours(6),
            fn () => static::where('key', $key)->value('value')
        );

        return $value ?: $default;
    }

    public static function set(string $key, ?string $value, string $group = 'general'): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => $group]
        );
        Cache::forget("setting:{$key}");
    }

    /** Simpan credential (API key) terenkripsi pakai APP_KEY. null = hapus. */
    public static function setSecret(string $key, ?string $value): void
    {
        static::set($key, filled($value) ? Crypt::encryptString($value) : null, 'credential');
    }

    /** Ambil credential. null kalau belum diisi atau APP_KEY sudah berubah. */
    public static function getSecret(string $key): ?string
    {
        $value = static::get($key);

        if ($value === null) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    protected static function booted(): void
    {
        static::saved(fn (Setting $s) => Cache::forget("setting:{$s->key}"));
        static::deleted(fn (Setting $s) => Cache::forget("setting:{$s->key}"));
    }
}
