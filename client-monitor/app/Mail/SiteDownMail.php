<?php

namespace App\Mail;

use App\Filament\Resources\SiteResource;
use App\Models\Site;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SiteDownMail extends Mailable
{
    public function __construct(public Site $site) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[DOWN] {$this->site->name} ({$this->site->displayUrl()})");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.site-down', with: [
            'site' => $this->site,
            'siteLink' => SiteResource::getUrl('view', ['record' => $this->site]),
        ]);
    }
}
