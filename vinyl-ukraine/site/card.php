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
foreach ($all as $r) if (card_num($r) === $num) { $rec = $r; break; }
if (!$rec) not_found();

$path = card_path($rec);
if ($path !== '/magazyn/'.$s.'/') { header('Location: '.SITE.$path, true, 301); exit; }

$name = display_name($rec); $closed = is_closed($rec);
$cities = split_cities($rec['city']); $city = $cities[0] ?? '';
$url = SITE.$path;
$tags = norm_tags($rec['tags']);
$comment = comment_text($rec);
$dd = load_desc()[(string)$num] ?? [];
$longText = trim((string)($dd['l'] ?? ''));
$logo = safe_logo($rec['logo'] ?? '');
$locs = loc_lines($rec, '');
/* окремі точки: [місто, текст адреси, позначка «зачинено», підпис, запит для карти]; для кількох адрес — окремі кнопки маршруту */
$ents = [];
foreach (array_filter(array_map('trim', explode(';', $rec['address']))) as $x) {
  $c = $cities[0] ?? ''; $t = $x;
  if (preg_match('/^([^:]{2,30}):\s*(.+)$/u', $x, $m) && in_array(trim($m[1]), $cities, true)) { $c = trim($m[1]); $t = trim($m[2]); }
  $note = '';
  if (preg_match('/\s*\(\s*((?:тимчасово\s+)?зачинен[оа])\s*\)\s*$/ui', $t, $mm)) { $note = mb_strtolower(trim($mm[1])); $t = trim(preg_replace('/\s*\(\s*(?:тимчасово\s+)?зачинен[оа]\s*\)\s*$/ui', '', $t)); }
  $lab = ($c ? $c.', ' : '').$t;
  $ents[] = ['city'=>$c, 'label'=>$lab, 'note'=>$note, 'q'=>$lab];
}
foreach ($cities as $c) { $has = false; foreach ($ents as $e) if ($e['city']===$c) $has = true; if (!$has) $ents[] = ['city'=>$c, 'label'=>$c, 'note'=>'', 'q'=>trim($name.' '.$c)]; }
if (!$ents) $ents[] = ['city'=>'', 'label'=>$name, 'note'=>'', 'q'=>trim($name)];
$mapQ = $ents[0]['q'];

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

$tagNames = array_map('tag_label', $tags);
$mainTags = implode(', ', array_slice($tagNames, 0, 3));
$title = $name.($city ? ' — '.$city : '').($mainTags ? ': '.$mainTags : '').' | VINYL UKRAINE';
$descSrc = $longText !== '' ? preg_replace('/\s+/u', ' ', $longText) : $comment;
$desc = $descSrc !== '' ? mb_substr($descSrc, 0, 155) : $name.($city ? ' ('.$city.')' : '').' — '.($mainTags ?: 'вініл і hi-fi').'. Контакти, адреса й посилання в довіднику VINYL UKRAINE.';
if (mb_strlen($descSrc) > 155) $desc = rtrim(mb_substr($descSrc, 0, 152), " ,.;:").'…';

