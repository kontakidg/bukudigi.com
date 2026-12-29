<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_penulis_lama_diminta_setuju_sebelum_mengirim_buku(): void
    {
        $this->author();

        $this->get(route('author.dashboard'))->assertOk()->assertSee('perlu persetujuanmu');
        $this->get(route('author.books.create'))->assertRedirect(route('author.terms'));
        $this->post(route('author.books.store'))->assertRedirect(route('author.terms'));
        $this->get(route('author.terms'))->assertOk()->assertSee('bertanggung jawab sepenuhnya');
    }

    public function test_persetujuan_dicatat_dan_membuka_akses(): void
    {
        $author = $this->author();

        $this->post(route('author.terms.accept'))->assertSessionHasErrors('agree');
        $this->assertNull($author->fresh()->terms_accepted_at);

        $this->post(route('author.terms.accept'), ['agree' => '1'])->assertRedirect(route('author.dashboard'));

        $this->assertTrue($author->fresh()->hasAcceptedTerms());
        $this->assertNotNull($author->fresh()->terms_accepted_ip);
        $this->get(route('author.dashboard'))->assertDontSee('perlu persetujuanmu');
        $this->assertNotSame(route('author.terms'), $this->get(route('author.books.create'))->headers->get('Location'));
    }

    public function test_bukan_penulis_tidak_bisa_membuka_syarat_penulis(): void
    {
        $this->actingAs(User::factory()->create())->get(route('author.terms'))->assertRedirect(route('home'));
    }
}
