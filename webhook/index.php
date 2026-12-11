<?php

// Main source of botapi (webhook)
// Class is from telegram.php
include __DIR__ . '/telegram.php';
include __DIR__ . '/soundcloud-api.php';

$bot             = new RoyaleBot(BOT_TOKEN);

if(!$bot->checkRemoteIPisTelegram())
    die('Wake up And Go to The Gym !');

// Needed Telegram Updates
$update          = json_decode(file_get_contents('php://input'));
$message         = $update->message                    ?? null;
$text            = $update->message->text              ?? null;
$callback_query  = $update->callback_query             ?? null;
$inline_query    = $update->inline_query               ?? null;
$new             = $update->message->new_chat_member   ?? null;
$channels        = $bot->requiredChannels;

if ($text) {

    $messageId = $message->message_id; 
    $text      = trim($message->text ?? '');    
    $chat_id   = $message->chat->id;
    $user_id   = $message->from->id;
    $chat_type = $message->chat->type;

    $stmt    = $bot->select("SELECT lang FROM users WHERE userid = :userid",['userid' => $user_id]);
    $lang    = $stmt[0]['lang'];
    $stmt    = $pdo->prepare("SELECT COUNT(*) FROM users WHERE userid = :userid");
    $stmt->execute([':userid' => $user_id]);
    $count   = $stmt->fetchColumn();

    $stmt    = $bot->select("SELECT is_member FROM users WHERE userid = :userid",['userid' => $user_id]);
    $member  = $stmt[0]['is_member'];
    if ($count == 0 && $chat_type == 'private') {
        $stmt = $pdo->prepare("INSERT INTO users (userid) VALUES (:userid)");
        $stmt->execute([
            ':userid' => $user_id,
        ]);
        $bot->send($chat_id, "Choose your Language:",['inline_keyboard' =>[
            [['text' => "English 🇬🇧",'callback_data' => 'lang_en'],
                ['text' => "پارسی 🇮🇷",'callback_data' => 'lang_fa']],
            [['text' => "Russian 🇷🇺",'callback_data' => 'lang_ru']]
            ]]);
        $bot->update("UPDATE users SET is_member = :bool WHERE userid = :userid",[
            ':userid' => $user_id,
            ':bool'   => true
        ]);
    }

    if ($member == false && $chat_type == 'private') {

        $bot->send($chat_id, "Choose your Language:",['inline_keyboard' =>[
            [['text' => "English 🇬🇧",'callback_data' => 'lang_en'],
                ['text' => "پارسی 🇮🇷",'callback_data' => 'lang_fa']],
            [['text' => "Russian 🇷🇺",'callback_data' => 'lang_ru']]
            ]]);

        $bot->update("UPDATE users SET is_member = :bool WHERE userid = :userid",[
            ':userid' => $user_id,
            ':bool'   => true
        ]);
    }
    
    $notJoined = $bot->checkMembership($user_id);
    foreach ($channels as $channel) {
        $buttons[] = [
            'text' => ltrim($channel, '@'),
            'url'  => "https://t.me/" . ltrim($channel, '@'),
        ];
    }
    if (!empty($notJoined) && $chat_type == 'private') {
        $bot->send($chat_id, Lang::get('joine',$lang), ['inline_keyboard' => [$buttons]]);
    } 
    elseif (preg_match('/^\/start\b/', $text) && $chat_type == 'private') {
        $res  = $bot->send($chat_id, '🎶', ['keyboard' => [
            [['text' => Lang::get('search_button',$lang)],['text' => Lang::get('settings_button',$lang)]],
            [['text' => Lang::get('dono_button',$lang)]]
        ], 'resize_keyboard' => true]);
        $msg  = $res['result']['message_id'];
        $bot->send($chat_id, Lang::get('start',$lang), ['inline_keyboard' => [
            [['text' => Lang::get('add', $lang), 'url' => 'http://t.me/SoundcloudHub_bot?startgroup=new']]
        ]]);

    } 

    elseif (preg_match('/\/start(?:@[^ ]+)?/', $text, $m) && in_array($chat_type, ['group','supergroup'])) {
        
            $bot->send($chat_id, Lang::get('join_group', $lang));
    }

    elseif (preg_match('/^\/settings\b/', $text) or in_array($text, ['⚙️ Settings','⚙️ تنظیمات','⚙️ Настройки']) && $chat_type == 'private') {

        $menu = $bot->settingsMenu($user_id,$lang);
        $bot->send($chat_id,Lang::get('setting',$lang),$menu);
    } 

    elseif (in_array($text, ['🔎 Search Songs', '🔍 جستجوی آهنگ', '🔍 Поиск песен', '/search']) && $chat_type == 'private') {

        $menu = $bot->searchSongMenu($user_id, $lang);
        $bot->send($chat_id, Lang::get('search_song', $lang), $menu);

    }

    elseif (in_array($text, ['Donate & Love 🧡', 'دونیت و حمایت 🧡', 'Пожертвования и поддержка 🧡']) && $chat_type == 'private') {

        $bot->send($chat_id, Lang::get('dono', $lang), $menu);

    }

    elseif (preg_match('/^\/cancel\b/', $text) && $chat_type == 'private') {
        
        return ;

    }

    elseif (strpos($text, '/dl_') !== false && in_array($chat_type,['group','supergroup','private']) ) {
        
        return ;

    }

    elseif (preg_match('/^\/lang\b/', $text) && $chat_type == 'private') {

        $bot->send($chat_id, "Choose your Language:",['inline_keyboard' =>[
            [['text' => "English 🇬🇧",'callback_data' => 'lang_en'],
                ['text' => "پارسی 🇮🇷",'callback_data' => 'lang_fa']],
            [['text' => "Russian 🇷🇺",'callback_data' => 'lang_ru']]
            ]]);
        
    } else {

        if (preg_match('/(?:https?:\/\/)?(?:[a-z]+\.)?soundcloud\.com\/[^\s"\'<>)]*/',$text, $m)) {

            $track_id = getId($m[0]);

            if ($track_id != null) {

                $check = explode('-',$track_id);
                if ($check[0] != 'm' and $check[0] != 'u') {
                    
                    $trackData = json_decode(getTrack($track_id));
                    $userid    = $trackData->result->user->id;
                    $title     = $trackData->result->title;
                    $thumb     = $trackData->result->thumbnail_url;
                    $release   = $trackData->result->created_at;
                    $genre     = $trackData->result->genre;
                    $performer = $trackData->result->user->username;
                    $view      = $trackData->result->playback_count; 
                    $like      = $trackData->result->favoritings_count;
                    $duration  = duration($trackData->result->duration);
                    if ($chat_type == 'private') {
                        $bot->sendPhoto($chat_id, $thumb, Lang::get('info',$lang,['title'=>$title,'user'=>$performer,
                        'genre'=>$genre,'release'=>$release,'view'=>$view,'like'=>$like]),['inline_keyboard' =>[
                            [['text' => $performer,'callback_data' => 'user_'.$userid]]
                            ]]);
                    }
                    $stmt = $bot->select("SELECT file_id FROM audios WHERE id = :id",['id' => $track_id]);
                    $file_id = $stmt[0]['file_id'];
                
                    if ($file_id != null) { 
                        
                        $bot->sendAudio($chat_id, $file_id,null,null,null,"➤ •ılıılıılılıılıılı• $duration \n @SoundCloudHub_bot");

                    } 
                } else {
                    if ($check[0] != 'u' && $chat_type == 'private') {
                        $album_id = $check[1];
                        $bot->send($chat_id, Lang::get('view_album', $lang), ['inline_keyboard' =>[
                            [['text' => Lang::get('view_button', $lang),'callback_data' => 'albumi_' . $album_id]]
                        ]]);
                    } else {
                        if ($chat_type == 'private') {
                            $userid = $check[1];
                            $bot->send($chat_id, Lang::get('view_user', $lang), ['inline_keyboard' =>[
                                [['text' => Lang::get('view_button', $lang),'callback_data' => 'user_' . $userid]]
                            ]]);
                        } else {
                            $bot->send($chat_id, Lang::get('private', $lang));
                        }
                    }
                }

            } else {

                $bot->send($chat_id, Lang::get('invalid',$lang));

            }

        } else {
            if ($chat_type == 'private') {
                $res_2  = $bot->send($chat_id, Lang::get('searching',$lang));
                $msg_2  = $res_2['result']['message_id'];
                $stmt   = $bot->select("SELECT search_mode FROM users WHERE userid = :userid",[':userid' => $user_id]);
                $mode   = $stmt[0]['search_mode'];
                $stmt   = $bot->select("SELECT `filter` FROM users WHERE userid = :userid",[':userid' => $user_id]);
                $filter = $stmt[0]['filter']; 

                switch ($mode) {
                    case "track": 
                        $items = searchTracks($text,$filter);
                        break;
                    case "user":
                        $items = searchUsers($text);
                        break;
                    case "album":
                        $items = searchAlbums($text); 
                        break;
                }

                $stmt = $bot->select("SELECT search_id FROM users WHERE userid = :userid",[':userid' => $user_id]);
                $msg  = $stmt[0]['search_id'];
                $bot->delete($chat_id,$msg);
                if (isset(json_decode($items,true)['result'][0])) {

                    $bot->saveList($user_id,$items);
                    $data = $bot->loadMenu($user_id);
                    $menu = $bot->buildMenu($data,$mode,1);
                    $res  = $bot->send($chat_id, Lang::get('search',$lang).Lang::get($mode,$lang).' | /settings', $menu);
                    $msg  = $res['result']['message_id'];
                    $bot->update("UPDATE users SET search_id = :id WHERE userid = :userid",[
                        ':id' => $msg,
                        ':userid' => $user_id
                    ]);
                } else {
                    $bot->send($chat_id, Lang::get('no_result',$lang));
                }
                $bot->delete($chat_id, $msg_2);
            }
        } 

    }
    if ($chat_type == 'group' or $chat_type == 'supergroup') {

        if ($count == 0) {
            $stmt = $pdo->prepare("INSERT INTO users (userid) VALUES (:userid)");
            $stmt->execute([
                ':userid' => $user_id,
            ]);
            $bot->update("UPDATE users SET is_member = :bool WHERE userid = :userid",[
                ':userid' => $user_id,
                ':bool'   => false
            ]);
        }

        if (preg_match('/\/start(?:@[^ ]+)?/', $text, $m)){

            return;

        }

        if (preg_match('/^[\/.]s\s+(.+)$/', $text, $m)) {
            try{
            $res_2  = $bot->send($chat_id, Lang::get('searching',$lang));
            $msg_2  = $res_2['result']['message_id'];
            $items   = searchTracks($m[1]);
            $slice = array_slice(json_decode($items,true)['result'], 0, 8);

            if (isset(json_decode($items)->result[0])) {
                
                $resText = '';
                $key     = 1;
                foreach ($slice as $item) {

                    $id       = str_replace([0,1,2,3,4,5,6,7,8,9],['z','b','U','v','Q','R','K','i','P','f'],$item['id']);
                    $title    = $item['title'];
                    $user     = $item['user'];
                    $duration = $item['duration'];
                    $resText .= "{$key}. <b>$title</b> | $user \n🕒 $duration \n📥 /dl_$id \n▪️▪️▪️▪️▪️▪️▪️▪️▪️\n\n";
                    $key++;
                }

                $bot->send($chat_id, Lang::get('search_group', $lang)."\n\n".$resText);


            } else {
                $bot->send($chat_id, Lang::get('no_result',$lang), null, $messageId);
            }
            $bot->delete($chat_id, $msg_2);
        } catch (\Throwable $e) {
            $bot->send($chat_id, $e->getMessage());
        }
        } 
    }
} 

