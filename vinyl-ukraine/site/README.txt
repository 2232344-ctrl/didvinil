Що завантажити в корінь сайту (замінити існуючі файли):
  index.php      — НОВЕ: головна з готовим списком карток для пошуковиків
  page.html      — НОВЕ ім'я головного файлу (це колишній index.html). Старий index.html ВИДАЛИТИ з хостингу,
                   інакше сервер віддає його напряму і /index.html не перенаправляється на /
  seo-lib.php, city.php, category.php, sitemap.php, robots.txt
  cache-lib.php, data.php, desc.php — кеш даних (VU 2.48: cache-lib.php обов'язковий, без нього сайт не працює)
  card.php, legal.php, consent.js — НОВІ (VU 2.27: сторінки карток /magazyn/..., /uhoda/, /konfidentsiinist/, cookie-банер)
  htaccess.txt -> перейменувати на .htaccess (замінити старий .htaccess)
Перевірка: https://vinil.in.ua/ — у «Перегляд коду сторінки» (Ctrl+U) мають бути назви магазинів;
  /index.html має перекидати на /; /vinil/kyiv/, /katalog/prohravachi/, /sitemap/ працюють як раніше.
  VU 2.27: https://vinil.in.ua/magazyn/didvinil-1/ , /uhoda/ , /konfidentsiinist/ мають відкриватись; /sitemap/ містить адреси /magazyn/.
  Google Analytics: у consent.js вписати GA_ID (G-XXXXXXXXXX), доки порожній — аналітики й банера немає.
  Володілець даних: у legal.php константа LEGAL_OWNER (поки порожня).

VU 2.42 (карта /karta/): додати нові файли karta.php і geo.php; htaccess.txt -> .htaccess (замінити). Папка .vinyl-cache має бути доступна для запису
  (там уже кеш data.csv): у ній створиться geo.json з координатами. Перевірка: відкрити /karta/ — точки з'являються поступово (до 3 адрес за запит).
  Якщо хостинг блокує вихідні запити до nominatim.openstreetmap.org, карта покаже лише вже збережені координати.
