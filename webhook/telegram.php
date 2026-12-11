<?php

include __DIR__ . '/database.php';
include __DIR__ . '/../lang/Lang.php';


// Telegram bot api needed methods And OTHER functions that is used in index.php

class RoyaleBot
{
    private string $token;
    private string $api;
    public array $requiredChannels = [];

    public function __construct($token)
    {
        $this->token = $token;
        $this->requiredChannels = array_values(array_filter(array_map('trim', explode(',', (string) env('REQUIRED_CHANNELS', '')))));
        $this->api   = "https://api.telegram.org/bot{$token}/";
    }

    public function checkRemoteIPisTelegram()
    {
        $tg_ip_ranges = [
            ['lower' => '149.154.160.0', 'upper' => '149.154.175.255'],
            ['lower' => '91.108.4.0', 'upper' => '91.108.7.255'],
        ];
        $ip_dec = (float) sprintf("%u", ip2long($_SERVER['REMOTE_ADDR']));
        foreach ($tg_ip_ranges as $tg_ip_range) {
            $lower_dec = (float) sprintf("%u", ip2long($tg_ip_range['lower']));
            $upper_dec = (float) sprintf("%u", ip2long($tg_ip_range['upper']));
            if ($ip_dec >= $lower_dec and $ip_dec <= $upper_dec)
                return true;
        }
        return false;
    }

    public function checkMembership($userId)
    {

        $notJoined = [];

        foreach ($this->requiredChannels as $channel) {
            $response = $this->request('getChatMember', [
                'chat_id' => $channel,
                'user_id' => $userId,
            ]);

            $status = $response['result']['status'] ?? 'left';

            if (in_array($status, ['left', 'kicked'])) {
                $notJoined[] = $channel;
            }
        }

        return $notJoined;
    }

