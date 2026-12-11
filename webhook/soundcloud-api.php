<?php
header('Content-Type: application/json;charset=utf-9');
//-------------Search-----------
require_once __DIR__ . '/../internal/common.php';
$access = sc_access_token(); // renews itself when expired

function duration($dur) {
$seconds = intval($dur)/1000;
    $minutes = floor($seconds / 60);
    $remainingSeconds = $seconds % 60;
    $formattedTime = sprintf("%d:%02d", $minutes, $remainingSeconds);

    return $formattedTime;
}

function sortTracks(&$tracks, $filter) {
    usort($tracks, function ($a, $b) use ($filter) {
        switch ($filter) {
            case "new":
                return strtotime(extractDate($b["created_at"])) <=> strtotime(extractDate($a["created_at"])); 
            case "old":
                return strtotime(extractDate($a["created_at"])) <=> strtotime(extractDate($b["created_at"]));
            case "view":
                return $b["playback_count"] <=> $a["playback_count"]; 
            case "like":
                return $b["favoritings_count"] <=> $a["favoritings_count"]; 
            default:
                return ""; 
        }
    });
}

function extractDate($datetime) {
    return date("Y-m-d", strtotime($datetime));
}


// Request to Soundcloud API
// You Can Find other soundcloud api specifications and add them to this file 
// https://developers.soundcloud.com/docs/api/explorer/open-api

function req($method, $params = null) {
    global $access;
    if ($params != null) {
        $url = 'https://api.soundcloud.com/'.$method. '?' . http_build_query($params); 
    }else{
        $url = 'https://api.soundcloud.com/'.$method; 
    }
    $headers = array(
        'accept: application/json; charset=utf-8',
        'Authorization: Bearer '.$access
    );
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers); 
        $res = curl_exec($ch);
        curl_close($ch);
        return json_decode($res, true) ?: [];
    }

