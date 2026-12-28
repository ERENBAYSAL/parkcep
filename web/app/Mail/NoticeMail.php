<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Markalı bildirim e-postası: başlık, birkaç paragraf ve isteğe bağlı düğme. HTML ve düz metin gönderir. */
class NoticeMail extends Mailable
{
    /** @param list<string> $lines */
    public function __construct(
        public string $recipientName,
        public string $heading,
        public array $lines,
        public ?string $buttonLabel = null,
        public ?string $buttonUrl = null,
        public ?string $footnote = null,
        public bool $showPreferences = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: config('app.name').' - '.$this->heading);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.html.notice',
            text: 'mail.text.notice',
            with: [
                'appName' => config('app.name'),
                'name' => $this->recipientName,
                'title' => $this->heading,
                'lines' => $this->lines,
                'buttonLabel' => $this->buttonLabel,
                'url' => $this->buttonUrl,
                'footnote' => $this->footnote,
                'showPreferences' => $this->showPreferences,
                'preferencesUrl' => rtrim((string) config('app.url'), '/').'/account',
            ],
        );
    }
}
