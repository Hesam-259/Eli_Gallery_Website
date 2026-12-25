<?php

namespace Tests\Feature;

use App\Jobs\ProcessCampaignRecipients;
use App\Livewire\Store\NewsletterForm;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Cart;
use App\Models\CustomerProfile;
use App\Models\NewsletterSubscriber;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\CampaignQueueService;
use App\Services\MediaService;
use App\Services\OtpService;
use App\Services\Sms\FarazSmsSender;
use App\Services\Sms\KavenegarSmsSender;
use App\Services\Sms\OtpSmsSender;
use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsResult;
use App\Services\Sms\SmsSender;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class V104AdditionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['cache.default' => 'array', 'eli.otp.test_code' => null]);
    }

    private function admin(): User
    {
        return User::where('email', 'admin@eli.test')->firstOrFail();
    }

    private function confirmationTokenFromLastMail(): string
    {
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $messages = $transport->messages();
        $this->assertGreaterThan(0, $messages->count(), 'A confirmation email must be queued in the array transport');
        $raw = quoted_printable_decode($messages->last()->toString());
        $this->assertSame(1, preg_match('#/newsletter/confirm/([A-Za-z0-9]+)#', $raw, $m), 'Confirmation link must be present in the email');

        return $m[1];
    }

    public function test_newsletter_double_optin_requires_email_confirmation_and_token_is_single_use(): void
    {
        config(['mail.default' => 'array', 'eli.otp.resend_cooldown' => 0]);

        Livewire::test(NewsletterForm::class)
            ->set('email', 'OptIn@Example.COM')
            ->call('subscribe')
            ->assertHasNoErrors();

        $subscriber = NewsletterSubscriber::where('email', 'optin@example.com')->firstOrFail();
        $this->assertSame('pending', $subscriber->status);
        $this->assertFalse((bool) $subscriber->is_active);
        $this->assertNotNull($subscriber->getRawOriginal('confirmation_token_hash'));

        $token = $this->confirmationTokenFromLastMail();
        $this->assertSame(hash('sha256', $token), $subscriber->getRawOriginal('confirmation_token_hash'));

        // GET only shows the form and never activates.
        $this->get(route('newsletter.confirm', $token))->assertOk()->assertSee('تایید عضویت');
        $this->assertSame('pending', $subscriber->fresh()->status);
        $this->assertFalse((bool) $subscriber->fresh()->is_active);

        // POST activates once.
        $this->post(route('newsletter.confirm.post', $token))->assertOk()->assertSee('تایید شد');
        $confirmed = $subscriber->fresh();
        $this->assertSame('active', $confirmed->status);
        $this->assertTrue((bool) $confirmed->is_active);
        $this->assertNotNull($confirmed->confirmed_at);
        $this->assertNull($confirmed->confirmation_token_hash);

        // Replay of the consumed token is rejected.
        $this->post(route('newsletter.confirm.post', $token))->assertOk()->assertSee('معتبر نیست');
        $this->assertSame('active', $confirmed->fresh()->status);
    }

    public function test_unsubscribed_email_cannot_be_reactivated_by_another_person_without_confirmation(): void
    {
        config(['mail.default' => 'array']);
        $sub = NewsletterSubscriber::create([
            'email' => 'victim@example.com', 'is_active' => false, 'status' => 'unsubscribed',
            'token_hash' => hash('sha256', 'oldunsubtoken123'), 'unsubscribed_at' => now(), 'subscribed_at' => now()->subMonth(),
        ]);

        // Someone else enters the same email in the public form.
        Livewire::test(NewsletterForm::class)->set('email', 'victim@example.com')->call('subscribe')->assertHasNoErrors();
        $fresh = $sub->fresh();
        $this->assertFalse((bool) $fresh->is_active, 'A form submit must never reactivate an unsubscribed address');
        $this->assertSame('pending', $fresh->status);

        // The old unsubscribe token cannot be used to confirm/activate.
        $this->post(route('newsletter.confirm.post', 'oldunsubtoken123'))->assertOk()->assertSee('معتبر نیست');
        $this->assertFalse((bool) $fresh->fresh()->is_active);
        $this->assertSame('pending', $fresh->fresh()->status);

        // Only confirming the new token activates it.
        Livewire::test(NewsletterForm::class)->set('email', 'victim@example.com')->call('subscribe')->assertHasNoErrors();
        $token = $this->confirmationTokenFromLastMail();
        $this->post(route('newsletter.confirm.post', $token))->assertOk()->assertSee('تایید شد');
        $this->assertTrue((bool) $fresh->fresh()->is_active);
        $this->assertSame('active', $fresh->fresh()->status);
    }

    public function test_expired_confirmation_token_is_rejected_and_marked_expired(): void
    {
        $token = 'expiredtoken'.bin2hex(random_bytes(8));
        $sub = NewsletterSubscriber::create([
            'email' => 'expired@example.com', 'is_active' => false, 'status' => 'pending',
            'confirmation_token_hash' => hash('sha256', $token),
            'confirmation_expires_at' => now()->subMinute(), 'subscribed_at' => now()->subDays(2),
        ]);

        $this->get(route('newsletter.confirm', $token))->assertOk()->assertSee('منقضی');
        $this->assertFalse((bool) $sub->fresh()->is_active);
        $this->post(route('newsletter.confirm.post', $token))->assertOk()->assertSee('معتبر نیست');
        $this->assertFalse((bool) $sub->fresh()->is_active);
        $this->assertSame('expired', $sub->fresh()->status);
    }

    public function test_newsletter_rate_limit_and_honeypot_block_abuse(): void
    {
        // Honeypot: bot submissions are silently ignored.
        Livewire::test(NewsletterForm::class)
            ->set('email', 'bot@example.com')
            ->set('website', 'http://spam.example')
            ->call('subscribe')
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('newsletter_subscribers', ['email' => 'bot@example.com']);

        // Per-email limit (3 per hour): the fourth request is rejected.
        for ($i = 0; $i < 3; $i++) {
            Livewire::test(NewsletterForm::class)->set('email', 'rate@example.com')->call('subscribe');
        }
        Livewire::test(NewsletterForm::class)->set('email', 'rate@example.com')->call('subscribe')->assertHasErrors('email');
    }

    public function test_pending_newsletter_subscriptions_are_suppressed_in_campaigns(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        NewsletterSubscriber::create(['email' => 'pending@example.com', 'is_active' => false, 'status' => 'pending', 'confirmation_token_hash' => hash('sha256', 'x')]);
        NewsletterSubscriber::create(['email' => 'active@example.com', 'is_active' => true, 'status' => 'active']);

        $campaign = Campaign::create(['name' => 'تست خبرنامه', 'channel' => 'email', 'segment' => 'newsletter', 'subject' => 'x', 'body' => 'متن', 'status' => 'draft']);
        app(CampaignQueueService::class)->start($campaign);

        $emails = CampaignRecipient::where('campaign_id', $campaign->id)->pluck('email')->all();
        $this->assertSame(['active@example.com'], $emails);

        // A pending subscriber is never mailed even if a legacy recipient row points to it.
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'recipient_key' => 'email:pending@example.com', 'email' => 'pending@example.com',
            'unsubscribe_token' => str_repeat('P', 40), 'channel' => 'email', 'status' => 'pending',
        ]);
        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));
        $this->assertSame('suppressed', $recipient->fresh()->status);
    }

    public function test_farazsms_otp_uses_pattern_endpoint_while_campaign_uses_simple_endpoint(): void
    {
        Http::fake([
            '*ws/v1/sms/pattern' => Http::response(['status' => 'success', 'data' => ['id' => 1]], 201),
            '*ws/v1/sms/simple' => Http::response(['status' => 'success', 'data' => ['id' => 2]], 201),
        ]);
        $sender = new FarazSmsSender([
            'api_key' => 'secret-key', 'sender' => '90008361',
            'otp_pattern' => 'SJ3FgPrE0C', 'otp_pattern_var' => 'code',
        ]);

        $this->assertTrue($sender->sendOtp('09120000000', '123456')->isAccepted());
        $this->assertTrue($sender->send('09120000000', 'campaign text')->isAccepted());

        Http::assertSent(fn ($request) => $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/pattern'
            && $request->hasHeader('Api-Key', 'secret-key')
            && $request['code'] === 'SJ3FgPrE0C'
            && $request['recipient'] === '09120000000'
            && $request['attributes'] === ['code' => '123456']
            && $request['line_number'] === '90008361'
            && $request['number_format'] === 'english');
        Http::assertSent(fn ($request) => $request->url() === 'https://api.iranpayamak.com/ws/v1/sms/simple'
            && $request['text'] === 'campaign text');

        // Missing OTP pattern is a definitive rejection, never a silent fallback to simple SMS.
        $noPattern = new FarazSmsSender(['api_key' => 'secret-key', 'sender' => '90008361']);
        $this->assertTrue($noPattern->sendOtp('09120000000', '123456')->isRejected());
    }

    public function test_kavenegar_otp_uses_verify_lookup_and_never_leaks_api_key(): void
    {
        $key = 'kavenegar-secret-key-123';
        Http::fake([
            '*verify/lookup.json' => Http::response(['return' => ['status' => 200, 'message' => 'تایید شد']], 200),
            '*sms/send.json' => Http::response(['return' => ['status' => 418, 'message' => 'bad request '.$key]], 200),
        ]);
        $sender = new KavenegarSmsSender(['api_key' => $key, 'sender' => '1000', 'otp_template' => 'eligallery-otp']);

        $this->assertTrue($sender->sendOtp('09120000000', '654321')->isAccepted());
        Http::assertSent(fn ($request) => str_contains($request->url(), '/verify/lookup.json')
            && $request['receptor'] === '09120000000'
            && $request['token'] === '654321'
            && $request['template'] === 'eligallery-otp');

        // Provider error message containing the key is sanitized.
        $rejected = $sender->send('09120000000', 'bulk');
        $this->assertTrue($rejected->isRejected());
        $this->assertStringNotContainsString($key, (string) $rejected->reason);
        $this->assertStringContainsString('***', (string) $rejected->reason);

        // Transport exception whose message contains the URL (with key) is never exposed.
        Http::fake(fn () => throw new ConnectionException(
            'cURL error 28: Operation timed out for https://api.kavenegar.com/v1/'.$key.'/verify/lookup.json'
        ));
        $uncertain = $sender->sendOtp('09120000000', '654321');
        $this->assertTrue($uncertain->isUncertain());
        $this->assertStringNotContainsString($key, (string) $uncertain->reason);

        // Missing template is rejected, never sent through the bulk endpoint.
        $noTemplate = new KavenegarSmsSender(['api_key' => $key, 'otp_template' => '']);
        $this->assertTrue($noTemplate->sendOtp('09120000000', '654321')->isRejected());
    }

    public function test_otp_crash_before_dispatch_does_not_lock_the_customer_out(): void
    {
        config(['eli.sms.driver' => 'array', 'eli.otp.resend_cooldown' => 60]);
        $mobile = '09121150001';

        // Simulate a process that created the OTP row and died before calling the provider.
        OtpCode::create([
            'mobile' => $mobile, 'purpose' => 'login', 'code_hash' => bcrypt('111111'),
            'ip' => '203.0.113.5', 'expires_at' => now()->addMinutes(2), 'created_at' => now(),
            'send_status' => 'created', 'dispatched_at' => null,
        ]);

        $result = app(OtpService::class)->request($mobile, 'login', '203.0.113.5');
        $this->assertTrue($result['ok'], 'An unstarted OTP row must not block a new request');
        $this->assertSame(1, OtpCode::where('mobile', $mobile)->whereNull('used_at')->whereNotNull('dispatched_at')->count());

        // Now the cooldown applies normally for the dispatched row.
        $second = app(OtpService::class)->request($mobile, 'login', '203.0.113.5');
        $this->assertFalse($second['ok']);
    }

    public function test_otp_uses_dedicated_send_otp_capability_when_provider_supports_it(): void
    {
        config(['eli.sms.driver' => 'custom-otp']);
        $spy = new class extends SmsManager
        {
            public int $otpCalls = 0;

            public int $sendCalls = 0;

            public function driver(?string $name = null): SmsSender
            {
                $self = $this;

                return new class($self) implements OtpSmsSender, SmsSender
                {
                    public function __construct(private object $spy) {}

                    public function send(string $mobile, string $message): SmsResult
                    {
                        $this->spy->sendCalls++;

                        return SmsResult::accepted();
                    }

                    public function sendOtp(string $mobile, string $code): SmsResult
                    {
                        $this->spy->otpCalls++;

                        return SmsResult::accepted();
                    }

                    public function name(): string
                    {
                        return 'spy';
                    }
                };
            }
        };
        $this->app->instance(SmsManager::class, $spy);

        $result = app(OtpService::class)->request('09121150002', 'login', '203.0.113.6');
        $this->assertTrue($result['ok']);
        $this->assertSame(1, $spy->otpCalls);
        $this->assertSame(0, $spy->sendCalls);
    }

    public function test_campaign_queue_builds_recipients_and_recovery_dispatches_missing_job_once(): void
    {
        config(['queue.default' => 'database']);
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        CustomerProfile::updateOrCreate(['user_id' => $customer->id], ['marketing_opt_in' => true]);

        $campaign = Campaign::create(['name' => 'تست Outbox', 'channel' => 'sms', 'segment' => 'all', 'body' => 'متن', 'status' => 'draft']);
        $outcome = app(CampaignQueueService::class)->start($campaign);
        $this->assertSame('queued', $outcome['state']);
        $this->assertSame('queued', $campaign->fresh()->status);
        $this->assertGreaterThan(0, CampaignRecipient::where('campaign_id', $campaign->id)->count());
        $this->assertTrue(ProcessCampaignRecipients::hasQueuedJob($campaign->id));

        // Simulate crash after campaign commit and before dispatch: queued, no job.
        DB::table('jobs')->delete();
        $this->assertFalse(ProcessCampaignRecipients::hasQueuedJob($campaign->id));

        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $this->assertTrue(ProcessCampaignRecipients::hasQueuedJob($campaign->id), 'Recovery must enqueue exactly one replacement job');

        // Running recovery again must not create a duplicate job.
        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $jobs = DB::table('jobs')->where('payload', 'like', '%campaignId%'.$campaign->id.';%')->count();
        $this->assertSame(1, $jobs);
    }

    public function test_campaign_recovery_resumes_preparing_campaign_without_duplicate_recipients(): void
    {
        config(['queue.default' => 'database']);
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        CustomerProfile::updateOrCreate(['user_id' => $customer->id], ['marketing_opt_in' => true]);

        // Simulate a crash mid-build: campaign claimed as preparing, recipients not created yet.
        $campaign = Campaign::create(['name' => 'تست Resume', 'channel' => 'sms', 'segment' => 'all', 'body' => 'متن', 'status' => 'preparing']);
        CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'recipient_key' => 'sms:'.$customer->mobile, 'user_id' => $customer->id,
            'mobile' => $customer->mobile, 'unsubscribe_token' => str_repeat('R', 40), 'channel' => 'sms', 'status' => 'pending',
        ]);

        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $campaign->refresh();
        $this->assertSame('queued', $campaign->status);
        $this->assertSame(1, CampaignRecipient::where('campaign_id', $campaign->id)->where('recipient_key', 'sms:'.$customer->mobile)->count());
        $this->assertTrue(ProcessCampaignRecipients::hasQueuedJob($campaign->id));
    }

    public function test_sms_recipient_without_user_consent_record_is_suppressed_fail_closed(): void
    {
        config(['queue.default' => 'array', 'eli.sms.driver' => 'array']);
        $campaign = Campaign::create(['name' => 'بدون کاربر', 'channel' => 'sms', 'segment' => 'all', 'body' => 'متن', 'status' => 'processing']);
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'recipient_key' => 'sms:09129998888', 'user_id' => null,
            'mobile' => '09129998888', 'unsubscribe_token' => str_repeat('S', 40), 'channel' => 'sms', 'status' => 'pending',
        ]);

        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));
        $this->assertSame('suppressed', $recipient->fresh()->status);
        $this->assertStringContainsString('رضایت', (string) $recipient->fresh()->error);
    }

    public function test_active_cart_unique_key_blocks_duplicate_active_carts_at_database_level(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        Cart::create(['user_id' => $user->id, 'session_key' => 'a', 'status' => 'active', 'active_key' => 'user:'.$user->id]);

        $this->expectException(QueryException::class);
        Cart::create(['user_id' => $user->id, 'session_key' => 'b', 'status' => 'active', 'active_key' => 'user:'.$user->id]);
    }

    public function test_image_pixel_limit_is_enforced_before_decode(): void
    {
        // Minimal PNG header declaring 6000x5000 pixels (30,000,000 pixels > 25M limit)
        // without allocating a real bitmap. Pixel count must reject it before GD decode.
        $ihdr = pack('NN', 6000, 5000).chr(8).chr(2).chr(0).chr(0).chr(0);
        $chunk = pack('N', strlen($ihdr)).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
        $png = "\x89PNG\r\n\x1a\n".$chunk;
        $file = UploadedFile::fake()->createWithContent('huge.png', $png);

        $service = app(MediaService::class);
        $this->expectException(ValidationException::class);
        $service->storeImage($file);
    }

    public function test_pdf_attachment_storage_failure_reports_error_and_returns_no_path(): void
    {
        $file = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
        $disk = \Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('media')->andReturn($disk);

        $service = app(MediaService::class);
        $this->expectException(ValidationException::class);
        $service->storeAttachment($file);
    }
}
