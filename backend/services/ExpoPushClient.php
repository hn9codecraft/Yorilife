<?php

declare(strict_types=1);

namespace App\Services;

use App\Utils\Env;

/**
 * Expo push HTTP API. Sends only when EXPO_PUSH_ENABLED=true.
 * EXPO_ACCESS_TOKEN is optional (Expo's enhanced security token). Neither
 * value is written to the repo. FCM and APNs keys stay in the Expo project,
 * not here. When push is off, callers still keep the in-app row.
 */
final class ExpoPushClient
{
    public const ENDPOINT = 'https://exp.host/--/api/v2/push/send';

    /**
     * Test hook. Receives the JSON messages and returns status + raw body.
     * Production leaves this null and uses HTTPS.
     *
     * @var null|callable(list<array<string, mixed>>): array{status: int, body: string}
     */
    public static $transport = null;

    public static function enabled(): bool
    {
        return Env::get('EXPO_PUSH_ENABLED', false) === true;
    }

    /**
     * @param list<array<string, mixed>> $messages Expo push message objects
     * @return array{configured: bool, attempted: int, delivered: int, droppedTokens: list<string>, errors: list<string>}
     */
    public function send(array $messages): array
    {
        if (!self::enabled()) {
            return ['configured' => false, 'attempted' => 0, 'delivered' => 0, 'droppedTokens' => [], 'errors' => ['push_not_configured']];
        }
        if ($messages === []) {
            return ['configured' => true, 'attempted' => 0, 'delivered' => 0, 'droppedTokens' => [], 'errors' => []];
        }

        $delivered = 0;
        $dropped = [];
        $errors = [];
        foreach (array_chunk($messages, 100) as $chunk) {
            $response = $this->post($chunk);
            if ($response['status'] < 200 || $response['status'] >= 300) {
                $errors[] = 'expo_http_' . $response['status'];
                continue;
            }
            $decoded = json_decode($response['body'], true);
            $tickets = is_array($decoded) && isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [];
            foreach ($tickets as $index => $ticket) {
                if (!is_array($ticket)) {
                    $errors[] = 'expo_ticket_invalid';
                    continue;
                }
                if (($ticket['status'] ?? '') === 'ok') {
                    $delivered++;
                    continue;
                }
                $reason = is_array($ticket['details'] ?? null) ? (string) ($ticket['details']['error'] ?? '') : '';
                if ($reason === 'DeviceNotRegistered' && isset($chunk[$index]['to']) && is_string($chunk[$index]['to'])) {
                    $dropped[] = $chunk[$index]['to'];
                }
                $errors[] = $reason !== '' ? $reason : 'expo_ticket_error';
            }
        }

        return [
            'configured' => true,
            'attempted' => count($messages),
            'delivered' => $delivered,
            'droppedTokens' => $dropped,
            'errors' => $errors,
        ];
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @return array{status: int, body: string}
     */
    private function post(array $messages): array
    {
        if (self::$transport !== null) {
            return (self::$transport)($messages);
        }

        $body = json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Accept-Encoding: gzip, deflate',
        ];
        $accessToken = Env::get('EXPO_ACCESS_TOKEN');
        if (is_string($accessToken) && $accessToken !== '') {
            $headers[] = 'Authorization: Bearer ' . $accessToken;
        }

        if (function_exists('curl_init')) {
            $handle = curl_init(self::ENDPOINT);
            if ($handle === false) {
                return ['status' => 0, 'body' => ''];
            }
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
            ]);
            $raw = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            curl_close($handle);

            return ['status' => $status, 'body' => is_string($raw) ? $raw : ''];
        }

        $header = implode("\r\n", $headers);
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => $header,
                'content' => $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents(self::ENDPOINT, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $match) === 1) {
                $status = (int) $match[1];
            }
        }

        return ['status' => $status, 'body' => is_string($raw) ? $raw : ''];
    }
}
