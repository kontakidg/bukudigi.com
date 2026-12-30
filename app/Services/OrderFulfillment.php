<?php

namespace App\Services;

use App\Jobs\WatermarkEpubJob;
use App\Jobs\WatermarkPdfJob;
use App\Mail\AuthorBookSoldMail;
use App\Mail\OrderPaidMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Tandai order lunas lalu serahkan bukunya. Aman dipanggil berkali-kali. */
class OrderFulfillment
{
    public function __construct(
        private VoucherService $vouchers,
        private AffiliateService $affiliates,
        private AuthorService $authors,
    ) {}

    public function markPaid(Order $order, string $gateway, string $method, array $raw = [], bool $queue = false): void
    {
        // Callback dan return URL bisa datang berbarengan: kunci barisnya.
        $changed = DB::transaction(function () use ($order, $gateway, $method, $raw) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->first();

            if (in_array($locked->status, ['paid', 'watermarking', 'ready', 'refunded'], true)) {
                return false;
            }

            $locked->update([
                'status' => 'paid',
                'paid_at' => now(),
                'payment_gateway' => $gateway,
                'payment_method' => $method,
                'midtrans_response' => $raw, // kolom lama, dipakai untuk respons gateway apa pun
            ]);

            return true;
        });

        if (! $changed) {
            return;
        }

        $order = $order->fresh(['book.author', 'book.penName', 'user']);

        $this->vouchers->recordUsage($order);
        $this->affiliates->recordEarning($order);
        $this->authors->recordEarning($order);

        $order->book->increment('sales_count');
        $order->book->increment('total_revenue', $order->net_amount ?: $order->gross_amount);

        try {
            // Banyak buku sekaligus: serahkan ke antrean supaya webhook tidak kehabisan waktu.
            $run = $queue ? 'dispatch' : 'dispatchSync';
            WatermarkPdfJob::$run($order->id);
            if ($order->book->epub_master_path) {
                WatermarkEpubJob::$run($order->id);
            }
        } catch (Throwable $e) {
            Log::error("[$gateway] Watermark gagal", ['order' => $order->order_code, 'error' => $e->getMessage()]);
        }

        try {
            // Keranjang: pembeli cukup menerima satu email (dari order pertama) berisi semua buku.
            if (! $order->payment_group || $order->payment_group === $order->order_code) {
                Mail::to($order->user->email)->queue(new OrderPaidMail($order));
            }
            if ($authorUser = $order->book->author?->user) {
                Mail::to($authorUser->email)->queue(new AuthorBookSoldMail($order));
            }
        } catch (Throwable $e) {
            Log::warning("[$gateway] Email order gagal diantrikan: ".$e->getMessage());
        }
    }
}
