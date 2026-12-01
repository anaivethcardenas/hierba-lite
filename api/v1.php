<?php
declare(strict_types=1);

/**
 * HIERBALITE API v1 — Controlador frontal.
 * Contrato: docs/API-CONTRATO.md y docs/openapi.yaml.
 * Rutas limpias: /api/v1/... (rewrite) o /api/v1.php?r=...
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'v1-soporte.php';

/** @var PDO $pdo */
$pdo = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

$metodo = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($metodo === 'OPTIONS') {
    header('Allow: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    http_response_code(204);
    exit;
}

$ruta = isset($_GET['r']) ? trim((string)$_GET['r'], '/') : 'health';
if ($ruta === '') {
    $ruta = 'health';
}

function hlit_ok($datos, int $estado = 200, ?array $meta = null): void
{
    $respuesta = ['ok' => true, 'datos' => $datos];
    if ($meta !== null) {
        $respuesta['meta'] = $meta;
    }
    hlit_json($respuesta, $estado);
}

try {
    /* ------------------------------------------------------------------ */
    /* PÚBLICOS                                                            */
    /* ------------------------------------------------------------------ */

    if ($ruta === 'health') {
        hlit_metodo('GET');
        try {
            $pdo->query('SELECT 1');
            $bd = 'ok';
        } catch (PDOException $error) {
            $bd = 'error';
        }
        hlit_ok([
            'motor' => 'PHP ' . PHP_VERSION,
            'bd' => $bd,
            'version_api' => '1.0.0',
            'esquema' => 'HIERBALITE_SESS',
        ]);
    }

    if ($ruta === 'csrf') {
        hlit_metodo('GET');
        hlit_ok(['csrf_token' => hlit_csrf()]);
    }

    if ($ruta === 'auth/register') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $validacion = hlit_validar_registro(hlit_body());
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
        }
        $datos = $validacion['datos'];

        $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
        $consulta->execute([':email' => $datos['email']]);
        if ($consulta->fetchColumn()) {
            hlit_error('CORREO_REPETIDO', 'Ya existe una cuenta con ese correo.', 409);
        }

        $insertar = $pdo->prepare(
            'INSERT INTO usuarios (nombre, email, password_hash, rol_id, activo, verificado)
             VALUES (:nombre, :email, :hash, 1, 1, 0)'
        );
        $insertar->execute([
            ':nombre' => $datos['nombre'],
            ':email' => $datos['email'],
            ':hash' => password_hash($datos['password'], PASSWORD_DEFAULT),
        ]);
        $id = (int)$pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $id;
        $_SESSION['rol'] = 'cliente';
        unset($_SESSION['hlit_intentos'], $_SESSION['hlit_bloqueo_hasta']);

        hlit_auditoria($pdo, $id, 'usuario.registrar', 'usuarios', (string)$id);
        hlit_ok([
            'usuario' => [
                'id' => $id,
                'nombre' => $datos['nombre'],
                'email' => $datos['email'],
                'rol' => 'cliente',
            ],
        ], 201);
    }

    if ($ruta === 'auth/login') {
        hlit_metodo('POST');
        hlit_verificar_csrf();

        $bloqueo = (int)($_SESSION['hlit_bloqueo_hasta'] ?? 0);
        if ($bloqueo > time()) {
            hlit_error(
                'DEMASIADOS_INTENTOS',
                'Demasiados intentos fallidos. Espera ' . ($bloqueo - time()) . ' segundos.',
                429
            );
        }

        $validacion = hlit_validar_login(hlit_body());
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
        }
        $datos = $validacion['datos'];

        $consulta = $pdo->prepare(
            'SELECT u.id, u.nombre, u.email, u.password_hash, u.activo, r.nombre AS rol
             FROM usuarios u JOIN roles r ON r.id = u.rol_id
             WHERE u.email = :email LIMIT 1'
        );
        $consulta->execute([':email' => $datos['email']]);
        $usuario = $consulta->fetch();
        $valido = $usuario && (int)$usuario['activo'] === 1
            && password_verify($datos['password'], (string)$usuario['password_hash']);

        if (!$valido) {
            $intentos = (int)($_SESSION['hlit_intentos'] ?? 0) + 1;
            $_SESSION['hlit_intentos'] = $intentos;
            if ($intentos >= 5) {
                $_SESSION['hlit_bloqueo_hasta'] = time() + 60;
                $_SESSION['hlit_intentos'] = 0;
                hlit_error('DEMASIADOS_INTENTOS', 'Cinco intentos fallidos. Espera 60 segundos.', 429);
            }
            hlit_error('CREDENCIALES_INVALIDAS', 'Correo o contraseña incorrectos.', 401);
        }

        session_regenerate_id(true);
        $_SESSION['usuario_id'] = (int)$usuario['id'];
        $_SESSION['rol'] = $usuario['rol'];
        unset($_SESSION['hlit_intentos'], $_SESSION['hlit_bloqueo_hasta']);
        hlit_auditoria($pdo, (int)$usuario['id'], 'usuario.login', 'usuarios', (string)$usuario['id']);

        hlit_ok(['usuario' => hlit_perfil_publico($usuario)]);
    }

    if ($ruta === 'auth/logout') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        hlit_auditoria($pdo, (int)$usuario['id'], 'usuario.logout', 'usuarios', (string)$usuario['id']);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $parametros = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $parametros['path'],
                $parametros['domain'],
                $parametros['secure'],
                $parametros['httponly']
            );
        }
        session_destroy();
        hlit_ok(['sesion' => 'cerrada']);
    }

    if ($ruta === 'catalogo') {
        hlit_metodo('GET');
        $donde = ['p.activo = 1'];
        $parametros = [];

        $categoria = hlit_limpiar($_GET['categoria'] ?? '', 80);
        if ($categoria !== '') {
            $donde[] = 'c.slug = :categoria';
            $parametros[':categoria'] = $categoria;
        }
        $busqueda = hlit_limpiar($_GET['q'] ?? '', 120);
        if ($busqueda !== '') {
            $donde[] = '(p.nombre LIKE :q1 OR p.descripcion LIKE :q2)';
            $parametros[':q1'] = '%' . $busqueda . '%';
            $parametros[':q2'] = '%' . $busqueda . '%';
        }
        $filtro = ' WHERE ' . implode(' AND ', $donde);

        $total = 0;
        if ($parametros) {
            $conteo = $pdo->prepare('SELECT COUNT(*) FROM productos p JOIN categorias c ON c.id = p.categoria_id' . $filtro);
            $conteo->execute($parametros);
            $total = (int)$conteo->fetchColumn();
        } else {
            $total = (int)$pdo->query('SELECT COUNT(*) FROM productos p JOIN categorias c ON c.id = p.categoria_id' . $filtro)->fetchColumn();
        }

        $pagina = max(1, hlit_entero($_GET['pagina'] ?? 1) ?? 1);
        $limite = min(50, max(1, hlit_entero($_GET['limite'] ?? 12) ?? 12));
        $desplazamiento = ($pagina - 1) * $limite;

        $consulta = $pdo->prepare(
            'SELECT p.*, c.nombre AS categoria
             FROM productos p JOIN categorias c ON c.id = p.categoria_id'
            . $filtro . ' ORDER BY p.destacado DESC, p.id ASC LIMIT :limite OFFSET :offset'
        );
        foreach ($parametros as $clave => $valor) {
            $consulta->bindValue($clave, $valor);
        }
        $consulta->bindValue(':limite', $limite, PDO::PARAM_INT);
        $consulta->bindValue(':offset', $desplazamiento, PDO::PARAM_INT);
        $consulta->execute();

        $productos = [];
        foreach ($consulta->fetchAll() as $producto) {
            $productos[] = hlit_producto_publico($producto);
        }
        hlit_ok($productos, 200, [
            'total' => $total,
            'pagina' => $pagina,
            'limite' => $limite,
            'paginas' => (int)ceil($total / $limite),
        ]);
    }

    if (preg_match('#^catalogo/(\d+)$#', $ruta, $coincidencia) === 1) {
        hlit_metodo('GET');
        $consulta = $pdo->prepare(
            'SELECT p.*, c.nombre AS categoria
             FROM productos p JOIN categorias c ON c.id = p.categoria_id
             WHERE p.id = :id AND p.activo = 1 LIMIT 1'
        );
        $consulta->execute([':id' => (int)$coincidencia[1]]);
        $producto = $consulta->fetch();
        if (!$producto) {
            hlit_error('NO_ENCONTRADO', 'No existe ese producto o servicio activo.', 404);
        }
        hlit_ok(hlit_producto_publico($producto));
    }

    /* ------------------------------------------------------------------ */
    /* CLIENTE                                                             */
    /* ------------------------------------------------------------------ */

    if ($ruta === 'me') {
        $usuario = hlit_requerir_sesion($pdo);
        if ($metodo === 'GET') {
            $consulta = $pdo->prepare(
                'SELECT COUNT(*) FROM notificaciones WHERE usuario_id = :id AND leida = 0'
            );
            $consulta->execute([':id' => $usuario['id']]);
            hlit_ok(array_merge(hlit_perfil_publico($usuario), [
                'no_leidas' => (int)$consulta->fetchColumn(),
            ]));
        }
        if ($metodo === 'PUT') {
            hlit_verificar_csrf();
            $validacion = hlit_validar_perfil(hlit_body());
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            $campos = [];
            $valores = [];
            foreach (['nombre', 'telefono', 'direccion'] as $campo) {
                if (array_key_exists($campo, $validacion['datos'])) {
                    $campos[] = $campo . ' = :' . $campo;
                    $valores[':' . $campo] = $validacion['datos'][$campo];
                }
            }
            if ($campos) {
                $valores[':id'] = $usuario['id'];
                $actualizar = $pdo->prepare(
                    'UPDATE usuarios SET ' . implode(', ', $campos) . ' WHERE id = :id'
                );
                $actualizar->execute($valores);
                hlit_auditoria($pdo, (int)$usuario['id'], 'perfil.actualizar', 'usuarios', (string)$usuario['id']);
            }
            $consulta = $pdo->prepare(
                'SELECT u.*, r.nombre AS rol FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id WHERE u.id = :id LIMIT 1'
            );
            $consulta->execute([':id' => $usuario['id']]);
            hlit_ok(hlit_perfil_publico($consulta->fetch() ?: $usuario));
        }
        hlit_metodo('GET', 'PUT');
    }

    if ($ruta === 'me/password') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $validacion = hlit_validar_password(hlit_body());
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
        }
        $consulta = $pdo->prepare('SELECT password_hash FROM usuarios WHERE id = :id LIMIT 1');
        $consulta->execute([':id' => $usuario['id']]);
        $hash = (string)$consulta->fetchColumn();
        if (!password_verify($validacion['datos']['actual'], $hash)) {
            hlit_error('CREDENCIALES_INVALIDAS', 'La contraseña actual no es correcta.', 401);
        }
        $actualizar = $pdo->prepare('UPDATE usuarios SET password_hash = :hash WHERE id = :id');
        $actualizar->execute([
            ':hash' => password_hash($validacion['datos']['nueva'], PASSWORD_DEFAULT),
            ':id' => $usuario['id'],
        ]);
        hlit_auditoria($pdo, (int)$usuario['id'], 'password.cambiar', 'usuarios', (string)$usuario['id']);
        hlit_ok(['password' => 'actualizada']);
    }

    if ($ruta === 'notificaciones') {
        hlit_metodo('GET');
        $usuario = hlit_requerir_sesion($pdo);
        $soloNoLeidas = (int)($_GET['no_leidas'] ?? 0) === 1;
        $sql = 'SELECT id, titulo, cuerpo, tipo, leida, created_at FROM notificaciones WHERE usuario_id = :id';
        if ($soloNoLeidas) {
            $sql .= ' AND leida = 0';
        }
        $sql .= ' ORDER BY id DESC LIMIT 50';
        $consulta = $pdo->prepare($sql);
        $consulta->execute([':id' => $usuario['id']]);
        $lista = [];
        foreach ($consulta->fetchAll() as $notificacion) {
            $lista[] = hlit_notificacion_publica($notificacion);
        }
        hlit_ok($lista);
    }

    if (preg_match('#^notificaciones/(\d+)/leida$#', $ruta, $coincidencia) === 1) {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $actualizar = $pdo->prepare(
            'UPDATE notificaciones SET leida = 1 WHERE id = :id AND usuario_id = :usuario'
        );
        $actualizar->execute([
            ':id' => (int)$coincidencia[1],
            ':usuario' => $usuario['id'],
        ]);
        if ($actualizar->rowCount() === 0) {
            hlit_error('NO_ENCONTRADO', 'No existe esa notificación para tu cuenta.', 404);
        }
        hlit_ok(['leida' => true]);
    }

    if ($ruta === 'solicitudes') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $validacion = hlit_validar_solicitud(hlit_body(), $pdo);
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
        }
        $pdo->beginTransaction();
        $solicitud = hlit_crear_solicitud($pdo, (int)$usuario['id'], $validacion['datos']);
        $pdo->commit();
        hlit_ok(['solicitud' => hlit_solicitud_publica($solicitud)], 201);
    }

    if ($ruta === 'solicitudes/mias') {
        hlit_metodo('GET');
        $usuario = hlit_requerir_sesion($pdo);
        $consulta = $pdo->prepare(
            'SELECT s.*, p.nombre AS producto_nombre
             FROM solicitudes s LEFT JOIN productos p ON p.id = s.producto_id
             WHERE s.usuario_id = :id ORDER BY s.id DESC LIMIT 50'
        );
        $consulta->execute([':id' => $usuario['id']]);
        $lista = [];
        foreach ($consulta->fetchAll() as $solicitud) {
            $publica = hlit_solicitud_publica($solicitud);
            $publica['producto_nombre'] = $solicitud['producto_nombre'];
            $lista[] = $publica;
        }
        hlit_ok($lista);
    }

    if ($ruta === 'sync') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $validacion = hlit_validar_sync(hlit_body());
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa las operaciones indicadas.', 400, $validacion['campos']);
        }

        $resultados = [];
        foreach ($validacion['datos'] as $operacion) {
            $idempotencia = $operacion['idempotencia'];
            $estadoFinal = 'error';
            $duplicado = false;
            $entidadId = null;
            $mensajeError = null;

            $pdo->beginTransaction();
            try {
                $previo = $pdo->prepare(
                    'SELECT estado, entidad_id FROM outbox WHERE idempotencia = :id LIMIT 1'
                );
                $previo->execute([':id' => $idempotencia]);
                $anterior = $previo->fetch();

                if ($anterior && $anterior['estado'] === 'confirmada') {
                    $pdo->commit();
                    $resultados[] = [
                        'idempotencia' => $idempotencia,
                        'estado' => 'confirmada',
                        'duplicado' => true,
                        'entidad_id' => $anterior['entidad_id'],
                    ];
                    continue;
                }

                $registro = $pdo->prepare(
                    'INSERT INTO outbox
                       (usuario_id, operacion, entidad, entidad_id, payload, idempotencia, estado, intentos)
                     VALUES (:usuario, :operacion, :entidad, NULL, :payload, :idempotencia, :estado, 1)
                     ON DUPLICATE KEY UPDATE
                       estado = VALUES(estado), intentos = intentos + 1,
                       ultimo_error = NULL, updated_at = CURRENT_TIMESTAMP'
                );
                $registro->execute([
                    ':usuario' => $usuario['id'],
                    ':operacion' => $operacion['operacion'],
                    ':entidad' => $operacion['entidad'],
                    ':payload' => json_encode($operacion['payload'], JSON_UNESCAPED_UNICODE),
                    ':idempotencia' => $idempotencia,
                    ':estado' => 'enviando',
                ]);

                if ($operacion['operacion'] === 'solicitud.crear') {
                    $validar = hlit_validar_solicitud($operacion['payload'], $pdo);
                    if ($validar['campos']) {
                        throw new RuntimeException(implode(' ', $validar['campos']));
                    }
                    $creada = hlit_crear_solicitud(
                        $pdo,
                        (int)$usuario['id'],
                        $validar['datos']
                    );
                    $entidadId = (string)($creada['id'] ?? '');
                } else {
                    $notaId = hlit_entero($operacion['payload']['id'] ?? null);
                    if ($notaId === null || $notaId <= 0) {
                        throw new RuntimeException('El ID de notificación no es válido.');
                    }
                    $marcar = $pdo->prepare(
                        'UPDATE notificaciones SET leida = 1 WHERE id = :id AND usuario_id = :usuario'
                    );
                    $marcar->execute([':id' => $notaId, ':usuario' => $usuario['id']]);
                    $entidadId = (string)$notaId;
                }

                $confirmar = $pdo->prepare(
                    "UPDATE outbox SET estado = 'confirmada', entidad_id = :entidad,
                     confirmada_at = CURRENT_TIMESTAMP WHERE idempotencia = :id"
                );
                $confirmar->execute([':entidad' => $entidadId, ':id' => $idempotencia]);
                $pdo->commit();
                $estadoFinal = 'confirmada';
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensajeError = mb_substr($error->getMessage(), 0, 250, 'UTF-8');
                $fallo = $pdo->prepare(
                    "UPDATE outbox SET estado = 'error', ultimo_error = :error,
                     intentos = intentos + 1 WHERE idempotencia = :id"
                );
                $fallo->execute([':error' => $mensajeError, ':id' => $idempotencia]);
            }

            $resultado = [
                'idempotencia' => $idempotencia,
                'estado' => $estadoFinal,
                'duplicado' => $duplicado,
                'entidad_id' => $entidadId,
            ];
            if ($mensajeError !== null) {
                $resultado['mensaje'] = $mensajeError;
            }
            $resultados[] = $resultado;
        }
        hlit_ok(['resultados' => $resultados]);
    }

    if ($ruta === 'push/suscribir') {
        hlit_metodo('POST');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $validacion = hlit_validar_push(hlit_body());
        if ($validacion['campos']) {
            hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
        }
        $datos = $validacion['datos'];
        $hash = hash('sha256', $datos['endpoint']);
        $agente = hlit_limpiar($_SERVER['HTTP_USER_AGENT'] ?? '', 255);

        $guardar = $pdo->prepare(
            'INSERT INTO push_suscripciones
               (usuario_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
             VALUES (:usuario, :endpoint, :hash, :p256dh, :auth, :agente)
             ON DUPLICATE KEY UPDATE
               usuario_id = VALUES(usuario_id), p256dh = VALUES(p256dh),
               auth = VALUES(auth), user_agent = VALUES(user_agent)'
        );
        $guardar->execute([
            ':usuario' => $usuario['id'],
            ':endpoint' => $datos['endpoint'],
            ':hash' => $hash,
            ':p256dh' => $datos['p256dh'],
            ':auth' => $datos['auth'],
            ':agente' => $agente,
        ]);
        hlit_auditoria($pdo, (int)$usuario['id'], 'push.suscribir', 'push_suscripciones', $hash);
        hlit_ok(['suscripcion' => 'guardada'], 201);
    }

    if ($ruta === 'push/baja') {
        hlit_metodo('DELETE');
        hlit_verificar_csrf();
        $usuario = hlit_requerir_sesion($pdo);
        $borrar = $pdo->prepare('DELETE FROM push_suscripciones WHERE usuario_id = :id');
        $borrar->execute([':id' => $usuario['id']]);
        hlit_ok(['suscripcion' => 'eliminada', 'registros' => $borrar->rowCount()]);
    }

    /* ------------------------------------------------------------------ */
    /* CONTENIDO PÚBLICO (desde MySQL; JSON es solo caché offline)         */
    /* ------------------------------------------------------------------ */

    if ($ruta === 'contenido/galeria') {
        hlit_metodo('GET');
        hlit_ok(hlit_galeria($pdo));
    }

    /* ------------------------------------------------------------------ */
    /* ADMINISTRACIÓN (rol admin comprobado en el servidor)                */
    /* ------------------------------------------------------------------ */

    if (strpos($ruta, 'admin/') === 0) {
        $admin = hlit_requerir_admin($pdo);
        $adminId = (int)$admin['id'];
        $cacheGaleria = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'galeria.json';

        /* --- Usuarios --- */
        if ($ruta === 'admin/usuarios') {
            if ($metodo === 'GET') {
                $filas = $pdo->query(
                    'SELECT u.id, u.nombre, u.email, u.telefono, u.direccion, u.activo,
                            u.created_at, r.nombre AS rol
                     FROM usuarios u JOIN roles r ON r.id = u.rol_id ORDER BY u.id DESC LIMIT 200'
                )->fetchAll();
                $lista = [];
                foreach ($filas as $fila) {
                    $lista[] = array_merge(hlit_perfil_publico($fila), [
                        'activo' => (int)$fila['activo'] === 1,
                        'created_at' => $fila['created_at'],
                    ]);
                }
                hlit_ok($lista);
            }
            if ($metodo === 'POST') {
                hlit_verificar_csrf();
                $validacion = hlit_validar_usuario_admin(hlit_body());
                if ($validacion['campos']) {
                    hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
                }
                $datos = $validacion['datos'];
                $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
                $consulta->execute([':email' => $datos['email']]);
                if ($consulta->fetchColumn()) {
                    hlit_error('CORREO_REPETIDO', 'Ya existe una cuenta con ese correo.', 409);
                }
                $insertar = $pdo->prepare(
                    'INSERT INTO usuarios (nombre, email, password_hash, rol_id, activo, verificado, telefono, direccion)
                     VALUES (:nombre, :email, :hash, :rol, :activo, 1, :telefono, :direccion)'
                );
                $insertar->execute([
                    ':nombre' => $datos['nombre'],
                    ':email' => $datos['email'],
                    ':hash' => password_hash($datos['password'], PASSWORD_DEFAULT),
                    ':rol' => $datos['rol_id'] ?? 1,
                    ':activo' => (int)($datos['activo'] ?? true),
                    ':telefono' => $datos['telefono'] ?? null,
                    ':direccion' => $datos['direccion'] ?? null,
                ]);
                $id = (int)$pdo->lastInsertId();
                hlit_auditoria($pdo, $adminId, 'admin.usuario.crear', 'usuarios', (string)$id, [
                    'email' => $datos['email'], 'rol_id' => $datos['rol_id'] ?? 1,
                ]);
                hlit_ok(['id' => $id], 201);
            }
            hlit_metodo('GET', 'POST');
        }

        if (preg_match('#^admin/usuarios/(\d+)$#', $ruta, $c) === 1) {
            hlit_metodo('PATCH');
            hlit_verificar_csrf();
            $id = (int)$c[1];
            $validacion = hlit_validar_usuario_admin(hlit_body(), true);
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            $datos = $validacion['datos'];
            unset($datos['password']);
            if ($id === $adminId && (array_key_exists('activo', $datos) || array_key_exists('rol_id', $datos))) {
                hlit_error('VALIDACION', 'No puedes cambiar tu propio rol ni desactivarte.', 400);
            }
            if (isset($datos['email'])) {
                $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email AND id <> :id LIMIT 1');
                $consulta->execute([':email' => $datos['email'], ':id' => $id]);
                if ($consulta->fetchColumn()) {
                    hlit_error('CORREO_REPETIDO', 'Ya existe otra cuenta con ese correo.', 409);
                }
            }
            $consulta = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id LIMIT 1');
            $consulta->execute([':id' => $id]);
            if (!$consulta->fetchColumn()) {
                hlit_error('NO_ENCONTRADO', 'No existe ese usuario.', 404);
            }
            hlit_update_dinamico($pdo, 'usuarios', $id, $datos);
            hlit_auditoria($pdo, $adminId, 'admin.usuario.editar', 'usuarios', (string)$id, $datos);
            hlit_ok(['id' => $id]);
        }

        /* --- Productos y servicios --- */
        if ($ruta === 'admin/productos') {
            if ($metodo === 'GET') {
                $filas = $pdo->query(
                    'SELECT p.*, c.nombre AS categoria FROM productos p
                     JOIN categorias c ON c.id = p.categoria_id ORDER BY p.id DESC'
                )->fetchAll();
                $lista = [];
                foreach ($filas as $fila) {
                    $lista[] = array_merge(hlit_producto_publico($fila), [
                        'categoria_id' => (int)$fila['categoria_id'],
                        'activo' => (int)$fila['activo'] === 1,
                        'created_at' => $fila['created_at'],
                    ]);
                }
                hlit_ok($lista);
            }
            if ($metodo === 'POST') {
                hlit_verificar_csrf();
                $validacion = hlit_validar_producto(hlit_body(), $pdo);
                if ($validacion['campos']) {
                    hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
                }
                $d = $validacion['datos'];
                $insertar = $pdo->prepare(
                    'INSERT INTO productos
                      (categoria_id, nombre, slug, tipo, descripcion, precio, stock, imagen, destacado, activo)
                     VALUES (:categoria, :nombre, :slug, :tipo, :descripcion, :precio, :stock, :imagen, :destacado, :activo)'
                );
                $insertar->execute([
                    ':categoria' => $d['categoria_id'],
                    ':nombre' => $d['nombre'],
                    ':slug' => $d['slug'],
                    ':tipo' => $d['tipo'] ?? 'producto',
                    ':descripcion' => $d['descripcion'] ?? '',
                    ':precio' => $d['precio'] ?? '0.00',
                    ':stock' => $d['stock'] ?? 0,
                    ':imagen' => $d['imagen'] ?? null,
                    ':destacado' => (int)($d['destacado'] ?? false),
                    ':activo' => (int)($d['activo'] ?? true),
                ]);
                $id = (int)$pdo->lastInsertId();
                hlit_auditoria($pdo, $adminId, 'admin.producto.crear', 'productos', (string)$id, $d);
                hlit_ok(['id' => $id], 201);
            }
            hlit_metodo('GET', 'POST');
        }

        if (preg_match('#^admin/productos/(\d+)$#', $ruta, $c) === 1) {
            hlit_metodo('PATCH');
            hlit_verificar_csrf();
            $id = (int)$c[1];
            $validacion = hlit_validar_producto(hlit_body(), $pdo, true);
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            if (isset($validacion['datos']['slug'])) {
                $consulta = $pdo->prepare('SELECT id FROM productos WHERE slug = :slug AND id <> :id LIMIT 1');
                $consulta->execute([':slug' => $validacion['datos']['slug'], ':id' => $id]);
                if ($consulta->fetchColumn()) {
                    hlit_error('CONFLICTO', 'Ya existe otro producto con ese slug.', 409);
                }
            }
            $consulta = $pdo->prepare('SELECT id FROM productos WHERE id = :id LIMIT 1');
            $consulta->execute([':id' => $id]);
            if (!$consulta->fetchColumn()) {
                hlit_error('NO_ENCONTRADO', 'No existe ese producto.', 404);
            }
            hlit_update_dinamico($pdo, 'productos', $id, $validacion['datos']);
            hlit_auditoria($pdo, $adminId, 'admin.producto.editar', 'productos', (string)$id, $validacion['datos']);
            hlit_ok(['id' => $id]);
        }

        /* --- Categorías --- */
        if ($ruta === 'admin/categorias') {
            if ($metodo === 'GET') {
                hlit_ok($pdo->query(
                    'SELECT id, nombre, slug, descripcion, activo FROM categorias ORDER BY id'
                )->fetchAll());
            }
            if ($metodo === 'POST') {
                hlit_verificar_csrf();
                $validacion = hlit_validar_categoria(hlit_body());
                if ($validacion['campos']) {
                    hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
                }
                $d = $validacion['datos'];
                $consulta = $pdo->prepare('SELECT id FROM categorias WHERE slug = :slug LIMIT 1');
                $consulta->execute([':slug' => $d['slug']]);
                if ($consulta->fetchColumn()) {
                    hlit_error('CONFLICTO', 'Ya existe una categoría con ese slug.', 409);
                }
                $insertar = $pdo->prepare(
                    'INSERT INTO categorias (nombre, slug, descripcion, activo) VALUES (:nombre, :slug, :descripcion, :activo)'
                );
                $insertar->execute([
                    ':nombre' => $d['nombre'],
                    ':slug' => $d['slug'],
                    ':descripcion' => $d['descripcion'] ?? '',
                    ':activo' => (int)($d['activo'] ?? true),
                ]);
                $id = (int)$pdo->lastInsertId();
                hlit_auditoria($pdo, $adminId, 'admin.categoria.crear', 'categorias', (string)$id);
                hlit_ok(['id' => $id], 201);
            }
            hlit_metodo('GET', 'POST');
        }

        if (preg_match('#^admin/categorias/(\d+)$#', $ruta, $c) === 1) {
            hlit_metodo('PATCH');
            hlit_verificar_csrf();
            $validacion = hlit_validar_categoria(hlit_body(), true);
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            $id = (int)$c[1];
            $consulta = $pdo->prepare('SELECT id FROM categorias WHERE id = :id LIMIT 1');
            $consulta->execute([':id' => $id]);
            if (!$consulta->fetchColumn()) {
                hlit_error('NO_ENCONTRADO', 'No existe esa categoría.', 404);
            }
            hlit_update_dinamico($pdo, 'categorias', $id, $validacion['datos']);
            hlit_auditoria($pdo, $adminId, 'admin.categoria.editar', 'categorias', (string)$id);
            hlit_ok(['id' => $id]);
        }

        /* --- Solicitudes --- */
        if ($ruta === 'admin/solicitudes') {
            hlit_metodo('GET');
            $estado = hlit_limpiar($_GET['estado'] ?? '', 20);
            $sql = 'SELECT s.*, u.nombre AS cliente, u.email, p.nombre AS producto_nombre
                    FROM solicitudes s
                    LEFT JOIN usuarios u ON u.id = s.usuario_id
                    LEFT JOIN productos p ON p.id = s.producto_id';
            $parametros = [];
            if ($estado !== '') {
                if (!in_array($estado, ['pendiente', 'en_proceso', 'atendida', 'cancelada'], true)) {
                    hlit_error('VALIDACION', 'Estado no válido.', 400, ['estado' => 'Estado no reconocido.']);
                }
                $sql .= ' WHERE s.estado = :estado';
                $parametros[':estado'] = $estado;
            }
            $sql .= ' ORDER BY s.id DESC LIMIT 200';
            $consulta = $pdo->prepare($sql);
            $consulta->execute($parametros);
            $lista = [];
            foreach ($consulta->fetchAll() as $fila) {
                $publica = hlit_solicitud_publica($fila);
                $publica['cliente'] = $fila['cliente'];
                $publica['email'] = $fila['email'];
                $publica['producto_nombre'] = $fila['producto_nombre'];
                $lista[] = $publica;
            }
            hlit_ok($lista);
        }

        if (preg_match('#^admin/solicitudes/(\d+)$#', $ruta, $c) === 1) {
            hlit_metodo('PATCH');
            hlit_verificar_csrf();
            $id = (int)$c[1];
            $validacion = hlit_validar_estado_solicitud(hlit_body());
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            $consulta = $pdo->prepare('SELECT usuario_id, estado FROM solicitudes WHERE id = :id LIMIT 1');
            $consulta->execute([':id' => $id]);
            $anterior = $consulta->fetch();
            if (!$anterior) {
                hlit_error('NO_ENCONTRADO', 'No existe esa solicitud.', 404);
            }
            $pdo->beginTransaction();
            $actualizar = $pdo->prepare(
                'UPDATE solicitudes SET estado = :estado, atendido_por = :admin WHERE id = :id'
            );
            $actualizar->execute([
                ':estado' => $validacion['datos']['estado'],
                ':admin' => $adminId,
                ':id' => $id,
            ]);
            if ($anterior['usuario_id'] !== null) {
                hlit_notificar_usuario(
                    $pdo,
                    (int)$anterior['usuario_id'],
                    '🌿 Solicitud actualizada',
                    'Tu solicitud ' . $id . ' ahora está: ' . $validacion['datos']['estado'] . '.',
                    'solicitud',
                    ['solicitud_id' => $id]
                );
            }
            hlit_auditoria($pdo, $adminId, 'admin.solicitud.estado', 'solicitudes', (string)$id, [
                'antes' => $anterior['estado'],
                'despues' => $validacion['datos']['estado'],
            ]);
            $pdo->commit();
            hlit_ok(['id' => $id, 'estado' => $validacion['datos']['estado']]);
        }

        /* --- Galería: MySQL es la fuente de verdad; JSON se reescribe como caché --- */
        if ($ruta === 'admin/galeria') {
            if ($metodo === 'GET') {
                hlit_ok(hlit_galeria($pdo));
            }
            if ($metodo === 'PUT') {
                hlit_verificar_csrf();
                $validacion = hlit_validar_galeria(hlit_body());
                if ($validacion['campos']) {
                    hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
                }
                $d = $validacion['datos'];
                $guardar = $pdo->prepare(
                    'INSERT INTO galeria (slot, titulo, texto, imagen)
                     VALUES (:slot, :titulo, :texto, :imagen)
                     ON DUPLICATE KEY UPDATE
                       titulo = VALUES(titulo), texto = VALUES(texto), imagen = VALUES(imagen)'
                );
                $guardar->execute([
                    ':slot' => $d['slot'],
                    ':titulo' => $d['titulo'],
                    ':texto' => $d['texto'],
                    ':imagen' => $d['imagen'],
                ]);
                hlit_actualizar_cache_galeria($pdo, $cacheGaleria);
                hlit_auditoria($pdo, $adminId, 'admin.galeria.editar', 'galeria', (string)$d['slot'], $d);
                hlit_ok(hlit_galeria($pdo));
            }
            hlit_metodo('GET', 'PUT');
        }

        /* --- Notificaciones a clientes --- */
        if ($ruta === 'admin/notificaciones') {
            hlit_metodo('POST');
            hlit_verificar_csrf();
            $validacion = hlit_validar_notificacion_admin(hlit_body(), $pdo);
            if ($validacion['campos']) {
                hlit_error('VALIDACION', 'Revisa los campos indicados.', 400, $validacion['campos']);
            }
            $d = $validacion['datos'];
            $destinatarios = [];
            if ($d['todos_clientes']) {
                $consulta = $pdo->prepare(
                    'SELECT u.id FROM usuarios u JOIN roles r ON r.id = u.rol_id
                     WHERE r.nombre = :rol AND u.activo = 1'
                );
                $consulta->execute([':rol' => 'cliente']);
                $destinatarios = $consulta->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $destinatarios = [$d['usuario_id']];
            }
            $insertar = $pdo->prepare(
                'INSERT INTO notificaciones (usuario_id, titulo, cuerpo, tipo, datos)
                 VALUES (:usuario, :titulo, :cuerpo, :tipo, :datos)'
            );
            foreach ($destinatarios as $destino) {
                $insertar->execute([
                    ':usuario' => (int)$destino,
                    ':titulo' => $d['titulo'],
                    ':cuerpo' => $d['cuerpo'],
                    ':tipo' => $d['tipo'],
                    ':datos' => null,
                ]);
            }
            hlit_auditoria($pdo, $adminId, 'admin.notificacion.enviar', 'notificaciones', null, [
                'destinatarios' => count($destinatarios), 'titulo' => $d['titulo'],
            ]);
            hlit_ok(['enviadas' => count($destinatarios)], 201);
        }

        /* --- Auditoría --- */
        if ($ruta === 'admin/auditoria') {
            hlit_metodo('GET');
            $filas = $pdo->query(
                'SELECT a.id, a.accion, a.entidad, a.entidad_id, a.detalle, a.ip, a.created_at,
                        u.nombre AS usuario
                 FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id
                 ORDER BY a.id DESC LIMIT 100'
            )->fetchAll();
            hlit_ok($filas);
        }

        hlit_error('RUTA_NO_ENCONTRADA', 'La ruta administrativa solicitada no existe.', 404);
    }

    hlit_error('RUTA_NO_ENCONTRADA', 'La ruta solicitada no existe en esta API.', 404);
} catch (PDOException $error) {
    /* Detalle solo en el log del servidor; el cliente nunca ve la consulta. */
    error_log('[HIERBALITE API BD] ' . $error->getMessage());
    hlit_error('BD', 'No se pudo completar la operación. Inténtalo de nuevo.', 500);
} catch (Throwable $error) {
    error_log('[HIERBALITE API INTERNO] ' . $error->getMessage());
    hlit_error('INTERNO', 'Error interno del servidor.', 500);
}
