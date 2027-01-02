<?php

namespace App\Services\Seo;

use App\Mail\SabSubscriptionAlertMail;
use App\Models\SeoGame;
use App\Models\SeoNewsArticle;
use App\Models\SeoSite;
use App\Support\SabHost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

final class SabEmailBroadcastService
{
    public function __construct(
        private readonly SabEmailSubscriptionStore $store,
        private readonly SabEmailSubscriptionService $subscriptionService,
        private readonly SabWikiAdminAbuseScheduleService $adminAbuseSchedule,
        private readonly SabValueChangesService $valueChanges,
    ) {}

    /**
     * @param  array{
     *   campaign?: string,
     *   subject?: string,
     *   headline?: string,
     *   intro?: string,
     *   bullets?: list<string>,
     *   cta_url?: string,
     *   cta_label?: string,
     *   news_slug?: string,
     *   auto_window_minutes?: int,
     *   limit?: int,
     *   dry_run?: bool,
     *   now?: CarbonImmutable
     * }  $options
     * @return array{
     *   topic: string,
     *   campaign_key: string,
     *   subject: string,
     *   matched_subscribers: int,
     *   sent: int,
     *   skipped_duplicate: int,
     *   failed: int,
     *   skipped_reason: ?string,
     *   dry_run: bool
     * }
     */
    public function sendTopicBroadcast(string $topic, array $options = []): array
    {
        $cleanTopic = strtolower(trim($topic));
        if (! in_array($cleanTopic, SabEmailSubscriptionStore::ALL_TOPICS, true)) {
            throw new InvalidArgumentException('Unsupported alert topic: '.$topic);
        }

        $dryRun = (bool) ($options['dry_run'] ?? false);
        $limit = max(0, (int) ($options['limit'] ?? 0));
        $now = ($options['now'] ?? null) instanceof CarbonImmutable
            ? $options['now']
            : CarbonImmutable::now('UTC');

        $composed = $this->composePayload($cleanTopic, $options, $now);
        if ($composed['skipped_reason'] !== null) {
            return [
                'topic' => $cleanTopic,
                'campaign_key' => $composed['campaign_key'],
                'subject' => $composed['subject'],
                'matched_subscribers' => 0,
                'sent' => 0,
                'skipped_duplicate' => 0,
                'failed' => 0,
                'skipped_reason' => $composed['skipped_reason'],
                'dry_run' => $dryRun,
            ];
        }

        $subscribers = $this->store->activeSubscribersForTopic($cleanTopic);
        $matchedTotal = count($subscribers);
        $topicLabel = SabEmailSubscriptionStore::TOPIC_META[$cleanTopic]['label'] ?? $cleanTopic;

        $sent = 0;
        $skippedDuplicate = 0;
        $failed = 0;

        foreach ($subscribers as $subscriber) {
            $email = $subscriber['email'];
            if ($this->store->hasDelivered($composed['campaign_key'], $email)) {
                $skippedDuplicate++;

                continue;
            }

            if ($limit > 0 && $sent >= $limit) {
                break;
            }

            if ($dryRun) {
                $sent++;

                continue;
            }

            $unsubTopicUrl = $this->subscriptionService->buildUnsubscribeUrl($email, $cleanTopic);
            $unsubAllUrl = $this->subscriptionService->buildUnsubscribeUrl($email, 'all');

            try {
                Mail::to($email)->send(new SabSubscriptionAlertMail(
                    subjectLine: $composed['subject'],
                    eyebrow: $composed['eyebrow'],
                    headline: $composed['headline'],
                    intro: $composed['intro'],
                    bullets: $composed['bullets'],
                    ctaUrl: $composed['cta_url'],
                    ctaLabel: $composed['cta_label'],
                    topicLabel: $topicLabel,
                    unsubscribeTopicUrl: $unsubTopicUrl,
                    unsubscribeAllUrl: $unsubAllUrl,
                ));
                $this->store->recordDelivery($composed['campaign_key'], $email, $cleanTopic);
                $sent++;
            } catch (Throwable $e) {
                $failed++;
                Log::error('sab.email-broadcast.send-failed', [
                    'campaign_key' => $composed['campaign_key'],
                    'topic' => $cleanTopic,
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'topic' => $cleanTopic,
            'campaign_key' => $composed['campaign_key'],
            'subject' => $composed['subject'],
            'matched_subscribers' => $matchedTotal,
            'sent' => $sent,
            'skipped_duplicate' => $skippedDuplicate,
            'failed' => $failed,
            'skipped_reason' => null,
            'dry_run' => $dryRun,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{
     *   campaign_key: string,
     *   subject: string,
     *   eyebrow: string,
     *   headline: string,
     *   intro: string,
     *   bullets: list<string>,
     *   cta_url: string,
     *   cta_label: string,
     *   skipped_reason: ?string
     * }
     */
    private function composePayload(string $topic, array $options, CarbonImmutable $now): array
    {
        $origin = rtrim(SabHost::origin('www'), '/');
        $base = match ($topic) {
            SabEmailSubscriptionStore::TOPIC_ADMIN_ABUSE => $this->composeAdminAbusePayload($origin, $options, $now),
            SabEmailSubscriptionStore::TOPIC_CODES_NEWS => $this->composeCodesNewsPayload($origin, $options, $now),
            default => $this->composeValuesDigestPayload($origin, $now),
        };

        $customCampaign = trim((string) ($options['campaign'] ?? ''));
        $customSubject = trim((string) ($options['subject'] ?? ''));
        $customHeadline = trim((string) ($options['headline'] ?? ''));
        $customIntro = trim((string) ($options['intro'] ?? ''));
        $customCtaUrl = trim((string) ($options['cta_url'] ?? ''));
        $customCtaLabel = trim((string) ($options['cta_label'] ?? ''));
        $customBullets = is_array($options['bullets'] ?? null) && $options['bullets'] !== []
            ? array_values(array_map('strval', $options['bullets']))
            : null;

        if ($customCampaign !== '') {
            $base['campaign_key'] = $customCampaign;
        }
        if ($customSubject !== '') {
            $base['subject'] = $customSubject;
        }
        if ($customHeadline !== '') {
            $base['headline'] = $customHeadline;
        }
        if ($customIntro !== '') {
            $base['intro'] = $customIntro;
        }
        if ($customCtaUrl !== '') {
            $base['cta_url'] = $customCtaUrl;
        }
        if ($customCtaLabel !== '') {
            $base['cta_label'] = $customCtaLabel;
        }
        if ($customBullets !== null) {
            $base['bullets'] = $customBullets;
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{campaign_key: string, subject: string, eyebrow: string, headline: string, intro: string, bullets: list<string>, cta_url: string, cta_label: string, skipped_reason: ?string}
     */
    private function composeAdminAbusePayload(string $origin, array $options, CarbonImmutable $now): array
    {
        $windowMinutes = max(0, (int) ($options['auto_window_minutes'] ?? 0));
        $game = $this->resolveSabGame();
        $schedule = $game !== null
            ? $this->adminAbuseSchedule->pageData($game, $now->setTimezone(SabWikiAdminAbuseScheduleService::TIMEZONE))
            : [];
        $nextUp = is_array($schedule['next_up'] ?? null) ? $schedule['next_up'] : null;

        if ($windowMinutes > 0) {
            $secondsUntil = isset($nextUp['seconds_until']) ? (int) $nextUp['seconds_until'] : -1;
            $isLive = ! empty($nextUp['is_live']);
            if ($nextUp === null || $isLive || $secondsUntil <= 0 || $secondsUntil > ($windowMinutes * 60)) {
                return [
                    'campaign_key' => 'admin_abuse:skipped',
                    'subject' => '',
                    'eyebrow' => 'Admin Abuse Alert',
                    'headline' => '',
                    'intro' => '',
                    'bullets' => [],
                    'cta_url' => $origin.'/wiki/admin-abuse',
                    'cta_label' => 'Open Live Timer',
                    'skipped_reason' => 'No upcoming Admin Abuse event within '.$windowMinutes.' minutes.',
                ];
            }
        }

        $eventLabel = (string) ($nextUp['label'] ?? 'Steal a Brainrot Admin Abuse');
        $eventAt = (string) ($nextUp['next_event_at'] ?? $now->format('Y-m-d'));
        $dualTime = (string) ($nextUp['full_dual_time'] ?? ($nextUp['eastern_time'] ?? 'Check live tracker for your local clock'));
        $earlyBird = (string) ($nextUp['early_bird_dual_clock'] ?? '30–60 minutes before main start');

        return [
            'campaign_key' => 'admin_abuse:'.$eventAt,
            'subject' => $eventLabel.' Reminder — Live Countdown & Early Bird Window',
            'eyebrow' => 'Admin Abuse Alert',
            'headline' => $eventLabel.' is coming up',
            'intro' => 'Join a server early before the main window opens so you do not miss Early Bird Secret Lucky Block drops or limited-stock codes.',
            'bullets' => [
                'Scheduled start: '.$dualTime.(! empty($nextUp['utc_clock']) ? ' ('.$nextUp['utc_clock'].')' : ''),
                'Early Bird check-in (~1 hr early): '.$earlyBird,
                'Check fresh drop Exist Counts and Robux values before accepting lobby trade offers.',
            ],
            'cta_url' => $origin.'/wiki/admin-abuse',
            'cta_label' => 'Open Live Countdown & Timezone Tracker',
            'skipped_reason' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{campaign_key: string, subject: string, eyebrow: string, headline: string, intro: string, bullets: list<string>, cta_url: string, cta_label: string, skipped_reason: ?string}
     */
    private function composeCodesNewsPayload(string $origin, array $options, CarbonImmutable $now): array
    {
        $requestedSlug = trim((string) ($options['news_slug'] ?? ''));
        $article = $this->resolveNewsArticle($requestedSlug);

        if ($article !== null) {
            return [
                'campaign_key' => 'codes_news:'.$article->slug,
                'subject' => $article->title.' — SABExistCount',
                'eyebrow' => 'Codes & Update Alert',
                'headline' => $article->title,
                'intro' => trim((string) ($article->excerpt ?: $article->meta_description ?: 'A new Steal a Brainrot update guide is live on SABExistCount.')),
                'bullets' => [
                    'Check active & limited-stock codes on /steal-a-brainrot-codes',
                    'Review updated Brainrot trade prices on /sab-value-list',
                ],
                'cta_url' => $origin.'/news/'.$article->slug,
                'cta_label' => 'Read Full Update Guide',
                'skipped_reason' => null,
            ];
        }

        return [
            'campaign_key' => 'codes_news:'.$now->format('Y-m-d'),
            'subject' => 'Steal a Brainrot Codes & Patch Check ('.$now->format('M j, Y').')',
            'eyebrow' => 'Codes & Update Alert',
            'headline' => 'Latest Steal a Brainrot Codes & Update Status',
            'intro' => 'We refreshed our verified Steal a Brainrot codes list and DLC reward pool.',
            'bullets' => [
                'Verify active codes and step-by-step redemption instructions',
                'Watch Saturday Admin Abuse windows for limited-stock code drops',
            ],
            'cta_url' => $origin.'/steal-a-brainrot-codes',
            'cta_label' => 'Check Verified SAB Codes',
            'skipped_reason' => null,
        ];
    }

    /**
     * @return array{campaign_key: string, subject: string, eyebrow: string, headline: string, intro: string, bullets: list<string>, cta_url: string, cta_label: string, skipped_reason: ?string}
     */
    private function composeValuesDigestPayload(string $origin, CarbonImmutable $now): array
    {
        $bullets = [];
        try {
            [$gainers, $losers] = $this->valueChanges->topMoverSummaries(7, 3);
            foreach ($gainers as $row) {
                $bullets[] = sprintf(
                    'Rising: %s (%s -> %s, %s)',
                    (string) ($row['itemName'] ?? 'Unknown'),
                    (string) ($row['before'] ?? '—'),
                    (string) ($row['after'] ?? '—'),
                    (string) ($row['deltaPctLabel'] ?? 'up'),
                );
            }
            foreach ($losers as $row) {
                $bullets[] = sprintf(
                    'Dropping: %s (%s -> %s, %s)',
                    (string) ($row['itemName'] ?? 'Unknown'),
                    (string) ($row['before'] ?? '—'),
                    (string) ($row['after'] ?? '—'),
                    (string) ($row['deltaPctLabel'] ?? 'down'),
                );
            }
        } catch (Throwable) {
            $bullets = [];
        }

        if ($bullets === []) {
            $bullets = [
                'Browse 450+ priced Brainrots with Robux Value, $/s Income, and Exist Count sorting',
                'Compare 7-day and 30-day gainers and drops on the live Value Changes tracker',
            ];
        }

        return [
            'campaign_key' => 'values_digest:'.$now->format('o-\WW'),
            'subject' => 'SAB Values Weekly Digest — Top Brainrot Gainers & Drops ('.$now->format('M j').')',
            'eyebrow' => 'SAB Values Digest',
            'headline' => 'This Week\'s Biggest Steal a Brainrot Value Movers',
            'intro' => 'Here is your weekly snapshot of notable Robux value swings and trading demand shifts on SABExistCount.',
            'bullets' => $bullets,
            'cta_url' => $origin.'/value-changes',
            'cta_label' => 'View All Value Changes & SAB Values',
            'skipped_reason' => null,
        ];
    }

    private function resolveSabGame(): ?SeoGame
    {
        try {
            $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
            if ($site === null) {
                return null;
            }

            return $site->games()->where('slug', SabSiteContext::GAME_SLUG)->first();
        } catch (Throwable) {
            return null;
        }
    }

    private function resolveNewsArticle(string $slug): ?SeoNewsArticle
    {
        try {
            $site = SeoSite::query()->where('slug', SabRenderService::SITE_SLUG)->first();
            if ($site === null) {
                return null;
            }

            $query = SeoNewsArticle::query()
                ->where('seo_site_id', $site->id)
                ->where('status', 'published');

            if ($slug !== '') {
                return $query->where('slug', $slug)->first();
            }

            return $query->orderByDesc('published_at')->orderByDesc('id')->first();
        } catch (Throwable) {
            return null;
        }
    }
}
