<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="theme-color" content="#080809" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Склад — MAHARA</title>
  <link rel="icon" href="/assets/icons/favicon.svg?v=20261019-1" type="image/svg+xml" />
  <link rel="stylesheet" href="/styles.css?v=20261221-1" />
  <link rel="stylesheet" href="/inventory.css?v=20261011-2" />
  <link rel="stylesheet" href="/management.css?v=20261015-2" />
  <script defer src="/inventory.js?v=20261015-2"></script>
</head>
<body class="page-inventory">
  <a class="skip-link" href="#main-content">Перейти к содержимому</a>
  <header class="management-header inventory-header">
    <div class="management-header__inner">
      <a class="brand" href="/admin.html" aria-label="MAHARA — управление">
      <img class="brand__logo" src="/assets/icons/mahara-logo-horizontal.svg" alt="MAHARA — Made in Russia" width="190" height="60" />
    </a>
      <span class="management-header__label">Управление</span>
      <nav class="management-nav" aria-label="Разделы управления">
        <a href="/admin.html">Контент и товары</a>
        <a href="/inventory.html" aria-current="page">Склад</a>
        <a href="/orders.html">Заказы</a>
        <a href="/operations.html">Операции</a>
        <a href="/catalog.html">Витрина <span aria-hidden="true">↗</span></a>
      </nav>
      <div class="management-header__actions">
        <button class="management-logout js-only" type="button" data-logout>Выйти</button>
      </div>
    </div>
  </header>

  <main class="inventory-main inventory-container" id="main-content" tabindex="-1">
    <section class="inventory-intro" aria-labelledby="inventory-title">
      <div>
        <p class="eyebrow">Управление / Склад</p>
        <h1 id="inventory-title">Учет <em>товара</em></h1>
        <p class="inventory-intro__description">Остатки по размерам, поступления и списания.</p>
      </div>
      <a class="inventory-btn inventory-btn--primary" href="/admin.html?newProduct=1">
        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4v12M4 10h12" /></svg>
        Добавить товар
      </a>
    </section>

    <noscript><p class="inventory-message">Для учета товара включите JavaScript в настройках браузера.</p></noscript>

    <div class="inventory-loading" data-inventory-loading role="status" aria-live="polite">
      <span class="inventory-spinner" aria-hidden="true"></span>
      <div><strong>Загружаем склад</strong><p>Получаем актуальные остатки…</p></div>
    </div>

    <div class="inventory-error" data-inventory-error role="alert" hidden></div>
    <button class="inventory-btn inventory-btn--secondary inventory-reload" type="button" data-reload hidden>Попробовать снова</button>

    <div data-inventory-content hidden>
      <section class="inventory-stats" aria-label="Состояние склада">
        <button class="inventory-stat" type="button" data-status-filter="all" aria-pressed="true">
          <span class="inventory-stat__label">Товаров</span>
          <strong class="inventory-stat__value" data-stat="products">—</strong>
          <span class="inventory-stat__detail">Все товары <span aria-hidden="true">↗</span></span>
        </button>
        <div class="inventory-stat inventory-stat--units">
          <span class="inventory-stat__label">Единиц на складе</span>
          <strong class="inventory-stat__value" data-stat="units">—</strong>
          <span class="inventory-stat__detail">По всем размерам</span>
        </div>
        <button class="inventory-stat inventory-stat--danger" type="button" data-status-filter="out" aria-pressed="false">
          <span class="inventory-stat__label"><i aria-hidden="true"></i> Нет в наличии</span>
          <strong class="inventory-stat__value" data-stat="out">—</strong>
          <span class="inventory-stat__detail">Нулевой остаток <span aria-hidden="true">↗</span></span>
        </button>
        <button class="inventory-stat inventory-stat--muted" type="button" data-status-filter="untracked" aria-pressed="false">
          <span class="inventory-stat__label"><i aria-hidden="true"></i> Без учета</span>
          <strong class="inventory-stat__value" data-stat="untracked">—</strong>
          <span class="inventory-stat__detail">Укажите остатки <span aria-hidden="true">↗</span></span>
        </button>
      </section>

      <section class="inventory-stock" aria-labelledby="stock-title">
        <div class="inventory-section-heading">
          <div><p class="inventory-kicker">Обзор склада</p><h2 id="stock-title">Товары и остатки</h2></div>
          <div class="inventory-toolbar">
            <button class="inventory-btn inventory-btn--secondary" type="button" data-clear-filters>Сбросить</button>
            <button class="inventory-btn inventory-btn--secondary" type="button" data-refresh>
              <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M16.5 8a6.7 6.7 0 1 0 .1 3.5M16.5 3.5V8H12" /></svg>
              Обновить
            </button>
            <button class="inventory-btn inventory-btn--secondary" type="button" data-export>
              <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 3v9m-3-3 3 3 3-3M4 13v3h12v-3" /></svg>
              Экспорт CSV
            </button>
          </div>
        </div>

        <div class="inventory-filters" role="search" aria-label="Поиск и фильтры товаров">
          <div class="inventory-search">
            <label class="sr-only" for="inventory-search">Название или артикул товара</label>
            <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" /><path d="m13 13 4 4" /></svg>
            <input id="inventory-search" type="search" data-search placeholder="Поиск по названию или артикулу" autocomplete="off" />
          </div>
          <div class="inventory-filter">
            <label for="inventory-category">Категория</label>
            <select id="inventory-category" data-category>
              <option value="all">Все категории</option>
              <option value="hoodie">Худи</option>
              <option value="tee">Футболки</option>
            </select>
          </div>
          <div class="inventory-filter">
            <label for="inventory-status">Остаток</label>
            <select id="inventory-status" data-status>
              <option value="all">Все статусы</option>
              <option value="in_stock">В наличии</option>
              <option value="out">Нет в наличии</option>
              <option value="untracked">Без учета</option>
              <option value="archived">В архиве</option>
            </select>
          </div>
        </div>
        <p class="inventory-stock__hint">Остатки учитываются отдельно для каждого размера.</p>

        <div class="inventory-products" data-product-list></div>
        <div class="inventory-empty" data-empty hidden>
          <span class="inventory-empty__icon" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M5 10.5 16 5l11 5.5v12L16 28 5 22.5zM5 10.5 16 16l11-5.5M16 16v12M10.5 7.8l11 5.5" /></svg></span>
          <h3>Товары не найдены</h3>
          <p>Попробуйте изменить запрос или сбросить фильтры.</p>
        </div>
      </section>

      <p class="inventory-history-link"><a class="inventory-btn inventory-btn--secondary" href="/operations.html">Приходы, списания и заказы →</a></p>
    </div>
  </main>

  <footer class="inventory-footer inventory-container"><span>© 2026 MAHARA</span><span>Управление товаром</span></footer>

  <dialog class="inventory-dialog" data-movement-dialog aria-labelledby="movement-title">
    <form data-movement-form>
      <div class="inventory-dialog__header">
        <p class="inventory-kicker">Операция по складу</p>
        <button class="inventory-dialog__close" type="button" data-close-dialog aria-label="Закрыть окно"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" /></svg></button>
        <h2 id="movement-title" data-movement-title>Изменить остаток</h2>
        <p class="inventory-dialog__product" data-movement-product></p>
      </div>
      <div class="inventory-dialog__body">
        <p class="inventory-dialog__current" data-movement-current></p>
        <div class="inventory-field">
          <label for="movement-type">Тип операции</label>
          <select id="movement-type" name="type" required>
            <option value="receipt">Поступление</option>
            <option value="writeoff">Списание</option>
            <option value="set">Инвентаризация — фактический остаток</option>
          </select>
        </div>
        <div class="inventory-field">
          <label for="movement-quantity">Количество, шт.</label>
          <input id="movement-quantity" name="quantity" type="number" inputmode="numeric" min="1" max="1000000" step="1" required />
        </div>
        <div class="inventory-field">
          <label for="movement-note">Причина / комментарий</label>
          <input id="movement-note" name="note" type="text" maxlength="300" placeholder="Например, поставка или причина списания" />
          <p class="inventory-field__hint">Для списания и пересчёта укажите причину.</p>
        </div>
        <p class="inventory-form-error" data-movement-error role="alert"></p>
      </div>
      <div class="inventory-dialog__footer">
        <button class="inventory-btn inventory-btn--secondary" type="button" data-close-dialog>Отмена</button>
        <button class="inventory-btn inventory-btn--primary" type="submit" data-movement-submit>Сохранить</button>
      </div>
    </form>
  </dialog>

  <dialog class="inventory-dialog" data-delete-dialog aria-labelledby="delete-title">
    <form data-delete-form>
      <div class="inventory-dialog__header">
        <p class="inventory-kicker">Товар на витрине</p>
        <button class="inventory-dialog__close" type="button" data-close-dialog aria-label="Закрыть окно"><svg viewBox="0 0 20 20" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" /></svg></button>
        <h2 id="delete-title">Убрать товар с витрины?</h2>
        <p class="inventory-dialog__product" data-delete-product></p>
      </div>
      <div class="inventory-dialog__body">
        <p class="inventory-dialog__description">Товар исчезнет из каталога. Учтённые остатки и история операций останутся в архиве склада.</p>
        <p class="inventory-form-error" data-delete-error role="alert"></p>
      </div>
      <div class="inventory-dialog__footer">
        <button class="inventory-btn inventory-btn--secondary" type="button" data-close-dialog>Отмена</button>
        <button class="inventory-btn inventory-btn--primary" type="submit" data-delete-submit>Убрать с витрины</button>
      </div>
    </form>
  </dialog>

  <div class="inventory-toast" data-toast role="status" aria-live="polite" aria-atomic="true"></div>
</body>
</html>
