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
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css">
<style>
  .ktools{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0}
  .ktools select,.ktools button{font-family:inherit;font-size:14px;padding:9px 12px;border-radius:10px;border:1px solid var(--border);background:var(--card-bg);color:var(--text);cursor:pointer}
  .ktools button:hover,.ktools select:hover{border-color:var(--accent)}
  .kmap{height:78vh;min-height:420px;border:1px solid var(--border);border-radius:14px;overflow:hidden;margin:8px 0;background:var(--card-bg)}
  .kinfo{color:var(--muted);font-size:13.5px;margin:6px 0}
  .kpin{width:30px;height:40px;filter:drop-shadow(0 2px 3px rgba(0,0,0,.4))}
  .leaflet-popup-content{margin:12px 14px;min-width:190px;font-family:inherit}
  .kpop{display:flex;flex-direction:column;gap:6px;color:#1c1a17}
  .kpop .kh{display:flex;gap:10px;align-items:center}
  .kpop img{width:44px;height:44px;border-radius:10px;object-fit:cover;background:#efe6d8}
  .kpop .kn{font-weight:700;font-size:15px;line-height:1.25}
  .kpop .kn a{color:#8f3820;text-decoration:none}
  .kpop .ka{font-size:13px;color:#5f594f}
  .kpop .kb{display:flex;gap:6px;flex-wrap:wrap;margin-top:2px}
  .kpop .kb a{font-size:13px;font-weight:600;text-decoration:none;padding:7px 11px;border-radius:9px;background:#b5482b;color:#fff}
  .kpop .kb a.o{background:#fff;color:#8f3820;border:1px solid #d9cdb8}
  .kpop .kc{font-size:12px;color:#a33}
</style>
<section class="hero">
  <h2>Карта компаній</h2>
  <p>Усі адреси з довідника на карті. Оберіть місто або натисніть маркер: побачите назву, адресу, кнопки картки й маршруту.</p>
</section>
<div class="ktools">
  <select id="kcity" aria-label="Місто"><option value="">Усі міста</option></select>
  <button type="button" id="kloc">📍 Біля мене</button>
</div>
<div id="kmap" class="kmap" aria-label="Карта компаній"></div>
<p class="kinfo" id="kinfo">Завантаження карти…</p>
<noscript><p class="kinfo">Для карти потрібен JavaScript. Усі компанії є в <a href="/">списку довідника</a>.</p></noscript>
<p class="kinfo">Карта © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>, © <a href="https://carto.com/attributions" target="_blank" rel="noopener">CARTO</a>. Положення маркерів визначається автоматично за адресою і може бути наближеним.</p>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js"></script>
<script>
(function(){
  var root = document.documentElement;
  var map = L.map('kmap', {scrollWheelZoom:false, zoomControl:true, tap:true}).setView([49.0, 31.4], 6);
  var tiles = null;
  function isDark(){ var d = root.getAttribute('data-theme'); return d ? d === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches; }
  function setTiles(){
    if (tiles) map.removeLayer(tiles);
    tiles = L.tileLayer('https://{s}.basemaps.cartocdn.com/' + (isDark() ? 'dark_all' : 'rastertiles/voyager') + '/{z}/{x}/{y}{r}.png', {
      subdomains:'abcd', maxZoom:19, detectRetina:false,
      attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions">CARTO</a>'
    }).addTo(map);
  }
  setTiles();
  new MutationObserver(setTiles).observe(root, {attributes:true, attributeFilter:['data-theme']});
  var cluster = L.markerClusterGroup({showCoverageOnHover:false, maxClusterRadius:45, spiderfyOnMaxZoom:true});
  map.addLayer(cluster);
  var all = [], fitted = false, rounds = 0, sel = document.getElementById('kcity');
  function pin(closed){
    var c = closed ? '#8a8a8a' : '#b5482b';
    return L.divIcon({className:'', iconSize:[30,40], iconAnchor:[15,38], popupAnchor:[0,-34],
      html:'<svg class="kpin" viewBox="0 0 30 40"><path d="M15 1C7.3 1 1 7.2 1 14.8 1 25 15 39 15 39s14-14 14-24.2C29 7.2 22.7 1 15 1z" fill="'+c+'" stroke="#fff" stroke-width="2"/><circle cx="15" cy="15" r="5.2" fill="#fff"/></svg>'});
  }
  function el(t, cls, txt){ var e = document.createElement(t); if (cls) e.className = cls; if (txt) e.textContent = txt; return e; }
  function pop(p){
    var d = el('div','kpop'), h = el('div','kh');
    if (p.logo) { var im = el('img'); im.src = p.logo; im.alt = ''; im.loading = 'lazy'; im.onerror = function(){ im.remove(); }; h.appendChild(im); }
    var n = el('div','kn'), a = el('a'); a.href = p.url; a.textContent = p.name; n.appendChild(a); h.appendChild(n); d.appendChild(h);
    d.appendChild(el('div','ka', p.label));
    if (p.closed) d.appendChild(el('div','kc','Тимчасово зачинено'));
    var b = el('div','kb'), c1 = el('a',null,'Картка'); c1.href = p.url;
    var c2 = el('a','o','Маршрут'); c2.href = 'https://www.google.com/maps/dir/?api=1&destination=' + p.lat + ',' + p.lng; c2.target = '_blank'; c2.rel = 'noopener';
    b.appendChild(c1); b.appendChild(c2); d.appendChild(b);
    return d;
  }
  function render(){
    cluster.clearLayers(); var city = sel.value, pts = [];
    all.forEach(function(p){
      if (city && p.city !== city) return;
      cluster.addLayer(L.marker([p.lat, p.lng], {icon:pin(p.closed), title:p.name}).bindPopup(pop(p), {maxWidth:280}));
      pts.push([p.lat, p.lng]);
    });
    return pts;
  }
  function fit(pts){ if (pts.length) map.fitBounds(pts, {padding:[40,40], maxZoom:city12(pts)}); }
  function city12(pts){ return sel.value ? 15 : 11; }
  function fillCities(){
    var have = {}; for (var i = 1; i < sel.options.length; i++) have[sel.options[i].value] = 1;
    var cs = {}; all.forEach(function(p){ if (p.city && !have[p.city]) cs[p.city] = 1; });
    Object.keys(cs).sort(function(a,b){ return a.localeCompare(b,'uk'); }).forEach(function(c){ var o = el('option',null,c); o.value = c; sel.appendChild(o); });
  }
  function draw(j){
    all = j.points; fillCities(); var pts = render();
    if (!fitted && pts.length) { fit(pts); fitted = true; }
    document.getElementById('kinfo').textContent = 'На карті: ' + all.length + ' з ' + j.total + ' адрес' + (j.pending ? '. Решту визначаємо автоматично, зачекайте…' : '.');
  }
  function load(fill){
    fetch('/geo.php' + (fill ? '?fill=1' : ''), {cache:'no-store'}).then(function(r){ return r.json(); }).then(function(j){
      draw(j);
      if (j.pending > 0 && rounds++ < 80) setTimeout(function(){ load(true); }, 1500);
    }).catch(function(){ document.getElementById('kinfo').textContent = 'Не вдалося завантажити точки. Спробуйте пізніше.'; });
  }
  sel.addEventListener('change', function(){ var pts = render(); fit(pts); });
  document.getElementById('kloc').addEventListener('click', function(){ map.locate({setView:true, maxZoom:13}); });
  map.on('locationfound', function(e){ L.circleMarker(e.latlng, {radius:8, color:'#fff', weight:3, fillColor:'#2a7de1', fillOpacity:1}).addTo(map); });
  map.on('locationerror', function(){ document.getElementById('kinfo').textContent = 'Не вдалося визначити ваше місцезнаходження. Дозвольте доступ до геолокації в браузері.'; });
  map.on('click', function(){ map.scrollWheelZoom.enable(); });
  map.on('mouseout', function(){ map.scrollWheelZoom.disable(); });
  load(false);
})();
</script>
<?php $body = ob_get_clean();
render_page([
  'title'=>$title, 'desc'=>$desc, 'url'=>$url,
  'ld'=>['@context'=>'https://schema.org','@graph'=>[$bc, ['@type'=>'WebPage','name'=>$title,'url'=>$url,'description'=>$desc]]],
  'crumbs'=>'<a href="/">Довідник</a> › Карта', 'body'=>$body,
]);
