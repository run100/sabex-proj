<?php

namespace App\Services\Seo;

use Carbon\CarbonImmutable;
use RuntimeException;

final class SabEmailSubscriptionStore
{
    public const TOPIC_ADMIN_ABUSE = 'admin_abuse';

    public const TOPIC_CODES_NEWS = 'codes_news';

    public const TOPIC_VALUES_DIGEST = 'values_digest';

    /** @var list<string> */
    public const ALL_TOPICS = [
        self::TOPIC_ADMIN_ABUSE,
        self::TOPIC_CODES_NEWS,
        self::TOPIC_VALUES_DIGEST,
    ];

    /** @var array<string, array{label: string, desc: string}> */
    public const TOPIC_META = [
        self::TOPIC_ADMIN_ABUSE => [
            'label' => 'Admin Abuse Reminders',
            'desc' => 'Saturday updates, Taco Tuesday & Early Bird pre-event alerts',
        ],
        self::TOPIC_CODES_NEWS => [
            'label' => 'New Codes & Major Updates',
            'desc' => 'Verified redeem codes and major Steal a Brainrot patch notes',
        ],
        self::TOPIC_VALUES_DIGEST => [
            'label' => 'SAB Values Weekly Digest',
            'desc' => 'Biggest Robux value gainers, drops, and demand shifts',
        ],
    ];

    private readonly string $subscribersPath;

    private readonly string $deliveriesPath;

    public function __construct(?string $subscribersPath = null, ?string $deliveriesPath = null)
    {
        $this->subscribersPath = $subscribersPath ?: (string) config('sab.email_subscribers_path', storage_path('app/seo/sab-subscribers.json'));
        $this->deliveriesPath = $deliveriesPath ?: (string) config('sab.email_deliveries_path', storage_path('app/seo/sab-email-deliveries.json'));
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * @param  array<int|string, mixed>  $topics
     * @return list<string>
     */
    public static function normalizeTopics(array $topics): array
    {
        $requested = array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $topics
        );

        return array_values(array_filter(
            self::ALL_TOPICS,
            static fn (string $allowed): bool => in_array($allowed, $requested, true)
        ));
    }

    /**
     * @return array{email: string, topics: list<string>, locale: string, source_page: string, status: string, confirmed_at: string, updated_at: string, unsubscribed_at: ?string}|null
     */
    public function find(string $email): ?array
    {
        $normalized = self::normalizeEmail($email);
        if ($normalized === '') {
            return null;
        }

        $doc = $this->readJsonDocument($this->subscribersPath, ['version' => 1, 'subscribers' => []]);
        $record = $doc['subscribers'][$normalized] ?? null;

        return is_array($record) ? $record : null;
    }

    /**
     * @param  array<int|string, mixed>  $topics
     * @return array{email: string, topics: list<string>, locale: string, source_page: string, status: string, confirmed_at: string, updated_at: string, unsubscribed_at: ?string}
     */
    public function confirm(string $email, array $topics, string $locale = 'en', string $sourcePage = ''): array
    {
        $normalizedEmail = self::normalizeEmail($email);
        if ($normalizedEmail === '') {
            throw new RuntimeException('Subscriber email cannot be empty.');
        }

        $cleanTopics = self::normalizeTopics($topics);
        if ($cleanTopics === []) {
            $cleanTopics = self::ALL_TOPICS;
        }

        $now = CarbonImmutable::now('UTC')->toIso8601String();
        $cleanLocale = substr( preg_replace('/[^a-z]/', '', strtolower($locale)) ?: 'en', 0, 5);
        $cleanSource = substr(trim($sourcePage), 0, 160);
        $saved = null;

        $this->mutateJsonDocument(
            $this->subscribersPath,
            ['version' => 1, 'updated_at' => $now, 'subscribers' => []],
            static function (array $doc) use ($normalizedEmail, $cleanTopics, $cleanLocale, $cleanSource, $now, &$saved): array {
                $subscribers = is_array($doc['subscribers'] ?? null) ? $doc['subscribers'] : [];
                $existing = is_array($subscribers[$normalizedEmail] ?? null) ? $subscribers[$normalizedEmail] : null;

                $mergedTopics = $cleanTopics;
                if ($existing !== null && ($existing['status'] ?? '') === 'active') {
                    $mergedTopics = self::normalizeTopics(array_merge(
                        is_array($existing['topics'] ?? null) ? $existing['topics'] : [],
                        $cleanTopics
                    ));
                }

                $record = [
                    'email' => $normalizedEmail,
                    'topics' => $mergedTopics,
                    'locale' => $cleanLocale !== '' ? $cleanLocale : 'en',
                    'source_page' => $cleanSource !== '' ? $cleanSource : (string) ($existing['source_page'] ?? ''),
                    'status' => 'active',
                    'confirmed_at' => (string) ($existing['confirmed_at'] ?? $now),
                    'updated_at' => $now,
                    'unsubscribed_at' => null,
                ];

                $subscribers[$normalizedEmail] = $record;
                ksort($subscribers);
                $saved = $record;

                return [
                    'version' => 1,
                    'updated_at' => $now,
                    'subscribers' => $subscribers,
                ];
            }
        );

        /** @var array{email: string, topics: list<string>, locale: string, source_page: string, status: string, confirmed_at: string, updated_at: string, unsubscribed_at: ?string} $saved */
        return $saved;
    }