    private function request($method, $params)
    {
        $ch = curl_init($this->api . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $params,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        return json_decode($res, true) ?: [];
    }

    public function send($chatId, $text, $markup = null, $messageId = null)
    {
        $params = [
            'chat_id'             => $chatId,
            'text'                => $text,
            'reply_to_message_id' => $messageId,
            'parse_mode'          => 'HTML'
        ];
        if ($markup) {
            $params['reply_markup'] = json_encode($markup);
        }
        return $this->request('sendMessage', $params);
    }

    public function sendAudio($chatId, $audio, $title = null, $performer = null, $thumb = null, $caption = null) 
    {
        return $this->request('sendAudio', [
            'chat_id'           => $chatId,
            'title'             => $title,
            'audio'             => $audio,
            'thumbnail'         => $thumb,
            'performer'         => $performer,
            'caption'           => $caption
        ]);
    }

    public function sendPhoto($chatId, $photo, $caption, $markup = null)
    {
        return $this->request('sendPhoto', [
            'chat_id'           => $chatId,
            'photo'             => $photo,
            'caption'           => $caption,
            'parse_mode'        => 'HTML',
            'reply_markup'      => json_encode($markup)
        ]);
    }

    public function editMarkup($chatId, $msgId, $markup)
    {
        $this->request('editMessageReplyMarkup', [
            'chat_id'           => $chatId,
            'message_id'        => $msgId,
            'reply_markup'      => json_encode($markup)
        ]);
    }

    public function editMessage($chatId, $text, $msgId, $markup)
    {
        $this->request('editMessageText', [
            'chat_id'           => $chatId,
            'text'              => $text,
            'message_id'        => $msgId,
            'reply_markup'      => json_encode($markup),
            'parse_mode'        => 'HTML'
        ]);
    }

    public function editMedia($chatId, $media, $msgId, $markup) 
    {
        $this->request('editMessageMedia', [
            'chat_id'           => $chatId,
            'message_id'        => $msgId,
            'media'             => json_encode($media),
            'reply_markup'      => json_encode($markup)
        ]);
    }

    public function editCaption($chatId, $caption, $msgId, $markup) 
    {
        $this->request('editMessageCaption', [
            'chat_id'           => $chatId,
            'message_id'        => $msgId,
            'caption'           => $caption,
            'parse_mode'        => 'HTML',
            'reply_markup'      => json_encode($markup)
        ]);
    }

    public function delete($chatId, $msgId)
    {
        $this->request('deleteMessage', [
            'chat_id'           => $chatId,
            'message_id'        => $msgId
        ]);
    }

    public function select($sql, $params = [])
    {
        global $pdo;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function update($sql, $params = [])
    {
        global $pdo;
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }

    private function setData($userid, $column, $data)
    {
        
        $this->update("UPDATE users SET $column = :mode WHERE userid = :userid",[
            ':userid' => $userid,
            ':mode'   => $data
        ]);

    }

    public function changeSettings($entery, $userid)
    {
        switch ($entery) {
            case 'track':
                return $this->setData($userid,'search_mode','track');
            case 'user':
                return $this->setData($userid,'search_mode','user');
            case 'album':
                return $this->setData($userid,'search_mode','album');
            case 'default':
                return $this->setData($userid,'filter','default');
            case 'view':
                return $this->setData($userid,'filter','view');
            case 'like':
                return $this->setData($userid,'filter','like');
            case 'new':
                return $this->setData($userid,'filter','new');
            case 'old':
                return $this->setData($userid,'filter','old');
        }
    }

    public function settingsMenu($userid, $lang) 
    {
        $stmt   = $this->select("SELECT search_mode FROM users WHERE userid = :userid",[':userid' => $userid]);
        $mode   = $stmt[0]['search_mode'];
        $stmt   = $this->select("SELECT `filter` FROM users WHERE userid = :userid",[':userid' => $userid]);
        $filter = $stmt[0]['filter'];

        $b1 = ($mode   == "track")     ? '✅' : '☑️';
        $b2 = ($mode   == "user")      ? '✅' : '☑️';
        $b3 = ($mode   == "album")     ? '✅' : '☑️';
        $b4 = ($filter == "view")      ? '✅' : '☑️';
        $b5 = ($filter == "like")      ? '✅' : '☑️';
        $b6 = ($filter == "new")       ? '✅' : '☑️';
        $b7 = ($filter == "old")       ? '✅' : '☑️';
        $b8 = ($filter == "default")   ? '✅' : '☑️';
 
        return [
            'inline_keyboard' => [
                [['text' => Lang::get('mode',$lang), 'callback_data' => 'none']],
                [['text' => Lang::get('track',$lang) . $b1,   'callback_data' => 'setting_track'],
                    ['text' => Lang::get('user',$lang) . $b2, 'callback_data' => 'setting_user'],
                    ['text' => Lang::get('album',$lang) . $b3,  'callback_data' => 'setting_album']],
                [['text' => Lang::get('filter',$lang), 'callback_data' => 'none']],
                [['text' => Lang::get('view',$lang) . $b4,   'callback_data' => 'setting_view'],
                    ['text' => Lang::get('like',$lang) . $b5,   'callback_data' => 'setting_like'],
                    ['text' => Lang::get('new',$lang) . $b6,    'callback_data' => 'setting_new'],
                    ['text' => Lang::get('old',$lang) . $b7,    'callback_data' => 'setting_old']],
                [['text' =>Lang::get('default',$lang) . $b8, 'callback_data' => 'setting_default']]
            ]
        ];
    }

    public function searchSongMenu($userid, $lang) 
    {
        $stmt   = $this->select("SELECT search_mode FROM users WHERE userid = :userid",[':userid' => $userid]);
        $mode   = $stmt[0]['search_mode'];
        $stmt   = $this->select("SELECT `filter` FROM users WHERE userid = :userid",[':userid' => $userid]);
        $filter = $stmt[0]['filter'];

        $b1 = ($mode   == "track")     ? '✅' : '☑️';
        $b2 = ($mode   == "user")      ? '✅' : '☑️';
        $b3 = ($mode   == "album")     ? '✅' : '☑️';

        return [
            'inline_keyboard' => [
                [['text' => Lang::get('track',$lang) . $b1,   'callback_data' => 'settings_track'],
                    ['text' => Lang::get('user',$lang) . $b2, 'callback_data' => 'settings_user'],
                    ['text' => Lang::get('album',$lang) . $b3,  'callback_data' => 'settings_album']]
            ]
        ];
    }

    public function saveList($userid, $items, $type = null)
    {
        switch ($type) {
            case 'album':
                $this->update("UPDATE users SET album = :album WHERE userid = :userid",[
                    ':album' => $items,
                    ':userid' => $userid
                ]);
                break;
            case 'user':
                $this->update("UPDATE users SET user = :user WHERE userid = :userid",[
                    ':user' => $items,
                    ':userid' => $userid
                ]);
                break;                
            default:
                $this->update("UPDATE users SET search = :search WHERE userid = :userid",[
                    ':search' => $items,
                    ':userid' => $userid
                ]);
                break;
        }
    }
    
    public function loadMenu($userid, $type = null)
    {
        switch ($type) {
            case 'album':
                $stmt = $this->select("SELECT album FROM users WHERE userid = :userid",[':userid' => $userid]);
                $json = $stmt[0]['album'];
                $data = json_decode($json, true);
                return $data['result']['tracks'] ?? [];

            case 'user':
                $stmt = $this->select("SELECT user FROM users WHERE userid = :userid",[':userid' => $userid]);
                $json = $stmt[0]['user'];
                $data = json_decode($json, true);
                return $data['result'] ?? [];

            default: 
                $stmt = $this->select("SELECT search FROM users WHERE userid = :userid",[':userid' => $userid]);
                $json = $stmt[0]['search'];
                $data = json_decode($json, true);
                return $data['result'] ?? [];
        }
    }

    public function buildMenu($items, $type, $page = 1, $albumId = null, $lang = null, $userId = null)
    {
        $perPage = 8;
        $total   = max(1, ceil(count($items) / $perPage));
        $page    = max(1, min($page, $total));
        $slice   = array_slice($items, ($page - 1) * $perPage, $perPage);

        $kb     = [];
        $button = [];

        if ($type === 'album_info') {
            $kb[] = [[
                'text' => Lang::get('sendall',$lang),
                'callback_data' => 'sendall_'.$albumId
            ]];
        }
        if ($type === 'useralbum_info') {
            $kb[] = [[
                'text' => Lang::get('sendall',$lang),
                'callback_data' => 'sendall_'.$albumId.'_'.$userId
            ]];
        }
        foreach ($slice as $item) {
            switch ($type) {
                case 'track':
                    $text     = "{$item['title']} | {$item['user']} ({$item['duration']})";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;

                case 'user':
                    $text     = "{$item['username']}";
                    $callback = 'user_' . $item['id'];
                    break;

                case 'album':
                    $text     = "{$item['title']}";
                    $callback = 'albumi_' . $item['id'];
                    break;

                case 'album_info':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;

                case 'album_infoo':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;

                case 'useralbum_info':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;

                case 'useralbum_infoo':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;                

                case 'user_tracks':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;    

                case 'user_top':
                    $text     = "{$item['title']}";
                    $callback = 'play_' . $item['id'] . '_' . $item['user_id'];
                    break;            
                    
                case 'user_albums':
                    $text     = "{$item['title']}";
                    $callback = 'albumi_' . $item['id'].'_back';
                    break;                           
                
            }
            if ($type != 'user_albums') {
            $kb[] = [[
                'text' => $text,
                'callback_data' => $callback
            ]];
            } else {
                        $button[] = [
            'text' => $text,
            'callback_data' => $callback
                ];
            }
        }

        if ($type == "user_albums") {
            $kb = array_chunk($button,2);
        }

        $nav = [];
        if ($type != 'user_tracks' and $type != 'user_top' and $type != 'user_albums') {
            if ($page > 1)          $nav[] = ['text' => '⬅️', 'callback_data' => 'page_' . ($page - 1) . '_' . $type . '_' . $albumId . '_' . $userId];
            $nav[] = ['text' => "{$page}/{$total}", 'callback_data' => 'noop'];
            if ($page < $total)     $nav[] = ['text' => '➡️', 'callback_data' => 'page_' . ($page + 1) . '_' . $type . '_' . $albumId. '_' . $userId];
        } else {
            if ($page > 1)          $nav[] = ['text' => '⬅️', 'callback_data' => 'page_' . ($page - 1) . '_' . $type . '_' . $userId];
            $nav[] = ['text' => "{$page}/{$total}", 'callback_data' => 'noop'];
            if ($page < $total)     $nav[] = ['text' => '➡️', 'callback_data' => 'page_' . ($page + 1) . '_' . $type . '_' . $userId];    
        }
        $kb[] = $nav;

        if ($type === 'user_tracks' or $type == 'user_top' or $type == 'user_albums') {
            $kb[] = [[
                'text' => Lang::get('back',$lang),
                'callback_data' => 'back_'.$userId
            ]];
        }
        elseif ($type == 'useralbum_info' or $type == 'useralbum_infoo') {
            $kb[] = [[
                'text' => Lang::get('back',$lang),
                'callback_data' => 'back2_'.$userId
            ]];
        }
        return ['inline_keyboard' => $kb];
    }

}
