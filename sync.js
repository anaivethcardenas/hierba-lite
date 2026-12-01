/* ==========================================================================
   HIERBALITE - Persistencia offline real (IndexedDB)
   --------------------------------------------------------------------------
   * respuestas: copias de respuestas REALES del servidor, con fecha.
   * outbox:     operaciones pendientes con idempotencia UUID v4.
   * Ningún dato de ejemplo se inventa aquí: si no hay copia guardada, la
   * interfaz lo dice y la escritura queda pendiente hasta volver a tener red.
   ========================================================================== */

(function () {
  'use strict';

  var NOMBRE = 'hierbalite-offline';
  var VERSION = 1;
  var conexion = null;

  var OPERACIONES = ['solicitud.crear', 'notificacion.leer'];
  var ENTIDADES = ['solicitudes', 'notificaciones'];
  var UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    var bytes = new Uint8Array(16);
    if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var i = 0; i < 16; i += 1) bytes[i] = Math.floor(Math.random() * 256);
    }
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    var hex = Array.prototype.map.call(bytes, function (b) {
      return ('0' + b.toString(16)).slice(-2);
    }).join('');
    return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' +
      hex.slice(16, 20) + '-' + hex.slice(20);
  }

  function abrir() {
    if (!('indexedDB' in window)) {
      return Promise.reject(new Error('Este navegador no admite IndexedDB.'));
    }
    if (conexion) return Promise.resolve(conexion);

    return new Promise(function (resolver, rechazar) {
      var peticion = indexedDB.open(NOMBRE, VERSION);

      peticion.onupgradeneeded = function () {
        var db = peticion.result;
        if (!db.objectStoreNames.contains('respuestas')) {
          db.createObjectStore('respuestas', { keyPath: 'clave' });
        }
        if (!db.objectStoreNames.contains('outbox')) {
          var almacen = db.createObjectStore('outbox', { keyPath: 'idempotencia' });
          almacen.createIndex('estado', 'estado', { unique: false });
        }
      };

      peticion.onsuccess = function () {
        conexion = peticion.result;
        conexion.onversionchange = function () {
          conexion.close();
          conexion = null;
        };
        resolver(conexion);
      };
      peticion.onerror = function () {
        rechazar(peticion.error || new Error('No se pudo abrir IndexedDB.'));
      };
    });
  }

  function operar(almacen, modo, accion) {
    return abrir().then(function (db) {
      return new Promise(function (resolver, rechazar) {
        var transaccion = db.transaction(almacen, modo);
        var objeto = transaccion.objectStore(almacen);
        var resultado;

        var peticion = accion(objeto);
        if (peticion) {
          peticion.onsuccess = function () { resultado = peticion.result; };
        }
        transaccion.oncomplete = function () { resolver(resultado); };
        transaccion.onerror = function () {
          rechazar(transaccion.error || new Error('Error al acceder a IndexedDB.'));
        };
        transaccion.onabort = function () {
          rechazar(transaccion.error || new Error('La operación IndexedDB se abortó.'));
        };
      });
    });
  }

  /* Solo se guarda lo que vino en una respuesta real del servidor. */
  function guardarRespuesta(clave, datos) {
    if (!clave || datos === undefined || datos === null) {
      return Promise.reject(new Error('Falta la clave o los datos de la respuesta.'));
    }
    var registro = {
      clave: String(clave),
      datos: datos,
      guardado: new Date().toISOString()
    };
    return operar('respuestas', 'readwrite', function (almacen) {
      return almacen.put(registro);
    }).then(function () { return registro; });
  }

  function leerRespuesta(clave) {
    return operar('respuestas', 'readonly', function (almacen) {
      return almacen.get(String(clave));
    }).then(function (registro) { return registro || null; });
  }

  function encolar(operacion) {
    var op = operacion || {};
    if (!UUID_V4.test(String(op.idempotencia || ''))) {
      return Promise.reject(new Error('La operación necesita un UUID v4 de idempotencia.'));
    }
    if (OPERACIONES.indexOf(op.operacion) === -1 || ENTIDADES.indexOf(op.entidad) === -1 ||
        !op.payload || typeof op.payload !== 'object') {
      return Promise.reject(new Error('Operación, entidad o payload no válidos.'));
    }

    var registro = {
      idempotencia: String(op.idempotencia),
      operacion: String(op.operacion),
      entidad: String(op.entidad),
      payload: op.payload,
      creado: new Date().toISOString(),
      estado: 'pendiente',
      intentos: 0,
      ultimo_error: null,
      entidad_id: null,
      confirmado: null
    };
    return operar('outbox', 'readwrite', function (almacen) {
      return almacen.put(registro);
    }).then(function () { return registro; });
  }

  /* Incluye errores: se reintentan en el siguiente replay. */
  function pendientes() {
    return operar('outbox', 'readonly', function (almacen) {
      return almacen.getAll();
    }).then(function (lista) {
      return (lista || []).filter(function (op) {
        return op.estado !== 'confirmada';
      }).sort(function (a, b) {
        return String(a.creado).localeCompare(String(b.creado));
      });
    });
  }

  function confirmar(idempotencia, entidadId) {
    return operar('outbox', 'readwrite', function (almacen) {
      return almacen.get(String(idempotencia));
    }).then(function (registro) {
      if (!registro) return null;
      registro.estado = 'confirmada';
      registro.entidad_id = entidadId === undefined || entidadId === null ? null : String(entidadId);
      registro.confirmado = new Date().toISOString();
      registro.ultimo_error = null;
      return operar('outbox', 'readwrite', function (almacen) {
        return almacen.put(registro);
      }).then(function () { return registro; });
    });
  }

  function marcarError(idempotencia, mensaje) {
    return operar('outbox', 'readwrite', function (almacen) {
      return almacen.get(String(idempotencia));
    }).then(function (registro) {
      if (!registro) return null;
      registro.estado = 'error';
      registro.intentos = Number(registro.intentos || 0) + 1;
      registro.ultimo_error = String(mensaje || 'Error desconocido').slice(0, 250);
      return operar('outbox', 'readwrite', function (almacen) {
        return almacen.put(registro);
      }).then(function () { return registro; });
    });
  }

  function eliminar(idempotencia) {
    return operar('outbox', 'readwrite', function (almacen) {
      return almacen.delete(String(idempotencia));
    });
  }

  function contar() {
    return operar('outbox', 'readonly', function (almacen) {
      return almacen.getAll();
    }).then(function (lista) {
      var confirmadas = 0;
      var pendientesCount = 0;
      (lista || []).forEach(function (op) {
        if (op.estado === 'confirmada') confirmadas += 1;
        else pendientesCount += 1;
      });
      return { pendientes: pendientesCount, confirmadas: confirmadas };
    });
  }

  /* Utilidad de pruebas: deja la base local vacía. */
  function limpiarTodo() {
    return Promise.all([
      operar('outbox', 'readwrite', function (almacen) { return almacen.clear(); }),
      operar('respuestas', 'readwrite', function (almacen) { return almacen.clear(); })
    ]);
  }

  window.HierbaSync = {
    abrir: abrir,
    uuid: uuid,
    guardarRespuesta: guardarRespuesta,
    leerRespuesta: leerRespuesta,
    encolar: encolar,
    pendientes: pendientes,
    confirmar: confirmar,
    marcarError: marcarError,
    eliminar: eliminar,
    contar: contar,
    limpiarTodo: limpiarTodo
  };
})();
