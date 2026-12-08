<?php
// Admin → Usuarios → «Ver perfil»: todo de una persona en una sola pantalla —
// datos de la cuenta, membresía (editar / revocar, con cancelación en Stripe
// vía backend/membresia_revocar.php), grupos (agregar / quitar) y cursos y
// eventos a los que tiene acceso (con «Dar acceso»). Reutiliza los modales
// compartidos _membresia_modal.php y _acceso_modal.php (no se duplican campos).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/membresia_revocar.php';
require_once __DIR__ . '/../../backend/avatar.php';
require_role('admin');
requerir_csrf_form();
grupos_asegurar_esquema($conn);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $conn->prepare('SELECT * FROM usuarios_perfil WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$usuario) { header('Location: usuarios.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? '');
    $ok = true;
    $mensaje = '';
    if ($accion === 'revocar_membresia') {
        $r = membresia_revocar($conn, (int) ($_POST['suscripcion_id'] ?? 0), $id);
        $ok = $r['ok'];
        $mensaje = $r['mensaje'];
    } elseif ($accion === 'agregar_grupo') {
        $grupoId = (int) ($_POST['grupo_id'] ?? 0);
        if ($grupoId && grupo_obtener($conn, $grupoId)) {
            grupo_agregar_miembro($conn, $grupoId, $id);
            $mensaje = 'Agregado al grupo.';
        } else {
            $ok = false;
            $mensaje = 'Elige un grupo.';
        }
    } elseif ($accion === 'quitar_grupo') {
        grupo_quitar_miembro($conn, (int) ($_POST['grupo_id'] ?? 0), $id);
        $mensaje = 'Quitado del grupo.';
    }
    $_SESSION['usuario_ver_flash'] = ['ok' => $ok, 'mensaje' => $mensaje];
    if (es_peticion_ajax()) { echo json_encode(['success' => true, 'redirect' => 'usuario_ver.php?id=' . $id]); exit; }
    header('Location: usuario_ver.php?id=' . $id);
    exit;
}
$flash = $_SESSION['usuario_ver_flash'] ?? null;
unset($_SESSION['usuario_ver_flash']);

