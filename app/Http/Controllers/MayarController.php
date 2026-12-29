<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\MayarService;
use App\Services\OrderFulfillment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MayarController extends Controller
{
    public function __construct(private MayarService $mayar, private OrderFulfillment $fulfillment) {}

    public function pay(Request $request, string $orderCode): RedirectResponse
    {
        abort_unless($this->mayar->isActive(), 404);

        $order = Order::with('book', 'user')
            ->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->firstOrFail();

        // Tombol ditekan dua kali: pakai tagihan yang sama, supaya pembayarannya tetap terlacak.
        if (! $order->mayar_link) {
            $mobile = $order->user->phone ?: $request->validate([
                'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
            ])['mobile'];

            try {
                $payment = $this->mayar->createPayment($order, $mobile);
            } catch (Throwable $e) {
                Log::error('[Mayar] buat pembayaran gagal: '.$e->getMessage(), ['order' => $order->order_code]);

                return redirect()->route('books.show', $order->book)
                    ->with('status', 'Pembayaran belum bisa dibuat. Coba lagi beberapa saat atau pilih metode lain.');
            }

            $order->update([
                'payment_gateway' => 'mayar',
                'mayar_payment_id' => $payment['id'],
                'mayar_transaction_id' => $payment['transaction_id'],
                'mayar_link' => $payment['link'],
            ]);
        }

        return redirect()->away($order->mayar_link);
    }

    /**
     * Webhook dari Mayar. Dijaga Webhook Token, dan isinya tetap hanya dipakai untuk mencari
     * order: statusnya selalu ditanyakan ulang ke API Mayar.
     */
    public function callback(Request $request)
    {
        if (! $this->mayar->isActive()) {
            return response('Not configured', 404);
        }

        if (! $this->validToken($request)) {
            return response('Unauthorized', 401);
        }

        $orders = $this->ordersFor((array) $request->input('data', []));

        try {
            $orders->unique('mayar_transaction_id')->each(fn (Order $order) => $this->sync($order));
        } catch (Throwable $e) {
            Log::error('[Mayar callback] cek status gagal: '.$e->getMessage());

            return response('Retry later', 500);
        }

        // Selalu 200, termasuk untuk "Test URL" dan event lain.
        return response('OK', 200);
    }

    /**
     * Mayar tidak mendokumentasikan di mana token dikirim, jadi beberapa tempat diperiksa.
     * Log hanya mencatat NAMA tempat/field, tidak pernah nilainya.
     */
    private function validToken(Request $request): bool
    {
        $expected = trim((string) config('services.mayar.webhook_token'));
        if ($expected === '') {
            return true;
        }

        $candidates = [
            'header x-callback-token' => $request->header('x-callback-token'),
            'header x-mayar-token' => $request->header('x-mayar-token'),
            'header x-webhook-token' => $request->header('x-webhook-token'),
            'header authorization bearer' => $request->bearerToken(),
            'body token' => $request->input('token'),
            'body callbackToken' => $request->input('callbackToken'),
        ];

        foreach ($candidates as $place => $value) {
            if (is_string($value) && hash_equals($expected, trim($value))) {
                Log::info('[Mayar callback] token cocok di '.$place);

                return true;
            }
        }

        Log::warning('[Mayar callback] token tidak cocok/tidak ditemukan', [
            'ip' => $request->ip(),
            'headers' => array_keys($request->headers->all()),
            'fields' => array_keys($request->all()),
        ]);

        return false;
    }

    /** Pembeli kembali dari halaman Mayar. */
    public function return(Request $request): RedirectResponse
    {
        $order = Order::where('order_code', (string) $request->query('order'))
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        try {
            $status = $this->mayar->isActive() ? $this->sync($order) : 'pending';
        } catch (Throwable $e) {
            Log::error('[Mayar return] cek status gagal: '.$e->getMessage(), ['order' => $order->order_code]);
            $status = 'pending';
        }

        $message = match (true) {
            $status === 'paid' && $this->testOnly() => "Uji coba pembayaran sandbox berhasil untuk order #{$order->order_code}. Ini bukan transaksi asli, jadi file buku tidak dikirim.",
            $status === 'paid' => "Pembayaran berhasil! Order #{$order->order_code} sudah masuk Perpustakaan.",
            $status === 'failed' => "Pembayaran order #{$order->order_code} belum berhasil. Silakan beli ulang dari halaman buku.",
            default => "Pembayaran order #{$order->order_code} masih menunggu. Halaman ini akan berubah setelah Mayar mengonfirmasi.",
        };

        return redirect()->route('library')->with('status', $message);
    }

    /**
     * Dokumentasi Mayar tidak memastikan ID apa yang dikirim webhook, jadi cocokkan beberapa
     * kemungkinan; kalau tidak ketemu, cari lewat email + nominal.
     *
     * @return \Illuminate\Support\Collection<int, Order>
     */
    private function ordersFor(array $data): \Illuminate\Support\Collection
    {
        $text = fn (string $key) => is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
        $ids = array_values(array_filter([$text('id'), $text('transactionId'), $text('productId')]));

        $open = fn () => Order::whereNotNull('mayar_transaction_id')->where('status', 'pending');

        $orders = $ids === [] ? collect() : $open()
            ->where(fn ($q) => $q->whereIn('mayar_transaction_id', $ids)->orWhereIn('mayar_payment_id', $ids))
            ->get();

        if ($orders->isNotEmpty() || $text('customerEmail') === '' || (int) $text('amount') <= 0) {
            return $orders;
        }

        return $open()
            ->where('created_at', '>=', now()->subDays(2))
            ->whereHas('user', fn ($q) => $q->where('email', $text('customerEmail')))
            ->latest('id')
            ->limit(100)
            ->get()
            ->groupBy('mayar_transaction_id')
            ->filter(fn ($group) => (int) $group->sum('net_amount') === (int) $text('amount'))
            ->take(3)
            ->map->first()
            ->values();
    }

    private function testOnly(): bool
    {
        return $this->mayar->isSandbox() && ! config('services.mayar.sandbox_fulfill');
    }

    private function sync(Order $order): string
    {
        ['status' => $status, 'raw' => $raw] = $this->mayar->checkStatus($order);

        if ($status === 'paid') {
            // Semua order dalam tagihan yang sama (keranjang) lunas bersamaan.
            $group = Order::where('mayar_transaction_id', $order->mayar_transaction_id)->get();

            foreach ($group as $item) {
                if ($this->testOnly()) {
                    // Uang sandbox bukan uang asli: catat saja, order tetap pending.
                    $item->update([
                        'payment_gateway' => 'mayar',
                        'payment_method' => 'mayar-sandbox',
                        'midtrans_response' => $raw,
                    ]);
                } else {
                    $this->fulfillment->markPaid($item, 'mayar', 'mayar', $raw, queue: $group->count() > 1);
                }
            }
        }

        return $status;
    }
}
