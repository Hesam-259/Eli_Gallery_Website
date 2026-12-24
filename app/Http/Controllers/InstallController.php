<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class InstallController extends Controller
{
    private function lockPath(): string
    {
        return (string) (config('eli.install_lock_path') ?: storage_path('app/installed.lock'));
    }

    private function expectedKey(): ?string
    {
        $key = config('eli.install_key') ?: env('INSTALL_KEY');

        return $key ? (string) $key : null;
    }

    private function installed(): bool
    {
        clearstatcache(true, $this->lockPath());

        return is_file($this->lockPath());
    }

    /**
     * Run an Artisan command and check its exit code. Returns [ok, output].
     *
     * @return array{ok:bool, output:string, exit:int}
     */
    private function runArtisan(string $command, array $parameters = []): array
    {
        try {
            $exit = (int) Artisan::call($command, $parameters);
            $output = trim((string) Artisan::output());
        } catch (\Throwable $e) {
            Log::error('Installer Artisan command threw', [
                'command' => $command,
                'exception' => get_class($e),
                'message' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return ['ok' => false, 'output' => '', 'exit' => 1];
        }
        if ($exit !== 0) {
            // Server-side diagnostics only; never shown to public users.
            Log::error('Installer Artisan command failed', [
                'command' => $command,
                'exit' => $exit,
                'output' => mb_substr($output, 0, 1500),
            ]);
        }

        return ['ok' => $exit === 0, 'output' => $output, 'exit' => $exit];
    }

    public function index(Request $request)
    {
        $installed = $this->installed();
        $mode = $request->query('mode') === 'upgrade' && $installed ? 'upgrade' : 'install';
        if ($installed && $mode !== 'upgrade') {
            return response()->view('install.result', ['status' => 'blocked', 'message' => 'نصب قبلا انجام شده است. برای امنیت بیشتر، فایل‌های نصب‌کننده را از سرور حذف کنید.'], 410);
        }
        if (! $this->expectedKey()) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'کلید نصب (INSTALL_KEY) در فایل .env تعریف نشده است. یک مقدار تصادفی طولانی در .env قرار دهید و صفحه را تازه کنید.'], 503);
        }

        return view('install.index', ['installed' => $installed, 'mode' => $mode, 'requirements' => $this->requirements()]);
    }

    public function store(Request $request)
    {
        $installed = $this->installed();
        $mode = $request->input('mode') === 'upgrade' && $installed ? 'upgrade' : 'install';
        if ($installed && $mode !== 'upgrade') {
            return response()->view('install.result', ['status' => 'blocked', 'message' => 'نصب قبلا انجام شده است.'], 410);
        }
        $expected = $this->expectedKey();
        if (! $expected) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'کلید نصب در .env تعریف نشده است.'], 503);
        }
        $key = (string) $request->input('install_key', '');
        if (! hash_equals($expected, $key)) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'کلید نصب نادرست است.'], 403);
        }

        if ($mode === 'upgrade' && ! $installed) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'برنامه هنوز نصب نشده است.'], 400);
        }

        $data = null;
        if ($mode !== 'upgrade') {
            $data = $request->validate([
                'admin_name' => ['required', 'string', 'max:100'],
                'admin_email' => ['required', 'email', 'max:190'],
                'admin_mobile' => ['nullable', 'string', 'max:20'],
                'admin_password' => ['required', 'string', 'min:10', 'confirmed'],
            ]);
        }

        // Non-blocking exclusive lock prevents concurrent installation requests.
        $mutexPath = $this->lockPath().'.installing';
        $mutex = @fopen($mutexPath, 'c');
        if (! $mutex || ! flock($mutex, LOCK_EX | LOCK_NB)) {
            if ($mutex) {
                fclose($mutex);
            }

            return response()->view('install.result', ['status' => 'error', 'message' => 'درخواست نصب دیگری در حال اجرا است. چند لحظه بعد دوباره تلاش کنید.'], 409);
        }

        try {
            // Re-check after acquiring the mutex: another request may have installed.
            if ($this->installed() && $mode !== 'upgrade') {
                return response()->view('install.result', ['status' => 'blocked', 'message' => 'نصب قبلا انجام شده است.'], 410);
            }
            if ($mode === 'upgrade' && ! $this->installed()) {
                return response()->view('install.result', ['status' => 'error', 'message' => 'برنامه هنوز نصب نشده است.'], 400);
            }

            if ($mode === 'upgrade') {
                $migrate = $this->runArtisan('migrate', ['--force' => true]);
                if (! $migrate['ok']) {
                    return response()->view('install.result', ['status' => 'error', 'message' => 'به‌روزرسانی پایگاه داده ناموفق بود. گزارش خطا در لاگ سرور ثبت شد.'], 500);
                }
                $cache = $this->runArtisan('eli:cache');
                if (! $cache['ok']) {
                    return response()->view('install.result', ['status' => 'error', 'message' => 'پاک‌سازی/ساخت حافظه نهان ناموفق بود. گزارش خطا در لاگ سرور ثبت شد.'], 500);
                }

                return view('install.result', [
                    'status' => 'success',
                    'message' => 'به‌روزرسانی پایگاه داده با موفقیت انجام شد.',
                    'details' => trim($migrate['output']."\n".$cache['output']),
                ]);
            }

            // 1. Validate DB connection
            try {
                DB::connection()->getPdo();
            } catch (\Throwable $e) {
                Log::error('Installer DB connection failed: '.get_class($e));

                return response()->view('install.result', ['status' => 'error', 'message' => 'اتصال به پایگاه داده برقرار نشد. اطلاعات DB در فایل .env را بررسی کنید.'], 400);
            }

            // 2. Generate APP_KEY if missing
            try {
                $this->ensureAppKey();
            } catch (\Throwable $e) {
                Log::error('Installer APP_KEY failed: '.mb_substr($e->getMessage(), 0, 300));

                return response()->view('install.result', ['status' => 'error', 'message' => 'تولید APP_KEY ناموفق بود. مقدار APP_KEY را به صورت دستی در .env قرار دهید.'], 500);
            }

            // 3. Migrate + core seed. Stop immediately on any non-zero exit code.
            $migrate = $this->runArtisan('migrate', ['--force' => true]);
            if (! $migrate['ok']) {
                return response()->view('install.result', ['status' => 'error', 'message' => 'اجرای ساختار پایگاه داده ناموفق بود. جزئیات در storage/logs ثبت شد. هیچ حساب مدیری ساخته نشد.'], 500);
            }
            $seed = $this->runArtisan('db:seed', ['--class' => 'Database\\Seeders\\CoreSeeder', '--force' => true]);
            if (! $seed['ok']) {
                return response()->view('install.result', ['status' => 'error', 'message' => 'درج داده‌های پایه ناموفق بود. جزئیات در storage/logs ثبت شد. هیچ حساب مدیری ساخته نشد.'], 500);
            }

            // 4. Atomically write and verify the installation lock BEFORE creating
            // the administrator, so a lock failure never leaves a usable admin
            // behind an unguarded installer.
            $lockPath = $this->lockPath();
            $lockPayload = (string) json_encode([
                'installed_at' => now()->toIso8601String(),
                'version' => config('app.version', '1.0.1'),
            ]);
            $tmpPath = $lockPath.'.tmp.'.bin2hex(random_bytes(6));
            $written = @file_put_contents($tmpPath, $lockPayload, LOCK_EX);
            clearstatcache(true, $tmpPath);
            $lockOk = $written !== false
                && filesize($tmpPath) === strlen($lockPayload)
                && @file_get_contents($tmpPath) === $lockPayload
                && @rename($tmpPath, $lockPath);
            clearstatcache(true, $lockPath);
            if (! $lockOk || ! is_file($lockPath) || @file_get_contents($lockPath) !== $lockPayload) {
                @unlink($tmpPath);
                @unlink($lockPath);
                Log::critical('Installer lock could not be written or verified', ['path' => $lockPath]);

                return response()->view('install.result', ['status' => 'error', 'message' => 'نصب کامل نشد: فایل قفل نصب‌کننده در storage/app/installed.lock قابل ایجاد یا تایید نبود. دسترسی نوشتن storage/app را بررسی کنید و سپس دوباره تلاش کنید.'], 500);
            }

            // 5. Create the first super administrator.
            $admin = null;
            try {
                $role = Role::where('slug', 'super-admin')->first();
                if (! $role) {
                    throw new \RuntimeException('super-admin role missing');
                }
                $admin = User::create([
                    'name' => $data['admin_name'],
                    'email' => $data['admin_email'],
                    'mobile' => $data['admin_mobile'] ?: null,
                    'password' => Hash::make($data['admin_password']),
                    'role_id' => $role->id,
                    'is_admin' => true,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Installer admin creation failed: '.get_class($e).' '.mb_substr($e->getMessage(), 0, 300));
                // Remove the lock so installation can be retried safely.
                @unlink($lockPath);
                if ($admin && $admin->exists) {
                    try {
                        $admin->delete();
                    } catch (\Throwable) {
                    }
                }

                return response()->view('install.result', ['status' => 'error', 'message' => 'ساخت حساب مدیر ناموفق بود. نصب کامل نشد و امکان تلاش دوباره وجود دارد.'], 500);
            }

            return view('install.result', [
                'status' => 'success',
                'message' => 'نصب الی گالری با موفقیت انجام شد.',
                'details' => "برای امنیت، فایل‌های مربوط به نصب‌کننده (مسیر /install) دیگر در دسترس نیستند. توصیه می‌شود مسیر نصب را از routes/web.php حذف یا با .htaccess مسدود کنید.\nآدرس پنل مدیریت: ".url('/admin/login')."\nایمیل مدیر: ".$data['admin_email'],
            ]);
        } finally {
            @flock($mutex, LOCK_UN);
            @fclose($mutex);
        }
    }

    private function ensureAppKey(): void
    {
        if (config('app.key')) {
            return;
        }
        $key = 'base64:'.base64_encode(random_bytes(32));
        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            throw new \RuntimeException('فایل .env قابل نوشتن نیست. مقدار APP_KEY را به صورت دستی در .env قرار دهید.');
        }
        $contents = (string) file_get_contents($envPath);
        if (preg_match('/^APP_KEY=.*$/m', $contents)) {
            $contents = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $contents);
        } else {
            $contents .= "\nAPP_KEY=".$key."\n";
        }
        if (@file_put_contents($envPath, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('نوشتن فایل .env ناموفق بود. مقدار APP_KEY را به صورت دستی در .env قرار دهید.');
        }
        config(['app.key' => $key]);
    }

    private function requirements(): array
    {
        return [
            'PHP 8.3 یا بالاتر' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'افزونه PDO MySQL' => extension_loaded('pdo_mysql'),
            'افزونه Mbstring' => extension_loaded('mbstring'),
            'افزونه OpenSSL' => extension_loaded('openssl'),
            'افزونه GD' => extension_loaded('gd'),
            'افزونه Fileinfo' => extension_loaded('fileinfo'),
            'افزونه Zip' => extension_loaded('zip'),
            'قابل نوشتن بودن .env' => is_writable(base_path('.env')),
            'قابل نوشتن بودن storage' => is_writable(storage_path()),
            'قابل نوشتن بودن bootstrap/cache' => is_writable(base_path('bootstrap/cache')),
        ];
    }
}
