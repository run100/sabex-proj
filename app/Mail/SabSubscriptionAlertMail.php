<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

class SabSubscriptionAlertMail extends Mailable
{
    /**
     * @param  list<string>  $bullets
     */
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $eyebrow,
        public readonly string $headline,
        public readonly string $intro,
        public readonly array $bullets,
        public readonly string $ctaUrl,
        public readonly string $ctaLabel,
        public readonly string $topicLabel,
        public readonly string $unsubscribeTopicUrl,
        public readonly string $unsubscribeAllUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            text: [
                'List-Unsubscribe' => '<'.$this->unsubscribeAllUrl.'>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.sab-subscription-alert',
            with: [
                'eyebrow' => $this->eyebrow,
                'headline' => $this->headline,
                'intro' => $this->intro,
                'bullets' => $this->bullets,
                'ctaUrl' => $this->ctaUrl,
                'ctaLabel' => $this->ctaLabel,
                'topicLabel' => $this->topicLabel,
                'unsubscribeTopicUrl' => $this->unsubscribeTopicUrl,
                'unsubscribeAllUrl' => $this->unsubscribeAllUrl,
            ],
        );
    }
}
