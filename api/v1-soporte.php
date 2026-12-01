<?php
declare(strict_types=1);

/**
 * HIERBALITE API v1 — Funciones compartidas.
 * Ningún secreto se imprime ni se envía al navegador.
 */

function hlit_iniciar_sesion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';

    session_name('HIERBALITE_SESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function hlit_request_id(): string
{
    return bin2hex(random_bytes(8));
}

function hlit_json(array $datos, int $estado = 200): void
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    if (!isset($datos['request_id'])) {
        $datos['request_id'] = hlit_request_id();
    }

    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function hlit_error(string $codigo, string $mensaje, int $estado, array $campos = []): void
{
    $error = ['codigo' => $codigo, 'mensaje' => $mensaje];
    if ($campos) {
        $error['campos'] = $campos;
    }
    hlit_json(['ok' => false, 'error' => $error], $estado);
}

function hlit_metodo(string ...$permitidos): void
{
    $actual = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($actual, $permitidos, true)) {
        header('Allow: ' . implode(', ', $permitidos));
        hlit_error('METODO_NO_PERMITIDO', 'Método HTTP no permitido para esta ruta.', 405);
    }
}

function hlit_body(): array
{
    $crudo = file_get_contents('php://input');
    if ($crudo === false || trim($crudo) === '') {
        return [];
    }
    $datos = json_decode($crudo, true);
    if (!is_array($datos)) {
        hlit_error('JSON_INVALIDO', 'El cuerpo debe ser un objeto JSON válido.', 400);
    }
    return $datos;
}

function hlit_csrf(): string
{
    hlit_iniciar_sesion();
    return (string)$_SESSION['csrf_token'];
}

function hlit_verificar_csrf(): void
{
    hlit_iniciar_sesion();
    $cabecera = '';
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $cabecera = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
    } elseif (function_exists('getallheaders')) {
        foreach (getallheaders() as $nombre => $valor) {
            if (strcasecmp($nombre, 'X-CSRF-Token') === 0) {
                $cabecera = (string)$valor;
                break;
            }
        }
    }
    if ($cabecera === '' || !hash_equals((string)$_SESSION['csrf_token'], $cabecera)) {
        hlit_error('CSRF_INVALIDO', 'Token CSRF ausente o inválido. Consulta /csrf.', 403);
    }
}

function hlit_usuario_actual(PDO $pdo): ?array
{
    hlit_iniciar_sesion();
    $id = isset($_SESSION['usuario_id']) ? (int)$_SESSION['usuario_id'] : 0;
    if ($id <= 0) {
        return null;
    }

    $consulta = $pdo->prepare(
        'SELECT u.id, u.nombre, u.email, u.telefono, u.direccion, u.activo, r.nombre AS rol
         FROM usuarios u JOIN roles r ON r.id = u.rol_id
         WHERE u.id = :id LIMIT 1'
    );
    $consulta->execute([':id' => $id]);
    $usuario = $consulta->fetch();
    if (!$usuario || (int)$usuario['activo'] !== 1) {
        return null;
    }
    return $usuario;
}

function hlit_requerir_sesion(PDO $pdo): array
{
    $usuario = hlit_usuario_actual($pdo);
    if (!$usuario) {
        hlit_error('NO_AUTENTICADO', 'Debes iniciar sesión para usar esta función.', 401);
    }
    return $usuario;
}

function hlit_requerir_admin(PDO $pdo): array
{
    $usuario = hlit_requerir_sesion($pdo);
    if ($usuario['rol'] !== 'admin') {
        hlit_error('PROHIBIDO', 'Esta función requiere permisos de administrador.', 403);
    }
    return $usuario;
}

function hlit_limpiar($valor, int $max): string
{
    $texto = is_scalar($valor) ? (string)$valor : '';
    $texto = preg_replace('/[\x00-\x1F\x7F]/u', '', $texto) ?? '';
    return trim(mb_substr($texto, 0, $max, 'UTF-8'));
}

function hlit_email($valor): ?string
{
    $texto = hlit_limpiar($valor, 190);
    if ($texto === '' || filter_var($texto, FILTER_VALIDATE_EMAIL) === false) {
        return null;
    }
    return strtolower($texto);
}

