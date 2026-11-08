<?php
require_once __DIR__ . '/backend/auth.php';
require_once __DIR__ . '/backend/matomo.php';
require_once __DIR__ . '/backend/comisiones.php';
comisiones_capturar_referencia($conn);
// Buffer de salida para todo el router: navbar.php ya imprime HTML antes de
// llegar al content/*.php de turno, y algunos de esos (curso_detalle.php,
// evento_detalle.php, producto_detalle.php, leccion.php) necesitan poder
// hacer header('Location: ...') más abajo (auto-inscripción al volver de
// crear cuenta, accesos bloqueados, etc.). Sin este buffer, esos redirects
// solo funcionaban por casualidad mientras el HTML de navbar.php cupiera
// bajo el output_buffering de php.ini (4096 bytes) — dejó de alcanzar en
// cuanto el navbar creció con el dropdown de notificaciones.
ob_start();
// El Wizard de una lección se abre en un modal sobre la misma página (para
// no cortar el audio en reproducción, ver _quiz_dinamico_contexto.php) — esta
// petición Ajax responde solo el fragmento de content/quiz_dinamico.php, sin
// navbar/head/footer, igual que ya hace panel/dashboard.php con sus pestañas.
if (($_GET['action'] ?? '') === 'quiz_dinamico' && es_peticion_ajax()) {
  include 'content/quiz_dinamico.php';
  ob_end_flush();
  exit;
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
  <?php include 'content/head.php'; ?>
</head>

<body class="pf-body pf-platform-body<?= es_app_android() ? ' pf-app-shell' : '' ?>">
  <div>
    <?php
    $action = $_GET['action'] ?? 'inicio';
    $navPrefijo = '../';
    $navActivoContiene = 'action=' . $action;
    include 'content/navbar.php';
    ?>

    <?php
    switch ($action) {
      case 'inicio':
        include 'content/inicio.php';
        break;
      case 'ingreso':
        include 'content/ingreso.php';
        break;
      case 'registro':
        include 'content/registro.php';
        break;
      case 'email_verificado':
        include 'content/email_verificado.php';
        break;
      case 'olvide_contrasena':
        include 'content/olvide_contrasena.php';
        break;
      case 'restablecer_contrasena':
        include 'content/restablecer_contrasena.php';
        break;
      case 'cursos':
        include 'content/cursos_catalogo.php';
        break;
      case 'membresia':
        include 'content/membresia.php';
        break;
      case 'actividades':
        include 'content/actividades.php';
        break;
      case 'noticias':
        include 'content/noticias_catalogo.php';
        break;
      case 'noticia':
        include 'content/noticia_detalle.php';
        break;
      case 'curso':
        include 'content/curso_detalle.php';
        break;
      case 'leccion':
        include 'content/leccion.php';
        break;
      case 'eventos':
        include 'content/eventos_catalogo.php';
        break;
      case 'proximo_evento':
        include 'content/proximo_evento.php';
        break;
      case 'evento':
        include 'content/evento_detalle.php';
        break;
      case 'ruta':
        include 'content/ruta_detalle.php';
        break;
      case 'quiz_dinamico':
        include 'content/quiz_dinamico.php';
        break;
      case 'tienda':
        include 'content/tienda_catalogo.php';
        break;
      case 'app':
        include 'content/app_android.php';
        break;
      case 'producto':
        include 'content/producto_detalle.php';
        break;
      case '7a':
        include 'content/7aEdicion.php';
        break;
      case 'landing':
        include 'content/landing.php';
        break;
      case 'perfil_publico':
        include 'content/perfil_publico.php';
        break;
      case 'regalo':
        include 'content/regalo.php';
        break;
      case 'grupo_unirse':
        include 'content/grupo_unirse.php';
        break;
      default:
    }

    include 'content/footer.php';
    ?>
  </div>

  <?php include 'content/scripts.php'; ?>
</body>

</html>
<?php ob_end_flush(); ?>
