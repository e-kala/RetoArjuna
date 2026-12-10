<?php
// Configurar una cuenta de prueba con casillas (2026-12-09). Lógica en
// backend/cuentas_prueba.php; solo cuentas «Prueba» que no sean admin.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/cuentas_prueba.php';
require_role('admin');

$uid = (int) ($_GET['id'] ?? $_POST['usuario_id'] ?? 0);
$adminId = (int) $_SESSION['usuario_perfil_id'];
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerir_csrf_form();
    try {
        $_SESSION['cp_flash'] = [true, cp_aplicar($conn, $uid, $adminId, $_POST)];
    } catch (Throwable $e) {
        $_SESSION['cp_flash'] = [false, $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar: ' . $e->getMessage()];
        if (!$e instanceof RuntimeException) ra_registrar_error_suave('cuenta_prueba: ' . $e->getMessage());
    }
    header('Location: cuenta_prueba.php?id=' . $uid);
    exit;
}

try {
    $est = cp_estado($conn, $uid);
} catch (RuntimeException $e) {
    $pageTitle = 'Configurar cuenta de prueba';
    include __DIR__ . '/_header.php';
    echo '<div class="alert alert-warning">' . $h($e->getMessage()) . ' <a href="ver_como.php">Volver</a></div>';
    include __DIR__ . '/_footer.php';
    exit;
}
$cat = cp_catalogos($conn);
$bitacora = cp_bitacora($conn, $uid);
$flash = $_SESSION['cp_flash'] ?? null;
unset($_SESSION['cp_flash']);
$c = $est['cuenta'];
$memActual = (int) ($est['membresia']['membresia_id'] ?? 0);
$memStripeReal = $est['membresia'] && $est['membresia']['metodo'] === 'stripe' && $est['membresia']['modo'] === 'live';
$red3 = function_exists('red3_on') && red3_on($conn);
$hoy = date('Y-m-d');

$pageTitle = 'Configurar cuenta de prueba';
include __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <a href="ver_como.php" class="small text-decoration-none">← Cuentas de prueba</a>
    <h1 class="h4 mb-0 mt-1">🧪 Configurar: <?= $h($c['username_cache']) ?></h1>
    <div class="text-muted small"><?= $h($c['email_cache']) ?> · elige cómo debe estar la cuenta y guarda. Solo afecta a esta cuenta de prueba.</div>
  </div>
  <form method="post" action="<?= $h(BASE_URL) ?>/backend/ver_como_accion.php" class="d-flex gap-2 align-items-center">
    <?= csrf_field() ?><input type="hidden" name="accion" value="entrar"><input type="hidden" name="usuario_id" value="<?= (int) $uid ?>">
    <input type="hidden" name="volver_admin" value="<?= $h($_SERVER['REQUEST_URI'] ?? '') ?>">
    <select class="form-select form-select-sm" name="destino" aria-label="Abrir en">
      <option value="<?= $h(BASE_URL) ?>/panel/dashboard.php">Mi espacio</option>
      <option value="<?= $h(BASE_URL) ?>/panel/dashboard.php?action=comisiones">Promueve y gana</option>
      <option value="<?= $h(BASE_URL) ?>/index.php?action=eventos">Eventos</option>
      <option value="<?= $h(BASE_URL) ?>/index.php?action=cursos">Cursos</option>
      <option value="<?= $h(BASE_URL) ?>/index.php?action=membresia">Membresía</option>
    </select>
    <button class="btn btn-sm btn-warning text-nowrap">🧪 Entrar como</button>
  </form>
</div>

<?php if ($flash): ?><div class="alert alert-<?= $flash[0] ? 'success' : 'danger' ?>"><?= $h($flash[1]) ?></div><?php endif; ?>

