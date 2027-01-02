<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Login aplikasi Reader lewat "Authorization: Bearer". Token yang 180 hari tak dipakai hangus. */
class ReaderToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $row = $token ? DB::table('reader_tokens')->where('token_hash', hash('sha256', $token))
            ->where('last_used_at', '>', now()->subDays(180))->first() : null;
        $user = $row ? User::find($row->user_id) : null;

        if (! $user) {
            return response()->json(['message' => 'Silakan masuk lagi.'], 401);
        }
        if (now()->subHour()->gt($row->last_used_at)) {
            DB::table('reader_tokens')->where('id', $row->id)->update(['last_used_at' => now()]);
        }
        Auth::setUser($user);

        return $next($request);
    }
}