// Membresías (la vigente primero, luego el historial).
$stmt = $conn->prepare(
    'SELECT s.*, m.nombre AS membresia_nombre FROM membresia_suscripciones s
     LEFT JOIN membresias m ON m.id = s.membresia_id
     WHERE s.usuario_id = ? ORDER BY (s.estado = \'activa\') DESC, s.id DESC'
);
$stmt->bind_param('i', $id);
$stmt->execute();
$suscripciones = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$activa = ($suscripciones && $suscripciones[0]['estado'] === 'activa') ? $suscripciones[0] : null;

// Grupos: a cuáles pertenece y a cuáles se le puede agregar.
$stmt = $conn->prepare('SELECT g.id, g.nombre, g.activo, gu.agregado_at FROM grupo_usuarios gu JOIN grupos g ON g.id = gu.grupo_id WHERE gu.usuario_id = ? ORDER BY g.nombre');
$stmt->bind_param('i', $id);
$stmt->execute();
$misGrupos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
$idsMisGrupos = array_map('intval', array_column($misGrupos, 'id'));
$gruposDisponibles = array_values(array_filter(grupos_listar($conn), fn($g) => !in_array((int) $g['id'], $idsMisGrupos, true)));

// Cursos y eventos con inscripción.
$accesos = [];
$stmt = $conn->prepare('SELECT \'Curso\' tipo, c.titulo, i.metodo, i.created_at FROM curso_inscripciones i JOIN cursos c ON c.id = i.curso_id WHERE i.usuario_id = ?
    UNION ALL SELECT \'Evento\', e.titulo, i.metodo, i.created_at FROM evento_inscripciones i JOIN eventos e ON e.id = i.evento_id WHERE i.usuario_id = ?
    ORDER BY created_at DESC');
$stmt->bind_param('ii', $id, $id);
$stmt->execute();
$accesos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN modo = 'live' THEN monto ELSE 0 END), 0) total FROM pagos WHERE usuario_id = ? AND estado = 'confirmado'");
$stmt->bind_param('i', $id);
$stmt->execute();
$pagos = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Para los modales compartidos.
$listaMembresiasModal = $conn->query('SELECT id, nombre FROM membresias WHERE activo = 1 ORDER BY orden ASC')->fetch_all(MYSQLI_ASSOC);
$listaCursosModal = $conn->query('SELECT id, titulo FROM cursos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$listaEventosModal = $conn->query('SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$fecha = static fn($v) => $v ? date('d/m/Y', strtotime((string) $v)) : '—';
$etiquetaUsuario = $usuario['username_cache'] . ' — ' . $usuario['email_cache'];
$metodos = ['manual' => 'Otorgado por admin', 'propio' => 'Inscripción propia', 'pago' => 'Compra', 'membresia' => 'Membresía', 'regalo' => 'Regalo', 'gratis' => 'Gratis', 'grupo' => 'Grupo', 'stripe' => 'Stripe', 'transferencia' => 'Transferencia', 'oxxo' => 'OXXO'];
$estadosMemb = ['activa' => 'bg-success', 'pendiente' => 'bg-warning text-dark', 'cancelada' => 'bg-secondary', 'vencida' => 'bg-secondary'];
$volverAqui = ['volver' => 'usuario_ver.php', 'volverQuery' => 'id=' . $id];

$pageTitle = 'Perfil de ' . $usuario['username_cache'];
include __DIR__ . '/_header.php';
?>
<a href="usuarios.php" class="small text-decoration-none d-inline-block mb-3"><i class="bi bi-arrow-left"></i> Usuarios</a>

<?php if ($flash && $flash['mensaje'] !== ''): ?>
  <div class="alert <?= $flash['ok'] ? 'alert-success' : 'alert-danger' ?>" role="alert"><?= $h($flash['mensaje']) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-4" id="perfilDatos"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
  <div class="rounded-circle overflow-hidden bg-warning-subtle text-dark fw-bold d-flex align-items-center justify-content-center flex-shrink-0" style="width:64px;height:64px;font-size:1.6rem"><?= avatar_contenido((string) $usuario['username_cache'], $usuario['avatar_cache'] ?? null) ?></div>
  <div class="flex-grow-1">
    <h2 class="h4 mb-1"><?= $h($usuario['username_cache']) ?></h2>
    <div class="text-muted"><?= $h($usuario['email_cache']) ?><?= !empty($usuario['telefono']) ? ' · ' . $h($usuario['telefono']) : '' ?></div>
    <div class="d-flex flex-wrap gap-1 mt-2">
      <span class="badge bg-dark"><?= $h(ucfirst((string) $usuario['rol'])) ?></span>
      <span class="badge <?= (int) $usuario['es_prueba'] === 1 ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>"><?= (int) $usuario['es_prueba'] === 1 ? 'Cuenta de prueba' : 'Cuenta real' ?></span>
      <span class="badge <?= (int) $usuario['activo'] === 1 ? 'bg-success' : 'bg-danger' ?>"><?= (int) $usuario['activo'] === 1 ? 'Activa' : 'Deshabilitada' ?></span>
    </div>
  </div>
  <div class="small text-muted">
    <div>Registro: <strong class="text-dark"><?= $fecha($usuario['created_at']) ?></strong><?= !empty($usuario['registro_origen']) ? ' · ' . $h($usuario['registro_origen']) : '' ?></div>
    <div>Último ingreso: <strong class="text-dark"><?= $fecha($usuario['ultimo_login'] ?? null) ?></strong></div>
    <div>Compras confirmadas: <strong class="text-dark"><?= (int) $pagos['n'] ?></strong> · $<?= number_format((float) $pagos['total'], 2) ?></div>
  </div>
  <div class="d-flex flex-wrap gap-2 w-100">
    <a class="btn btn-sm btn-outline-dark" href="pagos_usuario.php?usuario_id=<?= $id ?>"><i class="bi bi-receipt"></i> Pagos y compras</a>
    <a class="btn btn-sm btn-outline-dark" href="../../index.php?action=perfil_publico&usuario=<?= $id ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Perfil público</a>
  </div>
</div></div>

<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100" id="perfilMembresia"><div class="card-body">
      <h3 class="h6 fw-bold mb-3"><i class="bi bi-star"></i> Membresía</h3>
      <?php if ($activa): ?>
        <div class="border rounded-3 p-3 mb-3">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div>
              <div class="fw-semibold"><?= $h($activa['membresia_nombre'] ?? 'Membresía') ?> <span class="badge bg-success">Activa</span></div>
              <div class="small text-muted">
                <?= $h($metodos[$activa['metodo']] ?? $activa['metodo']) ?><?= $activa['modo'] === 'prueba' ? ' (modo prueba)' : '' ?>
                · desde <?= $fecha($activa['fecha_inicio']) ?>
                · <?= $activa['periodo_actual_fin'] ? 'vigente hasta ' . $fecha($activa['periodo_actual_fin']) : 'sin vencimiento' ?>
                <?= (int) $activa['renovacion_automatica'] === 1 ? ' · 🔁 se renueva sola' : '' ?>
              </div>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="abrirMembresiaModal(<?= $h(json_encode($volverAqui + [
                'titulo' => 'Editar membresía', 'suscripcionId' => (int) $activa['id'], 'usuarioId' => $id, 'usuarioLabel' => $etiquetaUsuario,
                'membresiaId' => (int) $activa['membresia_id'], 'metodo' => $activa['metodo'], 'fechaInicio' => $activa['fecha_inicio'] ?? date('Y-m-d'),
                'caduca' => (bool) $activa['periodo_actual_fin'], 'renovacionAutomatica' => (int) $activa['renovacion_automatica'] === 1,
                'stripeCustomerId' => $activa['stripe_customer_id'] ?? '', 'stripeSubscriptionId' => $activa['stripe_subscription_id'] ?? '', 'notificar' => false,
            ])) ?>)">Editar</button>
            <form method="post" data-ajax-form data-confirm="<?= $h('¿Revocar la membresía de ' . $usuario['username_cache'] . '? Pierde el acceso en este momento' . (!empty($activa['stripe_subscription_id']) ? ' y se cancela su cobro en Stripe (no se le vuelve a cobrar; no hace reembolsos).' : '.')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="accion" value="revocar_membresia">
              <input type="hidden" name="suscripcion_id" value="<?= (int) $activa['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" id="perfilRevocar"><i class="bi bi-x-circle"></i> Revocar membresía</button>
            </form>
          </div>
          <?php if (!empty($activa['stripe_subscription_id'])): ?>
            <div class="form-text">Se paga con Stripe: al revocarla también se cancela el cobro allá.</div>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <p class="text-muted small">No tiene membresía activa.</p>
        <?php if ($listaMembresiasModal): ?>
          <button type="button" class="btn btn-sm btn-outline-primary mb-3" onclick="abrirMembresiaModal(<?= $h(json_encode($volverAqui + ['titulo' => 'Otorgar membresía', 'pagoSugerido' => true, 'usuarioId' => $id, 'usuarioLabel' => $etiquetaUsuario])) ?>)">Otorgar membresía</button>
        <?php endif; ?>
      <?php endif; ?>
      <?php $historial = $activa ? array_slice($suscripciones, 1) : $suscripciones; ?>
      <?php if ($historial): ?>
        <div class="small fw-semibold text-muted mb-1">Historial</div>
        <ul class="list-unstyled small mb-0">
          <?php foreach ($historial as $s): ?>
            <li class="py-1 border-top"><?= $h($s['membresia_nombre'] ?? 'Membresía') ?>
              <span class="badge <?= $estadosMemb[$s['estado']] ?? 'bg-secondary' ?>"><?= $h(ucfirst((string) $s['estado'])) ?></span>
              <span class="text-muted">· <?= $h($metodos[$s['metodo']] ?? $s['metodo']) ?> · <?= $fecha($s['fecha_inicio'] ?? $s['created_at']) ?><?= $s['periodo_actual_fin'] ? ' → ' . $fecha($s['periodo_actual_fin']) : '' ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div></div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100" id="perfilGrupos"><div class="card-body">
      <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
        <h3 class="h6 fw-bold mb-0"><i class="bi bi-people"></i> Grupos</h3>
        <div class="d-flex gap-1 flex-wrap justify-content-end">
          <a href="grupo_form.php" class="btn btn-sm btn-outline-success" id="perfilNuevoGrupo"><i class="bi bi-plus-lg"></i> Nuevo grupo</a>
          <a href="grupos.php" class="btn btn-sm btn-outline-dark" id="perfilConfigGrupos"><i class="bi bi-gear"></i> Configurar grupos</a>
        </div>
      </div>
      <p class="small text-muted">Un grupo le da acceso automático a sus cursos y eventos.</p>
      <?php if ($misGrupos): ?>
        <ul class="list-group list-group-flush mb-3">
          <?php foreach ($misGrupos as $g): ?>
            <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
              <div><a href="grupo_form.php?id=<?= (int) $g['id'] ?>" class="fw-semibold text-decoration-none"><?= $h($g['nombre']) ?></a>
                <?= (int) $g['activo'] === 1 ? '' : '<span class="badge bg-secondary">Inactivo</span>' ?>
                <div class="small text-muted">desde <?= $fecha($g['agregado_at']) ?></div></div>
              <div class="d-flex gap-1">
              <a href="grupo_form.php?id=<?= (int) $g['id'] ?>" class="btn btn-sm btn-outline-primary" title="Editar el grupo: nombre, cursos y eventos que da, miembros">Editar grupo</a>
              <form method="post" data-ajax-form data-confirm="<?= $h('¿Quitar a ' . $usuario['username_cache'] . ' del grupo «' . $g['nombre'] . '»? Pierde el acceso que le daba ese grupo.') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="accion" value="quitar_grupo">
                <input type="hidden" name="grupo_id" value="<?= (int) $g['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Quitar</button>
              </form>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="text-muted small">No pertenece a ningún grupo.</p>
      <?php endif; ?>
      <?php if ($gruposDisponibles): ?>
        <form method="post" data-ajax-form class="mb-0" id="perfilAgregarGrupo">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= $id ?>">
          <input type="hidden" name="accion" value="agregar_grupo">
          <label class="form-label small fw-semibold" for="perfilGrupoSelect">Agregar a un grupo</label>
          <div class="input-group">
            <select class="form-select" name="grupo_id" id="perfilGrupoSelect" required>
              <option value="">Elige un grupo…</option>
              <?php foreach ($gruposDisponibles as $g): ?>
                <option value="<?= (int) $g['id'] ?>"><?= $h($g['nombre']) ?><?= (int) $g['activo'] === 1 ? '' : ' (inactivo)' ?> · <?= (int) $g['total_contenidos'] ?> contenido<?= (int) $g['total_contenidos'] === 1 ? '' : 's' ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-dark">Agregar</button>
          </div>
        </form>
      <?php elseif (!$misGrupos): ?>
        <p class="small text-muted mb-0">Aún no hay grupos. Créalo con «Nuevo grupo».</p>
      <?php endif; ?>
    </div></div>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4" id="perfilAccesos"><div class="card-body">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h3 class="h6 fw-bold mb-0"><i class="bi bi-mortarboard"></i> Cursos y eventos <span class="text-muted fw-normal">(<?= count($accesos) ?>)</span></h3>
    <button type="button" class="btn btn-sm btn-outline-primary" onclick="abrirAccesoModal(<?= $h(json_encode($volverAqui + ['usuarioId' => $id, 'usuarioLabel' => $etiquetaUsuario])) ?>)">Dar acceso</button>
  </div>
  <?php if ($accesos): ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Contenido</th><th>Tipo</th><th>Cómo lo obtuvo</th><th>Fecha</th></tr></thead>
      <tbody>
        <?php foreach ($accesos as $a): ?>
          <tr><td><?= $h($a['titulo']) ?></td><td><?= $h($a['tipo']) ?></td><td><?= $h($metodos[$a['metodo']] ?? ($a['metodo'] ?: '—')) ?></td><td><?= $fecha($a['created_at']) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php else: ?>
    <p class="text-muted small mb-0">No está inscrito en ningún curso ni evento. (Los que tenga por membresía o grupo no aparecen aquí hasta que entre a ellos.)</p>
  <?php endif; ?>
</div></div>

<?php include __DIR__ . '/_membresia_modal.php'; ?>
<?php include __DIR__ . '/_acceso_modal.php'; ?>
<?php include __DIR__ . '/_footer.php'; ?>
