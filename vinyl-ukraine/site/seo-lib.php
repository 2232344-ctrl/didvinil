<?php
/**
 * VINYL UKRAINE — спільні функції SEO-сторінок (дані з кешу CSV).
 */
mb_internal_encoding('UTF-8');
const SITE = 'https://vinil.in.ua';
const CITIES = [
  'kyiv'=>['Київ','Києві','у Києві'], 'lviv'=>['Львів','Львові','у Львові'], 'dnipro'=>['Дніпро','Дніпрі','у Дніпрі'],
  'odesa'=>['Одеса','Одесі','в Одесі'], 'kharkiv'=>['Харків','Харкові','у Харкові'], 'kryvyi-rih'=>['Кривий Ріг','Кривому Розі','у Кривому Розі'],
];
const MIN_CARDS = 3;
const VU_VERSION = '2.47'; /* версія сайту: VU 2.21 і далі; змінювати разом з page.html і CHANGELOG.txt */

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }

function load_csv(){
  $path = getenv('VINYL_CSV') ?: __DIR__.'/.vinyl-cache/data.csv';
  if (!getenv('VINYL_CSV') && (!is_file($path) || time()-filemtime($path) > 600)) {
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') ? 'https' : 'http';
    $ctx = stream_context_create(['http'=>['timeout'=>10]]);
    @file_get_contents($proto.'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').dirname($_SERVER['SCRIPT_NAME']).'/data.php', false, $ctx);
    clearstatcache();
  }
  if (!is_file($path)) return [];
  $fh = fopen($path, 'r'); $rows = [];
  while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) { if (array_filter($r, fn($x)=>trim((string)$x)!=='')) $rows[] = $r; }
  fclose($fh);
  if (!$rows) return [];
  $map = ['timestamp'=>['позначка часу','timestamp'],'recommend'=>['рекомендовано','рекомендація','рекомендую'],'verified'=>['перевірено','перевірений','проверено'],
    'discount'=>['знижка','скидка','discount'],'name'=>['назва/ім\'я','назва/імя','назва','назва/ім’я'],'tags'=>['пропозиції'],
    'website'=>['website'],'telegram'=>['telegram'],'instagram'=>['instagram'],'threads'=>['threads'],'facebook'=>['facebook'],
    'city'=>['місто'],'address'=>['адреса'],'phone'=>['телефон'],'comment'=>['коментар'],'viber'=>['viber'],'whatsapp'=>['whatsapp'],
    'email'=>['e-mail','email'],'igpub'=>['дата останньої публікації в instagram'],'discord'=>['discord'],'tiktok'=>['tiktok'],'youtube'=>['youtube'],'pinterest'=>['pinterest'],'logo'=>['logo'],'num'=>['№']];
  $rev = []; foreach ($map as $k=>$names) foreach ($names as $n) $rev[$n] = $k;
  $hdr = array_map(fn($x)=>mb_strtolower(trim($x)), array_shift($rows));
  $keys = []; foreach ($hdr as $i=>$x) $keys[$i] = ($x===''&&$i===0) ? 'timestamp' : ($rev[$x] ?? null);
  $out = [];
  foreach ($rows as $r) {
    $rec = array_fill_keys(array_keys($map), '');
    foreach ($keys as $i=>$k) if ($k) $rec[$k] = trim($r[$i] ?? '');
    $out[] = $rec;
  }
  return $out;
}

