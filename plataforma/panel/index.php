<?php
// Dashboard de administración — ya NO usa SB Admin 2 (retirado por completo).
// Mismo Bootstrap + platform.css (dorado/crema) que el resto del sitio.
require_once __DIR__ . '/../backend/auth.php';
require_once __DIR__ . '/admin/_herramientas.php';
require_login('../index.php?action=ingreso');

$usuario = current_user();
$esAdmin = $usuario['rol'] === 'admin';

// Igual que en dashboard.php: hay que resolver el POST de eliminar compra
// antes de imprimir cualquier HTML, porque content/mis_compras.php se incluye
// después del <head>/navbar — un header() de ahí llegaría tarde.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_compra') {
    requerir_csrf_form();
    $esAjax = es_peticion_ajax();
    $pagoId = (int) ($_POST['pago_id'] ?? 0);
    $usuarioPerfilId = (int) $_SESSION['usuario_perfil_id'];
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

$action = $_GET['action'] ?? 'inicio';

// Este dashboard (con las tarjetas de herramientas de administración) es solo
// para admins — cualquier otra persona que llegue aquí de alguna forma (link
// viejo, favorito) se manda a su propio dashboard de estudiante en vez de
// enseñarle herramientas que no puede usar.
if (!$esAdmin && $action === 'inicio') {
    header('Location: dashboard.php');
    exit;
}

