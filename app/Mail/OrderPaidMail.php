<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPaidMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
    }

    public function envelope(): Envelope
    {
        $count = $this->order->paymentGroup()->count();
        $extra = $count > 1 ? " ({$count} buku)" : '';

        return new Envelope(subject: "Pembayaran sukses — Order {$this->order->order_code}{$extra} 📦");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.order-paid', with: ['order' => $this->order]);
    }
}
