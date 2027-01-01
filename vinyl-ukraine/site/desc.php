<?php
/** VINYL UKRAINE — описи карток (descriptions.json із GitHub, кеш 10 хв). Логіка кешу: cache-lib.php.
 *  desc.php?short=1 віддає лише короткі описи: головній сторінці розширені не потрібні. */
require __DIR__.'/cache-lib.php';
$REFRESH_TOKEN = '';
$short = function($body){
  $out = [];
  foreach ((array)json_decode($body, true) as $n => $d) if (!empty($d['s'])) $out[$n] = ['s'=>$d['s']];
  return json_encode((object)$out, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
};
vu_serve('desc', 'application/json', $REFRESH_TOKEN, isset($_GET['short']) ? $short : null);
