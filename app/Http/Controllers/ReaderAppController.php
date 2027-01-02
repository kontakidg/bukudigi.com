<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Book;
use App\Models\DownloadLog;
use App\Models\Order;
use App\Models\User;
use App\Support\PrivateStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Aplikasi Reader (PWA Android & iPhone) di /app: cangkang, daftar buku, file, sinkronisasi. */
class ReaderAppController extends DownloadController
{
    private const MODULES = ['store', 'voice', 'narator', 'ui', 'epub', 'textview', 'pdf', 'own', 'reader', 'app'];

    /** Cangkang statis tanpa data pembeli, supaya aman disimpan service worker untuk offline. */
    public function shell(): Response
    {
        $files = array_map(fn ($m) => public_path("reader-app/$m.js"), self::MODULES);
        $files[] = public_path('reader-app/style.css');
        $files[] = public_path('app-sw.js');
        $files[] = public_path('reader-app/suara/pekerja.js');
        $version = substr(md5(implode('', array_map('md5_file', $files))), 0, 10);

        $imports = [];
        foreach (self::MODULES as $m) {
            $imports["bd/$m"] = "/reader-app/$m.js?v=$version";
        }
        $map = json_encode(['imports' => $imports], JSON_UNESCAPED_SLASHES);
        $hash = base64_encode(hash('sha256', $map, true));

        // Naskah penulis ditampilkan di asal yang sama dengan sesi pembeli: skrip sisipan dilarang total.
        $csp = "default-src 'none'; script-src 'self' 'wasm-unsafe-eval' 'sha256-$hash'; worker-src 'self'; "
            ."style-src 'self' 'unsafe-inline'; img-src 'self' https: blob: data:; font-src 'self' blob: data:; "
            ."media-src blob: data:; connect-src 'self'; manifest-src 'self'; "
            ."base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

        return response()->view('reader.app', compact('version', 'map'))->withHeaders([
            'Content-Security-Policy' => $csp,
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-cache, private',
        ] + (config('reader.isolated') ? [
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Embedder-Policy' => 'credentialless',
        ] : []));
    }

    /** Status login; sekaligus memasang cookie XSRF-TOKEN yang segar. */
    public function session(Request $request): JsonResponse
    {
        return $this->json([
            'user' => $this->userData($request),
            'google' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
        ]);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $request->merge(['remember' => true]);
        $request->authenticate();
        $request->session()->regenerate();

        return $this->json(['user' => $this->userData($request)]);
    }

    /** Google menolak login di dalam WebView, jadi aplikasi membuka ini di browser HP (dengan PKCE). */
    public function google(Request $request): RedirectResponse
    {
        $challenge = $request->query('challenge');
        $native = is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge);
        $target = $native ? 'app.native.confirm' : 'app';
        $request->session()->put('url.intended', route($target));
        $native
            ? $request->session()->put('reader_challenge', $challenge)
            : $request->session()->forget('reader_challenge');

