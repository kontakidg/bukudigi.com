<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Order;
use App\Services\AffiliateService;
use App\Services\DuitkuService;
use App\Services\MayarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * Keranjang disimpan di session. Saat dibayar (Duitku atau Mayar), tiap buku jadi order sendiri
 * dan semuanya berbagi satu tagihan, ditandai payment_group.
 */
class CartController extends Controller
{
    public function __construct(private MayarService $mayar, private DuitkuService $duitku) {}

    public function index(Request $request): View
    {
        abort_unless($this->enabled(), 404);

        $books = $this->books($request);
        $total = (int) $books->sum('price');

        $duitku = null;
        if ($total > 0 && $this->duitku->isActive()) {
            try {
                $duitku = ['methods' => $this->duitku->methods($total), 'sandbox' => $this->duitku->isSandbox()];
            } catch (Throwable $e) {
                Log::error('[Duitku] gagal ambil metode bayar: '.$e->getMessage());
            }
        }

        return view('cart.index', [
            'books' => $books,
            'total' => $total,
            'duitku' => $duitku,
            'mayar' => $this->mayar->isOffered() ? ['sandbox' => $this->mayar->isSandbox()] : null,
        ]);
    }

    public function add(Request $request, Book $book): RedirectResponse
    {
        abort_unless($this->enabled(), 404);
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
        // Form Duitku mengirim "method"; form Mayar tidak.
        $gateway = $request->filled('method') ? 'duitku' : 'mayar';
        abort_unless($gateway === 'duitku' ? $this->duitku->isActive() : $this->mayar->isOffered(), 404);

        $books = $this->books($request);
        if ($books->isEmpty()) {
            return redirect()->route('cart.index');
        }

        $user = $request->user();
        $method = $gateway === 'duitku'
            ? $request->validate(['method' => ['required', 'alpha_num', 'max:5']])['method']
            : null;

        // Tombol bayar ditekan lagi untuk isi & metode yang sama: pakai tagihan yang sudah ada.
        $signature = md5($gateway.$method.'|'.$books->map(fn (Book $b) => $b->id.':'.(int) $b->price)->sort()->implode(','));
        $last = $request->session()->get('cart_payment');
        if ($last && ($last['signature'] ?? null) === $signature && now()->timestamp < ($last['until'] ?? 0)
            && Order::where('payment_group', $last['group'])->where('status', 'pending')->exists()) {
            return redirect()->away($last['link']);
        }

        $mobile = $gateway === 'mayar'
            ? ($user->phone ?: $request->validate(['mobile' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/']])['mobile'])
            : null;

        $orders = $this->createOrders($request, $books, $affiliates);
        $first = $orders->first();
        Order::whereKey($orders->pluck('id'))->update(['payment_group' => $first->order_code, 'payment_gateway' => $gateway]);
        $orders = $first->fresh()->paymentGroup()->load('book', 'user');
        $first = $orders->first();

        try {
            if ($gateway === 'duitku') {
                $link = $this->duitku->createPayment($first, $method, $orders);
                $minutes = 55; // tagihan Duitku berlaku 60 menit
            } else {
                $payment = $this->mayar->createPayment(
                    $first,
                    $mobile,
                    (int) $orders->sum('net_amount'),
                    $orders->count().' ebook: '.$books->pluck('title')->implode(', '),
                );
                Order::whereKey($orders->pluck('id'))->update([
                    'mayar_payment_id' => $payment['id'],
                    'mayar_transaction_id' => $payment['transaction_id'],
                    'mayar_link' => $payment['link'],
                ]);
                $link = $payment['link'];
                $minutes = 23 * 60;
            }
        } catch (Throwable $e) {
            Log::error("[$gateway] buat pembayaran keranjang gagal: ".$e->getMessage());
            Order::whereKey($orders->pluck('id'))->delete();

            return redirect()->route('cart.index')->with('status', 'Pembayaran belum bisa dibuat. Coba lagi atau pilih metode lain.');
        }

        $request->session()->put('cart_payment', [
            'signature' => $signature,
            'group' => $first->order_code,
            'link' => $link,
            'until' => now()->addMinutes($minutes)->timestamp,
        ]);

        return redirect()->away($link);
    }

    private function createOrders(Request $request, Collection $books, AffiliateService $affiliates): Collection
    {
        $user = $request->user();
        $resolved = $affiliates->resolveFromRequest($request, $user->id);
        $affiliate = $resolved['affiliate'] ?? null;
        $code = $resolved['code'] ?? null;

        return DB::transaction(fn () => $books->map(function (Book $book) use ($user, $affiliates, $affiliate, $code) {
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
    }

    private function enabled(): bool
    {
        return $this->duitku->isActive() || $this->mayar->isOffered();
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
