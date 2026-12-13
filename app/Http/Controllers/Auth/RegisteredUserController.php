<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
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

    public function store(Request $request): RedirectResponse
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

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'phone' => $request->phone ?: null,
            'password' => Hash::make($request->password),
        ]);

        event(new Registered($user));

        // Welcome mail (queueable, non-blocking)
        try {
            Mail::to($user->email)->queue(new WelcomeMail($user));
        } catch (\Throwable $e) {
            \Log::warning('WelcomeMail queue failed: '.$e->getMessage());
        }

        Auth::login($user);

        // Honor ?redirect= (cuma path lokal, anti open-redirect)
        $redirect = $request->input('redirect');
        if ($redirect && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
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
