<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReaderAppTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji.");
        }
    }

    private function order(User $user, array $extra = [], ?Book $book = null): Order
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);
        $slug = Str::lower(Str::random(10));
        $book ??= Book::create(['author_id' => $author->id, 'title' => "Buku $slug", 'slug' => $slug, 'description' => 'x',
            'cover_path' => 'c.jpg', 'pdf_master_path' => 'b.pdf', 'price' => 25000, 'status' => 'active']);

        return Order::create($extra + ['user_id' => $user->id, 'book_id' => $book->id, 'author_id' => $book->author_id,
            'gross_amount' => 25000, 'commission' => 0, 'author_earning' => 0, 'status' => 'ready', 'paid_at' => now(),
            'watermarked_pdf_path' => "watermarked/$slug.pdf", 'download_expires_at' => now()->addDays(30)]);
    }

    private function token(User $user): array
    {
        $r = $this->postJson('/api/reader/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        return ['Authorization' => 'Bearer '.$r->json('token')];
    }

    public function test_cangkang_publik_tanpa_data_dan_melarang_skrip_sisipan(): void
    {
        $user = User::factory()->create(['name' => 'Nama Rahasia']);
        $r = $this->actingAs($user)->get('/app')->assertOk()->assertDontSee('Nama Rahasia');
        $csp = $r->headers->get('Content-Security-Policy');
        $script = Str::betweenFirst($csp, 'script-src', ';');
        $this->assertStringNotContainsString("'unsafe-", $script); // 'wasm-unsafe-eval' (mesin narator) boleh, eval dan skrip sisipan tidak
        preg_match('#<script type="importmap">(.*?)</script>#s', $r->getContent(), $m);
        $this->assertStringContainsString(base64_encode(hash('sha256', $m[1], true)), $script);
    }

    public function test_tawaran_toko_publik_dan_hanya_buku_aktif(): void
    {
        $user = User::factory()->create();
        $aktif = $this->order($user)->book;
        $draf = $this->order($user)->book;
        $draf->update(['status' => 'draft']);
        foreach (['/app/api/tawaran', '/api/reader/tawaran'] as $url) {
            $this->getJson($url)->assertOk()->assertJsonCount(1, 'books')
                ->assertJsonPath('books.0.slug', $aktif->slug)->assertJsonPath('books.0.price', 'Rp 25.000')
                ->assertJsonMissingPath('books.0.pdf_master_path');
        }
    }

    public function test_halaman_pasang_memakai_manifest_aplikasi(): void
    {
        $this->get('/aplikasi')->assertOk()->assertSee('href="/app.webmanifest"', false)->assertSee('Tambah ke Layar Utama');
        $this->get('/')->assertOk()->assertSee(route('aplikasi'), false)->assertDontSee('/app.webmanifest', false);
    }

    public function test_tombol_unduh_apk_hanya_muncul_kalau_berkasnya_ada(): void
    {
        config(['reader.apk' => sys_get_temp_dir().'/bd-tidak-ada.apk']);
        $this->get('/aplikasi')->assertOk()->assertDontSee('Unduh APK');
        $this->get('/aplikasi/unduh')->assertNotFound();

        config(['reader.apk' => $f = tempnam(sys_get_temp_dir(), 'bdapk')]);
        $this->get('/aplikasi')->assertOk()->assertSee('Unduh APK');
        $this->get('/aplikasi/unduh')->assertOk()->assertDownload('bukudigi.apk')->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        unlink($f);
    }

    public function test_api_menolak_tamu_dan_token_palsu(): void
    {
        $this->getJson('/app/api/library')->assertUnauthorized();
        $this->getJson('/api/reader/library')->assertUnauthorized();
        $this->getJson('/api/reader/library', ['Authorization' => 'Bearer palsu'])->assertUnauthorized();
        $user = User::factory()->create();
        $this->postJson('/api/reader/login', ['email' => $user->email, 'password' => 'salah'])->assertUnprocessable();
    }

    public function test_hanya_pemilik_yang_bisa_mengambil_file_dan_kuota_tidak_berkurang(): void
    {
        Storage::fake('private');
        [$a, $b] = User::factory()->count(2)->create();
        $order = $this->order($a);
        Storage::disk('private')->put($order->watermarked_pdf_path, '%PDF-uji');

        $r = $this->get("/api/reader/file/{$order->order_code}/pdf", $this->token($a))->assertOk();
        $this->assertSame('%PDF-uji', $r->streamedContent());
        $this->assertSame(0, $order->fresh()->download_count);
        $this->assertDatabaseHas('download_logs', ['order_id' => $order->id]);

        $this->app['auth']->forgetGuards();
        $this->getJson("/api/reader/file/{$order->order_code}/pdf", $this->token($b))->assertNotFound();
        $this->getJson("/api/reader/file/{$order->order_code}/epub", $this->token($a))->assertNotFound();
    }

    public function test_buku_lama_tetap_terbuka_di_aplikasi_tapi_tidak_lewat_unduhan_situs(): void
    {
        $user = User::factory()->create();
        Storage::fake('private');
        $lama = $this->order($user, ['download_expires_at' => now()->subYear(), 'download_count' => 10]);
        Storage::disk('private')->put($lama->watermarked_pdf_path, '%PDF-uji');
        $h = $this->token($user);

        $this->getJson('/api/reader/library', $h)->assertJsonPath('books.0.can_fetch', true)->assertJsonPath('books.0.fetch_until', null);
        $this->get("/api/reader/file/{$lama->order_code}/pdf", $h)->assertOk();
        $this->actingAs($user)->get(route('download.show', $lama->order_code))->assertForbidden();
        $this->get('/library')->assertOk()->assertSee('/app#/buku/'.$lama->book_id, false)->assertDontSee('Link expired');
    }

    public function test_masa_unduh_habis_dan_refund(): void
    {
        config(['reader.lifetime_access' => false]);
        $user = User::factory()->create();
        $habis = $this->order($user, ['download_expires_at' => now()->subDay()]);
        $refund = $this->order($user, ['status' => 'refunded']);
        $h = $this->token($user);

        $this->getJson("/api/reader/file/{$habis->order_code}/pdf", $h)->assertForbidden();
        $this->getJson("/api/reader/file/{$refund->order_code}/pdf", $h)->assertForbidden();
        $this->getJson('/api/reader/library', $h)->assertJsonCount(1, 'books')->assertJsonPath('books.0.can_fetch', false);

        config(['reader.lifetime_access' => true]);
        $this->getJson('/api/reader/library', $h)->assertJsonPath('books.0.can_fetch', true);
        $this->getJson("/api/reader/file/{$refund->order_code}/pdf", $h)->assertForbidden();
    }

    public function test_buku_dibeli_dua_kali_memakai_order_yang_masih_bisa_diunduh(): void
    {
        config(['reader.lifetime_access' => false]);
        $user = User::factory()->create();
        $aktif = $this->order($user);
        $this->order($user, ['download_expires_at' => now()->subDay()], $aktif->book);

        $this->getJson('/api/reader/library', $this->token($user))->assertJsonCount(1, 'books')->assertJsonPath('books.0.order', $aktif->order_code);
    }

    public function test_sinkronisasi_yang_terbaru_menang_dan_tidak_bocor_antar_pengguna(): void
    {
        [$a, $b] = User::factory()->count(2)->create();
        $book = $this->order($a)->book_id;
        $asing = $this->order($b)->book_id;
        $h = $this->token($a);
        $now = now()->getTimestampMs();
        $d1 = (string) Str::uuid();
        $mark = ['uuid' => (string) Str::uuid(), 'book_id' => $book, 'kind' => 'highlight', 'locator' => ['m' => 'epub', 's' => 1, 'a' => 5, 'b' => 9], 'excerpt' => 'halo', 'note' => 'catatan', 'color' => 'kuning', 'deleted' => false, 'at' => $now];
        $state = fn ($id, $p, $at) => ['book_id' => $id, 'locator' => ['m' => 'epub', 's' => $p, 'c' => 0], 'percent' => $p, 'finished' => false, 'at' => $at];

        $this->postJson('/api/reader/sync', ['device' => $d1, 'states' => [$state($book, 40, $now), $state($asing, 10, $now)], 'marks' => [$mark], 'days' => [['day' => now()->toDateString(), 'seconds' => 120]]], $h)
            ->assertOk()->assertJsonCount(1, 'states')->assertJsonPath('states.0.percent', 40);

        // Kiriman lama dari HP lain tidak menimpa; menit baca dikirim ulang tidak berlipat.
        $r = $this->postJson('/api/reader/sync', ['device' => (string) Str::uuid(), 'states' => [$state($book, 5, $now - 1000)], 'marks' => [['deleted' => true, 'at' => $now + 1] + $mark], 'days' => []], $h)->assertOk();
        $r->assertJsonPath('states.0.percent', 40)->assertJsonPath('marks.0.deleted', true)->assertJsonPath('marks.0.excerpt', null);
        $this->assertSame(120, $r->json('other_days.'.now()->toDateString()));
        $this->postJson('/api/reader/sync', ['device' => $d1, 'days' => [['day' => now()->toDateString(), 'seconds' => 120]]], $h)->assertOk();
        $this->assertDatabaseHas('reading_days', ['user_id' => $a->id, 'seconds' => 120]);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/reader/sync', ['device' => $d1], $this->token($b))->assertJsonCount(0, 'states')->assertJsonCount(0, 'marks');
    }

    public function test_login_google_lewat_browser_butuh_verifier_dan_sekali_pakai(): void
    {
        $user = User::factory()->create();
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $ambil = function () use ($user, $challenge) {
            $this->actingAs($user)->get("/app/masuk/google?challenge=$challenge")->assertRedirect(route('app.native.confirm'));
            $this->get('/app/masuk/selesai')->assertOk()->assertDontSee('bukudigi://');
            preg_match('/login\?code=(\w{64})/', $this->post('/app/masuk/selesai')->assertOk()->getContent(), $m);

            return $m[1];
        };

        $this->postJson('/api/reader/exchange', ['code' => $ambil(), 'verifier' => Str::random(64)])->assertUnprocessable();
        $code = $ambil();
        $this->postJson('/api/reader/exchange', compact('code', 'verifier'))->assertOk()->assertJsonPath('user.id', $user->id);
        $this->postJson('/api/reader/exchange', compact('code', 'verifier'))->assertUnprocessable();
    }

    public function test_keluar_mematikan_token(): void
    {
        $user = User::factory()->create();
        $h = $this->token($user);
        $this->postJson('/api/reader/logout', [], $h)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/reader/library', $h)->assertUnauthorized();
    }

    public function test_isolasi_halaman_hanya_kalau_dinyalakan(): void
    {
        config(['reader.isolated' => false]);
        $this->get('/app')->assertOk()->assertHeaderMissing('Cross-Origin-Embedder-Policy');
        config(['reader.isolated' => true]);
        $this->get('/app')->assertHeader('Cross-Origin-Embedder-Policy', 'credentialless')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    }

    public function test_berkas_suara_narator_lengkap_dan_berlisensi(): void
    {
        $dir = public_path('reader-app/suara/');
        $this->assertSame(['durasi.onnx', 'huruf.json', 'ort.wasm', 'pria.bin', 'teks.onnx', 'vektor.onnx', 'vokoder2.onnx', 'wanita.bin'], array_keys(json_decode(file_get_contents($dir.'daftar2.json'), true)));
        $this->assertStringContainsString('Attachment A', file_get_contents($dir.'LISENSI.txt'));
        $this->get('/info/syarat')->assertSee('/reader-app/suara/LISENSI.txt', false);
    }
}
