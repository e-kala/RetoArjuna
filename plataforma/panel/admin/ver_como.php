<?php
// Selector de «Ver como cuenta de prueba» (ver backend/ver_como.php).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/ver_como.php';
require_role('admin');
ver_como_asegurar_esquema($conn);

$cuentas = ver_como_cuentas($conn);
$bitacora = $conn->query(
    "SELECT l.*, a.username_cache AS admin_nombre, u.username_cache AS cuenta_nombre
     FROM admin_ver_como_log l
     LEFT JOIN usuarios_perfil a ON a.id = l.admin_id
     LEFT JOIN usuarios_perfil u ON u.id = l.usuario_id
     ORDER BY l.id DESC LIMIT 30"
)->fetch_all(MYSQLI_ASSOC);
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$raiz = rtrim(dirname(BASE_URL), '/');
$destinos = [
    BASE_URL . '/panel/dashboard.php' => 'Mi espacio',
    $raiz . '/index.php' => 'Inicio del sitio',
    BASE_URL . '/index.php?action=eventos' => 'Eventos',
    BASE_URL . '/index.php?action=cursos' => 'Cursos',
    BASE_URL . '/index.php?action=membresia' => 'Membresía',
    '' => 'Otra página (pega el enlace)…',
];
$motivos = ['volvio' => 'Volvió', 'cambio' => 'Cambió de cuenta', 'caduco' => 'Caducó', 'salio' => 'Cerró sesión'];

$pageTitle = 'Ver como cuenta de prueba';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">🧪 Ver como cuenta de prueba</h1>
<p class="text-muted small mb-3">
  Entra a una cuenta de prueba sin cerrar tu sesión: verás el sitio exactamente como lo ve esa cuenta (sin permisos de admin).
  Una barra abajo te deja cambiar a otra cuenta de prueba o <strong>volver a tu admin</strong> con un clic; a las <?= VER_COMO_HORAS ?> horas vuelves sola.
  Solo aparecen cuentas marcadas como <em>Prueba</em> en <a href="usuarios.php?tipo=prueba">Usuarios</a>. Con <strong>⚙️ Configurar</strong> eliges con casillas si tiene membresía, cursos, eventos, si es promotor(a), y qué datos reiniciar.
</p>

<form method="post" action="<?= $h(BASE_URL) ?>/backend/ver_como_accion.php" id="formVerComo" class="card p-3 mb-4">
  <?= csrf_field() ?>
  <input type="hidden" name="accion" value="entrar">
  <input type="hidden" name="volver_admin" value="<?= $h($_SERVER['REQUEST_URI'] ?? '') ?>">
  <div class="row g-2 align-items-end mb-3">
    <div class="col-md-4">
      <label class="form-label small fw-semibold" for="vcDestinoSel">Abrir en</label>
      <select class="form-select form-select-sm" id="vcDestinoSel">
        <?php foreach ($destinos as $url => $txt): ?><option value="<?= $h($url) ?>"><?= $h($txt) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-8 d-none" id="vcDestinoOtroCol">
      <label class="form-label small fw-semibold" for="vcDestinoOtro">Enlace de la página (de este sitio)</label>
      <input type="text" class="form-control form-control-sm" id="vcDestinoOtro" placeholder="Ej. https://arjuna.mx/plataforma/index.php?action=evento&slug=…">
    </div>
    <input type="hidden" name="destino" id="vcDestino" value="<?= $h(BASE_URL . '/panel/dashboard.php') ?>">
  </div>

  <?php if (!$cuentas): ?>
    <p class="text-muted mb-0">No hay cuentas de prueba. Marca alguna como <em>Prueba</em> en <a href="usuarios.php">Usuarios</a>.</p>
  <?php else: ?>
    <input type="search" class="form-control form-control-sm mb-2" id="vcBuscar" placeholder="Buscar cuenta…" autocomplete="off" style="max-width:320px">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Cuenta</th><th>Membresía</th><th>Cursos</th><th>Eventos</th><th>Compras</th><th>Stripe</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($cuentas as $c): ?>
            <tr class="pf-vc-fila" data-buscar="<?= $h(mb_strtolower($c['username_cache'] . ' ' . $c['email_cache'])) ?>">
              <td><strong><?= $h($c['username_cache']) ?></strong><br><span class="text-muted small"><?= $h($c['email_cache']) ?></span></td>
              <td><?= (int) $c['con_membresia'] ? '<span class="badge" style="background:#f6c500;color:#111;">Activa</span>' : '<span class="text-muted small">No</span>' ?></td>
              <td><?= (int) $c['cursos'] ?></td>
              <td><?= (int) $c['eventos'] ?></td>
              <td><?= (int) $c['compras'] ?></td>
              <td><?= (int) $c['stripe_modo_prueba'] ? '<span class="badge bg-dark">🧪 prueba</span>' : '<span class="badge bg-danger" title="Esta cuenta pagaría con Stripe real">real</span>' ?></td>
              <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-dark" href="cuenta_prueba.php?id=<?= (int) $c['id'] ?>" title="Membresía, cursos, eventos, promotor, reiniciar datos…">⚙️ Configurar</a> <button class="btn btn-sm btn-warning" name="usuario_id" value="<?= (int) $c['id'] ?>">🧪 Entrar como</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</form>

<section class="card p-3">
  <h2 class="h6 mb-2">Bitácora (últimos 30)</h2>
  <div class="table-responsive">
    <table class="table table-sm small mb-0">
      <thead><tr><th>Admin</th><th>Entró como</th><th>Inicio</th><th>Fin</th><th>Cómo terminó</th></tr></thead>
      <tbody>
        <?php foreach ($bitacora as $b): ?>
          <tr>
            <td><?= $h($b['admin_nombre'] ?? ('#' . $b['admin_id'])) ?></td>
            <td><?= $h($b['cuenta_nombre'] ?? ('#' . $b['usuario_id'])) ?></td>
            <td class="text-nowrap"><?= $h(date('d/m/Y H:i', strtotime($b['inicio']))) ?></td>
            <td class="text-nowrap"><?= $b['fin'] ? $h(date('d/m/Y H:i', strtotime($b['fin']))) : '<span class="text-muted">—</span>' ?></td>
            <td><?= $h($motivos[$b['motivo_fin'] ?? ''] ?? ($b['fin'] ? '' : 'En curso o cerró la ventana')) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$bitacora): ?><tr><td colspan="5" class="text-muted">Nadie ha usado «Ver como» todavía.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<script>
(function () {
  var sel = document.getElementById('vcDestinoSel'), otroCol = document.getElementById('vcDestinoOtroCol');
  var otro = document.getElementById('vcDestinoOtro'), destino = document.getElementById('vcDestino');
  function sync() {
    var esOtro = sel.value === '';
    otroCol.classList.toggle('d-none', !esOtro);
    destino.value = esOtro ? otro.value.trim() : sel.value;
  }
  sel.addEventListener('change', sync); otro.addEventListener('input', sync);
  otro.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  var b = document.getElementById('vcBuscar');
  if (b) {
    b.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    b.addEventListener('input', function () {
      var q = b.value.toLowerCase().trim();
      document.querySelectorAll('.pf-vc-fila').forEach(function (tr) { tr.classList.toggle('d-none', !!q && !tr.dataset.buscar.includes(q)); });
    });
  }
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
