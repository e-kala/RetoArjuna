<?php
// Catálogo gobernado de «Funciones» del discernimiento (backend/wizard_funciones.php).
// Cada guardado crea una versión nueva del catálogo con su instantánea; los
// IDs nunca cambian y una función no se borra, se desactiva.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/wizard_funciones.php';
require_role('admin'); requerir_csrf_form();
wizard_funciones_asegurar_esquema($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar_catalogo') {
    try {
        wizard_funciones_guardar_catalogo(
            $conn,
            (array) ($_POST['f'] ?? []),
            (array) ($_POST['nueva'] ?? []),
            (string) ($_POST['version'] ?? ''),
            (string) ($_POST['vigente_desde'] ?? ''),
            (string) ($_POST['nota'] ?? ''),
            (int) ($_SESSION['usuario_perfil_id'] ?? 0)
        );
        echo json_encode(['success' => true, 'redirect' => 'wizard_funciones.php?guardado=1']);
    } catch (Throwable $e) {
        if (!$e instanceof RuntimeException) ra_registrar_error('wizard_funciones.php: ' . $e->getMessage(), __FILE__, __LINE__);
        echo json_encode(['success' => false, 'mensaje' => $e instanceof RuntimeException ? $e->getMessage() : 'No se pudo guardar el catálogo.']);
    }
    exit;
}

$funciones = wizard_funciones_catalogo($conn, true);
$versiones = wizard_funciones_versiones($conn);
$vigente = wizard_funciones_version_vigente($conn);
$usos = [];
foreach ($conn->query('SELECT funcion_id, COUNT(*) n FROM recurso_funciones GROUP BY funcion_id')->fetch_all(MYSQLI_ASSOC) as $u) $usos[(int) $u['funcion_id']] = (int) $u['n'];
$sugerida = preg_match('~^(\d+)\.(\d+)$~', $vigente, $m) ? $m[1] . '.' . ((int) $m[2] + 1) : '';

$pageTitle = 'Funciones del discernimiento'; include __DIR__ . '/_header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h1 class="h4 mb-0">Funciones del discernimiento</h1>
  <a href="quiz_dinamico.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Wizards</a>
</div>
<p class="text-muted small">Catálogo gobernado y versionado. Las personas ven solo el <strong>nombre público</strong>, en una lista corrida y sin estados; el estado normativo y la referencia documental son solo para administración. Cada guardado crea una versión nueva y conserva el historial; las asignaciones ya hechas a Wizards e instrumentos guardan la versión con la que se hicieron.</p>
<?php if (isset($_GET['guardado'])): ?><div class="alert alert-success py-2">Catálogo guardado como versión nueva.</div><?php endif; ?>
<div class="alert alert-light border small">Versión vigente del catálogo: <strong><?= htmlspecialchars($vigente) ?></strong></div>

<form method="post" data-ajax-form>
  <?= csrf_field() ?><input type="hidden" name="accion" value="guardar_catalogo">
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>ID estable</th><th>Nombre público</th><th>Estado (solo admin)</th><th style="width:90px">Orden</th><th>Documento de referencia</th><th>Versión</th><th>Activa</th><th>Usos</th></tr></thead>
    <tbody>
    <?php foreach ($funciones as $f): $fid = (int) $f['id']; ?>
      <tr>
        <td class="text-muted small"><?= $fid ?><div><code><?= htmlspecialchars($f['clave']) ?></code></div></td>
        <td><input class="form-control form-control-sm" name="f[<?= $fid ?>][nombre_publico]" value="<?= htmlspecialchars($f['nombre_publico']) ?>" required maxlength="120"></td>
        <td><select class="form-select form-select-sm" name="f[<?= $fid ?>][estado_normativo]"><option value="normativa" <?= $f['estado_normativo'] === 'normativa' ? 'selected' : '' ?>>Normativa</option><option value="no_canonizada" <?= $f['estado_normativo'] === 'no_canonizada' ? 'selected' : '' ?>>No canonizada</option></select></td>
        <td><input class="form-control form-control-sm" type="number" name="f[<?= $fid ?>][orden]" value="<?= (int) $f['orden'] ?>"></td>
        <td><input class="form-control form-control-sm" name="f[<?= $fid ?>][referencia_documento]" value="<?= htmlspecialchars((string) $f['referencia_documento']) ?>" maxlength="255" placeholder="Documento y versión normativa"></td>
        <td class="small text-muted"><?= htmlspecialchars($f['version']) ?></td>
        <td><input class="form-check-input" type="checkbox" name="f[<?= $fid ?>][activo]" value="1" <?= (int) $f['activo'] === 1 ? 'checked' : '' ?>></td>
        <td class="small"><?= $usos[$fid] ?? 0 ?></td>
      </tr>
    <?php endforeach; ?>
      <tr class="table-light">
        <td class="small text-muted">Nueva</td>
        <td><input class="form-control form-control-sm" name="nueva[nombre_publico]" maxlength="120" placeholder="Nombre público (opcional)"></td>
        <td><select class="form-select form-select-sm" name="nueva[estado_normativo]"><option value="normativa">Normativa</option><option value="no_canonizada">No canonizada</option></select></td>
        <td><input class="form-control form-control-sm" type="number" name="nueva[orden]" placeholder="Auto"></td>
        <td><input class="form-control form-control-sm" name="nueva[referencia_documento]" maxlength="255" placeholder="Obligatorio para agregar"></td>
        <td colspan="3" class="small text-muted">Agregar requiere referencia al documento y versión normativa.</td>
      </tr>
    </tbody>
  </table></div>
  <div class="row g-2 align-items-end">
    <div class="col-sm-3"><label class="form-label small">Número de la versión nueva</label><input class="form-control" name="version" required value="<?= htmlspecialchars($sugerida) ?>" placeholder="1.1"></div>
    <div class="col-sm-3"><label class="form-label small">Vigente desde</label><input class="form-control" type="date" name="vigente_desde" value="<?= date('Y-m-d') ?>"></div>
    <div class="col-sm-4"><label class="form-label small">Nota del cambio</label><input class="form-control" name="nota" maxlength="500" placeholder="Qué cambió y por qué"></div>
    <div class="col-sm-2"><button class="btn btn-success w-100">Guardar nueva versión</button></div>
  </div>
</form>

<h2 class="h6 mt-4">Historial de versiones</h2>
<div class="table-responsive"><table class="table table-sm small">
  <thead><tr><th>Versión</th><th>Vigente desde</th><th>Nota</th><th>Funciones</th><th>Guardó</th><th>Fecha</th></tr></thead>
  <tbody>
  <?php foreach ($versiones as $v): $snap = json_decode((string) $v['snapshot_json'], true) ?: []; ?>
    <tr>
      <td><strong><?= htmlspecialchars($v['version']) ?></strong></td>
      <td><?= htmlspecialchars($v['vigente_desde']) ?></td>
      <td><?= htmlspecialchars((string) $v['nota']) ?></td>
      <td><?= htmlspecialchars(implode(' · ', array_map(fn($f) => $f['nombre_publico'] . ((int) ($f['activo'] ?? 1) ? '' : ' (inactiva)'), $snap))) ?></td>
      <td><?= htmlspecialchars((string) ($v['creado_por_nombre'] ?? 'Sistema')) ?></td>
      <td class="text-muted"><?= htmlspecialchars($v['created_at']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php include __DIR__ . '/_footer.php'; ?>
