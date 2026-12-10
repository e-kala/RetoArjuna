<?php
// Admin → Usuarios → «Ver perfil»: todo de una persona en una sola pantalla —
// datos de la cuenta, membresía (editar / revocar, con cancelación en Stripe
// vía backend/membresia_revocar.php), grupos (agregar / quitar) y cursos y
// eventos a los que tiene acceso (con «Dar acceso»). Reutiliza los modales
// compartidos _membresia_modal.php y _acceso_modal.php (no se duplican campos).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/membresia_revocar.php';
require_once __DIR__ . '/../../backend/avatar.php';
require_once __DIR__ . '/../../backend/comisiones.php';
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

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// Promueve y gana (pedido 2026-12-10): si es promotor(a), de quién es equipo
// (patrocinio, red_patrocinios) y de quién es cliente (cartera, comision_origenes),
// cómo llegó a cada uno y cuántas personas tiene en su equipo y su cartera.
$pyg = null;
try {
    $q1 = static function (string $sql, int $id) use ($conn): ?array {
        $s = $conn->prepare($sql); $s->bind_param('i', $id); $s->execute(); $f = $s->get_result()->fetch_assoc(); $s->close(); return $f ?: null;
    };
    $pyg = [
        'promotor' => $q1('SELECT * FROM comision_promotores WHERE usuario_id = ?', $id),
        'equipo_de' => $q1('SELECT rp.patrocinador_id, rp.origen, rp.created_at, a.username_cache asignado_por FROM red_patrocinios rp LEFT JOIN usuarios_perfil a ON a.id = rp.asignado_por WHERE rp.usuario_id = ?', $id),
        'cliente_de' => $q1('SELECT o.referente_id, o.fuente, o.modalidad, o.estado, o.evidencia, o.created_at FROM comision_origenes o WHERE o.usuario_id = ?', $id),
        'registrado_por' => $q1("SELECT promotor_usuario_id, tipo, created_at FROM promotor_registros WHERE usuario_id = ?", $id),
        'equipo' => (int) ($q1('SELECT COUNT(*) n FROM red_patrocinios WHERE patrocinador_id = ?', $id)['n'] ?? 0),
        'cartera' => (int) ($q1('SELECT COUNT(*) n FROM comision_origenes WHERE referente_id = ?', $id)['n'] ?? 0),
    ];
} catch (Throwable $e) {
    $pyg = null; // tablas de la red aún no creadas en este entorno
    if (function_exists("ra_registrar_error_suave")) ra_registrar_error_suave("usuario_ver pyg: " . $e->getMessage());
}
$pygPersona = static function (?int $uid) use ($conn, $h): string {
    if (!$uid) return '—';
    return '<a href="usuario_ver.php?id=' . $uid . '" class="fw-semibold">' . $h(red_nombre_usuario($conn, $uid)) . '</a>';
};
$pygOrigenEquipo = ['enlace' => 'Se registró con su enlace de invitación', 'correo' => 'Aceptó una invitación por correo', 'admin' => 'Asignado(a) por Arjuna', 'vinculo' => 'Vinculación de redes', 'registro' => 'Lo/la registró su promotor(a)'];
$pygFuenteCliente = ['enlace' => 'Se registró con su enlace', 'compra' => 'Compró con su enlace o código', 'correo' => 'Invitación', 'admin' => 'Asignado(a) por Arjuna', 'migracion' => 'Historial de la red', 'regalo' => 'Recibió un regalo suyo', 'registro' => 'Lo/la registró su promotor(a)'];

