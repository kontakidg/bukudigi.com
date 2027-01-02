<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookView;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BookController extends Controller
{
    /** Pilihan rentang harga: kunci => [label, minimum, maksimum]. */
    private const PRICE_RANGES = [
        'lt20' => ['Di bawah Rp 20.000', null, 19999],
        '20-50' => ['Rp 20.000 – 50.000', 20000, 50000],
        'gt50' => ['Di atas Rp 50.000', 50001, null],
    ];

    public function index(Request $request)
    {
        // Parameter dari URL bisa berupa array; anggap kosong.
        $param = fn (string $key): string => is_string($v = $request->query($key)) ? trim($v) : '';

        $sort = in_array($param('sort'), ['popular', 'price_low', 'price_high']) ? $param('sort') : 'newest';
        $filters = [
            'q' => $param('q'),
            'kategori' => $param('kategori'),
            'harga' => array_key_exists($param('harga'), self::PRICE_RANGES) ? $param('harga') : '',
            'format' => $param('format') === 'epub' ? 'epub' : '',
        ];
        [, $min, $max] = self::PRICE_RANGES[$filters['harga']] ?? [null, null, null];

        $books = Book::active()
            ->with(['author', 'penName', 'category'])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $query->where(fn ($w) => $w
                    ->where('title', 'LIKE', $like)
                    ->orWhere('description', 'LIKE', $like)
                    ->orWhereHas('penName', fn ($p) => $p->where('name', 'LIKE', $like))
                    // Nama asli hanya dicari kalau buku tidak memakai nama pena.
                    ->orWhere(fn ($a) => $a->whereNull('pen_name_id')
                        ->whereHas('author', fn ($x) => $x->where('display_name', 'LIKE', $like))));
            })
            ->when($filters['kategori'] !== '', fn ($query) => $query->whereHas('category',
                fn ($c) => $c->where('slug', $filters['kategori'])
                    ->orWhereHas('parent', fn ($p) => $p->where('slug', $filters['kategori']))))
            ->when($min !== null, fn ($query) => $query->where('price', '>=', $min))
            ->when($max !== null, fn ($query) => $query->where('price', '<=', $max))
            ->when($filters['format'] === 'epub', fn ($query) => $query->whereNotNull('epub_master_path'))
            ->when($sort === 'popular', fn ($query) => $query->orderByDesc('sales_count'))
            ->when($sort === 'price_low', fn ($query) => $query->orderBy('price'))
            ->when($sort === 'price_high', fn ($query) => $query->orderByDesc('price'))
            ->when($sort === 'newest', fn ($query) => $query->latest('approved_at'))
            ->paginate(24)
            ->withQueryString();

        // Hanya kategori yang punya buku live (termasuk lewat subkategori).
        $categories = Category::where('is_active', true)
            ->where(fn ($w) => $w
                ->whereHas('books', fn ($query) => $query->active())
                ->orWhereHas('children.books', fn ($query) => $query->active()))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $priceRanges = array_map(fn ($r) => $r[0], self::PRICE_RANGES);
        $isFiltered = implode('', $filters) !== '';

        return view('public.books-index', compact('books', 'sort', 'filters', 'categories', 'priceRanges', 'isFiltered'));
    }

    public function show(Request $request, Book $book)
    {
        abort_unless($book->status === 'active', 404);
        $book->load(['author', 'penName', 'category', 'tags']);

        // Track view (dedupe: 1 view per IP per book per hour)
        $cacheKey = sprintf('book-view:%d:%s', $book->id, sha1($request->ip() ?? 'anon'));
        if (! Cache::has($cacheKey)) {
            Cache::put($cacheKey, true, now()->addHour());
            BookView::create([
                'book_id' => $book->id,
                'ip' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 512),
                'viewed_at' => now(),
            ]);
            // Dilihat bukan berarti diubah: updated_at dipakai sebagai lastmod di sitemap
            Book::withoutTimestamps(fn () => $book->increment('views_count'));
        }

        $related = Book::active()
            ->where('id', '!=', $book->id)
            ->where('category_id', $book->category_id)
            ->with(['author', 'penName'])
            ->take(5)
            ->get();

        // Reviews (visible) + cek eligibility user untuk review
        $reviews = $book->visibleReviews()->with('user')->get();

        $userReview = null;
        $canReview = false;
        if ($user = $request->user()) {
            $userReview = $book->reviews()->where('user_id', $user->id)->first();
            // Eligible kalau sudah beli (ada order paid/ready) — walau belum review
            $canReview = \App\Models\Order::where('user_id', $user->id)
                ->where('book_id', $book->id)
                ->whereIn('status', ['paid', 'watermarking', 'ready'])
                ->exists();
            // User adalah author buku ini? (untuk tampilkan form reply)
            $isBookAuthor = $user->author && $book->author_id === $user->author->id;
        } else {
            $isBookAuthor = false;
        }

        return view('public.book-show', compact('book', 'related', 'reviews', 'userReview', 'canReview', 'isBookAuthor'));
    }
}
