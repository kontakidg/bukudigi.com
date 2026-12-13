<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Mode marketplace (penulis & affiliate) — bisa di-toggle dari admin Site Settings.
 *
 * OFF (default): bukudigi.com tampil sebagai toko buku perorangan. Semua menu, CTA,
 * halaman pendaftaran penulis/affiliate disembunyikan dari publik. User yang sudah
 * terlanjur terdaftar sebagai penulis/affiliate tetap bisa akses dashboard mereka.
 */
class Marketplace
{
    public static function enabled(): bool
    {
        return (bool) Setting::get('marketplace_enabled');
    }

    /** User lama yang sudah terdaftar penulis/affiliate (tetap dilayani walau mode OFF). */
    public static function isMember(?User $user): bool
    {
        return $user !== null && ($user->isAdmin() || $user->author()->exists() || $user->affiliate()->exists());
    }

    public static function allows(?User $user): bool
    {
        return static::enabled() || static::isMember($user);
    }
}
