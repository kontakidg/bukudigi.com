<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Pemberitahuan teks sederhana (pengganti notifikasi yang dulu hanya lewat WhatsApp). */
class NoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $subjectLine, public string $body) {}

    /** Antrekan ke alamat tujuan; kegagalan tidak boleh menggagalkan aksi admin. */
    public static function notify(?string $to, string $subject, string $body): void
    {
        if (! $to) {
            return;
        }

        try {
            Mail::to($to)->queue(new self($subject, $body));
        } catch (\Throwable $e) {
            Log::warning('NoticeMail queue failed: '.$e->getMessage());
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.notice');
    }
}
