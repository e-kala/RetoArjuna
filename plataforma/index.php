<?php
require_once __DIR__ . '/backend/auth.php';
require_once __DIR__ . '/backend/matomo.php';
require_once __DIR__ . '/backend/comisiones.php';
// Enlaces cortos (backend/urls_cortas.php). arjuna.mx/{slug} es una landing:
// si no existe, 404 real (la de la raíz) en vez de pintar la plataforma.
if (url_es_corta() && ($_GET['action'] ?? '') === 'landing') {
  $slugRaiz = (string) ($_GET['slug'] ?? '');
  $existeLanding = false;
  if ($slugRaiz === 'membresia-camino-arjuna') {
    $existeLanding = true;
  } elseif (url_slug_landing_valido($slugRaiz)) {
    $stmtRaiz = $conn->prepare('SELECT 1 FROM landing_pages WHERE slug = ? AND activo = 1 LIMIT 1');
    $stmtRaiz->bind_param('s', $slugRaiz);
    $stmtRaiz->execute();
    $existeLanding = (bool) $stmtRaiz->get_result()->fetch_row();
    $stmtRaiz->close();
  }
  if (!$existeLanding) {
    require dirname(__DIR__) . '/index.php'; // responde su página 404 y termina
    exit;
  }
}
urls_redirigir_a_corta($_GET); // dirección vieja → 301 a la corta
urls_activar_modo_corto(BASE_URL . '/index.php');
comisiones_capturar_referencia($conn);
red11_capturar_invitacion(); // ?inv=… enlace de invitación al equipo (v1.1): se muestra para aceptar/rechazar en Promueve y gana
if (is_logged_in()) red_asignar_desde_cookie($conn, (int) $_SESSION['usuario_perfil_id']); // registro con enlace de invitación → entra a la red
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
// La portada vieja de la plataforma (index.php sin action, o con una action
// que no existe) ya no se muestra: quien llega aquí viene de algún enlace o
// respaldo roto. Se registra con un código (logs/errores.log) y se manda a
// Mi espacio (con sesión) o a la página principal (sin sesión).
// El acceso al inicio antiguo se registra sin mostrar un aviso al usuario.
function pf_salir_de_inicio_viejo(bool $mostrarAviso = true): void
{
  // «Tu enlace personal» de Promueve y gana (index.php?ref=CÓDIGO, sin página): la referencia
  // ya quedó guardada arriba (comisiones_capturar_referencia); se manda a la portada sin aviso de error.
  if (($_GET['ref'] ?? '') !== '' && !isset($_GET['action'])) {
    $usuarioRef = current_user();
    while (ob_get_level() > 0) ob_end_clean();
    header('Location: ' . ($usuarioRef ? BASE_URL . '/panel/dashboard.php' : rtrim(dirname(BASE_URL), '/') . '/'), true, 302);
    exit;
  }
  $codigo = 'E-' . date('ymd') . '-' . strtoupper(substr(base_convert((string) random_int(46656, 1679615), 10, 36), 0, 4));
  $usuarioAviso = current_user();
  ra_registrar_error('Inicio viejo ' . $codigo . ': uri=' . ($_SERVER['REQUEST_URI'] ?? '')
    . ' | origen=' . ($_SERVER['HTTP_REFERER'] ?? '(directo)')
    . ' | usuario=' . ($usuarioAviso['id'] ?? 'anónimo')
    . ' | agente=' . substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120));
  $destino = $usuarioAviso
    ? BASE_URL . '/panel/dashboard.php'
    : rtrim(dirname(BASE_URL), '/') . '/';
  while (ob_get_level() > 0) ob_end_clean();
  header('Location: ' . $destino . ($mostrarAviso ? '?error_ref=' . urlencode($codigo) : ''), true, 302);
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
        pf_salir_de_inicio_viejo(false);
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
      case 'tutorial_wizard':
        include 'content/tutorial_wizard.php';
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
        pf_salir_de_inicio_viejo();
    }

    include 'content/footer.php';
    ?>
  </div>

  <?php include 'content/scripts.php'; ?>
</body>

</html>
<?php ob_end_flush(); ?>
