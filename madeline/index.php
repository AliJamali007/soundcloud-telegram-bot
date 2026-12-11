<?php declare(strict_types=1);

use danog\MadelineProto\API;
use danog\MadelineProto\EventHandler\Filter\FilterCommand;
use danog\MadelineProto\EventHandler\Filter\FilterRegex;
use danog\MadelineProto\EventHandler\Message;
use danog\MadelineProto\EventHandler\Message\PrivateMessage;
use danog\MadelineProto\EventHandler\CallbackQuery;
use danog\MadelineProto\EventHandler\SimpleFilter\FromAdmin;
use danog\MadelineProto\Logger;
use danog\MadelineProto\Settings;
use danog\MadelineProto\SimpleEventHandler;
use Amp\Mysql\MysqlConfig;
use Amp\Mysql\MysqlConnectionPool;
use \Amp\Cancellation;
use danog\MadelineProto\EventHandler\Attributes\Cron;
use Amp\DeferredCancellation;

include __DIR__ . '/../lang/Lang.php';

if (class_exists(API::class)) {

} elseif (file_exists('vendor/autoload.php')) {

    require_once 'vendor/autoload.php';

} else {

    if (!file_exists('madeline.php')) {

        copy('https://phar.madelineproto.xyz/madeline.php', 'madeline.php');

    }

    require_once 'madeline.php';

}

class ReusableCancel {
    /** @var DeferredCancellation[] */
    private array $tokens = [];

    public function create(): Cancellation {
        $dc = new DeferredCancellation();
        $this->tokens[spl_object_id($dc)] = $dc;
        return $dc->getCancellation();
    }

    public function cancel(Cancellation $token): void {
        foreach ($this->tokens as $id => $dc) {
            if ($dc->getCancellation() === $token) {
                $dc->cancel();
                unset($this->tokens[$id]);
                break;
            }
        }
    }
}


require_once __DIR__ . '/../env.php';
define('SC_ADMIN', env('ADMIN', ''));
define('SC_LINK', rtrim(env('PUBLIC_URL', ''), '/') . '/');
define('SC_KEY', env('INTERNAL_KEY', ''));

class MyEventHandler extends SimpleEventHandler
{

    private MySqlConnectionPool $db;
    public const ADMIN = SC_ADMIN;
    public const LINK = SC_LINK;
    public const KEY  = SC_KEY;
    private array $notifiedChats = [];
    private ReusableCancel $canceller;
    private array $userTokens = [];

    public function __sleep(): array
    {
        return ['notifiedChats'];
    }

    public function getReportPeers()
    {
        return [self::ADMIN];
    }

    public function onStart(): void
    {
        $this->logger("The bot was started!");
        $this->logger($this->getFullInfo('MadelineProto'));
        $config = new MysqlConfig(env('DB_HOST', 'localhost'), 3306, env('DB_USER'), env('DB_PASS'), env('DB_NAME'));
        $this->db = new MysqlConnectionPool($config);
        $this->canceller = new ReusableCancel();
        $this->sendMessageToAdmins("The bot was started!");
    }

    #[FilterCommand('rs')]

    public function botRestart(Message & FromAdmin $message)
    {
        $this->restart();
    }

    #[Cron(period: 3600.0)]
    public function cron1(): void
    {
        $this->sendMessageToAdmins("Im Working ".date(DATE_RFC850)."!");
    }

    #[FilterCommand('broadcast')]
    public function broadcastCommand(Message & FromAdmin $message): void
    {
        if (!$message->replyToMsgId) {
            $message->reply("You should reply to the message you want to broadcast.");
            return;
        }
        try {
        $this->broadcastForwardMessages(
            from_peer: $message->senderId,
            message_ids: [$message->replyToMsgId],
            drop_author: true,
            delay: 1
        );
        } catch (\Throwable $e) {
            $message->reply('error');
        }
    }
    
    #[FilterRegex('/(?:https?:\/\/)?(?:[a-z]+\.)?soundcloud\.com\/[^\s"\'<>)]*/')]

    public function userSentUrl(Message $message) 
    {
        $track_id = null;
        $msg      = null;
        try {
            $track_id = json_decode($this->api('internal/resolve.php?url='.urlencode($message->matches[0])));
            // Only numeric ids are tracks (albums come back as "m-123")
            if (is_int($track_id) && $this->getFileId($track_id) == null) {
                $lang = $this->getLang($message->senderId);
                $this->sleep(1);
                $msg = $this->sendMessage(
                    peer: $message->chatId,
                    message: Lang::get('sending',$lang)
                );
                $this->uploadTrack((string) $track_id, $message->senderId, $message->chatId, $lang);
            }
        } catch (\Throwable $e) {
            $this->reportError($message->chatId, $message->senderId, $e, "play url track id = $track_id");
        } finally {
            $msg?->delete();
        }
    }

