<?php
declare(strict_types=1);

/* ==========================================================================
   HIERBA LITE - API y vistas generadas en el SERVIDOR (PHP)
   --------------------------------------------------------------------------
   La misma información se sirve de tres formas:

     api/hierbas.php                -> JSON   (datos remotos que consume la PWA)
     api/hierbas.php?formato=html   -> fragmento HTML pintado por PHP
     api/hierbas.php?formato=pagina -> página HTML completa pintada por PHP

   Filtros opcionales:
     ?propiedad=calma|digestion|energia|defensas
     ?id=manzanilla

   La PWA (servidor.js) pide el JSON; si no hay red o no existe PHP,
   usa la copia local incrustada en el navegador.
   ========================================================================== */

/* Por defecto se responde JSON; los formatos HTML lo sobrescriben más abajo. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('X-Generado-Por: PHP ' . PHP_VERSION);

$horaServidor = date('c');

$hierbas = [
    [
        'id'          => 'manzanilla',
        'nombre'      => 'Manzanilla',
        'emoji'       => '🌼',
        'alias'       => 'La calma en taza',
        'minutos'     => 5,
        'propiedades' => ['calma'],
        'preparacion' => '1 cucharada de flores en 250 ml de agua a 90 °C, 5 minutos tapada, colar y beber tibia.',
        'dato'        => 'Se toma mejor después de la cena y sin endulzar para aprovechar su sabor dulce natural.',
    ],
    [
        'id'          => 'menta',
        'nombre'      => 'Menta',
        'emoji'       => '🌿',
        'alias'       => 'Digestión ligera',
        'minutos'     => 5,
        'propiedades' => ['digestion'],
        'preparacion' => '8 hojas frescas (o 1 cucharada seca) en 250 ml de agua hirviendo, 5 minutos tapada.',
        'dato'        => 'Si la dejas enfriar y la cubres, conserva más aroma.',
    ],
    [
        'id'          => 'jengibre',
        'nombre'      => 'Jengibre',
        'emoji'       => '🫚',
        'alias'       => 'La raíz caliente',
        'minutos'     => 10,
        'propiedades' => ['energia'],
        'preparacion' => '3 rodajas finas en 250 ml de agua, hervir 10 minutos a fuego bajo y colar.',
        'dato'        => 'Con un poco de limón y miel se vuelve una bebida reconfortante en invierno.',
    ],
    [
        'id'          => 'lavanda',
        'nombre'      => 'Lavanda',
        'emoji'       => '💜',
        'alias'       => 'El aroma que relaja',
        'minutos'     => 3,
        'propiedades' => ['calma'],
        'preparacion' => 'Una pizca de flores (1 cdta.) en 250 ml de agua a 90 °C, 3 minutos; no excederse porque amarga.',
        'dato'        => 'Un puñado seco en el cajón también perfuma la ropa.',
    ],
    [
        'id'          => 'calendula',
        'nombre'      => 'Caléndula',
        'emoji'       => '🌻',
        'alias'       => 'Flor de la piel',
        'minutos'     => 10,
        'propiedades' => ['defensas'],
        'preparacion' => '2 cucharadas de pétalos en 250 ml de agua hirviendo, 10 minutos, colar.',
        'dato'        => 'Templada sirve como enjuague; siempre conviene consultar a un profesional de salud.',
    ],
    [
        'id'          => 'romero',
        'nombre'      => 'Romero',
        'emoji'       => '🌲',
        'alias'       => 'La hierba del recuerdo',
        'minutos'     => 5,
        'propiedades' => ['energia', 'digestion'],
        'preparacion' => '1 ramita pequeña en 250 ml de agua hirviendo, 5 minutos; combina bien con toronja.',
        'dato'        => 'En la antigüedad se colgaba en las casas por su aroma persistente.',
    ],
];

$receta = [
    'titulo' => 'Receta del día: té de manzanilla con jengibre',
    'minutos' => 5,
    'pasos' => [
        'Hierve 500 ml de agua y déjala reposar un minuto (90 °C, sin hervir fuerte).',
        'Añade 1 cucharada de manzanilla y 3 rodajas finas de jengibre.',
        'Tapa la tetera y espera 5 minutos: la manzanilla se infusa y el jengibre se suelta.',
        'Cuela, agrega miel al gusto y sirve tibia, ideal después de la cena.',
    ],
];

$propiedadesValidas = ['calma', 'digestion', 'energia', 'defensas'];

function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function filtrar(array $lista, ?string $propiedad, ?string $id): array
{
    if ($id !== null && $id !== '') {
        return array_values(array_filter($lista, static function ($item) use ($id) {
            return $item['id'] === $id;
        }));
    }
    if ($propiedad !== null && $propiedad !== '' && $propiedad !== 'todas') {
        return array_values(array_filter($lista, static function ($item) use ($propiedad) {
            return in_array($propiedad, $item['propiedades'], true);
        }));
    }
    return $lista;
}

function nombrePropiedad(string $clave): string
{
    $tabla = [
        'calma'     => 'Calmante',
        'digestion' => 'Digestiva',
        'energia'   => 'Energizante',
        'defensas'  => 'Defensas',
    ];
    return $tabla[$clave] ?? $clave;
}

/* ------------------------- selección de la consulta ---------------------- */