function hlit_entero($valor): ?int
{
    if (is_int($valor)) {
        return $valor;
    }
    if (is_string($valor) && preg_match('/^-?\d+$/', trim($valor)) === 1) {
        return (int)trim($valor);
    }
    return null;
}

function hlit_validar_clave($valor, $confirmacion): array
{
    $campos = [];
    $clave = is_string($valor) ? $valor : '';
    $confirmar = is_string($confirmacion) ? $confirmacion : '';

    $longitud = strlen($clave);
    if ($longitud < 8 || $longitud > 72) {
        $campos['password'] = 'La contraseña debe tener entre 8 y 72 caracteres.';
    }
    if ($clave !== $confirmar) {
        $campos['password_confirmacion'] = 'Las contraseñas no coinciden.';
    }
    return [$clave, $campos];
}

function hlit_validar_registro(array $datos): array
{
    $campos = [];
    $nombre = hlit_limpiar($datos['nombre'] ?? '', 100);
    $email = hlit_email($datos['email'] ?? '');
    [$clave, $erroresClave] = hlit_validar_clave(
        $datos['password'] ?? '',
        $datos['password_confirmacion'] ?? ''
    );

    if (mb_strlen($nombre, 'UTF-8') < 2) {
        $campos['nombre'] = 'Escribe un nombre de al menos 2 caracteres.';
    }
    if ($email === null) {
        $campos['email'] = 'Correo electrónico no válido.';
    }
    $campos = array_merge($campos, $erroresClave);

    return [
        'datos' => ['nombre' => $nombre, 'email' => $email, 'password' => $clave],
        'campos' => $campos,
    ];
}

function hlit_validar_login(array $datos): array
{
    $campos = [];
    $email = hlit_email($datos['email'] ?? '');
    $clave = is_string($datos['password'] ?? null) ? (string)$datos['password'] : '';
    if ($email === null) {
        $campos['email'] = 'Correo electrónico no válido.';
    }
    if ($clave === '') {
        $campos['password'] = 'Escribe tu contraseña.';
    }
    return ['datos' => ['email' => $email, 'password' => $clave], 'campos' => $campos];
}

function hlit_validar_perfil(array $datos, bool $parcial = true): array
{
    $campos = [];
    $resultado = [];

    if (!$parcial || array_key_exists('nombre', $datos)) {
        $nombre = hlit_limpiar($datos['nombre'] ?? '', 100);
        if (mb_strlen($nombre, 'UTF-8') < 2) {
            $campos['nombre'] = 'El nombre debe tener al menos 2 caracteres.';
        }
        $resultado['nombre'] = $nombre;
    }
    if (array_key_exists('telefono', $datos)) {
        $telefono = hlit_limpiar($datos['telefono'] ?? '', 25);
        if ($telefono !== '' && preg_match('/^[0-9+()\-\s]+$/', $telefono) !== 1) {
            $campos['telefono'] = 'Usa solo números, espacios y los signos + ( ) -.';
        }
        $resultado['telefono'] = $telefono === '' ? null : $telefono;
    }
    if (array_key_exists('direccion', $datos)) {
        $resultado['direccion'] = hlit_limpiar($datos['direccion'] ?? '', 255) ?: null;
    }
    return ['datos' => $resultado, 'campos' => $campos];
}

function hlit_validar_password(array $datos): array
{
    $campos = [];
    $actual = is_string($datos['actual'] ?? null) ? (string)$datos['actual'] : '';
    [$nueva, $errores] = hlit_validar_clave(
        $datos['nueva'] ?? '',
        $datos['nueva_confirmacion'] ?? ''
    );
    if ($actual === '') {
        $campos['actual'] = 'Escribe tu contraseña actual.';
    }
    foreach ($errores as $clave => $mensaje) {
        $campos[$clave === 'password' ? 'nueva' : 'nueva_confirmacion'] = $mensaje;
    }
    return ['datos' => ['actual' => $actual, 'nueva' => $nueva], 'campos' => $campos];
}

