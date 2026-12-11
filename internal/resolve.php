<?php
error_reporting(0);
require __DIR__ . '/common.php';
require_key();

$url = preg_replace('/^https?:\/\/m\./', 'https://', $_GET['url'] ?? '');
$url = preg_replace('/\?.*/', '', $url);
if (!preg_match('~^(https?://)?([a-z]+\.)?soundcloud\.com/~i', $url)) {
    http_response_code(400);
    exit;
}

[, $response] = sc_get('https://api.soundcloud.com/resolve?url=' . urlencode($url));
$location = json_decode($response, true)['location'] ?? '';

if (preg_match('/soundcloud:tracks:(\d+)/', $location, $m)) {
    echo $m[1];
} elseif (preg_match('/soundcloud:playlists:(\d+)/', $location, $m)) {
    echo "m-$m[1]";
}
