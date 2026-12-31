<?php

namespace App\Support;

use App\Models\Setting;

/** API key dari Admin → Site Settings (terenkripsi); kalau kosong, dari .env. */
class ApiKeys
{
    public static function get(string $service): ?string
    {
        return Setting::getSecret("{$service}_api_key") ?: (config("services.{$service}.api_key") ?: null);
    }
}
