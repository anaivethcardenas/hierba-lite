/* ==========================================================================
   HERBALIFE - Service Worker
   install   -> guarda la guía (página, estilos, scripts, manifest, iconos)
   activate  -> elimina las versiones anteriores de la caché
   fetch     -> red primero para API pública y navegación; caché primero
                para estáticos. Las respuestas autenticadas nunca se cachean.
   Sin red   -> solo copias reales; si no hay copia, respuesta JSON 503.
   notificationclick / push -> manejo de las notificaciones (PWA)
   ========================================================================== */

const CACHE_NAME = 'herbalife-cache-v12';

const RECURSOS_ESENCIALES = [
  './',
  './index.html',
  './styles.css',
  './styles-cliente.css',
  './app.js',
  './splash.js',
  './servidor.js',
  './sync.js',
  './cliente.js',
  './dispositivos.js',
  './galeria.js',
  './manifest.json',
  './galeria.json',
  './icons/favicon.png',
  './icons/icon-192.png',
  './icons/icon-512.png',
  './galeria/emari-1.svg',
  './galeria/emari-2.svg',
  './galeria/emari-3.svg',
  './galeria/emari-4.svg'
];

/* ---------- EVENTO INSTALL: guardar recursos esenciales en caché ---------- */
self.addEventListener('install', (evento) => {
  console.log('[Herbalife SW] Guardando recursos en caché...');
  evento.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(RECURSOS_ESENCIALES))
      .then(() => {
        console.log('[Herbalife SW] Listo:', CACHE_NAME);
        return self.skipWaiting();
      })
      .catch((error) => console.error('[Herbalife SW] Error al guardar:', error))
  );
});

/* ---------- EVENTO ACTIVATE: limpiar cachés viejas ---------- */
self.addEventListener('activate', (evento) => {
  evento.waitUntil(
    caches.keys()
      .then((nombres) => Promise.all(
        nombres.filter((n) => n !== CACHE_NAME).map((n) => caches.delete(n))
      ))
      .then(() => self.clients.claim())
  );
});

/* ---------- Utilidades de estrategia de caché ---------- */

/* Devuelve la respuesta de la caché marcándola con X-Fuente: caché, para que
   la página sepa si los datos vienen de la red o de la copia guardada.      */
function respuestaEnCache(respuesta) {
  if (!respuesta) return null;
  const encabezados = new Headers(respuesta.headers);
  encabezados.set('X-Fuente', 'caché');
  return respuesta.blob().then((cuerpo) => new Response(cuerpo, {
    status: respuesta.status,
    statusText: respuesta.statusText,
    headers: encabezados
  }));
}

function redPrimero(peticion) {
  return fetch(peticion)
    .then((respuesta) => {
      if (respuesta && respuesta.status === 200) {
        const copia = respuesta.clone();
        /* Se ESPERA a que termine de guardarse: si no, el service worker
           puede terminar antes de escribir en la caché y se pierde la copia. */
        return caches.open(CACHE_NAME)
          .then((cache) => cache.put(peticion, copia))
          .then(() => console.log('[Herbalife SW] Copia guardada en caché:', peticion.url))
          .catch((error) => console.warn('[Herbalife SW] No se pudo guardar en caché:', error))
          .then(() => respuesta);
      }
      return respuesta;
    })
    .catch(() => caches.match(peticion).then((enCache) => {
      if (enCache) return respuestaEnCache(enCache);
      return caches.match('./index.html');
    }));
}

function cachePrimero(peticion) {
  return caches.match(peticion).then((enCache) => {
    if (enCache) return enCache;
    return fetch(peticion).then((respuesta) => {
      if (respuesta && respuesta.status === 200 && respuesta.type === 'basic') {
        const copia = respuesta.clone();
        return caches.open(CACHE_NAME)
          .then((cache) => cache.put(peticion, copia))
          .catch((error) => console.warn('[Herbalife SW] No se pudo guardar en caché:', error))
          .then(() => respuesta);
      }
      return respuesta;
    });
  });
}

/* Solo se guardan lecturas públicas: nunca /me, /notificaciones, /admin, etc. */
const RUTAS_API_PUBLICAS = ['health', 'csrf', 'catalogo', 'contenido/galeria'];

