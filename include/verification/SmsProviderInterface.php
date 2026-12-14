<?php

/**
 * Contract for an SMS delivery provider. Any real SMS gateway (Twilio,
 * Semaphore, Vonage, ...) is adapted to this interface; the app only ever
 * talks to send() and never learns which provider is behind it.
 */
interface SmsProviderInterface {
    /**
     * Deliver an SMS. Returns true only when the provider accepted the
     * message for delivery. Never throw for expected provider-side failures
     * (auth errors, rejected numbers, credit exhaustion) — return false.
     *
     * @param string $to   E.164 number including the leading + (e.g. +639171234567)
     * @param string $text UTF-8 message body
     */
    public function send(string $to, string $text): bool;

    /** True when real credentials are configured; false means "blocked". */
    public function isConfigured(): bool;
}