function hlit_validar_solicitud(array $datos, PDO $pdo): array
{
    $campos = [];
    $tipo = hlit_limpiar($datos['tipo'] ?? 'pedido', 20);
    if (!in_array($tipo, ['pedido', 'contacto', 'sugerencia'], true)) {
        $campos['tipo'] = 'Tipo no válido. Usa pedido, contacto o sugerencia.';
    }

    $productoId = null;
    if (isset($datos['producto_id']) && $datos['producto_id'] !== '') {
        $productoId = hlit_entero($datos['producto_id']);
        if ($productoId === null || $productoId <= 0) {
            $campos['producto_id'] = 'Producto no válido.';
        } else {
            $consulta = $pdo->prepare('SELECT id FROM productos WHERE id = :id AND activo = 1 LIMIT 1');
            $consulta->execute([':id' => $productoId]);
            if (!$consulta->fetchColumn()) {
                $campos['producto_id'] = 'El producto no existe o no está disponible.';
            }
        }
    }

    $cantidad = hlit_entero($datos['cantidad'] ?? 1);
    if ($cantidad === null || $cantidad < 1 || $cantidad > 99) {
        $campos['cantidad'] = 'La cantidad debe estar entre 1 y 99.';
    }

    $mensaje = hlit_limpiar($datos['mensaje'] ?? '', 2000);
    if (mb_strlen($mensaje, 'UTF-8') < 1) {
        $campos['mensaje'] = 'Escribe un mensaje.';
    }

    return [
        'datos' => [
            'tipo' => $tipo,
            'producto_id' => $productoId,
            'cantidad' => $cantidad ?? 1,
            'mensaje' => $mensaje,
            'direccion_entrega' => hlit_limpiar($datos['direccion_entrega'] ?? '', 255) ?: null,
        ],
        'campos' => $campos,
    ];
}

function hlit_validar_sync(array $datos): array
{
    $campos = [];
    $operaciones = $datos['operaciones'] ?? null;
    if (!is_array($operaciones) || count($operaciones) < 1 || count($operaciones) > 50) {
        $campos['operaciones'] = 'Envía entre 1 y 50 operaciones.';
        return ['datos' => [], 'campos' => $campos];
    }

    $normalizadas = [];
    foreach ($operaciones as $indice => $op) {
        if (!is_array($op)) {
            $campos['operaciones'] = 'Cada operación debe ser un objeto.';
            continue;
        }
        $idempotencia = hlit_limpiar($op['idempotencia'] ?? '', 36);
        $operacion = hlit_limpiar($op['operacion'] ?? '', 80);
        $entidad = hlit_limpiar($op['entidad'] ?? '', 50);
        $payload = isset($op['payload']) && is_array($op['payload']) ? $op['payload'] : [];

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $idempotencia) !== 1) {
            $campos['operaciones.' . $indice . '.idempotencia'] = 'Se requiere un UUID v4.';
        }
        if (!in_array($operacion, ['solicitud.crear', 'notificacion.leer'], true)) {
            $campos['operaciones.' . $indice . '.operacion'] = 'Operación no soportada.';
        }
        if (!in_array($entidad, ['solicitudes', 'notificaciones'], true)) {
            $campos['operaciones.' . $indice . '.entidad'] = 'Entidad no soportada.';
        }
        $normalizadas[] = [
            'idempotencia' => $idempotencia,
            'operacion' => $operacion,
            'entidad' => $entidad,
            'payload' => $payload,
        ];
    }
    return ['datos' => $normalizadas, 'campos' => $campos];
}

