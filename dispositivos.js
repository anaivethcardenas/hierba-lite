/* ==========================================================================
   HIERBA LITE - Elementos físicos del dispositivo
   --------------------------------------------------------------------------
   * Vibración .......... avisa cuando la infusión está lista (Vibration API)
   * Geolocalización .... coordenadas del usuario (Geolocation API)
   * Brújula/inclinación  acelerómetro: inclinar el móvil arranca o pausa
                         el temporizador (DeviceOrientation API)
   * Batería ............ nivel de carga (Battery Status API)
   * Cámara ............. foto del té (getUserMedia + canvas)
   * Conexión ........... estado de la red (Network Information API)

   Se expone en window.HierbaDispositivo y window.HierbaCamara para que
   app.js pueda usarlos (por ejemplo, vibrar al terminar el temporizador).
   ========================================================================== */

(function () {
  'use strict';

  var CLAVE_VIBRAR = 'hierba_vibrar_temporizador';
  var CLAVE_UBICACION = 'hierba_ubicacion';

  function $(id) { return document.getElementById(id); }

  function avisarLocal(titulo, cuerpo, tipo) {
    if (typeof window.avisar === 'function') { window.avisar(titulo, cuerpo, tipo); return; }
    var contenedor = $('contenedorAvisos');
    if (!contenedor) return;
    var caja = document.createElement('div');
    caja.className = 'aviso aviso--' + (tipo || 'ok');
    caja.textContent = titulo + ': ' + cuerpo;
    contenedor.appendChild(caja);
    setTimeout(function () { caja.classList.add('aviso--sale'); }, 3200);
    setTimeout(function () { caja.remove(); }, 3700);
  }

  function aTexto(valor, decimales) {
    if (typeof valor !== 'number' || !isFinite(valor)) return 'no disponible';
    return decimales ? valor.toFixed(decimales) : String(valor);
  }

  /* ======================================================================
     1) VIBRACIÓN
     ====================================================================== */

  var chkVibrar = $('chkVibrarTemporizador');
  var datoVibracion = $('datoVibracion');

  if (chkVibrar) {
    var guardado = null;
    try { guardado = localStorage.getItem(CLAVE_VIBRAR); } catch (e) { guardado = null; }
    if (guardado !== null) chkVibrar.checked = guardado === '1';
    chkVibrar.addEventListener('change', function () {
      try { localStorage.setItem(CLAVE_VIBRAR, chkVibrar.checked ? '1' : '0'); } catch (e) {}
      avisarLocal('Aviso por vibración',
        chkVibrar.checked ? 'Vibrarás cuando la infusión esté lista.' : 'Ya no vibrará al terminar.',
        'info');
    });
  }

  function vibrar(padron) {
    if (!('vibrate' in navigator)) return false;
    try {
      navigator.vibrate(padron);
      return true;
    } catch (error) {
      return false;
    }
  }

  function vibracionPermitida() {
    if (!chkVibrar) return false;
    return chkVibrar.checked && 'vibrate' in navigator;
  }

  var botonVibrar = $('btnVibrar');
  if (botonVibrar) {
    botonVibrar.addEventListener('click', function () {
      if (!('vibrate' in navigator)) {
        if (datoVibracion) datoVibracion.textContent =
          'Este dispositivo o navegador no admite vibración (más común en computadoras).';
        avisarLocal('Sin vibración', 'Este navegador no admite la Vibración API.', 'err');
        return;
      }
      var ok = vibrar([90, 60, 90, 60, 180]);
      if (datoVibracion) datoVibracion.textContent = ok
        ? '📳 ¡Vibración enviada! Se repite el patrón que se usa al terminar la infusión.'
        : 'No se pudo enviar la vibración.';
      avisarLocal('Vibración', ok ? 'Patrón de 3 vibraciones enviado.' : 'No fue posible vibrar.',
        ok ? 'ok' : 'err');
    });
  }

  /* ======================================================================
     2) GEOLOCALIZACIÓN
     ====================================================================== */

  var datoUbicacion = $('datoUbicacion');
  var botonUbicacion = $('btnUbicacion');

  function pintarUbicacion(pos) {
    if (!datoUbicacion) return;
    var datos = {
      lat: pos.coords.latitude,
      lon: pos.coords.longitude,
      precision: pos.coords.accuracy,
      altitud: pos.coords.altitude,
      fecha: new Date().toISOString()
    };
    try { localStorage.setItem(CLAVE_UBICACION, JSON.stringify(datos)); } catch (e) {}

    datoUbicacion.innerHTML =
      '<strong>' + aTexto(datos.lat, 4) + '°, ' + aTexto(datos.lon, 4) + '°</strong><br>' +
      'Precisión: ' + aTexto(datos.precision, 0) + ' m' +
      (datos.altitud !== null && datos.altitud !== undefined
        ? ' · Altitud: ' + aTexto(datos.altitud, 0) + ' m' : '');
  }

  function errorUbicacion(error) {
    if (!datoUbicacion) return;
    var mensajes = {
      1: 'Permiso denegado: activa la ubicación en tu navegador.',
      2: 'No se pudo determinar tu posición (revisa que la señal llegue).',
      3: 'Se agotó el tiempo de espera para ubicarte.'
    };
    datoUbicacion.textContent = mensajes[error.code] || 'No se pudo leer la ubicación.';
    avisarLocal('Ubicación', mensajes[error.code] || 'Sin ubicación.', 'err');
  }

  if (botonUbicacion) {
    botonUbicacion.addEventListener('click', function () {
      if (!('geolocation' in navigator)) {
        if (datoUbicacion) datoUbicacion.textContent = 'Este navegador no admite geolocalización.';
        return;
      }
      if (datoUbicacion) datoUbicacion.textContent = 'Buscando tu ubicación…';
      navigator.geolocation.getCurrentPosition(pintarUbicacion, errorUbicacion, {
        enableHighAccuracy: true, timeout: 10000, maximumAge: 60000
      });
    });
  }

  /* ======================================================================
     3) BRÚJULA E INCLINACIÓN (DeviceOrientation)
     ====================================================================== */

  var datoOrientacion = $('datoOrientacion');
  var chkInclinacion = $('chkInclinacion');
  var botonOrientacion = $('btnOrientacion');
  var orientacionActiva = false;
  var ultimoControl = '';

  function gradosDireccion(alpha) {
    var puntos = ['N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO'];
    return puntos[Math.round(((alpha % 360) + 360) % 360 / 45) % 8];
  }

  function alCambiarOrientacion(evento) {
    if (!datoOrientacion) return;

    var rumbo = typeof evento.alpha === 'number' && isFinite(evento.alpha)
      ? Math.round(evento.alpha) : null;
    var adelante = typeof evento.beta === 'number' && isFinite(evento.beta)
      ? Math.round(evento.beta) : null;
    var lado = typeof evento.gamma === 'number' && isFinite(evento.gamma)
      ? Math.round(evento.gamma) : null;

    if (rumbo === null && adelante === null && lado === null) {
      datoOrientacion.textContent =
        'El sensor no entregó lecturas. Prueba en un dispositivo con brújula o inclinómetro.';
      return;
    }

    datoOrientacion.innerHTML =
      (rumbo !== null ? 'Brújula: <strong>' + rumbo + '° ' + gradosDireccion(rumbo) + '</strong><br>' : '') +
      (adelante !== null ? 'Inclinación: <strong>' + adelante + '°</strong>' +
        (adelante > 60 ? ' (hacia adelante)' : adelante < 10 ? ' (hacia arriba)' : '') : '') +
      (lado !== null ? ' · Lateral: <strong>' + lado + '°</strong>' : '');

    /* Control físico del temporizador inclinando el dispositivo */
    if (chkInclinacion && chkInclinacion.checked && adelante !== null) {
      var accion = '';
      if (adelante >= 60) accion = 'empezar';
      else if (adelante <= 15) accion = 'pausar';

      if (accion && accion !== ultimoControl) {
        ultimoControl = accion;
        window.dispatchEvent(new CustomEvent('hierba:temporizador', { detail: { accion: accion } }));
      } else if (!accion) {
        ultimoControl = '';
      }
    }
  }

  function activarOrientacion() {
    if (orientacionActiva) return;
    window.addEventListener('deviceorientation', alCambiarOrientacion, true);
    orientacionActiva = true;
    if (datoOrientacion) datoOrientacion.textContent = 'Leyendo el sensor… (mueve el dispositivo)';
  }

  if (botonOrientacion) {
    botonOrientacion.addEventListener('click', function () {
      var Tipo = window.DeviceOrientationEvent;

      if (!Tipo) {
        if (datoOrientacion) datoOrientacion.textContent =
          'Este navegador no expone el sensor de orientación.';
        return;
      }

      /* iOS 13+ pide permiso desde un gesto del usuario */
      if (typeof Tipo.requestPermission === 'function') {
        Tipo.requestPermission().then(function (respuesta) {
          if (respuesta === 'granted') {
            activarOrientacion();
            botonOrientacion.textContent = '🧭 Brújula activa';
            avisarLocal('Sensor activo', 'Ya puedes inclinar el dispositivo para gobernar el reloj.');
          } else {
            if (datoOrientacion) datoOrientacion.textContent = 'Permiso del sensor denegado.';
          }
        }).catch(function () {
          if (datoOrientacion) datoOrientacion.textContent = 'No se pudo activar el sensor.';
        });
        return;
      }

      activarOrientacion();
      botonOrientacion.textContent = '🧭 Brújula activa';
      avisarLocal('Sensor activo', 'Inclina el móvil hacia adelante para infusionar.');
    });
  }

  /* ======================================================================
     4) BATERÍA
     ====================================================================== */

  var datoBateria = $('datoBateria');
  var botonBateria = $('btnBateria');

  function pintarBateria(bateria) {
    if (!datoBateria) return;
    var porcentaje = Math.round(bateria.level * 100);
    var estado = bateria.charging ? 'enchufada ⚡' : 'en descarga';
    var icono = bateria.charging ? '🔌' : porcentaje <= 20 ? '🪫' : '🔋';
    var restante = '';

    if (!bateria.charging && isFinite(bateria.dischargingTime)) {
      var horas = Math.floor(bateria.dischargingTime / 3600);
      var minutos = Math.round((bateria.dischargingTime % 3600) / 60);
      restante = '<br>Quedan aprox. <strong>' + horas + ' h ' + minutos + ' min</strong>';
    }

    datoBateria.innerHTML = icono + ' <strong>' + porcentaje + '%</strong> · ' + estado + restante;
  }

  function leerBateria() {
    if (!('getBattery' in navigator)) {
      if (datoBateria) datoBateria.textContent =
        'Este navegador no expone la batería (funciona en Chrome/Edge y en Android).';
      return;
    }
    if (datoBateria) datoBateria.textContent = 'Leyendo el nivel de batería…';
    navigator.getBattery().then(function (bateria) {
      pintarBateria(bateria);
      bateria.addEventListener('levelchange', function () { pintarBateria(bateria); });
      bateria.addEventListener('chargingchange', function () { pintarBateria(bateria); });
    }).catch(function () {
      if (datoBateria) datoBateria.textContent = 'No se pudo leer la batería.';
    });
  }

  if (botonBateria) botonBateria.addEventListener('click', leerBateria);

  /* ======================================================================
     5) CÁMARA
     ====================================================================== */

  var cajaCamara = $('camara');
  var video = $('camaraVideo');
  var lienzo = $('camaraLienzo');
  var botonDisparar = $('btnDisparar');
  var botonCerrarCamara = document.querySelector('[data-cerrar-camara]');
  var botonCancelarCamara = $('btnCancelarCamara');
  var alCerrar = null;
  var flujo = null;

  function cerrarCamara() {
    if (flujo) {
      flujo.getTracks().forEach(function (pista) { pista.stop(); });
      flujo = null;
    }
    if (video) video.srcObject = null;
    if (cajaCamara) cajaCamara.hidden = true;
    document.body.classList.remove('sin-scroll');
    var fn = alCerrar;
    alCerrar = null;
    if (fn) fn(null);
  }

  function abrirCamara(callback) {
    if (!cajaCamara || !video) {
      if (callback) callback(null);
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      avisarLocal('Sin cámara', 'Este navegador o el permiso no permiten usar la cámara.', 'err');
      if (callback) callback(null);
      return;
    }

    alCerrar = callback || null;
    cajaCamara.hidden = false;
    document.body.classList.add('sin-scroll');

    navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 960 } },
      audio: false
    }).then(function (stream) {
      flujo = stream;
      video.srcObject = stream;
      return video.play();
    }).catch(function (error) {
      var nota = $('camaraNota');
      if (nota) nota.textContent = 'No se pudo abrir la cámara: ' +
        (error && error.name ? error.name : 'error desconocido') +
        '. Revisa el permiso de la cámara del navegador.';
      avisarLocal('Cámara', 'No se pudo abrir la cámara. Revisa el permiso.', 'err');
      cerrarCamara();
    });
  }

  function disparar() {
    if (!flujo || !video || !lienzo) return;

    var ancho = video.videoWidth || 720;
    var alto = video.videoHeight || 540;
    var maxAncho = 720;
    if (ancho > maxAncho) {
      alto = Math.round(alto * (maxAncho / ancho));
      ancho = maxAncho;
    }

    lienzo.width = ancho;
    lienzo.height = alto;
    var contexto = lienzo.getContext('2d');
    contexto.drawImage(video, 0, 0, ancho, alto);

    var url;
    try {
      url = lienzo.toDataURL('image/jpeg', 0.62);
    } catch (error) {
      avisarLocal('Cámara', 'No se pudo capturar la imagen.', 'err');
      return;
    }

    var fn = alCerrar;
    alCerrar = null;
    if (fn) fn(url);

    if (flujo) {
      flujo.getTracks().forEach(function (pista) { pista.stop(); });
      flujo = null;
    }
    if (video) video.srcObject = null;
    if (cajaCamara) cajaCamara.hidden = true;
    document.body.classList.remove('sin-scroll');
  }

  if (botonDisparar) botonDisparar.addEventListener('click', disparar);
  if (botonCerrarCamara) botonCerrarCamara.addEventListener('click', cerrarCamara);
  if (botonCancelarCamara) botonCancelarCamara.addEventListener('click', cerrarCamara);
  if (cajaCamara) {
    cajaCamara.addEventListener('click', function (evento) {
      if (evento.target === cajaCamara) cerrarCamara();
    });
  }
  document.addEventListener('keydown', function (evento) {
    if (evento.key === 'Escape' && cajaCamara && !cajaCamara.hidden) cerrarCamara();
  });

  /* La tarjeta de la cámara usa el módulo y entrega la foto al formulario */
  var botonCamaraSensor = $('btnCamaraSensor');
  if (botonCamaraSensor) {
    botonCamaraSensor.addEventListener('click', function () {
      abrirCamara(function (url) {
        if (!url) return;
        var dato = $('datoCamara');
        if (dato) dato.innerHTML = '📷 Foto tomada. Se guardará en la ficha de tu té.';
        window.dispatchEvent(new CustomEvent('hierba:foto', { detail: { url: url } }));
        avisarLocal('Foto lista', 'Se agregó al formulario de tu té: pulsa “Guardar té”.', 'ok');
      });
    });
  }

  /* ======================================================================
     6) CONEXIÓN
     ====================================================================== */

  var datoConexion = $('datoConexion');
  var botonRed = $('btnEstadoRed');

  function pintarConexion() {
    if (!datoConexion) return;
    if (!navigator.onLine) {
      datoConexion.innerHTML = '📴 <strong>Sin conexión</strong>: la app sigue funcionando con los datos de la caché.';
      return;
    }
    var tipo = 'desconocida';
    var con = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (con && con.effectiveType) tipo = con.effectiveType;
    var lenta = con && typeof con.saveData === 'boolean' && con.saveData;
    datoConexion.innerHTML = '🌐 <strong>En línea</strong> · red ' + tipo +
      (lenta ? ' · ahorro de datos activo' : '');
  }

  if (botonRed) {
    botonRed.addEventListener('click', function () {
      pintarConexion();
      avisarLocal('Conexión', navigator.onLine
        ? 'Estás en línea: los datos del servidor se piden en vivo.'
        : 'Estás sin conexión: se usa la caché del service worker.',
        navigator.onLine ? 'ok' : 'info');
    });
  }

  window.addEventListener('online', function () {
    pintarConexion();
    avisarLocal('Conexión', '¡Regresaste a la línea! Se actualizan los datos del servidor.', 'ok');
    if (window.HierbaServidor && typeof window.HierbaServidor.consultar === 'function') {
      window.HierbaServidor.consultar(false);
    }
  });

  window.addEventListener('offline', function () {
    pintarConexion();
    avisarLocal('Conexión', 'Te quedaste sin internet: la app sigue funcionando sin conexión.', 'info');
  });

  pintarConexion();

  /* ======================================================================
     Exports para app.js
     ====================================================================== */

  window.HierbaDispositivo = {
    vibrar: vibrar,
    vibrarAlTerminar: vibracionPermitida,
    leerBateria: leerBateria,
    activarOrientacion: activarOrientacion
  };

  window.HierbaCamara = { abrir: abrirCamara, cancelar: cerrarCamara };
})();
