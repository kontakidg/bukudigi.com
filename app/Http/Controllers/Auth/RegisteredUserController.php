<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, RegistrationOtp $otp): RedirectResponse
    {
        $this->rejectBots($request);

        $request->validate([
            // Nama hanya huruf/angka/tanda baca nama, tanpa link (bot menyisipkan iklan di sini).
            'name' => [
                'required', 'string', 'max:80',
                'regex:/^[\p{L}\p{M}\p{N} .,\'’()\-]+$/u',
                'not_regex:/(www\.|\.(com|net|org|xyz|ru|cc|io|info|top|site|online|club|link|me|ly|win)\b)/iu',
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['nullable', 'string', 'max:20', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'name.regex' => 'Nama hanya boleh berisi huruf, angka, spasi, titik, koma, apostrof, dan tanda hubung.',
            'name.not_regex' => 'Nama tidak boleh berisi alamat situs.',
        ]);

        $otp->start([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone ?: null,
            'password' => Hash::make($request->password),
            'redirect' => $request->input('redirect'),
        ]);

        return redirect()->route('register.verify');
    }

    public function showVerify(RegistrationOtp $otp): View|RedirectResponse
    {
        $pending = $otp->pending();

        return $pending
            ? view('auth.register-verify', ['email' => $pending['data']['email'], 'minutes' => RegistrationOtp::MINUTES])
            : redirect()->route('register');
    }

    public function resend(RegistrationOtp $otp): RedirectResponse
    {
        if (! $otp->pending()) {
            return redirect()->route('register');
        }
        $otp->resend();

        return redirect()->route('register.verify')->with('status', 'Kode baru sudah dikirim.');
    }

    /** Kode benar: baru di sini akunnya dibuat. */
    public function verify(Request $request, RegistrationOtp $otp): RedirectResponse
    {
        if (! $otp->pending()) {
            return redirect()->route('register');
        }
        $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Masukkan 6 angka dari email.']);
        $data = $otp->verify($request->input('code'));

        // Email atau nomor bisa terpakai akun lain selama menunggu kode
        if (User::where('email', $data['email'])->exists()) {
            return redirect()->route('login')->withErrors(['email' => 'Email ini sudah terdaftar. Silakan masuk.']);
        }
        if ($data['phone'] && User::where('phone', $data['phone'])->exists()) {
            $data['phone'] = null;
        }

        $user = new User(collect($data)->only(['name', 'email', 'phone', 'password'])->all());
        $user->forceFill(['email_verified_at' => now()])->save();

        event(new Registered($user));

        // Welcome mail (queueable, non-blocking)
        try {
            Mail::to($user->email)->queue(new WelcomeMail($user));
        } catch (\Throwable $e) {
            \Log::warning('WelcomeMail queue failed: '.$e->getMessage());
        }

        Auth::login($user);
        $request->session()->regenerate();

        // Honor ?redirect= (cuma path lokal, anti open-redirect)
        $redirect = $data['redirect'];
        if (is_string($redirect) && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            return redirect()->to($redirect);
        }

        return redirect()->intended(route('library'));
    }

    /** Honeypot + jeda minimal: manusia tidak mengisi field tersembunyi atau submit < 3 detik. */
    private function rejectBots(Request $request): void
    {
        try {
            $openedAt = (int) Crypt::decryptString((string) $request->input('form_ts'));
        } catch (DecryptException) {
            $openedAt = null;
        }

        if ($request->filled('website') || $openedAt === null || now()->timestamp - $openedAt < 3) {
            throw ValidationException::withMessages([
                'email' => 'Pendaftaran gagal diproses. Muat ulang halaman, lalu coba lagi.',
            ]);
        }
    }
}
