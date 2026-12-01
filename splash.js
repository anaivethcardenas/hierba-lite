/* ==========================================================================
   HIERBA LITE - Pantalla de SPLASH
   Se muestra al abrir la app (también cuando está instalada) mientras se
   prepara la interfaz y se registran los datos en caché.
   * avance de la barra de carga
   * mensajes que van cambiando
   * se cierra sola: mínimo 1.1 s en pantalla, máximo 4 s (aunque algo falle)
   ========================================================================== */

(function () {
  'use strict';

  var splash = document.getElementById('splash');
  if (!splash) return;

  var relleno = document.getElementById('splashRelleno');
  var estado = document.getElementById('splashEstado');

  var MENSAJES = [
    'Preparando tu taza…',
    'Reuniendo las hierbas seleccionadas…',
    'Ajustando el temporizador de infusión…',
    'Guardando la app para usarla sin conexión…',
    '¡Lista! Sirve tu infusión 🌿'
  ];

  var paso = 0;
  var cerrado = false;
  var temporizadorMensajes = setInterval(function () {
    paso++;
    if (relleno) relleno.style.width = Math.min(100, 10 + paso * 24) + '%';
    if (estado && MENSAJES[paso]) estado.textContent = MENSAJES[paso];
    if (paso >= MENSAJES.length - 1) clearInterval(temporizadorMensajes);
  }, 520);

  function cerrarSplash() {
    if (cerrado) return;
    cerrado = true;
    clearInterval(temporizadorMensajes);
    if (relleno) relleno.style.width = '100%';
    if (estado) estado.textContent = '¡Lista!';
    setTimeout(function () {
      splash.classList.add('oculto');
      document.body.classList.remove('sin-scroll');
      setTimeout(function () { splash.setAttribute('hidden', ''); }, 650);
    }, 220);
  }

  var inicio = Date.now();

  function programarCierre() {
    var transcurrido = Date.now() - inicio;
    var espera = Math.max(0, 1100 - transcurrido);
    setTimeout(cerrarSplash, espera);
  }

  if (document.readyState === 'complete') {
    programarCierre();
  } else {
    window.addEventListener('load', programarCierre, { once: true });
  }

  /* Red de seguridad: nunca se queda pegada la pantalla de carga */
  setTimeout(cerrarSplash, 4000);

  /* Si la app se abre en segundo plano y regresa, el splash ya no estorba */
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') cerrarSplash();
  });
})();
