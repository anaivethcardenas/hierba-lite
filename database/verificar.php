<?php
declare(strict_types=1);

/**
 * Verificación de la Etapa 1: estructura y datos base de HIERBALITE.
 * No imprime credenciales.
 */

$raiz = dirname(__DIR__);
$pdo = require $raiz . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

/** @var PDO $pdo */

$tablasEsperadas = [
    'roles', 'usuarios', 'categorias', 'productos', 'solicitudes',
    'notificaciones', 'push_suscripciones', 'outbox', 'galeria', 'auditoria',
];

$tablasReales = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$faltan = array_values(array_diff($tablasEsperadas, $tablasReales));

$conteos = [];
foreach ($tablasEsperadas as $tabla) {
    $conteos[$tabla] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $tabla . '`')->fetchColumn();
}

$foraneas = (int)$pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY'"
)->fetchColumn();

$admin = $pdo->query(
    "SELECT u.email, r.nombre AS rol, length(u.password_hash) AS largo_hash, u.activo
     FROM usuarios u JOIN roles r ON r.id = u.rol_id
     WHERE r.nombre = 'admin' LIMIT 1"
)->fetch();

$errores = [];
if ($faltan) {
    $errores[] = 'Faltan tablas: ' . implode(', ', $faltan);
}
if ($conteos['roles'] < 2) {
    $errores[] = 'Deben existir al menos 2 roles';
}
if ($conteos['categorias'] < 3 || $conteos['productos'] < 6) {
    $errores[] = 'Catálogo base incompleto';
}
if (!$admin || (int)$admin['activo'] !== 1 || (int)$admin['largo_hash'] < 50) {
    $errores[] = 'No hay un administrador activo con hash válido';
}
if ($foraneas < 8) {
    $errores[] = 'Faltan claves foráneas';
}

$informe = [
    'etapa' => 1,
    'fecha' => date('c'),
    'motor' => $pdo->query('SELECT VERSION()')->fetchColumn(),
    'tablas' => $tablasReales,
    'tablas_faltantes' => $faltan,
    'filas' => $conteos,
    'claves_foraneas' => $foraneas,
    'admin' => $admin ? [
        'email' => $admin['email'],
        'rol' => $admin['rol'],
        'hash_longitud' => (int)$admin['largo_hash'],
        'activo' => (int)$admin['activo'],
    ] : null,
    'errores' => $errores,
    'resultado' => $errores ? 'FALLO' : 'OK',
];

echo json_encode($informe, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($errores ? 1 : 0);
