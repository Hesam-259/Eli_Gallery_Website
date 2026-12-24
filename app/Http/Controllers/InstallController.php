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
        return storage_path('app/installed.lock');
    }

    private function expectedKey(): ?string
    {
        $key = config('eli.install_key') ?: env('INSTALL_KEY');

        return $key ? (string) $key : null;
    }

    public function index(Request $request)
    {
        $installed = file_exists($this->lockPath());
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
        $installed = file_exists($this->lockPath());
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

        if ($mode === 'upgrade') {
            if (! $installed) {
                return response()->view('install.result', ['status' => 'error', 'message' => 'برنامه هنوز نصب نشده است.'], 400);
            }
            try {
                Artisan::call('migrate', ['--force' => true]);
                Artisan::call('eli:cache');
                $output = trim(Artisan::output());

                return view('install.result', ['status' => 'success', 'message' => 'به‌روزرسانی پایگاه داده با موفقیت انجام شد.', 'details' => $output]);
            } catch (\Throwable $e) {
                Log::error('Upgrade failed: '.$e->getMessage());

                return response()->view('install.result', ['status' => 'error', 'message' => 'به‌روزرسانی ناموفق بود. گزارش خطا در لاگ ثبت شد.'], 500);
            }
        }

        $data = $request->validate([
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email', 'max:190'],
            'admin_mobile' => ['nullable', 'string', 'max:20'],
            'admin_password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        // 1. Validate DB connection
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'اتصال به پایگاه داده برقرار نشد. اطلاعات DB در فایل .env را بررسی کنید.'], 400);
        }

        // 2. Generate APP_KEY if missing
        try {
            $this->ensureAppKey();
        } catch (\Throwable $e) {
            return response()->view('install.result', ['status' => 'error', 'message' => 'تولید APP_KEY ناموفق بود: '.$e->getMessage()], 500);
        }

        // 3. Migrate + core seed
        try {
            Artisan::call('migrate', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\CoreSeeder', '--force' => true]);
        } catch (\Throwable $e) {
            Log::error('Install migration failed: '.$e->getMessage());

            return response()->view('install.result', ['status' => 'error', 'message' => 'اجرای ساختار پایگاه داده ناموفق بود. جزئیات در storage/logs ثبت شد.'], 500);
        }

        // 4. Create first super administrator
        try {
            $role = Role::where('slug', 'super-admin')->first();
            $admin = User::create([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'mobile' => $data['admin_mobile'] ?: null,
                'password' => Hash::make($data['admin_password']),
                'role_id' => $role?->id,
                'is_admin' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Install admin creation failed: '.$e->getMessage());

            return response()->view('install.result', ['status' => 'error', 'message' => 'ساخت حساب مدیر ناموفق بود. اگر این مرحله قبلا انجام شده، از صفحه ورود مدیر استفاده کنید.'], 500);
        }

        // 5. Lock the installer. If the lock cannot be written and verified, fail closed:
        // remove the freshly created admin so the installer cannot remain open with a usable account.
        $lockPath = $this->lockPath();
        $lockPayload = json_encode(['installed_at' => now()->toIso8601String(), 'version' => config('app.version', '1.0.1')]);
        $written = @file_put_contents($lockPath, $lockPayload, LOCK_EX);
        clearstatcache(true, $lockPath);
        if ($written === false || ! is_file($lockPath) || filesize($lockPath) !== strlen($lockPayload) || @file_get_contents($lockPath) !== $lockPayload) {
            Log::critical('Installer lock could not be written: '.$lockPath);
            try {
                $admin->delete();
            } catch (\Throwable) {
            }

            return response()->view('install.result', ['status' => 'error', 'message' => 'نصب کامل نشد: فایل قفل نصب‌کننده در storage/app/installed.lock قابل ایجاد یا تایید نبود. دسترسی نوشتن storage/app را بررسی کنید و سپس دوباره تلاش کنید.'], 500);
        }

        return view('install.result', [
            'status' => 'success',
            'message' => 'نصب الی گالری با موفقیت انجام شد.',
            'details' => "برای امنیت، فایل‌های مربوط به نصب‌کننده (مسیر /install) دیگر در دسترس نیستند. توصیه می‌شود مسیر نصب را از routes/web.php حذف یا با .htaccess مسدود کنید.\nآدرس پنل مدیریت: ".url('/admin/login')."\nایمیل مدیر: ".$data['admin_email'],
        ]);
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
