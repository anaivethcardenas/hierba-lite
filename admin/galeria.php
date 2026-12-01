<?php
declare(strict_types=1);

/**
 * HIERBALITE · Acceso compatible a la galería EMARI (Etapa 4).
 *
 * Históricamente este archivo era un panel independiente con su propia
 * contraseña (admin/config.php + admin/clave.php) y escribía en galeria.json.
 * Se conserva la URL, pero ahora redirige al panel protegido único:
 *
 *   - misma sesión HIERBALITE_SESS y mismo CSRF que la API v1;
 *   - rol admin comprobado en servidor (sin credenciales duplicadas);
 *   - MySQL es la fuente de verdad y galeria.json es solo caché offline.
 *
 * Las funciones que tenía este panel (editar los 4 slots, subir imágenes,
 * restaurar las ilustraciones originales y cambiar la contraseña) siguen
 * disponibles en hierbalite.php?seccion=galeria y en «Mi cuenta».
 */

$raiz = dirname(__DIR__);
require_once $raiz . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1-soporte.php';
$pdo = require $raiz . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db.php';

hlit_iniciar_sesion();
$usuario = hlit_usuario_actual($pdo);

header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');

if ($usuario !== null && $usuario['rol'] === 'admin') {
    header('Location: hierbalite.php?seccion=galeria');
} else {
    header('Location: hierbalite.php');
}
exit;
