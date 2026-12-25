<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceSessionSecurity;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsurePermission;
use App\Jobs\ProcessCampaignRecipients;
use App\Livewire\Admin\Customers;
use App\Livewire\Admin\Marketing;
use App\Livewire\Admin\Reports;
use App\Livewire\Admin\Support;
use App\Livewire\Store\Login;
use App\Livewire\Store\NewsletterForm;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\CustomerProfile;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\OtpCode;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Role;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\CartService;
use App\Services\OtpService;
use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSender;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class V104HardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@eli.test')->firstOrFail();
    }

    private function staffWith(array $permissions): User
    {
        $role = Role::create(['name' => 'نقش تست', 'slug' => 'test-role-'.uniqid(), 'description' => 'test', 'is_system' => false]);
        $role->permissions()->sync(Permission::whereIn('slug', $permissions)->pluck('id')->all());
        $user = User::create([
            'name' => 'کارمند تست', 'mobile' => '0912'.random_int(1000000, 9999999), 'email' => uniqid().'@eli.test',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_admin' => true, 'is_active' => true,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function productWithoutVariant(): Product
    {
        return Product::create([
            'name' => 'محصول بدون تنوع تست', 'slug' => 'no-variant-'.uniqid(), 'price' => 500000,
            'gender' => 'women', 'is_active' => true, 'published_at' => now(),
        ]);
    }

    private function assertDenied(callable $callback): void
    {
        $component = $callback();
        try {
            $component->assertForbidden();
        } catch (\Throwable) {
            $component->assertNotFound();
        }
        $this->addToAssertionCount(1);
    }

    public function test_admin_and_permission_middleware_are_persistent_for_livewire_updates(): void
    {
        $persistent = Livewire::getPersistentMiddleware();
        $this->assertContains(EnsureAdmin::class, $persistent);
        $this->assertContains(EnsurePermission::class, $persistent);
        $this->assertContains(EnforceSessionSecurity::class, $persistent);
    }

    public function test_guest_and_customer_cannot_reach_admin_routes(): void
    {
        $this->get(route('admin.customers'))->assertRedirect(route('admin.login'));

        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($customer)->get(route('admin.customers'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.reports'))->assertForbidden();
    }

    public function test_customer_module_requires_view_permission_and_cannot_target_admin_accounts(): void
    {
        $target = User::where('mobile', '09120000000')->firstOrFail();

        // No customers.view permission at all.
        $this->staffWith(['dashboard.view']);
        $this->assertDenied(fn () => Livewire::test(Customers::class)->call('select', $target->id));

        // Staff with customers.view can read customers, but not admin accounts.
        $reader = $this->staffWith(['customers.view']);
        Livewire::actingAs($reader)->test(Customers::class)->call('select', $target->id)->assertOk();
        $this->assertDenied(fn () => Livewire::actingAs($reader)->test(Customers::class)->call('select', $this->admin()->id));

        // Revoking the permission mid-session takes effect immediately.
        $reader->role->permissions()->detach(Permission::where('slug', 'customers.view')->value('id'));
        $this->assertDenied(fn () => Livewire::actingAs($reader->fresh())->test(Customers::class)->call('select', $target->id));
    }

    public function test_view_permissions_allow_reading_but_never_mutation(): void
    {
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        $conv = SupportConversation::create(['user_id' => $customer->id, 'subject' => 'تست', 'status' => 'open', 'last_message_at' => now()]);
        SupportMessage::create(['conversation_id' => $conv->id, 'sender_type' => 'customer', 'sender_id' => $customer->id, 'body' => 'متن محرمانه مشتری', 'created_at' => now()]);

        // support.view can open and read but cannot reply or change status.
        $supportReader = $this->staffWith(['dashboard.view', 'support.view']);
        Livewire::actingAs($supportReader)->test(Support::class)->call('select', $conv->id)->assertOk()->assertSee('متن محرمانه مشتری');
        $this->assertDenied(fn () => Livewire::actingAs($supportReader)->test(Support::class)->call('select', $conv->id)->set('body', 'پاسخ')->call('send'));
        $this->assertDenied(fn () => Livewire::actingAs($supportReader)->test(Support::class)->call('select', $conv->id)->call('setStatus', 'resolved'));

        // marketing.view can browse tabs but cannot create or toggle.
        $marketingReader = $this->staffWith(['marketing.view']);
        Livewire::actingAs($marketingReader)->test(Marketing::class)->call('setTab', 'campaigns')->assertOk();
        $this->assertDenied(fn () => Livewire::actingAs($marketingReader)->test(Marketing::class)->call('create'));
        $this->assertDenied(fn () => Livewire::actingAs($marketingReader)->test(Marketing::class)->call('toggle', 'coupon', 1));
    }

    public function test_reports_export_requires_dedicated_permission_and_rejects_unknown_types(): void
    {
        // Analyst has reports.view but not reports.export.
        $analystRole = Role::where('slug', 'analyst')->firstOrFail();
        $analyst = User::create([
            'name' => 'تحلیل‌گر', 'mobile' => '09127770001', 'email' => 'analyst-v104@eli.test',
            'password' => bcrypt('password123'), 'role_id' => $analystRole->id, 'is_admin' => true, 'is_active' => true,
        ]);
        $this->actingAs($analyst);
        try {
            (new Reports)->export('customers');
            $this->fail('Export without reports.export must be forbidden');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->actingAs($this->admin());
        try {
            (new Reports)->export('../../etc/passwd');
            $this->fail('Unknown export type must be rejected');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        $exporter = $this->staffWith(['reports.view', 'reports.export']);
        $response = (new Reports)->export('orders');
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
    }

    public function test_newsletter_tokens_are_stored_hashed_get_is_safe_and_post_is_idempotent(): void
    {
        Mail::fake();
        Livewire::test(NewsletterForm::class)->set('email', 'Hashed@ELI.test')->call('subscribe')->assertHasNoErrors();
        $subscriber = NewsletterSubscriber::where('email', 'hashed@eli.test')->firstOrFail();
        // Double opt-in: not active until the mailbox owner confirms, and no plaintext token is stored.
        $this->assertFalse((bool) $subscriber->is_active);
        $this->assertSame('pending', $subscriber->status);
        $this->assertNull($subscriber->getRawOriginal('token'));
        $this->assertNull($subscriber->getRawOriginal('token_hash'));
        $this->assertNotNull($subscriber->getRawOriginal('confirmation_token_hash'));
        Mail::assertNothingSent(); // Mail::fake intercepts raw mail; delivery is covered in NewsletterDoubleOptinTest.
        $subscriber->forceFill(['is_active' => true, 'status' => 'active', 'confirmed_at' => now(), 'confirmation_token_hash' => null])->save();

        // Campaign recipient token maps back to the subscriber and POST unsubscribes.
        $token = str_repeat('A1B2C3D4', 6);
        CampaignRecipient::create([
            'campaign_id' => Campaign::create(['name' => 'x', 'channel' => 'email', 'segment' => 'newsletter', 'body' => 'body', 'status' => 'sent'])->id,
            'recipient_key' => 'email:hashed@eli.test', 'email' => 'hashed@eli.test',
            'unsubscribe_token' => $token, 'channel' => 'email', 'status' => 'sent',
        ]);

        $this->get(route('newsletter.unsubscribe', $token))->assertOk()->assertSee('تایید و لغو عضویت');
        $this->assertTrue((bool) $subscriber->fresh()->is_active);
        $this->post(route('newsletter.unsubscribe.post', $token))->assertOk()->assertSee('لغو شد');
        $this->assertFalse((bool) $subscriber->fresh()->is_active);
        $this->assertSame('unsubscribed', $subscriber->fresh()->status);
        // Repeating the POST is harmless.
        $this->post(route('newsletter.unsubscribe.post', $token))->assertOk()->assertSee('لغو شد');
    }

    public function test_sms_consent_revoked_after_campaign_creation_is_suppressed_not_sent(): void
    {
        config(['queue.default' => 'database', 'eli.sms.driver' => 'array']);
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        CustomerProfile::updateOrCreate(['user_id' => $customer->id], ['marketing_opt_in' => true]);

        $campaign = Campaign::create(['name' => 'کمپین رضایت', 'channel' => 'sms', 'segment' => 'all', 'body' => 'متن تبلیغاتی', 'status' => 'draft']);
        Livewire::actingAs($this->admin())->test(Marketing::class)->call('setTab', 'campaigns')->call('sendCampaign', $campaign->id);
        $recipient = CampaignRecipient::where('campaign_id', $campaign->id)->where('mobile', $customer->mobile)->firstOrFail();
        $this->assertSame('pending', $recipient->status);

        // Consent is revoked between list creation and worker execution.
        CustomerProfile::where('user_id', $customer->id)->update(['marketing_opt_in' => false]);

        $sms = new class extends SmsManager
        {
            public int $calls = 0;

            public function driver(?string $name = null): SmsSender
            {
                $self = $this;

                return new class($self) implements SmsSender
                {
                    public function __construct(private object $manager) {}

                    public function send(string $mobile, string $message): SmsResult
                    {
                        $this->manager->calls++;

                        return SmsResult::accepted();
                    }

                    public function name(): string
                    {
                        return 'counting-test';
                    }
                };
            }
        };
        (new ProcessCampaignRecipients($campaign->id))->handle($sms);
        $this->assertSame(0, $sms->calls, 'Suppressed SMS must never reach the provider');

        $this->assertSame('suppressed', $recipient->fresh()->status);
        $this->assertStringContainsString('رضایت', (string) $recipient->fresh()->error);
        $campaign->refresh();
        $this->assertSame(1, (int) $campaign->suppressed_count);
        $this->assertSame(0, (int) $campaign->sent_count);
        $this->assertNotSame('sent', $campaign->status);

        // A duplicate job never resends a suppressed recipient.
        (new ProcessCampaignRecipients($campaign->id))->handle($sms);
        $this->assertSame(0, $sms->calls);
        $this->assertSame('suppressed', $recipient->fresh()->status);
    }

    public function test_email_unsubscribe_after_campaign_creation_is_suppressed_and_not_mailed(): void
    {
        Mail::fake();
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $subscriber = NewsletterSubscriber::create(['email' => 'later@eli.test', 'is_active' => true, 'token_hash' => hash('sha256', 'secret-token'), 'subscribed_at' => now()]);

        $campaign = Campaign::create(['name' => 'ایمیل رضایت', 'channel' => 'email', 'segment' => 'newsletter', 'subject' => 'موضوع', 'body' => 'متن', 'status' => 'draft']);
        Livewire::actingAs($this->admin())->test(Marketing::class)->call('setTab', 'campaigns')->call('sendCampaign', $campaign->id);
        $recipient = CampaignRecipient::where('campaign_id', $campaign->id)->where('email', 'later@eli.test')->firstOrFail();
        $this->assertNotEmpty($recipient->unsubscribe_token);

        $subscriber->update(['is_active' => false]);
        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));

        $this->assertSame('suppressed', $recipient->fresh()->status);
        Mail::assertNothingSent();
        $this->assertSame(1, (int) $campaign->fresh()->suppressed_count);
    }

    public function test_reserved_queue_job_is_seen_but_current_job_can_be_excluded(): void
    {
        config(['queue.default' => 'database']);
        $campaign = Campaign::create(['name' => 'صف', 'channel' => 'in_app', 'segment' => 'all', 'body' => 'متن', 'status' => 'queued']);
        $jobId = DB::table('jobs')->insertGetId([
            'queue' => 'default', 'payload' => json_encode(['data' => ['commandName' => 'App\\Jobs\\ProcessCampaignRecipients', 'command' => 'O:38:"App\\Jobs\\ProcessCampaignRecipients":1:{s:11:"campaignId";i:'.$campaign->id.';}']]),
            'attempts' => 0, 'reserved_at' => now()->timestamp, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
        ]);

        $this->assertTrue(ProcessCampaignRecipients::hasQueuedJob($campaign->id));
        $this->assertFalse(ProcessCampaignRecipients::hasQueuedJob($campaign->id, $jobId));
    }

    public function test_cart_variant_key_unique_index_blocks_duplicate_variantless_lines(): void
    {
        $this->assertTrue(Schema::hasColumn('cart_items', 'variant_key'));
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);
        $cart = Cart::create(['user_id' => $user->id, 'session_key' => 's', 'status' => 'active']);
        $product = $this->productWithoutVariant();

        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'variant_id' => null, 'variant_key' => '0', 'quantity' => 1]);
        $this->expectException(QueryException::class);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'variant_id' => null, 'variant_key' => '0', 'quantity' => 1]);
    }

    public function test_cart_rejects_products_without_any_variant_because_stock_is_uncontrollable(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $this->actingAs($user);
        $product = $this->productWithoutVariant();
        $cart = app(CartService::class);

        // Architecture A: every sellable product must have at least one variant.
        $this->assertSame(0, $product->variants()->count());
        $this->expectException(ValidationException::class);
        $cart->add($product->id, null, 1);
        $this->assertSame(0, CartItem::where('product_id', $product->id)->count());
    }

    public function test_otp_ip_rate_limit_is_atomic_across_different_mobiles(): void
    {
        config(['eli.sms.driver' => 'array', 'eli.otp.test_code' => null, 'cache.default' => 'array', 'eli.otp.max_per_ip_per_hour' => 2, 'eli.otp.resend_cooldown' => 0]);
        $otp = app(OtpService::class);
        $ip = '203.0.113.9';

        $this->assertTrue($otp->request('09121113001', 'login', $ip)['ok']);
        $this->assertTrue($otp->request('09121113002', 'login', $ip)['ok']);
        $third = $otp->request('09121113003', 'login', $ip);
        $this->assertFalse($third['ok']);
        $this->assertStringContainsString('شبکه', $third['message']);
        $this->assertSame(0, OtpCode::where('mobile', '09121113003')->count());
    }

    public function test_uncertain_otp_moves_user_to_code_entry_step(): void
    {
        config(['eli.otp.test_code' => null]);
        $this->app->instance(SmsManager::class, new class extends SmsManager
        {
            public function driver(?string $name = null): SmsSender
            {
                return new class implements SmsSender
                {
                    public function send(string $mobile, string $message): SmsResult
                    {
                        return SmsResult::uncertain('timeout');
                    }

                    public function name(): string
                    {
                        return 'uncertain-test';
                    }
                };
            }
        });

        Livewire::test(Login::class)
            ->set('mobile', '09121113004')
            ->call('requestCode')
            ->assertHasNoErrors()
            ->assertSet('step', 'otp');

        $record = OtpCode::where('mobile', '09121113004')->latest('id')->first();
        $this->assertNotNull($record);
        $this->assertNull($record->used_at);
        $this->assertTrue($record->expires_at->isFuture());
    }

    public function test_smtp_timeout_is_configured_and_ambiguous_failures_are_classified(): void
    {
        $this->assertGreaterThan(0, (int) config('mail.mailers.smtp.timeout'));

        $method = new \ReflectionMethod(ProcessCampaignRecipients::class, 'isPreAcceptTransportFailure');
        $method->setAccessible(true);
        $job = new ProcessCampaignRecipients(1);
        $this->assertTrue($method->invoke($job, new TransportException('Connection could not be established with host smtp.example:465')));
        $this->assertFalse($method->invoke($job, new TransportException('Expected response code "250" but got code "421", with message "timeout".')));
    }

    public function test_returns_audit_flags_pending_rejected_mismatch_and_duplicate_active_returns(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $other = User::create(['mobile' => '09127770002', 'name' => 'دیگر', 'is_active' => true]);
        $order = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'awaiting_payment', 'payment_status' => 'unpaid',
            'subtotal' => 100000, 'total' => 100000, 'is_test_transaction' => false,
        ]);
        $pending = ReturnRequest::create(['order_id' => $order->id, 'user_id' => $other->id, 'reason' => 'x', 'status' => 'pending']);
        $rejectedOrder = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'return_requested', 'payment_status' => 'paid',
            'subtotal' => 100000, 'total' => 100000, 'is_test_transaction' => false,
        ]);
        $rejected = ReturnRequest::create(['order_id' => $rejectedOrder->id, 'user_id' => $user->id, 'reason' => 'y', 'status' => 'rejected']);

        Artisan::call('eli:returns-audit', ['--json' => true]);
        $report = json_decode(trim(Artisan::output()), true);
        $byId = collect($report['inconsistent'])->keyBy('return_id');

        $this->assertContains('return_customer_mismatch', $byId[$pending->id]['reasons']);
        $this->assertContains('pending_on_non_returnable_order_awaiting_payment', $byId[$pending->id]['reasons']);
        $this->assertContains('rejected_but_order_still_return_requested', $byId[$rejected->id]['reasons']);
        $this->assertArrayHasKey('severity', $byId[$pending->id]);
        $this->assertArrayHasKey('recommendation', $byId[$pending->id]);
        $this->assertSame('awaiting_payment', $order->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);
    }

    public function test_loyalty_preflight_reports_unexpected_custom_column_and_published_migration_is_immutable(): void
    {
        // The published v1.0.3 migration must stay byte-identical to main.
        // Hash is pinned so the check works in shallow CI checkouts without git history.
        $expectedSha256 = 'dc85bc22d47993312899c9114582b68e8597d062f8e6e94219d23e957d137661';
        $current = (string) file_get_contents(database_path('migrations/2026_12_27_000500_remove_loyalty.php'));
        $this->assertSame($expectedSha256, hash('sha256', str_replace("\r\n", "\n", $current)), 'Published v1.0.3 migration must not be modified');

        Schema::table('customer_profiles', function (Blueprint $table) {
            $table->string('custom_extension')->nullable();
        });
        try {
            Artisan::call('eli:loyalty-removal-preflight', ['--json' => true]);
            $report = json_decode(trim(Artisan::output()), true);
            $this->assertContains('custom_extension', $report['custom_schema']['columns']);
        } finally {
            if (Schema::hasColumn('customer_profiles', 'custom_extension')) {
                Schema::table('customer_profiles', function (Blueprint $table) {
                    $table->dropColumn('custom_extension');
                });
            }
        }
    }

    public function test_loyalty_preflight_reports_unexpected_custom_schema_without_changing_it(): void
    {
        Artisan::call('eli:loyalty-removal-preflight', ['--json' => true]);
        $report = json_decode(trim(Artisan::output()), true);
        $this->assertArrayHasKey('custom_schema', $report);
        $this->assertSame([], $report['custom_schema']['columns']);
        $this->assertArrayHasKey('preserved', $report);
        $this->assertArrayHasKey('orders', $report['preserved']);
    }
}
