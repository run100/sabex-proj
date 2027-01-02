<?php

namespace App\Http\Controllers\Seo;

use App\Http\Controllers\Controller;
use App\Services\Seo\SabEmailSubscriptionService;
use App\Services\Seo\SabEmailSubscriptionStore;
use App\Support\AccessLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class SabEmailSubscriptionController extends Controller
{
    public function store(Request $request, SabEmailSubscriptionService $service): JsonResponse
    {
        if (trim((string) $request->input('website', '')) !== '') {
            return response()->json([
                'ok' => true,
                'code' => 'CONFIRMATION_DISPATCHED',
                'message' => 'Check your inbox and click the confirmation link to activate your SAB alerts.',
            ]);
        }

        $topics = $request->input('topics');
        if (! is_array($topics)) {
            $topics = [];
        }

        try {
            $result = $service->requestSubscription(
                (string) $request->input('email', ''),
                $topics,
                (string) $request->input('locale', 'en'),
                (string) $request->input('source_page', ''),
                AccessLogService::ip($request) ?? (string) $request->ip(),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::error('sab.email-subscribe.failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'ok' => false,
                'code' => 'MAIL_UNAVAILABLE',
                'message' => 'Email delivery is temporarily unavailable. Please try again shortly.',
            ], 503);
        }

        $status = ($result['code'] ?? '') === 'RATE_LIMITED' ? 429 : 200;

        return response()->json($result, $status);
    }

    public function confirm(Request $request, SabEmailSubscriptionService $service): Response
    {
        $token = (string) $request->query('token', '');
        $record = $service->confirmByToken($token);

        if ($record === null) {
            return response()->view('seo.sab.email-subscription-status', [
                'state' => 'invalid',
                'heading' => 'Confirmation Link Expired or Invalid',
                'lead' => 'This confirmation link is invalid or older than 24 hours. Enter your email again on any SAB alert card to receive a fresh link.',
            ], 400);
        }

        return response()->view('seo.sab.email-subscription-status', [
            'state' => 'confirmed',
            'heading' => 'Email Alerts Confirmed',
            'lead' => 'Your Steal a Brainrot alerts are now active for '.$record['email'].'.',
            'email' => $record['email'],
            'topics' => $record['topics'],
            'topicMeta' => SabEmailSubscriptionStore::TOPIC_META,
            'unsubscribeAllUrl' => $service->buildUnsubscribeUrl($record['email'], 'all'),
        ], 200);
    }

    public function showUnsubscribe(
        Request $request,
        SabEmailSubscriptionService $service,
        SabEmailSubscriptionStore $store,
    ): Response {
        $token = (string) $request->query('token', '');
        $inspected = $service->inspectUnsubscribeToken($token);

        if ($inspected === null) {
            return response()->view('seo.sab.email-subscription-status', [
                'state' => 'invalid',
                'heading' => 'Unsubscribe Link Invalid',
                'lead' => 'This unsubscribe link could not be verified.',
            ], 400);
        }

        $existing = $store->find($inspected['email']);
        $targetTopic = $inspected['topic'];
        $targetLabel = $targetTopic === 'all'
            ? 'all Steal a Brainrot email alerts'
            : (SabEmailSubscriptionStore::TOPIC_META[$targetTopic]['label'] ?? $targetTopic);

        return response()->view('seo.sab.email-subscription-status', [
            'state' => 'unsubscribe_prompt',
            'heading' => 'Manage or Unsubscribe Email Alerts',
            'lead' => 'Confirm below to stop '.$targetLabel.' for '.$inspected['email'].'.',
            'email' => $inspected['email'],
            'token' => $token,
            'targetTopic' => $targetTopic,
            'targetLabel' => $targetLabel,
            'topics' => is_array($existing['topics'] ?? null) ? $existing['topics'] : [],
            'topicMeta' => SabEmailSubscriptionStore::TOPIC_META,
        ], 200);
    }

    public function unsubscribe(Request $request, SabEmailSubscriptionService $service): Response
    {
        $token = (string) ($request->query('token', '') ?: $request->input('token', ''));
        $overrideTopic = $request->filled('topic') ? (string) $request->input('topic') : null;
        $outcome = $service->unsubscribeByToken($token, $overrideTopic);

        if ($outcome === null) {
            return response()->view('seo.sab.email-subscription-status', [
                'state' => 'invalid',
                'heading' => 'Unsubscribe Link Invalid',
                'lead' => 'This unsubscribe request could not be verified.',
            ], 400);
        }

        if (str_contains((string) $request->input('List-Unsubscribe', ''), 'One-Click')) {
            return response('Unsubscribed', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $removedTopic = $outcome['topic'];
        $removedLabel = $removedTopic === 'all'
            ? 'all Steal a Brainrot email alerts'
            : (SabEmailSubscriptionStore::TOPIC_META[$removedTopic]['label'] ?? $removedTopic);

        return response()->view('seo.sab.email-subscription-status', [
            'state' => 'unsubscribed',
            'heading' => 'Unsubscribed Successfully',
            'lead' => $outcome['email'].' has been unsubscribed from '.$removedLabel.'.',
            'email' => $outcome['email'],
            'topics' => $outcome['topics'],
            'topicMeta' => SabEmailSubscriptionStore::TOPIC_META,
            'token' => $token,
        ], 200);
    }
}