function esApiPublica(url) {
  if (url.pathname.indexOf('/hierbas.php') !== -1) return true;
  const ruta = url.searchParams.get('r') || '';
  if (RUTAS_API_PUBLICAS.indexOf(ruta) !== -1) return true;
  const partes = url.pathname.split('/').filter(Boolean);
  const ultimate = partes[partes.length - 1] || '';
  const penultima = partes.length > 1 ? partes[partes.length - 2] + '/' + ultimate : ultimate;
  return RUTAS_API_PUBLICAS.indexOf(ultimate) !== -1 ||
    RUTAS_API_PUBLICAS.indexOf(penultima) !== -1;
}

function respuestaSinRed(permiteCache) {
  if (permiteCache) {
    return caches.match(permiteCache).then((enCache) => {
      if (enCache) return respuestaEnCache(enCache);
      return respuesta503();
    });
  }
  return respuesta503();
}

function respuesta503() {
  const cuerpo = JSON.stringify({
    ok: false,
    error: { codigo: 'SIN_RED', mensaje: 'Sin conexión y sin copia real guardada.' },
    request_id: 'offline'
  });
  return new Response(cuerpo, {
    status: 503,
    headers: { 'Content-Type': 'application/json; charset=utf-8', 'X-Fuente': 'sin-red' }
  });
}

function redPrimeroApi(peticion, permiteCache) {
  return fetch(peticion)
    .then((respuesta) => {
      if (!permiteCache || !respuesta || respuesta.status !== 200) return respuesta;
      const copia = respuesta.clone();
      return caches.open(CACHE_NAME)
        .then((cache) => cache.put(peticion, copia))
        .catch((error) => console.warn('[Herbalife SW] No se pudo guardar en caché:', error))
        .then(() => respuesta);
    })
    .catch(() => respuestaSinRed(permiteCache ? peticion : null));
}

/* ---------- EVENTO FETCH ---------- */
self.addEventListener('fetch', (evento) => {
  const peticion = evento.request;
  if (peticion.method !== 'GET') return;

  const url = new URL(peticion.url);
  if (url.origin !== self.location.origin) return;

  /* El panel de administración siempre se consulta en la red (nunca se cachea) */
  if (url.pathname.indexOf('/admin/') !== -1) return;

  /* API del servidor: solo lecturas públicas se guardan en caché. */
  if (url.pathname.indexOf('/api/') !== -1) {
    const publica = esApiPublica(url);
    console.log('[Herbalife SW] API ' + (publica ? 'pública' : 'autenticada') + ':', url.pathname + url.search);
    evento.respondWith(redPrimeroApi(peticion, publica ? peticion : null));
    return;
  }

  /* La galería se consulta primero en la red para reflejar los cambios al instante */
  if (url.pathname.endsWith('/galeria.json') || url.pathname.indexOf('/galeria/') !== -1) {
    evento.respondWith(redPrimeroApi(peticion, peticion));
    return;
  }

  /* Navegación: red primero y copia en caché como respaldo sin conexión */
  if (peticion.mode === 'navigate') {
    evento.respondWith(redPrimero(peticion));
    return;
  }

  /* Recursos estáticos: caché primero */
  evento.respondWith(cachePrimero(peticion));
});

/* ---------- EVENTO NOTIFICATIONCLICK: al tocar el aviso ---------- */
self.addEventListener('notificationclick', (evento) => {
  console.log('[Herbalife SW] Notificación pulsada:', evento.notification.tag);
  evento.notification.close();

  const datos = (evento.notification.data && evento.notification.data.url)
    ? evento.notification.data.url
    : './index.html';

  evento.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then((ventanas) => {
        /* Si la app ya está abierta, se pone en primer plano */
        for (const ventana of ventanas) {
          if ('focus' in ventana) return ventana.focus();
        }
        /* Si no, se abre una ventana nueva */
        return self.clients.openWindow(datos);
      })
  );
});

/* ---------- EVENTO PUSH: notificaciones push (cuando haya servidor) ------ */
self.addEventListener('push', (evento) => {
  let titulo = '🌿 Herbalife te recuerda';
  let cuerpo = 'Es buen momento para prepararte una infusión.';

  if (evento.data) {
    try {
      const datos = evento.data.json();
      titulo = datos.titulo || titulo;
      cuerpo = datos.cuerpo || datos.body || cuerpo;
    } catch (error) {
      cuerpo = evento.data.text() || cuerpo;
    }
  }

  evento.waitUntil(
    self.registration.showNotification(titulo, {
      body: cuerpo,
      icon: './icons/icon-192.png',
      badge: './icons/favicon.png',
      lang: 'es-MX',
      tag: 'hierba-push',
      data: { url: './index.html' }
    })
  );
});
