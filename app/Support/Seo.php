<?php

namespace App\Support;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Support\Str;

/**
 * Judul, deskripsi, dan keyword halaman publik untuk mesin pencari.
 */
class Seo
{
    public const SITE = 'bukudigi.com';

    /** Batas aman supaya judul tidak terpotong di hasil Google. */
    private const TITLE_MAX = 65;

    private const DESC_MAX = 158;

    /** slug kategori => [judul, deskripsi, keyword] */
    private const CATEGORIES = [
        'bisnis-investasi' => ['Ebook Bisnis & Investasi', 'Ebook bisnis dan investasi untuk pemula: memulai usaha, jualan online, mengembangkan UMKM, sampai mengelola modal.', 'ebook bisnis, buku bisnis pdf, buku investasi pemula, ebook umkm, buku usaha kecil'],
        'edukasi-akademik' => ['Ebook Edukasi & Akademik', 'Ebook edukasi dan akademik berbahasa Indonesia untuk pelajar, mahasiswa, guru, dan siapa pun yang ingin terus belajar.', 'ebook edukasi, buku pelajaran pdf, buku kuliah pdf, ebook pendidikan'],
        'tutorial-skill' => ['Ebook Tutorial & Skill', 'Ebook tutorial langkah demi langkah untuk menambah skill baru: keterampilan digital, desain, menulis, hingga berjualan online.', 'ebook tutorial, buku panduan pdf, belajar skill digital, ebook panduan pemula'],
        'fiksi-sastra' => ['Ebook Novel, Fiksi & Sastra', 'Ebook novel, cerita fiksi, dan sastra pilihan: petualangan, misteri, romansa, sampai kisah yang terinspirasi karya klasik dunia.', 'ebook novel, novel pdf, novel epub, buku fiksi, buku sastra, baca novel online'],
        'resep-kuliner' => ['Ebook Resep Masakan & Kuliner', 'Ebook resep masakan dan kuliner yang bisa dipraktikkan di dapur rumah, lengkap dengan panduan untuk pemula.', 'ebook resep masakan, buku resep pdf, resep masakan indonesia, ebook kuliner'],
        'kesehatan' => ['Ebook Kesehatan & Diet', 'Ebook kesehatan tentang pola makan, diet, dan kebiasaan hidup sehat dalam bahasa yang mudah dipahami.', 'ebook kesehatan, buku diet pdf, ebook diet sehat, buku pola hidup sehat'],
        'religi' => ['Ebook Religi', 'Ebook religi untuk menambah wawasan keagamaan dan menemani ibadah sehari-hari.', 'ebook religi, buku agama pdf, buku islami'],
        'self-help' => ['Ebook Self-Help & Pengembangan Diri', 'Ebook self-help dan pengembangan diri: mengatasi overthinking, mengelola waktu, membangun kebiasaan, dan hidup lebih tenang.', 'ebook self help, buku pengembangan diri pdf, buku motivasi, buku overthinking, buku kebiasaan'],
        'anak' => ['Ebook Cerita & Buku Anak', 'Ebook anak berisi cerita dan pengetahuan dengan pesan moral, cocok dibaca bersama orang tua.', 'ebook anak, buku cerita anak pdf, dongeng anak'],
        'hiburan' => ['Ebook Hiburan & Humor', 'Ebook hiburan, humor, dan bacaan ringan untuk menemani waktu santai.', 'ebook hiburan, buku humor pdf, buku lucu, bacaan ringan'],
        'sejarah' => ['Ebook Sejarah', 'Ebook sejarah Indonesia dan dunia: tokoh, peradaban, perdagangan, dan politik dari masa ke masa.', 'ebook sejarah, buku sejarah pdf, sejarah indonesia, sejarah dunia'],
        'parenting' => ['Ebook Parenting', 'Ebook parenting untuk orang tua: pengasuhan, tumbuh kembang, dan komunikasi dengan anak.', 'ebook parenting, buku parenting pdf, buku pengasuhan anak'],
        'teknologi-it' => ['Ebook Teknologi, IT & Pemrograman', 'Ebook teknologi dan IT berbahasa Indonesia: belajar pemrograman, membuat website, dan memanfaatkan AI dari nol.', 'ebook pemrograman, buku coding pdf, belajar python, ebook teknologi, buku it'],
        'seni-desain' => ['Ebook Seni & Desain', 'Ebook seni dan desain untuk pemula, dari dasar desain grafis sampai praktik dengan aplikasi populer.', 'ebook desain grafis, buku desain pdf, belajar canva, buku seni'],
        'olahraga-fitness' => ['Ebook Olahraga & Fitness', 'Ebook olahraga dan fitness: panduan latihan dan kebugaran untuk pemula.', 'ebook olahraga, buku fitness pdf, panduan latihan'],
        'travel-wisata' => ['Ebook Travel & Wisata', 'Ebook travel dan wisata: panduan perjalanan, persiapan, dan tips liburan.', 'ebook travel, panduan wisata pdf, buku traveling'],
        'keuangan-pribadi' => ['Ebook Keuangan Pribadi', 'Ebook keuangan pribadi: mengatur gaji, keluar dari utang, menambah penghasilan, dan menuju kebebasan finansial.', 'ebook keuangan pribadi, buku mengatur keuangan pdf, buku kebebasan finansial'],
        'marketing-media-sosial' => ['Ebook Marketing & Media Sosial', 'Ebook marketing dan media sosial: affiliate, promosi, dan strategi konten yang bisa langsung dipraktikkan.', 'ebook digital marketing, buku marketing pdf, belajar affiliate, ebook media sosial'],
        'penulisan-jurnalistik' => ['Ebook Penulisan & Jurnalistik', 'Ebook penulisan dan jurnalistik untuk mengasah kemampuan menulis, dari ide sampai naskah selesai.', 'ebook menulis, buku jurnalistik pdf, belajar menulis'],
        'non-fiksi-sains' => ['Ebook Non-fiksi & Sains', 'Ebook non-fiksi dan sains populer yang menjelaskan dunia di sekitar kita dengan bahasa sederhana.', 'ebook sains, buku non fiksi pdf, buku sains populer'],
    ];

