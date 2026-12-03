Що завантажити в корінь сайту (замінити існуючі файли):
  index.php      — НОВЕ: головна з готовим списком карток для пошуковиків
  page.html      — НОВЕ ім'я головного файлу (це колишній index.html). Старий index.html ВИДАЛИТИ з хостингу,
                   інакше сервер віддає його напряму і /index.html не перенаправляється на /
  seo-lib.php, city.php, category.php, sitemap.php, robots.txt
  card.php, legal.php, consent.js — НОВІ (VU 2.27: сторінки карток /magazyn/..., /uhoda/, /konfidentsiinist/, cookie-банер)
  htaccess.txt -> перейменувати на .htaccess (замінити старий .htaccess)
Перевірка: https://vinil.in.ua/ — у «Перегляд коду сторінки» (Ctrl+U) мають бути назви магазинів;
  /index.html має перекидати на /; /vinil/kyiv/, /katalog/prohravachi/, /sitemap/ працюють як раніше.
  VU 2.27: https://vinil.in.ua/magazyn/didvinil-1/ , /uhoda/ , /konfidentsiinist/ мають відкриватись; /sitemap/ містить адреси /magazyn/.
  Google Analytics: у consent.js вписати GA_ID (G-XXXXXXXXXX), доки порожній — аналітики й банера немає.
  Володілець даних: у legal.php константа LEGAL_OWNER (поки порожня).