<form method="post" id="cpForm">
  <?= csrf_field() ?><input type="hidden" name="usuario_id" value="<?= (int) $uid ?>">
  <div class="row g-3">
    <div class="col-lg-6">
      <section class="card p-3 h-100">
        <h2 class="h6">Membresía</h2>
        <div class="form-check"><input class="form-check-input" type="radio" name="membresia" value="0" id="cpMem0" <?= $memActual ? '' : 'checked' ?>><label class="form-check-label" for="cpMem0">Sin membresía</label></div>
        <?php foreach ($cat['membresias'] as $m): ?>
          <div class="form-check"><input class="form-check-input" type="radio" name="membresia" value="<?= (int) $m['id'] ?>" id="cpMem<?= (int) $m['id'] ?>" <?= $memActual === (int) $m['id'] ? 'checked' : '' ?>><label class="form-check-label" for="cpMem<?= (int) $m['id'] ?>"><?= $h($m['nombre']) ?> <span class="text-muted small">(activa, sin fecha de fin)</span></label></div>
        <?php endforeach; ?>
        <?php if ($memStripeReal): ?><div class="alert alert-warning small mt-2 mb-0">Tiene una membresía de Stripe <strong>real</strong>: aquí no se quita. Cancélala desde Usuarios.</div><?php endif; ?>
      </section>
    </div>
    <div class="col-lg-6">
      <section class="card p-3 h-100">
        <h2 class="h6">Promueve y gana</h2>
        <?php foreach (['no' => ['No es promotor(a)', 'Como alguien que nunca se unió: sin equipo ni invitaciones recibidas; se le puede volver a invitar.'], 'invitado' => ['Promotor(a) sin aceptar términos', 'Tiene código, pero aún debe aceptar los términos.'], 'activo' => ['Promotor(a) activo(a)', 'Términos aceptados; ve Herramientas, Ganancias, etc.']] as $v => [$t, $d]): ?>
          <div class="form-check mb-1"><input class="form-check-input" type="radio" name="promotor" value="<?= $v ?>" id="cpProm<?= $v ?>" <?= $est['promotor'] === $v ? 'checked' : '' ?>><label class="form-check-label" for="cpProm<?= $v ?>"><?= $t ?><div class="small text-muted"><?= $d ?></div></label></div>
        <?php endforeach; ?>
        <?php if (!$red3): ?><div class="small text-muted mt-1">Nota: Promueve y gana v3 está apagado en este entorno.</div><?php endif; ?>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="card p-3 h-100">
        <h2 class="h6">Cursos <span class="text-muted small fw-normal">(con acceso)</span></h2>
        <?php if (!$cat['cursos']): ?><p class="small text-muted mb-0">No hay cursos activos.</p><?php endif; ?>
        <div style="max-height:260px;overflow:auto">
        <?php foreach ($cat['cursos'] as $cu): ?>
          <div class="form-check"><input class="form-check-input" type="checkbox" name="cursos[]" value="<?= (int) $cu['id'] ?>" id="cpCur<?= (int) $cu['id'] ?>" <?= in_array((int) $cu['id'], $est['cursos'], true) ? 'checked' : '' ?>><label class="form-check-label small" for="cpCur<?= (int) $cu['id'] ?>"><?= $h($cu['titulo']) ?></label></div>
        <?php endforeach; ?>
        </div>
      </section>
    </div>
    <div class="col-lg-6">
      <section class="card p-3 h-100">
        <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><h2 class="h6 mb-0">Eventos <span class="text-muted small fw-normal">(inscrita)</span></h2>
          <input type="search" class="form-control form-control-sm" id="cpEvBuscar" placeholder="Buscar evento…" style="max-width:200px" autocomplete="off"></div>
        <div class="form-check form-switch small mb-1"><input class="form-check-input" type="checkbox" id="cpEvProximos" checked><label class="form-check-label" for="cpEvProximos">Solo próximos y los ya marcados</label></div>
        <div style="max-height:260px;overflow:auto" id="cpEventos">
        <?php foreach ($cat['eventos'] as $ev): $marc = in_array((int) $ev['id'], $est['eventos'], true); $prox = $ev['fecha_inicio'] && substr((string) $ev['fecha_inicio'], 0, 10) >= $hoy; ?>
          <div class="form-check cp-ev" data-buscar="<?= $h(mb_strtolower($ev['titulo'])) ?>" data-prox="<?= ($prox || $marc) ? 1 : 0 ?>"><input class="form-check-input" type="checkbox" name="eventos[]" value="<?= (int) $ev['id'] ?>" id="cpEv<?= (int) $ev['id'] ?>" <?= $marc ? 'checked' : '' ?>><label class="form-check-label small" for="cpEv<?= (int) $ev['id'] ?>"><?= $h($ev['titulo']) ?> <span class="text-muted"><?= $ev['fecha_inicio'] ? $h(date('d/m/Y', strtotime($ev['fecha_inicio']))) : '' ?></span></label></div>
        <?php endforeach; ?>
        <p class="small text-muted mb-0 d-none" id="cpEvVacio">No hay eventos con ese filtro.</p>
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="card p-3 h-100">
        <h2 class="h6">Cuenta</h2>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="stripe_prueba" value="1" id="cpStripe" <?= (int) $c['stripe_modo_prueba'] ? 'checked' : '' ?>><label class="form-check-label" for="cpStripe">Pagar con Stripe de prueba <span class="small text-muted">(tarjeta 4242…, sin cobro real)</span></label></div>
        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="correo_verificado" value="1" id="cpVerif" <?= $c['email_verificado_at'] !== null ? 'checked' : '' ?>><label class="form-check-label" for="cpVerif">Correo verificado <span class="small text-muted">(apágalo para probar el aviso de verificación)</span></label></div>
      </section>
    </div>
    <div class="col-lg-6">
      <section class="card p-3 h-100 border-warning">
        <h2 class="h6">Reiniciar datos <span class="text-muted small fw-normal">(se borran al guardar)</span></h2>
        <?php foreach (CP_REINICIOS as $k => [$t, $d]): $n = $est['conteos'][$k] ?? null; ?>
          <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="reiniciar[]" value="<?= $k ?>" id="cpR<?= $k ?>"><label class="form-check-label small" for="cpR<?= $k ?>"><strong><?= $h($t) ?></strong><?= $n !== null ? ' <span class="badge bg-light text-dark border">' . (int) $n . '</span>' : '' ?> <span class="text-muted">— <?= $h($d) ?></span></label></div>
        <?php endforeach; ?>
      </section>
    </div>
  </div>
  <div class="d-flex gap-2 mt-3 mb-4"><button class="btn btn-dark" id="cpGuardar">Guardar cambios</button><a class="btn btn-outline-secondary" href="cuenta_prueba.php?id=<?= (int) $uid ?>">Descartar</a></div>
