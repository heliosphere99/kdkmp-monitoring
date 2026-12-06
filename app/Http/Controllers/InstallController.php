<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\DynamicConfigService;
use App\Services\SecurityCryptoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;
use Throwable;

class InstallController extends Controller
{
    public function index(Request $request)
    {
        $step = (int) $request->query('step', 1);
        $step = max(1, min(3, $step));

        $checks = $this->runServerChecks();
        $allPassed = collect($checks['extensions'])->every('ok', true)
            && collect($checks['directories'])->every('ok', true)
            && $checks['php_ok'];

        return view('install.index', [
            'step' => $step,
            'checks' => $checks,
            'allPassed' => $allPassed,
            'envDb' => [
                'connection' => env('DB_CONNECTION', 'mysql'),
                'host' => env('DB_HOST', '127.0.0.1'),
                'port' => env('DB_PORT', '3306'),
                'database' => env('DB_DATABASE', 'kdkmp_monitoring'),
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', ''),
            ],
        ]);
    }

    public function saveDatabase(Request $request, DynamicConfigService $configService)
    {
        $data = $request->validate([
            'db_connection' => 'required|in:mysql,sqlite',
            'db_host' => 'nullable|string|max:120',
            'db_port' => 'nullable|string|max:10',
            'db_database' => 'nullable|string|max:120',
            'db_username' => 'nullable|string|max:120',
            'db_password' => 'nullable|string|max:255',
            'app_url' => 'nullable|url|max:255',
            'telegram_bot_token' => 'nullable|string|max:255',
            'telegram_chat_id' => 'nullable|string|max:100',
        ]);

        try {
            $baseEnv = [
                'APP_ENV' => 'production',
                'APP_DEBUG' => 'false',
                'APP_TIMEZONE' => 'Asia/Jakarta',
                'SESSION_DRIVER' => 'file',
                'CACHE_STORE' => 'file',
                'APP_URL' => $data['app_url'] ?: config('app.url'),
            ];
            if (! empty($data['telegram_bot_token'])) {
                $baseEnv['TELEGRAM_BOT_TOKEN'] = trim((string) $data['telegram_bot_token']);
            }
            if (! empty($data['telegram_chat_id'])) {
                $baseEnv['TELEGRAM_CHAT_ID'] = trim((string) $data['telegram_chat_id']);
            }

            if ($data['db_connection'] === 'mysql') {
                $host = $data['db_host'] ?: '127.0.0.1';
                $port = $data['db_port'] ?: '3306';
                $dbName = $data['db_database'] ?: 'kdkmp_monitoring';
                $user = $data['db_username'] ?: 'root';
                $pass = (string) ($data['db_password'] ?? '');

                $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

                $this->updateEnv(array_merge($baseEnv, [
                    'DB_CONNECTION' => 'mysql',
                    'DB_HOST' => $host,
                    'DB_PORT' => $port,
                    'DB_DATABASE' => $dbName,
                    'DB_USERNAME' => $user,
                    'DB_PASSWORD' => $pass,
                ]));

                config([
                    'database.default' => 'mysql',
                    'database.connections.mysql.host' => $host,
                    'database.connections.mysql.port' => $port,
                    'database.connections.mysql.database' => $dbName,
                    'database.connections.mysql.username' => $user,
                    'database.connections.mysql.password' => $pass,
                    'session.driver' => 'file',
                    'cache.default' => 'file',
                ]);
            } else {
                $sqlitePath = database_path('database.sqlite');
                if (! file_exists($sqlitePath)) {
                    @touch($sqlitePath);
                }

                $this->updateEnv(array_merge($baseEnv, [
                    'DB_CONNECTION' => 'sqlite',
                ]));

                config([
                    'database.default' => 'sqlite',
                    'database.connections.sqlite.database' => $sqlitePath,
                    'session.driver' => 'file',
                    'cache.default' => 'file',
                ]);
            }

            DB::purge();
            DB::reconnect();

            $currentKey = (string) (env('APP_KEY') ?: config('app.key'));
            if ($currentKey === '' || $currentKey === 'base64:Flu1uKgk9M6WgqMeb2JKwQ5p2o3mhE6eBer2i3nLeWU=') {
                Artisan::call('key:generate', ['--force' => true]);
            }

            if ($request->boolean('fresh_migrate')) {
                Artisan::call('migrate:fresh', ['--force' => true]);
            } else {
                $existingTables = \Illuminate\Support\Facades\Schema::getTableListing();
                if (! empty($existingTables) && ! in_array('app_settings', $existingTables, true)) {
                    return back()->withInput()->with('error', "Database '{$data['db_database']}' sudah berisi tabel aplikasi lama (".count($existingTables)." tabel). Gunakan nama database baru (misal: kdkmp_lawatan) agar data lama aman, atau centang opsi 'Reset tabel lama' jika ingin menimpa.");
                }
                Artisan::call('migrate', ['--force' => true]);
            }
            Artisan::call('db:seed', ['--force' => true]);

            $tgPairs = array_filter([
                'telegram_bot_token' => trim((string) ($data['telegram_bot_token'] ?? '')),
                'telegram_chat_id' => trim((string) ($data['telegram_chat_id'] ?? '')),
            ], fn ($v) => $v !== '');
            if (! empty($tgPairs)) {
                $configService->setMany($tgPairs, 'telegram');
            }

            return redirect()->route('install.index', ['step' => 3])
                ->with('success', 'Koneksi database berhasil, migrasi & seeder awal telah dijalankan.');
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'Gagal menghubungkan atau memigrasi database: '.$e->getMessage());
        }
    }

    public function createManager(Request $request, SecurityCryptoService $crypto)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'username' => 'required|string|alpha_dash|max:60|unique:users,username',
            'email' => 'required|email|max:120|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'no_pegawai' => 'nullable|string|max:40',
            'no_whatsapp' => 'nullable|string|max:30',
            'nik' => 'nullable|digits:16',
        ]);

        try {
            DB::beginTransaction();

            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role_jabatan' => 'Manajer',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            $noPegawai = $data['no_pegawai'] ?: 'KDKMP-001';
            $nik = $data['nik'] ?? null;

            Employee::create([
                'user_id' => $user->id,
                'no_pegawai' => $noPegawai,
                'jabatan' => 'Manajer',
                'is_active' => true,
                'tanggal_mulai_kerja' => now()->toDateString(),
                'nik_encrypted' => $nik ? $crypto->encrypt($nik) : null,
                'nik_hash' => $nik ? $crypto->hash($nik) : null,
                'nik_masked' => $nik ? $crypto->mask($nik) : null,
                'nama_lengkap' => $data['name'],
                'no_whatsapp' => $data['no_whatsapp'] ?? null,
                'email' => $data['email'],
            ]);

            DB::commit();

            $lockPayload = json_encode([
                'installed_at' => now()->toIso8601String(),
                'manager_email' => $user->email,
            ], JSON_PRETTY_PRINT);
            file_put_contents(storage_path('installed.lock'), $lockPayload);
            file_put_contents(public_path('installed.lock'), $lockPayload);

            return redirect()->route('login')
                ->with('success', 'Instalasi selesai! Akun Manajer utama berhasil dibuat. Silakan login.');
        } catch (Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal membuat akun Manajer: '.$e->getMessage());
        }
    }

    private function runServerChecks(): array
    {
        $uploadsDir = public_path('uploads');
        if (! is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0755, true);
        }

        $phpVersion = PHP_VERSION;
        $phpOk = version_compare($phpVersion, '8.2.0', '>=');

        $extensions = [];
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'fileinfo', 'gd', 'zip'] as $ext) {
            $extensions[] = [
                'name' => $ext,
                'ok' => extension_loaded($ext),
            ];
        }

        $directories = [];
        foreach ([
            'storage/' => storage_path(),
            'bootstrap/cache/' => base_path('bootstrap/cache'),
            'public/uploads/' => public_path('uploads'),
        ] as $label => $path) {
            $directories[] = [
                'name' => $label,
                'ok' => is_dir($path) && is_writable($path),
            ];
        }

        return [
            'php_version' => $phpVersion,
            'php_ok' => $phpOk,
            'extensions' => $extensions,
            'directories' => $directories,
        ];
    }

    private function updateEnv(array $values): void
    {
        $envPath = base_path('.env');
        if (! file_exists($envPath) && file_exists(base_path('.env.example'))) {
            copy(base_path('.env.example'), $envPath);
        }

        $content = file_exists($envPath) ? file_get_contents($envPath) : '';

        foreach ($values as $key => $val) {
            $escaped = str_contains((string) $val, ' ') || str_contains((string) $val, '#')
                ? '"'.str_replace('"', '\"', (string) $val).'"'
                : (string) $val;

            if (preg_match("/^#?\s*{$key}=.*$/m", $content)) {
                $content = preg_replace("/^#?\s*{$key}=.*$/m", "{$key}={$escaped}", $content);
            } else {
                $content .= "\n{$key}={$escaped}";
            }
        }

        file_put_contents($envPath, $content);
    }
}
