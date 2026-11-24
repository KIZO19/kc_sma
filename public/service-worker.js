var STATIC_CACHE = 'kc-sma-static-v9';
var CDN_CACHE = 'kc-sma-cdn-v5';
var CDN_HOSTS = [
  'cdn.jsdelivr.net',
  'cdn.datatables.net',
  'code.jquery.com',
  'cdnjs.cloudflare.com',
  'unpkg.com',
  'api.qrserver.com'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    Promise.all([
      self.skipWaiting(),
      cacheApplicationShell()
    ])
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.map(function (key) {
        if (
          key.indexOf('kc-sma-static-') === 0 && key !== STATIC_CACHE
          || key.indexOf('kc-sma-cdn-') === 0 && key !== CDN_CACHE
        ) {
          return caches.delete(key);
        }
      }));
    }).then(function () {
      return self.clients.claim();
    })
  );
});

function cacheApplicationShell() {
  var assetRoot = new URL('assets/', self.location.href);
  var assets = [
    'adminlte.min.css',
    'adminlte.min.js',
    'app-datagrid.css',
    'app-datagrid.js',
    'live-notifications.js',
    'pwa-install.js',
    'floating-buttons.js',
    'ai-chat.css',
    'ai-chat.js',
    'responsive.css',
    'theme.css',
    '../manifest.php',
    'favicon.svg',
    'icons/kc-sma-192.png',
    'icons/kc-sma-512.png',
    'icons/kc-sma-maskable-512.png'
  ];

  return caches.open(STATIC_CACHE).then(function (cache) {
    return Promise.all(assets.map(function (asset) {
      var url = new URL(asset, assetRoot);
      return fetch(url).then(function (response) {
        if (!response.ok) {
          throw new Error('Unable to precache ' + url.pathname);
        }
        return cache.put(url, response);
      });
    }));
  });
}

function isApplicationStaticAsset(url) {
  return url.origin === self.location.origin
    && (url.pathname.indexOf('/assets/') !== -1 || url.pathname.indexOf('/vendor/') !== -1);
}

function isCdnAsset(url) {
  return CDN_HOSTS.indexOf(url.hostname) !== -1;
}

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  const targetUrl = new URL(
    event.notification.data && event.notification.data.url || self.registration.scope,
    self.registration.scope
  );
  if (targetUrl.origin !== self.location.origin) {
    return;
  }

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {
      for (const client of clients) {
        if (new URL(client.url).origin === targetUrl.origin) {
          return client.navigate(targetUrl.href).then(function (navigatedClient) {
            return navigatedClient ? navigatedClient.focus() : client.focus();
          });
        }
      }
      return self.clients.openWindow(targetUrl.href);
    })
  );
});

self.addEventListener('push', function (event) {
  var payload = {};
  try {
    payload = event.data ? event.data.json() : {};
  } catch (error) {
    payload = { body: event.data ? event.data.text() : '' };
  }

  var title = typeof payload.title === 'string' && payload.title !== ''
    ? payload.title
    : 'Nouvelle notification KC_SMA';
  var targetUrl = new URL(
    typeof payload.url === 'string' ? payload.url : self.registration.scope,
    self.registration.scope
  );
  if (targetUrl.origin !== self.location.origin) {
    targetUrl = new URL(self.registration.scope);
  }

  event.waitUntil(self.registration.showNotification(title, {
    body: typeof payload.body === 'string' ? payload.body : '',
    icon: new URL('assets/icons/kc-sma-192.png', self.registration.scope).href,
    badge: new URL('assets/icons/kc-sma-192.png', self.registration.scope).href,
    tag: typeof payload.tag === 'string' ? payload.tag : 'kc-sma-push',
    renotify: true,
    silent: false,
    data: { url: targetUrl.href }
  }));
});

