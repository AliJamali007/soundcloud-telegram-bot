<?php
error_reporting(0);
set_time_limit(0);
ignore_user_abort(true); 
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/common.php';
require_key();

const MAX_BYTES = 30000000;      // Bot API upload limit we allow
const MP3_BYTES_PER_SECOND = 16000; // hls_mp3_128 = 128 kbps

function fail(int $code, string $error, array $extra = []): never
{
    http_response_code($code);
    echo json_encode(['error' => $error] + $extra, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$id = $_GET['id'] ?? '';
if (!ctype_digit($id)) {
    fail(400, 'Invalid track ID');
}

$outputDir = __DIR__ . '/../storage/music';
if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true)) {
    fail(500, 'Cannot create music directory');
}

foreach (glob("$outputDir/soundcloud_*.mp3") ?: [] as $old) {
    if (filemtime($old) < time() - 3600) {
        @unlink($old);
    }
}

// 1. streams
[$code, $response] = sc_get("https://api.soundcloud.com/tracks/soundcloud:tracks:$id/streams", [], false, 'OAuth');
$data = json_decode($response, true);
if ($code !== 200 || !is_array($data)) {
    fail($code ?: 502, 'SoundCloud API error', ['http_code' => $code]);
}
$hlsUrl = $data['hls_mp3_128_url'] ?? null;
if (!$hlsUrl) {
    fail(404, 'HLS MP3 URL not found');
}

// 2. playlist
[$code, $m3u8] = sc_get($hlsUrl, [], true, 'OAuth');
if ($code !== 200) {
    fail($code ?: 502, 'HLS returned error', ['http_code' => $code]);
}
$segments = [];
foreach (preg_split('/\R/', $m3u8) as $line) {
    $line = trim($line);
    if (stripos($line, 'http') === 0) {
        $segments[] = $line;
    }
}
if (!$segments) {
    fail(404, 'No audio segments found');
}

// 3. Too big? Decide from the playlist BEFORE downloading anything.
preg_match_all('/#EXTINF:([\d.]+)/', $m3u8, $m);
if (array_sum($m[1]) * MP3_BYTES_PER_SECOND > MAX_BYTES) {
    echo json_encode(['error' => 30]);
    exit;
}

// 4. download
$fileName = "soundcloud_$id.mp3";
$filePath = "$outputDir/$fileName";
$file     = fopen($filePath, 'wb');
if (!$file) {
    fail(500, 'Cannot create output file');
}
register_shutdown_function(function () use (&$done, $filePath) {
    if (!$done) {
        @unlink($filePath);
    }
});

$done = false;
foreach ($segments as $i => $segmentUrl) {
    $ch = curl_init($segmentUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => ['Accept: audio/mpeg'],
    ]);
    $audio = curl_exec($ch);
    $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($audio === false || $code < 200 || $code >= 300) {
        fclose($file);
        fail(502, 'Failed to download segment', ['segment' => $i + 1, 'http_code' => $code]);
    }
    fwrite($file, $audio);
}
fclose($file);

$fileSize = filesize($filePath);
if (!$fileSize) {
    fail(500, 'Generated MP3 is empty');
}
$done = true;

echo json_encode([
    'success'   => true,
    'track_id'  => $id,
    'segments'  => count($segments),
    'size'      => $fileSize,
    'file'      => $fileName,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
