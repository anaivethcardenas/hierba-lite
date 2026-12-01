/* ==========================================================================
   HIERBALITE - Cliente autenticado + sincronización real
   --------------------------------------------------------------------------
   * Usa la API v1 con la misma cookie HIERBALITE_SESS y CSRF.
   * Las escrituras se encolan en IndexedDB y se replayean con POST /sync.
   * Sin red: quedan pendientes; con red: se envían una sola vez (UUID v4).
   ========================================================================== */

(function () {
  'use strict';

  var API = window.HL_API_BASE || 'api/v1.php?r=';
  var csrf = '';
  var usuario = null;
  var productos = [];
  var sincronizando = false;

  function nodo(id) { return document.getElementById(id); }

  function escapar(valor) {
    return String(valor === null || valor === undefined ? '' : valor)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function mensaje(id, texto, tipo) {
    var caja = nodo(id);
    if (!caja) return;
    caja.textContent = texto;
    caja.className = 'cliente-mensaje' + (tipo ? ' cliente-mensaje--' + tipo : '');
    caja.hidden = !texto;
  }

  function avisar(texto) {
    if (typeof window.avisar === 'function') {
      window.avisar('HIERBALITE', texto, 'ok');
    } else {
      console.log('[HIERBALITE] ' + texto);
    }
  }

  async function renovarCsrf() {
    var datos = await api('csrf');
    csrf = String(datos.csrf_token || '');
    return csrf;
  }

  async function api(ruta, metodo, cuerpo) {
    var verbo = metodo || 'GET';
    var opciones = {
      method: verbo,
      credentials: 'same-origin',
      headers: {}
    };

    if (verbo !== 'GET' && verbo !== 'HEAD') {
      if (!csrf) await renovarCsrf();
      opciones.headers['X-CSRF-Token'] = csrf;
    }
    if (cuerpo !== undefined) {
      opciones.headers['Content-Type'] = 'application/json';
      opciones.body = JSON.stringify(cuerpo);
    }

    /* El router lee $_GET['r'] y los filtros como parametros separados:
       'catalogo?limite=50' -> '?r=catalogo&limite=50'. */
    var partes = String(ruta).split('?');
    var url = API + encodeURIComponent(partes[0]);
    if (partes.length > 1 && partes[1]) url += '&' + partes[1];

    var respuesta = await fetch(url, opciones);
    var json;
    try {
      json = await respuesta.json();
    } catch (error) {
      throw new Error('El servidor no devolvió JSON (HTTP ' + respuesta.status + ').');
    }
    if (!respuesta.ok || json.ok === false) {
      var error = new Error((json.error && json.error.mensaje) || ('HTTP ' + respuesta.status));
      error.codigo = json.error && json.error.codigo;
      error.estado = respuesta.status;
      throw error;
    }
    return json.datos;
  }

  async function registrar(nombre, email, clave) {
    await renovarCsrf();
    await api('auth/register', 'POST', {
      nombre: nombre,
      email: email,
      password: clave,
      password_confirmacion: clave
    });
    return entrar(email, clave);
  }

  async function entrar(email, clave) {
    await renovarCsrf();
    var datos = await api('auth/login', 'POST', { email: email, password: clave });
    usuario = datos.usuario;
    await renovarCsrf();
    await cargarDatos();
    return usuario;
  }

  async function salir() {
    try {
      await api('auth/logout', 'POST', {});
    } catch (error) {
      /* Se cierra la vista local aunque la sesión ya hubiera caducado. */
    }
    usuario = null;
    await renovarCsrf();
    pintarSesion();
  }

  async function perfil() {
    usuario = await api('me');
    return usuario;
  }

  async function cargarCatalogo() {
    var datos = await api('catalogo?limite=50');
    productos = Array.isArray(datos) ? datos : [];
    var lista = nodo('catalogoCliente');
    var selector = nodo('campoSolicitudProducto');

    if (lista) {
      lista.innerHTML = productos.length
        ? productos.map(function (p) {
            return '<li><strong>' + escapar(p.nombre) + '</strong> · ' + escapar(p.categoria || '') +
              ' · ' + escapar(p.precio) + (p.destacado ? ' · destacado' : '') + '</li>';
          }).join('')
        : '<li>No hay productos activos en este momento.</li>';
    }
    if (selector) {
      var actual = selector.value;
      selector.innerHTML = '<option value="">Sin producto concreto</option>' + productos.map(function (p) {
        return '<option value="' + escapar(p.id) + '">' + escapar(p.nombre) + '</option>';
      }).join('');
      if (actual) selector.value = actual;
    }
    return productos;
  }

  async function cargarNotificaciones() {
    var datos = await api('notificaciones');
    var lista = nodo('notificacionesCliente');
    if (!lista) return;
    lista.innerHTML = datos.length
      ? datos.map(function (n) {
          var boton = n.leida
            ? '<span class="cliente-etiqueta">leída</span>'
            : '<button class="boton boton--mini" type="button" data-leer="' + escapar(n.id) + '">Marcar leída</button>';
          return '<li><strong>' + escapar(n.titulo) + '</strong><br>' + escapar(n.cuerpo) +
            '<br><small>' + escapar(n.created_at) + '</small> ' + boton + '</li>';
        }).join('')
      : '<li>No tienes notificaciones.</li>';
  }

  async function cargarSolicitudes() {
    var datos = await api('solicitudes/mias');
    var lista = nodo('solicitudesCliente');
    if (!lista) return;
    lista.innerHTML = datos.length
      ? datos.map(function (s) {
          return '<li>#' + escapar(s.id) + ' · ' + escapar(s.tipo) + ' · <strong>' +
            escapar(s.estado) + '</strong><br>' + escapar(s.mensaje) +
            '<br><small>' + escapar(s.created_at) + '</small></li>';
        }).join('')
      : '<li>Aún no has enviado solicitudes.</li>';
  }

  async function cargarDatos() {
    try {
      await perfil();
      await Promise.all([cargarNotificaciones(), cargarSolicitudes()]);
    } catch (error) {
      if (error.estado === 401) usuario = null;
      else throw error;
    }
    pintarSesion();
    await actualizarEstadoSync();
  }

  function pintarSesion() {
    var acceso = nodo('clienteAcceso');
    var perfilCaja = nodo('clientePerfil');
    var nombre = nodo('perfilNombre');
    var correo = nodo('perfilCorreo');
    var rol = nodo('perfilRol');

    if (acceso) acceso.hidden = Boolean(usuario);
    if (perfilCaja) perfilCaja.hidden = !usuario;
    if (nombre) nombre.textContent = usuario ? usuario.nombre : '';
    if (correo) correo.textContent = usuario ? usuario.email : '';
    if (rol) rol.textContent = usuario ? usuario.rol : '';
    if (usuario) {
      var campoNombre = nodo('campoPerfilNombre');
      var campoTelefono = nodo('campoPerfilTelefono');
      var campoDireccion = nodo('campoPerfilDireccion');
      if (campoNombre) campoNombre.value = usuario.nombre || '';
      if (campoTelefono) campoTelefono.value = usuario.telefono || '';
      if (campoDireccion) campoDireccion.value = usuario.direccion || '';
    }
  }

  async function actualizarEstadoSync() {
    var caja = nodo('estadoSyncCliente');
    if (!caja || !window.HierbaSync) return;
    try {
      var conteo = await window.HierbaSync.contar();
      caja.textContent = navigator.onLine
        ? conteo.pendientes + ' pendiente(s) · ' + conteo.confirmadas + ' confirmada(s)'
        : 'Sin conexión · ' + conteo.pendientes + ' pendiente(s) se enviarán al volver la red';
      caja.className = 'cliente-mensaje' + (conteo.pendientes ? ' cliente-mensaje--info' : ' cliente-mensaje--ok');
      return conteo;
    } catch (error) {
      caja.textContent = 'IndexedDB no disponible: ' + error.message;
      caja.className = 'cliente-mensaje cliente-mensaje--error';
      return null;
    }
  }

  async function encolarSolicitud(payload) {
    var operacion = {
      idempotencia: window.HierbaSync.uuid(),
      operacion: 'solicitud.crear',
      entidad: 'solicitudes',
      payload: payload,
      creado: new Date().toISOString()
    };
    await window.HierbaSync.encolar(operacion);
    await actualizarEstadoSync();

    if (navigator.onLine) {
      await sincronizar();
    } else {
      avisar('Solicitud guardada en el dispositivo. Se enviará al recuperar la conexión.');
    }
    return operacion;
  }

  async function marcarNotificacion(id) {
    await window.HierbaSync.encolar({
      idempotencia: window.HierbaSync.uuid(),
      operacion: 'notificacion.leer',
      entidad: 'notificaciones',
      payload: { id: Number(id) },
      creado: new Date().toISOString()
    });
    await actualizarEstadoSync();
    if (navigator.onLine) await sincronizar();
  }

  async function sincronizar() {
    if (sincronizando) return { omitido: true };
    if (!window.HierbaSync) throw new Error('Falta el módulo IndexedDB.');

    var pendientes = await window.HierbaSync.pendientes();
    if (!pendientes.length) {
      await actualizarEstadoSync();
      return { enviadas: 0, pendientes: 0 };
    }
    if (!navigator.onLine) {
      await actualizarEstadoSync();
      return { enviadas: 0, pendientes: pendientes.length, sinRed: true };
    }
    if (!usuario) {
      try {
        await perfil();
      } catch (error) {
        await actualizarEstadoSync();
        return { enviadas: 0, pendientes: pendientes.length, sinSesion: true };
      }
    }

    sincronizando = true;
    try {
      await renovarCsrf();
      var lote = pendientes.slice(0, 50).map(function (op) {
        return {
          idempotencia: op.idempotencia,
          operacion: op.operacion,
          entidad: op.entidad,
          payload: op.payload
        };
      });
      var datos = await api('sync', 'POST', { operaciones: lote });
      var resultados = Array.isArray(datos.resultados) ? datos.resultados : [];
      var confirmadas = 0;
      var duplicados = 0;
      var errores = 0;

      for (var i = 0; i < resultados.length; i += 1) {
        var r = resultados[i];
        if (r.estado === 'confirmada') {
          await window.HierbaSync.confirmar(r.idempotencia, r.entidad_id);
          confirmadas += 1;
          if (r.duplicado === true) duplicados += 1;
        } else {
          await window.HierbaSync.marcarError(r.idempotencia, r.mensaje || 'No se pudo confirmar.');
          errores += 1;
        }
      }
      await actualizarEstadoSync();
      await Promise.all([cargarNotificaciones(), cargarSolicitudes()]);
      return {
        enviadas: confirmadas,
        duplicados: duplicados,
        errores: errores,
        pendientes: await window.HierbaSync.contar()
      };
    } finally {
      sincronizando = false;
    }
  }

  function conectarFormularios() {
    var loginForm = nodo('formLoginCliente');
    if (loginForm) {
      loginForm.addEventListener('submit', async function (evento) {
        evento.preventDefault();
        mensaje('mensajeAccesoCliente', 'Entrando…', 'info');
        try {
          await entrar(nodo('campoLoginEmail').value, nodo('campoLoginClave').value);
          mensaje('mensajeAccesoCliente', 'Sesión iniciada.', 'ok');
          avisar('Sesión iniciada: ya puedes enviar solicitudes.');
        } catch (error) {
          mensaje('mensajeAccesoCliente', error.message, 'error');
        }
      });
    }

    var registroForm = nodo('formRegistroCliente');
    if (registroForm) {
      registroForm.addEventListener('submit', async function (evento) {
        evento.preventDefault();
        mensaje('mensajeAccesoCliente', 'Creando cuenta…', 'info');
        try {
          await registrar(
            nodo('campoRegistroNombre').value,
            nodo('campoRegistroEmail').value,
            nodo('campoRegistroClave').value
          );
          mensaje('mensajeAccesoCliente', 'Cuenta creada y sesión iniciada.', 'ok');
          avisar('Bienvenida a HIERBALITE.');
        } catch (error) {
          mensaje('mensajeAccesoCliente', error.message, 'error');
        }
      });
    }

    var salir = nodo('btnSalirCliente');
    if (salir) salir.addEventListener('click', async function () {
      await salir();
      mensaje('mensajeAccesoCliente', 'Sesión cerrada.', 'ok');
    });

    var perfilForm = nodo('formPerfilCliente');
    if (perfilForm) {
      perfilForm.addEventListener('submit', async function (evento) {
        evento.preventDefault();
        mensaje('mensajePerfilCliente', 'Guardando perfil…', 'info');
        try {
          await api('me', 'PUT', {
            nombre: nodo('campoPerfilNombre').value,
            telefono: nodo('campoPerfilTelefono').value,
            direccion: nodo('campoPerfilDireccion').value
          });
          await perfil();
          pintarSesion();
          mensaje('mensajePerfilCliente', 'Perfil guardado en MySQL.', 'ok');
        } catch (error) {
          mensaje('mensajePerfilCliente', error.message, 'error');
        }
      });
    }

    var solicitudForm = nodo('formSolicitudCliente');
    if (solicitudForm) {
      solicitudForm.addEventListener('submit', async function (evento) {
        evento.preventDefault();
        mensaje('mensajeSolicitudCliente', 'Registrando solicitud…', 'info');
        if (!usuario) {
          mensaje('mensajeSolicitudCliente', 'Entra con tu cuenta para enviar la solicitud.', 'error');
          return;
        }
        try {
          var payload = {
            tipo: nodo('campoSolicitudTipo').value,
            producto_id: nodo('campoSolicitudProducto').value,
            cantidad: nodo('campoSolicitudCantidad').value,
            mensaje: nodo('campoSolicitudMensaje').value,
            direccion_entrega: nodo('campoSolicitudDireccion').value
          };
          var op = await encolarSolicitud(payload);
          mensaje('mensajeSolicitudCliente', navigator.onLine
            ? 'Solicitud enviada al servidor (idempotencia ' + op.idempotencia.slice(0, 8) + '…).'
            : 'Solicitud pendiente en este dispositivo; se enviará al volver la red.', 'ok');
        } catch (error) {
          mensaje('mensajeSolicitudCliente', error.message, 'error');
        }
      });
    }

    var sincronizarBoton = nodo('btnSincronizarCliente');
    if (sincronizarBoton) {
      sincronizarBoton.addEventListener('click', async function () {
        mensaje('mensajeSolicitudCliente', 'Sincronizando…', 'info');
        try {
          var resultado = await sincronizar();
          mensaje('mensajeSolicitudCliente', resultado.sinRed
            ? 'Sin conexión: quedan ' + resultado.pendientes + ' operaciones pendientes.'
            : 'Enviadas ' + resultado.enviadas + ', errores ' + (resultado.errores || 0) + '.', 'ok');
        } catch (error) {
          mensaje('mensajeSolicitudCliente', error.message, 'error');
        }
      });
    }

    var listaNotas = nodo('notificacionesCliente');
    if (listaNotas) {
      listaNotas.addEventListener('click', async function (evento) {
        var boton = evento.target.closest('[data-leer]');
        if (!boton) return;
        try {
          await marcarNotificacion(boton.getAttribute('data-leer'));
          await cargarNotificaciones();
        } catch (error) {
          avisar('No se pudo marcar la notificación: ' + error.message);
        }
      });
    }
  }

  async function iniciar() {
    if (!nodo('mi-cuenta')) return;
    conectarFormularios();
    try {
      await renovarCsrf();
      await cargarCatalogo();
      await cargarDatos();
    } catch (error) {
      mensaje('mensajeAccesoCliente', 'No se pudo conectar con la API: ' + error.message, 'error');
      await actualizarEstadoSync();
    }
    window.addEventListener('online', function () {
      sincronizar().then(function (resultado) {
        if (resultado.enviadas) avisar(resultado.enviadas + ' operación(es) sincronizada(s).');
      }).catch(function (error) {
        console.warn('[HIERBALITE] Replay fallido:', error);
      });
    });
    window.addEventListener('offline', actualizarEstadoSync);
  }

  window.HierbaCliente = {
    iniciar: iniciar,
    api: api,
    renovarCsrf: renovarCsrf,
    registrar: registrar,
    entrar: entrar,
    salir: salir,
    perfil: perfil,
    catalogo: cargarCatalogo,
    notificaciones: cargarNotificaciones,
    solicitudes: cargarSolicitudes,
    encolarSolicitud: encolarSolicitud,
    marcarNotificacion: marcarNotificacion,
    sincronizar: sincronizar,
    estado: actualizarEstadoSync
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { iniciar(); });
  } else {
    iniciar();
  }
})();
