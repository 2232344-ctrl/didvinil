<?php
/**
 * VINYL UKRAINE — сторінка картки (серверний рендер): /magazyn/<назва>-<№>/ -> card.php?s=<назва>-<№>
 * Шукає картку за номером (№), тому зміна назви не ламає адресу: стара адреса перенаправляється на нову (301).
 * Лише дані з бази: без API Google та Instagram. Мапа вантажиться за кліком.
 */
require __DIR__.'/seo-lib.php';
$s = strtolower($_GET['s'] ?? '');
if (!preg_match('/^[a-z0-9-]*?-?(\d{1,5})$/', $s, $m)) not_found();
$num = (int)$m[1];

$all = load_csv(); $rec = null;
foreach ($all as $r) if (card_num($r) === $num && array_filter($r, fn($x)=>$x!=='')) { $rec = $r; break; }
if (!$rec) not_found();

$path = card_path($rec);
if ($path !== '/magazyn/'.$s.'/') { header('Location: '.SITE.$path, true, 301); exit; }

$name = display_name($rec); $closed = is_closed($rec);
$cities = split_cities($rec['city']); $city = $cities[0] ?? '';
$url = SITE.$path;
$tags = norm_tags($rec['tags']);
$comment = comment_text($rec);
$logo = safe_logo($rec['logo'] ?? '');
$locs = loc_lines($rec, '');
$mapQ = $locs ? $locs[0] : trim($name.' '.$city);

/* посилання на соцмережі й сайти */
$links = []; $shown = []; $sameAs = [];
foreach ([['website','Сайт'],['telegram','Telegram'],['instagram','Instagram'],['threads','Threads'],['facebook','Facebook'],['tiktok','TikTok'],['youtube','YouTube'],['pinterest','Pinterest'],['viber','Viber'],['whatsapp','WhatsApp'],['discord','Discord'],['email','E-mail']] as [$k,$lab]) {
  $href = href_for($rec[$k], $k); if (!$href) continue;
  $n = preg_replace('~^https?://(www\.)?~i','', rtrim(strtolower($href),'/')); if (isset($shown[$n])) continue; $shown[$n]=1;
  $links[] = [$href, link_label($href,$lab), $k];
  if (preg_match('~^https?://~', $href) && $k!=='email') $sameAs[] = $href;
}
$phones = [];
if ($rec['phone']!=='') foreach (array_filter(array_map('trim', preg_split('~[,;/]~', $rec['phone']))) as $p) $phones[] = [$p, tel_href($p)];

/* дата останнього допису в Instagram */
$igDate = ''; if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', $rec['igpub'] ?? '', $im)) $igDate = sprintf('%02d.%02d.%04d', $im[1], $im[2], $im[3]);
$igHref = href_for($rec['instagram'], 'instagram');
$updated = ts_of($rec);

/* схожі: те саме місто, найбільше спільних тегів */
$sim = [];
foreach (active_rows() as $r) {
  if (card_num($r) === $num || !card_path($r)) continue;
  if ($city === '' || !array_intersect($cities, split_cities($r['city']))) continue;
  $ov = count(array_intersect($tags, norm_tags($r['tags']))); if ($ov === 0) continue;
  $r['_ov'] = $ov; $r['_ts'] = ts_of($r); $sim[] = $r;
}
usort($sim, fn($a,$b)=>[$b['_ov'],$b['_ts']] <=> [$a['_ov'],$a['_ts']]);
$sim = array_slice($sim, 0, 6);

$mainTags = implode(', ', array_slice($tags, 0, 3));
$title = $name.($city ? ' — '.$city : '').($mainTags ? ': '.$mainTags : '').' | VINYL UKRAINE';
$desc = $comment !== '' ? mb_substr($comment, 0, 155) : $name.($city ? ' ('.$city.')' : '').' — '.($mainTags ?: 'вініл і hi-fi').'. Контакти, адреса й посилання в довіднику VINYL UKRAINE.';
if (mb_strlen($comment) > 155) $desc = rtrim(mb_substr($comment, 0, 152), " ,.;:").'…';

/* розмітка LocalBusiness: лише дані з довідника, без рейтингів */
$ld = ['@type'=>'LocalBusiness','@id'=>$url.'#biz','name'=>$name,'url'=>$url];
if ($comment !== '') $ld['description'] = mb_substr($comment, 0, 300);
if ($logo) { $ld['image'] = $logo; $ld['logo'] = $logo; }
if ($phones) $ld['telephone'] = $phones[0][0];
$em = href_for($rec['email'], 'email'); if ($em) $ld['email'] = preg_replace('/^mailto:/', '', $em);
if ($sameAs) $ld['sameAs'] = array_values(array_unique($sameAs));
if ($city || $rec['address']!=='') {
  $addr = ['@type'=>'PostalAddress','addressCountry'=>'UA'];
  if ($city) $addr['addressLocality'] = $city;
  if ($locs) { $l0 = $rec['address']!=='' ? preg_replace('/^[^:]{2,30}:\s*/u', '', trim(explode(';', $rec['address'])[0])) : ''; if ($l0!=='') $addr['streetAddress'] = $l0; }
  $ld['address'] = $addr;
}
$crumbs = [['Довідник', SITE.'/']];
$crumbHtml = '<a href="/">Довідник</a>';
foreach (CITIES as $slug=>$c) if ($city === $c[0]) { $crumbs[] = [$city, SITE.'/vinil/'.$slug.'/']; $crumbHtml .= ' › <a href="/vinil/'.$slug.'/">'.h($city).'</a>'; }
$crumbs[] = [$name, $url]; $crumbHtml .= ' › '.h($name);
$bc = ['@type'=>'BreadcrumbList','itemListElement'=>array_map(fn($c,$i)=>['@type'=>'ListItem','position'=>$i+1,'name'=>$c[0],'item'=>$c[1]], $crumbs, array_keys($crumbs))];

