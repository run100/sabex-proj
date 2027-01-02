<?php

namespace App\Mail;

use App\Services\Seo\SabEmailSubscriptionStore;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SabSubscriptionConfirmMail extends Mailable
{
    /**
     * @param  list<string>  $topics
     */
    public function __construct(
        public readonly string $email,
        public readonly array $topics,
        public readonly string $confirmUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirm your Steal a Brainrot email alerts — SABExistCount',
        );
    }

    public function content(): Content
    {
        $topicLabels = [];
        foreach ($this->topics as $topic) {
            $meta = SabEmailSubscriptionStore::TOPIC_META[$topic] ?? null;
            if ($meta !== null) {
                $topicLabels[] = $meta['label'].' — '.$meta['desc'];
            }
        }

        return new Content(
            view: 'emails.sab-subscription-confirm',
            with: [
                'email' => $this->email,
                'topicLabels' => $topicLabels,
                'confirmUrl' => $this->confirmUrl,
            ],
        );
    }
}
