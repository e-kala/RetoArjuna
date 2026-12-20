<?php
// Dashboard para usuarios normales (no-admin) — a propósito NO usa el shell
// sb-admin-2 de panel/index.php (ese sigue siendo el panel de administración).
// Esto es lo que ve un estudiante justo después de iniciar sesión: se apoya en
// el mismo navbar/paleta de la plataforma pública (crema/naranja/dorado) para
// que se sienta como una plataforma educativa, no una consola administrativa.
require_once __DIR__ . '/../backend/auth.php';
require_once __DIR__ . '/../backend/comisiones.php';
require_once __DIR__ . '/../backend/roles_arjuna.php';
// Enlaces cortos: arjuna.mx/mi-espacio (backend/urls_cortas.php). La
// dirección vieja manda 301 a la corta, conservando ?action=… de la pestaña.
if (!url_es_corta() && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) && !es_peticion_ajax()) {
    $qsMiEspacio = (string) ($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . url_raiz() . '/mi-espacio' . ($qsMiEspacio !== '' ? '?' . $qsMiEspacio : ''), true, 301);
    exit;
}
urls_activar_modo_corto(BASE_URL . '/panel/dashboard.php');
require_login(url_publica('ingreso'));

$usuario = current_user();
$usuarioPerfilId = (int) $usuario['id'];
red_asignar_desde_cookie($conn, $usuarioPerfilId); // registro con enlace de invitación → entra a la red (una vez por sesión)
$notificacionesNoLeidas = notificaciones_no_leidas($usuarioPerfilId);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['accion'] ?? '', array_merge(['guardar_datos_comision','solicitar_retiro_comision','red_sumar_por_correo'], RED11_ACCIONES_USUARIO, RED3_ACCIONES_USUARIO), true)) {
    requerir_csrf_form();$accionComision=$_POST['accion'];$promotor=comisiones_obtener_o_crear_promotor($conn,$usuarioPerfilId);$mensaje='';$errorComision='';
    try {
        if (in_array($accionComision, RED11_ACCIONES_USUARIO, true)) {
            $mensaje=red11_accion_usuario($conn,$usuarioPerfilId,$accionComision,$_POST);
        } elseif (in_array($accionComision, RED3_ACCIONES_USUARIO, true)) {
            $mensaje=red3_accion_usuario($conn,$usuarioPerfilId,$accionComision,$_POST);
        } elseif ($accionComision === 'red_sumar_por_correo') {
            $v11Inv=red11_flag($conn,'relaciones_v11');$nombreSumado=red_sumar_por_correo($conn,$usuarioPerfilId,(string)($_POST['correo']??''));$mensaje=$v11Inv?$nombreSumado:$nombreSumado.' ya forma parte de tu equipo.';
        } elseif ($accionComision === 'guardar_datos_comision') {
            $titular=trim((string)($_POST['titular']??''));$banco=trim((string)($_POST['banco']??''));$clabe=preg_replace('/\D+/','',(string)($_POST['clabe']??''));
            if($titular===''||$banco===''||($clabe===''&&empty($promotor['clabe_cifrada']))||($clabe!==''&&strlen($clabe)!==18))throw new RuntimeException('Captura titular, banco y una CLABE de 18 dígitos.');
            $cifrada=$clabe!==''?comisiones_cifrar($clabe):$promotor['clabe_cifrada'];$ultimos=$clabe!==''?substr($clabe,-4):$promotor['clabe_ultimos4'];$s=$conn->prepare('UPDATE comision_promotores SET titular=?,banco=?,clabe_cifrada=?,clabe_ultimos4=?,datos_validados_at=NULL,datos_validados_por=NULL WHERE id=?');$s->bind_param('ssssi',$titular,$banco,$cifrada,$ultimos,$promotor['id']);$s->execute();$s->close();$mensaje='Datos bancarios guardados de forma segura.';
        } else {
            comisiones_liberar_vencidas($conn,(int)$promotor['id']);$cfg=comisiones_config($conn);
            if(empty($promotor['clabe_cifrada']))throw new RuntimeException('Guarda primero tus datos bancarios.');
            $s=$conn->prepare("SELECT 1 FROM comision_retiros WHERE promotor_id=? AND estado='solicitado' LIMIT 1");$s->bind_param('i',$promotor['id']);$s->execute();$ya=$s->get_result()->fetch_row();$s->close();if($ya)throw new RuntimeException('Ya tienes una solicitud en revisión.');
            $s=$conn->prepare("SELECT COALESCE(SUM(monto_comision),0) total FROM comisiones WHERE promotor_id=? AND estado='disponible'");$s->bind_param('i',$promotor['id']);$s->execute();$total=(float)$s->get_result()->fetch_assoc()['total'];$s->close();if($total<(float)$cfg['minimo_retiro'])throw new RuntimeException('Necesitas al menos $'.number_format((float)$cfg['minimo_retiro'],2).' disponibles.');
            $conn->begin_transaction();$s=$conn->prepare("INSERT INTO comision_retiros(promotor_id,monto) VALUES(?,?)");$s->bind_param('id',$promotor['id'],$total);$s->execute();$retiroId=$s->insert_id;$s->close();$s=$conn->prepare("UPDATE comisiones SET estado='solicitada',retiro_id=? WHERE promotor_id=? AND estado='disponible'");$s->bind_param('ii',$retiroId,$promotor['id']);$s->execute();$s->close();$conn->commit();$mensaje='Solicitud enviada. Administración validará tus datos antes del primer pago.';
        }
    } catch(Throwable $e){$conn->rollback();$errorComision=$e->getMessage();}
    if(es_peticion_ajax()){if(in_array($accionComision,['red3_solicitud','red3_registrar_persona','red3_registro_reenviar','red3_vse_solicitar'],true)&&$errorComision===''){$_SESSION['comision_flash']=$mensaje;$_SESSION['comision_flash_error']=false;}header('Content-Type: application/json');echo json_encode(['success'=>$errorComision==='','mensaje'=>$errorComision?:$mensaje,'reload'=>true]);exit;}
    $_SESSION['comision_flash']=$errorComision?:$mensaje;$_SESSION['comision_flash_error']=$errorComision!=='';header('Location: dashboard.php?action=comisiones');exit;
}

