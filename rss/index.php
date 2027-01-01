<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");
header("Access-Control-Allow-Headers: Content-Disposition, Content-Type, Content-Length, Accept-Encoding");
header("Content-type:application/json");

// RSSの解析エラーを出力に混ぜない（取得に失敗してもJSONを壊さないため）
libxml_use_internal_errors(true);

// 取得した記事を保存しておく時間（秒）。この間はTumblr・noteへ取りに行かない
const CACHE_SECONDS = 300;
// 記事の保存先。作れない・書き込めないときは、保存せずに毎回取りに行く
const CACHE_DIR = __DIR__ . '/cache';

// RSSを取得し、各記事を title, url, date の配列にする（取得・解析に失敗したときは null）
function fetch_items($url) {
  $ch = curl_init();
  $options = array(
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FRESH_CONNECT => true,
    CURLOPT_HTTPHEADER => array("Cache-Control: no-cache"),
    CURLOPT_CONNECTTIMEOUT => 5,  // 接続できるまで待つ時間（秒）
    CURLOPT_TIMEOUT => 10         // 受信し終わるまで待つ時間（秒）
  );
  curl_setopt_array($ch, $options);
  $feed = curl_exec($ch);
  if ($feed === false || curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200) {
    return null;
  }
  $invalid_characters = '/[^\x9\xa\x20-\xD7FF\xE000-\xFFFD]/';
  $feed = preg_replace($invalid_characters, '', $feed);
  $rss = simplexml_load_string($feed);
  if ($rss === false || !isset($rss->channel)) {
    return null;
  }
  $items = array();
  foreach ($rss->channel->item as $item) {
    $items[] = array(
      'title' => (string) $item->title,
      'url'   => (string) $item->link,
      'date'  => (string) $item->pubDate,
    );
  }
  return $items;
}

// 保存した記事が CACHE_SECONDS 以内のものならそれを返し、古ければ取りに行って保存し直す。
// 取得に失敗したときは前回保存した記事を返す（保存がなければ空）
function load_items($name, $url) {
  $file = CACHE_DIR . '/' . $name . '.json';
  $saved = null;
  if (is_file($file)) {
    $saved = json_decode((string) @file_get_contents($file), true);
    if (!is_array($saved)) {
      $saved = null;
    } elseif (filemtime($file) > time() - CACHE_SECONDS) {
      return $saved;
    }
  }

  $items = fetch_items($url);
  if ($items === null) {
    if ($saved === null) {
      return array();
    }
    // 相手が落ちている間、アクセスのたびに待たされないよう、次に取りに行くのを CACHE_SECONDS 後にする
    @touch($file);
    return $saved;
  }

  save_items($file, $items);
  return $items;
}

// 書き込み途中のファイルを読まれないよう、別名で書いてから置き換える
function save_items($file, $items) {
  if (!is_dir(CACHE_DIR) && !@mkdir(CACHE_DIR)) {
    return;
  }
  $json = json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  $temporary = $file . '.' . uniqid('', true) . '.tmp';
  if ($json === false || @file_put_contents($temporary, $json) === false || !@rename($temporary, $file)) {
    @unlink($temporary);
  }
}

echo json_encode(
  array(
    'news' => load_items('news', 'https://cocolabjp.tumblr.com/rss'),
    'blog' => load_items('blog', 'https://note.com/cocolabjp/m/m8dc0c6036545/rss'),
  ),
  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
