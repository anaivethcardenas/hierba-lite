<?php
declare(strict_types=1);

/**
 * HIERBALITE · Panel de administración protegido (Etapa 4).
 *
 * Usa la MISMA sesión HIERBALITE_SESS y el mismo token CSRF que la API v1.
 * El rol se comprueba en el servidor; todas las escrituras van a MySQL vía API.
 * La subida de imágenes se procesa aquí (multipart) y devuelve solo la ruta.
 */

$raiz = dirname(__DIR__);
require_once $raiz . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1-soporte.php';
$pdo = require $raiz . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

hlit_iniciar_sesion();
$csrf = hlit_csrf();
$accion = (string)($_POST['accion'] ?? '');

function hl_json_respuesta(array $datos, int $estado = 200): void
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ------------------------- Subida de imágenes ------------------------- */

if ($accion === 'subir-imagen') {
    $usuarioSubida = hlit_usuario_actual($pdo);
    $tokenEnviado = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? ''));
    if (!$usuarioSubida || $usuarioSubida['rol'] !== 'admin' || !hash_equals($csrf, $tokenEnviado)) {
        hl_json_respuesta(['ok' => false, 'error' => 'Sesión o CSRF inválidos.'], 403);
    }

    $archivo = $_FILES['imagen'] ?? null;
    $slot = hlit_entero($_POST['slot'] ?? null);
    if (!is_array($archivo) || !in_array($slot, [1, 2, 3, 4], true)) {
        hl_json_respuesta(['ok' => false, 'error' => 'Falta la imagen o el slot no es válido.'], 400);
    }
    if ((int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        hl_json_respuesta(['ok' => false, 'error' => 'No se pudo recibir la imagen.'], 400);
    }
    $tamaño = (int)($archivo['size'] ?? 0);
    if ($tamaño <= 0 || $tamaño > 5 * 1024 * 1024) {
        hl_json_respuesta(['ok' => false, 'error' => 'La imagen debe pesar menos de 5 MB.'], 400);
    }
    $tmp = (string)($archivo['tmp_name'] ?? '');
    $info = $tmp !== '' && is_uploaded_file($tmp) ? @getimagesize($tmp) : false;
    $extensiones = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $tipo = is_array($info) ? (int)($info[2] ?? 0) : 0;
    if (!isset($extensiones[$tipo])) {
        hl_json_respuesta(['ok' => false, 'error' => 'Usa una imagen JPG, PNG o WebP válida.'], 400);
    }
    if ((int)($info[0] ?? 0) < 400 || (int)($info[1] ?? 0) < 300) {
        hl_json_respuesta(['ok' => false, 'error' => 'La imagen debe medir al menos 400 × 300 píxeles.'], 400);
    }

    $carpeta = $raiz . DIRECTORY_SEPARATOR . 'galeria';
    if (!is_dir($carpeta) && !@mkdir($carpeta, 0775, true) && !is_dir($carpeta)) {
        hl_json_respuesta(['ok' => false, 'error' => 'No se pudo crear la carpeta galeria.'], 500);
    }
    $nombre = 'emari-' . $slot . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $extensiones[$tipo];
    if (!@move_uploaded_file($tmp, $carpeta . DIRECTORY_SEPARATOR . $nombre)) {
        hl_json_respuesta(['ok' => false, 'error' => 'No se pudo guardar la imagen.'], 500);
    }
    @chmod($carpeta . DIRECTORY_SEPARATOR . $nombre, 0644);
    hl_json_respuesta(['ok' => true, 'archivo' => 'galeria/' . $nombre], 201);
}

/* ------------------------- Acceso y roles ------------------------- */

