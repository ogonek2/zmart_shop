---
name: Site fixes pack
overview: "Пять правок: мобильная галерея товара, надёжная CDN-загрузка фото товаров, общий SEO-текст, цены в USD + курс в настройках с отображением в ₴, Excel-экспорт товаров."
todos:
  - id: gallery-mobile
    content: Fix .ppage__gallery.has-thumbs mobile CSS + stage/thumbs sizing
    status: completed
  - id: cdn-upload
    content: "Harden BunnyCDN product upload: timeouts, local fallback, size limits, notifications"
    status: completed
  - id: seo-text
    content: Generalize home/footer/about (and feed) copy beyond appliances
    status: completed
  - id: usd-settings
    content: settings table + Filament Site Settings (usd_uah_rate)
    status: completed
  - id: usd-migrate
    content: Migrate price/wholesale_price UAH→USD; admin labels USD
    status: completed
  - id: usd-frontend
    content: "PriceConverter: expose UAH everywhere on storefront/cart/feed"
    status: completed
  - id: excel-export
    content: Filament Excel export with selectable columns
    status: completed
isProject: false
---

# Пакет правок ZMART

## Решения (по вашим ответам)
- **Фото категорий (1A):** отдельное поле категории не делаем; чиним долгую/зависшую загрузку **фото товаров** на BunnyCDN (именно они светятся в чипах категорий).
- **Массовые цены (2A):** достаточно **курса USD→UAH в настройках** — смена курса пересчитывает все гривны на витрине; отдельный «% на все товары» не делаем.

---

## 1. Мобильная галерея товара
**Баг:** на desktop `.ppage__gallery.has-thumbs` задаёт `grid-template-columns: 64px 1fr`. В `@media (max-width: 768px)` переопределяется только `.ppage__gallery`, поэтому при 2+ фото **`.has-thumbs` побеждает** — слева узкая колонка 64px (пустое «главное»), справа крошечные превью.

**Правка в** [`resources/css/app.css`](resources/css/app.css) (и синхрон в public через Mix):
- в mobile-блоке явно: `.ppage__gallery.has-thumbs { grid-template-columns: 1fr; }`
- stage на всю ширину, `min-height` ~320–360px, главное фото крупнее
- thumbs — горизонтальная лента **под** фото (`order: 2`), размер превью ~72–80px

Файлы: [`resources/views/productPage.blade.php`](resources/views/productPage.blade.php) (разметка ок), CSS выше.

---

## 2. Медленная загрузка фото товаров (CDN)
Сейчас путь: Livewire temp → local `storage` → **синхронный** `uploadToBunnyCDN()` в [`app/Helpers/helpers.php`](app/Helpers/helpers.php) / Create|Edit product / ManageGallery.

План:
- Вынести общий helper (как у HeroSlide): таймауты cURL, явный лог ошибок, не глотать сбой молча
- В [`CreateProduct`](app/Filament/Resources/ProductResource/Pages/CreateProduct.php) / [`EditProduct`](app/Filament/Resources/ProductResource/Pages/EditProduct.php) / [`ManageGallery`](app/Filament/Resources/ProductResource/Pages/ManageGallery.php): при фейле CDN оставлять локальный `/storage/...` URL + Filament notification «CDN недоступен, сохранено локально», вместо бесконечного ожидания
- Ограничить вес/типы в FileUpload (как Hero: до ~4 МБ), чтобы Livewire не висел на огромных оригиналах
- Проверить `.env` ключи `BUNNY_*` при диагностике; код не должен зависеть от «вечного» cURL без timeout

---

## 3. Текст для Google / витрины
Сделать формулировки **общими по ассортименту** (не только побутова техніка):
- [`resources/views/home.blade.php`](resources/views/home.blade.php) — `<title>`, meta description, hero H1 при необходимости
- [`resources/views/includes/main/footer.blade.php`](resources/views/includes/main/footer.blade.php) — короткий about
- [`resources/views/information/about.blade.php`](resources/views/information/about.blade.php) — lead/описание
- при наличии — ProductFeed / другие жёстко прошитые «побутова техніка» строки

Пример направления: «інтернет-магазин товарів для дому, техніки, інструментів та господарських потреб».

---

## 4. Цены в USD + курс → ₴ на фронте

```mermaid
flowchart LR
  admin[Filament товар] -->|price USD| db[(products.price USD)]
  settings[Site Settings usd_uah_rate] --> helper[Price::uah]
  db --> helper
  helper -->|round UAH| blade[Blade / API JSON]
  helper --> vue[Vue карточки / корзина]
```

**Данные**
- Migration: таблица `settings` (`key`, `value`) или одна строка site settings; ключ `usd_uah_rate` (decimal)
- Migration: конвертация существующих `price` / `wholesale_price` из гривен в доллары: `usd = uah / rate` (стартовый rate задаётся в миграции/сидере, напр. из env `USD_UAH_RATE` или дефолт; админ сразу правит в настройках)
- В Filament Product: лейблы «ціна, USD», helper text про курс

**Сервис**
- `App\Support\Money` / `PriceConverter`: `toUah($usd)`, `rate()`, кэш rate
- Blade/Vue/API отдают **уже UAH** для витрины (проще корзине и checkout); в админке редактируются USD
- Точки: ProductCard/List/CatalogShop, productPage, Cart*, Wishlist*, Search, OrderController (хранить в заказе гривны как сейчас на чекауте), ProductFeed

**Админка**
- Filament Page «Налаштування сайту»: поле «Курс USD → UAH» (= сколько гривен за 1 USD). Смена курса = массовый пересчёт витрины без правок каждого товара.

**Корзина:** в localStorage цены уже в ₴ после add-to-cart; после деплоя пользователям может понадобиться пересобрать корзину — кратко учесть (пересчёт при открытии из актуальной цены товара, если есть id).

---

## 5. Excel-экспорт товаров
Уже есть `maatwebsite/excel`. Добавить в [`ProductResource`](app/Filament/Resources/ProductResource.php) / ListProducts:
- Action «Експорт Excel»
- Модалка с чекбоксами колонок: id, name, articule, price (USD), wholesale_price, discount, availability, url, category names, brand, …
- Export class → `.xlsx` download выбранных колонок (все товары или filtered/selected — default: текущий filtered query)

---

## Порядок внедрения
1. CSS галереи (быстрый win)
2. CDN timeout/fallback для product images
3. SEO-тексты
4. Settings + USD migration + converter + фронт/админ лейблы
5. Excel export

## Вне скоупа
- Отдельное фото категории
- Массовый % на все USD-цены (кроме смены курса)
- Не трогать locked `.zmart-shell` / `.zh-wrap`