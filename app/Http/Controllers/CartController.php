<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Order;
use App\Services\AffiliateService;
use App\Services\MayarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Keranjang disimpan di session. Saat dibayar, tiap buku jadi order sendiri dan semuanya
 * berbagi satu tagihan Mayar (mayar_transaction_id yang sama).
 */
class CartController extends Controller
{
    public function __construct(private MayarService $mayar) {}

    public function index(Request $request): View
    {
        abort_unless($this->mayar->isActive(), 404);

        $books = $this->books($request);

        return view('cart.index', [
            'books' => $books,
            'total' => (int) $books->sum('price'),
            'sandbox' => $this->mayar->isSandbox(),
        ]);
    }

    public function add(Request $request, Book $book): RedirectResponse
    {
        abort_unless($this->mayar->isActive(), 404);
        abort_unless($book->status === 'active' && (int) $book->price > 0, 404);

        if ($this->owned($request, [$book->id])->isNotEmpty()) {
            return redirect()->route('library')->with('status', 'Kamu sudah membeli buku ini sebelumnya.');
        }

        $ids = $request->session()->get('cart', []);
        $request->session()->put('cart', array_values(array_unique([...$ids, $book->id])));

        return redirect()->route('cart.index')->with('status', "\"{$book->title}\" ada di keranjang.");
    }

    public function remove(Request $request, Book $book): RedirectResponse
    {
        $ids = array_diff($request->session()->get('cart', []), [$book->id]);
        $request->session()->put('cart', array_values($ids));

        return redirect()->route('cart.index');
    }

    public function pay(Request $request, AffiliateService $affiliates): RedirectResponse
    {
        abort_unless($this->mayar->isActive(), 404);

        $books = $this->books($request);
        if ($books->isEmpty()) {
            return redirect()->route('cart.index');
        }

        // Tombol bayar ditekan lagi untuk isi keranjang yang sama: pakai tagihan yang sudah ada.
        $signature = md5($books->map(fn (Book $b) => $b->id.':'.(int) $b->price)->sort()->implode(','));
        $last = $request->session()->get('cart_payment');
        if ($last && $last['signature'] === $signature
            && Order::where('mayar_transaction_id', $last['transaction_id'])->where('status', 'pending')->exists()) {
            return redirect()->away($last['link']);
        }

        $user = $request->user();
        $mobile = $user->phone ?: $request->validate([
            'mobile' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
        ])['mobile'];

        $resolved = $affiliates->resolveFromRequest($request, $user->id);
        $affiliate = $resolved['affiliate'] ?? null;
        $code = $resolved['code'] ?? null;

        $orders = DB::transaction(fn () => $books->map(function (Book $book) use ($user, $affiliates, $affiliate, $code) {
            $price = (int) $book->price;
            $split = $affiliates->computeSplit($price, $affiliate);

            return Order::create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'author_id' => $book->author_id,
                'affiliate_id' => $affiliate?->id,
                'affiliate_code' => $code?->code,
                'affiliate_code_id' => $code?->id,
                'affiliate_commission' => $split['affiliate_commission'],
                'gross_amount' => $price,
                'net_amount' => $price,
                'commission' => $split['commission'],
                'author_earning' => $split['author_earning'],
                'gateway_fee' => 0,
                'status' => 'pending',
            ]);
        }));

        $first = $orders->first()->load('user', 'book');

        try {
            $payment = $this->mayar->createPayment(
                $first,
                $mobile,
                (int) $orders->sum('net_amount'),
                $orders->count().' ebook: '.$books->pluck('title')->implode(', '),
            );
        } catch (Throwable $e) {
            Log::error('[Mayar] buat pembayaran keranjang gagal: '.$e->getMessage());
            Order::whereKey($orders->pluck('id'))->delete();

            return redirect()->route('cart.index')->with('status', 'Pembayaran belum bisa dibuat. Coba lagi beberapa saat.');
        }

        Order::whereKey($orders->pluck('id'))->update([
            'payment_gateway' => 'mayar',
            'mayar_payment_id' => $payment['id'],
            'mayar_transaction_id' => $payment['transaction_id'],
            'mayar_link' => $payment['link'],
        ]);

        $request->session()->put('cart_payment', [
            'signature' => $signature,
            'transaction_id' => $payment['transaction_id'],
            'link' => $payment['link'],
        ]);

        return redirect()->away($payment['link']);
    }

    /** Isi keranjang yang masih bisa dibeli; yang sudah dimiliki atau tidak aktif dibuang. */
    private function books(Request $request): Collection
    {
        $ids = $request->session()->get('cart', []);
        $owned = $this->owned($request, $ids);

        $books = Book::whereKey($ids)->where('status', 'active')->where('price', '>', 0)
            ->whereKeyNot($owned->all())->get();

        $request->session()->put('cart', $books->pluck('id')->all());

        return $books;
    }

    private function owned(Request $request, array $bookIds): Collection
    {
        return Order::where('user_id', $request->user()->id)
            ->whereIn('book_id', $bookIds)
            ->whereIn('status', ['paid', 'watermarking', 'ready'])
            ->pluck('book_id');
    }
}
