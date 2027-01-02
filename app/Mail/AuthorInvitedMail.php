<?php

namespace App\Mail;

use App\Models\Author;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Ajakan membaca dan menandatangani Syarat Penulis. */
class AuthorInvitedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Author $author) {}

    /** Kegagalan antrean tidak boleh menggagalkan aksi admin. */
    public static function notify(Author $author): bool
    {
        if (! $author->user?->email) {
            return false;
        }

        try {
            Mail::to($author->user->email)->queue(new self($author));

            return true;
        } catch (\Throwable $e) {
            Log::warning('AuthorInvitedMail queue failed: '.$e->getMessage());

            return false;
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Setujui Syarat Penulis untuk mengaktifkan akun penulismu');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.author-invited');
    }
}