// Paneles por rol (backend/roles_arjuna.php): facilitación, mentoría, «Mi acompañamiento», creación de contenidos.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['accion'] ?? '', ROLES_ACCIONES_USUARIO, true)) {
    requerir_csrf_form();
    $accionRol = $_POST['accion'];
    $mensajeRol = ''; $errorRol = '';
    try { $mensajeRol = roles_accion_usuario($conn, $usuarioPerfilId, $accionRol, $_POST); } catch (Throwable $e) { $errorRol = $e->getMessage(); }
    $volverRol = ['rol_asistencia' => 'facilitacion', 'rol_nota' => 'mentoria', 'rol_consentimiento' => 'acompanamiento', 'rol_solicitud' => 'acompanamiento', 'rol_origen' => 'acompanamiento', 'rol_propuesta' => 'creador'][$accionRol];
    $extraRol = $accionRol === 'rol_asistencia' ? '&g=' . urlencode((string) ($_POST['tipo'] ?? '') . ':' . (int) ($_POST['ref_id'] ?? 0)) . '&fecha=' . urlencode((string) ($_POST['fecha'] ?? '')) : '';
    if (es_peticion_ajax()) { header('Content-Type: application/json'); echo json_encode(['success' => $errorRol === '', 'mensaje' => $errorRol ?: $mensajeRol, 'reload' => true]); exit; }
    $_SESSION['roles_flash'] = $errorRol ?: $mensajeRol; $_SESSION['roles_flash_error'] = $errorRol !== '';
    header('Location: dashboard.php?action=' . $volverRol . $extraRol); exit;
}

// Igual que en panel/index.php: hay que resolver el POST de eliminar compra
// antes de imprimir cualquier HTML, porque content/mis_compras.php se incluye
// después del <head>/navbar — un header() de ahí llegaría tarde.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_compra') {
    requerir_csrf_form();
    $esAjax = es_peticion_ajax();
    $pagoId = (int) ($_POST['pago_id'] ?? 0);
    $stmt = $conn->prepare('DELETE FROM pagos WHERE id = ? AND usuario_id = ?');
    $stmt->bind_param('ii', $pagoId, $usuarioPerfilId);
    $stmt->execute();
    $stmt->close();
    if ($esAjax) {
        echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => 'Registro eliminado.']);
        exit;
    }
    header('Location: ?action=mis_compras');
    exit;
}

