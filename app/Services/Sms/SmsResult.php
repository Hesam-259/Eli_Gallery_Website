<?php

namespace App\Services\Sms;

/**
 * Three-state SMS delivery result.
 *
 * accepted  = provider confirmed the message was accepted.
 * rejected  = provider gave a definitive refusal / configuration error; safe to treat as not sent.
 * uncertain = timeout, connection loss, malformed response or server error; the provider MAY have
 *             accepted the message, so callers must never blindly retry it.
 */
final class SmsResult
{
    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const UNCERTAIN = 'uncertain';

    private function __construct(public readonly string $state, public readonly ?string $reason = null) {}

    public static function accepted(): self
    {
        return new self(self::ACCEPTED);
    }

    public static function rejected(string $reason = 'provider rejected the message'): self
    {
        return new self(self::REJECTED, $reason);
    }

    public static function uncertain(string $reason = 'provider outcome unknown'): self
    {
        return new self(self::UNCERTAIN, $reason);
    }

    public function isAccepted(): bool
    {
        return $this->state === self::ACCEPTED;
    }

    public function isRejected(): bool
    {
        return $this->state === self::REJECTED;
    }

    public function isUncertain(): bool
    {
        return $this->state === self::UNCERTAIN;
    }
}