function norm_tags($s){
  $fix = ['кавярня'=>"кав'ярня",'кав’ярня'=>"кав'ярня",'фонокоретори'=>'фонокоректори','аксессуари'=>'аксесуари'];
  $seen = []; $out = [];
  foreach (explode(',', (string)$s) as $t) {
    $t = mb_strtolower(trim($t)); if ($t==='') continue;
    $t = $fix[$t] ?? $t;
    if (!isset($seen[$t])) { $seen[$t]=1; $out[]=$t; }
  }
  return $out;
}
function split_cities($s){ return array_values(array_filter(array_map('trim', preg_split('/[,;]/u', (string)$s)))); }
function ts_of($rec){
  $t = 0;
  if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?/', $rec['timestamp'], $m)) $t = mktime((int)($m[4]??0),(int)($m[5]??0),(int)($m[6]??0),(int)$m[2],(int)$m[1],(int)$m[3]);
  if (preg_match('/Оновлено\s+(\d{1,2})\.(\d{1,2})\.(\d{4})/u', $rec['comment'], $m)) $t = max($t, mktime(0,0,0,(int)$m[2],(int)$m[1],(int)$m[3]));
  if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $rec['igpub'] ?? '', $m)) $t = max($t, mktime(0,0,0,(int)$m[2],(int)$m[1],(int)$m[3]));
  return $t;
}
function map_url($q){ return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($q); }
function tel_href($p){
  $d = preg_replace('/[^\d+]/', '', $p); if ($d==='') return null;
  if ($d[0]==='+') return 'tel:'.$d;
  if (strpos($d,'380')===0) return 'tel:+'.$d;
  if ($d[0]==='0' && strlen($d)===10) return 'tel:+38'.$d;
  return 'tel:'.$d;
}
/* Viber і WhatsApp: номер у будь-якому записі або viber://chat?number=... -> робоче посилання (VU 2.47) */
function messenger_href($v, $kind){
  $n = preg_match('~^viber://.*?number=([^&]+)~i', $v, $m) ? rawurldecode($m[1]) : $v;
  if (!preg_match('/^[\d\s()+\-]+$/', $n)) return null;
  $d = preg_replace('/\D/', '', $n);
  if (strlen($d)===10 && $d[0]==='0') $d = '38'.$d;
  if (strlen($d)<11 || strlen($d)>15) return null;
  return $kind==='viber' ? 'viber://chat?number=%2B'.$d : 'https://wa.me/'.$d;
}
function href_for($v, $kind){
  $v = trim($v); if ($v==='') return null;
  if ($kind==='viber' || $kind==='whatsapp') { $mh = messenger_href($v, $kind); if ($mh) return $mh; }
  if (preg_match('~^https?://~i', $v)) return $v;
  if (preg_match('/\s/', $v) && $kind!=='email') return null;
  $x = ltrim($v,'@');
  switch ($kind) {
    case 'telegram': return 'https://t.me/'.$x;
    case 'instagram': return 'https://instagram.com/'.$x;
    case 'facebook': return 'https://facebook.com/'.$x;
    case 'threads': return 'https://threads.net/@'.$x;
    case 'tiktok': return 'https://www.tiktok.com/@'.$x;
    case 'youtube': return 'https://www.youtube.com/@'.$x;
    case 'email': return preg_match('/^[^\s@]+@[^\s@]+$/', preg_replace('/^mailto:/i','',$v)) ? 'mailto:'.preg_replace('/^mailto:/i','',$v) : null;
    case 'discord': return preg_match('~^discord\.(gg|com)/~i',$v) ? 'https://'.$v : (preg_match('~\.[a-z]{2,}(/|$)~i',$v) ? 'https://'.$v : 'https://discord.gg/'.$x);
    default: return preg_match('~\.[a-z]{2,}(/|$)~i', $v) ? 'https://'.$v : null;
  }
}
function link_label($href, $fb){
  $host = preg_replace('/^www\./','', (string)parse_url($href, PHP_URL_HOST));
  foreach (['discogs.com'=>'Discogs','t.me'=>'Telegram','instagram.com'=>'Instagram','facebook.com'=>'Facebook','threads.net'=>'Threads','threads.com'=>'Threads','tiktok.com'=>'TikTok','olx.ua'=>'OLX'] as $d=>$l)
    if ($host===$d || substr($host, -strlen($d)-1)==='.'.$d) return $l;
  return $fb;
}
function display_name($r){
  if ($r['name']!=='') return $r['name'];
  foreach (['website','telegram','instagram','threads','facebook','tiktok'] as $f) if ($r[$f]!=='') return preg_replace('~^(https?://)?(www\.)?~i','',rtrim($r[$f],'/'));
  return 'Без назви';
}
function is_on($v){ return trim((string)$v)==='1'; }

/* Місцезнаходження для міста $city: рядки "Місто, адреса" з картою */
function loc_lines($r, $city){
  $cities = split_cities($r['city']);
  $ents = [];
  foreach (array_filter(array_map('trim', explode(';', $r['address']))) as $x) {
    if (preg_match('/^([^:]{2,30}):\s*(.+)$/u', $x, $m) && in_array(trim($m[1]), $cities, true)) $ents[] = [trim($m[1]), trim($m[2])];
    else $ents[] = [$cities[0] ?? '', $x];
  }
  $lines = [];
  foreach ($ents as [$c,$t]) { if ($city!=='' && $c!==$city) continue; $lines[] = ($c ? $c.', ' : '').$t; }
  if ($city==='') foreach ($cities as $c) { $has=false; foreach($ents as $e) if($e[0]===$c) $has=true; if(!$has) $lines[] = $c; }
  elseif (!$lines) $lines[] = $city;
  return $lines;
}