$usuario = hlit_usuario_actual($pdo);
$esAdmin = $usuario !== null && $usuario['rol'] === 'admin';
$errorAcceso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $accion === 'login') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $errorAcceso = 'Token CSRF no válido. Recarga la página e inténtalo de nuevo.';
    } else {
        $email = hlit_email($_POST['email'] ?? '');
        $consulta = $pdo->prepare(
            'SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id
             WHERE u.email = :email LIMIT 1'
        );
        $consulta->execute([':email' => $email ?? '']);
        $candidato = $consulta->fetch();
        $valido = $email !== null && is_array($candidato)
            && (int)$candidato['activo'] === 1
            && $candidato['rol'] === 'admin'
            && password_verify((string)($_POST['clave'] ?? ''), (string)$candidato['password_hash']);

        if ($valido) {
            session_regenerate_id(true);
            $_SESSION['usuario_id'] = (int)$candidato['id'];
            header('Location: hierbalite.php');
            exit;
        }
        $errorAcceso = 'Credenciales incorrectas o cuenta sin permisos de administrador.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $accion === 'logout') {
    if (hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        header('Location: hierbalite.php');
        exit;
    }
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $esAdmin ? 'Panel HIERBALITE' : 'Acceso al panel' ?> · Hierba Lite</title>
  <style>
    :root{
      --hoja:#3f6b4f;--claro:#7ba05b;--sauz:#9caf88;--papel:#f4f6ec;--crema:#fdfdf7;
      --miel:#d99a4e;--tinta:#2c3a2e;--texto:#4a5a4c;--borde:#e2e8d8;--rojo:#a33;
      --titulo:"Century Gothic","Futura","Segoe UI",sans-serif;--cuerpo:"Trebuchet MS","Segoe UI",Arial,sans-serif;
    }
    *{box-sizing:border-box}
    body{margin:0;font-family:var(--cuerpo);color:var(--texto);line-height:1.5;background:
      radial-gradient(620px 420px at 96% 4%,rgba(156,175,136,.35),transparent 65%),
      radial-gradient(620px 420px at 2% 96%,rgba(217,154,78,.16),transparent 65%),var(--papel);min-height:100vh}
    a{color:var(--hoja)}
    .top{position:sticky;top:0;z-index:20;background:rgba(253,253,247,.94);border-bottom:1px solid var(--borde);backdrop-filter:blur(12px)}
    .top__inner{max-width:1240px;margin:0 auto;padding:13px 24px;display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap}
    .brand{font-family:var(--titulo);font-size:1.05rem;font-weight:700;letter-spacing:2.4px;text-transform:uppercase;text-decoration:none;color:var(--tinta);line-height:1.2}
    .brand b{color:var(--claro)}
    .brand small{display:block;margin-top:3px;font-family:var(--cuerpo);font-size:.6rem;font-weight:400;letter-spacing:1.8px;color:#6d7f63}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 15px;border-radius:999px;border:2px solid var(--hoja);background:transparent;color:var(--hoja);font-family:var(--titulo);font-size:.72rem;font-weight:700;letter-spacing:.6px;cursor:pointer;text-decoration:none;transition:.18s ease;white-space:nowrap}
    .btn:hover{background:var(--hoja);color:#fff;transform:translateY(-1px)}
    .btn:focus-visible{outline:3px solid var(--miel);outline-offset:3px}
    .btn--primary{background:linear-gradient(120deg,var(--hoja),var(--claro));border-color:transparent;color:#fff}
    .btn--soft{background:#eef4e3;border-color:#c9d8b8;color:#33543c}
    .btn--small{padding:6px 11px;font-size:.66rem}
    .inline-form{margin:0}
    .session{font-size:.72rem;letter-spacing:.5px;color:#6d7f63}
    .wrap{max-width:1240px;margin:0 auto;padding:30px 22px 54px}
    .eyebrow{margin:0 0 6px;font-family:var(--titulo);font-size:.7rem;font-weight:700;letter-spacing:3px;text-transform:uppercase;color:var(--miel)}
    h1{font-family:var(--titulo);font-size:clamp(1.6rem,3.4vw,2.3rem);line-height:1.12;color:var(--tinta);margin:0 0 8px}
    h2{font-family:var(--titulo);font-size:1.15rem;color:var(--tinta);margin:0 0 12px}
    .intro{max-width:800px;margin:0 0 18px}
    .tabs{display:flex;gap:8px;flex-wrap:wrap;margin:18px 0 20px}
    .tabs .activo{background:var(--hoja);color:#fff}
    .flash{margin:12px 0;padding:11px 15px;border-radius:14px;font-size:.87rem;font-weight:700;border:1px solid transparent}
    .flash--ok{background:#e8f2dc;border-color:#b9d49b;color:#2f5c3e}
    .flash--error{background:#f9e5dc;border-color:#e7b6a0;color:#8a3f24}
    .card{background:var(--crema);border:1px solid var(--borde);border-radius:22px;padding:18px;box-shadow:0 12px 30px rgba(74,90,76,.08);margin-bottom:18px}
    .rejilla{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
    .metrica{background:#eef4e3;border:1px solid #c9d8b8;border-radius:18px;padding:16px}
    .metrica strong{display:block;font-family:var(--titulo);font-size:1.9rem;color:var(--hoja)}
    .metrica span{font-size:.75rem;text-transform:uppercase;letter-spacing:1px;color:#6d7f63}
    .campo{display:block;font-family:var(--titulo);font-size:.68rem;font-weight:700;letter-spacing:.7px;text-transform:uppercase;color:var(--hoja);margin-bottom:10px}
    .campo input,.campo select,.campo textarea{display:block;width:100%;margin-top:4px;padding:9px 12px;border:2px solid var(--sauz);border-radius:12px;background:#fff;color:var(--tinta);font-family:var(--cuerpo);font-size:.88rem;font-weight:400;letter-spacing:0;text-transform:none}
    .campo input:focus,.campo select:focus,.campo textarea:focus{outline:none;border-color:var(--hoja);box-shadow:0 0 0 4px rgba(63,107,79,.12)}
    .campo textarea{resize:vertical;min-height:62px}
    .form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0 12px;align-items:end}
    .tabla-wrap{overflow-x:auto;margin-top:16px}
    table{width:100%;border-collapse:collapse;font-size:.82rem;min-width:620px}
    th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--borde);vertical-align:middle}
    th{font-family:var(--titulo);font-size:.67rem;text-transform:uppercase;letter-spacing:.9px;color:#6d7f63}
    td input,td select{width:100%;min-width:80px;padding:6px 8px;border:1px solid var(--sauz);border-radius:9px;font-family:var(--cuerpo);font-size:.8rem;background:#fff;color:var(--tinta)}
    .acciones{display:flex;gap:6px;flex-wrap:wrap}
    .login-card{width:min(430px,100%);margin:32px auto;background:var(--crema);border:1px solid var(--borde);border-radius:26px;padding:32px 28px;box-shadow:0 24px 60px rgba(74,90,76,.14)}
    .login-card h1{font-size:1.7rem}
    .login-card .btn{width:100%;margin-top:4px;padding:12px}
    .nota{margin:14px 0 0;padding:11px 14px;border-radius:12px;background:#fbf6e9;border:1px solid #e8d8b8;color:#74603e;font-size:.78rem}
    .pie{margin-top:26px;font-size:.75rem;color:#7d8c76}
    @media(max-width:700px){.top__inner{padding:11px 14px}.wrap{padding:22px 14px 40px}.session{display:none}th,td{padding:7px 6px}}
  </style>
</head>
<body>
  <header class="top">
    <div class="top__inner">
      <a class="brand" href="../index.html">Hierba <b>Lite</b><small>Panel HIERBALITE</small></a>
      <?php if ($esAdmin): ?>
        <div class="session">Sesión: <?= htmlspecialchars((string)$usuario['nombre'], ENT_QUOTES, 'UTF-8') ?> · administrador</div>
        <div>
          <a class="btn btn--soft" href="../index.html" target="_blank" rel="noopener">Ver sitio ↗</a>
          <form method="post" class="inline-form">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="accion" value="logout">
            <button class="btn" type="submit">Cerrar sesión</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  </header>

  <main class="wrap">
  <?php if (!$esAdmin): ?>
    <section class="login-card">
      <p class="eyebrow">Acceso privado</p>
      <h1>Panel de administración</h1>
      <p class="intro">Usa tu cuenta de <strong>administrador HIERBALITE</strong>. El acceso se valida en el servidor con la misma sesión de la API.</p>
      <?php if ($errorAcceso !== ''): ?>
        <p class="flash flash--error" role="alert"><?= htmlspecialchars($errorAcceso, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
      <?php if ($usuario !== null): ?>
        <p class="nota">Has iniciado sesión como <?= htmlspecialchars((string)$usuario['email'], ENT_QUOTES, 'UTF-8') ?>, pero tu rol no permite entrar aquí. Cierra sesión en la app y entra con una cuenta de administrador.</p>
      <?php else: ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="accion" value="login">
          <label class="campo">Correo electrónico
            <input type="email" name="email" required autofocus autocomplete="username" placeholder="admin@hierbalite.test">
          </label>
          <label class="campo">Contraseña
            <input type="password" name="clave" required autocomplete="current-password">
          </label>
          <button class="btn btn--primary" type="submit">Entrar al panel</button>
        </form>
      <?php endif; ?>
      <p class="nota">Las credenciales de administrador se crean en el entorno de despliegue; no hay contraseñas fijas en el repositorio.</p>
    </section>
  <?php else: ?>
    <p class="eyebrow">Panel protegido · HIERBALITE</p>
    <h1>Administración</h1>
    <p class="intro">Usuarios, catálogo, solicitudes, contenido y auditoría. Cada cambio se escribe en <strong>MySQL</strong> a través de la API v1 y queda registrado.</p>

    <nav class="tabs" aria-label="Secciones del panel">
      <?php
      $secciones = [
        'resumen' => 'Resumen', 'usuarios' => 'Usuarios', 'productos' => 'Productos y servicios',
        'categorias' => 'Categorías', 'solicitudes' => 'Solicitudes', 'galeria' => 'Galería EMARI',
        'notificaciones' => 'Notificaciones', 'auditoria' => 'Auditoría', 'seguridad' => 'Mi cuenta'
      ];
      foreach ($secciones as $clave => $etiqueta): ?>
        <button class="btn btn--small" type="button" data-seccion="<?= htmlspecialchars($clave, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($etiqueta, ENT_QUOTES, 'UTF-8') ?></button>
      <?php endforeach; ?>
    </nav>

    <p class="flash flash--ok" id="estado" role="status" hidden></p>
    <div id="contenido" aria-live="polite"></div>
    <p class="pie">HIERBALITE · EMARI · Panel protegido con HIERBALITE_SESS + CSRF + rol admin.</p>
  <?php endif; ?>
  </main>

  <?php if ($esAdmin): ?>
    <script>
      window.HL_CSRF = <?= json_encode($csrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
      (function () {
        'use strict';

        var base = '../api/v1.php?r=';
        var csrf = window.HL_CSRF;
        var contenido = document.getElementById('contenido');
        var estado = document.getElementById('estado');
        var botones = document.querySelectorAll('[data-seccion]');
        var seccion = new URLSearchParams(window.location.search).get('seccion') || 'resumen';

        var ORIGINAL_GALERIA = [
          { titulo: 'Tés e infusiones', texto: 'Preparaciones artesanales con hierbas seleccionadas para acompañar tus mañanas y tus noches.', imagen: 'galeria/emari-1.svg' },
          { titulo: 'Hierbas naturales', texto: 'Romero, lavanda, manzanilla y más, conservadas con cuidado para que disfrutes todo su aroma.', imagen: 'galeria/emari-2.svg' },
          { titulo: 'Nuestro espacio', texto: 'Un rincón cálido pensado para descubrir nuevos sabores y llevarte lo mejor de EMARI.', imagen: 'galeria/emari-3.svg' },
          { titulo: 'Pedidos y entregas', texto: 'Preparamos tu pedido con dedicación para que recibas tus productos favoritos donde los necesites.', imagen: 'galeria/emari-4.svg' }
        ];

        function esc(valor) {
          return String(valor === null || valor === undefined ? '' : valor).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
          });
        }

        function aviso(texto, tipo) {
          estado.textContent = texto;
          estado.className = 'flash ' + (tipo === 'ok' ? 'flash--ok' : 'flash--error');
          estado.hidden = false;
        }

        function api(ruta, metodo, cuerpo) {
          var opciones = { method: metodo || 'GET', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf } };
          if (cuerpo !== undefined) {
            opciones.headers['Content-Type'] = 'application/json';
            opciones.body = JSON.stringify(cuerpo);
          }
          return fetch(base + encodeURIComponent(ruta), opciones).then(function (respuesta) {
            return respuesta.json().then(function (json) {
              if (!respuesta.ok || json.ok === false) {
                throw new Error((json.error && json.error.mensaje) || ('HTTP ' + respuesta.status));
              }
              return json.datos;
            });
          });
        }

        function tabla(cabeceras, filas) {
          var html = '<div class="tabla-wrap"><table><thead><tr>';
          cabeceras.forEach(function (c) { html += '<th>' + esc(c) + '</th>'; });
          html += '</tr></thead><tbody>';
          filas.forEach(function (fila) {
            html += '<tr>';
            fila.forEach(function (celda) { html += '<td>' + celda + '</td>'; });
            html += '</tr>';
          });
          return html + '</tbody></table></div>';
        }

        function sich(fn) { return function () { Promise.resolve(fn()).catch(function (e) { aviso(e.message, 'error'); }); }; }

        /* ------------------------------ Resumen ------------------------------ */
        function verResumen() {
          return Promise.all([
            api('admin/usuarios'), api('admin/productos'), api('admin/solicitudes'), api('admin/auditoria')
          ]).then(function (datos) {
            var pendientes = datos[2].filter(function (s) { return s.estado === 'pendiente'; }).length;
            contenido.innerHTML = '<section class="card"><h2>Datos de la operación</h2><div class="rejilla">' +
              '<div class="metrica"><strong>' + datos[0].length + '</strong><span>Usuarios</span></div>' +
              '<div class="metrica"><strong>' + datos[1].length + '</strong><span>Productos/servicios</span></div>' +
              '<div class="metrica"><strong>' + datos[2].length + '</strong><span>Solicitudes (' + pendientes + ' pendientes)</span></div>' +
              '<div class="metrica"><strong>' + datos[3].length + '</strong><span>Acciones auditadas</span></div>' +
              '</div></section>';
          });
        }

        /* ------------------------------ Usuarios ----------------------------- */
        function verUsuarios() {
          return api('admin/usuarios').then(function (lista) {
            var filas = lista.map(function (u) {
              return [
                esc(u.id), esc(u.nombre), esc(u.email), esc(u.rol),
                '<select data-rol="' + esc(u.id) + '"><option value="1"' + (u.rol === 'cliente' ? ' selected' : '') + '>cliente</option><option value="2"' + (u.rol === 'admin' ? ' selected' : '') + '>admin</option></select>',
                '<select data-activo="' + esc(u.id) + '"><option value="1"' + (u.activo ? ' selected' : '') + '>activo</option><option value="0"' + (!u.activo ? ' selected' : '') + '>inactivo</option></select>',
                '<button class="btn btn--small" type="button" data-guardar-usuario="' + esc(u.id) + '">Guardar</button>'
              ];
            });
            contenido.innerHTML = '<section class="card"><h2>Nuevo usuario</h2><form data-form="usuario-crear"><div class="form-grid">' +
              '<label class="campo">Nombre<input name="nombre" required maxlength="100"></label>' +
              '<label class="campo">Correo<input name="email" type="email" required></label>' +
              '<label class="campo">Contraseña<input name="password" type="password" minlength="8" required></label>' +
              '<label class="campo">Rol<select name="rol_id"><option value="1">cliente</option><option value="2">admin</option></select></label>' +
              '</div><button class="btn btn--primary" type="submit" style="margin-top:12px">Crear usuario</button></form>' +
              tabla(['ID', 'Nombre', 'Correo', 'Rol', 'Cambiar rol', 'Estado', ''], filas) + '</section>';
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-guardar-usuario]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var id = boton.getAttribute('data-guardar-usuario');
                return api('admin/usuarios/' + id, 'PATCH', {
                  rol_id: Number(contenido.querySelector('[data-rol="' + id + '"]').value),
                  activo: contenido.querySelector('[data-activo="' + id + '"]').value === '1'
                }).then(function () { aviso('Usuario ' + id + ' actualizado.', 'ok'); return verUsuarios(); });
              }));
            });
          });
        }

        /* ------------------------- Productos y categorías --------------------- */
        function verProductos() {
          return Promise.all([api('admin/productos'), api('admin/categorias')]).then(function (datos) {
            var productos = datos[0], categorias = datos[1];
            var opciones = categorias.map(function (c) { return '<option value="' + esc(c.id) + '">' + esc(c.nombre) + '</option>'; }).join('');
            var filas = productos.map(function (p) {
              return [
                esc(p.id), esc(p.nombre), esc(p.categoria),
                '<input type="number" step="0.01" min="0" value="' + esc(p.precio) + '" data-precio="' + esc(p.id) + '">',
                '<input type="number" min="0" value="' + esc(p.stock) + '" data-stock="' + esc(p.id) + '">',
                '<select data-p-activo="' + esc(p.id) + '"><option value="1"' + (p.activo ? ' selected' : '') + '>activo</option><option value="0"' + (!p.activo ? ' selected' : '') + '>inactivo</option></select>',
                '<button class="btn btn--small" type="button" data-guardar-producto="' + esc(p.id) + '">Guardar</button>'
              ];
            });
            contenido.innerHTML = '<section class="card"><h2>Nuevo producto o servicio</h2><form data-form="producto-crear"><div class="form-grid">' +
              '<label class="campo">Categoría<select name="categoria_id">' + opciones + '</select></label>' +
              '<label class="campo">Nombre<input name="nombre" required maxlength="120"></label>' +
              '<label class="campo">Slug<input name="slug" required pattern="[a-z0-9-]+"></label>' +
              '<label class="campo">Tipo<select name="tipo"><option value="producto">producto</option><option value="servicio">servicio</option></select></label>' +
              '<label class="campo">Precio<input name="precio" type="number" step="0.01" min="0" value="0"></label>' +
              '<label class="campo">Stock<input name="stock" type="number" min="0" value="0"></label>' +
              '<label class="campo">Imagen (ruta)<input name="imagen" placeholder="galeria/emari-2.svg"></label>' +
              '</div><label class="campo">Descripción<textarea name="descripcion" maxlength="2000"></textarea></label>' +
              '<button class="btn btn--primary" type="submit">Crear</button></form>' +
              tabla(['ID', 'Nombre', 'Categoría', 'Precio', 'Stock', 'Estado', ''], filas) + '</section>';
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-guardar-producto]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var id = boton.getAttribute('data-guardar-producto');
                return api('admin/productos/' + id, 'PATCH', {
                  precio: contenido.querySelector('[data-precio="' + id + '"]').value,
                  stock: Number(contenido.querySelector('[data-stock="' + id + '"]').value),
                  activo: contenido.querySelector('[data-p-activo="' + id + '"]').value === '1'
                }).then(function () { aviso('Producto ' + id + ' actualizado.', 'ok'); return verProductos(); });
              }));
            });
          });
        }

        function verCategorias() {
          return api('admin/categorias').then(function (lista) {
            var filas = lista.map(function (c) {
              return [
                esc(c.id), esc(c.nombre), esc(c.slug),
                '<input value="' + esc(c.descripcion || '') + '" data-cat-desc="' + esc(c.id) + '">',
                '<select data-cat-activo="' + esc(c.id) + '"><option value="1"' + (c.activo ? ' selected' : '') + '>activo</option><option value="0"' + (!c.activo ? ' selected' : '') + '>inactivo</option></select>',
                '<button class="btn btn--small" type="button" data-guardar-cat="' + esc(c.id) + '">Guardar</button>'
              ];
            });
            contenido.innerHTML = '<section class="card"><h2>Categorías</h2><form data-form="categoria-crear"><div class="form-grid">' +
              '<label class="campo">Nombre<input name="nombre" required maxlength="80"></label>' +
              '<label class="campo">Slug<input name="slug" required pattern="[a-z0-9-]+"></label>' +
              '<label class="campo">Descripción<input name="descripcion" maxlength="255"></label>' +
              '</div><button class="btn btn--primary" type="submit" style="margin-top:12px">Crear categoría</button></form>' +
              tabla(['ID', 'Nombre', 'Slug', 'Descripción', 'Estado', ''], filas) + '</section>';
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-guardar-cat]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var id = boton.getAttribute('data-guardar-cat');
                return api('admin/categorias/' + id, 'PATCH', {
                  descripcion: contenido.querySelector('[data-cat-desc="' + id + '"]').value,
                  activo: contenido.querySelector('[data-cat-activo="' + id + '"]').value === '1'
                }).then(function () { aviso('Categoría ' + id + ' actualizada.', 'ok'); return verCategorias(); });
              }));
            });
          });
        }

        /* ----------------------------- Solicitudes --------------------------- */
        function verSolicitudes(estado) {
          var ruta = 'admin/solicitudes' + (estado ? '?estado=' + encodeURIComponent(estado) : '');
          return api(ruta).then(function (lista) {
            var filas = lista.map(function (s) {
              var opciones = ['pendiente', 'en_proceso', 'atendida', 'cancelada'].map(function (e) {
                return '<option value="' + e + '"' + (s.estado === e ? ' selected' : '') + '>' + e + '</option>';
              }).join('');
              return [
                esc(s.id), esc(s.cliente || '—'), esc(s.email || '—'), esc(s.tipo), esc(s.mensaje),
                '<select data-sol-estado="' + esc(s.id) + '">' + opciones + '</select>',
                '<button class="btn btn--small" type="button" data-guardar-sol="' + esc(s.id) + '">Actualizar</button>'
              ];
            });
            contenido.innerHTML = '<section class="card"><h2>Solicitudes de clientes</h2>' +
              '<form data-form="filtrar-sol"><label class="campo">Filtrar por estado<select name="estado">' +
              '<option value="">Todas</option><option value="pendiente">pendiente</option><option value="en_proceso">en_proceso</option>' +
              '<option value="atendida">atendida</option><option value="cancelada">cancelada</option></select></label>' +
              '<button class="btn btn--small" type="submit">Filtrar</button></form>' +
              tabla(['ID', 'Cliente', 'Correo', 'Tipo', 'Mensaje', 'Estado', ''], filas) + '</section>';
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-guardar-sol]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var id = boton.getAttribute('data-guardar-sol');
                var sel = contenido.querySelector('[data-sol-estado="' + id + '"]');
                return api('admin/solicitudes/' + id, 'PATCH', { estado: sel.value })
                  .then(function () { aviso('Solicitud ' + id + ' actualizada y cliente notificado.', 'ok'); return verSolicitudes(estado); });
              }));
            });
          });
        }

        /* ------------------------------- Galería ----------------------------- */
        function verGaleria() {
          return api('admin/galeria').then(function (lista) {
            var tarjetas = lista.map(function (f) {
              var slot = Number(f.slot);
              var original = ORIGINAL_GALERIA[slot - 1];
              return '<article class="card"><h2>Imagen ' + esc(slot) + '</h2>' +
                '<form data-form="galeria" data-slot="' + esc(slot) + '"><div class="form-grid">' +
                '<label class="campo">Título<input name="titulo" maxlength="80" required value="' + esc(f.titulo) + '"></label>' +
                '<label class="campo">Imagen (ruta)<input name="imagen" maxlength="255" required value="' + esc(f.imagen) + '"></label>' +
                '</div><label class="campo">Texto<textarea name="texto" maxlength="220" required>' + esc(f.texto) + '</textarea></label>' +
                '<div class="acciones"><button class="btn btn--primary btn--small" type="submit">Guardar en MySQL</button>' +
                '<button class="btn btn--small" type="button" data-restaurar="' + esc(slot) + '">Restaurar original</button></div></form>' +
                '<label class="campo" style="margin-top:12px">Subir imagen JPG/PNG/WebP (máx. 5 MB)' +
                '<input type="file" accept="image/jpeg,image/png,image/webp" data-archivo="' + esc(slot) + '"></label>' +
                '<button class="btn btn--small" type="button" data-subir="' + esc(slot) + '">Subir y usar esta imagen</button>' +
                '<p class="pie">Original: ' + esc(original.imagen) + '</p></article>';
            }).join('');
            contenido.innerHTML = tarjetas;

            Array.prototype.forEach.call(contenido.querySelectorAll('form[data-form="galeria"]'), function (form) {
              form.addEventListener('submit', sich(function (evento) {
                evento.preventDefault();
                var slot = Number(form.getAttribute('data-slot'));
                var datos = new FormData(form);
                return api('admin/galeria', 'PUT', {
                  slot: slot, titulo: datos.get('titulo'), texto: datos.get('texto'), imagen: datos.get('imagen')
                }).then(function () { aviso('Galería actualizada; caché offline regenerada.', 'ok'); return verGaleria(); });
              }));
            });
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-restaurar]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var slot = Number(boton.getAttribute('data-restaurar'));
                var original = ORIGINAL_GALERIA[slot - 1];
                return api('admin/galeria', 'PUT', {
                  slot: slot, titulo: original.titulo, texto: original.texto, imagen: original.imagen
                }).then(function () { aviso('Ilustración original restaurada.', 'ok'); return verGaleria(); });
              }));
            });
            Array.prototype.forEach.call(contenido.querySelectorAll('[data-subir]'), function (boton) {
              boton.addEventListener('click', sich(function () {
                var slot = boton.getAttribute('data-subir');
                var entrada = contenido.querySelector('[data-archivo="' + slot + '"]');
                if (!entrada || !entrada.files || !entrada.files[0]) throw new Error('Selecciona una imagen primero.');
                var datos = new FormData();
                datos.append('accion', 'subir-imagen');
                datos.append('csrf', csrf);
                datos.append('slot', slot);
                datos.append('imagen', entrada.files[0]);
                return fetch('hierbalite.php', {
                  method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf }, body: datos
                }).then(function (r) { return r.json(); }).then(function (json) {
                  if (!json.ok) throw new Error(json.error || 'No se pudo subir la imagen.');
                  var form = contenido.querySelector('form[data-slot="' + slot + '"]');
                  form.elements.imagen.value = json.archivo;
                  aviso('Imagen subida. Recuerda pulsar «Guardar en MySQL».', 'ok');
                });
              }));
            });
          });
        }

        /* --------------------------- Notificaciones -------------------------- */
        function verNotificaciones() {
          return api('admin/usuarios').then(function (lista) {
            var opciones = lista.filter(function (u) { return u.rol === 'cliente'; }).map(function (u) {
              return '<option value="' + esc(u.id) + '">' + esc(u.email) + '</option>';
            }).join('');
            contenido.innerHTML = '<section class="card"><h2>Enviar aviso a clientes</h2>' +
              '<form data-form="notificacion"><div class="form-grid">' +
              '<label class="campo">Destinatario<select name="usuario_id"><option value="">Todos los clientes activos</option>' + opciones + '</select></label>' +
              '<label class="campo">Tipo<input name="tipo" value="info" maxlength="30"></label>' +
              '</div><label class="campo">Título<input name="titulo" required maxlength="150"></label>' +
              '<label class="campo">Mensaje<textarea name="cuerpo" required maxlength="2000"></textarea></label>' +
              '<button class="btn btn--primary" type="submit">Enviar notificación</button></form></section>';
          });
        }

        /* ------------------------------ Auditoría ---------------------------- */
        function verAuditoria() {
          return api('admin/auditoria').then(function (lista) {
            var filas = lista.map(function (a) {
              return [
                esc(a.id), esc(a.usuario || '—'), esc(a.accion), esc(a.entidad || '—'),
                esc(a.entidad_id || '—'), esc(a.ip || '—'), esc(a.created_at)
              ];
            });
            contenido.innerHTML = '<section class="card"><h2>Últimas 100 acciones</h2>' +
              tabla(['ID', 'Usuario', 'Acción', 'Entidad', 'ID entidad', 'IP', 'Fecha'], filas) + '</section>';
          });
        }

        /* ------------------------------ Mi cuenta ---------------------------- */
        function verSeguridad() {
          contenido.innerHTML = '<section class="card"><h2>Cambiar mi contraseña</h2>' +
            '<form data-form="password" style="max-width:520px">' +
            '<label class="campo">Contraseña actual<input name="actual" type="password" required autocomplete="current-password"></label>' +
            '<label class="campo">Nueva contraseña<input name="nueva" type="password" minlength="8" required autocomplete="new-password"></label>' +
            '<label class="campo">Repetir nueva<input name="nueva_confirmacion" type="password" minlength="8" required autocomplete="new-password"></label>' +
            '<button class="btn btn--primary" type="submit">Actualizar contraseña</button></form></section>';
        }

        var vistas = {
          resumen: verResumen, usuarios: verUsuarios, productos: verProductos,
          categorias: verCategorias, solicitudes: verSolicitudes, galeria: verGaleria,
          notificaciones: verNotificaciones, auditoria: verAuditoria, seguridad: verSeguridad
        };

        function mostrar(nombre) {
          seccion = Object.prototype.hasOwnProperty.call(vistas, nombre) ? nombre : 'resumen';
          Array.prototype.forEach.call(botones, function (b) {
            b.className = 'btn btn--small' + (b.getAttribute('data-seccion') === seccion ? ' activo' : '');
          });
          var url = new URL(window.location.href);
          url.searchParams.set('seccion', seccion);
          window.history.replaceState(null, '', url);
          estado.hidden = true;
          return vistas[seccion]();
        }

        Array.prototype.forEach.call(botones, function (b) {
          b.addEventListener('click', sich(function () { return mostrar(b.getAttribute('data-seccion')); }));
        });

        contenido.addEventListener('submit', sich(function (evento) {
          var form = evento.target;
          var tipo = form.getAttribute('data-form');
          if (!tipo) return;
          evento.preventDefault();
          var d = new FormData(form);
          var promesa;

          if (tipo === 'usuario-crear') {
            promesa = api('admin/usuarios', 'POST', {
              nombre: d.get('nombre'), email: d.get('email'), password: d.get('password'), rol_id: Number(d.get('rol_id'))
            }).then(function () { return verUsuarios(); });
          } else if (tipo === 'producto-crear') {
            var cuerpo = {
              categoria_id: Number(d.get('categoria_id')), nombre: d.get('nombre'), slug: d.get('slug'),
              tipo: d.get('tipo'), descripcion: d.get('descripcion'), precio: d.get('precio'),
              stock: Number(d.get('stock')), imagen: d.get('imagen') || null, activo: true
            };
            promesa = api('admin/productos', 'POST', cuerpo).then(function () { return verProductos(); });
          } else if (tipo === 'categoria-crear') {
            promesa = api('admin/categorias', 'POST', {
              nombre: d.get('nombre'), slug: d.get('slug'), descripcion: d.get('descripcion')
            }).then(function () { return verCategorias(); });
          } else if (tipo === 'filtrar-sol') {
            promesa = verSolicitudes(d.get('estado'));
          } else if (tipo === 'notificacion') {
            var uid = d.get('usuario_id');
            var cuerpoNota = {
              titulo: d.get('titulo'), cuerpo: d.get('cuerpo'), tipo: d.get('tipo'),
              todos_clientes: uid === ''
            };
            if (uid !== '') cuerpoNota.usuario_id = Number(uid);
            promesa = api('admin/notificaciones', 'POST', cuerpoNota).then(function (r) {
              aviso('Notificaciones enviadas: ' + r.enviadas, 'ok');
            });
          } else if (tipo === 'password') {
            promesa = api('me/password', 'POST', {
              actual: d.get('actual'), nueva: d.get('nueva'), nueva_confirmacion: d.get('nueva_confirmacion')
            }).then(function () { form.reset(); });
          }

          if (!promesa) return;
          return promesa.then(function () {
            if (tipo !== 'notificacion' && tipo !== 'password') aviso('Cambio guardado correctamente.', 'ok');
            else if (tipo === 'password') aviso('Contraseña actualizada.', 'ok');
          });
        }));

        mostrar(seccion).catch(function (e) { aviso(e.message, 'error'); });
      })();
    </script>
  <?php endif; ?>
</body>
</html>
