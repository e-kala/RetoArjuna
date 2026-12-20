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

// Botón ← de la cabecera: regresa al nivel anterior (formulario → su listado,
// lecciones → curso/evento…), no siempre a la raíz del panel. Una página puede
// fijar $adminVolverUrl antes de incluir este header para decidirlo ella.
if (!function_exists('ra_admin_volver_url')) {
    function ra_admin_volver_url(mysqli $conn, string $script): string
    {
        $g = static fn(string $k): string => (string) ($_GET[$k] ?? '');
        $gi = static fn(string $k): int => (int) ($_GET[$k] ?? 0);
        $fijos = [
            'actividad_form' => 'actividades.php', 'cupon_form' => 'cupones.php',
            'email_campana_form' => 'email_campanas.php', 'evento_inscritos' => 'eventos.php',
            'foro_categoria_form' => 'foro.php', 'grupo_form' => 'grupos.php',
            'landing_form' => 'landing_pages.php', 'membresia_form' => 'membresias.php',
            'navbar_link_form' => 'navbar_links.php', 'noticia_form' => 'noticias.php',
            'notificacion_difusion_form' => 'notificaciones_config.php', 'pagos_usuario' => 'pagos.php',
            'producto_form' => 'productos.php', 'promocion_form' => 'promociones.php',
            'quiz_dinamico_form' => 'quiz_dinamico.php', 'wizard_funciones' => 'quiz_dinamico.php',
            'ruta_form' => 'rutas.php', 'usuario_form' => 'usuarios.php',
            'usuario_ver' => 'usuarios.php', 'cuenta_prueba' => 'usuarios.php',
        ];
        if (isset($fijos[$script])) {
            return $fijos[$script];
        }
        switch ($script) {
            case 'contenido_form':
                return $g('tipo') === 'evento' ? 'eventos.php' : 'cursos.php';
            case 'compradores':
                return $g('clase') === 'producto' ? 'productos.php' : 'cursos.php';
            case 'kit_promotor':
                $t = $g('tipo') !== '' ? $g('tipo') : 'evento';
                return ['curso' => 'cursos.php', 'producto' => 'productos.php'][$t] ?? 'eventos.php';
            case 'lecciones':
                return $gi('evento_id') > 0 ? 'eventos.php' : 'cursos.php';
            case 'leccion_form':
                if ($gi('evento_id') > 0) return 'lecciones.php?evento_id=' . $gi('evento_id');
                if ($gi('curso_id') > 0) return 'lecciones.php?curso_id=' . $gi('curso_id');
                return 'cursos.php';
            case 'quiz_form':
                $s = $conn->prepare('SELECT curso_id, evento_id FROM lecciones WHERE id = ?');
                $lid = $gi('leccion_id');
                $s->bind_param('i', $lid);
                $s->execute();
                $l = $s->get_result()->fetch_assoc();
                $s->close();
                if (!$l) return 'cursos.php';
                return 'leccion_form.php?id=' . $lid . ((int) $l['evento_id'] > 0
                    ? '&evento_id=' . (int) $l['evento_id'] : '&curso_id=' . (int) $l['curso_id']);
            case 'wizard_voz_spike':
                return $gi('quiz') > 0 ? 'quiz_dinamico_form.php?id=' . $gi('quiz') : 'quiz_dinamico.php';
        }
        return '../index.php';
    }
}
$adminVolverUrl = $adminVolverUrl ?? ra_admin_volver_url($conn, basename($_SERVER['SCRIPT_NAME'], '.php'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= htmlspecialchars($pageTitle ?? 'Admin') ?> · Reto Arjuna</title>
  <link rel="icon" href="../../digital-creative/img/favicon.ico">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../../assets/css/platform.css?v=3.34">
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
    /* App Android (checklist 2026-12-10). En línea a propósito: el WebView conserva platform.css en caché.
       1) Tablas: max-height:78vh dejaba la tabla en 0 px en celulares cuyo WebView da vh≈0 (solo se veía
          su borde bajo «23 en total»). En la app la tabla crece con la página; se desplaza de lado si es ancha.
       2) Cabecera «Administración» y barra oscura más bajas. */
    .pf-app-shell.pf-admin-body .table-responsive { max-height: none; overflow-y: visible; }
    .pf-app-shell.pf-admin-body .table-responsive > .table > thead th { position: static; }
    .pf-app-shell .ra-admin-shell { margin-top: 10px; }
    .pf-app-shell .ra-admin-page-header { gap: 8px; margin-bottom: 8px; }
    .pf-app-shell .ra-admin-back { width: 34px; height: 34px; flex-basis: 34px; border-radius: 10px; }
    .pf-app-shell .ra-admin-page-header span { font-size: .6rem; }
    .pf-app-shell .ra-admin-page-header strong { font-size: 1.05rem; }
    .pf-app-shell .ra-admin-nav { margin-bottom: 14px; padding: 5px 8px; gap: 3px; }
    .pf-app-shell .ra-admin-nav a { padding: 6px 10px; font-size: .78rem; }
    .pf-app-shell .ra-admin-nav-buscador { margin: 0 2px; }
    .pf-app-shell .ra-admin-nav-buscador input { padding-top: 5px; padding-bottom: 5px; }
    /* Cabecera con ← fija al hacer scroll (igual que la barra lateral), y la
       barra lateral se acomoda debajo de ella. --ra-nav-alto = navbar del sitio
       (fijo en escritorio admin; en móvil se oculta al bajar, ver navbar.php). */
    .pf-admin-body { --ra-nav-alto: 75px; --ra-cab-alto: 58px; }
    .ra-admin-page-header {
      position: sticky; top: var(--ra-nav-alto); z-index: 45;
      margin: 0 -8px 14px; padding: 8px;
      background: var(--pf-bg); border-radius: 0 0 14px 14px;
    }
    .ra-admin-page-header strong { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
    .ra-admin-page-header > div { min-width: 0; }
    .ra-admin-nav { top: calc(var(--ra-nav-alto) + var(--ra-cab-alto) + 8px); max-height: calc(100vh - var(--ra-nav-alto) - var(--ra-cab-alto) - 100px); }
    @media (max-width: 860px) {
      .pf-admin-body { --ra-nav-alto: 0px; }
      .ra-admin-nav { top: calc(var(--ra-cab-alto) + 4px); }
    }
    .pf-app-shell.pf-admin-body { --ra-nav-alto: var(--pf-app-safe-top, 0px); --ra-cab-alto: 50px; }
    .pf-app-shell .ra-admin-page-header { margin-left: -10px; margin-right: -10px; padding: 8px 10px; border-radius: 0; }
    .pf-app-shell .ra-admin-nav { top: calc(var(--ra-nav-alto) + var(--ra-cab-alto)); }
    /* Botón «Ir arriba»: aparece después de bajar un poco. */
    .ra-admin-arriba {
      position: fixed; right: 22px; bottom: 22px; z-index: 1040;
      width: 46px; height: 46px; border-radius: 50%;
      display: inline-flex; align-items: center; justify-content: center;
      opacity: 0; visibility: hidden; transform: translateY(10px);
      transition: opacity .2s, transform .2s, visibility .2s;
    }
    .ra-admin-arriba.visible { opacity: 1; visibility: visible; transform: none; }
    .pf-app-shell .ra-admin-arriba { bottom: calc(88px + env(safe-area-inset-bottom, 0px)); right: 14px; }
  </style>
</head>
<body class="pf-body pf-admin-body<?= es_app_android() ? ' pf-app-shell' : '' ?>">
  <?php $navPrefijo = '../../../'; $navActivoContiene = ''; include __DIR__ . '/../../content/navbar.php'; ?>

  <div class="container-fluid ra-admin-shell">
    <div class="ra-admin-page-header">
      <a href="<?= htmlspecialchars($adminVolverUrl) ?>" class="ra-admin-back" aria-label="Regresar" title="Regresar"><i class="bi bi-arrow-left"></i></a>
      <div>
        <span>Administración</span>
        <strong><?= htmlspecialchars($pageTitle ?? '') ?></strong>
      </div>
    </div>
    <div class="ra-admin-workspace">
      <?php include __DIR__ . '/_nav.php'; ?>
      <main class="ra-admin-content">
      <?php if (($_GET['ver_como'] ?? '') === 'caduco'): ?><div class="alert alert-warning py-2 small">🧪 Pasaron más de 4 horas viendo como una cuenta de prueba, así que volviste sola a tu sesión de admin.</div><?php endif; ?>
