<?php

namespace Tests\Feature;

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalankan hanya ke database uji, mis. DB_DATABASE=bukudigi_test php artisan test --filter=BookFilter
 */
class BookFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $db = (string) config('database.connections.'.config('database.default').'.database');
        if ($db !== ':memory:' && ! str_ends_with($db, '_test')) {
            $this->markTestSkipped("Database [$db] bukan database uji; dilewati supaya data tidak terhapus.");
        }
    }

    public function test_filter_halaman_semua_buku(): void
    {
        $author = Author::create(['user_id' => User::factory()->create()->id, 'display_name' => 'Sari Penulis', 'status' => 'verified']);
        $resep = Category::create(['name' => 'Uji Resep', 'slug' => 'uji-resep', 'is_active' => true]);
        $kue = Category::create(['name' => 'Uji Kue', 'slug' => 'uji-kue', 'parent_id' => $resep->id, 'is_active' => true]);
        $bisnis = Category::create(['name' => 'Uji Bisnis', 'slug' => 'uji-bisnis', 'is_active' => true]);

        $book = fn (string $title, int $price, Category $category, array $extra = []) => Book::create($extra + [
            'author_id' => $author->id, 'category_id' => $category->id, 'title' => $title, 'description' => 'x',
            'price' => $price, 'cover_path' => 'c.jpg', 'pdf_master_path' => '', 'status' => 'active', 'approved_at' => now(),
        ]);
        $book('Kue Cokelat', 15000, $kue, ['epub_master_path' => 'a.epub']);
        $book('Warung Laris', 25000, $bisnis);
        $book('Modal 100% Aman', 60000, $bisnis);
        $book('Masih Draf', 15000, $bisnis, ['status' => 'draft']);

        $titles = fn (array $query) => $this->get(route('books.index', $query))->assertOk()
            ->viewData('books')->pluck('title')->sort()->values()->all();

        $this->assertSame(['Kue Cokelat'], $titles(['q' => 'cokelat']));
        $this->assertCount(3, $titles(['q' => 'sari']));
        $this->assertSame(['Modal 100% Aman'], $titles(['q' => '%']));
        $this->assertSame(['Kue Cokelat'], $titles(['kategori' => 'uji-resep']));
        $this->assertSame(['Kue Cokelat'], $titles(['harga' => 'lt20']));
        $this->assertSame(['Warung Laris'], $titles(['harga' => '20-50']));
        $this->assertSame(['Modal 100% Aman'], $titles(['harga' => 'gt50']));
        $this->assertSame(['Kue Cokelat'], $titles(['format' => 'epub']));
        $this->assertSame([], $titles(['q' => 'cokelat', 'kategori' => 'uji-bisnis']));
        $this->assertCount(3, $titles(['q' => ['x'], 'harga' => 'ngawur', 'sort' => 'ngawur']));
    }
}