/* розмітка LocalBusiness: лише дані з довідника, без рейтингів */
$ld = ['@type'=>'LocalBusiness','@id'=>$url.'#biz','name'=>$name,'url'=>$url];
if ($comment !== '') $ld['description'] = mb_substr($comment, 0, 300);
if ($logo) { $ld['image'] = $logo; $ld['logo'] = $logo; }
if ($phones) $ld['telephone'] = $phones[0][0];
$em = href_for($rec['email'], 'email'); if ($em) $ld['email'] = preg_replace('/^mailto:/', '', $em);
if ($sameAs) $ld['sameAs'] = array_values(array_unique($sameAs));
if ($city || $rec['address']!=='') {
  $country = COUNTRY_CODES[$city] ?? 'UA';
  $addr = ['@type'=>'PostalAddress']; if ($country !== '') $addr['addressCountry'] = $country;
  if ($city && !isset(COUNTRY_CODES[$city])) $addr['addressLocality'] = $city;
  if ($locs) { $l0 = $rec['address']!=='' ? preg_replace('/^[^:]{2,30}:\s*/u', '', trim(explode(';', $rec['address'])[0])) : ''; if ($l0!=='') $addr['streetAddress'] = trim(preg_replace('/\s*\(\s*(?:тимчасово\s+)?зачинен[оа]\s*\)\s*$/ui', '', $l0)); }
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
  <?php if ($tags): ?><p style="color:var(--muted);font-size:14px;margin:0 0 10px">Категорії: <?=h(implode(', ', $tagNames))?>.</p><?php endif; ?>
  <?php if ($comment !== ''): ?><p class="lead"><?=h($comment)?></p><?php endif; ?>

  <div class="box">
    <h3>Контакти</h3>
    <?php foreach ($phones as [$p,$t]): ?><div class="row">☎ <?=$t ? '<a href="'.h($t).'">'.h($p).'</a>' : h($p)?></div><?php endforeach; ?>
    <?php if ($links): ?><div class="btns soc"><?php foreach ($links as [$href,$lab,$k]): ?><a href="<?=h($href)?>"<?=$k==='viber'?'':' target="_blank"'?> rel="<?=$k==='website'?'noopener':'noopener nofollow'?>"><?=h($lab)?></a><?php endforeach; ?></div><?php endif; ?>
    <?php if ($igDate !== '' && $igHref): ?><div class="row muted">Останній допис в Instagram: <?=h($igDate)?></div><?php endif; ?>
  </div>

  <?php if ($mapQ !== ''): ?>
  <div class="box">
    <h3>Як дістатись</h3>
    <?php $multi = count($ents) > 1; foreach ($ents as $e): $rv = trim($name.' '.$e['city']); ?>
    <div class="row"><a href="<?=h(map_url($e['q']))?>" target="_blank" rel="noopener">📍 <?=h($e['label'])?></a><?php if ($e['note']): ?> <span class="muted">— <?=h($e['note'])?></span><?php endif; ?></div>
    <?php if ($multi): ?>
    <div class="btns" style="margin-bottom:10px">
      <a href="https://www.google.com/maps/dir/?api=1&destination=<?=h(rawurlencode($e['q']))?>" target="_blank" rel="noopener">Маршрут</a>
      <a href="<?=h(map_url($e['q']))?>" target="_blank" rel="noopener">Відкрити в Google Картах</a>
      <a href="<?=h(map_url($rv))?>" target="_blank" rel="noopener">Відгуки в Google</a>
    </div>
    <?php endif; endforeach; ?>
    <?php if (!$multi): $e = $ents[0]; ?>
    <div class="btns">
      <a href="https://www.google.com/maps/dir/?api=1&destination=<?=h(rawurlencode($mapQ))?>" target="_blank" rel="noopener">Маршрут</a>
      <a href="<?=h(map_url($mapQ))?>" target="_blank" rel="noopener">Відкрити в Google Картах</a>
      <a href="<?=h(map_url(trim($name.' '.$city)))?>" target="_blank" rel="noopener">Відгуки в Google</a>
    </div>
    <?php endif; ?>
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
    <ul class="sim"><?php foreach ($sim as $r): ?><li><a href="<?=h(card_path($r))?>"><?=h(display_name($r))?></a><?=h(implode(', ', array_map('tag_label', array_slice(norm_tags($r['tags']), 0, 3))))?></li><?php endforeach; ?></ul>
  </div>
  <?php endif; ?>

  <?php if ($longText !== ''): ?>
  <div class="box">
    <h3>Про <?=h($name)?></h3>
    <?php foreach (preg_split('/\n{2,}/u', $longText) as $para): ?><p class="lead" style="font-size:15px"><?=h(trim($para))?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <p class="muted"><?php if ($updated): ?>Оновлено <?=date('d.m.Y', $updated)?>. <?php endif; ?>Це ваш заклад? <a href="mailto:vinyl.help.kiev@gmail.com?subject=<?=h(rawurlencode('Оновити або видалити картку: '.$name))?>">Оновити чи видалити картку</a> · <a href="/">До всього довідника</a></p>
</div>
<?php $body = ob_get_clean();

render_page([
  'title'=>$title, 'desc'=>$desc, 'url'=>$url, 'image'=>($logo ?: null),
  'noindex'=>!card_indexable($rec),
  'ld'=>['@context'=>'https://schema.org','@graph'=>[$bc, $ld]],
  'crumbs'=>$crumbHtml, 'body'=>$body,
]);
