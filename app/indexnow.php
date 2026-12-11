<?php
declare(strict_types=1);

const MMSEI_INDEXNOW_HOST = 'maanmsei.com';
const MMSEI_INDEXNOW_DEFAULT_KEY = '605f0a6bb57b4b479cdc24e9f1722c58';

function indexnow_key(): string {
    return env('INDEXNOW_KEY', MMSEI_INDEXNOW_DEFAULT_KEY);
}

function indexnow_site_url(string $path): string {
    return 'https://' . MMSEI_INDEXNOW_HOST . '/' . ltrim($path, '/');
}

function indexnow_submit_urls(array $urls): array {
    if (env('APP_ENV') !== 'production') return ['success' => false, 'status' => 0, 'count' => 0, 'message' => 'IndexNow is disabled outside production.'];

    $key = indexnow_key();
    if (!preg_match('/^[a-f0-9]{32}$/i', $key)) return ['success' => false, 'status' => 0, 'count' => 0, 'message' => 'IndexNow key is not configured correctly.'];

    $urlList = [];
    foreach ($urls as $candidate) {
        if (!is_string($candidate)) continue;
        $parts = parse_url($candidate);
        if (!is_array($parts) || !in_array(strtolower($parts['host'] ?? ''), [MMSEI_INDEXNOW_HOST, 'www.'.MMSEI_INDEXNOW_HOST], true)) continue;
        $path = $parts['path'] ?? '/';
        $urlList[] = indexnow_site_url($path);
    }
    $urlList = array_values(array_unique($urlList));
    if (!$urlList) return ['success' => true, 'status' => 0, 'count' => 0, 'message' => 'There are no site URLs to submit.'];

    $payload = json_encode([
        'host' => MMSEI_INDEXNOW_HOST,
        'key' => $key,
        'keyLocation' => indexnow_site_url($key.'.txt'),
        'urlList' => $urlList,
    ], JSON_UNESCAPED_SLASHES);
    if ($payload === false) return ['success' => false, 'status' => 0, 'count' => 0, 'message' => 'Could not prepare the IndexNow request.'];

    $status = 0;
    if (function_exists('curl_init')) {
        $curl = curl_init('https://api.indexnow.org/IndexNow');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
        ]);
        curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
    } else {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json; charset=utf-8\r\n",
            'content' => $payload,
            'timeout' => 8,
            'ignore_errors' => true,
        ]]);
        @file_get_contents('https://api.indexnow.org/IndexNow', false, $context);
        foreach ($http_response_header ?? [] as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $header, $match)) $status = (int)$match[1];
        }
    }

    return ['success' => $status >= 200 && $status < 300, 'status' => $status, 'count' => count($urlList), 'message' => $status >= 200 && $status < 300 ? 'IndexNow accepted the URL list.' : 'IndexNow request did not return a successful response.'];
}
