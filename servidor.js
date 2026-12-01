/* ==========================================================================
   HIERBALITE - Datos REMOTOS + exposición de la aplicación
   --------------------------------------------------------------------------
   * Pide los datos a api/hierbas.php (PHP en el servidor): vistas y datos
     generados del lado del servidor.
   * Cada respuesta real se guarda en IndexedDB con su fecha; sin red se usa
     esa copia y se indica su antigüedad. No hay datos de ejemplo incrustados.
   * Si no existe copia real, la sección lo dice explícitamente.
   * Botón "Compartir app": Web Share API y, si no existe, copia el enlace.
   ========================================================================== */

(function () {
  'use strict';

  var API = 'api/hierbas.php';
  var CLAVE_CACHE = 'api/hierbas.php?formato=json';

  var caja = document.getElementById('cajaServidor');
  var vacio = document.getElementById('remotoVacio');
  var cajaEstado = document.getElementById('estadoRemoto');
  var cajaReceta = document.getElementById('recetaServidor');
  var botonRecargar = document.getElementById('btnRecargarServidor');
  var botonCompartir = document.getElementById('btnCompartir');

  var PROPIEDADES = {
    calma: 'Calma', digestion: 'Digestión', energia: 'Energía', defensas: 'Defensas'
  };

  /* Construye las entidades HTML sin escribirlas en el código fuente */
  function entidad(nombre) {
    return String.fromCharCode(38) + nombre + ';';
  }

  function escapar(texto) {
    return String(texto == null ? '' : texto)
      .split('&').join(entidad('amp'))
      .split('<').join(entidad('lt'))
      .split('>').join(entidad('gt'))
      .split('"').join(entidad('quot'))
      .split("'").join(entidad('apos'));
  }

  function marcar(tipo, texto) {
    if (!cajaEstado) return;
    cajaEstado.className = 'estado-remoto' + (tipo ? ' estado-remoto--' + tipo : '');
    cajaEstado.textContent = texto;
  }

  function pintarReceta(datos) {
    if (!cajaReceta || !datos || !datos.receta) return;
    var receta = datos.receta;
    document.getElementById('recetaServidorTitulo').textContent = receta.titulo || 'Receta del día';

    var ol = document.getElementById('recetaServidorPasos');
    ol.replaceChildren.apply(ol, (receta.pasos || []).map(function (paso) {
      var li = document.createElement('li');
      li.textContent = paso;
      return li;
    }));

    document.getElementById('recetaServidorMeta').textContent =
      receta.minutos + ' min de infusión · generado en el servidor';
    cajaReceta.hidden = false;
  }

  /* Dibuja con JavaScript cuando el servidor no devolvió HTML renderizado */
  function pintarDesdeJSON(datos) {
    if (!caja) return;
    var fichas = (datos.hierbas || []).map(function (item) {
      var props = (item.propiedades || []).map(function (p) {
        return PROPIEDADES[p] || p;
      }).join(' · ');
      return '<article class="ficha ficha--servidor">' +
        '<span class="ficha__sello ficha__sello--servidor">Servidor</span>' +
        '<div class="ficha__emoji" aria-hidden="true">' + escapar(item.emoji || '🍵') + '</div>' +
        '<h3>' + escapar(item.nombre) + '</h3>' +
        '<p class="ficha__texto">' + escapar(item.preparacion || '') + '</p>' +
        '<p class="ficha__dato"><strong>Dato del servidor:</strong> ' +
          escapar(item.dato || '') + '</p>' +
        '<p class="ficha__meta">' + escapar(item.minutos + ' min · ' + props) + '</p>' +
        '</article>';
    });
    caja.innerHTML = fichas.length
      ? fichas.join('')
      : '<p class="remoto__vacio">El servidor no devolvió hierbas.</p>';
  }

  function aplicar(datos, pintura) {
    if (pintura === 'json') pintarDesdeJSON(datos);
    pintarReceta(datos);
    if (vacio) vacio.hidden = true;
  }

  async function guardarCopia(datos) {
    if (!window.HierbaSync) return;
    try {
      await window.HierbaSync.guardarRespuesta(CLAVE_CACHE, datos);
    } catch (error) {
      console.warn('[HIERBALITE] No se pudo guardar la copia real:', error);
    }
  }

  async function leerCopia() {
    if (!window.HierbaSync) return null;
    try {
      return await window.HierbaSync.leerRespuesta(CLAVE_CACHE);
    } catch (error) {
      console.warn('[HIERBALITE] No se pudo leer la copia real:', error);
      return null;
    }
  }

  function fechaLegible(iso) {
    var fecha = new Date(iso);
    return isNaN(fecha.getTime()) ? 'fecha desconocida' : fecha.toLocaleString();
  }

  function sinCopiaReal(mostrarAviso) {
    if (caja) {
      caja.innerHTML = '<p class="remoto__vacio">No hay conexión y todavía no se guardó ninguna ' +
        'respuesta real de este servidor. Conéctate una vez para crear la copia offline.</p>';
    }
    if (cajaReceta) cajaReceta.hidden = true;
    if (vacio) { vacio.hidden = false; vacio.textContent = 'Sin copia real disponible.'; }
    marcar('local', '⚠️ Sin conexión y sin copia real: no se muestran datos inventados');
    if (mostrarAviso) {
      avisarLocal('Sin copia real', 'Conéctate una vez para guardar una respuesta del servidor.', 'info');
    }
  }

  async function consultar(mostrarAviso) {
    marcar('', '🔄 Consultando al servidor…');
    if (vacio) { vacio.hidden = false; vacio.textContent = 'Consultando api/hierbas.php…'; }

    /* 1) HTML pintado por PHP: la vista del lado del servidor */
    try {
      var rHtml = await fetch(API + '?formato=html', { cache: 'no-store' });
      if (rHtml.ok) {
        var html = await rHtml.text();
        if (html && html.indexOf('<article') !== -1 && caja) {
          caja.innerHTML = html;
          if (vacio) vacio.hidden = true;
        }
      }
    } catch (error) { /* se intentó con JSON */ }

    /* 2) JSON generado por PHP: datos + receta. Solo respuestas reales. */
    try {
      var respuesta = await fetch(API + '?formato=json', { cache: 'no-store' });
      if (!respuesta.ok) throw new Error('HTTP ' + respuesta.status);
      var datosRemotos = await respuesta.json();

      var fuente = (respuesta.headers.get('X-Fuente') || 'red').toLowerCase();
      var esCache = fuente.indexOf('cach') !== -1;

      aplicar(datosRemotos, caja && caja.querySelector('article') ? 'ya' : 'json');
      if (!esCache) await guardarCopia(datosRemotos);

      if (esCache) {
        marcar('cache', '📦 Copia real guardada por el service worker en una consulta anterior');
      } else {
        marcar('red', '🌐 Datos en vivo del servidor · ' +
          (datosRemotos.servidor ? datosRemotos.servidor.motor : 'PHP') +
          ' · ' + (datosRemotos.filtros ? datosRemotos.filtros.resultado : 0) + ' hierbas');
      }

      if (mostrarAviso) avisarLocal('Datos del servidor', 'Se volvió a consultar api/hierbas.php.', 'ok');
      return;
    } catch (error) {
      /* Sin red: se busca una copia real guardada en IndexedDB. */
    }

    var copia = await leerCopia();
    if (copia && copia.datos) {
      aplicar(copia.datos, 'json');
      marcar('cache', '📦 Sin conexión: datos reales del servidor guardados el ' + fechaLegible(copia.guardado));
      if (mostrarAviso) {
        avisarLocal('Sin conexión', 'Se muestran los datos reales guardados en este dispositivo.', 'info');
      }
      return;
    }

    sinCopiaReal(mostrarAviso);
  }

  /* avisos flotantes sin depender del orden de carga de app.js */
  function avisarLocal(titulo, cuerpo, tipo) {
    if (typeof window.avisar === 'function') { window.avisar(titulo, cuerpo, tipo); return; }
    var contenedor = document.getElementById('contenedorAvisos');
    if (!contenedor) return;
    var caja2 = document.createElement('div');
    caja2.className = 'aviso aviso--' + (tipo || 'ok');
    caja2.textContent = titulo + ': ' + cuerpo;
    contenedor.appendChild(caja2);
    setTimeout(function () { caja2.classList.add('aviso--sale'); }, 3200);
    setTimeout(function () { caja2.remove(); }, 3700);
  }

  /* ------------------------ Compartir (exposición) ---------------------- */

  async function compartir() {
    var datos = {
      title: 'Herbalife · Hierbas naturales de EMARI',
      text: 'Mira esta aplicación web progresiva de hierbas, infusiones y bienestar.',
      url: window.location.href
    };

    if (navigator.share) {
      try {
        await navigator.share(datos);
        return;
      } catch (error) {
        if (error && error.name === 'AbortError') return;
      }
    }

    try {
      await navigator.clipboard.writeText(window.location.href);
      avisarLocal('Enlace copiado', 'Ya puedes pegarlo donde quieras compartir la app.', 'ok');
    } catch (error) {
      avisarLocal('Comparte la app', window.location.href, 'info');
    }
  }

  if (botonCompartir) botonCompartir.addEventListener('click', compartir);
  if (botonRecargar) {
    botonRecargar.addEventListener('click', function () { consultar(true); });
  }

  window.HierbaServidor = { consultar: consultar, compartir: compartir };

  /* Primera carga de los datos remotos.
     Si el service worker todavía no controla la página, se consulta igual
     (para no tardar) y, en cuanto toma el control, se vuelve a consultar
     para que la respuesta quede guardada en la caché y funcione sin red.  */
  function primeraCarga() {
    if (!caja) return;

    if ('serviceWorker' in navigator && navigator.serviceWorker.controller) {
      consultar(false);
      return;
    }

    consultar(false);

    if ('serviceWorker' in navigator) {
      navigator.serviceWorker.addEventListener('controllerchange', function alControlar() {
        navigator.serviceWorker.removeEventListener('controllerchange', alControlar);
        consultar(false);
      }, { once: true });
    }
  }

  if (caja) primeraCarga();
})();
