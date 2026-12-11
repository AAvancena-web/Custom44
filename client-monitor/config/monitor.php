<?php

return [

    /*
    | How often (in minutes) every active site is checked. 1 to 60.
    */
    'interval_minutes' => (int) env('MONITOR_INTERVAL_MINUTES', 5),

    /*
    | HTTP settings for each check.
    */
    'timeout_seconds' => (int) env('MONITOR_TIMEOUT', 20),
    'connect_timeout_seconds' => (int) env('MONITOR_CONNECT_TIMEOUT', 10),
    'concurrency' => (int) env('MONITOR_CONCURRENCY', 10),
    'verify_ssl' => (bool) env('MONITOR_VERIFY_SSL', true),
    'user_agent' => env(
        'MONITOR_USER_AGENT',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'
    ),

    /*
    | Status codes (besides 2xx and 3xx) that still mean "the server answered",
    | e.g. a firewall blocking bots.
    */
    'up_status_codes' => array_map('intval', array_filter(explode(',', env('MONITOR_UP_STATUS_CODES', '401,403,429')))),

    /*
    | A site is marked down only after this many consecutive failed rounds.
    | Each round already includes one retry.
    */
    'failures_before_down' => max(1, (int) env('MONITOR_FAILURES_BEFORE_DOWN', 2)),

    /*
    | Seconds to wait before retrying failed sites within the same round.
    */
    'retry_delay_seconds' => (int) env('MONITOR_RETRY_DELAY', 3),

    /*
    | If every site in a round fails (and there are at least this many), the
    | problem is almost certainly this server's own connection, not the
    | clients' sites: the round is ignored instead of sending a flood of alerts.
    */
    'ignore_round_if_all_fail_min_sites' => (int) env('MONITOR_ALL_FAIL_MIN_SITES', 5),

    /*
    | SSL certificate checks.
    */
    'ssl_warning_days' => (int) env('MONITOR_SSL_WARNING_DAYS', 14),
    'ssl_timeout_seconds' => (int) env('MONITOR_SSL_TIMEOUT', 10),

    /*
    | Check history older than this is deleted every night.
    */
    'history_days' => (int) env('MONITOR_HISTORY_DAYS', 90),

    /*
    | Daily summary email: time and timezone it is sent in.
    */
    'summary_time' => env('MONITOR_SUMMARY_TIME', '08:00'),
    'summary_timezone' => env('MONITOR_SUMMARY_TIMEZONE', 'Asia/Manila'),

    /*
    | A response slower than this (ms) is highlighted as slow.
    */
    'slow_threshold_ms' => (int) env('MONITOR_SLOW_THRESHOLD_MS', 3000),

    /*
    | Extra alert recipients, comma separated, in addition to users with
    | "Receives alerts" switched on.
    */
    'alert_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_EMAILS', ''))))),

];