</form>

<section class="card p-3">
  <h2 class="h6 mb-2">Últimos cambios</h2>
  <?php if (!$bitacora): ?><p class="small text-muted mb-0">Sin cambios todavía.</p><?php else: ?>
  <ul class="small mb-0 ps-3"><?php foreach ($bitacora as $b): ?><li><?= $h(date('d/m/Y H:i', strtotime($b['created_at']))) ?> · <?= $h($b['admin'] ?? '') ?>: <?= $h($b['cambios']) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>
</section>
<script>
(function () {
  var buscar = document.getElementById('cpEvBuscar'), prox = document.getElementById('cpEvProximos'), vacio = document.getElementById('cpEvVacio');
  function filtrar() {
    var q = buscar.value.toLowerCase().trim(), n = 0;
    document.querySelectorAll('.cp-ev').forEach(function (e) {
      var ok = (!q || e.dataset.buscar.includes(q)) && (q || !prox.checked || e.dataset.prox === '1' || e.querySelector('input').checked);
      e.classList.toggle('d-none', !ok); if (ok) n++;
    });
    vacio.classList.toggle('d-none', n > 0);
  }
  buscar.addEventListener('input', filtrar); prox.addEventListener('change', filtrar);
  buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  filtrar();
  document.getElementById('cpForm').addEventListener('submit', function (e) {
    var r = Array.prototype.map.call(document.querySelectorAll('[name="reiniciar[]"]:checked'), function (i) { return i.nextElementSibling.querySelector('strong').textContent; });
    if (r.length && !confirm('Se borrarán: ' + r.join(', ') + '. ¿Continuar?')) { e.preventDefault(); return; }
    document.getElementById('cpGuardar').disabled = true;
  });
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