$propiedad = isset($_GET['propiedad']) ? (string)$_GET['propiedad'] : '';
$id        = isset($_GET['id']) ? (string)$_GET['id'] : '';
$seleccion = filtrar($hierbas, $propiedad, $id);

/* ------------------------------- JSON ----------------------------------- */

$datos = [
    'servidor' => [
        'motor'     => 'PHP ' . PHP_VERSION,
        'generado'  => $horaServidor,
        'aplicacion'=> 'Hierba Lite - Herbalife EMARI',
        'api'       => 'hierbas.php',
    ],
    'filtros'  => [
        'propiedad'     => $propiedad !== '' ? $propiedad : 'todas',
        'propiedades'   => $propiedadesValidas,
        'resultado'     => count($seleccion),
    ],
    'receta'    => $receta,
    'hierbas'   => $seleccion,
];

$formato = isset($_GET['formato']) ? strtolower(trim((string)$_GET['formato'])) : 'json';

/* --------------------- vista: fragmento HTML (PHP) ----------------------- */

if ($formato === 'html') {
    header('Content-Type: text/html; charset=utf-8');
    if (!$seleccion) {
        echo '<p class="remoto__vacio">El servidor no encontró hierbas con ese filtro.</p>';
        exit;
    }
    foreach ($seleccion as $item) {
        $props = array_map('nombrePropiedad', $item['propiedades']);
        echo '<article class="ficha ficha--servidor">' . "\n";
        echo '  <span class="ficha__sello ficha__sello--servidor">Servidor</span>' . "\n";
        echo '  <div class="ficha__emoji" aria-hidden="true">' . h($item['emoji']) . '</div>' . "\n";
        echo '  <h3>' . h($item['nombre']) . '</h3>' . "\n";
        echo '  <p class="ficha__alias">“' . h($item['alias']) . '”</p>' . "\n";
        echo '  <p class="ficha__texto">' . h($item['preparacion']) . '</p>' . "\n";
        echo '  <p class="ficha__dato"><strong>Dato del servidor:</strong> ' . h($item['dato']) . '</p>' . "\n";
        echo '  <p class="ficha__meta">' . (int)$item['minutos'] . ' min · ' . h(implode(' · ', $props)) . '</p>' . "\n";
        echo '</article>' . "\n";
    }
    exit;
}

/* ------------------- vista: página HTML completa (PHP) ------------------- */

