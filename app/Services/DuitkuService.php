<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Duitku API v2 (inquiry).
 *  - getpaymentmethod : sha256(merchantCode . amount . datetime . apiKey)
 *  - v2/inquiry       : md5(merchantCode . merchantOrderId . paymentAmount . apiKey)
 *  - callback         : md5(merchantCode . amount . merchantOrderId . apiKey)
 *  - transactionStatus: md5(merchantCode . merchantOrderId . apiKey)
 */
class DuitkuService
{
    public function isActive(): bool
    {
        return filled(config('services.duitku.merchant_code')) && filled(config('services.duitku.api_key'));
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.duitku.sandbox', true);
    }

    public static function amountOf(Order $order): int
    {
        return (int) ($order->net_amount ?: $order->gross_amount);
    }

    /** @return array<int, array{code: string, name: string, fee: int, image: ?string}> */
    public function methods(int $amount): array
    {
        $key = 'duitku.methods.'.($this->isSandbox() ? 'sb.' : '').$amount;

        return Cache::remember($key, now()->addMinutes(30), function () use ($amount) {
            $datetime = now()->format('Y-m-d H:i:s');
            $res = $this->post('/webapi/api/merchant/paymentmethod/getpaymentmethod', [
                'merchantCode' => $this->merchantCode(),
                'amount' => $amount,
                'datetime' => $datetime,
                'signature' => hash('sha256', $this->merchantCode().$amount.$datetime.$this->apiKey()),
            ]);

            // Jangan sampai daftar kosong (mis. saat maintenance) ikut tersimpan di cache.
            if (empty($res['paymentFee']) || ! is_array($res['paymentFee'])) {
                throw new RuntimeException('Duitku tidak mengembalikan metode bayar.');
            }

            return collect($res['paymentFee'])->map(fn (array $m) => [
                'code' => (string) $m['paymentMethod'],
                'name' => (string) $m['paymentName'],
                'fee' => (int) ($m['totalFee'] ?? 0),
                'image' => $m['paymentImage'] ?? null,
            ])->sortByDesc(fn (array $m) => str_contains(strtoupper($m['name']), 'QRIS'))->values()->all();
        });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Order>|null  $group  isi keranjang; $order adalah order pertamanya
     * @return string URL halaman bayar Duitku
     */
    public function createPayment(Order $order, string $method, ?\Illuminate\Support\Collection $group = null): string
    {
        $group ??= collect([$order]);
        $amount = (int) $group->sum(fn (Order $o) => self::amountOf($o));
        $items = $group->map(fn (Order $o) => [
            'name' => mb_substr($o->book->title, 0, 50), 'price' => self::amountOf($o), 'quantity' => 1,
        ])->values()->all();
        $details = $group->count() > 1
            ? $group->count().' ebook: '.$group->map(fn (Order $o) => $o->book->title)->implode(', ')
            : 'Ebook: '.$order->book->title;
        $name = $order->user->name ?: 'Pembeli';

        $res = $this->post('/webapi/api/merchant/v2/inquiry', array_filter([
            'merchantCode' => $this->merchantCode(),
            'paymentAmount' => $amount,
            'paymentMethod' => $method,
            'merchantOrderId' => $order->order_code,
            'productDetails' => mb_substr($details, 0, 255),
            'email' => $order->user->email,
            'phoneNumber' => (string) $order->user->phone,
            'customerVaName' => mb_substr($name, 0, 20),
            'merchantUserInfo' => $order->user->email,
            'itemDetails' => $items,
            'customerDetail' => [
                'firstName' => mb_substr($name, 0, 50),
                'email' => $order->user->email,
                'phoneNumber' => (string) $order->user->phone,
            ],
            'callbackUrl' => route('duitku.callback'),
            'returnUrl' => route('duitku.return'),
            'expiryPeriod' => 60,
            'signature' => md5($this->merchantCode().$order->order_code.$amount.$this->apiKey()),
        ], fn ($v) => $v !== ''));

        if (empty($res['paymentUrl'])) {
            throw new RuntimeException($res['statusMessage'] ?? 'Duitku tidak mengembalikan paymentUrl.');
        }

        return (string) $res['paymentUrl'];
    }

    public function validCallback(string $merchantCode, string $amount, string $orderCode, string $signature): bool
    {
        return $this->isActive()
            && $merchantCode === $this->merchantCode()
            && hash_equals(md5($merchantCode.$amount.$orderCode.$this->apiKey()), $signature);
    }

    /**
     * Tanya status langsung ke Duitku.
     *
     * @return array{status: 'paid'|'pending'|'failed', raw: array}
     */
    public function checkStatus(Order $order): array
    {
        $res = $this->post('/webapi/api/merchant/transactionStatus', [
            'merchantCode' => $this->merchantCode(),
            'merchantOrderId' => $order->order_code,
            'signature' => md5($this->merchantCode().$order->order_code.$this->apiKey()),
        ]);

        $status = match ($res['statusCode'] ?? null) {
            '00' => (int) ($res['amount'] ?? 0) >= (int) $order->paymentGroup()->sum(fn (Order $o) => self::amountOf($o)) ? 'paid' : 'failed',
            '01' => 'pending',
            default => 'failed',
        };

        return ['status' => $status, 'raw' => $res];
    }

    private function merchantCode(): string
    {
        return (string) config('services.duitku.merchant_code');
    }

    private function apiKey(): string
    {
        return (string) config('services.duitku.api_key');
    }

    private function post(string $path, array $payload): array
    {
        $base = $this->isSandbox() ? 'https://sandbox.duitku.com' : 'https://passport.duitku.com';
        $response = Http::timeout(20)->acceptJson()->asJson()->withoutRedirecting()->post($base.$path, $payload);

        if ($response->failed() || $response->redirect()) {
            Log::warning('[Duitku] HTTP '.$response->status(), ['path' => $path, 'body' => $response->body()]);
            throw new RuntimeException('Gagal menghubungi Duitku ('.$response->status().').');
        }

        return $response->json() ?? [];
    }
}
