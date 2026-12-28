<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserSession;
use App\Services\DynamicConfigService;
use App\Services\SessionMonitorService;
use App\Services\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class AuthController extends Controller
{
    public function showLogin(TurnstileService $turnstile)
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        $tz = trim((string) kdkmp_setting('timezone', 'Asia/Jakarta')) ?: 'Asia/Jakarta';
        $tzLabel = match ($tz) {
            'Asia/Jakarta' => 'WIB',
            'Asia/Makassar' => 'WITA',
            'Asia/Jayapura' => 'WIT',
            default => $tz,
        };

        return view('auth.login', [
            'turnstileActive' => $turnstile->isActive(),
            'turnstileSiteKey' => $turnstile->getSiteKey(),
            'turnstileTheme' => $turnstile->getTheme(),
            'serverEpochMs' => now($tz)->getTimestampMs(),
            'serverTimezone' => $tz,
            'serverTzLabel' => $tzLabel,
        ]);
    }

    public function login(Request $request, SessionMonitorService $monitor, TurnstileService $turnstile)
    {
        // Lapis 1: Honeypot anti-bot (tolak sebelum memanggil Cloudflare / mengecek password)
        if (trim((string) $request->input('website_url_hp', '')) !== '') {
            return back()
                ->withInput($request->only('login', 'remember'))
                ->with('error', 'Permintaan masuk tidak dapat diproses. Silakan coba kembali.');
        }

        $credentials = $request->validate([
            'login' => 'required|string|max:120',
            'password' => 'required|string',
        ], [
            'login.required' => 'Email atau Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $ip = (string) ($request->ip() ?: '0.0.0.0');
        $loginKeyRaw = mb_strtolower(trim($credentials['login']));

        // Lapis 2: Rate Limiter berlapis dinamis (Username+IP & IP)
        $rl = $turnstile->rateLimitConfig();
        $accountKey = 'login-fail:acc:'.sha1($loginKeyRaw.'|'.$ip);
        $ipKey = 'login-fail:ip:'.sha1($ip);
        $decaySeconds = $rl['decay_minutes'] * 60;

        if ($rl['enabled']) {
            if (RateLimiter::tooManyAttempts($ipKey, $rl['max_ip'])) {
                $wait = RateLimiter::availableIn($ipKey);

                return back()
                    ->withInput($request->only('login', 'remember'))
                    ->with('error', "Terlalu banyak percobaan masuk dari jaringan ini. Silakan coba lagi dalam {$wait} detik.");
            }

            if (RateLimiter::tooManyAttempts($accountKey, $rl['max_user'])) {
                $wait = RateLimiter::availableIn($accountKey);

                return back()
                    ->withInput($request->only('login', 'remember'))
                    ->with('error', "Terlalu banyak percobaan masuk gagal. Silakan tunggu {$wait} detik sebelum mencoba kembali.");
            }
        }

        // Lapis 3: Cloudflare Turnstile ketat (auto-bypass jika OFF atau key kosong)
        if ($turnstile->isActive()) {
            $token = (string) $request->input('cf-turnstile-response', '');
            $verify = $turnstile->verifyToken($token, $ip, $request->getHost());
            if (! $verify['ok']) {
                return back()
                    ->withInput($request->only('login', 'remember'))
                    ->with('error', $verify['message']);
            }
        }

        $loginField = filter_var($credentials['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($loginField, $credentials['login'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            if ($rl['enabled']) {
                RateLimiter::hit($accountKey, $decaySeconds);
                RateLimiter::hit($ipKey, $decaySeconds);
            }

            return back()
                ->withInput($request->only('login', 'remember'))
                ->with('error', 'Email/Username atau kata sandi salah.');
        }

        if (! $user->is_active) {
            return back()
                ->withInput($request->only('login'))
                ->with('error', 'Akun Anda berstatus non-aktif. Hubungi Manajer Gerai.');
        }

        RateLimiter::clear($accountKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $monitor->recordHeartbeat($user, $request, 'Beranda');

        return redirect()->intended(route('dashboard'))
            ->with('success', "Selamat datang kembali, {$user->name}!");
    }

    public function logout(Request $request)
    {
        $sessionId = $request->session()->getId();
        if ($sessionId) {
            UserSession::where('session_id', $sessionId)->delete();
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'Anda telah keluar dari sistem.');
    }

    public function showForgotPassword(TurnstileService $turnstile)
    {
        return view('auth.forgot-password', [
            'turnstileActive' => $turnstile->isActive(),
            'turnstileSiteKey' => $turnstile->getSiteKey(),
            'turnstileTheme' => $turnstile->getTheme(),
        ]);
    }

    public function sendResetLink(Request $request, DynamicConfigService $configService, TurnstileService $turnstile)
    {
        // Lapis 1: Honeypot anti-bot
        if (trim((string) $request->input('website_url_hp', '')) !== '') {
            return back()
                ->withInput($request->only('email'))
                ->with('error', 'Permintaan reset kata sandi tidak dapat diproses. Silakan coba kembali.');
        }

        $validated = $request->validate([
            'email' => 'required|email|max:150',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $ip = (string) ($request->ip() ?: '0.0.0.0');
        $emailKeyRaw = mb_strtolower(trim($validated['email']));

        // Lapis 2: Rate Limiter berlapis dinamis (Email+IP & IP) mengikuti /pengaturan?tab=keamanan
        $rl = $turnstile->rateLimitConfig();
        $accountKey = 'forgot-fail:acc:'.sha1($emailKeyRaw.'|'.$ip);
        $ipKey = 'forgot-fail:ip:'.sha1($ip);
        $decaySeconds = $rl['decay_minutes'] * 60;

        if ($rl['enabled']) {
            if (RateLimiter::tooManyAttempts($ipKey, $rl['max_ip'])) {
                $wait = RateLimiter::availableIn($ipKey);

                return back()
                    ->withInput($request->only('email'))
                    ->with('error', "Terlalu banyak permintaan reset kata sandi dari jaringan ini. Silakan coba lagi dalam {$wait} detik.");
            }

            if (RateLimiter::tooManyAttempts($accountKey, $rl['max_user'])) {
                $wait = RateLimiter::availableIn($accountKey);

                return back()
                    ->withInput($request->only('email'))
                    ->with('error', "Terlalu banyak permintaan reset kata sandi. Silakan tunggu {$wait} detik sebelum mencoba kembali.");
            }

            RateLimiter::hit($accountKey, $decaySeconds);
            RateLimiter::hit($ipKey, $decaySeconds);
        }

        // Lapis 3: Cloudflare Turnstile (action = forgot_password; auto-bypass jika OFF atau key kosong)
        if ($turnstile->isActive()) {
            $token = (string) $request->input('cf-turnstile-response', '');
            $verify = $turnstile->verifyToken($token, $ip, $request->getHost(), 'forgot_password');
            if (! $verify['ok']) {
                return back()
                    ->withInput($request->only('email'))
                    ->with('error', $verify['message']);
            }
        }

        $user = User::where('email', $validated['email'])->first();

        if (! $user) {
            return back()->withInput($request->only('email'))->with('error', 'Email tidak terdaftar pada sistem.');
        }

        $configService->applyRuntimeConfig();
        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($token), 'created_at' => now()]
        );

        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);
        $geraiName = $configService->get('gerai_name', 'KDKMP Desa Lawatan');

        try {
            Mail::send([], [], function ($message) use ($user, $resetUrl, $geraiName) {
                $message->to($user->email, $user->name)
                    ->subject("Reset Kata Sandi - {$geraiName}")
                    ->html(
                        "<div style='font-family:sans-serif;max-width:520px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px'>"
                        ."<h2 style='color:#134E5E;margin-top:0'>Reset Kata Sandi</h2>"
                        ."<p>Halo <strong>{$user->name}</strong>,</p>"
                        ."<p>Kami menerima permintaan reset kata sandi untuk akun Anda di <strong>{$geraiName}</strong>.</p>"
                        ."<p style='margin:24px 0'><a href='{$resetUrl}' style='background:#134E5E;color:#fff;padding:12px 20px;text-decoration:none;border-radius:8px;font-weight:bold'>Atur Ulang Kata Sandi</a></p>"
                        ."<p style='font-size:12px;color:#64748b'>Jika Anda tidak merasa meminta reset password, abaikan email ini. Tautan berlaku selama 60 menit.</p>"
                        .'</div>'
                    );
            });

            return back()->with('success', 'Tautan reset kata sandi telah dikirim ke email Anda melalui SMTP.');
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal mengirim email SMTP: '.\App\Services\SecuritySanitizer::friendlyError($e, 'Pastikan konfigurasi SMTP di Master Pengaturan sudah benar.'));
        }
    }

    public function showResetPassword(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $request->email)->first();
        if (! $record || ! Hash::check($request->token, $record->token)) {
            return back()->with('error', 'Token reset kata sandi tidak valid atau sudah kedaluwarsa.');
        }

        $user = User::where('email', $request->email)->first();
        if (! $user) {
            return back()->with('error', 'Pengguna tidak ditemukan.');
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
        ])->save();
        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        return redirect()->route('login')->with('success', 'Kata sandi berhasil diperbarui. Silakan masuk.');
    }

    public function heartbeat(Request $request, SessionMonitorService $monitor)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['ok' => false], 401);
        }

        $session = $monitor->recordHeartbeat(
            $user,
            $request,
            $request->input('page_title'),
            $request->input('network_type')
        );

        if ($session && $session->force_logout) {
            return response()->json(['ok' => false, 'force_logout' => true], 401);
        }

        $online = $monitor->getOnlineSessions(5)->map(fn ($s) => [
            'id' => $s->id,
            'session_id' => $s->session_id,
            'is_current' => $s->session_id === $request->session()->getId(),
            'user_name' => $s->user?->name ?? 'User',
            'jabatan' => $s->user?->role_jabatan ?? '-',
            'page_title' => $s->current_page_title ?: 'Beranda',
            'ip_address' => $s->ip_address,
            'isp_name' => $s->isp_name ?: ($s->user?->last_isp ?? 'Tidak Terdeteksi'),
            'connection_type' => $s->connection_type ?: ($s->network_type ?: 'Lokal'),
            'device' => trim("{$s->device_type} · {$s->os_name} / {$s->browser_name}"),
            'network_type' => $s->network_type,
            'last_seen' => $s->last_heartbeat_at?->diffForHumans(),
            'status_label' => 'Online',
        ]);

        return response()->json([
            'ok' => true,
            'online_count' => $online->count(),
            'sessions' => $online->values(),
        ]);
    }

    public function forceLogoutSession(Request $request, UserSession $userSession)
    {
        if (! $request->user()->isManager()) {
            abort(403);
        }

        $userSession->update(['force_logout' => true]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Sesi berhasil diputus paksa.']);
        }

        return back()->with('success', 'Sesi perangkat berhasil diputus paksa.');
    }

    public function maintenanceBypass(Request $request, DynamicConfigService $configService, string $token)
    {
        $expected = (string) $configService->get('maintenance_bypass_token', '');
        if ($expected !== '' && hash_equals($expected, $token)) {
            return redirect()->route('login')
                ->cookie('kdkmp_bypass', $token, 180)
                ->with('info', 'Mode bypass maintenance aktif untuk sesi Anda.');
        }

        abort(403, 'Token bypass tidak valid.');
    }
}