// "mis_eventos" es la pestaña de entrada por default — antes había una vista
// "Mi aprendizaje" que combinaba cursos+eventos+reconocimientos+explorar en
// una sola pantalla; se separó en pestañas propias, cada una resuelve sus
// propias consultas en su content/*.php (mismo patrón que ya usaban
// mis_compras.php/perfil.php). El mapeo se centraliza aquí para reusarlo
// tanto en la carga completa como en el corte temprano de Ajax de abajo.
// "mis_cursos" se había quitado de aquí (2026-09-15) porque el navbar ya no
// tenía "Cursos" como sección propia; se restaura (2026-09-18) a petición
// del usuario, junto a "Mis eventos" — pero solo si hay al menos un curso
// activo en el catálogo (si no hay nada que comprar, la pestaña no aporta
// nada y solo confundiría).
$hayCursosActivos = (bool) $conn->query('SELECT 1 FROM cursos WHERE activo = 1 LIMIT 1')->fetch_row();
// "Mis Wizards" solo se muestra si el usuario ya tiene al menos una sesión.
// La funcionalidad se despliega por etapas y producción puede tener todavía
// el código compartido sin sus tablas. No consultar una tabla inexistente:
// ese error sucede antes del primer byte de HTML y Android solo muestra una
// pantalla blanca al entrar a "Mi espacio".
$hayQuizzesDelUsuario = false;
$tablaSesionesQuiz = $conn->query(
    "SELECT 1 FROM information_schema.tables
     WHERE table_schema = DATABASE() AND table_name = 'quiz_dinamico_sesiones'
     LIMIT 1"
);
if ($tablaSesionesQuiz && $tablaSesionesQuiz->num_rows > 0) {
    $stmtHayQuizzes = $conn->prepare('SELECT 1 FROM quiz_dinamico_sesiones WHERE usuario_id = ? AND es_preview=0 LIMIT 1');
    $stmtHayQuizzes->bind_param('i', $usuarioPerfilId);
    $stmtHayQuizzes->execute();
    $hayQuizzesDelUsuario = (bool) $stmtHayQuizzes->get_result()->fetch_row();
    $stmtHayQuizzes->close();
}
if ($tablaSesionesQuiz instanceof mysqli_result) {
    $tablaSesionesQuiz->free();
}
$mapaContenidoPestanas = [
    'inicio' => 'content/inicio_aprendizaje.php',
    'mis_eventos' => 'content/mis_eventos.php',
];
if ($hayCursosActivos) {
    $mapaContenidoPestanas['mis_cursos'] = 'content/mis_cursos.php';
}
$mapaContenidoPestanas['mis_quizzes'] = 'content/quiz_dinamico_resumen.php';
$mapaContenidoPestanas += [
    'mis_compras' => 'content/mis_compras.php',
    'reconocimientos' => 'content/reconocimientos.php',
    'mi_membresia' => 'content/mi_membresia.php',
    'comisiones' => 'content/comisiones.php',
];
// Roles (Red Arjuna v1.1.1, P2): cada panel aparece solo con el rol activo o, «Mi acompañamiento», si hay algo que mostrar.
try {
    if (roles_hay_acompanamiento($conn, $usuarioPerfilId)) $mapaContenidoPestanas['acompanamiento'] = 'content/acompanamiento.php';
    $rolesUsuario = roles_de($conn, $usuarioPerfilId);
    require_once __DIR__ . '/../backend/trayectoria_facilitacion.php';
    if (trayectoria_mostrar_pestana($conn, $usuarioPerfilId)) $mapaContenidoPestanas['trayectoria'] = 'content/trayectoria.php';
    if (isset($rolesUsuario['facilitador'])) $mapaContenidoPestanas['facilitacion'] = 'content/facilitacion.php';
    if (isset($rolesUsuario['mentor'])) $mapaContenidoPestanas['mentoria'] = 'content/mentoria.php';
    if (isset($rolesUsuario['mentor_promotores'])) $mapaContenidoPestanas['mentoria_comercial'] = 'content/mentoria_comercial.php';
    if (isset($rolesUsuario['creador'])) $mapaContenidoPestanas['creador'] = 'content/creador.php';
} catch (Throwable $e) {
    error_log('roles en dashboard: ' . $e->getMessage());
}
$mapaContenidoPestanas += [
    'perfil' => 'content/perfil.php',
    'foro_actividad' => 'content/foro_actividad.php',
    'notificaciones' => 'content/notificaciones.php',
];
$action = $_GET['action'] ?? 'inicio';
$archivoContenido = $mapaContenidoPestanas[$action] ?? $mapaContenidoPestanas['mis_eventos'];
$esMiembro = usuario_tiene_membresia_activa($usuarioPerfilId);

