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
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=Cart
 */
class CartTest extends TestCase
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
            'services.paypal.client_id' => null,
            'services.duitku.merchant_code' => null,
            'services.mayar.checkout' => true,
            'services.mayar.api_key' => 'kunci-uji',
            'services.mayar.sandbox' => false,
            'services.mayar.webhook_token' => null,
        ]);

        Mail::fake();
        Bus::fake();
        $this->withoutVite();
    }

    private function book(string $slug, int $price): Book
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);

        return Book::create([
            'author_id' => $author->id, 'title' => "Buku $slug", 'slug' => $slug, 'description' => 'x',
            'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => $price, 'status' => 'active',
        ]);
    }

    private function fakeMayar(int $paidAmount): void
    {
        Http::fake([
            '*payments/create' => Http::response(['data' => ['id' => 'pay-1', 'transactionId' => 'trx-1', 'link' => 'https://contoh.myr.id/pl/abc']]),
            '*transactions/trx-1' => Http::response(['data' => ['status' => 'paid', 'amount' => $paidAmount]]),
        ]);
    }

    /** @return array{User, Book, Book} */
    private function filledCart(): array
    {
        $buyer = User::factory()->create(['phone' => '081234567890']);
        [$a, $b] = [$this->book('satu', 25000), $this->book('dua', 40000)];

        $this->actingAs($buyer);
        $this->post(route('cart.add', $a))->assertRedirect(route('cart.index'));
        $this->post(route('cart.add', $b));
        $this->post(route('cart.add', $b));
        $this->get(route('cart.index'))->assertOk()->assertSee('Total 2 buku')->assertSee('65.000');

        return [$buyer, $a, $b];
    }

    public function test_bayar_keranjang_sekali_menyerahkan_semua_buku(): void
    {
        $this->fakeMayar(65000);
        [, $a, $b] = $this->filledCart();

        $this->post(route('cart.pay'))->assertRedirect('https://contoh.myr.id/pl/abc');
        $this->post(route('cart.pay'))->assertRedirect('https://contoh.myr.id/pl/abc');

        $this->assertSame(2, Order::where('mayar_transaction_id', 'trx-1')->count());
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['amount'] === 65000);

        $this->post('/pembayaran/mayar/callback', ['data' => ['id' => 'trx-1']])->assertOk();
        $this->post('/pembayaran/mayar/callback', ['data' => ['id' => 'trx-1']])->assertOk();

        $this->assertSame(0, Order::where('status', 'pending')->count());
        $this->assertSame(1, $a->fresh()->sales_count);
        $this->assertSame(1, $b->fresh()->sales_count);
        $this->get(route('cart.index'))->assertSee('Keranjang masih kosong');
    }

    public function test_webhook_tanpa_id_dicocokkan_lewat_total_keranjang(): void
    {
        $this->fakeMayar(65000);
        [$buyer] = $this->filledCart();
        $this->post(route('cart.pay'));

        $this->post('/pembayaran/mayar/callback', ['data' => ['id' => 'lain', 'customerEmail' => $buyer->email, 'amount' => 65000]])->assertOk();

        $this->assertSame(0, Order::where('status', 'pending')->count());
    }

    public function test_bayar_kurang_dari_total_tidak_menyerahkan_apa_pun(): void
    {
        $this->fakeMayar(40000);
        $this->filledCart();
        $this->post(route('cart.pay'));

        $this->post('/pembayaran/mayar/callback', ['data' => ['id' => 'trx-1']])->assertOk();

        $this->assertSame(2, Order::where('status', 'pending')->count());
    }

    private function duitkuOn(int $paid): void
    {
        config([
            'services.duitku.merchant_code' => 'DTEST', 'services.duitku.api_key' => 'kunci-uji',
            'services.duitku.sandbox' => false, 'services.mayar.checkout' => false,
        ]);
        Http::fake([
            '*getpaymentmethod' => Http::response(['paymentFee' => [['paymentMethod' => 'SP', 'paymentName' => 'QRIS', 'totalFee' => '0']]]),
            '*v2/inquiry' => Http::response(['paymentUrl' => 'https://passport.duitku.com/bayar/abc']),
            '*transactionStatus' => Http::response(['statusCode' => '00', 'amount' => (string) $paid]),
        ]);
    }

    private function duitkuNotify(Order $first, int $amount)
    {
        return $this->post('/api/duitku/callback', [
            'merchantCode' => 'DTEST', 'amount' => (string) $amount, 'merchantOrderId' => $first->order_code,
            'signature' => md5('DTEST'.$amount.$first->order_code.'kunci-uji'),
        ]);
    }

    public function test_keranjang_via_duitku_satu_tagihan_satu_email(): void
    {
        $this->duitkuOn(65000);
        $this->filledCart();
        $this->get(route('cart.index'))->assertSee('Duitku (QRIS', false)->assertDontSee('via Mayar');

        $this->post(route('cart.pay'), ['method' => 'SP'])->assertRedirect('https://passport.duitku.com/bayar/abc');
        $this->post(route('cart.pay'), ['method' => 'SP'])->assertRedirect('https://passport.duitku.com/bayar/abc');

        $first = Order::orderBy('id')->firstOrFail();
        $this->assertSame(2, Order::where('payment_group', $first->order_code)->count());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'inquiry') && $r['paymentAmount'] === 65000 && count($r['itemDetails']) === 2);
        $this->assertCount(1, Http::recorded(fn ($r) => str_contains($r->url(), 'inquiry')));

        $this->duitkuNotify($first, 65000)->assertOk();
        $this->duitkuNotify($first, 65000)->assertOk();

        $this->assertSame(0, Order::where('status', 'pending')->count());
        Mail::assertQueued(\App\Mail\OrderPaidMail::class, 1);

        $html = (new \App\Mail\OrderPaidMail($first->fresh()))->render();
        $this->assertStringContainsString('Buku satu', $html);
        $this->assertStringContainsString('Buku dua', $html);
        $this->assertStringContainsString('65.000', $html);

        // Checkout satuan: tanpa PayPal, dan tidak jatuh ke pesan gagal.
        $lain = $this->book('tiga', 25000);
        $this->get(route('checkout.start', $lain->slug))
            ->assertSee('Duitku')->assertDontSee('PayPal')->assertDontSee('Gagal generate');
    }

    public function test_duitku_keranjang_kurang_bayar_ditolak(): void
    {
        $this->duitkuOn(25000);
        $this->filledCart();
        $this->post(route('cart.pay'), ['method' => 'SP']);

        $this->duitkuNotify(Order::orderBy('id')->firstOrFail(), 25000)->assertOk();

        $this->assertSame(2, Order::where('status', 'pending')->count());
    }

    public function test_hapus_dari_keranjang(): void
    {
        [, $a] = $this->filledCart();

        $this->delete(route('cart.remove', $a))->assertRedirect(route('cart.index'));

        $this->get(route('cart.index'))->assertSee('Total 1 buku')->assertDontSee('Buku satu');
    }

    public function test_halaman_buku_punya_tombol_keranjang(): void
    {
        $this->actingAs(User::factory()->create());
        // Dibagikan saat aplikasi boot (dari .env), jadi disetel ulang seperti di produksi.
        \Illuminate\Support\Facades\View::share('isPromoMode', false);

        $this->get(route('books.show', $this->book('satu', 25000)))->assertOk()->assertSee('Tambah ke Keranjang');
    }
}