function safe_logo($u){
  $u = trim((string)$u);
  if (preg_match('~^https://\S+\.(png|jpe?g|webp|svg|gif)(\?\S*)?$~i', $u) || preg_match('~^https://raw\.githubusercontent\.com/\S+$~i', $u)) return $u;
  return '';
}
/* ---------- Сторінки карток: /magazyn/<назва>-<№>/ ---------- */
const TRANSLIT = ['а'=>'a','б'=>'b','в'=>'v','г'=>'h','ґ'=>'g','д'=>'d','е'=>'e','є'=>'ie','ж'=>'zh','з'=>'z','и'=>'y','і'=>'i','ї'=>'i','й'=>'i','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ь'=>'','ю'=>'iu','я'=>'ia','ъ'=>'','ы'=>'y','э'=>'e','ё'=>'e'];
function slugify($s){
  $s = mb_strtolower((string)$s, 'UTF-8'); $o = '';
  foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) $o .= TRANSLIT[$ch] ?? $ch;
  $o = trim(preg_replace('/[^a-z0-9]+/', '-', $o), '-');
  return $o === '' ? 'shop' : $o;
}
function card_num($r){ $n = preg_replace('/\D/', '', (string)($r['num'] ?? '')); return $n === '' ? 0 : (int)$n; }
function card_path($r){ $n = card_num($r); return $n ? '/magazyn/'.slugify(display_name($r)).'-'.$n.'/' : ''; }
function comment_text($r){ return trim(preg_replace('/\s*Оновлено\s+\d{1,2}\.\d{1,2}\.\d{4}\.?\s*$/u', '', (string)$r['comment'])); }
/* у пошук потрапляють лише повноцінні сторінки: коментар від 150 символів і місто/адреса; решта — noindex */
function card_indexable($r){ $l = load_desc()[(string)card_num($r)]['l'] ?? ''; return !is_closed($r) && (mb_strlen(comment_text($r)) >= 150 || mb_strlen((string)$l) >= 300) && ($r['city']!=='' || $r['address']!==''); }
const LEGAL_LINKS = '<a href="/karta/">Карта</a> · <a href="/uhoda/">Угода користувача</a> · <a href="/konfidentsiinist/">Політика конфіденційності</a>';

/* Місто на картці: кнопка (посилання на сторінку міста, якщо вона є); адреса — на сторінці компанії */
function city_slug($c){ foreach (CITIES as $slug=>$v) if ($v[0] === $c) return $slug; return ''; }
function city_buttons($r){
  $o = '';
  foreach (split_cities($r['city']) as $c) { $sl = city_slug($c); $o .= $sl ? '<a class="citybtn" href="/vinil/'.h($sl).'/" title="Усі заклади: '.h($c).'">📍 '.h($c).'</a>' : '<span class="citybtn" style="cursor:default">📍 '.h($c).'</span>'; }
  return $o;
}

/* Короткі й розширені описи: descriptions.json (кеш desc.php), ключ — номер картки */
function load_desc(){
  static $d = null; if ($d !== null) return $d;
  $path = getenv('VINYL_DESC') ?: __DIR__.'/.vinyl-cache/desc.json';
  if (!getenv('VINYL_DESC') && (!is_file($path) || time()-filemtime($path) > 600)) {
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') ? 'https' : 'http';
    @file_get_contents($proto.'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').dirname($_SERVER['SCRIPT_NAME']).'/desc.php', false, stream_context_create(['http'=>['timeout'=>10]]));
    clearstatcache();
  }
  $j = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
  return $d = is_array($j) ? $j : [];
}
function short_text($r){
  $d = load_desc()[(string)card_num($r)] ?? null;
  if (!empty($d['s'])) return $d['s'];
  $t = comment_text($r);
  if (preg_match('/^.{20,}?[.!?](\s|$)/us', $t, $m)) $t = trim($m[0]);
  if (mb_strlen($t) > 150) $t = preg_replace('/[\s,;:.]+\S*$/u', '', mb_substr($t, 0, 147)).'…';
  return $t;
}

function card_html($r, $city){
  $name = display_name($r);
  $cb = city_buttons($r);
  $loc = $cb ? '<div class="city">'.$cb.'</div>' : '';
  $chips = ''; foreach (norm_tags($r['tags']) as $t) $chips .= '<span class="chip">'.h($t).'</span>';
  $ph = [];
  if ($r['phone']!=='') foreach (array_filter(array_map('trim', preg_split('~[,;/]~', $r['phone']))) as $p) { $t = tel_href($p); $ph[] = $t ? '<a href="'.h($t).'">'.h($p).'</a>' : h($p); }
  $disc = '';
  if ($r['discount']!=='') { $d = $r['discount']; $d = (strpos($d,'-')===0 || strpos($d,'%')!==false) ? $d : '-'.$d.'%'; $disc = '<span class="discount-badge">'.h($d).'</span>'; }
  $badges = $disc.(is_on($r['recommend'])?'<span class="tag-badge rec-badge">рекомендовано</span>':'').(is_on($r['verified'])?'<span class="tag-badge ver-badge">перевірено</span>':'');
  $logo = safe_logo($r['logo'] ?? '');
  $cp = card_path($r); $nameHtml = $cp ? '<a href="'.h($cp).'">'.h($name).'</a>' : h($name);
  $init = preg_match('/[\p{L}\p{N}]/u', $name, $im) ? mb_strtoupper($im[0], 'UTF-8') : '•';
  return '<article class="card">'.($logo ? '<img class="wm" src="'.h($logo).'" alt="" aria-hidden="true" loading="lazy">' : '')
    .'<div class="card-top"><div class="card-head">'.($cp ? '<a class="lgwrap" href="'.h($cp).'" tabindex="-1" aria-hidden="true">' : '<div class="lgwrap" aria-hidden="true">').'<div class="lgl">'.h($init).'</div>'.($logo ? '<img class="lg" src="'.h($logo).'" alt="" loading="lazy">' : '').($cp ? '</a>' : '</div>').'<div class="card-title"><h3 class="card-name">'.$nameHtml.'</h3>'.$loc.'</div></div><div class="badges">'.$badges.'</div></div>'
    .($chips?'<div class="chips">'.$chips.'</div>':'')
    .(($st = short_text($r)) !== '' ? '<div class="comment">'.h($st).'</div>' : '')
    .($ph?'<div class="phone">☎ '.implode(', ', array_slice($ph, 0, 2)).'</div>':'').'</article>';
}

