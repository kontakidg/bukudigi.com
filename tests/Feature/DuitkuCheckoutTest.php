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
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=Duitku
 */
class DuitkuCheckoutTest extends TestCase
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
            'services.duitku.merchant_code' => 'DTEST',
            'services.duitku.api_key' => 'kunci-uji',
            'services.duitku.sandbox' => true,
            'services.duitku.sandbox_fulfill' => false,
        ]);

        Mail::fake();
        Bus::fake();
        $this->withoutVite();
    }

    private function book(): Book
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);

        return Book::create([
            'author_id' => $author->id, 'title' => 'Buku Uji', 'slug' => 'buku-uji', 'description' => 'x',
            'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => 25000, 'status' => 'active',
        ]);
    }

    private function fakeDuitku(string $statusCode = '00'): void
    {
        Http::fake([
            '*getpaymentmethod' => Http::response(['paymentFee' => [['paymentMethod' => 'SP', 'paymentName' => 'QRIS', 'totalFee' => '0']]]),
            '*v2/inquiry' => Http::response(['paymentUrl' => 'https://sandbox.duitku.com/bayar/abc', 'reference' => 'R1']),
            '*transactionStatus' => Http::response(['statusCode' => $statusCode, 'amount' => '25000']),
        ]);
    }

    private function notify(Order $order, ?string $signature = null)
    {
        return $this->post('/api/duitku/callback', [
            'merchantCode' => 'DTEST', 'amount' => '25000', 'merchantOrderId' => $order->order_code,
            'resultCode' => '00', 'signature' => $signature ?? md5('DTEST25000'.$order->order_code.'kunci-uji'),
        ]);
    }

    private function checkout(): Order
    {
        $buyer = User::factory()->create();
        $book = $this->book();
        $this->actingAs($buyer)->get(route('checkout.start', $book))
            ->assertOk()->assertSee('Duitku')->assertSee('QRIS')->assertDontSee('Klaim Sekarang');

        return Order::firstOrFail();
    }

    public function test_checkout_lalu_diarahkan_ke_duitku(): void
    {
        $this->fakeDuitku();
        $order = $this->checkout();

        $this->post(route('duitku.pay', $order->order_code), ['method' => 'SP'])
            ->assertRedirect('https://sandbox.duitku.com/bayar/abc');
    }

    public function test_sandbox_tidak_menyerahkan_buku(): void
    {
        $this->fakeDuitku();
        $order = $this->checkout();

        $this->notify($order)->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('duitku-sandbox', $order->fresh()->payment_method);
    }

    public function test_pembayaran_lunas_menyerahkan_buku_sekali_saja(): void
    {
        config(['services.duitku.sandbox' => false]);
        $this->fakeDuitku();
        $order = $this->checkout();

        $this->notify($order)->assertOk();
        $this->notify($order)->assertOk();

        $this->assertNotSame('pending', $order->fresh()->status);
        $this->assertSame(1, $order->book->fresh()->sales_count);
    }

    public function test_callback_palsu_ditolak(): void
    {
        config(['services.duitku.sandbox' => false]);
        $this->fakeDuitku();
        $order = $this->checkout();

        $this->notify($order, 'salah')->assertStatus(400);
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_simulasi_bayar_gratis_tertutup_untuk_order_berbayar(): void
    {
        $this->fakeDuitku();
        $order = $this->checkout();

        $this->get(route('checkout.stub.pay', $order->order_code))->assertNotFound();
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_halaman_info_tampil_sebagai_toko_perorangan(): void
    {
        foreach (['info.syarat', 'info.privasi', 'info.faq', 'info.bantuan', 'info.tentang', 'kontak'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/royalti|affiliate|komisi|payout|PPh|Midtrans|jadi penulis/i', $html, $name);
        }
    }

    public function test_pendaftaran_penulis_tertutup(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('author.register.show'))->assertRedirect(route('home'));
    }
}
