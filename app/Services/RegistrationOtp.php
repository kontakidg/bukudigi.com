<?php

namespace App\Services;

use App\Mail\RegistrationOtpMail;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Pendaftaran yang menunggu kode OTP. Datanya hanya ada di session; baris users baru
 * dibuat setelah kodenya benar, jadi bot tidak meninggalkan akun.
 */
class RegistrationOtp
{
    public const MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Jeda kirim ulang (detik) dan batas kode per alamat email per jam. */
    public const RESEND_SECONDS = 60;

    public const MAX_PER_HOUR = 5;

    private const KEY = 'registration_otp';

    public function __construct(private Session $session) {}

    /** @param array{name:string,email:string,phone:?string,password:string,redirect:?string} $data password sudah di-hash */
    public function start(array $data): void
    {
        $this->send($data);
    }

    public function pending(): ?array
    {
        return $this->session->get(self::KEY);
    }

    public function resend(): void
    {
        $pending = $this->pending();
        $wait = $pending['sent_at'] + self::RESEND_SECONDS - now()->timestamp;
        if ($wait > 0) {
            throw ValidationException::withMessages(['code' => "Tunggu {$wait} detik sebelum meminta kode baru."]);
        }

        $this->send($pending['data']);
    }

    /** @return array data pendaftaran kalau kodenya benar */
    public function verify(string $code): array
    {
        $pending = $this->pending();

        if (now()->timestamp > $pending['expires_at'] || $pending['attempts'] >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Kode sudah tidak berlaku. Minta kode baru.']);
        }

        if (! Hash::check($code, $pending['code'])) {
            $pending['attempts']++;
            $this->session->put(self::KEY, $pending);
            $left = self::MAX_ATTEMPTS - $pending['attempts'];

            throw ValidationException::withMessages(['code' => $left
                ? "Kode salah. Sisa percobaan: {$left}."
                : 'Kode salah terlalu sering. Minta kode baru.']);
        }

        $this->forget();

        return $pending['data'];
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }

    private function send(array $data): void
    {
        $limit = 'registration-otp:'.sha1($data['email']);
        if (RateLimiter::tooManyAttempts($limit, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                $this->pending() ? 'code' : 'email' => 'Terlalu banyak permintaan kode untuk email ini. Coba lagi dalam '.ceil(RateLimiter::availableIn($limit) / 60).' menit.',
            ]);
        }

        $code = (string) random_int(100000, 999999);

        try {
            Mail::to($data['email'])->send(new RegistrationOtpMail($data['name'], $code, self::MINUTES));
        } catch (\Throwable $e) {
            Log::error('Kode OTP pendaftaran gagal dikirim: '.$e->getMessage());

            throw ValidationException::withMessages([
                $this->pending() ? 'code' : 'email' => 'Kode verifikasi gagal dikirim. Periksa alamat emailmu, lalu coba lagi.',
            ]);
        }

        RateLimiter::hit($limit, 3600);
        $this->session->put(self::KEY, [
            'data' => $data,
            'code' => Hash::make($code),
            'attempts' => 0,
            'sent_at' => now()->timestamp,
            'expires_at' => now()->addMinutes(self::MINUTES)->timestamp,
        ]);
    }
}
