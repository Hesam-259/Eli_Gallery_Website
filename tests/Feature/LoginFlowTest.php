<?php

namespace Tests\Feature;

use App\Livewire\Store\Login;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Livewire\Livewire;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['eli.otp.test_code' => '123456']);
    }

    public function test_otp_request_and_verify_creates_customer_and_logs_in(): void
    {
        Livewire::test(Login::class)
            ->set('mobile', '۰۹۱۲۱۱۱۱۱۱۱')
            ->call('requestCode')
            ->assertHasNoErrors()
            ->assertSet('step', 'otp')
            ->set('code', '123456')
            ->call('verify')
            ->assertHasNoErrors()
            ->assertRedirect(route('account.dashboard'));

        $user = User::where('mobile', '09121111111')->first();
        $this->assertNotNull($user);
        $this->assertFalse($user->is_admin);
        $this->assertNotNull($user->profile);
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_code_is_rejected(): void
    {
        Livewire::test(Login::class)
            ->set('mobile', '09121222222')
            ->call('requestCode')
            ->set('code', '000000')
            ->call('verify')
            ->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_invalid_mobile_is_rejected(): void
    {
        Livewire::test(Login::class)
            ->set('mobile', '12345')
            ->call('requestCode')
            ->assertHasErrors('mobile');
    }

    public function test_admin_account_cannot_login_as_customer(): void
    {
        $this->seed(CoreSeeder::class);
        $admin = User::create(['name' => 'Admin', 'email' => 'x@eli.test', 'password' => 'Secret12345!', 'is_admin' => true, 'is_active' => true]);

        Livewire::test(Login::class)
            ->set('mobile', '09120000001')
            ->call('requestCode');
        $admin->update(['mobile' => '09120000001']);
        Livewire::test(Login::class)
            ->set('mobile', '09120000001')
            ->call('requestCode')
            ->set('code', '123456')
            ->call('verify')
            ->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_inactive_customer_cannot_login(): void
    {
        User::create(['mobile' => '09121333333', 'is_active' => false]);
        Livewire::test(Login::class)
            ->set('mobile', '09121333333')
            ->call('requestCode')
            ->set('code', '123456')
            ->call('verify')
            ->assertHasErrors('code');
        $this->assertGuest();
    }
}
