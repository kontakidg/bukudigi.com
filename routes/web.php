<?php

use App\Http\Controllers\AffiliateController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\WhatsAppOtpController;
use App\Http\Controllers\AuthorController;
use App\Http\Controllers\Author\BookController as AuthorBookController;
use App\Http\Controllers\Author\PenNameController as AuthorPenNameController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DownloadController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\PinterestFeedController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

// === SEO ===
// PDF master untuk dicek admin sebelum approve (tanpa watermark, admin saja)
Route::get('/admin-pdf/{book:slug}', function (\App\Models\Book $book) {
    abort_unless(auth()->user()->isAdmin(), 403);
    abort_unless(filled($book->pdf_master_path) && \App\Support\PrivateStorage::exists($book->pdf_master_path), 404, 'File PDF tidak ditemukan.');

    return \App\Support\PrivateStorage::disk()->response($book->pdf_master_path, $book->slug.'.pdf', [
        'Content-Type' => 'application/pdf',
        'Cache-Control' => 'private, no-store',
    ], 'inline');
})->middleware('auth')->name('admin.books.pdf');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
// Umpan RSS untuk terbit otomatis di Pinterest (satu umpan per papan)
Route::get('/feed/pinterest-buku.xml', [PinterestFeedController::class, 'books'])->name('feed.pinterest.books');
Route::get('/feed/pinterest-artikel.xml', [PinterestFeedController::class, 'articles'])->name('feed.pinterest.articles');

// === Public ===
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/cari', [HomeController::class, 'search'])->name('cari');

Route::get('/buku', [BookController::class, 'index'])->name('books.index');
Route::get('/buku/{book:slug}', [BookController::class, 'show'])->name('books.show');

Route::get('/kategori', [CategoryController::class, 'index'])->name('kategori.index');
Route::get('/kategori/{category:slug}', [CategoryController::class, 'show'])->name('kategori.show');

// === Blog ===
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{article:slug}', [BlogController::class, 'show'])->name('blog.show');

// === Author landing (public) ===
Route::get('/jual', [AuthorController::class, 'landing'])->middleware('marketplace')->name('jual');

// === Affiliate landing (public) ===
Route::get('/affiliate', [AffiliateController::class, 'landing'])->middleware('marketplace')->name('affiliate.landing');

// === Affiliate short redirect (public): /r/{code} atau /r/{code}/{book} ===
Route::get('/r/{code}/{book?}', [AffiliateController::class, 'shortRedirect'])
    ->where('code', '[A-Za-z0-9_-]{3,32}')
    ->where('book', '[A-Za-z0-9_\-]+')
    ->name('affiliate.short');