    /** Pilih kandidat judul pertama yang muat; kalau tidak ada, pakai kandidat terakhir. */
    public static function fit(string ...$candidates): string
    {
        foreach ($candidates as $c) {
            if (mb_strlen($c) <= self::TITLE_MAX) {
                return $c;
            }
        }

        return end($candidates);
    }

    /** Judul halaman biasa: nama situs hanya ditambahkan kalau muat. */
    public static function title(string $title): string
    {
        return self::fit($title.' | '.self::SITE, $title);
    }

    public static function formats(Book $book): string
    {
        return $book->epub_master_path ? 'PDF & EPUB' : 'PDF';
    }

    public static function bookTitle(Book $book): string
    {
        $t = trim($book->title);
        $format = self::formats($book);
        $author = $book->displayAuthor();

        return self::fit(
            "$t — Ebook $format oleh $author | ".self::SITE,
            "$t — Ebook $format | ".self::SITE,
            "$t — Ebook $format",
            "Ebook $t",
        );
    }

    /** Kalimat pembuka deskripsi buku (tanpa sisa markdown/judul berulang) + format dan harga. */
    public static function bookDescription(Book $book, bool $withPrice = true): string
    {
        $suffix = ' Ebook '.self::formats($book).($withPrice ? ', '.$book->formattedPrice() : '').'.';
        $text = self::plain($book->description);

        // Banyak deskripsi diawali judul bukunya sendiri; judul sudah tampil di <title>.
        // Hanya dibuang kalau sesudahnya kalimat baru, bukan "Judul adalah ...".
        $pattern = '/^["“]?'.preg_quote(trim($book->title), '/').'["”]?[\s:.\-–—]+(?=\p{Lu})/iu';
        $rest = preg_replace($pattern, '', $text, 1) ?? $text;
        if (mb_strlen($rest) >= 40 && preg_match('/^\p{Lu}/u', $rest)) {
            $text = $rest;
        }

        $lead = self::cut($text !== '' ? $text : $book->title.' oleh '.$book->displayAuthor(), self::DESC_MAX - mb_strlen($suffix) - 1);

        return $lead.(preg_match('/[.!?…]["”]?$/u', $lead) ? '' : '.').$suffix;
    }

