/* ==========================================================================
   HIERBA LITE - Galería EMARI
   * Fuente de verdad: GET /api/v1/contenido/galeria (MySQL)
   * Sin conexión: galeria.json, caché real generada desde MySQL
   * Si ambas fallan, conserva las ilustraciones iniciales
   * Abre un visor ampliado con navegación por teclado y botones
   ========================================================================== */

(function () {
  'use strict';

  var contenedor = document.getElementById('galeriaEmari');
  if (!contenedor) return;

  var IMAGENES_INICIALES = [
    {
      archivo: 'galeria/emari-1.svg',
      titulo: 'Tés e infusiones',
      texto: 'Preparaciones artesanales con hierbas seleccionadas para acompañar tus mañanas y tus noches.'
    },
    {
      archivo: 'galeria/emari-2.svg',
      titulo: 'Hierbas naturales',
      texto: 'Romero, lavanda, manzanilla y más, conservadas con cuidado para que disfrutes todo su aroma.'
    },
    {
      archivo: 'galeria/emari-3.svg',
      titulo: 'Nuestro espacio',
      texto: 'Un rincón cálido pensado para descubrir nuevos sabores y llevarte lo mejor de EMARI.'
    },
    {
      archivo: 'galeria/emari-4.svg',
      titulo: 'Pedidos y entregas',
      texto: 'Preparamos tu pedido con dedicación para que recibas tus productos favoritos donde los necesites.'
    }
  ];

  var items = Array.prototype.slice.call(
    contenedor.querySelectorAll('.galeria-emari__item')
  );
  var datos = IMAGENES_INICIALES.slice(0, items.length);

  function rutaSegura(ruta) {
    return typeof ruta === 'string' &&
      /^galeria\/[A-Za-z0-9][A-Za-z0-9._-]*\.(svg|jpe?g|png|webp)$/i.test(ruta) &&
      ruta.indexOf('..') === -1;
  }

  function textoLimitado(valor, respaldo, maximo) {
    if (typeof valor !== 'string') return respaldo;
    var limpio = valor.trim();
    if (!limpio) return respaldo;
    return limpio.length > maximo ? limpio.slice(0, maximo) : limpio;
  }

  function aplicar(lista) {
    if (!Array.isArray(lista)) return;

    for (var i = 0; i < items.length; i++) {
      var base = IMAGENES_INICIALES[i];
      var fuente = lista[i] || {};
      var archivo = rutaSegura(fuente.archivo) ? fuente.archivo : base.archivo;
      var titulo = textoLimitado(fuente.titulo, base.titulo, 80);
      var descripcion = textoLimitado(fuente.texto, base.texto, 220);

      datos[i] = { archivo: archivo, titulo: titulo, texto: descripcion };

      var item = items[i];
      var imagen = item.querySelector('img');
      var tituloEl = item.querySelector('.galeria-emari__titulo');
      var textoEl = item.querySelector('.galeria-emari__texto');
      var boton = item.querySelector('[data-ampliar]');

      if (imagen && imagen.getAttribute('src') !== archivo) {
        imagen.removeAttribute('data-respaldo');
        imagen.src = archivo;
      }
      if (imagen) imagen.alt = titulo + ' — EMARI';
      if (tituloEl) tituloEl.textContent = titulo;
      if (textoEl) textoEl.textContent = descripcion;
      if (boton) boton.setAttribute('aria-label', 'Ampliar imagen: ' + titulo);
    }
  }

  function ordenarPorSlot(lista, campoImagen) {
    if (!Array.isArray(lista)) return null;
    var ordenadas = [];
    lista.forEach(function (fila) {
      var slot = parseInt(fila && fila.slot, 10);
      if (slot < 1 || slot > 4) return;
      ordenadas[slot - 1] = {
        archivo: fila[campoImagen],
        titulo: fila.titulo,
        texto: fila.texto
      };
    });
    return ordenadas.length ? ordenadas : null;
  }

  function cargarCache() {
    /* galeria.json es solo una copia de una respuesta real de MySQL. */
    return fetch('galeria.json', { cache: 'no-store' })
      .then(function (respuesta) {
        if (!respuesta.ok) throw new Error('No se pudo leer la caché de la galería');
        return respuesta.json();
      })
      .then(function (data) {
        var ordenadas = ordenarPorSlot(data && data.imagenes, 'archivo');
        if (!ordenadas) throw new Error('Caché de galería vacía');
        aplicar(ordenadas);
      });
  }

  function cargarGaleria() {
    if (!window.fetch) return;

    var rutaApi = 'api/v1.php?r=' + encodeURIComponent('contenido/galeria');

    fetch(rutaApi, { cache: 'no-store' })
      .then(function (respuesta) {
        if (!respuesta.ok) throw new Error('No se pudo consultar la galería');
        return respuesta.json();
      })
      .then(function (json) {
        var ordenadas = ordenarPorSlot(json.datos, 'imagen');
        if (!ordenadas) throw new Error('La API no devolvió los 4 slots');
        aplicar(ordenadas);
      })
      .catch(function () {
        /* Sin conexión: se usa la caché real; si no hay caché, quedan las imágenes iniciales. */
        cargarCache().catch(function () {});
      });
  }

  /* ------------------------- Visor ampliado ------------------------- */

  var lightbox = document.getElementById('lightbox');
  var imagenLb = document.getElementById('lightboxImagen');
  var tituloLb = document.getElementById('lightboxTitulo');
  var textoLb = document.getElementById('lightboxTexto');
  var cuentaLb = document.getElementById('lightboxCuenta');
  var indiceActivo = 0;
  var disparador = null;

  function actualizarLightbox() {
    var dato = datos[indiceActivo] || IMAGENES_INICIALES[0];
    if (imagenLb) {
      imagenLb.removeAttribute('data-respaldo');
      imagenLb.src = dato.archivo;
      imagenLb.alt = dato.titulo + ' — EMARI';
    }
    if (tituloLb) tituloLb.textContent = dato.titulo;
    if (textoLb) textoLb.textContent = dato.texto;
    if (cuentaLb) cuentaLb.textContent = (indiceActivo + 1) + ' de ' + datos.length;
  }

  function abrirLightbox(indice, boton) {
    if (!lightbox) return;
    indiceActivo = (indice + datos.length) % datos.length;
    disparador = boton || document.activeElement;
    actualizarLightbox();
    lightbox.hidden = false;
    document.body.classList.add('sin-scroll');
    var cerrarBtn = lightbox.querySelector('[data-cerrar-lightbox]');
    if (cerrarBtn) cerrarBtn.focus();
  }

  function cerrarLightbox() {
    if (!lightbox || lightbox.hidden) return;
    lightbox.hidden = true;
    document.body.classList.remove('sin-scroll');
    if (disparador && typeof disparador.focus === 'function') disparador.focus();
  }

  function moverLightbox(paso) {
    indiceActivo = (indiceActivo + paso + datos.length) % datos.length;
    actualizarLightbox();
  }

  function enfocablesLightbox() {
    if (!lightbox) return [];
    return Array.prototype.slice.call(
      lightbox.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')
    ).filter(function (el) {
      return !el.disabled && el.offsetParent !== null;
    });
  }

  items.forEach(function (item, indice) {
    var boton = item.querySelector('[data-ampliar]');
    if (!boton) return;
    boton.addEventListener('click', function () {
      abrirLightbox(indice, boton);
    });

    var imagen = item.querySelector('img');
    if (imagen) {
      imagen.addEventListener('error', function () {
        if (imagen.getAttribute('data-respaldo')) return;
        imagen.setAttribute('data-respaldo', '1');
        imagen.src = IMAGENES_INICIALES[indice].archivo;
      });
    }
  });

  if (lightbox) {
    lightbox.addEventListener('click', function (evento) {
      if (evento.target === lightbox) cerrarLightbox();
    });

    var cerrarBtn = lightbox.querySelector('[data-cerrar-lightbox]');
    if (cerrarBtn) cerrarBtn.addEventListener('click', cerrarLightbox);

    var anteriorBtn = lightbox.querySelector('[data-anterior]');
    if (anteriorBtn) anteriorBtn.addEventListener('click', function () {
      moverLightbox(-1);
    });

    var siguienteBtn = lightbox.querySelector('[data-siguiente]');
    if (siguienteBtn) siguienteBtn.addEventListener('click', function () {
      moverLightbox(1);
    });

    if (imagenLb) {
      imagenLb.addEventListener('error', function () {
        if (imagenLb.getAttribute('data-respaldo')) return;
        imagenLb.setAttribute('data-respaldo', '1');
        imagenLb.src = IMAGENES_INICIALES[indiceActivo].archivo;
      });
    }

    document.addEventListener('keydown', function (evento) {
      if (lightbox.hidden) return;

      if (evento.key === 'Escape') {
        evento.preventDefault();
        cerrarLightbox();
        return;
      }
      if (evento.key === 'ArrowLeft') {
        evento.preventDefault();
        moverLightbox(-1);
        return;
      }
      if (evento.key === 'ArrowRight') {
        evento.preventDefault();
        moverLightbox(1);
        return;
      }
      if (evento.key === 'Tab') {
        var lista = enfocablesLightbox();
        if (!lista.length) return;
        var primero = lista[0];
        var ultimo = lista[lista.length - 1];
        if (evento.shiftKey && document.activeElement === primero) {
          evento.preventDefault();
          ultimo.focus();
        } else if (!evento.shiftKey && document.activeElement === ultimo) {
          evento.preventDefault();
          primero.focus();
        }
      }
    });
  }

  cargarGaleria();
})();
