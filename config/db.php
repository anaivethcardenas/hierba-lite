<?php
declare(strict_types=1);

/**
 * Conexión PDO reutilizable. Las credenciales viven en config/config.php,
 * que está excluido de Git. Nunca se imprimen ni se envían al navegador.
 */

$archivo = __DIR__ . DIRECTORY_SEPARATOR . 'config.php';

if (!is_file($archivo)) {
    throw new RuntimeException(
        'Falta config/config.php. Copia config/config.example.php como config/config.php '
        . 'o ejecuta: php database/install.php'
    );
}

$cfg = require $archivo;

if (!is_array($cfg) || !isset($cfg['host'], $cfg['nombre'], $cfg['usuario'], $cfg['clave'])) {
    throw new RuntimeException('config/config.php no tiene la estructura esperada.');
}

$dsn = sprintf(
    'mysql:host=%s;dbname=%s;charset=utf8mb4',
    (string)$cfg['host'],
    (string)$cfg['nombre']
);

$opciones = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

return new PDO($dsn, (string)$cfg['usuario'], (string)$cfg['clave'], $opciones);
