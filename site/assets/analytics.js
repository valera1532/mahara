(() => {
  'use strict';

  const counter = document.currentScript?.dataset.yandex || '';
  const productPage = /^\/product-[a-z0-9][a-z0-9-]{0,79}\.html$/.test(location.pathname);
  if (!/^[1-9]\d{0,14}$/.test(counter) ||
      (!productPage && !['/', '/index.php', '/index.html', '/catalog.html'].includes(location.pathname))) return;

  const id = Number(counter);
  const storageKey = 'mahara.analytics.v1.' + counter;
  const denialCookie = 'mahara_analytics_off_' + counter;
  const publicPage = new URL(location.origin + (['/index.php', '/index.html'].includes(location.pathname) ? '/' : location.pathname));
  const query = new URLSearchParams(location.search);
  for (const name of ['utm_source', 'utm_medium', 'utm_campaign']) {
    const values = query.getAll(name);
    if (values.length === 1 && /^[A-Za-z0-9_-]{1,64}$/.test(values[0])) publicPage.searchParams.set(name, values[0]);
  }
  const publicUrl = publicPage.href;
  const goals = new Set(['view_item', 'add_to_cart', 'begin_checkout']);
  const settings = document.querySelector('[data-analytics-settings]');
  let beacon = null;
  let choice = null;
  let openedFromSettings = false;

  function savedChoice() {
    try {
      if (document.cookie.split(';').some(cookie => cookie.trim() === denialCookie + '=1')) return 'denied';
      const value = localStorage.getItem(storageKey);
      return value === 'granted' || value === 'denied' ? value : null;
    } catch { return null; }
  }

  function sendGoal(name) {
    if (choice === 'granted' && beacon && goals.has(name) && savedChoice() === 'granted') {
      try { window.ym?.(id, 'reachGoal', name); } catch { /* The cart also works when tracking is blocked. */ }
    }
  }
  window.maharaAnalyticsEvent = sendGoal;

  function start() {
    if (beacon) return;
    const referrer = document.referrer;
    let source = '';
    if (referrer) {
      try {
        const parsed = new URL(referrer);
        source = /^https?:$/.test(parsed.protocol) ? parsed.origin + '/' : location.origin + '/';
      } catch { source = location.origin + '/'; }
    }
    // Use the provider's asynchronous queue so goals follow the first public page view.
    window.ym = window.ym || function () { (window.ym.a ||= []).push(arguments); };
    window.ym.l = Date.now();
    beacon = document.createElement('script');
    beacon.async = true;
    beacon.referrerPolicy = 'no-referrer';
    beacon.src = 'https://mc.yandex.ru/metrika/tag.js';
    for (const form of document.forms) form.classList.add('ym-disable-submit');
    for (const field of document.querySelectorAll('input, textarea')) field.classList.add('ym-disable-keys');
    window.ym(id, 'init', {
      defer: true, clickmap: false, trackLinks: false, accurateTrackBounce: false,
      trackHash: false, webvisor: false, ecommerce: false, sendTitle: false, disableYtm: true,
      url: publicUrl, referrer: source
    });
    window.ym(id, 'hit', publicUrl, { referer: source });
    if (productPage) sendGoal('view_item');
    document.head.append(beacon);
  }

  function stop() {
    if (!beacon) return;
    if (Array.isArray(window.ym?.a)) window.ym.a.length = 0;
    window.ym?.(id, 'destruct');
    beacon.remove();
    beacon = null;
    try {
      for (const cookie of document.cookie.split(';')) {
        const name = cookie.trim().split('=')[0];
        if (!/^_ym(?:_|\d)[a-zA-Z0-9_]*$/.test(name)) continue;
        document.cookie = name + '=; Max-Age=0; Path=/';
        document.cookie = name + '=; Max-Age=0; Path=/; Domain=' + location.hostname;
      }
    } catch { /* Cookies may be disabled in this context. */ }
    // Unload the third-party code, even if its download was still in progress.
    if (savedChoice() !== 'granted') location.reload();
  }

  const banner = document.createElement('section');
  banner.className = 'analytics-consent';
  banner.dataset.analyticsConsent = '';
  banner.setAttribute('aria-labelledby', 'analytics-title');
  banner.innerHTML = '<h2 id="analytics-title">Статистика сайта</h2>' +
    '<p><span data-analytics-state></span>Разрешить Яндекс Метрике учитывать посещения и действия с товарами? Выбор можно изменить внизу страницы. <a href="/privacy.html">Политика обработки данных</a></p>' +
    '<div class="analytics-consent__actions"><button type="button" data-analytics-choice="granted">Разрешить</button>' +
    '<button type="button" data-analytics-choice="denied">Отказаться</button></div>';
  document.body.append(banner);

  function showSettings(focus) {
    openedFromSettings = focus;
    const state = banner.querySelector('[data-analytics-state]');
    state.textContent = choice === 'granted' ? 'Сейчас статистика включена. ' : (choice === 'denied' ? 'Сейчас статистика выключена. ' : '');
    banner.hidden = false;
    if (focus) banner.querySelector('button').focus();
  }

  function sync() {
    choice = savedChoice();
    banner.hidden = choice !== null;
    if (choice === 'granted') start();
    else stop();
  }

  banner.addEventListener('click', event => {
    const next = event.target.closest('[data-analytics-choice]')?.dataset.analyticsChoice;
    if (next !== 'granted' && next !== 'denied') return;
    try {
      localStorage.setItem(storageKey, next);
      if (next === 'granted') document.cookie = denialCookie + '=; Max-Age=0; Path=/; SameSite=Lax';
    } catch {
      // Expired or full storage must not reactivate a previous grant.
      try { document.cookie = denialCookie + '=1; Max-Age=31536000; Path=/; SameSite=Lax'; } catch {}
      try { localStorage.removeItem(storageKey); } catch {}
      choice = 'denied';
      stop();
      banner.hidden = true;
      return;
    }
    if (location.hash === '#analytics-settings') {
      history.replaceState(history.state, '', location.pathname + location.search);
    }
    sync();
    if (openedFromSettings) settings?.focus({ preventScroll: true });
    openedFromSettings = false;
  });
  settings?.addEventListener('click', event => {
    event.preventDefault();
    showSettings(true);
  });
  window.addEventListener('storage', event => {
    if (event.key === storageKey || event.key === null) sync();
  });
  window.addEventListener('focus', () => { if (savedChoice() !== choice) sync(); });
  window.addEventListener('pageshow', event => { if (event.persisted) sync(); });
  window.addEventListener('hashchange', () => {
    if (location.hash === '#analytics-settings') showSettings(true);
  });
  sync();
  if (location.hash === '#analytics-settings') showSettings(true);
})();