function plural($n, $a, $b, $c){ $m=$n%100; $d=$n%10; return ($m>=11&&$m<=19)?$c:($d===1?$a:(($d>=2&&$d<=4)?$b:$c)); }

/* ---------- Категорії (теги -> SEO-сторінки /katalog/<slug>/[<місто>/]) ---------- */
const CATS = [
  'plativky'    => ['Магазини вінілових платівок', ['платівки','вініл','вінтаж'], 'магазини нових і вживаних платівок, вінтажний вініл, лейбли та онлайн-магазини'],
  'prohravachi' => ['Магазини програвачів вінілу', ['програвачі'], 'де купити програвач вінілу: нові моделі, вінтаж, комплектуючі, голки та консультації'],
  'remont'      => ['Ремонт і налаштування програвачів вінілу', ['ремонт','налаштування','реставрація','модернізація','сервіс'], 'майстри з ремонту, налаштування, реставрації та модернізації програвачів і hi-fi техніки'],
  'hifi'        => ['Hi-Fi техніка: акустика та підсилювачі', ['акустика','hi-fi','hi-end','підсилювачі','ресивери','фонокоректори'], 'магазини акустики, підсилювачів, ресиверів і фонокоректорів для домашнього аудіо'],
  'kasety-cd'   => ['Магазини касет і CD', ['касети','cd','касетні деки'], 'де купити аудіокасети, компакт-диски та касетні деки'],
  'vintazh'     => ['Вінтажний вініл і ретро-техніка', ['вінтаж'], 'вінтажні платівки, радянські та європейські видання, ретро-техніка'],
  'kavyarni'    => ["Кав'ярні та бари з вінілом", ["кав'ярня",'бар'], 'місця, де грає вініл і можна слухати платівки за кавою чи напоями'],
];
const CAT_PLACES = ['kyiv','lviv','dnipro','odesa','kharkiv','kryvyi-rih'];

function is_closed($r){ $t = norm_tags($r['tags']); return in_array('зачинено',$t,true) || in_array('закрито',$t,true); }
function active_rows(){ return array_values(array_filter(load_csv(), fn($r)=>array_filter($r, fn($x)=>$x!=='') && !is_closed($r))); }
function cat_rows($rows, $slug, $city=''){
  $set = CATS[$slug][1]; $out = [];
  foreach ($rows as $r) {
    if (!array_intersect($set, norm_tags($r['tags']))) continue;
    if ($city!=='' && !in_array($city, split_cities($r['city']), true)) continue;
    $out[] = $r;
  }
  return $out;
}
function sort_rows(&$list){
  $d0 = strtotime('today -2 days'); /* FRESH_DAYS = 3 */
  foreach ($list as &$r) $r['_ts'] = ts_of($r); unset($r); // час рахується один раз, а не в кожному порівнянні
  usort($list, function($a,$b) use ($d0){
    $fa = $a['_ts']>=$d0; $fb = $b['_ts']>=$d0;
    if ($fa !== $fb) return $fa ? -1 : 1;
    $ra = $fa?0:(is_on($a['recommend'])?0:(is_on($a['verified'])?1:2)); $rb = $fb?0:(is_on($b['recommend'])?0:(is_on($b['verified'])?1:2));
    if ($ra !== $rb) return $ra<=>$rb;
    if ($ra < 2 && !$fa && !$fb) return day_hash($a)<=>day_hash($b);  // рекомендовані: щодня випадковий порядок
    return $b['_ts']<=>$a['_ts'];
  });
}
function day_hash($r){ return crc32(date('Y-m-d').'|'.($r['name'] ?? '')); }
function city_counts($rows){ $c=[]; foreach ($rows as $r) foreach (split_cities($r['city']) as $x) $c[$x]=($c[$x]??0)+1; return $c; }

