<?php
/**
 * VINYL UKRAINE — спільний серверний кеш файлів із GitHub (data.csv, descriptions.json).
 * Використовують data.php, desc.php і seo-lib.php. Раз на 10 хвилин завантажує файл,
 * зберігає повну копію у .vinyl-cache і віддає її всім відвідувачам. Якщо GitHub недоступний, віддається остання копія.
 */
const VU_TTL = 600;              // як довго копія вважається свіжою, секунд
const VU_RETRY_AFTER = 60;       // пауза після невдалої спроби, секунд
const VU_MAX_BYTES = 5242880;
const VU_RAW = 'https://raw.githubusercontent.com/2232344-ctrl/didvinil/main/vinyl-ukraine/';
const VU_FILES = [ // вид => [джерело, змінна середовища для тестів, копія, блокування, позначка невдачі]
  'csv'  => ['data.csv', 'VINYL_SOURCE_URL', 'data.csv', 'lock', 'last-fail'],
  'desc' => ['descriptions.json', 'VINYL_DESC_URL', 'desc.json', 'lock-desc', 'last-fail-desc'],
];

function vu_cache_file($kind){ return __DIR__.'/.vinyl-cache/'.VU_FILES[$kind][2]; }

function vu_valid($kind, $body){
  if (!is_string($body) || $body === '' || strlen($body) > VU_MAX_BYTES) return false;
  if ($kind === 'desc') return is_array(json_decode($body, true));
  if (stripos($body, '<html') !== false || ($nl = strpos($body, "\n")) === false) return false; // HTML-сторінка помилки замість CSV
  $header = mb_strtolower(substr($body, 0, $nl), 'UTF-8');
  return strpos($header, 'назва') !== false && strpos($header, 'website') !== false;
}

function vu_fetch($url){
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>5,
      CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>10, CURLOPT_USERAGENT=>'VinylUkraineCache/1.0']);
    $body = curl_exec($ch);
    return ($body !== false && curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) ? $body : false;
  }
  return @file_get_contents($url, false, stream_context_create(['http'=>['timeout'=>10, 'user_agent'=>'VinylUkraineCache/1.0']]));
}

/* Оновлює копію, якщо вона застаріла. Повертає HIT (свіжа), MISS (щойно оновлена), STALE (стара копія) або FAIL (копії немає) */
function vu_cache_refresh($kind, $force = false){
  [$src, $env, , $lockName, $failName] = VU_FILES[$kind];
  $dir = __DIR__.'/.vinyl-cache'; $cache = vu_cache_file($kind); $fail = $dir.'/'.$failName;
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  // прямий доступ до папки кешу закрито (Apache)
  if (is_dir($dir) && !is_file($dir.'/.htaccess')) @file_put_contents($dir.'/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
  clearstatcache();
  $have = is_file($cache);
  if ($have && !$force && time() - filemtime($cache) < VU_TTL) return 'HIT';
  $bad = $have ? 'STALE' : 'FAIL';
  if (!$force && is_file($fail) && time() - filemtime($fail) < VU_RETRY_AFTER) return $bad;
  if (!($fp = @fopen($dir.'/'.$lockName, 'c'))) return $bad;
  if (!flock($fp, LOCK_EX | LOCK_NB)) { fclose($fp); return $bad; } // копію вже оновлює інший запит
  $ok = false; $body = vu_fetch(getenv($env) ?: VU_RAW.$src);
  if (vu_valid($kind, $body)) {
    $tmp = $cache.'.tmp'.getmypid();
    $ok = @file_put_contents($tmp, $body) !== false && @rename($tmp, $cache);
    if (!$ok) @unlink($tmp);
  }
  if ($ok) { if (is_file($fail)) @unlink($fail); } else @touch($fail);
  flock($fp, LOCK_UN); fclose($fp); clearstatcache();
  return $ok ? 'MISS' : $bad;
}

/* Відповідь data.php і desc.php. $filter — необов'язкова функція, що зменшує вміст перед відправленням */
function vu_serve($kind, $type, $token = '', $filter = null){
  $forced = $token !== '' && isset($_GET['refresh']) && hash_equals($token, (string)$_GET['refresh']);
  $state = vu_cache_refresh($kind, $forced);
  $cache = vu_cache_file($kind);
  if (!is_file($cache)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8'); header('Retry-After: 60'); header('Cache-Control: no-store');
    exit('Дані тимчасово недоступні');
  }
  $mtime = filemtime($cache);
  header('Content-Type: '.$type.'; charset=utf-8');
  header('Cache-Control: public, max-age=120');
  header('Last-Modified: '.gmdate('D, d M Y H:i:s', $mtime).' GMT');
  header('X-Vinyl-Cache: '.$state);
  header('X-Content-Type-Options: nosniff');
  if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime) { http_response_code(304); exit; }
  if ($filter) { echo $filter((string)file_get_contents($cache)); exit; }
  header('Content-Length: '.filesize($cache));
  readfile($cache);
}
