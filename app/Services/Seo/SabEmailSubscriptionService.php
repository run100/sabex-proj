<?php

namespace App\Services\Seo;

use App\Mail\SabSubscriptionConfirmMail;
use App\Support\SabHost;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use RuntimeException;

final class SabEmailSubscriptionService
{
    public const CONFIRM_TTL_SECONDS = 86400;

    public function __construct(
        private readonly SabEmailSubscriptionStore $store,
        private readonly ?string $signingKey = null,
    ) {}

    /**
     * Validate and send a stateless double-opt-in confirmation email without writing pending records to disk.
     *
     * @param  array<int|string, mixed>  $topics
     * @return array{ok: bool, code: string, message: string}
     */
    public function requestSubscription(
        string $rawEmail,
        array $topics,
        string $locale = 'en',
        string $sourcePage = '',
        string $clientIp = 'unknown',
    ): array {
        $email = SabEmailSubscriptionStore::normalizeEmail($rawEmail);
        if (! $this->isValidEmail($email)) {
            throw new InvalidArgumentException('Please enter a valid email address.');
        }

        $cleanTopics = SabEmailSubscriptionStore::normalizeTopics($topics);
        if ($cleanTopics === []) {
            throw new InvalidArgumentException('Select at least one alert topic.');
        }

        $ipKey = 'sab-email-sub:ip:'.($clientIp !== '' ? $clientIp : 'unknown');
        if (RateLimiter::tooManyAttempts($ipKey, 8)) {
            return [
                'ok' => false,
                'code' => 'RATE_LIMITED',
                'message' => 'Too many requests from this network. Please try again later.',
            ];
        }

        $existing = $this->store->find($email);
        if ($existing !== null && ($existing['status'] ?? '') === 'active') {
            $existingTopics = SabEmailSubscriptionStore::normalizeTopics(
                is_array($existing['topics'] ?? null) ? $existing['topics'] : []
            );
            $missingTopics = array_diff($cleanTopics, $existingTopics);
            if ($missingTopics === []) {
                RateLimiter::hit($ipKey, 3600);

                return [
                    'ok' => true,
                    'code' => 'CONFIRMATION_DISPATCHED',
                    'message' => 'Check your inbox for a confirmation link (active subscribers keep their selected alerts).',
                ];
            }
        }

        $cooldownKey = 'sab-email-sub:cooldown:'.sha1($email);
        $hourlyEmailKey = 'sab-email-sub:hourly:'.sha1($email);
        if (RateLimiter::tooManyAttempts($cooldownKey, 1) || RateLimiter::tooManyAttempts($hourlyEmailKey, 3)) {
            return [
                'ok' => false,
                'code' => 'RATE_LIMITED',
                'message' => 'A confirmation link was recently sent. Please check your inbox or wait a couple of minutes.',
            ];
        }

        $confirmUrl = $this->buildConfirmUrl($email, $cleanTopics, $locale, $sourcePage);
        Mail::to($email)->send(new SabSubscriptionConfirmMail($email, $cleanTopics, $confirmUrl));

        RateLimiter::hit($cooldownKey, 120);
        RateLimiter::hit($hourlyEmailKey, 3600);
        RateLimiter::hit($ipKey, 3600);

        return [
            'ok' => true,
            'code' => 'CONFIRMATION_DISPATCHED',
            'message' => 'Check your inbox and click the confirmation link to activate your SAB alerts.',
        ];
    }

    /**
     * @param  list<string>  $topics
     */
    public function buildConfirmUrl(
        string $email,
        array $topics,
        string $locale = 'en',
        string $sourcePage = '',
        ?int $expiresAt = null,
    ): string {
        $token = $this->issueToken([
            'p' => 'confirm',
            'e' => SabEmailSubscriptionStore::normalizeEmail($email),
            't' => SabEmailSubscriptionStore::normalizeTopics($topics),
            'l' => substr(strtolower(trim($locale)) ?: 'en', 0, 5),
            's' => substr(trim($sourcePage), 0, 120),
            'exp' => $expiresAt ?? (time() + self::CONFIRM_TTL_SECONDS),
        ]);

        return $this->publicOrigin().'/email-subscriptions/confirm?token='.rawurlencode($token);
    }

