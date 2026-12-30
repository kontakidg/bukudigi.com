<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\DuitkuService;
use App\Services\OrderFulfillment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class DuitkuController extends Controller
{
    public function __construct(private DuitkuService $duitku, private OrderFulfillment $fulfillment) {}

    /** Pembeli sudah memilih metode di halaman checkout. */
    public function pay(Request $request, string $orderCode): RedirectResponse
    {
        abort_unless($this->duitku->isActive(), 404);

        $data = $request->validate(['method' => ['required', 'alpha_num', 'max:5']]);

        $order = Order::with('book', 'user')
            ->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->firstOrFail();

        try {
            $url = $this->duitku->createPayment($order, $data['method']);
        } catch (Throwable $e) {
            Log::error('[Duitku] inquiry gagal: '.$e->getMessage(), ['order' => $order->order_code]);

            return redirect()->route('books.show', $order->book)
                ->with('status', 'Pembayaran belum bisa dibuat. Coba lagi beberapa saat atau pilih metode lain.');
        }

        $order->update(['payment_gateway' => 'duitku']);

        return redirect()->away($url);
    }

    /** Notifikasi server-ke-server dari Duitku. */
    public function callback(Request $request)
    {
        $orderCode = (string) $request->input('merchantOrderId');
        $valid = $this->duitku->validCallback(
            (string) $request->input('merchantCode'),
            (string) $request->input('amount'),
            $orderCode,
            (string) $request->input('signature'),
        );

        if (! $valid) {
            Log::warning('[Duitku callback] signature tidak valid', ['order' => $orderCode, 'ip' => $request->ip()]);

            return response('Bad signature', 400);
        }

        $order = Order::where('order_code', $orderCode)->first();
        if (! $order) {
            return response('Order not found', 404);
        }

        try {
            $this->sync($order);
        } catch (Throwable $e) {
            Log::error('[Duitku callback] cek status gagal: '.$e->getMessage(), ['order' => $orderCode]);

            return response('Retry later', 500);
        }

        return response('OK', 200);
    }

    /** Pembeli kembali dari halaman Duitku. Parameter URL tidak dipercaya: status dicek ulang. */
    public function return(Request $request): RedirectResponse
    {
        $order = Order::where('order_code', (string) $request->query('merchantOrderId'))
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        try {
            $status = $this->duitku->isActive() ? $this->sync($order) : 'pending';
        } catch (Throwable $e) {
            Log::error('[Duitku return] cek status gagal: '.$e->getMessage(), ['order' => $order->order_code]);
            $status = 'pending';
        }

        $message = match (true) {
            $status === 'paid' && $this->testOnly() => "Uji coba pembayaran sandbox berhasil untuk order #{$order->order_code}. Ini bukan transaksi asli, jadi file buku tidak dikirim.",
            $status === 'paid' => "Pembayaran berhasil! Order #{$order->order_code} sudah masuk Perpustakaan.",
            $status === 'failed' => "Pembayaran order #{$order->order_code} belum berhasil. Silakan beli ulang dari halaman buku.",
            default => "Pembayaran order #{$order->order_code} masih menunggu. Halaman ini akan berubah setelah Duitku mengonfirmasi.",
        };

        return redirect()->route('library')->with('status', $message);
    }

    private function testOnly(): bool
    {
        return $this->duitku->isSandbox() && ! config('services.duitku.sandbox_fulfill');
    }

    private function sync(Order $order): string
    {
        ['status' => $status, 'raw' => $raw] = $this->duitku->checkStatus($order);

        if ($status === 'paid') {
            $group = $order->paymentGroup();

            foreach ($group as $item) {
                if ($this->testOnly()) {
                    // Uang sandbox bukan uang asli: catat saja, order tetap pending.
                    $item->update([
                        'payment_gateway' => 'duitku',
                        'payment_method' => 'duitku-sandbox',
                        'midtrans_response' => $raw,
                    ]);
                } else {
                    $this->fulfillment->markPaid($item, 'duitku', 'duitku', $raw, queue: $group->count() > 1);
                }
            }
        }

        return $status;
    }
}
