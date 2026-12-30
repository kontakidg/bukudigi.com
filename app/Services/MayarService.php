<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Mayar API v2 (headless): payments/create + transactions/{id}.
 * Webhook Mayar tidak bertanda tangan, jadi status lunas HANYA dipercaya dari checkStatus().
 */
class MayarService
{
    public function isActive(): bool
    {
        return filled(config('services.mayar.api_key'));
    }

    /** Tampilkan tombol bayar Mayar? Bisa dimatikan tanpa membuang key (tagihan lama tetap diproses). */
    public function isOffered(): bool
    {
        return $this->isActive() && (bool) config('services.mayar.checkout', true);
    }

    public function isSandbox(): bool
    {
        return (bool) config('services.mayar.sandbox', true);
    }

    /** @return array{id: string, transaction_id: string, link: string} */
    public function createPayment(Order $order, string $mobile, ?int $amount = null, ?string $description = null): array
    {
        $res = $this->request('post', '/payments/create', [
            'name' => $order->user->name ?: 'Pembeli',
            'email' => $order->user->email,
            'mobile' => $mobile,
            'amount' => $amount ?? DuitkuService::amountOf($order),
            'description' => mb_substr($description ?? "Ebook: {$order->book->title} ({$order->order_code})", 0, 255),
            'redirectUrl' => route('mayar.return', ['order' => $order->order_code]),
            'expiredAt' => now()->addDay()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'extraData' => ['orderCode' => $order->order_code],
        ]);

        $data = $res['data'] ?? [];
        if (empty($data['id']) || empty($data['transactionId']) || empty($data['link'])) {
            throw new RuntimeException('Mayar tidak mengembalikan link pembayaran.');
        }

        return [
            'id' => (string) $data['id'],
            'transaction_id' => (string) $data['transactionId'],
            'link' => (string) $data['link'],
        ];
    }

    /**
     * Tanya status langsung ke Mayar.
     *
     * @return array{status: 'paid'|'pending'|'failed', raw: array}
     */
    public function checkStatus(Order $order): array
    {
        if (! $order->mayar_transaction_id) {
            return ['status' => 'pending', 'raw' => []];
        }

        $res = $this->request('get', '/transactions/'.rawurlencode($order->mayar_transaction_id));
        $data = $res['data'] ?? [];

        // Satu tagihan bisa memuat beberapa order (keranjang): yang harus lunas adalah jumlahnya.
        $expected = max(
            DuitkuService::amountOf($order),
            (int) Order::where('mayar_transaction_id', $order->mayar_transaction_id)->sum('net_amount'),
        );

        $status = match (strtolower((string) ($data['status'] ?? ''))) {
            'paid' => (int) ($data['amount'] ?? 0) >= $expected ? 'paid' : 'failed',
            'expired' => 'failed',
            default => 'pending',
        };

        return ['status' => $status, 'raw' => $res];
    }

    private function request(string $method, string $path, array $payload = []): array
    {
        $base = $this->isSandbox() ? 'https://api.mayar.io/hl/v2' : 'https://api.mayar.id/hl/v2';
        $http = Http::timeout(20)->acceptJson()->withoutRedirecting()
            ->withToken((string) config('services.mayar.api_key'));

        $response = $method === 'get' ? $http->get($base.$path) : $http->asJson()->post($base.$path, $payload);

        if ($response->failed() || $response->redirect()) {
            Log::warning('[Mayar] HTTP '.$response->status(), ['path' => $path, 'body' => $response->body()]);
            throw new RuntimeException('Gagal menghubungi Mayar ('.$response->status().').');
        }

        return $response->json() ?? [];
    }
}
