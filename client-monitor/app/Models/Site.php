<?php

namespace App\Models;

use App\Enums\SeoStatus;
use App\Enums\SiteStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'url',
        'is_active',
        'seo_status',
        'contact_name',
        'contact_email',
        'contact_phone',
        'notes',
    ];

    protected $attributes = [
        'is_active' => true,
        'status' => 'pending',
        'seo_status' => 'not_reviewed',
        'consecutive_failures' => 0,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'status' => SiteStatus::class,
            'seo_status' => SeoStatus::class,
            'consecutive_failures' => 'integer',
            'last_checked_at' => 'datetime',
            'last_status_code' => 'integer',
            'last_response_time_ms' => 'integer',
            'first_failed_at' => 'datetime',
            'down_since' => 'datetime',
            'status_changed_at' => 'datetime',
            'ssl_expires_at' => 'datetime',
            'ssl_checked_at' => 'datetime',
            'ssl_warning_sent_for' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Keep "status" in step with the URL and the monitoring switch.
        static::saving(function (Site $site) {
            $site->url = filled($site->url) ? trim($site->url) : null;

            if ($site->url === null) {
                $site->setStatus(SiteStatus::NoWebsite);
            } elseif (! $site->is_active) {
                $site->setStatus(SiteStatus::Paused);
            } elseif ($site->isDirty('url') || in_array($site->status, [SiteStatus::NoWebsite, SiteStatus::Paused], true)) {
                // New or changed URL, or monitoring switched back on: start fresh.
                $site->setStatus(SiteStatus::Pending);
                $site->consecutive_failures = 0;
                $site->first_failed_at = null;
            }

            if ($site->isDirty('url')) {
                $site->forceFill([
                    'last_checked_at' => null,
                    'last_status_code' => null,
                    'last_response_time_ms' => null,
                    'last_error' => null,
                    'ssl_expires_at' => null,
                    'ssl_issuer' => null,
                    'ssl_checked_at' => null,
                    'ssl_error' => null,
                    'ssl_warning_sent_for' => null,
                ]);
            }
        });
    }

    public function setStatus(SiteStatus $status): void
    {
        if ($this->status !== $status) {
            $this->status = $status;
            $this->status_changed_at = now();
        }

        if ($status !== SiteStatus::Down) {
            $this->down_since = null;
        }
    }

    public function checks(): HasMany
    {
        return $this->hasMany(SiteCheck::class);
    }

    /** Sites the scheduler checks: have a URL and monitoring is on. */
    public function scopeMonitored(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNotNull('url');
    }

    public function scopeSslExpiringSoon(Builder $query): Builder
    {
        return $query->monitored()
            ->whereNotNull('ssl_expires_at')
            ->where('ssl_expires_at', '<=', now()->addDays(config('monitor.ssl_warning_days')));
    }

    /** Orders down sites first, then not-checked-yet, up, paused, no website. */
    public function scopeProblemsFirst(Builder $query): Builder
    {
        return $query->orderByRaw(
            "CASE status WHEN 'down' THEN 0 WHEN 'pending' THEN 1 WHEN 'up' THEN 2 WHEN 'paused' THEN 3 ELSE 4 END"
        )->orderBy('name');
    }

    public function host(): ?string
    {
        return $this->url ? parse_url($this->url, PHP_URL_HOST) : null;
    }

    public function displayUrl(): ?string
    {
        return $this->url ? rtrim(preg_replace('#^https?://#', '', $this->url), '/') : null;
    }

    public function sslDaysLeft(): ?int
    {
        return $this->ssl_expires_at ? (int) floor(now()->diffInDays($this->ssl_expires_at, false)) : null;
    }
}
