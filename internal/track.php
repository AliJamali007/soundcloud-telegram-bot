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

[$code, $response] = sc_get("https://api.soundcloud.com/tracks/$id");
$data = json_decode($response, true);

if (isset($data['permalink_url'])) {
    $oembed = @file_get_contents('https://soundcloud.com/oembed?format=json&url=' . urlencode($data['permalink_url']));
    $data['thumbnail_url'] = $oembed !== false
        ? (json_decode($oembed, true)['thumbnail_url'] ?? null)
        : ($data['artwork_url'] ?? null);
}
echo json_encode(['result' => $data], JSON_UNESCAPED_UNICODE);
