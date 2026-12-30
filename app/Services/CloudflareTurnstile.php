<?php

namespace App\Services;

class CloudflareTurnstile
{
    public static function verify(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json",
                'content' => http_build_query([
                    'secret' => CLOUDFLARE_TURNSTILE_SECRET_KEY,
                    'response' => $token,
                ], '', '&', PHP_QUERY_RFC3986),
                'timeout' => 10,
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $responseBody = @file_get_contents(
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            false,
            $context
        );
        $statusLine = $http_response_header[0] ?? '';
        if ($responseBody === false || !preg_match('/\s2\d\d\s/', $statusLine)) {
            throw new \RuntimeException('Cloudflare Turnstile returned an unsuccessful response.');
        }

        try {
            $response = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException('Cloudflare Turnstile returned invalid JSON.', 0, $exception);
        }
        if (!is_array($response)) {
            throw new \RuntimeException('Cloudflare Turnstile returned an invalid response.');
        }

        return ($response['success'] ?? false) === true;
    }
}