// Cambio de pestaña asíncrono (JS al fondo de este archivo): si la petición
// viene por $.ajax() (misma detección que ya usaba "eliminar_compra" arriba),
// responde SOLO el fragmento HTML de la pestaña — sin head/navbar/barra de
// pestañas — para que el cliente lo inyecte directo en #dashboardTabContent
// sin recargar la página. Una visita directa a la URL (o F5) sigue trayendo
// la página completa, vía el mismo $archivoContenido más abajo.
if (es_peticion_ajax()) {
    include $archivoContenido;
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <?= urls_base_html(BASE_URL . '/panel/dashboard.php') ?>
  <title>Mi espacio — Reto Arjuna</title>
  <link rel="icon" href="../digital-creative/img/favicon.ico">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../assets/css/platform.css?v=3.34">
  <style>
    /* Los content/*.php reutilizados (mis_compras, perfil) traen algunas clases
       de sb-admin-2 (panel/index.php) que aquí no se cargan — se preservan con
       un valor equivalente para que no se vean fuera de lugar. */
    .text-gray-800 { color: #5a5c69; }
    .pf-tab-activa { background:#171717; color:#fff; }
    #dashboardTabContent.pf-cargando { opacity: .45; pointer-events: none; transition: opacity .15s; }
  </style>
</head>
<body class="pf-body pf-user-dashboard<?= es_app_android() ? ' pf-app-shell' : '' ?>">
  <?php $navPrefijo = '../../'; $navActivoContiene = ''; include '../content/navbar.php'; ?>

  <div class="container pf-panel-shell">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-3">
      <div>
        <h1 class="h3 fw-bold mb-1">Hola, <?= htmlspecialchars((string) $usuario['username']) ?> 👋</h1>
        <p class="text-muted mb-0">Este es tu espacio de aprendizaje en el Camino Arjuna.</p>
      </div>
      <?php if ($esMiembro): ?>
        <span class="badge rounded-pill px-3 py-2" style="background:#F6C500;color:#171717;font-size:13px;"><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-icono-membresia" alt=""> Miembro activo</span>
      <?php else: ?>
        <a href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=membresia" class="btn btn-sm fw-bold" style="background:#F6C500;color:#171717;">Hazte miembro</a>
      <?php endif; ?>
    </div>

    <ul class="nav gap-2 mb-4 flex-wrap" id="pestanasDashboard">
      <?php foreach ($mapaContenidoPestanas as $accionPestana => $archivoPestana):
        if (in_array($accionPestana, ['foro_actividad', 'notificaciones'], true)) continue; // se imprimen aparte, abajo (llevan iconos/badge propios)
      ?>
        <li class="nav-item">
          <a class="btn btn-sm pf-tab-link <?= $action === $accionPestana ? 'pf-tab-activa' : 'btn-outline-secondary' ?>" data-accion="<?= $accionPestana ?>" href="?action=<?= $accionPestana ?>">
            <?= ['inicio' => 'Empieza aquí', 'mis_eventos' => 'Mis eventos', 'mis_cursos' => 'Mis cursos', 'mis_quizzes' => 'Mi proceso', 'mis_compras' => 'Mis compras', 'reconocimientos' => 'Mis reconocimientos', 'mi_membresia' => 'Mi membresía', 'comisiones' => 'Promueve y gana', 'acompanamiento' => 'Mi acompañamiento', 'trayectoria' => 'Mi trayectoria', 'facilitacion' => 'Facilitación', 'mentoria' => 'Mentoría', 'mentoria_comercial' => 'Mentoría de promotores', 'creador' => 'Mis contenidos', 'perfil' => 'Mi perfil'][$accionPestana] ?>
          </a>
        </li>
      <?php endforeach; ?>
      <li class="nav-item">
        <a class="btn btn-sm pf-tab-link <?= $action === 'foro_actividad' ? 'pf-tab-activa' : 'btn-outline-secondary' ?>" data-accion="foro_actividad" href="?action=foro_actividad">Mi actividad en el foro</a>
      </li>
      <li class="nav-item">
        <a class="btn btn-sm pf-tab-link <?= $action === 'notificaciones' ? 'pf-tab-activa' : 'btn-outline-secondary' ?>" data-accion="notificaciones" href="?action=notificaciones">
          Notificaciones
          <?php if ($notificacionesNoLeidas > 0): ?><span class="badge rounded-pill bg-danger ms-1"><?= $notificacionesNoLeidas > 9 ? '9+' : $notificacionesNoLeidas ?></span><?php endif; ?>
        </a>
      </li>
    </ul>

    <div id="dashboardTabContent">
      <?php include $archivoContenido; ?>
    </div>
  </div>

  <?php $navPrefijo = '../../'; include '../content/footer.php'; ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-k6d4wzSIapyDyv1kpU366/PK5hCdSbCRGRCMv+eplOQJWyd1fbcAu9OCUj5zNLiq" crossorigin="anonymous"></script>
  <?php include 'content/_ajax_scripts.php'; ?>
  <script src="../content/session_watch.js?v=3" data-check-url="../backend/session_check.php"<?php require_once __DIR__ . '/../backend/sesion_borradores.php'; echo pf_session_watch_atributos(); ?>></script>
<?php require_once __DIR__ . '/../backend/metricas_servidor.php'; metricas_servidor_registrar(); ?>
  <script>
    // Pestañas asíncronas: el clic ya no navega — pide el fragmento HTML de
    // la pestaña por $.ajax() (dashboard.php lo detecta con es_peticion_ajax()
    // y responde solo el contenido, sin layout) y lo inyecta en
    // #dashboardTabContent con $.html() (a diferencia de innerHTML nativo,
    // jQuery SÍ re-ejecuta los <script> que traiga el fragmento — cada
    // content/*.php trae los suyos, ej. el buscador de mis_cursos.php).
    (function () {
      var $contenido = $('#dashboardTabContent');

      function marcarPestanaActiva(accion) {
        $('.pf-tab-link').each(function () {
          var $a = $(this);
          var esActiva = $a.data('accion') === accion;
          $a.toggleClass('pf-tab-activa', esActiva).toggleClass('btn-outline-secondary', !esActiva);
        });
      }

      function cargarPestana(accion, agregarHistorial) {
        var url = window.location.pathname + '?action=' + encodeURIComponent(accion); // pathname: conserva /mi-espacio
        $contenido.addClass('pf-cargando');
        $.ajax({ url: url, method: 'GET', dataType: 'html' })
          .done(function (html) {
            $contenido.html(html);
            marcarPestanaActiva(accion);
            if (agregarHistorial) {
              window.history.pushState({ accion: accion }, '', url);
            }
          })
          .fail(function () {
            $.notify('No se pudo cargar esta sección, intenta de nuevo.', { className: 'error', position: 'top right', autoHideDelay: 4000 });
          })
          .always(function () {
            $contenido.removeClass('pf-cargando');
          });
      }

      $(document).on('click', '.pf-tab-link', function (e) {
        e.preventDefault();
        cargarPestana($(this).data('accion'), true);
      });

      window.addEventListener('popstate', function (e) {
        // Sin estado = salto a un ancla (#...) dentro de la misma pestaña: no recargar
        // (antes mandaba a «Empieza aquí», p. ej. con «¿Qué es la retención?»).
        if (!e.state) return;
        var accion = e.state.accion || 'inicio';
        cargarPestana(accion, false);
      });

      window.history.replaceState({ accion: <?= json_encode($action) ?> }, '', window.location.href);
    })();
  </script>
  <?php require_once __DIR__ . '/../backend/matomo.php'; matomo_snippet(); ?>
</body>
</html>
