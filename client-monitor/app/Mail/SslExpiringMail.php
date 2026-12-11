<?php

namespace App\Mail;

use App\Models\Site;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class SslExpiringMail extends Mailable
{
    /** @param Collection<int, Site> $sites */
    public function __construct(public Collection $sites) {}

    public function envelope(): Envelope
    {
        $count = $this->sites->count();
        $days = config('monitor.ssl_warning_days');

        return new Envelope(subject: $count === 1
            ? "[SSL] {$this->sites->first()->name}: certificate expires within {$days} days"
            : "[SSL] {$count} certificates expire within {$days} days");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.ssl-expiring', with: [
            'dashboardLink' => url('/'),
        ]);
    }
}
