-- ============================================================================
-- HIERBALITE · Esquema inicial de base de datos
-- Compatible con MariaDB 10.4+ / MySQL 5.7+ (PHP 7.4)
-- Caracteres: utf8mb4 para acentos, emojis y textos en español.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `hierbalite`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `hierbalite`;

-- ----------------------------------------------------------------------------
-- Roles y usuarios
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `roles` (
  `id`          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre`      VARCHAR(30) NOT NULL,
  `descripcion` VARCHAR(150) NOT NULL DEFAULT '',
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre`         VARCHAR(100) NOT NULL,
  `email`          VARCHAR(190) NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL,
  `rol_id`         TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `activo`         TINYINT(1) NOT NULL DEFAULT 1,
  `verificado`     TINYINT(1) NOT NULL DEFAULT 0,
  `telefono`       VARCHAR(25) DEFAULT NULL,
  `direccion`      VARCHAR(255) DEFAULT NULL,
  `foto`           VARCHAR(255) DEFAULT NULL,
  `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_usuarios_email` (`email`),
  KEY `ix_usuarios_rol` (`rol_id`),
  CONSTRAINT `fk_usuarios_rol` FOREIGN KEY (`rol_id`)
    REFERENCES `roles` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Catálogo de productos y servicios
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `categorias` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre`      VARCHAR(80) NOT NULL,
  `slug`        VARCHAR(80) NOT NULL,
  `descripcion` VARCHAR(255) NOT NULL DEFAULT '',
  `activo`      TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categorias_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `productos` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `categoria_id` INT UNSIGNED NOT NULL,
  `nombre`       VARCHAR(120) NOT NULL,
  `slug`         VARCHAR(120) NOT NULL,
  `tipo`         ENUM('producto','servicio') NOT NULL DEFAULT 'producto',
  `descripcion`  TEXT NOT NULL,
  `precio`       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `stock`        INT UNSIGNED NOT NULL DEFAULT 0,
  `imagen`       VARCHAR(255) DEFAULT NULL,
  `destacado`    TINYINT(1) NOT NULL DEFAULT 0,
  `activo`       TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_productos_slug` (`slug`),
  KEY `ix_productos_categoria` (`categoria_id`),
  KEY `ix_productos_activo` (`activo`, `destacado`),
  CONSTRAINT `fk_productos_categoria` FOREIGN KEY (`categoria_id`)
    REFERENCES `categorias` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Solicitudes de negocio (pedidos, contacto, sugerencias)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `solicitudes` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`       INT UNSIGNED DEFAULT NULL,
  `tipo`             ENUM('pedido','contacto','sugerencia') NOT NULL DEFAULT 'pedido',
  `producto_id`      INT UNSIGNED DEFAULT NULL,
  `cantidad`         INT UNSIGNED NOT NULL DEFAULT 1,
  `mensaje`          TEXT NOT NULL,
  `direccion_entrega` VARCHAR(255) DEFAULT NULL,
  `estado`           ENUM('pendiente','en_proceso','atendida','cancelada') NOT NULL DEFAULT 'pendiente',
  `atendido_por`     INT UNSIGNED DEFAULT NULL,
  `created_at`       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_solicitudes_usuario` (`usuario_id`),
  KEY `ix_solicitudes_estado` (`estado`),
  CONSTRAINT `fk_solicitudes_usuario` FOREIGN KEY (`usuario_id`)
    REFERENCES `usuarios` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_solicitudes_producto` FOREIGN KEY (`producto_id`)
    REFERENCES `productos` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_solicitudes_atendido` FOREIGN KEY (`atendido_por`)
    REFERENCES `usuarios` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Notificaciones y suscripciones push
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `notificaciones` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT UNSIGNED NOT NULL,
  `titulo`     VARCHAR(150) NOT NULL,
  `cuerpo`     TEXT NOT NULL,
  `tipo`       VARCHAR(30) NOT NULL DEFAULT 'info',
  `datos`      LONGTEXT DEFAULT NULL,
  `leida`      TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_notificaciones_usuario` (`usuario_id`, `leida`),
  CONSTRAINT `fk_notificaciones_usuario` FOREIGN KEY (`usuario_id`)
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `push_suscripciones` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`    INT UNSIGNED DEFAULT NULL,
  `endpoint`      TEXT NOT NULL,
  `endpoint_hash` CHAR(64) NOT NULL,
  `p256dh`        TEXT NOT NULL,
  `auth`          TEXT NOT NULL,
  `user_agent`    VARCHAR(255) NOT NULL DEFAULT '',
  `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_push_endpoint` (`endpoint_hash`),
  KEY `ix_push_usuario` (`usuario_id`),
  CONSTRAINT `fk_push_usuario` FOREIGN KEY (`usuario_id`)
    REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Cola de sincronización (operaciones pendientes del navegador)
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `outbox` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`   INT UNSIGNED DEFAULT NULL,
  `operacion`    VARCHAR(80) NOT NULL,
  `entidad`      VARCHAR(50) NOT NULL,
  `entidad_id`   VARCHAR(80) DEFAULT NULL,
  `payload`      LONGTEXT NOT NULL,
  `idempotencia` CHAR(64) NOT NULL,
  `estado`       ENUM('pendiente','enviando','confirmada','error') NOT NULL DEFAULT 'pendiente',
  `intentos`     INT UNSIGNED NOT NULL DEFAULT 0,
  `ultimo_error` TEXT DEFAULT NULL,
  `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `confirmada_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_outbox_idempotencia` (`idempotencia`),
  KEY `ix_outbox_estado` (`estado`),
  CONSTRAINT `fk_outbox_usuario` FOREIGN KEY (`usuario_id`)
    REFERENCES `usuarios` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Contenido editable y auditoría
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `galeria` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slot`          TINYINT UNSIGNED NOT NULL,
  `titulo`        VARCHAR(80) NOT NULL,
  `texto`         VARCHAR(220) NOT NULL,
  `imagen`        VARCHAR(255) NOT NULL,
  `actualizado_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_galeria_slot` (`slot`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `auditoria` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` INT UNSIGNED DEFAULT NULL,
  `accion`     VARCHAR(80) NOT NULL,
  `entidad`    VARCHAR(50) NOT NULL,
  `entidad_id` VARCHAR(80) DEFAULT NULL,
  `detalle`    LONGTEXT DEFAULT NULL,
  `ip`         VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `ix_auditoria_usuario` (`usuario_id`),
  KEY `ix_auditoria_accion` (`accion`),
  CONSTRAINT `fk_auditoria_usuario` FOREIGN KEY (`usuario_id`)
    REFERENCES `usuarios` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Datos base (no secretos). Las credenciales se siembran en install.php.
-- ----------------------------------------------------------------------------

INSERT INTO `roles` (`id`, `nombre`, `descripcion`) VALUES
  (1, 'cliente', 'Cliente de HIERBALITE: catálogo, perfil, solicitudes y notificaciones'),
  (2, 'admin', 'Administrador: usuarios, catálogo, contenido, solicitudes y sincronización')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

INSERT INTO `categorias` (`id`, `nombre`, `slug`, `descripcion`) VALUES
  (1, 'Tés e infusiones', 'tes-e-infusiones', 'Mezclas listas para preparar en casa'),
  (2, 'Hierbas naturales', 'hierbas-naturales', 'Hierbas seleccionadas de EMARI'),
  (3, 'Servicios EMARI', 'servicios-emari', 'Pedidos, entregas y acompañamiento')
ON DUPLICATE KEY UPDATE `descripcion` = VALUES(`descripcion`);

-- Catálogo de ejemplo: se edita desde el panel administrativo en etapas posteriores.
INSERT INTO `productos` (`id`, `categoria_id`, `nombre`, `slug`, `tipo`, `descripcion`, `precio`, `stock`, `imagen`, `destacado`) VALUES
  (1, 2, 'Manzanilla', 'manzanilla', 'producto', 'Flor aromática para infusiones de calma, 50 g.', 45.00, 40, 'galeria/emari-2.svg', 1),
  (2, 2, 'Menta', 'menta', 'producto', 'Hojas frescas secas para apoyar la digestión, 50 g.', 42.00, 35, 'galeria/emari-2.svg', 0),
  (3, 2, 'Jengibre', 'jengibre', 'producto', 'Raíz en rodajas para infusiones energizantes, 100 g.', 55.00, 28, 'galeria/emari-2.svg', 1),
  (4, 2, 'Lavanda', 'lavanda', 'producto', 'Flores de lavanda para relajar, 30 g.', 58.00, 22, 'galeria/emari-2.svg', 0),
  (5, 1, 'Té de manzanilla con jengibre', 'te-manzanilla-jengibre', 'producto', 'Mezcla lista de 5 minutos, 20 bolsitas.', 65.00, 30, 'galeria/emari-1.svg', 1),
  (6, 3, 'Pedido y entrega EMARI', 'pedido-entrega-emari', 'servicio', 'Preparación y entrega de pedidos en la zona local.', 0.00, 999, 'galeria/emari-4.svg', 1)
ON DUPLICATE KEY UPDATE `nombre` = VALUES(`nombre`), `precio` = VALUES(`precio`);

INSERT INTO `galeria` (`slot`, `titulo`, `texto`, `imagen`) VALUES
  (1, 'Tés e infusiones', 'Preparaciones artesanales con hierbas seleccionadas para acompañar tus mañanas y tus noches.', 'galeria/emari-1.svg'),
  (2, 'Hierbas naturales', 'Romero, lavanda, manzanilla y más, conservadas con cuidado para que disfrutes todo su aroma.', 'galeria/emari-2.svg'),
  (3, 'Nuestro espacio', 'Un rincón cálido pensado para descubrir nuevos sabores y llevarte lo mejor de EMARI.', 'galeria/emari-3.svg'),
  (4, 'Pedidos y entregas', 'Preparamos tu pedido con dedicación para que recibas tus productos favoritos donde los necesites.', 'galeria/emari-4.svg')
ON DUPLICATE KEY UPDATE `titulo` = VALUES(`titulo`), `texto` = VALUES(`texto`);
