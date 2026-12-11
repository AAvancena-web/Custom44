<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteCheck extends Model
{
    use Prunable;

    public $timestamps = false;

    protected $fillable = [
        'site_id',
        'is_up',
        'status_code',
        'response_time_ms',
        'error',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'is_up' => 'boolean',
            'status_code' => 'integer',
            'response_time_ms' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** History older than MONITOR_HISTORY_DAYS is deleted nightly by model:prune. */
    public function prunable(): Builder
    {
        return static::where('checked_at', '<', now()->subDays(config('monitor.history_days')));
    }
}
