<?php
// Uploads an already downloaded track to telegram
ini_set('display_errors', '0');
header('Content-Type: application/json;charset=utf-8');
set_time_limit(0);
ignore_user_abort(true);

require_once __DIR__ . '/common.php';
require_key();
require_once __DIR__ . '/../getid3/getid3/getid3.php';
require_once __DIR__ . '/../getid3/getid3/write.php';

const MAX_BYTES = 30000000;

function bot(string $method, array $data = []): ?object
{
    $ch = curl_init('https://api.telegram.org/bot' . env('BOT_TOKEN') . "/$method");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => $data,
        CURLOPT_TIMEOUT        => 300,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);

    return $res === false ? null : json_decode($res);
}

function fetchCover(?string $url, string $dest): void
{
    $host = (string) parse_url((string) $url, PHP_URL_HOST);
    if (parse_url((string) $url, PHP_URL_SCHEME) === 'https' && preg_match('/(^|\.)(sndcdn|soundcloud)\.com$/', $host)) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false]);
        $img = curl_exec($ch);
        curl_close($ch);
        if ($img) {
            file_put_contents($dest, $img);
            return;
        }
    }
    copy(__DIR__ . '/../assets/default-cover.png', $dest);
}

$trackId = $_GET['trackid'] ?? '';
$chatId  = $_GET['chatid'] ?? '';
$id      = $_GET['id'] ?? '';
if (!ctype_digit($trackId) || !ctype_digit($id) || !preg_match('/^-?\d+$/', $chatId)) {
    http_response_code(400);
    exit('{"a":"error"}');
}

$title    = trim(str_replace(['/', '\\', '.mp3'], ' ', $_GET['title'] ?? '')) ?: 'track';
$perf     = $_GET['perf'] ?? '';
$duration = $_GET['dur'] ?? '';
$music    = __DIR__ . "/../storage/music/soundcloud_$trackId.mp3"; // never taken from the request
$dir      = __DIR__ . "/../storage/tmp/$id";
$mp3File  = "$dir/" . mb_substr(preg_replace('/[^\p{L}\p{N} _().-]/u', '', $title), 0, 80) . '.mp3';
$cover    = "$dir/art.jpg";

register_shutdown_function(function () use ($music, $mp3File, $cover, $dir) {
    foreach ([$music, $mp3File, $cover] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
});

if (!is_file($music)) {
    exit('{"a":"error"}');
}

if (filesize($music) > MAX_BYTES) {
    exit('{"a":30}');
}

is_dir($dir) || mkdir($dir, 0700, true);
copy($music, $mp3File);
fetchCover($_GET['thumb'] ?? null, $cover);

$tagwriter = new getid3_writetags;
$tagwriter->filename          = $mp3File;
$tagwriter->tagformats        = ['id3v2.3'];
$tagwriter->overwrite_tags    = true;
$tagwriter->tag_encoding      = 'UTF-8';
$tagwriter->remove_other_tags = false;
$tagwriter->tag_data = [
    'title'  => [$title],
    'album'  => ["$title @SoundCloudHub_Bot"],
    'artist' => [$perf],
    'attached_picture' => [[
        'data'          => file_get_contents($cover),
        'picturetypeid' => 3,
        'description'   => 'Cover image',
        'mime'          => 'image/jpeg',
    ]],
];
$tagwriter->WriteTags();

$res = bot('sendAudio', [
    'chat_id'   => $chatId,
    'audio'     => new CURLFILE($mp3File),
    'title'     => $title,
    'performer' => $perf,
    'caption'   => "➤ •ılıılıılılıılıılı• $duration \n @SoundCloudHub_bot",
    'thumbnail' => new CURLFILE($cover),
]);

$fileId = $res->result->audio->file_id ?? null;
echo json_encode($fileId ? ['a' => 'Done', 'b' => $fileId] : ['a' => 'error', 'b' => $res->description ?? 'upload failed']);