    #[FilterRegex('/^play_(\d+)_(\d+)$/')]

    public function sendMew(callbackQuery $query) 
    {
        $track_id = $query->matches[1];
        $msg      = null;
        try {
            if ($this->getFileId($track_id) == null) {
                $lang = $this->getLang($query->userId);
                $this->sleep(1);
                $msg = $this->sendMessage(
                    peer: $query->chatId,
                    message: Lang::get('sending',$lang)
                );
                $this->uploadTrack($track_id, $query->userId, $query->chatId, $lang);
            }
        } catch (\Throwable $e) {
            $this->reportError($query->chatId, $query->userId, $e, "play track id = $track_id");
        } finally {
            $msg?->delete();
        }
    }

    #[FilterRegex('/^sendall_(\d+)(?:_(\d+))?$/')]

    public function sendAll(callbackQuery $query) 
    {
        $cancellationToken = $this->canceller->create();
        $this->userTokens[$query->userId][] = $cancellationToken;
        
        $album_id = $query->matches[1];

        try {
            
            $stmt   = $this->db->prepare("SELECT * FROM users WHERE userid = :id");
            $result = $stmt->execute(['id' => $query->userId]);
            
            $lang   = null;
            foreach($result as $row) {
                $lang  = $row['lang'];
            }

            $api      = $this->fileGetContents(self::LINK.'internal/album.php?key='.self::KEY.'&id='.(int) $album_id);
            $url_data = json_decode($api);
            $tracks   = $url_data->result->tracks ?? [];

            $totalTracks = count($tracks);
            $current = 0;

            $msg = $this->messages->sendMessage(
                peer: $query->chatId,
                message: Lang::get('sending_album', $lang, ['percent' => 0 ,'current' => $current, 'total' => $totalTracks])
            );
        

            foreach ($tracks as $track) {

                $current++;
                $track_id  = $track->id;
                $title     = urlencode($track->title)         ?? null;
                $thumb     = $track->artwork_url              ?? null;
                $perf      = urlencode($track->username)      ?? null;
                $duration  = $this->duration($track->duration);
                if ($track->duration/1000 <= 1800) {
                    try {
                        $api       = $this->api('internal/download.php?id='.$track_id, $cancellationToken);
                        $url_data  = json_decode($api);
                        $trackURL  = $url_data->success   ?? null;
                        if ($trackURL != null) {
                            $this->fileGetContents(self::LINK."internal/upload.php?key=".self::KEY."&trackid=$track_id&id=".$query->userId."&title=$title&perf=$perf&dur=$duration&thumb=".urlencode((string) $thumb)."&chatid=".$query->chatId);
                        }
                    } catch (\Amp\CancelledException $e) {
                        throw $e;
                    } catch (\Throwable $e) {
                        $this->logger("sendAll: track $track_id failed: ".$e->getMessage());
                    }
                }

                $progress = ($current / $totalTracks) * 100;
                $progress = number_format($progress, 2);
                $this->messages->editMessage(
                    peer: $query->chatId,
                    id: $msg['id'],
                    message: Lang::get('sending_album', $lang, ['percent' => $progress ,'current' => $current, 'total' => $totalTracks])
                );
            }

            $this->messages->editMessage(
                peer: $query->chatId,
                id: $msg['id'],
                message: Lang::get('all_sent', $lang)
            );
            
        } catch (\Throwable $e) {

            if ($e instanceof \Amp\CancelledException) {
                return;
            }
            $this->messages->sendMessage(
                peer: $query->chatId,
                message: Lang::get('error', $lang));

            $this->messages->sendMessage(
                peer: self::ADMIN,
                message: $e->getMessage().' . in sendall album id = '.$album_id);
            
        }

        if (isset($this->userTokens[$query->userId])) {
            foreach ($this->userTokens[$query->userId] as $token) {
                $this->canceller->cancel($token);
            }
            unset($this->userTokens[$query->userId]);
        }
        
    }

    #[FilterCommand('cancel')]

    public function botCancel(Message & PrivateMessage $message)
    {
        $stmt   = $this->db->prepare("SELECT * FROM users WHERE userid = :id");
        $result = $stmt->execute(['id' => $message->senderId]);
            
        $lang   = null;
        foreach($result as $row) {
            $lang  = $row['lang'];
        }

        $userId = $message->senderId;

        if (!empty($this->userTokens[$userId])) {
    
            foreach ($this->userTokens[$userId] as $token) {
                $this->canceller->cancel($token);
            }
            unset($this->userTokens[$userId]);
            $message->reply(Lang::get('cancel', $lang));
        } else {
            $message->reply(Lang::get('no_cancel', $lang));
        }
    }


    #[FilterRegex('/^\/dl_([a-zA-Z0-9]+)(@[\w_]+)?$/')]