if ($formato === 'pagina') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, follow">
  <title>Vista del servidor · Hierbas EMARI</title>
  <style>
    :root { --hoja:#3f6b4f; --hoja-claro:#7ba05b; --papel:#f4f6ec; --crema:#fdfdf7;
            --miel:#d99a4e; --tinta:#2c3a2e; --texto:#4a5a4c; --borde:#e2e8d8; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:"Trebuchet MS","Segoe UI",Arial,sans-serif; line-height:1.7;
           color:var(--texto); background:var(--papel); padding:32px 18px 60px; }
    .caja { max-width:960px; margin:0 auto; }
    header { background:linear-gradient(160deg,#e8efdb,#f7f8ef); border:1px solid var(--borde);
             border-radius:28px; padding:26px 26px 22px; text-align:center; margin-bottom:26px; }
    h1 { font-family:"Century Gothic","Futura",sans-serif; color:var(--tinta); margin:8px 0 6px; font-size:2rem; }
    .sello { display:inline-block; padding:5px 16px; border-radius:999px; background:rgba(63,107,79,.12);
             border:1px solid rgba(63,107,79,.35); color:var(--hoja); font-size:.74rem;
             font-weight:700; letter-spacing:2px; text-transform:uppercase; }
    .meta { font-size:.85rem; color:#6a7a6c; margin:6px 0 0; }
    .rejilla { display:grid; gap:16px; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); }
    article { background:var(--crema); border:1px solid var(--borde); border-radius:22px; padding:18px 20px; }
    .ico { font-size:2rem; }
    h3 { font-family:"Century Gothic","Futura",sans-serif; color:var(--tinta); margin:6px 0 2px; }
    .alias { font-style:italic; color:var(--hoja); margin:0 0 8px; font-size:.9rem; }
    .dato { font-size:.9rem; }
    .meta2 { display:inline-block; margin-top:10px; padding:3px 12px; border-radius:999px;
             background:rgba(217,154,78,.14); border:1px solid rgba(217,154,78,.42);
             color:#a8712f; font-size:.72rem; font-weight:700; }
    .receta { background:rgba(63,107,79,.07); border:1px solid rgba(63,107,79,.3); border-radius:24px;
              padding:20px 24px; margin-top:26px; }
    .receta h2 { color:var(--tinta); font-family:"Century Gothic","Futura",sans-serif; margin-top:0; }
    .volver { display:inline-block; margin-top:26px; padding:10px 22px; border-radius:999px;
              background:var(--hoja); color:#fff; text-decoration:none; font-weight:700; }
    .volver:hover { background:var(--hoja-claro); }
    .aviso { background:#fff6e8; border:1px solid rgba(217,154,78,.5); border-radius:16px;
             padding:12px 16px; font-size:.9rem; margin-top:18px; }
  </style>
</head>
<body>
  <div class="caja">
    <header>
      <p class="sello">Pantalla generada en el servidor</p>
      <h1><?php echo h($receta['titulo']); ?></h1>
      <p class="meta">
        Renderizada por <strong><?php echo h('PHP ' . PHP_VERSION); ?></strong>
        el <?php echo h(date('d/m/Y H:i:s')); ?>
        · <?php echo (int)count($seleccion); ?> hierbas en la respuesta
        · <?php echo h($propiedad !== '' ? 'filtro: ' . $propiedad : 'sin filtro'); ?>
      </p>
    </header>

    <div class="rejilla">
      <?php foreach ($seleccion as $item) : ?>
        <article>
          <span class="ico" aria-hidden="true"><?php echo h($item['emoji']); ?></span>
          <h3><?php echo h($item['nombre']); ?></h3>
          <p class="alias">“<?php echo h($item['alias']); ?>”</p>
          <p><?php echo h($item['preparacion']); ?></p>
          <p class="dato"><strong>Dato:</strong> <?php echo h($item['dato']); ?></p>
          <span class="meta2"><?php echo (int)$item['minutos']; ?> min ·
            <?php echo h(implode(' · ', array_map('nombrePropiedad', $item['propiedades']))); ?>
          </span>
        </article>
      <?php endforeach; ?>
    </div>

    <section class="receta">
      <h2>🫖 Receta del día</h2>
      <ol>
        <?php foreach ($receta['pasos'] as $paso) : ?>
          <li><?php echo h($paso); ?></li>
        <?php endforeach; ?>
      </ol>
      <p><strong>Tiempo de infusión:</strong> <?php echo (int)$receta['minutos']; ?> minutos.</p>
    </section>

    <p class="aviso">
      Esta página <strong>no se genera en el navegador</strong>: PHP la arriba en el servidor y
      el cliente la recibe ya en HTML. La PWA consume la misma información en
      <a href="hierbas.php?formato=json">JSON</a>.
    </p>

    <a class="volver" href="../index.html">← Volver a la aplicación</a>
  </div>
</body>
</html>
    <?php
    exit;
}

/* -------------------------------- JSON ---------------------------------- */

echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