function hlit_validar_push(array $datos): array
{
    $campos = [];
    $endpoint = hlit_limpiar($datos['endpoint'] ?? '', 2000);
    $claves = isset($datos['claves']) && is_array($datos['claves']) ? $datos['claves'] : [];
    $p256dh = hlit_limpiar($claves['p256dh'] ?? '', 512);
    $auth = hlit_limpiar($claves['auth'] ?? '', 512);

    $partes = parse_url($endpoint);
    $esquema = strtolower((string)($partes['scheme'] ?? ''));
    $host = strtolower((string)($partes['host'] ?? ''));
    $local = in_array($host, ['localhost', '127.0.0.1'], true);
    if (($esquema !== 'https' && !($esquema === 'http' && $local)) || $host === '') {
        $campos['endpoint'] = 'La suscripción debe usar HTTPS (o http en localhost).';
    }
    if (preg_match('/^[A-Za-z0-9_-]{10,512}$/', $p256dh) !== 1) {
        $campos['claves.p256dh'] = 'Clave pública inválida.';
    }
    if (preg_match('/^[A-Za-z0-9_-]{10,512}$/', $auth) !== 1) {
        $campos['claves.auth'] = 'Clave auth inválida.';
    }
    return [
        'datos' => ['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth],
        'campos' => $campos,
    ];
}

function hlit_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function hlit_auditoria(PDO $pdo, ?int $usuarioId, string $accion, string $entidad, ?string $entidadId, ?array $detalle = null): void
{
    $consulta = $pdo->prepare(
        'INSERT INTO auditoria (usuario_id, accion, entidad, entidad_id, detalle, ip)
         VALUES (:usuario, :accion, :entidad, :entidad_id, :detalle, :ip)'
    );
    $consulta->execute([
        ':usuario' => $usuarioId,
        ':accion' => $accion,
        ':entidad' => $entidad,
        ':entidad_id' => $entidadId,
        ':detalle' => $detalle === null ? null : json_encode($detalle, JSON_UNESCAPED_UNICODE),
        ':ip' => hlit_ip(),
    ]);
}

function hlit_notificar_admins(PDO $pdo, string $titulo, string $cuerpo, string $tipo, array $datos = []): int
{
    $consulta = $pdo->prepare(
        'SELECT u.id FROM usuarios u JOIN roles r ON r.id = u.rol_id
         WHERE r.nombre = :rol AND u.activo = 1'
    );
    $consulta->execute([':rol' => 'admin']);
    $admins = $consulta->fetchAll(PDO::FETCH_COLUMN);

    $insertar = $pdo->prepare(
        'INSERT INTO notificaciones (usuario_id, titulo, cuerpo, tipo, datos)
         VALUES (:usuario, :titulo, :cuerpo, :tipo, :datos)'
    );
    $json = $datos ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $total = 0;
    foreach ($admins as $id) {
        $insertar->execute([
            ':usuario' => (int)$id,
            ':titulo' => mb_substr($titulo, 0, 150, 'UTF-8'),
            ':cuerpo' => $cuerpo,
            ':tipo' => $tipo,
            ':datos' => $json,
        ]);
        $total++;
    }
    return $total;
}

function hlit_notificar_usuario(PDO $pdo, int $usuarioId, string $titulo, string $cuerpo, string $tipo, array $datos = []): void
{
    $insertar = $pdo->prepare(
        'INSERT INTO notificaciones (usuario_id, titulo, cuerpo, tipo, datos)
         VALUES (:usuario, :titulo, :cuerpo, :tipo, :datos)'
    );
    $insertar->execute([
        ':usuario' => $usuarioId,
        ':titulo' => mb_substr($titulo, 0, 150, 'UTF-8'),
        ':cuerpo' => $cuerpo,
        ':tipo' => $tipo,
        ':datos' => $datos ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
    ]);
}

/**
 * Inserta una solicitud. El llamador controla la transacción.
 * @return array<string,mixed>
 */
function hlit_crear_solicitud(PDO $pdo, int $usuarioId, array $datos): array
{
    $insertar = $pdo->prepare(
        'INSERT INTO solicitudes (usuario_id, tipo, producto_id, cantidad, mensaje, direccion_entrega, estado)
         VALUES (:usuario, :tipo, :producto, :cantidad, :mensaje, :direccion, :estado)'
    );
    $insertar->execute([
        ':usuario' => $usuarioId,
        ':tipo' => $datos['tipo'],
        ':producto' => $datos['producto_id'],
        ':cantidad' => $datos['cantidad'],
        ':mensaje' => $datos['mensaje'],
        ':direccion' => $datos['direccion_entrega'],
        ':estado' => 'pendiente',
    ]);
    $id = (int)$pdo->lastInsertId();

    hlit_auditoria($pdo, $usuarioId, 'solicitud.crear', 'solicitudes', (string)$id, [
        'tipo' => $datos['tipo'],
        'producto_id' => $datos['producto_id'],
    ]);
    hlit_notificar_admins(
        $pdo,
        '🌿 Nueva solicitud HIERBALITE',
        'Tipo: ' . $datos['tipo'] . '. ' . mb_substr($datos['mensaje'], 0, 120, 'UTF-8'),
        'solicitud',
        ['solicitud_id' => $id]
    );
    hlit_notificar_usuario(
        $pdo,
        $usuarioId,
        '✅ Solicitud recibida',
        'Registramos tu ' . $datos['tipo'] . ' con el folio ' . $id . '. Te avisaremos cuando sea atendida.',
        'solicitud',
        ['solicitud_id' => $id]
    );

    $consulta = $pdo->prepare(
        'SELECT id, tipo, producto_id, cantidad, mensaje, direccion_entrega, estado, created_at
         FROM solicitudes WHERE id = :id'
    );
    $consulta->execute([':id' => $id]);
    return $consulta->fetch() ?: [];
}

/** @return array<string,mixed> */
function hlit_perfil_publico(array $usuario): array
{
    return [
        'id' => (int)$usuario['id'],
        'nombre' => $usuario['nombre'],
        'email' => $usuario['email'],
        'rol' => $usuario['rol'],
        'telefono' => $usuario['telefono'] ?? null,
        'direccion' => $usuario['direccion'] ?? null,
    ];
}

/** @return array<string,mixed> */
function hlit_solicitud_publica(array $solicitud): array
{
    return [
        'id' => (int)$solicitud['id'],
        'tipo' => $solicitud['tipo'],
        'producto_id' => $solicitud['producto_id'] === null ? null : (int)$solicitud['producto_id'],
        'cantidad' => (int)$solicitud['cantidad'],
        'mensaje' => $solicitud['mensaje'],
        'direccion_entrega' => $solicitud['direccion_entrega'],
        'estado' => $solicitud['estado'],
        'created_at' => $solicitud['created_at'],
    ];
}

/** @return array<string,mixed> */
function hlit_notificacion_publica(array $notificacion): array
{
    return [
        'id' => (int)$notificacion['id'],
        'titulo' => $notificacion['titulo'],
        'cuerpo' => $notificacion['cuerpo'],
        'tipo' => $notificacion['tipo'],
        'leida' => (int)$notificacion['leida'] === 1,
        'created_at' => $notificacion['created_at'],
    ];
}

/** @return array<string,mixed> */
function hlit_producto_publico(array $producto): array
{
    return [
        'id' => (int)$producto['id'],
        'nombre' => $producto['nombre'],
        'slug' => $producto['slug'],
        'tipo' => $producto['tipo'],
        'categoria' => $producto['categoria'] ?? null,
        'descripcion' => $producto['descripcion'],
        'precio' => number_format((float)$producto['precio'], 2, '.', ''),
        'stock' => (int)$producto['stock'],
        'imagen' => $producto['imagen'],
        'destacado' => (int)$producto['destacado'] === 1,
    ];
}

/* ==========================================================================
   Validación administrativa (Etapa 4)
   ========================================================================== */

function hlit_bool($valor): ?bool
{
    if (is_bool($valor)) {
        return $valor;
    }
    if ($valor === 1 || $valor === '1' || $valor === 'true' || $valor === 'si') {
        return true;
    }
    if ($valor === 0 || $valor === '0' || $valor === 'false' || $valor === 'no') {
        return false;
    }
    return null;
}

function hlit_decimal($valor): ?string
{
    if (is_int($valor) || is_float($valor)) {
        $texto = number_format((float)$valor, 2, '.', '');
    } elseif (is_string($valor) && preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', trim($valor)) === 1) {
        $texto = number_format((float)trim($valor), 2, '.', '');
    } else {
        return null;
    }
    return (float)$texto <= 999999.99 ? $texto : null;
}

function hlit_slug($valor): ?string
{
    $texto = hlit_limpiar($valor, 120);
    return preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $texto) === 1 ? $texto : null;
}

