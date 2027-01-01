<?php
/**
 * VINYL UKRAINE — головна сторінка з серверним рендером.
 * Бере page.html (дизайн і JS) і вставляє картки потрібної сторінки, щоб пошуковики бачили каталог без JavaScript.
 *   /         — рекомендовані та свіжі (3 дні)
 *   /?page=2  — перевірені
 *   /?page=3  — усі інші, зачинені в кінці
 * Після завантаження JS перемальовує той самий список у тому самому порядку (пошук і фільтри працюють по всій базі).
 */
require __DIR__.'/seo-lib.php';

$html = @file_get_contents(__DIR__.'/page.html');
if ($html === false) { http_response_code(500); exit('page.html not found'); }

$page = in_array($_GET['page'] ?? '', ['2','3'], true) ? (int)$_GET['page'] : 1;
try { $rows = load_csv(); } catch (Throwable $e) { $rows = []; }

if ($rows) {
  sort_rows($rows);
  $pages = [1=>[], 2=>[], 3=>[]]; $updated = 0;
  foreach ($rows as $r) { $pages[home_page($r)][] = $r; $updated = max($updated, $r['_ts']); }
  usort($pages[1], fn($a,$b)=>[!is_pin($a), $a['_key']] <=> [!is_pin($b), $b['_key']]);
  $list = $pages[$page]; $n = count($list);

  $cards = '';
  foreach ($list as $r) $cards .= card_html($r, 'h2', is_pin($r));

  $pager = '';
  foreach (HOME_PAGES as $p => $label)
    $pager .= '<a href="'.($p === 1 ? '/' : '/?page='.$p).'"'.($p === $page ? ' class="on" aria-current="page"' : '').'>'.$p.' · '.h($label).' <small>'.count($pages[$p]).'</small></a>';

  $url = SITE.($page === 1 ? '/' : '/?page='.$page);
  $ld = ['@context'=>'https://schema.org','@graph'=>[
    ['@type'=>'WebSite','@id'=>SITE.'/#website','url'=>SITE.'/','name'=>'VINYL UKRAINE','inLanguage'=>'uk',
     'description'=>'Довідник магазинів вінілових платівок, програвачів, hi-fi техніки та майстрів в Україні.'],
    ['@type'=>'CollectionPage','@id'=>$url.'#page','url'=>$url,'name'=>'VINYL UKRAINE — довідник вінілової спільноти',
     'isPartOf'=>['@id'=>SITE.'/#website'],'inLanguage'=>'uk','dateModified'=>$updated ? date('Y-m-d', $updated) : null,
     'mainEntity'=>ld_list($list)],
  ]];

  $repl = [
    '<div class="grid" id="grid"></div>' => '<div class="grid" id="grid">'.$cards.'</div>',
    '<span id="totalCount">0 записів</span>' => '<span id="totalCount">'.count($rows).' '.plural(count($rows), 'запис', 'записи', 'записів').'</span>',
    'id="resultsCount" aria-live="polite"></div>' => 'id="resultsCount" aria-live="polite">'.h(HOME_PAGES[$page]).': '.$n.'</div>',
    'id="pager" aria-label="Сторінки довідника"></nav>' => 'id="pager" aria-label="Сторінки довідника">'.$pager.'</nav>',
    '</head>' => '<script type="application/ld+json">'.json_ld($ld)."</script>\n</head>",
  ];
  if ($page > 1) {
    $repl['<link rel="canonical" href="https://vinil.in.ua/">'] = '<link rel="canonical" href="'.h($url).'">';
    $repl['<meta property="og:url" content="https://vinil.in.ua/">'] = '<meta property="og:url" content="'.h($url).'">';
    $repl['<title>'] = '<title>'.h(HOME_PAGES[$page]).' — ';
  }
  $html = strtr($html, $repl);
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: public, max-age=300');
echo $html;