    /**
     * @return array{email: string, topics: list<string>, status: string, changed: bool}
     */
    public function unsubscribe(string $email, ?string $topic = null): array
    {
        $normalizedEmail = self::normalizeEmail($email);
        if ($normalizedEmail === '') {
            return ['email' => '', 'topics' => [], 'status' => 'unsubscribed', 'changed' => false];
        }

        $cleanTopic = $topic !== null ? strtolower(trim($topic)) : 'all';
        if ($cleanTopic === '') {
            $cleanTopic = 'all';
        }

        $now = CarbonImmutable::now('UTC')->toIso8601String();
        $outcome = [
            'email' => $normalizedEmail,
            'topics' => [],
            'status' => 'unsubscribed',
            'changed' => false,
        ];

        $this->mutateJsonDocument(
            $this->subscribersPath,
            ['version' => 1, 'updated_at' => $now, 'subscribers' => []],
            static function (array $doc) use ($normalizedEmail, $cleanTopic, $now, &$outcome): array {
                $subscribers = is_array($doc['subscribers'] ?? null) ? $doc['subscribers'] : [];
                $existing = $subscribers[$normalizedEmail] ?? null;
                if (! is_array($existing)) {
                    return $doc;
                }

                $currentTopics = self::normalizeTopics(is_array($existing['topics'] ?? null) ? $existing['topics'] : []);
                $remainingTopics = ($cleanTopic === 'all' || ! in_array($cleanTopic, self::ALL_TOPICS, true))
                    ? []
                    : array_values(array_filter($currentTopics, static fn (string $t): bool => $t !== $cleanTopic));

                $nextStatus = $remainingTopics === [] ? 'unsubscribed' : 'active';
                $changed = $remainingTopics !== $currentTopics || ($existing['status'] ?? '') !== $nextStatus;

                $existing['topics'] = $remainingTopics;
                $existing['status'] = $nextStatus;
                $existing['updated_at'] = $now;
                if ($nextStatus === 'unsubscribed') {
                    $existing['unsubscribed_at'] = $now;
                }

                $subscribers[$normalizedEmail] = $existing;
                $outcome = [
                    'email' => $normalizedEmail,
                    'topics' => $remainingTopics,
                    'status' => $nextStatus,
                    'changed' => $changed,
                ];

                return [
                    'version' => 1,
                    'updated_at' => $now,
                    'subscribers' => $subscribers,
                ];
            }
        );

        return $outcome;
    }

    /**
     * @return list<array{email: string, topics: list<string>, locale: string, source_page: string, status: string, confirmed_at: string, updated_at: string, unsubscribed_at: ?string}>
     */
    public function activeSubscribersForTopic(string $topic): array
    {
        $cleanTopic = strtolower(trim($topic));
        if (! in_array($cleanTopic, self::ALL_TOPICS, true)) {
            return [];
        }

        $doc = $this->readJsonDocument($this->subscribersPath, ['version' => 1, 'subscribers' => []]);
        $subscribers = is_array($doc['subscribers'] ?? null) ? $doc['subscribers'] : [];
        $matched = [];

        foreach ($subscribers as $record) {
            if (! is_array($record) || ($record['status'] ?? '') !== 'active') {
                continue;
            }
            $topics = self::normalizeTopics(is_array($record['topics'] ?? null) ? $record['topics'] : []);
            if (in_array($cleanTopic, $topics, true)) {
                $matched[] = $record;
            }
        }

        return $matched;
    }

