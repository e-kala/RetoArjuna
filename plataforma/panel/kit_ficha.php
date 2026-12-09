<?php
// Ficha del Kit de promotor SIN el menú de Mi espacio, para el panel lateral
// de Promueve y gana (content/_kit_promotor_catalogo.php la carga en un
// iframe al elegir un contenido, como en wireframe-programa-comisiones.html).
// Reutiliza content/kit_promotor.php tal cual: mismas reglas de elegibilidad,
// mensajes, piezas con QR y documentos. En celular el catálogo sigue abriendo
// la ficha en su página (dashboard.php?action=comisiones&kit=…).
require_once __DIR__ . '/../backend/auth.php';
require_once __DIR__ . '/../backend/comisiones.php';
require_login('../index.php?action=ingreso');
$usuario = current_user();
$usuarioPerfilId = (int) $usuario['id'];
$_GET['kit'] = (int) ($_GET['kit'] ?? 0);
$kitEmbebido = true;
header('X-Frame-Options: SAMEORIGIN');
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <script src="<?= htmlspecialchars(BASE_URL) ?>/assets/pf_nav.js?v=1"></script><?php // navegación sin recargar: debe ir antes que cualquier otro script ?>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kit de promotor — Reto Arjuna</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../assets/css/platform.css?v=3.32">
  <style>html,body{background:transparent;margin:0;padding:0;overflow:hidden}#kitFicha{margin-bottom:0!important;box-shadow:none!important}</style>
</head>
<body class="pf-body">
  <?php include __DIR__ . '/content/kit_promotor.php'; ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-k6d4wzSIapyDyv1kpU366/PK5hCdSbCRGRCMv+eplOQJWyd1fbcAu9OCUj5zNLiq" crossorigin="anonymous"></script>
  <script>
  // Avisa su alto al catálogo para que el iframe no tenga barra de scroll propia.
  (function () {
    function avisar() { try { parent.postMessage({ pfKitAltura: document.documentElement.scrollHeight }, location.origin); } catch (e) {} }
    if (window.ResizeObserver) new ResizeObserver(avisar).observe(document.body);
    window.addEventListener('load', avisar);
    document.addEventListener('shown.bs.tab', avisar);
    avisar();
  })();
  </script>
</body>
</html>
