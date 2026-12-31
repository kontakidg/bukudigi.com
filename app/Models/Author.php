<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Author extends Model
{
    /** Naikkan kalau isi Syarat Penulis berubah: semua penulis diminta setuju ulang. */
    public const TERMS_VERSION = '2026-12-29';

    protected $fillable = [
        'terms_accepted_at',
        'terms_version',
        'terms_accepted_ip',
        'user_id',
        'display_name',
        'bio',
        'nik',
        'npwp',
        'bank_name',
        'bank_account',
        'bank_holder',
        'ktp_image_path',
        'selfie_image_path',
        'status',
        'rejection_reason',
        'verified_at',
        'balance_available',
        'balance_pending',
        'total_earned',
        'last_payout_at',
    ];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'last_payout_at' => 'datetime',
            'balance_available' => 'integer',
            'balance_pending' => 'integer',
            'total_earned' => 'integer',
        ];
    }

    /** Akun penulis toko (milik admin pertama), dipakai Book Generator. Dibuat kalau belum ada. */
    public static function house(): self
    {
        $admin = User::where('role', 'admin')->orderBy('id')->firstOrFail();

        return self::firstOrCreate(['user_id' => $admin->id], ['display_name' => 'bukudigi', 'status' => 'verified', 'verified_at' => now()]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function penNames(): HasMany
    {
        return $this->hasMany(PenName::class);
    }

    public function defaultPenName(): HasOne
    {
        return $this->hasOne(PenName::class)->where('is_default', true);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(\App\Models\AuthorPayout::class);
    }

    public function hasAcceptedTerms(): bool
    {
        return $this->terms_accepted_at !== null && $this->terms_version === self::TERMS_VERSION;
    }

    public function hasNpwp(): bool
    {
        return ! empty($this->npwp);
    }

    public function pph23Rate(): float
    {
        return $this->hasNpwp() ? 0.02 : 0.04;
    }
}
