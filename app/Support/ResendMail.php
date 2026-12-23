<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Kirim email lewat Resend (SMTP) kalau diaktifkan di Site Settings.
 * OFF / key kosong → tetap pakai pengaturan .env.
 */
class ResendMail
{
    public static function apply(): void
    {
        if (! Setting::get('resend_enabled') || ! ($key = Setting::getSecret('resend_api_key'))) {
            return;
        }

        config([
            'mail.mailers.resend_smtp' => [
                'transport' => 'smtp',
                'host' => 'smtp.resend.com',
                'port' => 587,
                'username' => 'resend',
                'password' => $key,
                'timeout' => 20,
            ],
            'mail.default' => 'resend_smtp',
            // Balasan pembeli diteruskan server ke inbox Gmail toko. Alamat tetap, bukan
            // mail.from.address: nilai itu sudah tertimpa noreply@ kalau config di-cache.
            'mail.reply_to' => ['address' => config('store.email'), 'name' => config('store.name')],
            'mail.from.address' => Setting::get('mail_from_address') ?: 'noreply@bukudigi.com',
        ]);
    }
}