    public function buildUnsubscribeUrl(string $email, string $topic = 'all'): string
    {
        $cleanTopic = strtolower(trim($topic));
        if ($cleanTopic !== 'all' && ! in_array($cleanTopic, SabEmailSubscriptionStore::ALL_TOPICS, true)) {
            $cleanTopic = 'all';
        }

        $token = $this->issueToken([
            'p' => 'unsub',
            'e' => SabEmailSubscriptionStore::normalizeEmail($email),
            't' => $cleanTopic,
        ]);

        return $this->publicOrigin().'/email-subscriptions/unsubscribe?token='.rawurlencode($token);
    }

    /**
     * @return array{email: string, topics: list<string>, locale: string, source_page: string, status: string, confirmed_at: string, updated_at: string, unsubscribed_at: ?string}|null
     */
    public function confirmByToken(string $token): ?array
    {
        $payload = $this->verifyToken($token, 'confirm');
        if ($payload === null) {
            return null;
        }

        $email = SabEmailSubscriptionStore::normalizeEmail((string) ($payload['e'] ?? ''));
        $topics = is_array($payload['t'] ?? null) ? $payload['t'] : [];
        if (! $this->isValidEmail($email)) {
            return null;
        }

        return $this->store->confirm(
            $email,
            $topics,
            (string) ($payload['l'] ?? 'en'),
            (string) ($payload['s'] ?? ''),
        );
    }

    /**
     * @return array{email: string, topic: string}|null
     */
    public function inspectUnsubscribeToken(string $token): ?array
    {
        $payload = $this->verifyToken($token, 'unsub');
        if ($payload === null) {
            return null;
        }

        $email = SabEmailSubscriptionStore::normalizeEmail((string) ($payload['e'] ?? ''));
        if (! $this->isValidEmail($email)) {
            return null;
        }

        $topic = strtolower(trim((string) ($payload['t'] ?? 'all')));
        if ($topic !== 'all' && ! in_array($topic, SabEmailSubscriptionStore::ALL_TOPICS, true)) {
            $topic = 'all';
        }

        return [
            'email' => $email,
            'topic' => $topic,
        ];
    }

    /**
     * @return array{email: string, topic: string, topics: list<string>, status: string, changed: bool}|null
     */
    public function unsubscribeByToken(string $token, ?string $overrideTopic = null): ?array
    {
        $inspected = $this->inspectUnsubscribeToken($token);
        if ($inspected === null) {
            return null;
        }

        $targetTopic = $overrideTopic !== null ? strtolower(trim($overrideTopic)) : $inspected['topic'];
        if ($targetTopic !== 'all' && ! in_array($targetTopic, SabEmailSubscriptionStore::ALL_TOPICS, true)) {
            $targetTopic = $inspected['topic'];
        }

        $result = $this->store->unsubscribe($inspected['email'], $targetTopic);

        return array_merge($result, ['topic' => $targetTopic]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function issueToken(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($json)) {
            throw new RuntimeException('Failed to encode token payload.');
        }

        $encoded = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encoded, $this->resolveSigningKey());

        return $encoded.'.'.$sig;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function verifyToken(string $token, string $expectedPurpose): ?array
    {
        $trimmed = trim($token);
        if ($trimmed === '' || ! str_contains($trimmed, '.')) {
            return null;
        }

        [$encoded, $givenSig] = explode('.', $trimmed, 2);
        if ($encoded === '' || $givenSig === '') {
            return null;
        }

        $expectedSig = hash_hmac('sha256', $encoded, $this->resolveSigningKey());
        if (! hash_equals($expectedSig, $givenSig)) {
            return null;
        }

        $padded = strtr($encoded, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        $rawJson = base64_decode($padded, true);
        if (! is_string($rawJson)) {
            return null;
        }

        $payload = json_decode($rawJson, true);
        if (! is_array($payload) || ($payload['p'] ?? null) !== $expectedPurpose) {
            return null;
        }

        if (isset($payload['exp']) && (int) $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    private function isValidEmail(string $email): bool
    {
        if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            return false;
        }

        $domain = substr($email, $atPos + 1);

        return $domain !== '' && str_contains($domain, '.');
    }

    private function resolveSigningKey(): string
    {
        $raw = $this->signingKey ?? (string) config('app.key', '');
        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        if ($raw === '') {
            throw new RuntimeException('APP_KEY is required to sign subscription tokens.');
        }

        return $raw;
    }

    private function publicOrigin(): string
    {
        return rtrim(SabHost::origin('www'), '/');
    }
}
