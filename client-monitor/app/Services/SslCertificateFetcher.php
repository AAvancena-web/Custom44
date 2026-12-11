<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Reads a host's TLS certificate. Verification is switched off on purpose:
 * we want the expiry date even when the certificate is already invalid.
 */
class SslCertificateFetcher
{
    /**
     * @return array{expires_at: Carbon, issuer: ?string}
     *
     * @throws RuntimeException
     */
    public function fetch(string $host, int $port = 443): array
    {
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
            'SNI_enabled' => true,
            'peer_name' => $host,
        ]]);

        $client = @stream_socket_client(
            "ssl://{$host}:{$port}",
            $errno,
            $errstr,
            config('monitor.ssl_timeout_seconds'),
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($client === false) {
            throw new RuntimeException(trim($errstr) !== '' ? "Could not connect on port {$port}: {$errstr}" : "No SSL certificate found on port {$port}");
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        $parsed = $cert ? openssl_x509_parse($cert) : false;

        if (! $parsed || empty($parsed['validTo_time_t'])) {
            throw new RuntimeException('Could not read the SSL certificate');
        }

        $issuer = $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? null;

        return [
            'expires_at' => Carbon::createFromTimestamp($parsed['validTo_time_t'], config('app.timezone')),
            'issuer' => $issuer ? mb_substr($issuer, 0, 255) : null,
        ];
    }
}
