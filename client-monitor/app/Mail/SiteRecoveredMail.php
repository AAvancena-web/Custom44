<?php

namespace App\Mail;

use App\Filament\Resources\SiteResource;
use App\Models\Site;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

class SiteRecoveredMail extends Mailable
{
    public string $downtime;

    public function __construct(public Site $site, public Carbon $downSince)
    {
        $this->downtime = $downSince->diffForHumans(now(), [
            'syntax' => CarbonInterface::DIFF_ABSOLUTE,
            'parts' => 2,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[RECOVERED] {$this->site->name} is back up (down for {$this->downtime})");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.site-recovered', with: [
            'siteLink' => SiteResource::getUrl('view', ['record' => $this->site]),
        ]);
    }
}
