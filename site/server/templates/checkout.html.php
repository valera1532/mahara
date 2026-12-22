<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="theme-color" content="#050505" />
  <meta name="robots" content="noindex, nofollow" />
  <meta name="referrer" content="same-origin" />
  <title>Оформление заказа — MAHARA</title>
  <link rel="icon" href="/assets/icons/favicon.svg?v=20261019-1" type="image/svg+xml" />
  <link rel="stylesheet" href="/styles.css?v=20261221-1" />
  <link rel="stylesheet" href="/checkout.css?v=20261221-4" />
  <script defer src="/checkout.js?v=20261221-4"></script>
</head>
<body class="page-checkout">
  <a class="skip-link" href="#main-content">Перейти к оформлению</a>
  <header class="checkout-header">
    <div class="checkout-container checkout-header__inner">
      <a class="brand" href="/" aria-label="MAHARA — главная">
      <img class="brand__logo" src="/assets/icons/mahara-logo-horizontal.svg" alt="MAHARA — Made in Russia" width="190" height="60" />
    </a>
      <a class="checkout-back" href="/catalog.html"><span aria-hidden="true">←</span> В каталог</a>
    </div>
  </header>

  <main class="checkout-container checkout-main" id="main-content" tabindex="-1">
    <div class="checkout-intro">
      <p class="eyebrow">MAHARA / Заказ</p>
      <h1>Ваш новый <em>образ</em></h1>
    </div>

    <noscript><p class="checkout-notice">Для оформления заказа включите JavaScript в настройках браузера.</p></noscript>
    <div class="checkout-loading" data-loading role="status">Получаем ваш заказ…</div>
    <div class="checkout-error" data-error role="alert" hidden></div>
    <button class="checkout-button checkout-button--secondary" type="button" data-retry hidden>Попробовать снова</button>

    <section class="checkout-empty" data-empty aria-labelledby="empty-title" hidden>
      <span class="checkout-empty__symbol" aria-hidden="true">↗</span>
      <h2 id="empty-title">Выберите свою вещь</h2>
      <p>В корзине пока нет товаров.</p>
      <a class="checkout-button" href="/catalog.html">Перейти в каталог <span aria-hidden="true">→</span></a>
    </section>

    <div class="checkout-layout" data-checkout hidden>
      <form class="checkout-form" data-checkout-form>
        <fieldset class="checkout-section">
          <legend><span>01</span> Контакты</legend>
          <div class="checkout-fields">
            <label class="checkout-field" for="customer-first-name">Имя
              <input id="customer-first-name" name="firstName" autocomplete="given-name" maxlength="70" required placeholder="Имя получателя" />
            </label>
            <label class="checkout-field" for="customer-last-name">Фамилия
              <input id="customer-last-name" name="lastName" autocomplete="family-name" maxlength="70" required placeholder="Фамилия получателя" />
            </label>
            <label class="checkout-field" for="customer-phone">Телефон
              <input id="customer-phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" maxlength="24" required placeholder="+7 (999) 123-45-67" aria-describedby="phone-help" />
              <small id="phone-help">Для связи по заказу и доставки</small>
            </label>
            <label class="checkout-field" for="customer-email">Электронная почта
              <input id="customer-email" name="email" type="email" autocomplete="email" maxlength="64" required placeholder="you@example.ru" />
            </label>
            <label class="checkout-field checkout-field--wide" for="customer-contact-method">Предпочитаемый способ связи (необязательно)
              <select id="customer-contact-method" name="contactMethod" aria-describedby="contact-method-help">
                <button type="button"><selectedcontent></selectedcontent></button>
                <option value="">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 11.5c0 4.5-3.8 8-8.5 8a9 9 0 0 1-3.7-.8L3 20.5l1.5-5a7.6 7.6 0 0 1-1-4c0-4.5 3.8-8 8.5-8s8.5 3.5 8.5 8Z"/><path d="M8 11.5h.1m3.9 0h.1m3.9 0h.1" stroke-width="2.4"/></svg>
                  Любой способ
                </option>
                <option value="telegram">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 10.6 20.1 4c.7-.3 1.2.1 1 1l-3 14.3c-.1.7-.7.9-1.3.5L9 14l-6-2c-.9-.3-.9-1.1 0-1.4Z"/><path d="m9 14 7-5.3M9 14l.9 4.4 2.4-2"/></svg>
                  Telegram
                </option>
                <option value="whatsapp">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 12a8.8 8.8 0 0 1-13 7.7L3 21l1.3-4.7A8.8 8.8 0 1 1 20.8 12Z"/><path fill="currentColor" stroke="none" d="M9.3 7.4c-.5-.1-.9.1-1.3.6-2.2 2.9 3.4 9.2 7.1 8.3 1-.2 1.8-1.2 1.6-2.1-.1-.3-2.2-1.4-2.5-1.3-.4.1-.9 1.2-1.2 1.1a7 7 0 0 1-3-2.7c-.2-.3.8-1 .7-1.5l-.9-2.1c-.1-.2-.3-.3-.5-.3Z"/></svg>
                  WhatsApp
                </option>
                <option value="max">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.3 12.2a8.8 8.8 0 1 1 8.8 8.6c-1.9 0-3.2-.5-4.4-1.3-1.3.9-3.1 1.4-4.5 1.3 1.2-3.2.1-5.6.1-8.6Z"/><path d="M8.2 12.2a4 4 0 1 1 4 3.9c-1.2 0-2.2-.6-2.7-1.1l-1.3.5v-3.3Z"/></svg>
                  MAX
                </option>
                <option value="phone">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.2 3.8 8 3.4c.8-.1 1.1.3 1.4 1l1.4 3.7c.2.6.1 1-.4 1.5l-1.6 1.5a15.5 15.5 0 0 0 4.3 4.3l1.6-1.6c.4-.5.9-.6 1.5-.4l3.5 1.4c.7.3 1.1.7 1 1.4l-.4 2.7c-.2 1.2-1.2 2-2.5 1.9A17.2 17.2 0 0 1 3.3 6.3c-.1-1.3.7-2.3 1.9-2.5Z"/></svg>
                  Телефон
                </option>
                <option value="email">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2.8" y="5" width="18.4" height="14" rx="2.5"/><path d="m4 7 7 5.4a1.7 1.7 0 0 0 2 0L20 7"/></svg>
                  Email
                </option>
              </select>
              <small id="contact-method-help">Можно оставить без выбора — свяжемся по телефону или электронной почте.</small>
            </label>
            <label class="checkout-field checkout-field--wide" for="customer-contact-value" data-contact-field hidden>
              <span data-contact-label>Контакт для связи</span>
              <input id="customer-contact-value" name="contactValue" maxlength="254" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="contact-value-help" disabled />
              <small id="contact-value-help"></small>
            </label>
          </div>
        </fieldset>

        <fieldset class="checkout-section">
          <legend><span>02</span> Доставка СДЭК</legend>
          <p class="checkout-section__note" data-delivery-note>Укажите удобный пункт выдачи СДЭК.</p>
          <div class="checkout-fields">
            <div class="checkout-field checkout-field--wide checkout-city" data-city-field>
              <label for="delivery-city">Город или населённый пункт</label>
              <input id="delivery-city" name="city" autocomplete="off" maxlength="100" required placeholder="Начните вводить название" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="shipping-city-list" aria-describedby="city-help shipping-status" />
              <div class="checkout-city-suggestions" id="shipping-city-list" role="listbox" aria-label="Населённые пункты доставки" tabindex="-1" data-city-suggestions hidden></div>
              <small id="city-help">Введите название города, посёлка или станицы и выберите подсказку.</small>
            </div>
            <div class="checkout-shipping-picker checkout-field--wide" data-shipping-picker hidden>
              <div class="checkout-field checkout-point" data-point-options hidden>
                <span id="shipping-point-label">Пункт выдачи СДЭК</span>
                <input id="shipping-point" type="hidden" disabled />
                <button class="checkout-point-trigger" type="button" data-point-trigger aria-labelledby="shipping-point-label shipping-point-value" aria-haspopup="dialog" aria-expanded="false" aria-controls="shipping-point-panel" disabled>
                  <span class="checkout-point-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M19 10c0 5-7 10-7 10S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                  <span class="checkout-point-copy" data-shipping-address><span id="shipping-point-value" data-point-value>Выберите пункт выдачи</span><small data-point-detail>Найдите удобный адрес</small></span>
                  <svg class="checkout-point-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5"/></svg>
                </button>
                <div class="checkout-point-panel" id="shipping-point-panel" role="dialog" aria-label="Выбор пункта выдачи СДЭК" data-point-panel hidden>
                  <div class="checkout-point-search">
                    <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5"/><path d="m13 13 4 4"/></svg>
                    <label class="sr-only" for="shipping-point-search">Поиск пункта по адресу или коду</label>
                    <input id="shipping-point-search" type="search" autocomplete="off" maxlength="200" placeholder="Улица, адрес или код пункта" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="shipping-point-list" aria-describedby="shipping-point-count" />
                  </div>
                  <p class="checkout-point-count" id="shipping-point-count" data-point-count role="status" aria-live="polite"></p>
                  <div class="checkout-point-list" id="shipping-point-list" role="listbox" aria-label="Пункты выдачи" tabindex="-1" data-point-list></div>
                  <p class="checkout-point-empty" data-point-empty hidden>Пункт не найден. Попробуйте другую улицу или код.</p>
                </div>
              </div>
            </div>
            <label class="checkout-field checkout-field--wide" for="delivery-point" data-manual-point>Код пункта выдачи СДЭК
              <input id="delivery-point" name="point" maxlength="30" required placeholder="Например, MSK1" aria-describedby="point-help" />
              <small id="point-help">Код указан в карточке пункта на <a href="https://www.cdek.ru/ru/offices/" target="_blank" rel="noopener noreferrer">карте СДЭК <span aria-hidden="true">↗</span></a></small>
            </label>
            <label class="checkout-field checkout-field--wide" for="delivery-address" data-manual-address>Адрес пункта выдачи
              <input id="delivery-address" name="address" autocomplete="street-address" maxlength="300" required placeholder="Улица, дом" />
            </label>
          </div>
          <p class="checkout-shipping-status" id="shipping-status" data-shipping-status role="status" aria-live="polite" aria-atomic="true" hidden></p>
          <button class="checkout-shipping-retry" type="button" data-shipping-retry hidden>Повторить</button>
        </fieldset>

        <fieldset class="checkout-section checkout-section--payment">
          <legend><span>03</span> Оплата</legend>
          <div class="checkout-payment-method">
            <span class="checkout-sbp" aria-hidden="true">↗</span>
            <div><strong>Система быстрых платежей</strong><p>В приложении банка или по QR‑коду</p></div>
            <span class="checkout-method-check" aria-hidden="true">✓</span>
          </div>
          <p class="checkout-notice" data-availability hidden></p>
          <div class="checkout-agreement">
            <label class="checkout-consent" for="accepted-terms">
              <input id="accepted-terms" name="acceptedTerms" type="checkbox" required disabled />
              <span data-consent-copy>Условия оформления заказа временно недоступны.</span>
            </label>
            <p data-privacy-copy><a href="/privacy.html" target="_blank" rel="noopener noreferrer">Политика обработки персональных данных</a></p>
          </div>
          <button class="checkout-button checkout-pay" type="submit" data-submit disabled><span data-submit-label>Оплатить через СБП</span><span aria-hidden="true">→</span></button>
        </fieldset>
      </form>

      <aside class="checkout-summary" aria-labelledby="summary-title">
        <div class="checkout-summary__heading"><h2 id="summary-title">Ваш заказ</h2><a href="/catalog.html">Изменить <span aria-hidden="true">↗</span></a></div>
        <ul class="checkout-items" data-items></ul>
        <dl class="checkout-totals">
          <div><dt>Товары</dt><dd data-subtotal>—</dd></div>
          <div><dt data-delivery-label style="overflow-wrap: anywhere;">Доставка</dt><dd data-delivery-amount style="white-space: normal;">—</dd></div>
          <div class="checkout-totals__total" aria-live="polite" aria-atomic="true"><dt data-total-label>Итого к оплате</dt><dd data-total>—</dd></div>
        </dl>
        <p class="checkout-shipping-period" data-shipping-period hidden></p>
        <p class="checkout-summary__note" data-shipping-disclaimer hidden>Предварительный расчёт. СДЭК уточнит итоговую стоимость при приёмке отправления.</p>
        <p class="checkout-summary__note" data-summary-note>Стоимость и наличие проверяются перед оплатой.</p>
      </aside>
    </div>

    <section class="checkout-order" data-order hidden aria-labelledby="order-title">
      <div class="checkout-order__symbol" data-order-symbol aria-hidden="true">↗</div>
      <p class="eyebrow" data-order-number>Ваш заказ</p>
      <h2 id="order-title" data-order-title>Заказ создан</h2>
      <p class="checkout-order__status" data-order-status role="status" aria-live="polite" aria-atomic="true"></p>
      <strong class="checkout-order__amount" data-order-amount></strong>
      <p class="checkout-payment-note" data-order-breakdown hidden></p>
      <div class="checkout-qr" data-qr-wrap hidden><img data-qr alt="QR-код для оплаты заказа через СБП" width="240" height="240" /><p>Откройте приложение банка и отсканируйте QR-код.</p></div>
      <a class="checkout-button" data-payment-link hidden>Оплатить в приложении банка <span aria-hidden="true">↗</span></a>
      <p class="checkout-order__expiry" data-expiry hidden></p>
      <div class="checkout-order__actions"><button class="checkout-button checkout-button--secondary" type="button" data-check-status>Проверить оплату</button><a class="checkout-back" href="/catalog.html">Вернуться в каталог <span aria-hidden="true">→</span></a></div>
      <p class="checkout-order__hint" data-order-hint>Подтверждение оплаты появится здесь автоматически.</p>
    </section>
    <details class="checkout-recovery" data-recovery hidden>
      <summary>Найти оформленный заказ</summary>
      <p>Укажите номер заказа и почту, которую использовали при оформлении. Пришлём одноразовую ссылку для доступа.</p>
      <form data-recovery-form>
        <div class="checkout-fields">
          <label class="checkout-field" for="recovery-number">Номер заказа<input id="recovery-number" name="number" maxlength="100" required autocomplete="off" placeholder="MH-…" /></label>
          <label class="checkout-field" for="recovery-email">Электронная почта<input id="recovery-email" name="email" type="email" maxlength="254" required autocomplete="email" placeholder="you@example.ru" /></label>
        </div>
        <button class="checkout-button checkout-button--secondary" type="submit">Получить ссылку на заказ</button>
        <p data-recovery-message role="status" aria-live="polite"></p>
      </form>
    </details>
  </main>
  <footer class="checkout-container checkout-footer"><span>© 2026 MAHARA</span><nav aria-label="Информация магазина"><a href="/delivery.html">Доставка и оплата</a><a href="/returns.html">Возврат</a><a href="/terms.html">Условия заказа</a><a href="/privacy.html">Персональные данные</a><a href="/contacts.html">Контакты</a></nav></footer>
</body>
</html>
