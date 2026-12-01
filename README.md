# HIERBALITE

HIERBALITE es una aplicación web progresiva (PWA) de hierbas naturales, tés e infusiones de EMARI. Reúne un catálogo de productos, cuenta de cliente, gestión de pedidos, notificaciones y un panel administrativo con roles, con funcionamiento offline y sincronización con el servidor.

## Características

- **PWA instalable:** manifest, iconos y service worker para usar la aplicación como app.
- **Catálogo EMARI:** productos y servicios organizados por categorías, con detalle, precio y disponibilidad.
- **Cuenta de cliente:** registro, inicio de sesión, perfil y cambio de contraseña.
- **Pedidos y solicitudes:** creación y consulta de solicitudes asociadas al cliente.
- **Notificaciones:** avisos dentro de la aplicación y marcado de leídos.
- **Panel administrativo:** gestión de usuarios, productos, categorías, solicitudes, galería y auditoría según el rol.
- **Funcionamiento offline:** copias reales en IndexedDB y cola de operaciones pendientes.
- **Sincronización idempotente:** reenvío seguro de operaciones sin duplicar registros.
- **API y base de datos:** API en PHP/PDO con MySQL como fuente de verdad.
- **Diseño responsive:** interfaz adaptable a móvil, tableta y escritorio.
- **Seguridad:** sesión con cookie HttpOnly, CSRF, validación en servidor y contraseñas con hash.
- **Elementos del dispositivo:** vibración, geolocalización, orientación, batería, cámara y estado de red con degradación clara.