// Para los modales compartidos.
$listaMembresiasModal = $conn->query('SELECT id, nombre FROM membresias WHERE activo = 1 ORDER BY orden ASC')->fetch_all(MYSQLI_ASSOC);
$listaCursosModal = $conn->query('SELECT id, titulo FROM cursos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);
$listaEventosModal = $conn->query('SELECT id, titulo FROM eventos WHERE activo = 1 ORDER BY titulo ASC')->fetch_all(MYSQLI_ASSOC);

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

<?php if ($pyg !== null):
    $pp = $pyg['promotor'];
    $ppAct = $pp && $pp['estado'] === 'activo' && $pp['terminos_version'] !== null;
    [$ppTxt, $ppCls] = !$pp ? ['No es promotor(a)', 'bg-light text-dark border']
        : ($ppAct ? ['Promotor(a) activo(a)', 'bg-success']
        : ($pp['estado'] === 'activo' ? ['Promotor(a) sin activar (no ha aceptado términos)', 'bg-warning text-dark'] : ['Promotor(a) ' . $pp['estado'], 'bg-danger']));
    $altaTxt = ['independiente' => 'Se unió sin invitación (inicia su propia red)', 'pionero' => 'Líder pionero(a)', 'invitacion' => 'Entró por invitación'];
?>
<div class="card border-0 shadow-sm mb-4" id="perfilPromueve"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h3 class="h6 fw-bold mb-0"><i class="bi bi-diagram-3"></i> Promueve y gana</h3>
    <span class="badge <?= $ppCls ?>"><?= $h($ppTxt) ?></span>
  </div>
  <div class="row g-3 small">
    <div class="col-md-4">
      <div class="text-muted text-uppercase fw-semibold" style="font-size:.72rem">Afiliado(a) al equipo de</div>
      <?php if ($pyg['equipo_de']): $ed = $pyg['equipo_de']; ?>
        <div><?= $pygPersona((int) $ed['patrocinador_id']) ?></div>
        <div class="text-muted"><?= $h($pygOrigenEquipo[$ed['origen']] ?? $ed['origen']) ?><?= $ed['origen'] === 'admin' && $ed['asignado_por'] ? ' (' . $h($ed['asignado_por']) . ')' : '' ?> · <?= $fecha($ed['created_at']) ?></div>
      <?php else: ?><div class="text-muted">Sin equipo<?= $ppAct ? ' (inicia su propia red)' : '' ?></div><?php endif; ?>
    </div>
    <div class="col-md-4">
      <div class="text-muted text-uppercase fw-semibold" style="font-size:.72rem">Cliente de</div>
      <?php if ($pyg['cliente_de']): $cd = $pyg['cliente_de']; ?>
        <div><?= $pygPersona((int) $cd['referente_id']) ?><?= $cd['estado'] === 'revision' ? ' <span class="badge bg-warning text-dark">en revisión</span>' : '' ?></div>
        <div class="text-muted"><?= $h($pygFuenteCliente[$cd['fuente']] ?? $cd['fuente']) ?> · <?= $fecha($cd['created_at']) ?> · <?= $cd['modalidad'] === 'remunerada' ? 'remunerada' : 'voluntaria' ?></div>
        <?php if (!empty($cd['evidencia'])): ?><div class="text-muted fst-italic"><?= $h($cd['evidencia']) ?></div><?php endif; ?>
      <?php else: ?><div class="text-muted">No está en la cartera de nadie</div><?php endif; ?>
      <?php if ($pyg['registrado_por']): $rg = $pyg['registrado_por']; ?>
        <div class="mt-1">Registrado(a) por <?= $pygPersona((int) $rg['promotor_usuario_id']) ?> como <?= $rg['tipo'] === 'promotor' ? 'promotor(a)' : 'consumidor(a)' ?> · <?= $fecha($rg['created_at']) ?></div>
      <?php endif; ?>
    </div>
    <div class="col-md-4">
      <div class="text-muted text-uppercase fw-semibold" style="font-size:.72rem">Como promotor(a)</div>
      <?php if ($pp): ?>
        <div>Código: <code><?= $h($pp['codigo']) ?></code><?= !empty($pp['alta_tipo']) ? ' · ' . $h($altaTxt[$pp['alta_tipo']] ?? $pp['alta_tipo']) : '' ?></div>
        <?php if ($pp['terminos_aceptados_at']): ?><div class="text-muted">Aceptó términos el <?= $fecha($pp['terminos_aceptados_at']) ?></div><?php endif; ?>
        <?php if (!empty($pp['estado_motivo']) && $pp['estado'] !== 'activo'): ?><div class="text-muted">Motivo: <?= $h($pp['estado_motivo']) ?></div><?php endif; ?>
      <?php endif; ?>
      <div>Equipo: <strong><?= $pyg['equipo'] ?></strong> · Cartera: <strong><?= $pyg['cartera'] ?></strong></div>
    </div>
  </div>
  <?php if ($registroUtm = trim((string) ($usuario['registro_utm'] ?? ''))): ?>
    <div class="small text-muted mt-2 border-top pt-2">Campaña con la que llegó: <?= $h($registroUtm) ?></div>
  <?php endif; ?>
</div></div>
<?php endif; ?>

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
