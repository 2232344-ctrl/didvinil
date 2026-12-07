<?php
/**
 * VINYL UKRAINE — координати адрес для сторінки /karta/ (VU 2.42).
 * Адреси беруться з бази (data.csv через seo-lib.php). Координати визначає Nominatim (OpenStreetMap)
 * і зберігаються в .vinyl-cache/geo.json: нова або змінена адреса геокодується сама, не більше 3 за запит,
 * з паузою 1,1 с (правила Nominatim: не частіше 1 запиту/с, свій User-Agent).
 *   /geo.php            -> {"points":[...],"pending":N,"total":M}
 *   /geo.php?fill=1     -> дозаповнює кеш (до 3 адрес), повертає те саме
 */
require __DIR__.'/seo-lib.php';

const GEO_UA = 'vinil.in.ua-directory/1.0 (vinyl.help.kiev@gmail.com)';
const GEO_FAIL_RETRY = 2592000; // 30 діб до повторної спроби для адрес, яких не знайдено
const GEO_BATCH = 3;

/** Усі точки з бази: [key, name, url, label, closed, query1, query2] */
function geo_entries(){
  $out = [];
  foreach (load_csv() as $r) {
    if (!array_filter($r, fn($x)=>$x!=='') || is_closed($r)) continue;
    $addr = trim((string)($r['address'] ?? ''));
    if ($addr === '') continue;
    $path = card_path($r); if ($path === '') continue;
    $cities = split_cities($r['city'] ?? '');
    foreach (array_filter(array_map('trim', explode(';', $addr))) as $x) {
      $c = $cities[0] ?? ''; $t = $x;
      if (preg_match('/^([^:]{2,30}):\s*(.+)$/u', $x, $m) && in_array(trim($m[1]), $cities, true)) { $c = trim($m[1]); $t = trim($m[2]); }
      $closed = false;
      if (preg_match('/\s*\(\s*(?:тимчасово\s+)?зачинен[оа]\s*\)\s*$/ui', $t)) {
        $closed = true; $t = trim(preg_replace('/\s*\(\s*(?:тимчасово\s+)?зачинен[оа]\s*\)\s*$/ui', '', $t));
      }
      $clean = trim(preg_replace('/\s*\([^)]*\)/u', '', $t));                 // дужки
      $clean = trim(preg_replace('/,?\s*(оф\.?|офіс|пав\.?|павільйон|пов\.?|поверх|№)\s*[^,]*$/ui', '', $clean)); // офіс, поверх
      $parts = array_map('trim', explode(',', $clean));
      $q1 = trim(implode(', ', array_slice($parts, 0, (isset($parts[1]) && preg_match('/^\d/u', $parts[1])) ? 2 : 1)));
      $q2 = $parts[0];
      $city = $c;
      $query1 = implode(', ', array_filter([$q1, $city, 'Україна'], fn($z)=>$z!==''));
      $query2 = implode(', ', array_filter([$q2, $city, 'Україна'], fn($z)=>$z!==''));
      $key = md5(mb_strtolower($query1, 'UTF-8'));
      $out[] = ['key'=>$key, 'name'=>display_name($r), 'url'=>$path, 'label'=>($c ? $c.', ' : '').$t, 'closed'=>$closed, 'city'=>$c, 'logo'=>safe_logo($r['logo'] ?? ''), 'q1'=>$query1, 'q2'=>$query2];
    }
  }
  return $out;
}

function geo_cache_path(){ return __DIR__.'/.vinyl-cache/geo.json'; }
function geo_load(){ $p = geo_cache_path(); $j = is_file($p) ? json_decode((string)@file_get_contents($p), true) : []; return is_array($j) ? $j : []; }
function geo_save($c){
  $dir = __DIR__.'/.vinyl-cache'; if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $tmp = geo_cache_path().'.tmp'.getmypid();
  if (@file_put_contents($tmp, json_encode($c, JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, geo_cache_path());
}
function geo_query($q){
  $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=ua&accept-language=uk&q='.rawurlencode($q);
  $body = false;
  if (function_exists('curl_init')) {
    $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>8, CURLOPT_USERAGENT=>GEO_UA, CURLOPT_FOLLOWLOCATION=>true]);
    $body = curl_exec($ch); curl_close($ch);
  } else {
    $body = @file_get_contents($url, false, stream_context_create(['http'=>['timeout'=>8, 'header'=>'User-Agent: '.GEO_UA."\r\n"]]));
  }
  if ($body === false || $body === '') return null;   // збій мережі: не кешуємо як «не знайдено»
  $j = json_decode($body, true);
  if (!is_array($j)) return null;
  if (!$j) return false;                              // знайдено нічого
  return [(float)$j[0]['lat'], (float)$j[0]['lon']];
}

$entries = geo_entries();
$cache = geo_load();
$now = time();
$need = function($e) use (&$cache, $now){
  $c = $cache[$e['key']] ?? null;
  if (!$c) return true;
  return !empty($c['fail']) && ($now - ($c['t'] ?? 0)) > GEO_FAIL_RETRY;
};

if (!empty($_GET['fill'])) {
  $lock = @fopen(sys_get_temp_dir().'/vinyl-geo.lock', 'c');
  if ($lock && flock($lock, LOCK_EX | LOCK_NB)) {
    $n = 0; $seen = [];
    foreach ($entries as $e) {
      if ($n >= GEO_BATCH) break;
      if (isset($seen[$e['key']]) || !$need($e)) continue;
      $seen[$e['key']] = 1;
      $res = geo_query($e['q1']); usleep(1100000);
      if ($res === false && $e['q2'] !== $e['q1']) { $res = geo_query($e['q2']); usleep(1100000); }
      if ($res === null) break;                       // мережа недоступна: спробуємо пізніше
      $cache[$e['key']] = $res ? ['lat'=>$res[0], 'lng'=>$res[1], 't'=>$now] : ['fail'=>1, 't'=>$now];
      $n++;
    }
    if ($n) geo_save($cache);
    flock($lock, LOCK_UN);
  }
  if ($lock) fclose($lock);
}

$points = []; $pending = 0; $seen = [];
foreach ($entries as $e) {
  $c = $cache[$e['key']] ?? null;
  if ($c && isset($c['lat'])) $points[] = ['lat'=>$c['lat'], 'lng'=>$c['lng'], 'name'=>$e['name'], 'url'=>$e['url'], 'label'=>$e['label'], 'closed'=>$e['closed'], 'city'=>$e['city'], 'logo'=>$e['logo']];
  elseif (!isset($seen[$e['key']]) && $need($e)) { $pending++; }
  $seen[$e['key']] = 1;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['points'=>$points, 'pending'=>$pending, 'total'=>count($entries)], JSON_UNESCAPED_UNICODE);
