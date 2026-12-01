<?php
declare(strict_types=1);

/**
 * Instalador de HIERBALITE (Etapa 1).
 *
 * Uso:
 *   php database/install.php
 *
 * Variables de entorno opcionales (no se guardan en el repositorio):
 *   DB_HOST, DB_USER, DB_PASS
 *   HIERBALITE_ADMIN_EMAIL, HIERBALITE_ADMIN_PASSWORD
 *
 * Si no se define HIERBALITE_ADMIN_PASSWORD se genera una contraseña
 * aleatoria y se muestra UNA SOLA VEZ en pantalla. El repositorio nunca
 * contiene contraseñas de administrador.
 */

$raiz        = dirname(__DIR__);
$archivoSql  = $raiz . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'hierbalite.sql';
$archivoCfg  = $raiz . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';

function entorno(string $nombre, string $valorPorDefecto = ''): string
{
    $valor = getenv($nombre);
    return $valor === false ? $valorPorDefecto : (string)$valor;
}

function separarSentencias(string $sql): array
{
    $resultado = [];
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $bloque) {
        $lineas = [];
        foreach (preg_split('/\r?\n/', $bloque) ?: [] as $linea) {
            $recortada = trim($linea);
            if ($recortada === '' || strpos($recortada, '--') === 0) {
                continue;
            }
            $lineas[] = $linea;
        }
        if ($lineas) {
            $resultado[] = implode("\n", $lineas);
        }
    }
    return $resultado;
}

$host = entorno('DB_HOST', '127.0.0.1');
$usuarioDb = entorno('DB_USER', 'root');
$claveDb = entorno('DB_PASS', '');
$nombreDb = 'hierbalite';

try {
    $pdo = new PDO(
        "mysql:host={$host};charset=utf8mb4",
        $usuarioDb,
        $claveDb,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $error) {
    fwrite(STDERR, "No se pudo conectar a MySQL: " . $error->getMessage() . PHP_EOL);
    fwrite(STDERR, "Revisa DB_HOST, DB_USER y DB_PASS o arranca MariaDB de XAMPP." . PHP_EOL);
    exit(1);
}

if (!is_file($archivoSql)) {
    fwrite(STDERR, "No se encontró database/hierbalite.sql" . PHP_EOL);
    exit(1);
}

$sql = file_get_contents($archivoSql);
if ($sql === false) {
    fwrite(STDERR, "No se pudo leer database/hierbalite.sql" . PHP_EOL);
    exit(1);
}

echo "Aplicando esquema..." . PHP_EOL;
$contador = 0;
foreach (separarSentencias($sql) as $sentencia) {
    $pdo->exec($sentencia);
    $contador++;
}
echo "Sentencias ejecutadas: {$contador}" . PHP_EOL;

/* --- Administrador: la credencial nunca se escribe en el repositorio --- */
$emailAdmin = entorno('HIERBALITE_ADMIN_EMAIL', 'admin@hierbalite.local');
$claveAdmin = entorno('HIERBALITE_ADMIN_PASSWORD', '');
$generada = false;
if ($claveAdmin === '') {
    $claveAdmin = bin2hex(random_bytes(9));
    $generada = true;
}

$consulta = $pdo->prepare('SELECT id FROM usuarios WHERE email = :email LIMIT 1');
$consulta->execute([':email' => $emailAdmin]);
$existe = $consulta->fetchColumn();

if (!$existe) {
    $insertar = $pdo->prepare(
        'INSERT INTO usuarios (nombre, email, password_hash, rol_id, activo, verificado)
         VALUES (:nombre, :email, :hash, 2, 1, 1)'
    );
    $insertar->execute([
        ':nombre' => 'Administrador HIERBALITE',
        ':email'  => $emailAdmin,
        ':hash'   => password_hash($claveAdmin, PASSWORD_DEFAULT),
    ]);
    echo "Administrador creado: {$emailAdmin}" . PHP_EOL;
    if ($generada) {
        echo "CONTRASEÑA GENERADA (guárdala ahora, no se mostrará de nuevo): {$claveAdmin}" . PHP_EOL;
    }
} else {
    echo "El administrador {$emailAdmin} ya existe; su contraseña no se modificó." . PHP_EOL;
}

/* --- Configuración local para la API (ignorada por Git) --- */
if (!is_dir(dirname($archivoCfg)) && !@mkdir(dirname($archivoCfg), 0775, true) && !is_dir(dirname($archivoCfg))) {
    fwrite(STDERR, "No se pudo crear la carpeta config/." . PHP_EOL);
    exit(1);
}

if (!is_file($archivoCfg)) {
    $contenido = "<?php\n"
        . "declare(strict_types=1);\n\n"
        . "// Generado por database/install.php. No versionar.\n"
        . "return " . var_export([
            'host'   => $host,
            'nombre' => $nombreDb,
            'usuario'=> $usuarioDb,
            'clave'  => $claveDb,
        ], true) . ";\n";
    if (@file_put_contents($archivoCfg, $contenido, LOCK_EX) === false) {
        fwrite(STDERR, "No se pudo escribir config/config.php." . PHP_EOL);
        exit(1);
    }
    echo "Creado config/config.php (fuera de Git)." . PHP_EOL;
} else {
    echo "config/config.php ya existe; se conservó." . PHP_EOL;
}

/* --- Verificación mínima de la etapa --- */
$tablas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$roles = (int)$pdo->query('SELECT COUNT(*) FROM roles')->fetchColumn();
$categorias = (int)$pdo->query('SELECT COUNT(*) FROM categorias')->fetchColumn();
$productos = (int)$pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
$usuarios = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();

echo "Tablas: " . implode(', ', $tablas) . PHP_EOL;
echo "Filas base -> roles: {$roles}, categorías: {$categorias}, productos/servicios: {$productos}, usuarios: {$usuarios}" . PHP_EOL;
echo "Instalación terminada." . PHP_EOL;
