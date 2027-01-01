<?php
/** VINYL UKRAINE — дані карток (data.csv із GitHub, кеш 10 хв). Логіка кешу: cache-lib.php. */
require __DIR__.'/cache-lib.php';
// Необов'язково: секрет для примусового оновлення (data.php?refresh=СЕКРЕТ). Порожньо = вимкнено.
$REFRESH_TOKEN = '';
vu_serve('csv', 'text/csv', $REFRESH_TOKEN);
