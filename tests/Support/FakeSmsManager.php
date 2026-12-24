<?php

namespace Tests\Support;

use App\Services\Sms\SmsManager;
use App\Services\Sms\SmsSender;

class FakeSmsManager extends SmsManager
{
    public function driver(?string $name = null): SmsSender
    {
        return new FlakySmsSender;
    }
}