if ($callback_query) {

    $cb_id   = $callback_query->id;
    $data    = $callback_query->data;
    $message = $callback_query->message;
    $user_id = $callback_query->from->id ?? null;
    $chat_id = $message->chat->id;
    $msg_id  = $message->message_id;
    $stmt    = $bot->select("SELECT lang FROM users WHERE userid = :userid",[':userid' => $user_id]);
    $lang    = $stmt[0]['lang'];

    if (preg_match('/^page_(\d+)_([a-z_]+)(?:_([^_]*))?(?:_([^_]*))?$/', $data, $m)) {
        switch ($m[2]) {
            case 'album_info':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'album');
                $menu  = $bot->buildMenu($items,'album_info', $page, $m[3], $lang);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            case 'album_infoo':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'album');
                $menu  = $bot->buildMenu($items,'album_infoo', $page, $m[3], $lang);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            case 'useralbum_info':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'album');
                $menu  = $bot->buildMenu($items,'useralbum_info', $page, $m[3], $lang, $m[4]);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            case 'useralbum_infoo':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'album');
                $menu  = $bot->buildMenu($items,'useralbum_infoo', $page, $m[3], $lang, $m[4]);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;                

            case 'user_tracks':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'user');
                $menu  = $bot->buildMenu($items,'user_tracks', $page, null, $lang, $m[3]);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            case 'user_top':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'user');
                $menu  = $bot->buildMenu($items,'user_top', $page, null, $lang, $m[3]);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            case 'user_albums':
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id, 'user');
                $menu  = $bot->buildMenu($items,'user_albums', $page, null, $lang, $m[3]);
                $bot->editMarkup($chat_id, $msg_id, $menu);
                break;

            default:
                $page  = (int)$m[1];
                $items = $bot->loadMenu($user_id);
                $stmt  = $bot->select("SELECT search_mode FROM users WHERE userid = :userid",[':userid' => $user_id]);
                $mode  = $stmt[0]['search_mode'];
                $menu  = $bot->buildMenu($items,$mode,$page);
                $bot->editMarkup($chat_id, $msg_id, $menu);
        } 
    }

    elseif (preg_match('/(setting)_(\w+)/', $data, $m)) {

        $bot->changeSettings($m[2],$user_id);
        $menu = $bot->settingsMenu($user_id,$lang);
        $bot->editMarkup($chat_id, $msg_id, $menu);

    }

    elseif (preg_match('/(settings)_(\w+)/', $data, $m)) {

        $bot->changeSettings($m[2],$user_id);
        $menu = $bot->searchSongMenu($user_id,$lang);
        $bot->editMarkup($chat_id, $msg_id, $menu);

    }

    elseif (preg_match('/^lang_(\w{2})$/', $data, $m)) {

        $bot->update("UPDATE users SET lang = :lang WHERE userid = :userid",[
            ':userid' => $user_id,
            ':lang' => $m[1] 
        ]);
        $stmt = $bot->select("SELECT lang FROM users WHERE userid = :userid",[':userid' => $user_id]);
        $lang = $stmt[0]['lang'];
        $bot->delete($chat_id,$msg_id);
        $res  = $bot->send($chat_id, '🎶', ['keyboard' => [
            [['text' => Lang::get('search_button',$lang)],['text' => Lang::get('settings_button',$lang)]],
            [['text' => Lang::get('dono_button',$lang)]]
        ], 'resize_keyboard' => true]);
        $msg  = $res['result']['message_id'];
        $bot->send($chat_id, Lang::get('start',$lang), ['inline_keyboard' => [
            [['text' => Lang::get('add', $lang), 'url' => 'http://t.me/SoundcloudHub_bot?startgroup=new']]
        ]]);

    }

    elseif (preg_match('/^play_(\d+)_(\d+)$/', $data, $m)) {
        
        $track_id  = $m[1];
        $userid    = $m[2];
        $trackData = json_decode(getTrack($track_id));
        $title     = $trackData->result->title;
        $thumb     = $trackData->result->thumbnail_url;
        $release   = $trackData->result->created_at;
        $genre     = $trackData->result->genre;
        $performer = $trackData->result->user->username;
        $view      = $trackData->result->playback_count; 
        $like      = $trackData->result->favoritings_count;
        $duration  = duration($trackData->result->duration);
        $bot->sendPhoto($chat_id, $thumb, Lang::get('info',$lang,['title'=>$title,'user'=>$performer,
        'genre'=>$genre,'release'=>$release,'view'=>$view,'like'=>$like]),['inline_keyboard' =>[
            [['text' => $performer,'callback_data' => 'user_'.$userid]],
            [['text' => "On Soundcloud",'url' => $trackData->result->permalink_url]]
            ]]);
        
        $stmt    = $bot->select("SELECT file_id FROM audios WHERE id = :id",[':id' => $track_id]);
        $file_id = $stmt[0]['file_id']   ?? null;
        if ($file_id != null) { 
            
            $bot->sendAudio($chat_id, $file_id,null,null,null,"➤ •ılıılıılılıılıılı• $duration \n @SoundCloudHub_bot");

        }
    }

    elseif (preg_match('/^albumi_(\d+)(?:_(.+))?$/', $data, $m)) {

        $items  = albumInfo($m[1]);
        $result = json_decode($items);
        $bot->saveList($user_id, $items, 'album');
        $data   = $bot->loadMenu($user_id, 'album');
        switch ($m[2]) {
            case 'back':
                $menu   = $bot->buildMenu($data,'useralbum_info', 1, $result->result->id, $lang, $result->result->user->id);
                break;
            default:
                $menu   = $bot->buildMenu($data,'album_info', 1, $result->result->id, $lang);
                break;
        }
        $title        = $result->result->title;
        $thumb        = $result->result->thumbnail_url;
        $performer    = $result->result->user->username;
        $track_count  = $result->result->track_count;
        $type         = $result->result->type;
        $release      = $result->result->created_at;
        $duration     = duration($result->result->duration);

        if ($thumb != null) {

            $media  = ['type' => 'photo', 'media' => $thumb, 'caption'=> Lang::get('album_info',$lang,
            ['title' => $title, 'perf' => $performer, 'count' => $track_count, 'type' => $type,
            'release' => $release, 'duration' => $duration]),'parse_mode' => 'HTML'];

            $bot->editMedia($chat_id, $media, $msg_id, $menu);

        } else {

            $bot->editMessage($chat_id,Lang::get('album_info',$lang,
            ['title' => $title, 'perf' => $performer, 'count' => $track_count, 'type' => $type,
            'release' => $release, 'duration' => $duration]), $msg_id, $menu);

        }
    }

    elseif (preg_match('/^sendall_(\d+)(?:_(\d+))?$/', $data, $m)) {

        $data   = $bot->loadMenu($user_id, 'album');
        if ($m[2] == null) {        
            $menu   = $bot->buildMenu($data,'album_infoo', 1, $m[1], $lang);
        } else {
            $menu   = $bot->buildMenu($data,'useralbum_infoo', 1, $m[1], $lang, $m[2]);
        }
        $bot->editMarkup($chat_id, $msg_id, $menu);

    }

    elseif (preg_match('/(user)_(\w+)/', $data, $m)) {
        
        $stmt = $bot->select("SELECT usermenu_id FROM users WHERE userid = :userid",[':userid' => $user_id]);
        $msg  = $stmt[0]['usermenu_id'];
        $bot->delete($chat_id,$msg);

        $userid      = $m[2];
        $user        = json_decode(getUser($userid));
        $firstname   = $user->result->first_name        ?? null;
        $lastname    = $user->result->last_name         ?? null;
        $username    = $user->result->username          ?? null;
        $tracks      = $user->result->track_count       ?? null;
        $followers   = $user->result->followers_count   ?? null;
        $followings  = $user->result->followings_count  ?? null;
        $created     = $user->result->created_at        ?? null;
        $description = $user->result->description       ?? null;
        $profile     = $user->result->profile           ?? null;
        $created     = explode(' ',$created)[0]         ?? null;
        $description = ($description != null)  ?  substr($description,0,300) : 'No Description';

        $userText    = Lang::get('user_info', $lang,
            ['firstname' => $firstname, 'lastname' => $lastname, 'count' => $tracks,
            'username' => $username, 'followers' => $followers, 'followings' => $followings,
            'created' => $created, 'description' => $description]);

        $bot->update("UPDATE users SET user_info = :info WHERE userid = :userid",[
            ':userid' => $user_id,
            ':info'   => $userText
        ]);

        $userTrack    = Lang::get('user_tracks', $lang);
        $userAlbums   = Lang::get('user_albums', $lang);
        $userTop      = Lang::get('user_top', $lang);

        $menu        = ['inline_keyboard' =>[
            [['text' => $userTrack,'callback_data' => 'tracks_'.$userid],
                ['text' => $userAlbums,'callback_data' => 'albums_'.$userid]],
            [['text' => $userTop,'callback_data' => 'top_'.$userid]],
            ]];
        if ($profile != null) {

            $res = $bot->sendPhoto($chat_id, $profile, $userText, $menu);

        } else {

            $res = $bot->send($chat_id, $userText, $menu);

        }
        $msg  = $res['result']['message_id'];
        $bot->update("UPDATE users SET usermenu_id = :id WHERE userid = :userid",[
            ':id' => $msg,
            ':userid' => $user_id
        ]);
    }

    elseif (preg_match('/(tracks)_(\w+)/', $data, $m)) {

        $items  = userTracks($m[2]);
        $result = json_decode($items);
        if (isset($result->result[0])) {

            $bot->saveList($user_id, $items, 'user');
            $data   = $bot->loadMenu($user_id, 'user');
            $menu   = $bot->buildMenu($data,'user_tracks', 1, null, $lang, $m[2]);    
            $bot->editCaption($chat_id, Lang::get('text_tracks',$lang), $msg_id, $menu);

        } else {
            $bot->editCaption($chat_id, Lang::get('empty',$lang), $msg_id, ['inline_keyboard' =>[
            [['text' => Lang::get('back',$lang),'callback_data' => 'back_'.$m[2]]]
            ]]);
        }
    }

    elseif (preg_match('/(top)_(\w+)/', $data, $m)) {

        $items  = userTopTracks($m[2]);
        $result = json_decode($items);
        if (isset($result->result[0])) {

            $bot->saveList($user_id, $items, 'user');
            $data   = $bot->loadMenu($user_id, 'user');
            $menu   = $bot->buildMenu($data,'user_top', 1, null, $lang, $m[2]);    
            $bot->editCaption($chat_id, Lang::get('text_top',$lang), $msg_id, $menu);

        } else {
            $bot->editCaption($chat_id, Lang::get('empty',$lang), $msg_id, ['inline_keyboard' =>[
            [['text' => Lang::get('back',$lang),'callback_data' => 'back_'.$m[2]]]
            ]]);
        }
    }

    elseif (preg_match('/(albums)_(\w+)/', $data, $m)) {

        $items  = userAlbums($m[2]);
        $result = json_decode($items);
        if (isset($result->result[0])) {

            $bot->saveList($user_id, $items, 'user');
            $data   = $bot->loadMenu($user_id, 'user');
            $menu   = $bot->buildMenu($data,'user_albums', 1, null, $lang, $m[2]);    
            $bot->update("UPDATE users SET album_menu = :menu WHERE userid = :userid",[
                ':menu'   => json_encode($menu),
                ':userid' => $user_id
            ]);

            $bot->editCaption($chat_id, Lang::get('text_albums',$lang), $msg_id, $menu);

        } else {
            $bot->editCaption($chat_id, Lang::get('empty',$lang), $msg_id, ['inline_keyboard' =>[
            [['text' => Lang::get('back',$lang),'callback_data' => 'back_'.$m[2]]]
            ]]);
        }
    }

    elseif (preg_match('/(back)_(\w+)/', $data, $m)) {

        $userid       = $m[2];
        $userTrack    = Lang::get('user_tracks', $lang);
        $userAlbums   = Lang::get('user_albums', $lang);
        $userTop      = Lang::get('user_top', $lang);

        $menu         = ['inline_keyboard' =>[
            [['text' => $userTrack,'callback_data' => 'tracks_'.$userid],
                ['text' => $userAlbums,'callback_data' => 'albums_'.$userid]],
            [['text' => $userTop,'callback_data' => 'top_'.$userid]],
            ]];
        $stmt = $bot->select("SELECT user_info FROM users WHERE userid = :userid",[':userid' => $user_id]);
        $bot->editCaption($chat_id, $stmt[0]['user_info'], $msg_id, $menu);
    
    }

    elseif (preg_match('/(back2)_(\w+)/', $data, $m)) {

        $stmt = $bot->select("SELECT album_menu FROM users WHERE userid = :userid",[':userid' => $user_id]);
        $menu = $stmt[0]['album_menu'];
        $bot->editCaption($chat_id, Lang::get('text_albums',$lang), $msg_id, json_decode($menu));
    
    }

}
