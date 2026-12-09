<meta charset="utf-8" />
  <script src="<?= htmlspecialchars(BASE_URL) ?>/assets/pf_nav.js?v=1"></script><?php // navegación sin recargar: debe ir antes que cualquier otro script ?>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
<?php
require_once __DIR__ . '/../backend/seo.php';
seo_render_meta(seo_datos_pagina($conn));
// Métricas: recordar utm_source/utm_campaign (enlaces compartidos, anuncios).
if (function_exists('metricas_recordar_utm')) metricas_recordar_utm();
?>
<link rel="icon" href="digital-creative/img/favicon.ico">
<!-- Bootstrap se mantiene cargado: varias vistas internas (ingreso, registro,
     detalle de curso, lección) todavía usan su grid/clases y no forman parte
     de este rediseño. platform.css se carga después y no choca con eso. -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
  integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous" />
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"
  integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g=="
  crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="assets/css/platform.css?v=3.32">
<script src="content/notify.min.js"></script>
<script src="assets/contenido_likes.js?v=1" defer></script>
<script src="assets/compartir.js?v=1" defer></script>
<script src="assets/hora_local.js?v=4" defer></script>