    public static function bookKeywords(Book $book): string
    {
        $main = trim(preg_split('/[:—]/u', $book->title)[0]);

        return self::keywords([
            $main, 'ebook '.$main, $main.' pdf', $book->epub_master_path ? $main.' epub' : null,
            $book->displayAuthor(), ...$book->tags->pluck('name')->all(),
            $book->category ? 'ebook '.$book->category->name : null,
        ]);
    }

    /** Bahasa buku untuk schema.org: sebagian kecil katalog berbahasa Inggris. */
    public static function bookLanguage(Book $book): string
    {
        $text = ' '.mb_strtolower(self::plain($book->description)).' ';
        $en = preg_match_all('/\b(the|and|of|with|your|is)\b/', $text);
        $id = preg_match_all('/\b(yang|dan|untuk|dengan|ini|di)\b/', $text);

        return $en > $id ? 'en' : 'id';
    }

    public static function categoryHeading(Category $category): string
    {
        return self::CATEGORIES[$category->slug][0] ?? 'Ebook '.Str::ucfirst($category->name);
    }

    /** Deskripsi dari admin dipakai, kecuali masih teks bawaan seeder. */
    public static function categoryDescription(Category $category): string
    {
        $own = trim((string) $category->description);
        if ($own !== '' && ! str_starts_with($own, 'Kategori ebook ')) {
            return $own;
        }

        return self::CATEGORIES[$category->slug][1]
            ?? 'Kumpulan ebook '.$category->name.' pilihan di '.self::SITE.'.';
    }

    public static function categoryKeywords(Category $category): string
    {
        return self::CATEGORIES[$category->slug][2]
            ?? self::keywords(['ebook '.$category->name, 'buku '.$category->name.' pdf']);
    }

    /** @param array<int, string|null> $words */
    public static function keywords(array $words): string
    {
        return collect($words)
            ->map(fn ($w) => mb_strtolower(trim(str_replace(',', ' ', (string) $w))))
            ->filter()->unique()->take(15)->implode(', ');
    }

    /** Akhiran judul untuk halaman 2 dan seterusnya, supaya tiap halaman punya judul sendiri. */
    public static function pageSuffix(int $page): string
    {
        return $page > 1 ? ' - Halaman '.$page : '';
    }

    /** @param array<string, string> $items nama => URL */
    public static function breadcrumb(array $items): array
    {
        $list = [];
        foreach ($items as $name => $url) {
            $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1, 'name' => (string) $name, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }

    /** Halaman daftar buku (katalog, kategori). @param iterable<Book> $books */
    public static function collection(string $name, string $description, string $url, iterable $books): array
    {
        $items = [];
        foreach ($books as $book) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'url' => route('books.show', $book), 'name' => $book->title];
        }

        return [
            '@type' => 'CollectionPage',
            'name' => $name,
            'description' => $description,
            'url' => $url,
            'inLanguage' => 'id',
            'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($items), 'itemListElement' => $items],
        ];
    }

    public static function plain(?string $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/^\s*(\d+\.\s*)?BOOK DESCRIPTION\s*$/mu', ' ', $text) ?? $text;
        $text = preg_replace('/^\s*#{1,6}\s+|\*\*|__|[-=_]{3,}/mu', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** Potong di batas kata. */
    public static function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $short = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($short, ' ');

        return rtrim($space ? mb_substr($short, 0, $space) : $short, ' ,.;:-–—').'…';
    }
}