/* Єдиний шаблон SEO-сторінки. $o: title, desc, url, ld, crumbs(html), h2, intro(html), updated, groups[[label,[[href,text,count,on],...]]], list, city, more(html) */
function render_page($o){
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: public, max-age=600');
  ?>
<!DOCTYPE html>
<html lang="uk">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?=h($o['title'])?></title>
<meta name="description" content="<?=h($o['desc'])?>">
<link rel="canonical" href="<?=h($o['url'])?>">
<?php if (!empty($o['noindex'])): ?><meta name="robots" content="noindex,follow">
<?php endif; ?><meta property="og:title" content="<?=h($o['title'])?>">
<meta property="og:description" content="<?=h($o['desc'])?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="VINYL UKRAINE">
<meta property="og:locale" content="uk_UA">
<meta property="og:url" content="<?=h($o['url'])?>">
<meta property="og:image" content="<?=h($o['image'] ?? SITE.'/og-image.png')?>">
<?php if (empty($o['image'])): ?><meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<?php endif; ?><meta name="twitter:card" content="<?=empty($o['image']) ? 'summary_large_image' : 'summary'?>">
<meta name="twitter:title" content="<?=h($o['title'])?>">
<meta name="twitter:description" content="<?=h($o['desc'])?>">
<meta name="twitter:image" content="<?=h($o['image'] ?? SITE.'/og-image.png')?>">
<script>try{var t=localStorage.getItem("vinyl-theme");if(t)document.documentElement.setAttribute("data-theme",t)}catch(e){}</script>
<meta name="theme-color" content="#b5482b">
<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
<link rel="icon" type="image/png" sizes="192x192" href="/favicon-192.png">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ccircle cx='50' cy='50' r='48' fill='%23181613'/%3E%3Ccircle cx='50' cy='50' r='16' fill='%23b5482b'/%3E%3Ccircle cx='50' cy='50' r='3' fill='%23181613'/%3E%3C/svg%3E">
<script type="application/ld+json"><?=json_encode($o['ld'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?></script>
<style><?=SEO_CSS?></style>
</head>
<body>
<header>
  <div class="header-inner">
    <div class="title-row">
      <div class="brand"><h1><a href="/" style="color:inherit;text-decoration:none">VINYL <span>UKRAINE</span></a></h1><span class="tagline">довідник меломана</span></div>
      <div class="top-actions">
        <button class="iconbtn" id="themeBtn" type="button" aria-label="Змінити тему" title="Тема">◐</button>
        <a class="addbtn" href="mailto:vinyl.help.kiev@gmail.com?subject=%D0%94%D0%BE%D0%B4%D0%B0%D1%82%D0%B8%20%D0%BC%D0%B0%D0%B3%D0%B0%D0%B7%D0%B8%D0%BD%20%D1%83%20VINYL%20UKRAINE&body=%D0%9D%D0%B0%D0%B7%D0%B2%D0%B0%3A%0A%D0%9C%D1%96%D1%81%D1%82%D0%BE%20%D1%82%D0%B0%20%D0%B0%D0%B4%D1%80%D0%B5%D1%81%D0%B0%3A%0A%D0%A2%D0%B5%D0%BB%D0%B5%D1%84%D0%BE%D0%BD%3A%0A%D0%A1%D0%B0%D0%B9%D1%82%3A%0AInstagram%20/%20Telegram%20/%20Facebook%3A%0A%D0%A9%D0%BE%20%D0%BF%D1%80%D0%BE%D0%BF%D0%BE%D0%BD%D1%83%D1%8E%D1%82%D1%8C%20%28%D0%BF%D0%BB%D0%B0%D1%82%D1%96%D0%B2%D0%BA%D0%B8%2C%20%D0%BF%D1%80%D0%BE%D0%B3%D1%80%D0%B0%D0%B2%D0%B0%D1%87%D1%96%2C%20%D1%80%D0%B5%D0%BC%D0%BE%D0%BD%D1%82%E2%80%A6%29%3A%0A">＋ Доповнити</a>
      </div>
    </div>
  </div>
</header>
<main>
  <nav class="crumbs" aria-label="Навігація"><?=$o['crumbs']?></nav>
<?php if (isset($o['body'])): echo $o['body']; else: ?>
  <section class="hero">
    <h2><?=h($o['h2'])?></h2>
    <p><?=$o['intro']?></p>
    <?php if ($o['updated']): ?><p style="color:var(--muted);font-size:13px">Оновлено <?=date('d.m.Y', $o['updated'])?></p><?php endif; ?>
    <?php foreach ($o['groups'] as [$label, $items]): if (!$items) continue; ?>
    <div class="navchips" aria-label="<?=h($label)?>">
      <?php foreach ($items as [$href,$text,$cnt,$on]): ?>
        <a href="<?=h($href)?>"<?=$on?' class="on"':''?>><?=h($text)?><?php if ($cnt!==null): ?> <small><?=$cnt?></small><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </section>
  <div class="grid">
    <?php foreach ($o['list'] as $r) echo card_html($r, $o['city']), "\n"; ?>
  </div>
  <p class="seo-more"><?=$o['more']?></p>
<?php endif; ?>
</main>
<footer>
  Рік створення сайту: 2026. З усіх питань звертайтесь: <a href="mailto:vinyl.help.kiev@gmail.com">vinyl.help.kiev@gmail.com</a>
  <div style="margin-top:6px"><?=LEGAL_LINKS?></div>
  <div class="vu-version" style="margin-top:6px">VU <?=VU_VERSION?></div>
  <script>document.addEventListener('error',function(e){var t=e.target;if(t&&t.tagName==='IMG'&&(t.classList.contains('lg')||t.classList.contains('wm')))t.remove()},true);</script>
</footer>
<script>(function(){var k="vinyl-theme",r=document.documentElement;try{var s=localStorage.getItem(k);if(s)r.setAttribute("data-theme",s);}catch(e){}
document.getElementById("themeBtn").addEventListener("click",function(){var d=r.getAttribute("data-theme");var dark=d?d==="dark":matchMedia("(prefers-color-scheme: dark)").matches;var n=dark?"light":"dark";r.setAttribute("data-theme",n);try{localStorage.setItem(k,n);}catch(e){}});})();</script>
<script src="/consent.js" defer></script>
</body>
</html>
<?php }

function not_found(){
  http_response_code(404); header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><meta charset="utf-8"><title>404</title><p>Сторінку не знайдено. <a href="/">До довідника</a>'; exit;
}

const SEO_CSS = <<<'CSS'
  :root{
    --bg:#f6f3ee; --card-bg:#fff; --text:#1c1a17; --muted:#6b665e;
    --accent:#b5482b; --accent-dark:#8f3820; --border:#e4ddd1;
    --chip-bg:#efe6d8; --chip-text:#5a4b32;
    --pin-bg:#fff4e0; --pin-border:#e0a941; --green:#2e8b57;
  }
  @media (prefers-color-scheme: dark){
    :root:not([data-theme="light"]){
      --bg:#181613; --card-bg:#221f1b; --text:#f1ece3; --muted:#a89f8f;
      --accent:#e2733f; --accent-dark:#f08a58; --border:#332e27;
      --chip-bg:#332b20; --chip-text:#e2cfa8; --pin-bg:#3a2c14; --green:#4caf82;
    }
  }
  :root[data-theme="dark"]{
    --bg:#181613; --card-bg:#221f1b; --text:#f1ece3; --muted:#a89f8f;
    --accent:#e2733f; --accent-dark:#f08a58; --border:#332e27;
    --chip-bg:#332b20; --chip-text:#e2cfa8; --pin-bg:#3a2c14; --green:#4caf82;
  }
  *{box-sizing:border-box;}
  html{scroll-behavior:smooth;}
  body{
    margin:0; background:var(--bg); color:var(--text);
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
    min-height:100vh; -webkit-text-size-adjust:100%;
  }
  :focus-visible{outline:2px solid var(--accent);outline-offset:2px;border-radius:6px;}
  header{
    position:sticky; top:0; z-index:10;
    padding:0 16px;
    background:var(--bg); border-bottom:1px solid var(--border);
    transition:transform .25s ease;
  }
  @media (max-width:640px){ header.header-hidden{transform:translateY(-100%);} }
  .header-inner{max-width:1080px;margin:0 auto;padding:8px 0 10px;}
  @media (display-mode:standalone){header{padding-top:env(safe-area-inset-top,0px)}}
  .title-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:4px;}
  h1{font-size:22px;margin:0;letter-spacing:.3px;}
  h1 span{color:var(--accent);}
  .top-actions{display:flex;gap:8px;align-items:center;}
  .addbtn{
    white-space:nowrap; padding:8px 14px; border-radius:12px;
    background:var(--accent); color:#fff; font-size:14px; font-weight:600; text-decoration:none;
  }
  .addbtn:hover{background:var(--accent-dark);}
  .iconbtn{
    width:36px;height:36px;border-radius:12px;border:1px solid var(--border);
    background:var(--card-bg);color:var(--text);font-size:16px;cursor:pointer;
  }
  .sub{color:var(--muted);font-size:13px;margin:0 0 12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;}
  .sync-dot{width:8px;height:8px;border-radius:50%;background:#9a9a9a;display:inline-block;margin-inline-end:4px;}
  .sync-dot.ok{background:#4caf82;} .sync-dot.err{background:#c0553a;}
  .controls{display:flex;gap:8px;flex-wrap:wrap;}
  .search-wrap{position:relative;flex:1 1 200px;}
  .search-wrap svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--muted);pointer-events:none;}
  input[type=search], select{
    padding:11px 14px;border-radius:12px;border:1px solid var(--border);
    background:var(--card-bg);color:var(--text);font-size:16px;font-family:inherit;
  }
  input[type=search]{width:100%;padding-left:38px;-webkit-appearance:none;appearance:none;}
  select{max-width:100%;font-size:14px;}
  button.sortbtn{
    padding:11px 14px;border-radius:12px;border:1px solid var(--border);
    background:var(--card-bg);color:var(--text);font-size:14px;cursor:pointer;
  }
  .quick{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;}
  .quick button{
    font-family:inherit;font-size:12.5px;padding:6px 11px;border-radius:999px;
    border:1px solid var(--border);background:var(--card-bg);color:var(--text);cursor:pointer;
  }
  .quick button:hover{border-color:var(--accent);}
  .quick button small{opacity:.65;font-size:11px;margin-left:2px;}
  .quick button.limit-shake{animation:shake .3s;}
  .quick button.on{background:var(--accent);color:#fff;border-color:var(--accent-dark);}
  main{max-width:1080px;margin:0 auto;padding:14px 16px 16px;}
  .count{color:var(--muted);font-size:13px;margin-bottom:8px;}
  .active-filters{display:none;flex-wrap:wrap;align-items:center;gap:6px;margin-bottom:10px;}
  .filter-pill{display:inline-flex;align-items:center;gap:4px;background:var(--accent);color:#fff;font-size:12px;font-weight:600;padding:5px 6px 5px 10px;border-radius:999px;}
  .pill-x{background:rgba(255,255,255,.25);border:none;color:#fff;width:18px;height:18px;border-radius:50%;font-size:12px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;padding:0;}
  .clear-filters{background:none;border:1px solid var(--border);color:var(--muted);font-size:12px;padding:5px 10px;border-radius:999px;cursor:pointer;}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px;}
  .card{background:var(--card-bg);border:1px solid var(--border);border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:8px;min-width:0;}
  .card.pinned{border-color:var(--pin-border);background:var(--pin-bg);}
  .card-top{display:flex;justify-content:space-between;align-items:flex-start;gap:8px;}
  .card{position:relative;overflow:hidden;}
  .card>*:not(.wm){position:relative;}
  img.wm{position:absolute;right:-14px;bottom:-14px;width:120px;height:120px;object-fit:contain;opacity:.07;transform:rotate(-8deg);pointer-events:none;}
  .card-head{display:flex;gap:12px;align-items:flex-start;min-width:0;flex:1 1 auto;}
  .lgwrap{position:relative;width:44px;height:44px;flex:none;}
  .lgwrap .lgl{position:absolute;inset:0;border-radius:10px;display:grid;place-items:center;font-weight:800;font-size:18px;color:#fff;background:var(--accent);}
  .lgwrap img.lg{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;border-radius:10px;}
  .card-name{font-size:17px;font-weight:700;margin:0;overflow-wrap:anywhere;}
  .badges{display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex:0 0 auto;}
  .tag-badge,.discount-badge{font-size:11px;font-weight:700;border-radius:999px;padding:4px 10px;white-space:nowrap;border:1px solid transparent;font-family:inherit;line-height:1.3;}
  button.tag-badge{cursor:pointer;} button.tag-badge:hover{border-color:var(--accent);}
  .tag-badge.active{outline:2px solid var(--accent);outline-offset:1px;}
  .rec-badge{background:rgba(224,169,65,.25);color:var(--accent-dark);border-color:var(--pin-border);}
  .ver-badge{background:rgba(46,139,87,.15);color:var(--green);border-color:var(--green);}
  .discount-badge{color:#fff;background:var(--green);border-radius:6px;}
  .citybtn{font:inherit;font-size:12.5px;color:var(--accent-dark);background:transparent;border:1px solid var(--border);border-radius:999px;padding:3px 10px;cursor:pointer;text-decoration:none;display:inline-block;margin:0 6px 4px 0;line-height:1.4}
  .citybtn:hover{border-color:var(--accent)}
  .citybtn.active{background:var(--accent);color:#fff;border-color:var(--accent)}
  a.lgwrap{text-decoration:none;color:inherit;display:block}
  .card-title{min-width:0;flex:1 1 auto;display:flex;flex-direction:column;gap:6px;}
  .card-title .city{margin:0}
  .city{font-size:13px;color:var(--muted);}
  .city a{color:inherit;text-decoration:underline dotted;text-underline-offset:3px;}
  .city a:hover{color:var(--text, currentColor);text-decoration-style:solid;}
  .city .addr{display:block;margin-top:2px;}
  .chips{display:flex;flex-wrap:wrap;gap:6px;}
  .chip{background:var(--chip-bg);color:var(--chip-text);font-size:12px;padding:4px 9px;border-radius:999px;border:1px solid transparent;font-family:inherit;cursor:pointer;line-height:1.3;}
  .chip:hover{border-color:var(--accent);}
  .chip.active{background:var(--accent);color:#fff;border-color:var(--accent-dark);}
  .chip.limit-shake{animation:shake .3s;}
  @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-3px)}75%{transform:translateX(3px)}}
  .comment{font-size:13.5px;opacity:.85;line-height:1.4;overflow-wrap:anywhere;}
  .phone{font-size:13.5px;}
  .phone a{color:inherit;}
  .links{display:flex;flex-wrap:wrap;gap:8px;margin-top:auto;padding-top:8px;}
  .links a{font-size:12.5px;text-decoration:none;color:var(--accent-dark);border:1px solid var(--border);padding:6px 10px;border-radius:9px;}
  .links a:hover{border-color:var(--accent);}
  .empty{text-align:center;color:var(--muted);padding:60px 16px;}
  footer{max-width:1080px;margin:0 auto;padding:10px 16px calc(30px + env(safe-area-inset-bottom,0px));color:var(--muted);font-size:12px;}
  footer a{color:var(--accent-dark);}
  .totop{
    position:fixed;right:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));
    width:44px;height:44px;border-radius:50%;border:1px solid var(--border);
    background:var(--card-bg);color:var(--text);font-size:18px;cursor:pointer;
    display:none;box-shadow:0 2px 10px rgba(0,0,0,.15);
  }
  .totop.show{display:block;}
  @media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important;scroll-behavior:auto!important;}}

  .crumbs{font-size:13px;color:var(--muted);margin:0 0 10px}.crumbs a{color:var(--accent-dark)}
  .hero h2{font-size:22px;margin:4px 0 8px}.hero p{margin:0 0 10px;line-height:1.5;color:var(--text);max-width:760px;font-size:15px}
  .navchips{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 16px}
  .navchips a{font-size:12.5px;padding:6px 11px;border-radius:999px;border:1px solid var(--border);background:var(--card-bg);color:var(--text);text-decoration:none}
  .navchips a:hover,.navchips a.on{border-color:var(--accent)}.navchips a.on{background:var(--accent);color:#fff}
  .chip{cursor:default}.card-name a{color:inherit;text-decoration:none}
  .card-name a:hover{text-decoration:underline}
  .detail{max-width:820px}.detail h2{font-size:26px;margin:6px 0 4px;overflow-wrap:anywhere}
  .detail .dhead{display:flex;gap:14px;align-items:center;margin-bottom:10px}
  .detail .dlogo{width:72px;height:72px;object-fit:contain;border-radius:14px;flex:none}
  .detail .box{background:var(--card-bg);border:1px solid var(--border);border-radius:16px;padding:16px;margin:12px 0}
  .detail .box h3{font-size:15px;margin:0 0 8px}
  .detail .lead{font-size:16px;line-height:1.55;margin:8px 0}
  .detail .row{margin:6px 0;font-size:14.5px;overflow-wrap:anywhere}.detail .row a{color:var(--accent-dark)}
  .detail .btns{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
  .detail .btns a,.detail .btns button{font-family:inherit;font-size:13px;text-decoration:none;color:var(--accent-dark);border:1px solid var(--border);background:var(--card-bg);padding:8px 12px;border-radius:10px;cursor:pointer}
  .detail .btns a:hover,.detail .btns button:hover{border-color:var(--accent)}
  .detail .btns.soc{gap:10px;margin:12px 0 4px}
  .detail .btns.soc a{background:var(--accent);border-color:var(--accent);color:#fff;font-size:14.5px;font-weight:600;padding:10px 16px;border-radius:12px;box-shadow:0 2px 6px rgba(0,0,0,.18)}
  .detail .btns.soc a:hover{filter:brightness(1.08);transform:translateY(-1px)}
  :root[data-theme="dark"] .detail .btns.soc a{color:#181613}
  @media (prefers-color-scheme: dark){:root:not([data-theme="light"]) .detail .btns.soc a{color:#181613}}
  .detail .mapbox{position:relative;border-radius:12px;overflow:hidden;border:1px solid var(--border);min-height:90px}
  .detail .mapbox iframe{display:block;width:100%;height:320px;border:0}
  .detail ul.sim{list-style:none;padding:0;margin:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px}
  .detail ul.sim li{border:1px solid var(--border);border-radius:12px;padding:10px 12px;background:var(--card-bg);font-size:13px;color:var(--muted)}
  .detail ul.sim a{display:block;color:var(--text);font-weight:600;font-size:14px;text-decoration:none;margin-bottom:2px}
  .detail .muted{color:var(--muted);font-size:13px}
  .legal{max-width:820px;line-height:1.6;font-size:15px}.legal h2{font-size:24px}.legal h3{font-size:17px;margin:22px 0 6px}.legal li{margin:4px 0}
  .brand{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap;min-width:0}
  .tagline{font-size:13px;color:var(--muted);font-weight:500;letter-spacing:.2px;white-space:nowrap}
  @media (max-width:480px){.brand{flex-direction:column;gap:0}.tagline{font-size:12px}}
  .seo-more{margin-top:26px;color:var(--muted);font-size:13.5px;line-height:1.5}.seo-more a{color:var(--accent-dark)}
CSS;
