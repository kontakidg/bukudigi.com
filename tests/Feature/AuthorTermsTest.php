<?php

namespace Tests\Feature;

use App\Mail\AuthorInvitedMail;
use App\Mail\AuthorVerifiedMail;
use App\Mail\NoticeMail;
use App\Models\Author;
use App\Models\AuthorAgreement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=AuthorTerms
 */
class AuthorTermsTest extends TestCase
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
        $this->withoutVite();
    }

    private function author(): Author
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Penulis', 'status' => 'verified']);
        $this->actingAs($author->user);

        return $author;
    }

    private function sign(array $overrides = [])
    {
        return $this->post(route('author.terms.accept'), $overrides + [
            'version' => Author::TERMS_VERSION, 'agree' => '1', 'responsible' => '1', 'signature' => "Siti Nur'aini, S.Pd.",
        ]);
    }

    public function test_semua_halaman_penulis_terkunci_sampai_tanda_tangan(): void
    {
        // Penulis lama yang hanya menyetujui versi sebelumnya juga terkunci
        $this->author()->update(['terms_accepted_at' => now()->subWeek(), 'terms_version' => '2026-12-29']);

        foreach (['author.dashboard', 'author.bank.edit', 'author.payout.index', 'author.pen-names.index', 'author.books.index', 'author.books.create'] as $page) {
            $this->get(route($page))->assertRedirect(route('author.terms'));
        }
        $this->post(route('author.books.store'))->assertRedirect(route('author.terms'));
        $this->post(route('author.payout.request'))->assertRedirect(route('author.terms'));

        $this->get(route('author.terms'))->assertOk()->assertSee('Halaman penulis terkunci')
            ->assertSee('bertanggung jawab sepenuhnya')->assertSee('80%')->assertSee('Cara upload buku');
        $this->get(route('library'))->assertOk();
    }

    public function test_centang_dan_tanda_tangan_wajib(): void
    {
        $author = $this->author();

        $this->sign(['agree' => null])->assertSessionHasErrors('agree');
        $this->sign(['responsible' => null])->assertSessionHasErrors('responsible');
        $this->sign(['version' => '2026-12-29'])->assertSessionHasErrors('version');
        foreach (['', 'ab', '12345', '...'] as $bad) {
            $this->sign(['signature' => $bad])->assertSessionHasErrors('signature');
        }

        $this->assertFalse($author->fresh()->hasAcceptedTerms());
        $this->assertSame(0, AuthorAgreement::count());
    }

    public function test_tanda_tangan_membuka_dashboard_dan_menyimpan_bukti(): void
    {
        Mail::fake();
        $author = $this->author();

        $this->sign()->assertRedirect(route('author.dashboard'));
        $this->sign(['signature' => 'Nama Lain']);

        $proof = AuthorAgreement::sole();
        $this->assertSame("Siti Nur'aini, S.Pd.", $proof->signature_name);
        $this->assertSame($author->user->email, $proof->email);
        $this->assertNotNull($proof->ip);
        $this->assertSame($proof->terms_hash, hash('sha256', $proof->terms_html));
        $this->assertStringContainsString('Tanggung Jawab Pribadi Penulis', $proof->terms_html);

        $this->get(route('author.dashboard'))->assertOk()->assertSee('Syarat dan Ketentuan Penulis')
            ->assertSee('Cara upload buku')->assertSee("Siti Nur'aini, S.Pd.");
        $this->get(route('author.terms'))->assertOk()->assertDontSee('Setuju dan Tanda Tangani');
        Mail::assertQueued(NoticeMail::class, 1);

        // Bukti tetap ada walau akunnya dihapus
        $author->user->delete();
        $this->assertNull(AuthorAgreement::sole()->author_id);
    }

    public function test_hanya_penulis_undangan_admin_yang_langsung_terverifikasi(): void
    {
        Mail::fake();
        $this->author()->update(['status' => 'pending', 'invited_at' => now()]);
        $this->sign();
        $this->assertSame('verified', auth()->user()->author->fresh()->status);
        Mail::assertQueued(AuthorVerifiedMail::class, 1);

        $this->author()->update(['status' => 'pending']);
        $this->sign();
        $this->assertSame('pending', auth()->user()->author->fresh()->status);

        $this->author()->update(['status' => 'suspended', 'invited_at' => now()]);
        $this->sign();
        $this->assertSame('suspended', auth()->user()->author->fresh()->status);
        Mail::assertQueued(AuthorVerifiedMail::class, 1);
    }

    public function test_isi_email_penulis_bisa_dirender(): void
    {
        $author = $this->author();
        $author->signTerms('Siti Aminah', '127.0.0.1', 'uji');

        $invite = (new AuthorInvitedMail($author))->render();
        $this->assertStringContainsString('80%', $invite);
        $this->assertStringContainsString(route('author.terms'), $invite);
        $this->assertStringContainsString('Siti Aminah', (new AuthorVerifiedMail($author))->render());
    }

    public function test_bukan_penulis_tidak_bisa_membuka_syarat_penulis(): void
    {
        $this->actingAs(User::factory()->create())->get(route('author.terms'))->assertRedirect(route('home'));
    }
}
