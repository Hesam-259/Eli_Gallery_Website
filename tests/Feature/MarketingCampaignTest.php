<?php

namespace Tests\Feature;

use App\Livewire\Admin\Marketing;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CustomerProfile;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Models\UserNotification;
use Livewire\Livewire;
use Tests\TestCase;

class MarketingCampaignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@eli.test')->firstOrFail());
    }

    public function test_sms_campaign_only_targets_customers_with_explicit_marketing_consent_and_reports_log_honestly(): void
    {
        config(['eli.sms.driver' => 'log']);
        $customer = User::where('mobile', '09120000000')->firstOrFail();
        CustomerProfile::updateOrCreate(['user_id' => $customer->id], ['marketing_opt_in' => true]);
        $other = User::create(['mobile' => '09120000777', 'name' => 'بدون رضایت', 'is_active' => true]);

        $campaign = Campaign::create(['name' => 'کمپین پیامکی تست', 'channel' => 'sms', 'segment' => 'all', 'body' => 'متن تبلیغاتی', 'status' => 'draft']);
        Livewire::actingAs(User::where('email', 'admin@eli.test')->firstOrFail())->test(Marketing::class)
            ->call('setTab', 'campaigns')
            ->call('sendCampaign', $campaign->id)
            ->assertHasNoErrors();

        $campaign->refresh();
        $this->assertSame('logged', $campaign->status);
        $this->assertSame(0, (int) $campaign->sent_count);
        $this->assertGreaterThan(0, (int) $campaign->logged_count);
        $this->assertSame(0, (int) $campaign->failed_count);
        $mobiles = CampaignRecipient::where('campaign_id', $campaign->id)->pluck('mobile')->all();
        $this->assertContains($customer->mobile, $mobiles);
        $this->assertNotContains($other->mobile, $mobiles);
        $this->assertSame(0, CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'sent')->count());
        $this->assertSame(0, UserNotification::where('title', 'کمپین پیامکی تست')->count());

        // Sending again must not create duplicate recipient rows or new deliveries.
        $countBefore = CampaignRecipient::where('campaign_id', $campaign->id)->count();
        Livewire::actingAs(User::where('email', 'admin@eli.test')->firstOrFail())->test(Marketing::class)
            ->call('setTab', 'campaigns')
            ->call('sendCampaign', $campaign->id);
        $this->assertSame($countBefore, CampaignRecipient::where('campaign_id', $campaign->id)->count());
    }

    public function test_email_campaign_only_targets_active_newsletter_subscribers_and_log_driver_is_not_reported_as_sent(): void
    {
        config(['mail.default' => 'log']);
        $active = NewsletterSubscriber::create(['email' => 'active@eli.test', 'token' => 'TOKACTIVE1', 'is_active' => true, 'subscribed_at' => now()]);
        $inactive = NewsletterSubscriber::create(['email' => 'inactive@eli.test', 'token' => 'TOKINACTIVE1', 'is_active' => false, 'subscribed_at' => now()]);

        $campaign = Campaign::create(['name' => 'خبرنامه تست', 'channel' => 'email', 'segment' => 'newsletter', 'subject' => 'موضوع', 'body' => 'متن', 'status' => 'draft']);
        Livewire::actingAs(User::where('email', 'admin@eli.test')->firstOrFail())->test(Marketing::class)
            ->call('setTab', 'campaigns')
            ->call('sendCampaign', $campaign->id);

        $campaign->refresh();
        $this->assertSame('logged', $campaign->status);
        $this->assertSame(0, (int) $campaign->sent_count);
        $this->assertSame(1, (int) $campaign->logged_count);
        $emails = CampaignRecipient::where('campaign_id', $campaign->id)->pluck('email')->all();
        $this->assertSame(['active@eli.test'], $emails);
        $this->assertNotContains('inactive@eli.test', $emails);
        $this->assertNotNull(CampaignRecipient::where('campaign_id', $campaign->id)->first()->unsubscribe_token);
    }

    public function test_in_app_campaign_creates_notifications_once_and_marks_sent(): void
    {
        $campaign = Campaign::create(['name' => 'اعلان داخلی تست', 'channel' => 'in_app', 'segment' => 'all', 'body' => 'متن اعلان', 'status' => 'draft']);
        $admin = User::where('email', 'admin@eli.test')->firstOrFail();
        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'campaigns')
            ->call('sendCampaign', $campaign->id);

        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertGreaterThan(0, (int) $campaign->sent_count);
        $this->assertSame((int) $campaign->recipients_count, (int) $campaign->sent_count);
        $notifications = UserNotification::where('title', 'اعلان داخلی تست')->count();
        $this->assertSame((int) $campaign->sent_count, $notifications);

        Livewire::actingAs($admin)->test(Marketing::class)
            ->call('setTab', 'campaigns')
            ->call('sendCampaign', $campaign->id);
        $this->assertSame($notifications, UserNotification::where('title', 'اعلان داخلی تست')->count());
    }
}
