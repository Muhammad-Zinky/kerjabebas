<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $clientId = config('services.google.client_id');
        $clientSecret = config('services.google.client_secret');

        if (empty($clientId) || empty($clientSecret)) {
            return redirect()->route('login')
                ->withErrors(['google' => 'Konfigurasi Google OAuth (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET) belum diatur di .env.']);
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $role = $request->query('role');
        if (in_array($role, ['client', 'freelancer'], true)) {
            $request->session()->put('google_oauth_role', $role);
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => url(config('services.google.redirect')),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . $query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $expectedState = $request->session()->pull('google_oauth_state');
        $role = $request->session()->pull('google_oauth_role', 'freelancer');

        if (! $expectedState || ! hash_equals($expectedState, (string) $request->query('state'))) {
            return redirect()->route('login')
                ->withErrors(['google' => 'Sesi login Google tidak valid atau kedaluwarsa. Silakan coba lagi.']);
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('login')
                ->withErrors(['google' => 'Autentikasi Google dibatalkan.']);
        }

        $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $request->query('code'),
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => url(config('services.google.redirect')),
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenResponse->successful() || ! $tokenResponse->json('access_token')) {
            return redirect()->route('login')
                ->withErrors(['google' => 'Gagal menukarkan token dengan Google.']);
        }

        $userResponse = Http::withToken($tokenResponse->json('access_token'))
            ->get('https://openidconnect.googleapis.com/v1/userinfo');

        if (! $userResponse->successful()) {
            return redirect()->route('login')
                ->withErrors(['google' => 'Gagal mengambil data profil dari Google.']);
        }

        $googleUser = $userResponse->json();
        $googleId = (string) ($googleUser['sub'] ?? '');
        $email = Str::lower((string) ($googleUser['email'] ?? ''));

        if ($googleId === '' || $email === '') {
            return redirect()->route('login')
                ->withErrors(['google' => 'Data email dari akun Google tidak tersedia.']);
        }

        $user = User::query()
            ->where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if ($user) {
            $updates = [];
            if (! $user->google_id) {
                $updates['google_id'] = $googleId;
            }
            if (! $user->hasVerifiedEmail() && ($googleUser['email_verified'] ?? false)) {
                $updates['email_verified_at'] = now();
            }
            if ($updates !== []) {
                $user->update($updates);
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->intended(route('home'))
                ->with('status', 'Berhasil masuk dengan Google.');
        }

        $user = User::create([
            'name' => (string) ($googleUser['name'] ?? Str::before($email, '@')),
            'username' => $this->generateUniqueUsername($email),
            'email' => $email,
            'google_id' => $googleId,
            'email_verified_at' => ($googleUser['email_verified'] ?? false) ? now() : null,
            'password' => null,
            'role' => in_array($role, ['client', 'freelancer'], true) ? $role : 'freelancer',
            'karma_score' => 0,
            'daily_quota_remaining' => 5,
        ]);

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route('home')
            ->with('status', 'Akun berhasil dibuat menggunakan Google.');
    }

    private function generateUniqueUsername(string $email): string
    {
        $base = Str::of(Str::before($email, '@'))
            ->lower()
            ->replaceMatches('/[^a-z0-9_-]/', '_')
            ->trim('_')
            ->limit(24, '')
            ->toString();

        if ($base === '') {
            $base = 'user';
        }

        $candidate = $base;
        $counter = 1;

        while (User::where('username', $candidate)->exists()) {
            $suffix = (string) $counter;
            $candidate = Str::limit($base, 31 - strlen($suffix), '') . '_' . $suffix;
            $counter++;
        }

        return $candidate;
    }
}