function searchTracks($query,$filter = null) {

    $search = str_replace(" ",'+',$query);
    $data = req('tracks',[
        'q' => $search,
        'limit' => 100,
        'access' => 'playable,blocked'
    ]);

    if($filter != null){
        if (isset($data) && is_array($data)) {
            sortTracks($data, $filter);
        }
    }

    $filteredData = ["result" => array_map(function($item) {
        return [
            "title" => isset($item["title"])? $item["title"] : null,
            "duration" => isset($item["duration"])? duration($item["duration"]) : null,    
            "id" => isset($item["id"]) ? $item["id"] : null,
            "user_id" => isset($item["user"]["id"]) ? $item["user"]["id"] : null,
            "user" => isset($item["user"]["username"]) ? $item["user"]["username"] : null
        ];
    }, $data)
    ];

   return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function searchAlbums($query) {

    $search = str_replace(" ",'+',$query);
    $data = req('playlists',[
        'q' => $search,
        'limit' => 30,
        'access' => 'playable,blocked'
    ]);

    $filteredData = ["result" => array_map(function($item) {
        return [
            "title" => isset($item["title"])? $item["title"] : null,
            "id" => isset($item["id"]) ? $item["id"] : null
        ];
    }, $data)
    ];

    return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function searchUsers($query) {

    $search = str_replace(" ",'+',$query);
    $data = req('users',[
        'q' => $search,
        'limit' => 30,
    ]);

    usort($data, function ($a, $b) {
        return $b["followers_count"] <=> $a["followers_count"];
    });

    $filteredData = ["result" => array_map(function($item) {
        return [
            "username" => isset($item["username"])? $item["username"] : null,
            "id" => isset($item["id"]) ? $item["id"] : null
        ];
    }, $data)
    ];

    return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function albumInfo($id) {

    $data = req("playlists/$id",[
        'show_tracks' => true,
        'access' => 'playable,blocked'
    ]);
    
    if (isset($data['permalink_url'])) {
        $url = $data['permalink_url'];
        $oembedUrl = 'https://soundcloud.com/oembed?format=json&url=' . urlencode($url);
        $response = @file_get_contents($oembedUrl);
        if ($response !== false) {
            $json = json_decode($response, true);
            if (isset($json['thumbnail_url'])) {
                $data['thumbnail_url'] = $json['thumbnail_url'];
            }else{
                $data['thumbnail_url'] = null;
            }
        }else{
            $data['thumbnail_url'] = null;
        }
    }
    
    $result = ["result" => $data];

    if (isset($result["result"]["tracks"]) && is_array($result["result"]["tracks"])) {
        $result["result"]["tracks"] = array_map(function ($item) {
            return [
            "id" => isset($item["id"]) ? $item["id"] : null,
            "title" => isset($item["title"]) ? $item["title"] : null,
            "user_id" => isset($item["user"]["id"]) ? $item["user"]["id"] : null,
            "artwork_url" => isset($item["artwork_url"]) ? $item["artwork_url"] : null,
            ];
        }, $result["result"]["tracks"]);
    }

    return json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

}

function userAlbums($id) {
    
    $data = req("users/$id/playlists",[
        'show_tracks' => false,
        'access' => 'playable,blocked',
        'limit' => 30
    ]);

    $filteredData = ["result" => array_map(function($item) {
        return [
            "id" => isset($item["id"]) ? $item["id"] : null,
            "title" => isset($item["title"]) ? $item["title"] : null,
            ];
    }, $data)
    ];

    return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function userTracks($id) {

    $data = req("users/$id/tracks",[
        'access' => 'playable,blocked',
        'limit' => 200
    ]);

    $filteredData = ["result" => array_map(function($item) {
        return [
            "id" => isset($item["id"]) ? $item["id"] : null,
            "title" => isset($item["title"]) ? $item["title"] : null,
            "user_id" => isset($item["user"]["id"]) ? $item["user"]["id"] : null,
            ];
    }, $data)
    ];

    return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function userTopTracks($id) {

    $data = req("users/$id/tracks",[
        'access' => 'playable,blocked',
        'limit' => 400
    ]);

    usort($data, function ($a, $b) {
        return $b["playback_count"] <=> $a["playback_count"];
    });

    $filteredData = ["result" => array_map(function($item) {
        return [
            "title" => isset($item["title"])? $item["title"] : null,
            "id" => isset($item["id"]) ? $item["id"] : null,
            "user_id" => isset($item["user"]["id"]) ? $item["user"]["id"] : null
        ];
    }, $data)
    ];
    $filteredData["result"] = array_slice($filteredData["result"],0,100);

    return json_encode($filteredData, JSON_PRETTY_PRINT);

}

function getUser($id) {

    $data = req("users/$id");
    if (isset($data['permalink_url'])) {
        $url = $data['permalink_url'];
        $oembedUrl = 'https://soundcloud.com/oembed?format=json&url=' . urlencode($url);
        $response = @file_get_contents($oembedUrl);
        if ($response !== false) {
            $json = json_decode($response, true);
            if (isset($json['thumbnail_url'])) {
                $data['profile'] = $json['thumbnail_url'];
            }else{
                $data['profile'] = null;
            }
        }
    }
    return json_encode(["result" => $data],JSON_UNESCAPED_UNICODE);

}

function getTrack($id) {

    $data = req("tracks/$id");
    if (isset($data['permalink_url'])) {
        $url = $data['permalink_url'];
        $oembedUrl = 'https://soundcloud.com/oembed?format=json&url=' . urlencode($url);
        $response = @file_get_contents($oembedUrl);
        if ($response !== false) {
            $json = json_decode($response, true);
            if (isset($json['thumbnail_url'])) {
                $data['thumbnail_url'] = $json['thumbnail_url'];
            }else{
                $data['thumbnail_url'] = null;
            }
        } else {
            $data['thumbnail_url'] = $data['artwork_url']  ?? null;
        }
    }
    return json_encode(["result" => $data],JSON_UNESCAPED_UNICODE);

}

function getId($url) {
    
    $cleaned_url = preg_replace('/^https?:\/\/m\./', 'https://', $url);
    $cleaned_url = preg_replace('/\?.*/', '', $cleaned_url);
    
    $data = req("resolve",[
        'url' => $cleaned_url
    ]);
    
    if($data['status'] == "302 - Found"){
        $mew = $data['location'];
        preg_match('/soundcloud:tracks:(\d+)/', $mew, $matches);
        if (isset($matches[1])) {
            return $matches[1];
        }else{
            preg_match('/soundcloud:playlists:(\d+)/', $mew, $matches);
            if (isset($matches[1])) {
            return "m-$matches[1]";
            } else {
                preg_match('/soundcloud:users:(\d+)/', $mew, $matches);
                return "u-$matches[1]";
            }
            
        }
        
    }
}

