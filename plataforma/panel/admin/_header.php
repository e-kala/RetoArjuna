<?php
// Cabecera compartida de todo el panel de administración. Cada archivo de
// panel/admin/*.php debe hacer require_once '../../backend/auth.php'; require_role('admin');
// ANTES de incluir este archivo (así el guard de acceso corre primero).
// Ya NO usa SB Admin 2 (plantilla de terceros retirada por completo) — usa el
// mismo Bootstrap + platform.css (dorado/crema) que el resto del sitio, y el
// navbar compartido de siempre, para que un admin nunca sienta que salió de
// "la plataforma" al entrar a las herramientas de administración.

// Respaldo de notificaciones_programadas mientras no haya un cron job real
// configurado en cPanel (ver notificaciones_config.php): cada vez que un
// admin abre cualquier pantalla, se revisa si hay alguna pendiente ya
// vencida y se envía aquí mismo. El SELECT es barato (índice por estado+
// fecha, LIMIT 20) y no hace nada si no hay pendientes — una vez que el
// cron real esté dado de alta, este respaldo simplemente no encuentra
// trabajo pendiente casi nunca y no añade costo real.
if (function_exists('notificaciones_programadas_procesar_pendientes')) {
    notificaciones_programadas_procesar_pendientes($conn);
}

// "Herramientas más usadas" (ver panel/index.php) — se registra aquí, no en
// cada archivo individual, porque todo panel/admin/*.php ya incluye este
// header. ra_admin_herramienta_registrar_visita() ignora en silencio
// cualquier script que no esté en el catálogo (formularios, endpoints AJAX).
require_once __DIR__ . '/_herramientas.php';
ra_admin_herramienta_registrar_visita($conn, (int) $_SESSION['usuario_perfil_id'], basename($_SERVER['SCRIPT_NAME']));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <script src="<?= htmlspecialchars(BASE_URL) ?>/assets/pf_nav.js?v=1"></script><?php // navegación sin recargar: debe ir antes que cualquier otro script ?>
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= htmlspecialchars($pageTitle ?? 'Admin') ?> · Reto Arjuna</title>
  <link rel="icon" href="../../digital-creative/img/favicon.ico">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../../assets/css/platform.css?v=3.32">
  <!-- jQuery + notify.js (mismo par que ya usa el foro) — jQuery SIEMPRE
       antes que notify.min.js, arma su propio "jQuery" global al analizarse. -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"
    integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g=="
    crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script src="../../content/notify.min.js"></script>
  <style>
    /* notify.js posiciona sus avisos ("top right") pegados al borde superior
       de la ventana por default — en el panel admin eso cae justo detrás/
       encima del navbar fijo (.pf-nav), quedando parcialmente tapado. Se
       empuja explícitamente por debajo del navbar en vez de depender de que
       el z-index alcance (1050 vs 50 — ya debería ganar, pero el reporte
       real era que no se veía completo, así que se resuelve con espacio de
       sobra en vez de solo z-index). */
    .notifyjs-corner { top: 90px !important; }
    @media (max-width: 900px) {
      .notifyjs-corner { top: 140px !important; }
    }
  </style>
</head>
<body class="pf-body pf-admin-body<?= es_app_android() ? ' pf-app-shell' : '' ?>">
  <?php $navPrefijo = '../../../'; $navActivoContiene = ''; include __DIR__ . '/../../content/navbar.php'; ?>

  <div class="container-fluid ra-admin-shell">
    <div class="ra-admin-page-header">
      <a href="../index.php" class="ra-admin-back" aria-label="Volver al panel de administración"><i class="bi bi-arrow-left"></i></a>
      <div>
        <span>Administración</span>
        <strong><?= htmlspecialchars($pageTitle ?? '') ?></strong>
      </div>
    </div>
    <div class="ra-admin-workspace">
      <?php include __DIR__ . '/_nav.php'; ?>
      <main class="ra-admin-content">
      <?php if (($_GET['ver_como'] ?? '') === 'caduco'): ?><div class="alert alert-warning py-2 small">🧪 Pasaron más de 4 horas viendo como una cuenta de prueba, así que volviste sola a tu sesión de admin.</div><?php endif; ?>
