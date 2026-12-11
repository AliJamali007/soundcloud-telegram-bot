<?php

require_once __DIR__ . '/../env.php';

set_exception_handler(function (Throwable $e): void {
    http_response_code(500);
    header('Content-Type: application/json;charset=utf-8');
    echo json_encode(['error' => $e->getMessage()]);
});

function require_key(): void
{
    $key = env('INTERNAL_KEY', '');
    if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('{"error":"forbidden"}');
    }
}

function sc_token_request($body, $basic = false): ?array
{
    $id     = env('SOUNDCLOUD_CLIENT_ID', '');
    $secret = env('SOUNDCLOUD_CLIENT_SECRET', '');
    $headers = ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'];
    if ($basic) {
        $headers[] = 'Authorization: Basic ' . base64_encode("$id:$secret");
    } else {
        $body += ['client_id' => $id, 'client_secret' => $secret];
    }
    $ch = curl_init('https://secure.soundcloud.com/oauth/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($body),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $data = json_decode((string) curl_exec($ch), true);
    curl_close($ch);

    return isset($data['access_token']) ? $data : null;
}

//Returns a valid access token, renewing it (refresh_token first) only when it expired. No cron needed.
function sc_access_token($force = false): string
{
    $file = __DIR__ . '/../storage/token.json';
    is_dir(dirname($file)) || mkdir(dirname($file), 0700, true);
    $fp = fopen($file, 'c+');
    if (!$fp || !flock($fp, LOCK_EX)) {
        throw new RuntimeException('Cannot lock token file');
    }
    try {
        $t = json_decode((string) stream_get_contents($fp), true) ?: [];
        if (!$force && !empty($t['access']) && ($t['expires'] ?? 0) > time() + 60) {
            return $t['access'];
        }
        $new = !empty($t['refresh'])
            ? sc_token_request(['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh']])
            : null;
        $new ??= sc_token_request(['grant_type' => 'client_credentials'], true);
        if ($new === null) {
            throw new RuntimeException('Could not get a SoundCloud token');
        }
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode([
            'access'  => $new['access_token'],
            'refresh' => $new['refresh_token'] ?? null,
            'expires' => time() + (int) ($new['expires_in'] ?? 3600),
        ]));
        @chmod($file, 0600);

        return $new['access_token'];
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}


function sc_get($url, $extraHeaders = [], $follow = false, $scheme = 'Bearer'): array
{
    for ($try = 0; $try < 2; $try++) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => array_merge(
                ['Accept: application/json; charset=utf-8', "Authorization: $scheme " . sc_access_token($try === 1)],
                $extraHeaders
            ),
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 401) {
            break;
        }
    }

    return [$code, $body === false ? '' : $body];
}