function hlit_imagen($valor, bool $requerido = false): array
{
    $texto = hlit_limpiar($valor, 255);
    if ($texto === '') {
        return [$requerido ? null : '', $requerido ? 'La imagen es obligatoria.' : null];
    }
    if (strpos($texto, '..') !== false || preg_match('#^[a-z]+://#i', $texto) === 1 || strpos($texto, '\\') !== false) {
        return [null, 'La imagen debe ser una ruta relativa dentro del proyecto.'];
    }
    if (preg_match('#^(?:galeria|uploads|icons)/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp|svg)$#i', $texto) !== 1) {
        return [null, 'Formato de imagen no permitido (jpg, png, webp o svg).'];
    }
    return [$texto, null];
}

function hlit_validar_producto(array $datos, PDO $pdo, bool $parcial = false): array
{
    $campos = [];
    $salida = [];

    if (!$parcial || array_key_exists('nombre', $datos)) {
        $nombre = hlit_limpiar($datos['nombre'] ?? '', 120);
        if (mb_strlen($nombre, 'UTF-8') < 2) {
            $campos['nombre'] = 'El nombre debe tener al menos 2 caracteres.';
        }
        $salida['nombre'] = $nombre;
    }
    if (!$parcial || array_key_exists('slug', $datos)) {
        $slug = hlit_slug($datos['slug'] ?? '');
        if ($slug === null) {
            $campos['slug'] = 'El slug solo admite minúsculas, números y guiones.';
        }
        $salida['slug'] = $slug;
    }
    if (!$parcial || array_key_exists('categoria_id', $datos)) {
        $categoria = hlit_entero($datos['categoria_id'] ?? null);
        if ($categoria === null || $categoria <= 0) {
            $campos['categoria_id'] = 'Selecciona una categoría válida.';
        } else {
            $consulta = $pdo->prepare('SELECT id FROM categorias WHERE id = :id LIMIT 1');
            $consulta->execute([':id' => $categoria]);
            if (!$consulta->fetchColumn()) {
                $campos['categoria_id'] = 'La categoría no existe.';
            }
        }
        $salida['categoria_id'] = $categoria;
    }
    if (array_key_exists('tipo', $datos)) {
        $tipo = hlit_limpiar($datos['tipo'] ?? '', 20);
        if (!in_array($tipo, ['producto', 'servicio'], true)) {
            $campos['tipo'] = 'El tipo debe ser producto o servicio.';
        }
        $salida['tipo'] = $tipo;
    }
    if (array_key_exists('descripcion', $datos)) {
        $salida['descripcion'] = hlit_limpiar($datos['descripcion'] ?? '', 2000);
    }
    if (array_key_exists('precio', $datos)) {
        $precio = hlit_decimal($datos['precio']);
        if ($precio === null) {
            $campos['precio'] = 'Precio inválido (0.00 a 999999.99, máximo 2 decimales).';
        }
        $salida['precio'] = $precio;
    }
    if (array_key_exists('stock', $datos)) {
        $stock = hlit_entero($datos['stock'] ?? null);
        if ($stock === null || $stock < 0 || $stock > 100000) {
            $campos['stock'] = 'El stock debe estar entre 0 y 100000.';
        }
        $salida['stock'] = $stock;
    }
    if (array_key_exists('imagen', $datos)) {
        [$imagen, $error] = hlit_imagen($datos['imagen']);
        if ($error !== null) {
            $campos['imagen'] = $error;
        }
        $salida['imagen'] = $imagen;
    }
    foreach (['destacado', 'activo'] as $campo) {
        if (array_key_exists($campo, $datos)) {
            $valor = hlit_bool($datos[$campo]);
            if ($valor === null) {
                $campos[$campo] = 'Debe ser verdadero o falso.';
            }
            $salida[$campo] = $valor;
        }
    }
    return ['datos' => $salida, 'campos' => $campos];
}

