<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Spatie\Honeypot\Events\SpamDetectedEvent;
use Spatie\Honeypot\Exceptions\SpamException;
use Spatie\Honeypot\Http\Livewire\Concerns\HoneypotData;
use Spatie\Honeypot\SpamProtection;

/**
 * Spatie honeypot (hidden field and minimum fill-in time) and per-IP rate limit
 * for the public forms that send email. The form view renders
 * `<x-honeypot livewire-model="extraFields" />`.
 */
trait ProtectsAgainstSpam
{
    public HoneypotData $extraFields;

    public function mountProtectsAgainstSpam(): void
    {
        $this->extraFields = new HoneypotData;
    }

    /**
     * Whether the submission must be dropped. A filled honeypot or a too fast
     * submission is dropped silently, a rate-limited visitor gets an error notification.
     */
    protected function isBlockedAsSpam(string $action, int $maxAttempts, int $decaySeconds): bool
    {
        try {
            resolve(SpamProtection::class)->check($this->extraFields->toArray());
        } catch (SpamException) {
            event(new SpamDetectedEvent(request()));

            return true;
        }

        $key = $action.':'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $this->dispatch('notify',
                type: 'danger',
                title: __('Too many attempts'),
                body: __('Please try again in :minutes minutes.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]),
            );

            return true;
        }

        RateLimiter::hit($key, $decaySeconds);

        return false;
    }

    /** A fresh honeypot after the form is cleared, so its timer starts again. */
    protected function resetSpamProtection(): void
    {
        $this->extraFields = new HoneypotData;
    }
}