/* ---------- тіло сторінки ---------- */
ob_start(); ?>
<div class="detail">
  <div class="dhead">
    <?php if ($logo): ?><img class="dlogo" src="<?=h($logo)?>" alt="Логотип <?=h($name)?>" onerror="this.remove()"><?php endif; ?>
    <div>
      <h2><?=h($name)?></h2>
      <div class="badges" style="flex-direction:row;justify-content:flex-start;flex-wrap:wrap">
        <?php if ($closed): ?><span class="tag-badge" style="background:#c0553a22;color:#c0553a;border-color:#c0553a">зачинено</span><?php endif; ?>
        <?php if (is_on($rec['recommend'])): ?><span class="tag-badge rec-badge">рекомендовано</span><?php endif; ?>
        <?php if (is_on($rec['verified'])): ?><span class="tag-badge ver-badge">перевірено</span><?php endif; ?>
        <?php if ($rec['discount']!==''): $d=$rec['discount']; $d=(strpos($d,'-')===0||strpos($d,'%')!==false)?$d:'-'.$d.'%'; ?><span class="discount-badge"><?=h($d)?></span><?php endif; ?>
      </div>
    </div>
  </div>
  <?php if ($tags): ?><div class="chips" style="margin-bottom:6px"><?php foreach ($tags as $t) echo '<span class="chip">'.h($t).'</span>'; ?></div><?php endif; ?>
  <?php if ($comment !== ''): ?><p class="lead"><?=h($comment)?></p><?php endif; ?>

  <div class="box">
    <h3>Контакти</h3>
    <?php foreach ($locs as $l): ?><div class="row">📍 <a href="<?=h(map_url($l))?>" target="_blank" rel="noopener"><?=h($l)?></a></div><?php endforeach; ?>
    <?php foreach ($phones as [$p,$t]): ?><div class="row">☎ <?=$t ? '<a href="'.h($t).'">'.h($p).'</a>' : h($p)?></div><?php endforeach; ?>
    <?php if ($links): ?><div class="btns"><?php foreach ($links as [$href,$lab,$k]): ?><a href="<?=h($href)?>" target="_blank" rel="<?=$k==='website'?'noopener':'noopener nofollow'?>"><?=h($lab)?></a><?php endforeach; ?></div><?php endif; ?>
    <?php if ($igDate !== '' && $igHref): ?><div class="row muted">Останній допис в Instagram: <?=h($igDate)?></div><?php endif; ?>
  </div>

  <?php if ($mapQ !== ''): ?>
  <div class="box">
    <h3>На карті</h3>
    <div class="mapbox" id="mapbox" data-q="<?=h($mapQ)?>">
      <div style="padding:16px"><button type="button" id="mapBtn" class="sortbtn">Показати мапу Google</button>
      <div class="muted" style="margin-top:6px">Мапа завантажується за кліком, щоб сторінка відкривалась швидко й без сторонніх cookie.</div></div>
    </div>
    <div class="btns">
      <a href="https://www.google.com/maps/dir/?api=1&destination=<?=h(rawurlencode($mapQ))?>" target="_blank" rel="noopener">Маршрут</a>
      <a href="<?=h(map_url($mapQ))?>" target="_blank" rel="noopener">Відкрити в Google Картах</a>
      <a href="<?=h(map_url(trim($name.' '.$city)))?>" target="_blank" rel="noopener">Відгуки в Google</a>
    </div>
  </div>
  <?php endif; ?>

  <div class="box">
    <h3>Відгуки меломанів</h3>
    <p class="muted" style="margin:0 0 8px">Були тут? Розкажіть про досвід — відгуки публікуються після перевірки.</p>
    <div class="btns"><a href="mailto:vinyl.help.kiev@gmail.com?subject=<?=h(rawurlencode('Відгук: '.$name))?>&body=<?=h(rawurlencode("Магазин: $name\nВаше ім'я (за бажанням):\nВідгук:\n"))?>">Написати відгук</a></div>
  </div>

  <?php if ($sim): ?>
  <div class="box">
    <h3>Схожі в місті <?=h($city)?></h3>
    <ul class="sim"><?php foreach ($sim as $r): ?><li><a href="<?=h(card_path($r))?>"><?=h(display_name($r))?></a><?=h(implode(', ', array_slice(norm_tags($r['tags']), 0, 3)))?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <p class="muted"><?php if ($updated): ?>Оновлено <?=date('d.m.Y', $updated)?>. <?php endif; ?>Це ваш заклад? <a href="mailto:vinyl.help.kiev@gmail.com?subject=<?=h(rawurlencode('Оновити або видалити картку: '.$name))?>">Оновити чи видалити картку</a> · <a href="/">До всього довідника</a></p>
</div>
<script>
(function(){var b=document.getElementById('mapBtn');if(!b)return;b.addEventListener('click',function(){var box=document.getElementById('mapbox');
var f=document.createElement('iframe');f.src='https://www.google.com/maps?q='+encodeURIComponent(box.getAttribute('data-q'))+'&output=embed&hl=uk';
f.loading='lazy';f.referrerPolicy='no-referrer-when-downgrade';f.title='Мапа';box.innerHTML='';box.appendChild(f);});})();
</script>
<?php $body = ob_get_clean();

render_page([
  'title'=>$title, 'desc'=>$desc, 'url'=>$url, 'image'=>$logo ?: null,
  'noindex'=>!card_indexable($rec),
  'ld'=>['@context'=>'https://schema.org','@graph'=>[$bc, $ld]],
  'crumbs'=>$crumbHtml, 'body'=>$body,
]);