function hlit_validar_categoria(array $datos, bool $parcial = false): array
{
    $campos = [];
    $salida = [];
    if (!$parcial || array_key_exists('nombre', $datos)) {
        $nombre = hlit_limpiar($datos['nombre'] ?? '', 80);
        if (mb_strlen($nombre, 'UTF-8') < 2) {
            $campos['nombre'] = 'El nombre debe tener al menos 2 caracteres.';
        }
        $salida['nombre'] = $nombre;
    }
    if (!$parcial || array_key_exists('slug', $datos)) {
        $slug = hlit_slug($datos['slug'] ?? '');
        if ($slug === null) {
            $campos['slug'] = 'Slug no válido.';
        }
        $salida['slug'] = $slug;
    }
    if (array_key_exists('descripcion', $datos)) {
        $salida['descripcion'] = hlit_limpiar($datos['descripcion'] ?? '', 255);
    }
    if (array_key_exists('activo', $datos)) {
        $activo = hlit_bool($datos['activo']);
        if ($activo === null) {
            $campos['activo'] = 'Debe ser verdadero o falso.';
        }
        $salida['activo'] = $activo;
    }
    return ['datos' => $salida, 'campos' => $campos];
}

function hlit_validar_usuario_admin(array $datos, bool $parcial = false): array
{
    $campos = [];
    $salida = [];
    if (!$parcial || array_key_exists('nombre', $datos)) {
        $nombre = hlit_limpiar($datos['nombre'] ?? '', 100);
        if (mb_strlen($nombre, 'UTF-8') < 2) {
            $campos['nombre'] = 'El nombre debe tener al menos 2 caracteres.';
        }
        $salida['nombre'] = $nombre;
    }
    if (!$parcial || array_key_exists('email', $datos)) {
        $email = hlit_email($datos['email'] ?? '');
        if ($email === null) {
            $campos['email'] = 'Correo no válido.';
        }
        $salida['email'] = $email;
    }
    if (!$parcial || array_key_exists('password', $datos)) {
        [$clave, $errores] = hlit_validar_clave(
            $datos['password'] ?? '',
            $datos['password_confirmacion'] ?? ($datos['password'] ?? '')
        );
        $campos = array_merge($campos, $errores);
        $salida['password'] = $clave;
    }
    if (array_key_exists('rol_id', $datos)) {
        $rol = hlit_entero($datos['rol_id'] ?? null);
        if (!in_array($rol, [1, 2], true)) {
            $campos['rol_id'] = 'El rol debe ser 1 (cliente) o 2 (admin).';
        }
        $salida['rol_id'] = $rol;
    }
    if (array_key_exists('activo', $datos)) {
        $activo = hlit_bool($datos['activo']);
        if ($activo === null) {
            $campos['activo'] = 'Debe ser verdadero o falso.';
        }
        $salida['activo'] = $activo;
    }
    if (array_key_exists('telefono', $datos)) {
        $salida['telefono'] = hlit_limpiar($datos['telefono'] ?? '', 25) ?: null;
    }
    if (array_key_exists('direccion', $datos)) {
        $salida['direccion'] = hlit_limpiar($datos['direccion'] ?? '', 255) ?: null;
    }
    return ['datos' => $salida, 'campos' => $campos];
}

