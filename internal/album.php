<?php
error_reporting(0);
header('Content-Type: application/json;charset=utf-8');
require __DIR__ . '/common.php';
require_key();

$id = $_GET['id'] ?? '';
if (!ctype_digit($id)) {
    http_response_code(400);
    exit('{"error":"invalid id"}');
}

[, $response] = sc_get("https://api.soundcloud.com/playlists/$id?access=playable,blocked&show_tracks=true");
$result = ['result' => json_decode($response, true)];

if (is_array($result['result']['tracks'] ?? null)) {
    $result['result']['tracks'] = array_map(fn ($item) => [
        'id'          => $item['id'] ?? null,
        'title'       => $item['title'] ?? null,
        'duration'    => $item['duration'] ?? null,
        'user_id'     => $item['user']['id'] ?? null,
        'username'    => $item['user']['username'] ?? null,
        'artwork_url' => $item['artwork_url'] ?? null,
    ], $result['result']['tracks']);
}
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