// === Info pages ===
Route::view('/info/tentang', 'info.tentang')->name('info.tentang');
Route::view('/info/bantuan', 'info.bantuan')->name('info.bantuan');
Route::view('/info/syarat', 'info.syarat')->name('info.syarat');
Route::view('/info/privasi', 'info.privasi')->name('info.privasi');
Route::view('/info/komisi', 'info.komisi')->middleware('marketplace')->name('info.komisi');
Route::view('/info/panduan-penulis', 'info.panduan-penulis')->middleware('marketplace')->name('info.panduan-penulis');
Route::view('/info/faq', 'info.faq')->name('info.faq');
Route::view('/aplikasi', 'info.aplikasi')->name('aplikasi');
Route::get('/aplikasi/unduh', function () {
    abort_unless(is_file($apk = config('reader.apk')), 404);

    return response()->download($apk, 'bukudigi.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
})->name('aplikasi.apk');
Route::view('/kontak', 'info.kontak')->name('kontak');

// === Social auth ===
Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');

// === Aplikasi Reader versi web (PWA); aplikasi Android/iPhone memakai routes/api.php ===
Route::controller(\App\Http\Controllers\ReaderAppController::class)->prefix('app')->group(function () {
    Route::get('/', 'shell')->name('app');
    Route::get('/masuk/google', 'google')->name('app.google');
    Route::get('/api/session', 'session')->name('app.session');
    Route::get('/api/tawaran', 'offers')->middleware('throttle:60,1')->name('app.offers');
    Route::post('/api/login', 'login')->middleware('throttle:20,1')->name('app.login');
    Route::middleware('auth')->group(function () {
        Route::get('/masuk/selesai', 'nativeConfirm')->name('app.native.confirm');
        Route::post('/masuk/selesai', 'nativeCode')->name('app.native.code');
        Route::post('/api/logout', 'logout')->name('app.logout');
        Route::get('/api/library', 'library')->name('app.library');
        Route::get('/api/file/{orderCode}/{format}', 'file')->whereIn('format', ['epub', 'pdf'])->middleware('throttle:60,1')->name('app.file');
        Route::post('/api/sync', 'sync')->middleware('throttle:60,1')->name('app.sync');
    });
});

// === Authenticated user ===
Route::middleware('auth')->group(function () {
    Route::get('/library', [LibraryController::class, 'index'])->name('library');
    Route::get('/dashboard', fn () => redirect()->route('library'))->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // WhatsApp OTP verification — mati kalau FONNTE_ENABLED=false
    if (config('services.fonnte.enabled')) {
        Route::get('/wa/verify', [WhatsAppOtpController::class, 'show'])->name('wa.verify.show');
        Route::post('/wa/verify/send', [WhatsAppOtpController::class, 'send'])->name('wa.verify.send');
        Route::post('/wa/verify', [WhatsAppOtpController::class, 'verify'])->name('wa.verify.confirm');
    }

    // Author onboarding + dashboard
    // Pendaftaran tertutup saat mode marketplace OFF (penulis lama & admin tetap lolos).
    Route::get('/author/register', [AuthorController::class, 'showRegister'])->middleware('marketplace')->name('author.register.show');
    Route::post('/author/register', [AuthorController::class, 'register'])->middleware('marketplace')->name('author.register');
    Route::get('/author/syarat', [AuthorController::class, 'terms'])->name('author.terms');
    Route::post('/author/syarat', [AuthorController::class, 'acceptTerms'])->name('author.terms.accept');
    // Terkunci sampai Syarat Penulis ditandatangani (juga pen name & buku di bawah)
    Route::middleware('author.terms')->group(function () {
        Route::get('/author/dashboard', [AuthorController::class, 'dashboard'])->name('author.dashboard');
        Route::get('/author/bank', [AuthorController::class, 'showBank'])->name('author.bank.edit');
        Route::patch('/author/bank', [AuthorController::class, 'updateBank'])->name('author.bank.update');
        Route::get('/author/payout', [AuthorController::class, 'payoutIndex'])->name('author.payout.index');
        Route::post('/author/payout/request', [AuthorController::class, 'payoutRequest'])->name('author.payout.request');
        Route::get('/author/payout/{payout}/slip', [AuthorController::class, 'payoutSlip'])->name('author.payout.slip');
    });

    // Author pen names CRUD
    Route::middleware('author.terms')->prefix('author/pen-names')->name('author.pen-names.')->group(function () {
        Route::get('/', [AuthorPenNameController::class, 'index'])->name('index');
        Route::get('/create', [AuthorPenNameController::class, 'create'])->name('create');
        Route::post('/', [AuthorPenNameController::class, 'store'])->name('store');
        Route::get('/{penName:slug}/edit', [AuthorPenNameController::class, 'edit'])->name('edit');
        Route::patch('/{penName:slug}', [AuthorPenNameController::class, 'update'])->name('update');
        Route::delete('/{penName:slug}', [AuthorPenNameController::class, 'destroy'])->name('destroy');
    });

    // Affiliate onboarding + dashboard
    Route::get('/affiliate/register', [AffiliateController::class, 'showRegister'])->middleware('marketplace')->name('affiliate.register.show');
    Route::post('/affiliate/register', [AffiliateController::class, 'register'])->middleware('marketplace')->name('affiliate.register');
    Route::get('/affiliate/dashboard', [AffiliateController::class, 'dashboard'])->name('affiliate.dashboard');
    Route::post('/affiliate/codes', [AffiliateController::class, 'storeCode'])->name('affiliate.codes.store');
    Route::delete('/affiliate/codes/{code}', [AffiliateController::class, 'destroyCode'])->name('affiliate.codes.destroy');
    Route::post('/affiliate/codes/{code}/default', [AffiliateController::class, 'setDefaultCode'])->name('affiliate.codes.default');

    // Author book CRUD
    Route::middleware('author.terms')->prefix('author/books')->name('author.books.')->group(function () {
        Route::get('/', [AuthorBookController::class, 'index'])->name('index');
        Route::post('/bulk', [AuthorBookController::class, 'bulkAction'])->name('bulk');
        Route::get('/create', [AuthorBookController::class, 'create'])->name('create');
        Route::post('/', [AuthorBookController::class, 'store'])->name('store');
        Route::get('/{book:slug}/edit', [AuthorBookController::class, 'edit'])->name('edit');
        Route::patch('/{book:slug}', [AuthorBookController::class, 'update'])->name('update');
        Route::post('/{book:slug}/submit', [AuthorBookController::class, 'submit'])->name('submit');
        Route::delete('/{book:slug}', [AuthorBookController::class, 'archive'])->name('archive');
    });

    // Review buku
    Route::post('/buku/{book:slug}/review', [\App\Http\Controllers\ReviewController::class, 'store'])->name('reviews.store');
    Route::delete('/review/{review}', [\App\Http\Controllers\ReviewController::class, 'destroy'])->name('reviews.destroy');
    Route::post('/review/{review}/reply', [\App\Http\Controllers\ReviewController::class, 'reply'])->name('reviews.reply');

    // Checkout & Download
    Route::get('/checkout/buku/{book:slug}', [CheckoutController::class, 'start'])->name('checkout.start');
    Route::post('/checkout/voucher-preview/{book:slug}', [CheckoutController::class, 'previewVoucher'])->name('checkout.voucher.preview');
    Route::get('/checkout/stub/{orderCode}/pay', [CheckoutController::class, 'stubPay'])->name('checkout.stub.pay');

    Route::post('/checkout/duitku/{orderCode}', [\App\Http\Controllers\DuitkuController::class, 'pay'])->name('duitku.pay');
    Route::get('/checkout/duitku/selesai', [\App\Http\Controllers\DuitkuController::class, 'return'])->name('duitku.return');
    Route::get('/keranjang', [\App\Http\Controllers\CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang/bayar', [\App\Http\Controllers\CartController::class, 'pay'])->name('cart.pay');
    Route::post('/keranjang/{book:slug}', [\App\Http\Controllers\CartController::class, 'add'])->name('cart.add');
    Route::delete('/keranjang/{book:slug}', [\App\Http\Controllers\CartController::class, 'remove'])->name('cart.remove');
    Route::post('/checkout/mayar/{orderCode}', [\App\Http\Controllers\MayarController::class, 'pay'])->name('mayar.pay');
    Route::get('/checkout/mayar/selesai', [\App\Http\Controllers\MayarController::class, 'return'])->name('mayar.return');
    Route::get('/download/{orderCode}', [DownloadController::class, 'show'])->name('download.show');
    Route::get('/download/{orderCode}/epub', [DownloadController::class, 'epub'])->name('download.epub');
    Route::get('/read/{orderCode}', [DownloadController::class, 'readEpub'])->name('download.epub.read');
    Route::get('/read/{orderCode}/stream', [DownloadController::class, 'streamEpub'])->name('download.epub.stream');
    Route::post('/library/retry/{orderCode}', [\App\Http\Controllers\LibraryController::class, 'retry'])->name('library.retry');
});

// Midtrans webhook (POST, no CSRF, no auth) — Midtrans hit this URL untuk notifikasi
Route::post('/api/duitku/callback', [\App\Http\Controllers\DuitkuController::class, 'callback'])->name('duitku.callback');
Route::post('/pembayaran/mayar/callback', [\App\Http\Controllers\MayarController::class, 'callback'])->name('mayar.callback');
Route::post('/api/midtrans/notify', [\App\Http\Controllers\MidtransWebhookController::class, 'handle'])
    ->name('midtrans.notify');

require __DIR__.'/auth.php';