function hlit_validar_estado_solicitud(array $datos): array
{
    $campos = [];
    $estado = hlit_limpiar($datos['estado'] ?? '', 20);
    if (!in_array($estado, ['pendiente', 'en_proceso', 'atendida', 'cancelada'], true)) {
        $campos['estado'] = 'Estado no válido.';
    }
    return ['datos' => ['estado' => $estado], 'campos' => $campos];
}

function hlit_validar_galeria(array $datos): array
{
    $campos = [];
    $slot = hlit_entero($datos['slot'] ?? null);
    if (!in_array($slot, [1, 2, 3, 4], true)) {
        $campos['slot'] = 'El slot debe estar entre 1 y 4.';
    }
    $titulo = hlit_limpiar($datos['titulo'] ?? '', 80);
    if (mb_strlen($titulo, 'UTF-8') < 2) {
        $campos['titulo'] = 'Escribe un título.';
    }
    $texto = hlit_limpiar($datos['texto'] ?? '', 220);
    if (mb_strlen($texto, 'UTF-8') < 2) {
        $campos['texto'] = 'Escribe un texto.';
    }
    [$imagen, $error] = hlit_imagen($datos['imagen'] ?? '', true);
    if ($error !== null) {
        $campos['imagen'] = $error;
    }
    return [
        'datos' => ['slot' => $slot, 'titulo' => $titulo, 'texto' => $texto, 'imagen' => $imagen],
        'campos' => $campos,
    ];
}