if ($esAdmin && $action === 'inicio') {
    // Solo datos reales (como el Dashboard): sin cuentas de prueba ni de administración, solo pagos live.
    $real = "es_prueba = 0 AND rol <> 'admin'";
    $realU = "u.es_prueba = 0 AND u.rol <> 'admin'";
    $totalUsuarios = (int) $conn->query("SELECT COUNT(*) AS n FROM usuarios_perfil WHERE $real")->fetch_assoc()['n'];
    $usuariosActivos = (int) $conn->query("SELECT COUNT(*) AS n FROM usuarios_perfil WHERE $real AND activo = 1")->fetch_assoc()['n'];
    $totalCursos = (int) $conn->query('SELECT COUNT(*) AS n FROM cursos')->fetch_assoc()['n'];
    $cursosPublicados = (int) $conn->query('SELECT COUNT(*) AS n FROM cursos WHERE activo = 1')->fetch_assoc()['n'];
    // Solo transferencias — un pago con tarjeta "pendiente" es un intento
    // incompleto, no algo que espere una decisión del admin (ver pestaña
    // "Incompletos" de pagos.php).
    $pagosPendientes = (int) $conn->query("SELECT COUNT(*) AS n FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE p.estado = 'pendiente' AND p.metodo_pago = 'transferencia' AND p.modo = 'live' AND $realU")->fetch_assoc()['n'];
    $pagosConfirmados = (int) $conn->query("SELECT COUNT(*) AS n FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE p.estado = 'confirmado' AND p.modo = 'live' AND $realU")->fetch_assoc()['n'];
    $miembrosActivos = (int) $conn->query("SELECT COUNT(DISTINCT s.usuario_id) AS n FROM membresia_suscripciones s JOIN usuarios_perfil u ON u.id = s.usuario_id WHERE s.estado = 'activa' AND s.modo = 'live' AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW()) AND $realU")->fetch_assoc()['n'];

    $pctUsuariosActivos = $totalUsuarios > 0 ? (int) round($usuariosActivos / $totalUsuarios * 100) : 0;
    $pctCursosPublicados = $totalCursos > 0 ? (int) round($cursosPublicados / $totalCursos * 100) : 0;
    $totalPagosResueltos = $pagosConfirmados + $pagosPendientes;
    $pctPagosConfirmados = $totalPagosResueltos > 0 ? (int) round($pagosConfirmados / $totalPagosResueltos * 100) : 0;
    $pctMiembros = $totalUsuarios > 0 ? (int) round($miembrosActivos / $totalUsuarios * 100) : 0;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <script src="<?= htmlspecialchars(BASE_URL) ?>/assets/pf_nav.js?v=1"></script><?php // navegación sin recargar: debe ir antes que cualquier otro script ?>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Panel admin — Reto Arjuna</title>
  <link rel="icon" href="../digital-creative/img/favicon.ico">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/css/bootstrap.min.css" rel="stylesheet"
    integrity="sha384-SgOJa3DmI69IUzQ2PVdRZhwQ+dy64/BUtbMJw1MZ8t5HZApcHrRKUc4W0kG879m7" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.12.1/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../assets/css/platform.css?v=3.32">
  <style>
    /* Los content/*.php reutilizados (mis_compras, perfil) traen alguna clase
       vieja de SB Admin 2 que ya no se carga — se preserva con un valor
       equivalente para que no se vean fuera de lugar. */
    .text-gray-800 { color: #5a5c69; }
  </style>
</head>
<body class="pf-body pf-admin-home<?= es_app_android() ? ' pf-app-shell' : '' ?>">
  <?php $navPrefijo = '../../'; $navActivoContiene = ''; include '../content/navbar.php'; ?>

  <div class="container pf-panel-shell">
    <?php if ($action === 'mis_compras'): ?>
      <?php include 'content/mis_compras.php'; ?>
    <?php elseif ($action === 'mi_membresia'): ?>
      <?php include 'content/mi_membresia.php'; ?>
    <?php elseif ($action === 'perfil'): ?>
      <?php include 'content/perfil.php'; ?>
    <?php elseif ($action === 'notificaciones'): ?>
      <?php include 'content/notificaciones.php'; ?>
    <?php else: ?>

      <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 gap-3">
        <div>
          <h1 class="h3 fw-bold mb-1">Panel de administración</h1>
          <p class="text-muted mb-0">Hola, <?= htmlspecialchars((string) $usuario['username']) ?> — esto es lo que está pasando en la plataforma.</p>
        </div>
        <div class="d-flex gap-2">
          <a href="admin/index.php" class="btn btn-outline-dark btn-sm"><i class="bi bi-speedometer2"></i> Dashboard</a>
          <a href="../index.php" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-box-arrow-up-right"></i> Ver la plataforma</a>
        </div>
      </div>

      <div class="row row-cols-1 row-cols-md-2 row-cols-lg-4 g-3 mb-5">
        <div class="col">
          <div class="ra-stat-card">
            <div class="ra-stat-label">Usuarios activos</div>
            <div class="ra-stat-value"><?= $usuariosActivos ?> <span class="text-muted fs-6 fw-normal">/ <?= $totalUsuarios ?></span></div>
            <div class="ra-stat-bar"><span style="width:<?= $pctUsuariosActivos ?>%;"></span></div>
          </div>
        </div>
        <div class="col">
          <div class="ra-stat-card">
            <div class="ra-stat-label">Cursos publicados</div>
            <div class="ra-stat-value"><?= $cursosPublicados ?> <span class="text-muted fs-6 fw-normal">/ <?= $totalCursos ?></span></div>
            <div class="ra-stat-bar"><span style="width:<?= $pctCursosPublicados ?>%;"></span></div>
          </div>
        </div>
        <div class="col">
          <div class="ra-stat-card">
            <div class="ra-stat-label">Pagos confirmados</div>
            <div class="ra-stat-value"><?= $pagosConfirmados ?> <span class="text-muted fs-6 fw-normal">/ <?= $totalPagosResueltos ?></span></div>
            <div class="ra-stat-bar"><span style="width:<?= $pctPagosConfirmados ?>%;"></span></div>
            <?php if ($pagosPendientes > 0): ?>
              <a href="admin/pagos.php?tab=pendientes" class="small d-block mt-2" style="color:#B8860B;"><?= $pagosPendientes ?> pendiente<?= $pagosPendientes === 1 ? '' : 's' ?> por revisar →</a>
            <?php endif; ?>
          </div>
        </div>
        <div class="col">
          <div class="ra-stat-card">
            <div class="ra-stat-label">Miembros activos</div>
            <div class="ra-stat-value"><?= $miembrosActivos ?> <span class="text-muted fs-6 fw-normal">/ <?= $totalUsuarios ?></span></div>
            <div class="ra-stat-bar"><span style="width:<?= $pctMiembros ?>%;"></span></div>
          </div>
        </div>
      </div>

      <?php
      $prefijarAdmin = static function (array $herramienta): array {
          $herramienta['href'] = 'admin/' . $herramienta['href'];
          return $herramienta;
      };
      $masUsadas = array_map($prefijarAdmin, ra_admin_herramientas_mas_usadas($conn, (int) $usuario['id']));
      $hrefsMasUsadas = array_column($masUsadas, 'href');
      ?>
      <?php if ($masUsadas): ?>
        <div class="mb-4">
          <h2 class="h5 fw-bold mb-2"><i class="bi bi-star-fill text-warning"></i> Tus herramientas más usadas</h2>
          <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            <?php foreach ($masUsadas as $h): ?>
              <div class="col">
                <a href="<?= htmlspecialchars($h['href']) ?>" class="ra-tool-card">
                  <div class="ra-tool-icon"><i class="bi <?= $h['icono'] ?>"></i></div>
                  <div>
                    <h3><?= htmlspecialchars($h['titulo']) ?></h3>
                    <p><?= htmlspecialchars($h['texto']) ?></p>
                  </div>
                </a>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="mb-3">
        <h2 class="h5 fw-bold mb-2">Herramientas</h2>
        <div class="position-relative" style="max-width:280px;width:100%;">
          <i class="bi bi-search position-absolute top-50 translate-middle-y text-muted" style="left:12px;"></i>
          <input type="search" id="buscadorHerramientas" class="form-control ps-5" placeholder="Buscar herramienta..." autocomplete="off">
        </div>
      </div>
      <p class="text-muted small d-none" id="herramientasSinResultados">Ninguna herramienta coincide con la búsqueda.</p>
      <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3" id="listaHerramientas">
        <?php
        // Ya resaltadas arriba en "Más usadas" — no se repiten aquí abajo.
        $herramientas = array_filter(array_map($prefijarAdmin, ra_admin_herramientas()), static function (array $h) use ($hrefsMasUsadas): bool {
            return !in_array($h['href'], $hrefsMasUsadas, true);
        });
        ?>
        <?php foreach ($herramientas as $h): ?>
          <div class="col" data-buscar="<?= htmlspecialchars(mb_strtolower($h['titulo'] . ' ' . $h['texto'])) ?>">
            <a href="<?= htmlspecialchars($h['href']) ?>" class="ra-tool-card">
              <div class="ra-tool-icon"><i class="bi <?= $h['icono'] ?>"></i></div>
              <div>
                <h3><?= htmlspecialchars($h['titulo']) ?></h3>
                <p><?= htmlspecialchars($h['texto']) ?></p>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>

    <?php endif; ?>
  </div>

  <?php $navPrefijo = '../../'; include '../content/footer.php'; ?>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.5/dist/js/bootstrap.bundle.min.js"
    integrity="sha384-k6d4wzSIapyDyv1kpU366/PK5hCdSbCRGRCMv+eplOQJWyd1fbcAu9OCUj5zNLiq" crossorigin="anonymous"></script>
  <script>
  // Buscador en tiempo real de las tarjetas de "Herramientas" — comparten su
  // catálogo con la barra lateral (no vienen de la base de datos), así que filtrar
  // en el navegador es instantáneo y no necesita ida y vuelta al servidor
  // (a diferencia de los buscadores de cursos/eventos/productos, que sí
  // consultan la base de datos porque esas listas sí crecen).
  (function () {
    const input = document.getElementById('buscadorHerramientas');
    if (!input) return;
    const tarjetas = document.querySelectorAll('#listaHerramientas [data-buscar]');
    const sinResultados = document.getElementById('herramientasSinResultados');

    function quitarAcentos(texto) {
      const mapa = { á: 'a', é: 'e', í: 'i', ó: 'o', ú: 'u', ñ: 'n', ü: 'u' };
      return texto.replace(/[áéíóúñü]/g, function (c) { return mapa[c]; });
    }

    input.addEventListener('input', function () {
      const termino = quitarAcentos(input.value.trim().toLowerCase());
      let visibles = 0;
      tarjetas.forEach(function (tarjeta) {
        const coincide = quitarAcentos(tarjeta.dataset.buscar).includes(termino);
        tarjeta.classList.toggle('d-none', !coincide);
        if (coincide) visibles++;
      });
      sinResultados.classList.toggle('d-none', visibles > 0);
    });
  })();
  </script>
  <?php include 'content/_ajax_scripts.php'; ?>
  <?php require_once __DIR__ . '/../backend/matomo.php'; matomo_snippet(); ?>
</body>
</html>
