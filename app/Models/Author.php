<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Author extends Model
{
    /** Naikkan kalau isi Syarat Penulis berubah: semua penulis diminta setuju ulang. */
    public const TERMS_VERSION = '2027-01-02';

    protected $fillable = [
        'terms_accepted_at',
        'terms_version',
        'terms_accepted_ip',
        'terms_signature',
        'invited_at',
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
            'invited_at' => 'datetime',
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

    public function agreements(): HasMany
    {
        return $this->hasMany(AuthorAgreement::class);
    }

    /**
     * Catat tanda tangan beserta teks persis yang disetujui. Penulis yang diangkat admin
     * (invited_at terisi) langsung terverifikasi; pendaftar sendiri tetap menunggu admin.
     *
     * @return bool true kalau akun baru saja terverifikasi
     */
    public function signTerms(string $name, ?string $ip, ?string $userAgent): bool
    {
        return DB::transaction(function () use ($name, $ip, $userAgent): bool {
            $author = self::lockForUpdate()->findOrFail($this->id);
            if ($author->hasAcceptedTerms()) {
                return false;
            }

            $html = view('author.partials.terms-body')->render();
            $author->agreements()->create([
                'display_name' => $author->display_name,
                'email' => $author->user->email,
                'signature_name' => $name,
                'terms_version' => self::TERMS_VERSION,
                'terms_html' => $html,
                'terms_hash' => hash('sha256', $html),
                'ip' => $ip,
                'user_agent' => mb_substr((string) $userAgent, 0, 500),
                'signed_at' => now(),
            ]);

            $verifies = $author->status === 'pending' && $author->invited_at !== null;
            $author->update([
                'terms_accepted_at' => now(),
                'terms_version' => self::TERMS_VERSION,
                'terms_accepted_ip' => $ip,
                'terms_signature' => $name,
            ] + ($verifies ? ['status' => 'verified', 'verified_at' => now()] : []));
            $this->refresh();

            return $verifies;
        });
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
