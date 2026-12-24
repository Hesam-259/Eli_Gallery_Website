<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class InstallerSafetyTest extends TestCase
{
    private string $lockPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lockPath = storage_path('app/install-test-'.bin2hex(random_bytes(6)).'.lock');
        config(['eli.install_lock_path' => $this->lockPath, 'eli.install_key' => 'test-install-key-123']);
    }

    protected function tearDown(): void
    {
        @unlink($this->lockPath);
        @unlink($this->lockPath.'.installing');
        foreach (glob($this->lockPath.'.tmp.*') ?: [] as $tmp) {
            @unlink($tmp);
        }
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'install_key' => 'test-install-key-123',
            'admin_name' => 'مدیر اصلی', 'admin_email' => 'owner@eli.test', 'admin_mobile' => '09120000009',
            'admin_password' => 'Owner@123456', 'admin_password_confirmation' => 'Owner@123456',
        ], $overrides);
    }

    public function test_failed_migration_stops_installation_without_admin_or_lock(): void
    {
        Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andReturn(1);
        Artisan::shouldReceive('output')->andReturn('SQLSTATE[HY000] database secret details');

        $response = $this->post('/install', $this->payload());
        $response->assertStatus(500);
        $response->assertDontSee('SQLSTATE');
        $response->assertDontSee('secret details');
        $this->assertFileDoesNotExist($this->lockPath);
        $this->assertNull(User::where('email', 'owner@eli.test')->first());
    }

    public function test_failed_seed_stops_installation_without_admin_or_lock(): void
    {
        Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andReturn(0);
        Artisan::shouldReceive('output')->andReturn('migrated');
        Artisan::shouldReceive('call')->once()->with('db:seed', ['--class' => 'Database\\Seeders\\CoreSeeder', '--force' => true])->andReturn(1);
        Artisan::shouldReceive('output')->andReturn('seeder failed secret');

        $response = $this->post('/install', $this->payload());
        $response->assertStatus(500);
        $response->assertDontSee('seeder failed secret');
        $this->assertFileDoesNotExist($this->lockPath);
        $this->assertNull(User::where('email', 'owner@eli.test')->first());
    }

    public function test_lock_write_failure_removes_partial_lock_no_admin_and_allows_retry(): void
    {
        // A directory at the lock path makes the atomic rename fail after the
        // mutex was acquired, exercising the lock failure cleanup branch.
        mkdir($this->lockPath);

        $response = $this->post('/install', $this->payload());
        $response->assertStatus(500);
        $response->assertSee('قفل');
        $this->assertNull(User::where('email', 'owner@eli.test')->first());
        $this->assertSame([], glob($this->lockPath.'.tmp.*') ?: [], 'Temporary lock file must be cleaned up');

        // Safe retry after the blocker is removed.
        rmdir($this->lockPath);
        $retry = $this->post('/install', $this->payload());
        $retry->assertOk();
        $this->assertFileExists($this->lockPath);
        $payload = json_decode((string) file_get_contents($this->lockPath), true);
        $this->assertIsArray($payload);
        $this->assertArrayHasKey('installed_at', $payload);
        $this->assertNotNull(User::where('email', 'owner@eli.test')->where('is_admin', true)->first());
    }

    public function test_concurrent_installation_request_is_rejected_by_mutex(): void
    {
        $mutexPath = $this->lockPath.'.installing';
        $handle = fopen($mutexPath, 'c');
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        try {
            $response = $this->post('/install', $this->payload());
            $response->assertStatus(409);
            $this->assertFileDoesNotExist($this->lockPath);
            $this->assertNull(User::where('email', 'owner@eli.test')->first());
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_installed_store_cannot_be_reinstalled_through_normal_mode(): void
    {
        file_put_contents($this->lockPath, json_encode(['installed_at' => now()->toIso8601String()]));
        $this->post('/install', $this->payload())->assertStatus(410);
        $this->get('/install')->assertStatus(410);
        $this->assertNull(User::where('email', 'owner@eli.test')->first());
    }

    public function test_upgrade_mode_checks_every_artisan_exit_code(): void
    {
        file_put_contents($this->lockPath, json_encode(['installed_at' => now()->toIso8601String()]));

        Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andReturn(1);
        Artisan::shouldReceive('output')->andReturn('migrate failed');
        $this->post('/install', ['mode' => 'upgrade', 'install_key' => 'test-install-key-123'])->assertStatus(500);
    }

    public function test_upgrade_mode_fails_when_cache_command_fails(): void
    {
        file_put_contents($this->lockPath, json_encode(['installed_at' => now()->toIso8601String()]));

        Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('eli:cache', [])->andReturn(1);
        Artisan::shouldReceive('output')->andReturn('cache failed');
        $this->post('/install', ['mode' => 'upgrade', 'install_key' => 'test-install-key-123'])->assertStatus(500);
    }
}