self.addEventListener('fetch', function (event) {
  if (event.request.method !== 'GET') {
    return;
  }

  var requestUrl = new URL(event.request.url);
  if (isApplicationStaticAsset(requestUrl)) {
    var staticNetworkRequest = fetch(event.request).then(function (response) {
      if (response.ok) {
        return caches.open(STATIC_CACHE).then(function (cache) {
          return cache.put(event.request, response.clone()).then(function () {
            return response;
          });
        });
      }
      return response;
    });
    event.waitUntil(staticNetworkRequest.then(function () {}, function () {}));
    event.respondWith(
      caches.open(STATIC_CACHE).then(function (cache) {
        return cache.match(event.request).then(function (cachedResponse) {
          return cachedResponse || staticNetworkRequest;
        });
      })
    );
    return;
  }

  if (isCdnAsset(requestUrl)) {
    var cdnNetworkRequest = fetch(event.request).then(function (response) {
      if (response.ok || response.type === 'opaque') {
        return caches.open(CDN_CACHE).then(function (cache) {
          return cache.put(event.request, response.clone()).then(function () {
            return response;
          });
        });
      }
      return response;
    });
    event.waitUntil(cdnNetworkRequest.then(function () {}, function () {}));
    event.respondWith(
      caches.open(CDN_CACHE).then(function (cache) {
        return cache.match(event.request).then(function (cachedResponse) {
          return cachedResponse || cdnNetworkRequest;
        });
      })
    );
    return;
  }

  if (requestUrl.origin !== self.location.origin) {
    return;
  }

  event.respondWith(
    fetch(event.request).catch(function () {
      if (event.request.mode === 'navigate') {
        return new Response(
          `<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#102a43">
  <title>Page indisponible · KC-SMA</title>
  <style>
    :root {
      color-scheme: light;
      font-family: Inter, "Segoe UI", Arial, sans-serif;
      color: #18324b;
      background: #f3f7fb;
    }
    * { box-sizing: border-box; }
    body {
      display: grid;
      min-height: 100vh;
      min-height: 100svh;
      margin: 0;
      padding: 24px;
      place-items: center;
      background:
        radial-gradient(ellipse at 12% 10%, rgba(80, 155, 219, .14), transparent 34rem),
        radial-gradient(ellipse at 90% 92%, rgba(244, 184, 64, .12), transparent 28rem),
        #f3f7fb;
    }
    main {
      width: min(100%, 620px);
      padding: clamp(28px, 7vw, 56px);
      border: 1px solid #e3ebf3;
      border-radius: 24px;
      background: rgba(255, 255, 255, .96);
      box-shadow: 0 24px 70px rgba(24, 50, 75, .12);
      text-align: center;
    }
    .brand {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 36px;
      color: #18324b;
      font-size: .9rem;
      font-weight: 750;
      letter-spacing: .08em;
    }
    .brand-mark {
      display: grid;
      width: 40px;
      height: 40px;
      place-items: center;
      border-radius: 13px;
      background: #e8f3fc;
      color: #1768a6;
      font-size: 1rem;
      letter-spacing: -.06em;
    }
    .illustration {
      display: grid;
      width: 104px;
      height: 104px;
      margin: 0 auto 26px;
      place-items: center;
      border: 1px solid #e4edf5;
      border-radius: 50%;
      background: #f4f9fd;
      color: #397eae;
    }
    .illustration svg { width: 52px; height: 52px; }
    .eyebrow {
      margin: 0 0 10px;
      color: #54718c;
      font-size: .75rem;
      font-weight: 750;
      letter-spacing: .14em;
      text-transform: uppercase;
    }
    h1 {
      margin: 0;
      color: #102a43;
      font-size: clamp(1.7rem, 5vw, 2.25rem);
      letter-spacing: -.04em;
      line-height: 1.15;
    }
    .description {
      max-width: 430px;
      margin: 16px auto 0;
      color: #587087;
      font-size: 1rem;
      line-height: 1.7;
    }
    .connection-status {
      display: inline-flex;
      align-items: center;
      gap: 9px;
      margin: 24px 0 30px;
      padding: 9px 13px;
      border: 1px solid #f1dfb8;
      border-radius: 999px;
      background: #fffaf0;
      color: #76551a;
      font-size: .85rem;
      font-weight: 650;
    }
    .status-dot {
      width: 8px;
      height: 8px;
      border-radius: 50%;
      background: #d49a24;
    }
    .connection-status.is-online {
      border-color: #c9ead8;
      background: #f1fbf5;
      color: #226b43;
    }
    .connection-status.is-online .status-dot { background: #35a866; }
    .actions {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 12px;
    }
    button {
      min-height: 48px;
      padding: 0 21px;
      border: 1px solid transparent;
      border-radius: 12px;
      font: inherit;
      font-size: .95rem;
      font-weight: 700;
      cursor: pointer;
      transition: transform .15s ease, box-shadow .15s ease, background .15s ease;
    }
    button:hover { transform: translateY(-1px); }
    button:focus-visible { outline: 3px solid #77b9e8; outline-offset: 3px; }
    .primary {
      background: #1768a6;
      color: #fff;
      box-shadow: 0 7px 16px rgba(23, 104, 166, .2);
    }
    .primary:hover { background: #12598f; }
    .secondary {
      border-color: #dce6ef;
      background: #fff;
      color: #35536e;
    }
    .secondary:hover { background: #f5f8fb; }
    .hint {
      margin: 26px 0 0;
      color: #7a8ea1;
      font-size: .82rem;
      line-height: 1.6;
    }
    @media (max-width: 480px) {
      body { padding: 16px; }
      main { border-radius: 20px; }
      .brand { margin-bottom: 28px; }
      .actions { flex-direction: column; }
      button { width: 100%; }
    }
    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after { scroll-behavior: auto !important; transition: none !important; }
    }
  </style>
</head>
<body>
  <main>
    <div class="brand" aria-label="KC-SMA">
      <span class="brand-mark" aria-hidden="true">KC</span>
      <span>KC-SMA</span>
    </div>
    <div class="illustration" aria-hidden="true">
      <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M12 25.5C23.4 15.7 40.6 15.7 52 25.5M20 34c6.8-5.8 17.2-5.8 24 0m-16 8.5c2.3-2 5.7-2 8 0" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
        <path d="m11 11 42 42" stroke="#d49a24" stroke-width="4" stroke-linecap="round"/>
        <circle cx="32" cy="51" r="2.5" fill="currentColor"/>
      </svg>
    </div>
    <p class="eyebrow">Un petit contretemps</p>
    <h1>Impossible de charger cette page</h1>
    <p class="description">
      Cette page ne peut pas être chargée pour le moment. Vérifiez votre connexion Internet
      ou réessayez dans quelques instants.
    </p>
    <div class="connection-status" id="connection-status" role="status" aria-live="polite">
      <span class="status-dot" aria-hidden="true"></span>
      <span id="connection-message">Vérifiez votre connexion Internet</span>
    </div>
    <div class="actions">
      <button class="primary" id="retry-button" type="button">Réessayer</button>
      <button class="secondary" id="back-button" type="button">Revenir en arrière</button>
    </div>
    <p class="hint">Si la connexion est rétablie, appuyez sur « Réessayer » pour continuer.</p>
  </main>
  <script>
    (function () {
      var status = document.getElementById('connection-status');
      var message = document.getElementById('connection-message');
      function updateConnectionStatus() {
        var online = navigator.onLine;
        status.classList.toggle('is-online', online);
        message.textContent = online
          ? 'Votre appareil indique une connexion active'
          : 'Aucune connexion détectée';
      }
      document.getElementById('retry-button').addEventListener('click', function () {
        window.location.reload();
      });
      document.getElementById('back-button').addEventListener('click', function () {
        window.history.back();
      });
      window.addEventListener('online', updateConnectionStatus);
      window.addEventListener('offline', updateConnectionStatus);
      updateConnectionStatus();
    }());
  </script>
</body>
</html>`,
          { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      }

      return Response.error();
    })
  );
});
