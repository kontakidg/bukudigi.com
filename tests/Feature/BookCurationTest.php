<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Services\BookCuration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookCurationTest extends TestCase
{
    use RefreshDatabase;

    private function book(): Book
    {
        return (new Book)->forceFill(['title' => 'Buku Uji', 'description' => 'Pendek', 'pdf_master_path' => 'books/uji.pdf']);
    }

    public function test_repeated_calls_for_one_book_are_calculated_once(): void
    {
        Storage::fake('private')->put('books/uji.pdf', 'pdf');
        $book = $this->book();
        $first = BookCuration::evaluate($book);

        DB::enableQueryLog();
        $this->assertSame($first, BookCuration::evaluate($book));
        $this->assertCount(0, DB::getQueryLog());

        // Atribut berubah: skor dihitung ulang
        $book->description = str_repeat('Isi lengkap. ', 30);
        $this->assertSame($first['score'] + 20, BookCuration::evaluate($book)['score']);
    }

    public function test_missing_pdf_is_not_remembered_but_found_pdf_is(): void
    {
        $disk = Storage::fake('private');
        $this->assertContains('File PDF tidak ditemukan (−25)', BookCuration::evaluate($this->book())['issues']);

        $disk->put('books/uji.pdf', 'pdf');
        $this->assertNotContains('File PDF tidak ditemukan (−25)', BookCuration::evaluate($this->book())['issues']);

        // Cek berikutnya tidak lagi menyentuh storage
        $disk->delete('books/uji.pdf');
        $this->assertNotContains('File PDF tidak ditemukan (−25)', BookCuration::evaluate($this->book())['issues']);
    }
}