        return redirect()->route(Auth::check() ? $target : 'auth.google');
    }

    public function nativeConfirm(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('reader_challenge')) {
            return redirect()->route('app');
        }

        return response()->view('reader.native-login', ['link' => null])->header('Cache-Control', 'no-store');
    }

    /** Kode sekali pakai (2 menit), hanya bisa ditukar oleh aplikasi yang memulai login ini. */
    public function nativeCode(Request $request): Response|RedirectResponse
    {
        $challenge = $request->session()->pull('reader_challenge');
        if (! $challenge) {
            return redirect()->route('app');
        }
        $code = Str::random(64);
        Cache::put('reader-code:'.hash('sha256', $code), ['user' => $request->user()->id, 'challenge' => $challenge], 120);

        return response()->view('reader.native-login', ['link' => 'bukudigi://login?code='.$code])->header('Cache-Control', 'no-store');
    }

    public function tokenLogin(LoginRequest $request): JsonResponse
    {
        // Hanya memeriksa kata sandi: aplikasi memakai token, bukan sesi.
        $request->ensureIsNotRateLimited();
        $user = User::where('email', $request->input('email'))->first();
        if (! $user || ! Hash::check($request->input('password'), (string) $user->password)) {
            RateLimiter::hit($request->throttleKey());
            throw ValidationException::withMessages(['email' => trans('auth.failed')]);
        }
        RateLimiter::clear($request->throttleKey());

        return $this->issueToken($request, $user);
    }

    public function tokenExchange(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:64'], 'verifier' => ['required', 'string', 'between:43,128']]);
        $saved = Cache::pull('reader-code:'.hash('sha256', $data['code']));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['verifier'], true)), '+/', '-_'), '=');
        $user = $saved && hash_equals($saved['challenge'], $challenge) ? User::find($saved['user']) : null;
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'Login tidak berlaku lagi. Silakan ulangi.']);
        }

        return $this->issueToken($request, $user);
    }

    public function tokenLogout(Request $request): JsonResponse
    {
        DB::table('reader_tokens')->where('token_hash', hash('sha256', (string) $request->bearerToken()))->delete();

        return $this->json(['ok' => true]);
    }

    private function issueToken(Request $request, User $user): JsonResponse
    {
        $token = Str::random(64);
        DB::table('reader_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'device_name' => Str::limit((string) $request->userAgent(), 117),
            'last_used_at' => now(),
            'created_at' => now(),
        ]);

        return $this->json(['token' => $token, 'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->json(['ok' => true]);
    }

    public function library(Request $request): JsonResponse
    {
        $books = Order::where('user_id', $request->user()->id)
            ->whereIn('status', ['paid', 'watermarking', 'ready'])
            ->with(['book.author', 'book.penName', 'book.category'])
            ->latest('id')->get()
            ->filter(fn (Order $o) => $o->book !== null)
            ->groupBy('book_id')
            // Buku yang dibeli dua kali tampil sekali: pilih order yang filenya masih bisa diambil.
            ->map(fn ($orders) => $orders->sortByDesc(fn (Order $o) => ($o->canReadInApp() ? 2 : 0) + ($o->status === 'ready' ? 1 : 0))->first())
            ->values()
            ->map(fn (Order $o) => [
                'id' => $o->book_id,
                'order' => $o->order_code,
                'title' => $o->book->title,
                'author' => $o->book->displayAuthor(),
                'category' => $o->book->category?->name,
                'cover' => $this->coverUrl($o->book->cover_path),
                'pages' => $o->book->page_count,
                'bought_at' => $o->paid_at?->toDateString(),
                'preparing' => $o->status !== 'ready',
                'can_fetch' => $o->canReadInApp(),
                'fetch_until' => config('reader.lifetime_access') ? null : $o->download_expires_at?->toIso8601String(),
                'formats' => array_values(array_filter([
                    $o->watermarked_epub_path ? 'epub' : null,
                    $o->watermarked_pdf_path ? 'pdf' : null,
                ])),
            ]);

        return $this->json(['user' => $this->userData($request), 'books' => $books]);
    }

    /** Buku toko untuk ditawarkan di bawah rak. Publik dan sama untuk semua orang; aplikasi yang menyaringnya. */
    public function offers(): JsonResponse
    {
        $books = Cache::remember('reader-offers', 600, function () {
            $query = fn () => Book::active()->with('category');

            return $query()->orderByDesc('sales_count')->latest('id')->take(20)->get()
                ->concat($query()->latest('approved_at')->take(20)->get())
                ->unique('id')->values()
                ->map(fn (Book $b) => [
                    'id' => $b->id,
                    'slug' => $b->slug,
                    'title' => $b->title,
                    'category' => $b->category?->name,
                    'cover' => $this->coverUrl($b->cover_path),
                    'price' => $b->price > 0 ? $b->formattedPrice() : 'Gratis',
                ])->all();
        });

        return $this->json(['books' => $books]);
    }

    public function file(Request $request, string $orderCode, string $format): StreamedResponse
    {
        $order = Order::with('book')->where('order_code', $orderCode)
            ->where('user_id', $request->user()->id)->firstOrFail();

        abort_unless($order->canReadInApp(), 403, 'Masa unduh buku ini sudah habis.');

        $path = $format === 'epub' ? $order->watermarked_epub_path : $order->watermarked_pdf_path;
        abort_unless($path && PrivateStorage::exists($path), 404, 'File buku tidak ditemukan.');

        // Dicatat untuk pelacakan kebocoran, tapi tidak memotong kuota download.
        DownloadLog::create([
            'order_id' => $order->id,
            'user_id' => $request->user()->id,
            'ip' => $request->ip(),
            'user_agent' => substr('[app] '.$request->userAgent(), 0, 512),
            'downloaded_at' => now(),
        ]);

        return $this->streamFile($path, null, $format === 'epub' ? 'application/epub+zip' : 'application/pdf', 'inline');
    }

    /** Terima perubahan dari perangkat, balas keadaan terbaru semua perangkat. */
    public function sync(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device' => ['required', 'uuid'],
            'states' => ['array', 'max:500'],
            'states.*.book_id' => ['required', 'integer'],
            'states.*.locator' => ['required', 'array', 'max:8'],
            'states.*.locator.*' => ['nullable', 'max:40'],
            'states.*.percent' => ['required', 'numeric', 'between:0,100'],
            'states.*.finished' => ['required', 'boolean'],
            'states.*.at' => ['required', 'integer', 'min:0'],
            'marks' => ['array', 'max:500'],
            'marks.*.uuid' => ['required', 'uuid'],
            'marks.*.book_id' => ['required', 'integer'],
            'marks.*.kind' => ['required', 'in:bookmark,highlight'],
            'marks.*.locator' => ['required', 'array', 'max:8'],
            'marks.*.locator.*' => ['nullable', 'max:40'],
            'marks.*.excerpt' => ['nullable', 'string', 'max:2000'],
            'marks.*.note' => ['nullable', 'string', 'max:5000'],
            'marks.*.color' => ['nullable', 'string', 'max:12'],
            'marks.*.deleted' => ['required', 'boolean'],
            'marks.*.at' => ['required', 'integer', 'min:0'],
            'days' => ['array', 'max:400'],
            'days.*.day' => ['required', 'date_format:Y-m-d'],
            'days.*.seconds' => ['required', 'integer', 'between:0,86400'],
        ]);

        $uid = $request->user()->id;
        $owned = Order::where('user_id', $uid)->whereIn('status', ['paid', 'watermarking', 'ready'])->pluck('book_id')->flip();
        // Jam HP yang meleset ke depan tidak boleh mengunci data selamanya.
        $limit = now()->addMinutes(5)->getTimestampMs();

        DB::transaction(function () use ($data, $uid, $owned, $limit) {
            foreach ($data['states'] ?? [] as $s) {
                if ($owned->has($s['book_id'])) {
                    $this->newest('reading_states', ['user_id' => $uid, 'book_id' => $s['book_id']], [
                        'locator' => json_encode($s['locator']),
                        'percent' => $s['percent'],
                        'finished' => $s['finished'],
                        'client_at' => min($s['at'], $limit),
                    ]);
                }
            }
            foreach ($data['marks'] ?? [] as $m) {
                if ($owned->has($m['book_id'])) {
                    $this->newest('reading_marks', ['user_id' => $uid, 'uuid' => $m['uuid']], [
                        'book_id' => $m['book_id'],
                        'kind' => $m['kind'],
                        'locator' => json_encode($m['locator']),
                        'excerpt' => $m['deleted'] ? null : ($m['excerpt'] ?? null),
                        'note' => $m['deleted'] ? null : ($m['note'] ?? null),
                        'color' => $m['color'] ?? null,
                        'deleted' => $m['deleted'],
                        'client_at' => min($m['at'], $limit),
                    ]);
                }
            }
            foreach ($data['days'] ?? [] as $d) {
                // Nilai total per perangkat (bukan selisih), jadi kirim ulang tidak menggandakan.
                $key = ['user_id' => $uid, 'device' => $data['device'], 'day' => $d['day']];
                DB::table('reading_days')->insertOrIgnore($key + ['seconds' => 0]);
                DB::table('reading_days')->where($key)->where('seconds', '<', $d['seconds'])->update(['seconds' => $d['seconds']]);
            }
        });

        return $this->json([
            'states' => DB::table('reading_states')->where('user_id', $uid)->get()->map(fn ($r) => [
                'book_id' => (int) $r->book_id, 'locator' => json_decode($r->locator, true),
                'percent' => (float) $r->percent, 'finished' => (bool) $r->finished, 'at' => (int) $r->client_at,
            ]),
            'marks' => DB::table('reading_marks')->where('user_id', $uid)->get()->map(fn ($r) => [
                'uuid' => $r->uuid, 'book_id' => (int) $r->book_id, 'kind' => $r->kind,
                'locator' => json_decode($r->locator, true), 'excerpt' => $r->excerpt, 'note' => $r->note,
                'color' => $r->color, 'deleted' => (bool) $r->deleted, 'at' => (int) $r->client_at,
            ]),
            // Menit dari perangkat LAIN; perangkat ini sudah memegang angkanya sendiri.
            'other_days' => (object) DB::table('reading_days')->where('user_id', $uid)->where('device', '!=', $data['device'])
                ->where('day', '>=', now()->subYear()->toDateString())
                ->groupBy('day')->selectRaw('day, SUM(seconds) as total')->pluck('total', 'day')->map(fn ($v) => (int) $v)->all(),
        ]);
    }

    private function newest(string $table, array $key, array $values): void
    {
        $now = now();
        if (! DB::table($table)->insertOrIgnore($key + $values + ['created_at' => $now, 'updated_at' => $now])) {
            DB::table($table)->where($key)->where('client_at', '<', $values['client_at'])->update($values + ['updated_at' => $now]);
        }
    }

    private function userData(Request $request): ?array
    {
        $user = $request->user();

        return $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null;
    }

    private function coverUrl(?string $path): ?string
    {
        return match (true) {
            ! $path => null,
            Str::startsWith($path, ['http://', 'https://']) => $path,
            default => '/storage/'.ltrim($path, '/'),
        };
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
