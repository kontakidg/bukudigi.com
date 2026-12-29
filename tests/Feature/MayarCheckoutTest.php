<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=Mayar
 */
class MayarCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.payment_gateway' => 'paypal',
            'services.midtrans.mode' => 'stub',
            'services.paypal.client_id' => null,
            'services.duitku.merchant_code' => null,
            'services.mayar.api_key' => 'kunci-uji',
            'services.mayar.sandbox' => false,
            'services.mayar.sandbox_fulfill' => false,
            'services.mayar.webhook_token' => null,
        ]);

        Mail::fake();
        Bus::fake();
        $this->withoutVite();
    }

    private function fakeMayar(string $status = 'paid', int $amount = 25000): void
    {
        Http::fake([
            '*payments/create' => Http::response(['data' => ['id' => 'pay-1', 'transactionId' => 'trx-1', 'link' => 'https://contoh.myr.id/pl/abc']]),
            '*transactions/trx-1' => Http::response(['data' => ['status' => $status, 'amount' => $amount]]),
        ]);
    }

    private function checkout(): Order
    {
        $buyer = User::factory()->create(['phone' => null]);
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);
        $book = Book::create([
            'author_id' => $author->id, 'title' => 'Buku Uji', 'slug' => 'buku-uji', 'description' => 'x',
            'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => 25000, 'status' => 'active',
        ]);

        $this->actingAs($buyer)->get(route('checkout.start', $book))
            ->assertOk()->assertSee('Mayar')->assertSee('Nomor HP')->assertDontSee('Klaim Sekarang');

        return Order::firstOrFail();
    }

    private function pay(Order $order)
    {
        return $this->post(route('mayar.pay', $order->order_code), ['mobile' => '081234567890']);
    }

    private function notify(array $data)
    {
        return $this->post('/pembayaran/mayar/callback', ['event' => 'payment.received', 'data' => $data]);
    }

    public function test_diarahkan_ke_mayar_dan_tagihan_dipakai_ulang(): void
    {
        $this->fakeMayar();
        $order = $this->checkout();

        $this->pay($order)->assertRedirect('https://contoh.myr.id/pl/abc');
        $this->pay($order)->assertRedirect('https://contoh.myr.id/pl/abc');

        $this->assertSame('trx-1', $order->fresh()->mayar_transaction_id);
        Http::assertSentCount(1);
    }

    public function test_webhook_lunas_menyerahkan_buku_sekali_saja(): void
    {
        $this->fakeMayar();
        $order = $this->checkout();
        $this->pay($order);

        $this->notify(['id' => 'trx-1'])->assertOk();
        $this->notify(['id' => 'trx-1'])->assertOk();

        $this->assertNotSame('pending', $order->fresh()->status);
        $this->assertSame(1, $order->book->fresh()->sales_count);
    }

    public function test_webhook_tanpa_id_dikenal_dicocokkan_lewat_email_dan_nominal(): void
    {
        $this->fakeMayar();
        $order = $this->checkout();
        $this->pay($order);

        $this->notify(['id' => 'id-webhook', 'customerEmail' => $order->user->email, 'amount' => 25000])->assertOk();

        $this->assertNotSame('pending', $order->fresh()->status);
    }

    public function test_webhook_palsu_tidak_menyerahkan_buku(): void
    {
        $this->fakeMayar('unpaid');
        $order = $this->checkout();
        $this->pay($order);

        $this->notify(['id' => 'trx-1', 'status' => 'paid'])->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_webhook_wajib_membawa_token_yang_benar(): void
    {
        config(['services.mayar.webhook_token' => 'token-uji']);
        $this->fakeMayar();
        $order = $this->checkout();
        $this->pay($order);

        $this->notify(['id' => 'trx-1'])->assertStatus(401);
        $this->withHeader('X-Callback-Token', 'salah')->notify(['id' => 'trx-1'])->assertStatus(401);
        $this->assertSame('pending', $order->fresh()->status);

        $this->withHeader('X-Callback-Token', 'token-uji')->notify(['id' => 'trx-1'])->assertOk();
        $this->assertNotSame('pending', $order->fresh()->status);
    }

    public function test_nominal_kurang_tidak_menyerahkan_buku(): void
    {
        $this->fakeMayar('paid', 1000);
        $order = $this->checkout();
        $this->pay($order);

        $this->notify(['id' => 'trx-1'])->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_sandbox_tidak_menyerahkan_buku(): void
    {
        config(['services.mayar.sandbox' => true]);
        $this->fakeMayar();
        $order = $this->checkout();
        $this->pay($order);

        $this->get(route('mayar.return', ['order' => $order->order_code]))->assertRedirect(route('library'));

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('mayar-sandbox', $order->fresh()->payment_method);
    }
}