    /**
     * @return array{total: int, active: int, unsubscribed: int, by_topic: array<string, int>}
     */
    public function stats(): array
    {
        $doc = $this->readJsonDocument($this->subscribersPath, ['version' => 1, 'subscribers' => []]);
        $subscribers = is_array($doc['subscribers'] ?? null) ? $doc['subscribers'] : [];

        $byTopic = array_fill_keys(self::ALL_TOPICS, 0);
        $active = 0;
        $unsubscribed = 0;

        foreach ($subscribers as $record) {
            if (! is_array($record)) {
                continue;
            }
            if (($record['status'] ?? '') === 'active') {
                $active++;
                foreach (self::normalizeTopics(is_array($record['topics'] ?? null) ? $record['topics'] : []) as $topic) {
                    $byTopic[$topic]++;
                }
            } else {
                $unsubscribed++;
            }
        }

        return [
            'total' => count($subscribers),
            'active' => $active,
            'unsubscribed' => $unsubscribed,
            'by_topic' => $byTopic,
        ];
    }

    public function hasDelivered(string $campaignKey, string $email): bool
    {
        $normalizedEmail = self::normalizeEmail($email);
        $cleanCampaign = trim($campaignKey);
        if ($normalizedEmail === '' || $cleanCampaign === '') {
            return false;
        }

        $doc = $this->readJsonDocument($this->deliveriesPath, ['version' => 1, 'campaigns' => []]);
        $recipients = $doc['campaigns'][$cleanCampaign]['recipients'] ?? null;

        return is_array($recipients) && isset($recipients[$normalizedEmail]);
    }

    public function recordDelivery(string $campaignKey, string $email, string $topic): void
    {
        $normalizedEmail = self::normalizeEmail($email);
        $cleanCampaign = trim($campaignKey);
        if ($normalizedEmail === '' || $cleanCampaign === '') {
            return;
        }

        $now = CarbonImmutable::now('UTC')->toIso8601String();
        $this->mutateJsonDocument(
            $this->deliveriesPath,
            ['version' => 1, 'updated_at' => $now, 'campaigns' => []],
            static function (array $doc) use ($cleanCampaign, $normalizedEmail, $topic, $now): array {
                $campaigns = is_array($doc['campaigns'] ?? null) ? $doc['campaigns'] : [];
                if (count($campaigns) > 120 && ! isset($campaigns[$cleanCampaign])) {
                    $campaigns = array_slice($campaigns, -100, null, true);
                }

                $entry = is_array($campaigns[$cleanCampaign] ?? null)
                    ? $campaigns[$cleanCampaign]
                    : ['topic' => $topic, 'created_at' => $now, 'recipients' => []];
                $entry['topic'] = $topic;
                $entry['updated_at'] = $now;
                $entry['recipients'][$normalizedEmail] = $now;
                $campaigns[$cleanCampaign] = $entry;

                return [
                    'version' => 1,
                    'updated_at' => $now,
                    'campaigns' => $campaigns,
                ];
            }
        );
    }

    /**
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    private function readJsonDocument(string $path, array $default): array
    {
        if (! is_file($path)) {
            return $default;
        }

        $raw = @file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            return $default;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $default;
    }

    /**
     * Serialize concurrent writers via flock on a sibling lockfile and replace via atomic rename.
     *
     * @param  array<string, mixed>  $default
     * @param  callable(array<string, mixed>): array<string, mixed>  $mutator
     */
    private function mutateJsonDocument(string $path, array $default, callable $mutator): void
    {
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Unable to create directory for JSON store: '.$dir);
        }

        $lockPath = $path.'.lock';
        $lockHandle = @fopen($lockPath, 'cb+');
        if ($lockHandle === false) {
            throw new RuntimeException('Unable to open lockfile: '.$lockPath);
        }

        try {
            if (! flock($lockHandle, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire exclusive lock: '.$lockPath);
            }

            $current = $this->readJsonDocument($path, $default);
            $next = $mutator($current);
            $encoded = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (! is_string($encoded)) {
                throw new RuntimeException('Failed to encode JSON document.');
            }

            $tmpPath = $path.'.tmp.'.getmypid().'.'.bin2hex(random_bytes(4));
            if (file_put_contents($tmpPath, $encoded."\n") === false) {
                @unlink($tmpPath);
                throw new RuntimeException('Failed to write temporary JSON document.');
            }

            if (! @rename($tmpPath, $path)) {
                @unlink($tmpPath);
                throw new RuntimeException('Failed to atomically replace JSON document.');
            }
        } finally {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }
    }
}
