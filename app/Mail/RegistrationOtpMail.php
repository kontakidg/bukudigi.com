<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sengaja tidak lewat antrean: pendaftar menunggu kode ini, dan antrean bisa tertahan job panjang. */
class RegistrationOtpMail extends Mailable
{
    public function __construct(public string $name, public string $code, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} adalah kode verifikasi bukudigi.com");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.registration-otp');
    }
}