function hlit_validar_notificacion_admin(array $datos, PDO $pdo): array
{
    $campos = [];
    $titulo = hlit_limpiar($datos['titulo'] ?? '', 150);
    $cuerpo = hlit_limpiar($datos['cuerpo'] ?? '', 2000);
    if (mb_strlen($titulo, 'UTF-8') < 2) {
        $campos['titulo'] = 'Escribe un título.';
    }
    if (mb_strlen($cuerpo, 'UTF-8') < 2) {
        $campos['cuerpo'] = 'Escribe un mensaje.';
    }
    $tipo = hlit_limpiar($datos['tipo'] ?? 'info', 30) ?: 'info';
    $todos = hlit_bool($datos['todos_clientes'] ?? false) ?? false;
    $usuarioId = null;
    if (!$todos) {
        $usuarioId = hlit_entero($datos['usuario_id'] ?? null);
        if ($usuarioId === null || $usuarioId <= 0) {
            $campos['usuario_id'] = 'Selecciona un destinatario o marca todos los clientes.';
        } else {
            $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id AND activo = 1 LIMIT 1');
            $consulta->execute([':id' => $usuarioId]);
            if (!$consulta->fetchColumn()) {
                $campos['usuario_id'] = 'El destinatario no existe o está inactivo.';
            }
        }
    }
    return [
        'datos' => [
            'titulo' => $titulo,
            'cuerpo' => $cuerpo,
            'tipo' => $tipo,
            'todos_clientes' => $todos,
            'usuario_id' => $usuarioId,
        ],
        'campos' => $campos,
    ];
}

/** Actualiza columnas permitidas; la tabla siempre viene de una lista fija. */
function hlit_update_dinamico(PDO $pdo, string $tabla, int $id, array $datos): int
{
    $permitidos = [
        'usuarios'    => ['nombre', 'email', 'rol_id', 'activo', 'telefono', 'direccion'],
        'productos'   => ['categoria_id', 'nombre', 'slug', 'tipo', 'descripcion', 'precio', 'stock', 'imagen', 'destacado', 'activo'],
        'categorias'  => ['nombre', 'slug', 'descripcion', 'activo'],
        'solicitudes' => ['estado', 'atendido_por'],
        'galeria'     => ['titulo', 'texto', 'imagen'],
    ];
    if (!isset($permitidos[$tabla])) {
        throw new InvalidArgumentException('Tabla no permitida para actualización dinámica.');
    }

    $asignaciones = [];
    $valores = [':id' => $id];
    foreach ($permitidos[$tabla] as $campo) {
        if (!array_key_exists($campo, $datos)) {
            continue;
        }
        $asignaciones[] = $campo . ' = :' . $campo;
        $valor = $datos[$campo];
        $valores[':' . $campo] = is_bool($valor) ? (int)$valor : $valor;
    }
    if (!$asignaciones) {
        return 0;
    }

    $consulta = $pdo->prepare(
        'UPDATE `' . $tabla . '` SET ' . implode(', ', $asignaciones) . ' WHERE id = :id'
    );
    $consulta->execute($valores);
    return $consulta->rowCount();
}

/** Obtiene la galería desde MySQL (fuente de verdad) en los 4 slots fijos. */
function hlit_galeria(PDO $pdo): array
{
    $filas = $pdo->query('SELECT slot, titulo, texto, imagen, actualizado_at FROM galeria ORDER BY slot')->fetchAll();
    $resultado = [];
    foreach ($filas as $fila) {
        $resultado[] = [
            'slot' => (int)$fila['slot'],
            'titulo' => $fila['titulo'],
            'texto' => $fila['texto'],
            'imagen' => $fila['imagen'],
            'actualizado_at' => $fila['actualizado_at'],
        ];
    }
    return $resultado;
}

/**
 * Rebuilds galeria.json as an offline cache after a DB write.
 * The JSON file is no longer the source of truth; it only serves the SW cache.
 */
function hlit_actualizar_cache_galeria(PDO $pdo, string $rutaJson): bool
{
    $datos = [
        'version' => 1,
        'actualizado' => date('c'),
        'fuente' => 'cache-de-mysql',
        'imagenes' => [],
    ];
    foreach (hlit_galeria($pdo) as $fila) {
        $datos['imagenes'][] = [
            'slot' => $fila['slot'],
            'archivo' => $fila['imagen'],
            'titulo' => $fila['titulo'],
            'texto' => $fila['texto'],
        ];
    }
    $json = json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    return @file_put_contents($rutaJson, $json . PHP_EOL, LOCK_EX) !== false;
}