    public function dlTrack(Message $message) 
    {
        $track_id = str_replace(['z','b','U','v','Q','R','K','i','P','f'],[0,1,2,3,4,5,6,7,8,9],$message->matches[1]);
        if (!ctype_digit($track_id)) {
            return;
        }
        $msg = null;
        try {
            $lang = $this->getLang($message->senderId);
            $msg  = $this->sendMessage(
                peer: $message->chatId,
                message: Lang::get('sending',$lang));

            $file_id = $this->getFileId($track_id);
            if ($file_id != null) {
                $trackData = json_decode($this->api("internal/track.php?id=$track_id"));
                $duration  = $this->duration($trackData->result->duration ?? 0);
                $this->messages->sendMedia(
                    peer: $message->chatId,
                    media: $file_id,
                    message: "➤ •ılıılıılılıılıılı• $duration \n@SoundCloudHub_bot");
            } else {
                $this->uploadTrack($track_id, $message->senderId, $message->chatId, $lang);
            }
        } catch (\Throwable $e) {
            $this->reportError($message->chatId, $message->senderId, $e, "dl track id = $track_id");
        } finally {
            $msg?->delete();
        }
    }

    protected function duration($dur) 
    {
            $seconds = floor($dur / 1000);
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;

            return sprintf("%d:%02d", $minutes, $remainingSeconds);
    }
    
    protected function getLang($userId): ?string
    {
        $row = $this->db->execute('SELECT lang FROM users WHERE userid = :id', ['id' => $userId])->fetchRow();

        return $row['lang'] ?? null;
    }

    protected function getFileId($trackId): ?string
    {
        $row = $this->db->execute('SELECT file_id FROM audios WHERE id = :id', ['id' => $trackId])->fetchRow();

        return $row['file_id'] ?? null;
    }

    /** Calls one of our internal scripts (internal/) (they require the shared key). */
    protected function api(string $path, ?Cancellation $cancellation = null): string
    {
        return $this->fileGetContents(self::LINK.$path.(str_contains($path, '?') ? '&' : '?').'key='.self::KEY, $cancellation);
    }

    protected function reportError($chatId, $userId, \Throwable $e, string $where): void
    {
        $this->messages->sendMessage(
            peer: $chatId,
            message: Lang::get('error', $this->getLang($userId)));

        $this->messages->sendMessage(
            peer: self::ADMIN,
            message: $e->getMessage().' . in '.$where);
    }

    /** Download (internal/download.php) -> upload (internal/upload.php) -> remember the file_id. Tells the user when it can't. */
    protected function uploadTrack(string $track_id, int $userId, int $chatId, ?string $lang): bool
    {
        $raw   = $this->api("internal/track.php?id=$track_id");
        $track = json_decode($raw)->result ?? null;
        if (!isset($track->title, $track->duration, $track->user->username)) {
            $this->messages->sendMessage(peer: $chatId, message: Lang::get('cant',$lang));
            $this->messages->sendMessage(peer: self::ADMIN, message: "cant read track $track_id: ".mb_substr($raw, 0, 400));
            return false;
        }

        $url_data = json_decode($this->api('internal/download.php?id='.$track_id));
        if (($url_data->error ?? null) === 30) {
            // Too big: download.php refused before downloading anything, so there is nothing to clean up
            $this->messages->sendMessage(peer: $chatId, message: Lang::get('30',$lang));
            return false;
        }
        if (empty($url_data->success)) {
            $this->messages->sendMessage(peer: $chatId, message: Lang::get('cant',$lang));
            $this->messages->sendMessage(peer: self::ADMIN, message: "cant download $track_id: ".json_encode($url_data));
            return false;
        }

        $query = http_build_query([
            'trackid' => $track_id,
            'id'      => $userId,
            'title'   => $track->title,
            'perf'    => $track->user->username,
            'dur'     => $this->duration($track->duration),
            'thumb'   => $track->thumbnail_url ?? '',
            'chatid'  => $chatId,
        ]);
        $check = json_decode($this->fileGetContents(self::LINK.'internal/upload.php?key='.self::KEY.'&'.$query));

        switch ($check->a ?? null) {
            case 'Done':
                $this->db->execute(
                    'INSERT INTO audios (id, file_id) VALUES (:id, :fileid) ON DUPLICATE KEY UPDATE file_id = VALUES(file_id)',
                    ['id' => $track_id, 'fileid' => $check->b]);
                return true;
            case 30:
                $this->messages->sendMessage(peer: $chatId, message: Lang::get('30',$lang));
                return false;
            default:
                $this->messages->sendMessage(peer: $chatId, message: Lang::get('error',$lang));
                return false;
        }
    }

}

$settings = new Settings;
$settings->getLogger()->setLevel(Logger::LEVEL_WARNING);

MyEventHandler::startAndLoopBot('bot.madeline', env('BOT_TOKEN'), $settings);