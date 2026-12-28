<?php

namespace App\Mail;

use App\Models\Book;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Masukan perbaikan dari admin untuk buku yang skor kurasinya di bawah minimum. */
class BookFeedbackMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param string[] $points */
    public function __construct(public Book $book, public array $points, public string $note = '')
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Sedikit masukan untuk buku Anda 📚');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.book-feedback');
    }
}
