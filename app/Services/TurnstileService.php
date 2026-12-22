<?php

namespace App\Services;

use App\Models\SecuritySetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileService
{
    public const SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const ACTION_LOGIN = 'login';

    public const ACTION_REGISTER = 'register';

    public const ACTION_FORGOT_PASSWORD = 'forgot_password';

    public const MAX_TOKEN_LENGTH = 2048;

    public const FAILURE_MESSAGE = 'Security verification failed. Please complete the Cloudflare verification and try again.';

    public function settings(): ?SecuritySetting
    {
        return SecuritySetting::current();
    }

    public function isConfigured(): bool
    {
        return $this->settings()?->isTurnstileConfigured() ?? false;
    }

    public function isActive(): bool
    {
        return $this->settings()?->isTurnstileActive() ?? false;
    }

    public function siteKey(): ?string
    {
        $settings = $this->settings();

        if (! $settings || ! $settings->isTurnstileActive()) {
            return null;
        }

        return trim((string) $settings->turnstile_site_key);
    }

    /**
     * Verify a single-use Turnstile token with Cloudflare Siteverify.
     *
     * When Turnstile is not enabled or missing required credentials, this
     * returns true so users are never locked out before setup is complete.
     * Once active, any missing token, mismatch, or network failure fails closed.
     */
    public function verify(?string $token, string $expectedAction, ?string $remoteIp = null): bool
    {
        $settings = $this->settings();

        if (! $settings || ! $settings->isTurnstileActive()) {
            return true;
        }

        $secret = (string) $settings->turnstile_secret_key;
        $allowedHostnames = $settings->allowedHostnames();

        if (
            ! is_string($token)
            || $token === ''
            || strlen($token) > self::MAX_TOKEN_LENGTH
            || $secret === ''
            || $allowedHostnames === []
        ) {
            return false;
        }

        try {
            $payload = [
                'secret' => $secret,
                'response' => $token,
            ];

            if (filled($remoteIp)) {
                $payload['remoteip'] = $remoteIp;
            }

            $response = Http::asForm()
                ->timeout(10)
                ->post(self::SITEVERIFY_URL, $payload);

            if (! $response->successful()) {
                Log::warning('Turnstile siteverify returned non-success status.', [
                    'status' => $response->status(),
                    'action' => $expectedAction,
                ]);

                return false;
            }

            $result = $response->json();

            if (! is_array($result)) {
                Log::warning('Turnstile siteverify returned non-JSON payload.', [
                    'action' => $expectedAction,
                ]);

                return false;
            }
        } catch (Throwable $exception) {
            Log::warning('Turnstile siteverify request failed.', [
                'action' => $expectedAction,
                'exception' => $exception::class,
            ]);

            return false;
        }

        $success = ($result['success'] ?? false) === true;
        $action = $result['action'] ?? null;
        $hostname = strtolower(trim((string) ($result['hostname'] ?? '')));

        return $success
            && $action === $expectedAction
            && $hostname !== ''
            && in_array($hostname, $allowedHostnames, true);
    }
}
