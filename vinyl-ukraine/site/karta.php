<?php
/** VINYL UKRAINE — карта компаній на OpenStreetMap (Leaflet). Адреса: /karta/. Точки віддає geo.php. */
require __DIR__.'/seo-lib.php';
$url = SITE.'/karta/';
$title = 'Карта магазинів вінілу, hi-fi та аудіотехніки в Україні | VINYL UKRAINE';
$desc = 'Карта адрес магазинів платівок, hi-fi салонів, майстерень і барів з вінілом в Україні: оберіть точку на карті й відкрийте картку компанії.';
$bc = ['@type'=>'BreadcrumbList','itemListElement'=>[
  ['@type'=>'ListItem','position'=>1,'name'=>'Довідник','item'=>SITE.'/'],
  ['@type'=>'ListItem','position'=>2,'name'=>'Карта','item'=>$url],
]];
ob_start(); ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
  .kmap{height:70vh;min-height:380px;border:1px solid var(--border);border-radius:14px;overflow:hidden;margin:12px 0}
  .kinfo{color:var(--muted);font-size:13.5px;margin:6px 0}
  .kpop a{font-weight:600}
  .kpop .muted{color:#6b665e;font-size:12.5px}
</style>
<section class="hero">
  <h2>Карта компаній</h2>
  <p>Усі адреси з довідника на карті. Натисніть маркер, щоб побачити назву, адресу й перейти до картки компанії.</p>
</section>
<div id="kmap" class="kmap" aria-label="Карта компаній"></div>
<p class="kinfo" id="kinfo">Завантаження карти…</p>
<noscript><p class="kinfo">Для карти потрібен JavaScript. Усі компанії є в <a href="/">списку довідника</a>.</p></noscript>
<p class="kinfo">Карта © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>. Положення маркерів визначається автоматично за адресою і може бути наближеним.</p>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
  var map = L.map('kmap', {scrollWheelZoom:false}).setView([49.0, 31.4], 6);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom:19, attribution:'&copy; OpenStreetMap'}).addTo(map);
  var layer = L.layerGroup().addTo(map), fitted = false, rounds = 0;
  function pop(p){
    var d = document.createElement('div'); d.className = 'kpop';
    var a = document.createElement('a'); a.href = p.url; a.textContent = p.name; d.appendChild(a);
    var s = document.createElement('div'); s.className = 'muted'; s.textContent = p.label + (p.closed ? ' — тимчасово зачинено' : ''); d.appendChild(s);
    return d;
  }
  function draw(j){
    layer.clearLayers(); var pts = [];
    j.points.forEach(function(p){
      L.circleMarker([p.lat, p.lng], {radius:8, weight:2, color:'#8f3820', fillColor: p.closed ? '#999' : '#b5482b', fillOpacity:.85}).bindPopup(pop(p)).addTo(layer);
      pts.push([p.lat, p.lng]);
    });
    if (pts.length && !fitted) { map.fitBounds(pts, {padding:[30,30], maxZoom:11}); fitted = true; }
    document.getElementById('kinfo').textContent = 'На карті: ' + j.points.length + ' з ' + j.total + ' адрес' + (j.pending ? '. Решту визначаємо автоматично, зачекайте…' : '.');
  }
  function load(fill){
    fetch('/geo.php' + (fill ? '?fill=1' : ''), {cache:'no-store'}).then(function(r){return r.json();}).then(function(j){
      draw(j);
      if (j.pending > 0 && rounds++ < 80) setTimeout(function(){ load(true); }, 1500);
    }).catch(function(){ document.getElementById('kinfo').textContent = 'Не вдалося завантажити точки. Спробуйте пізніше.'; });
  }
  map.on('focus', function(){ map.scrollWheelZoom.enable(); });
  map.on('blur', function(){ map.scrollWheelZoom.disable(); });
  load(false);
})();
</script>
<?php $body = ob_get_clean();
render_page([
  'title'=>$title, 'desc'=>$desc, 'url'=>$url,
  'ld'=>['@context'=>'https://schema.org','@graph'=>[$bc, ['@type'=>'WebPage','name'=>$title,'url'=>$url,'description'=>$desc]]],
  'crumbs'=>'<a href="/">Довідник</a> › Карта', 'body'=>$body,
]);
