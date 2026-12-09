<?php
// Admin → Roles y acompañamiento (Arquitectura Red Arjuna v1.1.1, P2).
// Roles con estado y motivo, asignaciones de facilitación, mentoría formativa
// y mentoría comercial, permisos/propuestas de creadores y solicitudes de
// cambio. Lógica: backend/roles_arjuna.php. Un modal por tipo de asignación
// (no se duplica el formulario por fila).
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/comisiones.php';
require_once __DIR__ . '/../../backend/roles_arjuna.php';
require_role('admin');
requerir_csrf_form();
roles_asegurar_esquema($conn);
$adminId = (int) $_SESSION['usuario_perfil_id'];
$mensaje = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $mensaje = roles_admin_accion($conn, (string) ($_POST['accion'] ?? ''), $_POST, $adminId);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$f = static fn($d) => $d ? date('d/m/Y', strtotime((string) $d)) : '—';
$tab = (string) ($_POST['tab'] ?? $_GET['tab'] ?? 'roles');
$roles = $conn->query('SELECT r.*, u.username_cache, u.email_cache, a.username_cache asignador FROM usuario_roles r JOIN usuarios_perfil u ON u.id=r.usuario_id LEFT JOIN usuarios_perfil a ON a.id=r.asignado_por ORDER BY r.estado="activo" DESC, r.rol, u.username_cache')->fetch_all(MYSQLI_ASSOC);
$fac = $conn->query("SELECT f.*, u.username_cache FROM rol_facilitacion f JOIN usuarios_perfil u ON u.id=f.facilitador_id ORDER BY f.estado='vigente' DESC, f.id DESC LIMIT 200")->fetch_all(MYSQLI_ASSOC);
$men = $conn->query("SELECT m.*, mu.username_cache mentor, pu.username_cache participante, su.username_cache suplente FROM rol_mentoria m JOIN usuarios_perfil mu ON mu.id=m.mentor_id JOIN usuarios_perfil pu ON pu.id=m.participante_id LEFT JOIN usuarios_perfil su ON su.id=m.suplente_id ORDER BY m.estado='vigente' DESC, m.id DESC LIMIT 200")->fetch_all(MYSQLI_ASSOC);
$mc = $conn->query("SELECT m.*, mu.username_cache mentor, pu.username_cache promotor FROM rol_mentoria_comercial m JOIN usuarios_perfil mu ON mu.id=m.mentor_id JOIN usuarios_perfil pu ON pu.id=m.promotor_usuario_id ORDER BY m.estado='vigente' DESC, m.id DESC LIMIT 200")->fetch_all(MYSQLI_ASSOC);
$sinMentorCom = (int) $conn->query("SELECT COUNT(*) FROM comision_promotores p WHERE p.estado='activo' AND NOT EXISTS (SELECT 1 FROM rol_mentoria_comercial m WHERE m.promotor_usuario_id=p.usuario_id AND m.estado='vigente')")->fetch_row()[0];
$perm = $conn->query("SELECT p.*, u.username_cache, CASE WHEN p.contenido_id=0 THEN NULL WHEN p.tipo='curso' THEN (SELECT titulo FROM cursos WHERE id=p.contenido_id) ELSE (SELECT titulo FROM eventos WHERE id=p.contenido_id) END titulo FROM contenido_permisos p JOIN usuarios_perfil u ON u.id=p.usuario_id ORDER BY p.activo DESC, u.username_cache")->fetch_all(MYSQLI_ASSOC);
$prop = $conn->query("SELECT p.*, u.username_cache, CASE WHEN p.contenido_id IS NULL THEN NULL WHEN p.tipo='curso' THEN (SELECT CONCAT(titulo,'\n',COALESCE(descripcion,'')) FROM cursos WHERE id=p.contenido_id) ELSE (SELECT CONCAT(titulo,'\n',COALESCE(descripcion,'')) FROM eventos WHERE id=p.contenido_id) END actual FROM contenido_propuestas p JOIN usuarios_perfil u ON u.id=p.usuario_id WHERE p.estado IN ('revision','aprobado') OR p.updated_at > NOW() - INTERVAL 30 DAY ORDER BY FIELD(p.estado,'revision','aprobado','rechazado','borrador','publicado'), p.updated_at DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
$sol = $conn->query("SELECT s.*, u.username_cache, u.email_cache FROM rol_solicitudes s JOIN usuarios_perfil u ON u.id=s.usuario_id ORDER BY s.estado='abierta' DESC, s.id DESC LIMIT 100")->fetch_all(MYSQLI_ASSOC);
$programas = roles_programas($conn);
$pend = ['prop' => count(array_filter($prop, fn($p) => $p['estado'] === 'revision')), 'sol' => count(array_filter($sol, fn($s) => $s['estado'] === 'abierta'))];
$tabs = ['roles' => 'Roles', 'facilitacion' => 'Facilitación', 'mentoria' => 'Mentoría', 'comercial' => 'Mentoría comercial', 'creadores' => 'Creadores', 'solicitudes' => 'Solicitudes'];
$programaOpciones = static function () use ($programas, $h): string {
    $o = '';
    foreach ($programas as $tipo => $lista) {
        if (!$lista) continue;
        $o .= '<optgroup label="' . $h(ROLES_PROGRAMAS[$tipo]) . '">';
        foreach ($lista as $p) $o .= '<option value="' . $h($tipo . ':' . $p['id']) . '">' . $h($p['nombre']) . '</option>';
        $o .= '</optgroup>';
    }
    return $o;
};
$finalizar = static function (string $tabla, int $id, string $tabActual) use ($h): string {
    return '<form method="post" class="d-inline" onsubmit="this.motivo.value=prompt(\'Motivo para finalizar la asignación\')||\'\';return this.motivo.value!==\'\';">' . csrf_field() . '<input type="hidden" name="accion" value="rol_finalizar"><input type="hidden" name="tab" value="' . $h($tabActual) . '"><input type="hidden" name="tabla" value="' . $h($tabla) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="motivo"><button class="btn btn-sm btn-outline-secondary">Finalizar</button></form>';
};
$pageTitle = 'Roles y acompañamiento';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">Roles y acompañamiento</h1>
<p class="text-muted small mb-3">Una persona puede tener varios roles a la vez. El acceso se decide por rol y por asignación, nunca por rango comercial. Todo cambio queda en la auditoría con motivo. Los nombramientos y acreditaciones los deciden dirección y coordinación pedagógica; aquí solo se registran.</p>
<?php if ($mensaje): ?><div class="alert alert-success"><?= $h($mensaje) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= $h($error) ?></div><?php endif; ?>

<ul class="nav nav-tabs mb-3" role="tablist">
  <?php foreach ($tabs as $k => $t): ?><li class="nav-item" role="presentation"><button class="nav-link <?= $tab === $k ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#t-<?= $k ?>" type="button" role="tab"><?= $t ?><?php if ($k === 'creadores' && $pend['prop']): ?> <span class="badge bg-warning text-dark"><?= $pend['prop'] ?></span><?php endif; ?><?php if ($k === 'solicitudes' && $pend['sol']): ?> <span class="badge bg-warning text-dark"><?= $pend['sol'] ?></span><?php endif; ?></button></li><?php endforeach; ?>
</ul>
<div class="tab-content">

<div class="tab-pane fade <?= $tab === 'roles' ? 'show active' : '' ?>" id="t-roles" role="tabpanel">
  <button type="button" class="btn btn-sm btn-dark mb-2" data-rol-modal="rolModal" data-valores="<?= $h(json_encode(['estado' => 'activo'])) ?>"><i class="bi bi-plus-lg"></i> Asignar rol</button>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Persona</th><th>Rol</th><th>Estado</th><th>Acreditación</th><th>Motivo</th><th>Asignó</th><th></th></tr></thead><tbody>
  <?php if (!$roles): ?><tr><td colspan="7" class="text-muted small">Nadie tiene roles todavía.</td></tr><?php endif; ?>
  <?php foreach ($roles as $r): ?>
    <tr><td><?= $h($r['username_cache']) ?><br><small class="text-muted"><?= $h($r['email_cache']) ?></small></td><td><?= $h(ROLES_ARJUNA[$r['rol']]) ?></td>
      <td><span class="badge <?= ['activo' => 'bg-success', 'invitado' => 'bg-warning text-dark', 'suspendido' => 'bg-danger', 'retirado' => 'bg-secondary'][$r['estado']] ?>"><?= ROLES_ESTADOS[$r['estado']] ?></span></td>
      <td><?= (int) ($r['acreditado'] ?? 0) ? '<span class="badge bg-success">Verificada</span>' : '<span class="badge bg-light text-dark border">Pendiente</span>' ?></td>
      <td class="small"><?= $h($r['motivo']) ?></td><td class="small"><?= $h($r['asignador']) ?> · <?= $f($r['updated_at']) ?></td>
      <td class="text-end"><button type="button" class="btn btn-sm btn-outline-secondary" data-rol-modal="rolModal" data-valores="<?= $h(json_encode(['usuario' => $r['email_cache'] ?: $r['username_cache'], 'rol' => $r['rol'], 'estado' => $r['estado'], 'acreditado' => (int) ($r['acreditado'] ?? 0)], JSON_UNESCAPED_UNICODE)) ?>">Cambiar</button></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="tab-pane fade <?= $tab === 'facilitacion' ? 'show active' : '' ?>" id="t-facilitacion" role="tabpanel">
  <button type="button" class="btn btn-sm btn-dark mb-2" data-rol-modal="facModal"><i class="bi bi-plus-lg"></i> Asignar facilitación</button>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Facilitador(a)</th><th>Curso / evento / grupo</th><th>Alcance</th><th>Periodo</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php if (!$fac): ?><tr><td colspan="6" class="text-muted small">Sin asignaciones.</td></tr><?php endif; ?>
  <?php foreach ($fac as $a): ?><tr><td><?= $h($a['username_cache']) ?></td><td><?= $h(ROLES_PROGRAMAS[$a['tipo']]) ?>: <?= $h(roles_programa_titulo($conn, $a['tipo'], (int) $a['ref_id'])) ?></td><td class="small"><?= $h($a['alcance']) ?></td><td class="small"><?= $f($a['desde']) ?> – <?= $f($a['hasta']) ?></td><td><?= $a['estado'] === 'vigente' ? '<span class="badge bg-success">Vigente</span>' : '<span class="badge bg-secondary">Finalizada</span>' ?></td><td class="text-end"><?= $a['estado'] === 'vigente' ? $finalizar('rol_facilitacion', (int) $a['id'], 'facilitacion') : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="tab-pane fade <?= $tab === 'mentoria' ? 'show active' : '' ?>" id="t-mentoria" role="tabpanel">
  <p class="small text-muted">Una mentoría principal vigente por participante y programa (puede tener varios programas a la vez). La persona confirma su consentimiento en «Mi acompañamiento»; sin él, el mentor no ve su avance.</p>
  <button type="button" class="btn btn-sm btn-dark mb-2" data-rol-modal="menModal"><i class="bi bi-plus-lg"></i> Asignar mentoría</button>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Participante</th><th>Programa</th><th>Mentor(a)</th><th>Suplente</th><th>Consentimiento</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php if (!$men): ?><tr><td colspan="7" class="text-muted small">Sin mentorías.</td></tr><?php endif; ?>
  <?php foreach ($men as $a): ?><tr><td><?= $h($a['participante']) ?></td><td class="small"><?= $h(ROLES_PROGRAMAS[$a['programa_tipo']]) ?>: <?= $h(roles_programa_titulo($conn, $a['programa_tipo'], (int) $a['programa_id'])) ?></td><td><?= $h($a['mentor']) ?></td><td class="small"><?= $h($a['suplente']) ?></td><td class="small"><?= ['pendiente' => 'Pendiente', 'aceptado' => '<span class="text-success">Aceptado</span>', 'rechazado' => '<span class="text-danger">Rechazado</span>'][$a['consentimiento']] ?></td><td><?= $a['estado'] === 'vigente' ? '<span class="badge bg-success">Vigente</span>' : '<span class="badge bg-secondary">Finalizada</span>' ?></td><td class="text-end"><?= $a['estado'] === 'vigente' ? $finalizar('rol_mentoria', (int) $a['id'], 'mentoria') : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="tab-pane fade <?= $tab === 'comercial' ? 'show active' : '' ?>" id="t-comercial" role="tabpanel">
<?php if (function_exists('red3_on') && red3_on($conn)): $seg = $conn->query('SELECT u.username_cache promotor, GROUP_CONCAT(m.username_cache ORDER BY m.username_cache SEPARATOR ", ") mentores, pu.username_cache patrocinador FROM promotor_mentores_seguidos f JOIN usuarios_perfil u ON u.id=f.usuario_id JOIN usuarios_perfil m ON m.id=f.mentor_id LEFT JOIN red_patrocinios rp ON rp.usuario_id=u.id LEFT JOIN usuarios_perfil pu ON pu.id=rp.patrocinador_id GROUP BY f.usuario_id ORDER BY u.username_cache')->fetch_all(MYSQLI_ASSOC); ?>
  <div class="alert alert-light border small"><strong>Modelo v3:</strong> el seguimiento a mentores de promotores es opcional y no exclusivo; cada promotor(a) lo gestiona desde «Promueve y gana». No se exige mentor principal y seguir a alguien no crea patrocinio.</div>
  <div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Promotor(a)</th><th>Mentores que sigue</th><th>Patrocinador comercial</th></tr></thead><tbody>
  <?php if (!$seg): ?><tr><td colspan="3" class="text-muted small">Nadie sigue todavía a un(a) mentor(a) de promotores.</td></tr><?php endif; ?>
  <?php foreach ($seg as $x): ?><tr><td><?= $h($x['promotor']) ?></td><td><?= $h($x['mentores']) ?></td><td><?= $h($x['patrocinador'] ?: 'Raíz independiente') ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <h3 class="h6">Asignaciones anteriores (v1.1)</h3>
<?php endif; ?>
  <p class="small text-muted">Un(a) responsable vigente por promotor(a); puede coincidir con su patrocinador(a). Cambiarlo no altera la red ni las comisiones. Líderes pioneros sin asignación: regístralos como excepción documentada. <?= $sinMentorCom ? '<strong>' . $sinMentorCom . ' promotor(es) activo(s) sin responsable.</strong>' : '' ?></p>
  <button type="button" class="btn btn-sm btn-dark mb-2" data-rol-modal="mcModal"><i class="bi bi-plus-lg"></i> Asignar mentoría comercial</button>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Promotor(a)</th><th>Mentor(a) de promotores</th><th>Desde</th><th>Motivo</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php if (!$mc): ?><tr><td colspan="6" class="text-muted small">Sin asignaciones.</td></tr><?php endif; ?>
  <?php foreach ($mc as $a): ?><tr><td><?= $h($a['promotor']) ?></td><td><?= $a['excepcion_pionera'] ? '<span class="badge bg-info text-dark">Excepción pionera</span>' : $h($a['mentor']) ?></td><td class="small"><?= $f($a['desde']) ?></td><td class="small"><?= $h($a['motivo']) ?></td><td><?= $a['estado'] === 'vigente' ? '<span class="badge bg-success">Vigente</span>' : '<span class="badge bg-secondary">Finalizada</span>' ?></td><td class="text-end"><?= $a['estado'] === 'vigente' ? $finalizar('rol_mentoria_comercial', (int) $a['id'], 'comercial') : '' ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>

<div class="tab-pane fade <?= $tab === 'creadores' ? 'show active' : '' ?>" id="t-creadores" role="tabpanel">
  <p class="small text-muted">Permiso por contenido (o «nuevo» para proponer cursos/eventos). Flujo: borrador → revisión → aprobado → publicado. Quien crea no revisa ni publica; al publicar un contenido nuevo se crea <strong>oculto</strong> para que completes precio, fechas y acceso en su editor.</p>
  <button type="button" class="btn btn-sm btn-dark mb-2" data-rol-modal="permModal"><i class="bi bi-plus-lg"></i> Dar permiso</button>
  <div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Creador(a)</th><th>Contenido</th><th>Motivo</th><th>Estado</th><th></th></tr></thead><tbody>
  <?php if (!$perm): ?><tr><td colspan="5" class="text-muted small">Sin permisos.</td></tr><?php endif; ?>
  <?php foreach ($perm as $p): ?><tr><td><?= $h($p['username_cache']) ?></td><td><?= $h(ROLES_PROGRAMAS[$p['tipo']]) ?>: <?= (int) $p['contenido_id'] ? $h($p['titulo']) : '<em>nuevo</em>' ?></td><td class="small"><?= $h($p['motivo']) ?></td><td><?= (int) $p['activo'] ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Retirado</span>' ?></td>
    <td class="text-end"><?php if ((int) $p['activo']): ?><form method="post" class="d-inline" onsubmit="this.motivo.value=prompt('Motivo para retirar el permiso')||'';return this.motivo.value!=='';"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_permiso"><input type="hidden" name="tab" value="creadores"><input type="hidden" name="usuario_id" value="<?= (int) $p['usuario_id'] ?>"><input type="hidden" name="tipo" value="<?= $h($p['tipo']) ?>"><input type="hidden" name="contenido_id" value="<?= (int) $p['contenido_id'] ?>"><input type="hidden" name="activo" value="0"><input type="hidden" name="motivo"><button class="btn btn-sm btn-outline-secondary">Retirar</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <h2 class="h6">Propuestas</h2>
  <?php if (!$prop): ?><p class="small text-muted">No hay propuestas recientes.</p><?php endif; ?>
  <?php foreach ($prop as $p): ?>
    <div class="border rounded-3 p-3 mb-2">
      <div class="d-flex flex-wrap justify-content-between gap-2"><div><strong><?= $h($p['titulo']) ?></strong> <span class="badge bg-light text-dark border"><?= $h(ROLES_PROPUESTA_ESTADOS[$p['estado']]) ?></span><div class="small text-muted"><?= $h($p['username_cache']) ?> · <?= $h(ROLES_PROGRAMAS[$p['tipo']]) ?> <?= $p['contenido_id'] ? 'existente' : 'nuevo' ?> · <?= $f($p['updated_at']) ?></div></div>
        <?php if (in_array($p['estado'], ['revision', 'aprobado'], true)): ?>
        <form method="post" class="d-flex flex-wrap gap-1 align-items-start"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_propuesta_revisar"><input type="hidden" name="tab" value="creadores"><input type="hidden" name="propuesta_id" value="<?= (int) $p['id'] ?>">
          <input class="form-control form-control-sm" name="notas" placeholder="Notas (obligatorias si pides cambios)" style="min-width:220px" aria-label="Notas de revisión">
          <?php if ($p['estado'] === 'revision'): ?><button class="btn btn-sm btn-dark" name="decision" value="aprobar">Aprobar</button><?php else: ?><button class="btn btn-sm btn-success" name="decision" value="publicar" onclick="return confirm('¿Publicar? <?= $p['contenido_id'] ? 'Se cambiarán título y descripción del contenido.' : 'Se creará el contenido OCULTO.' ?>')">Publicar</button><?php endif; ?>
          <button class="btn btn-sm btn-outline-danger" name="decision" value="rechazar">Pedir cambios</button>
        </form>
        <?php endif; ?>
      </div>
      <details class="mt-2 small"><summary>Ver propuesta<?= $p['actual'] ? ' y contenido actual' : '' ?></summary>
        <div class="row g-2 mt-1"><div class="col-md-<?= $p['actual'] ? 6 : 12 ?>"><div class="fw-semibold">Propuesta</div><div class="border rounded p-2 bg-light" style="white-space:pre-wrap"><?= $h($p['titulo'] . "\n" . $p['descripcion'] . ($p['contenido'] ? "\n\n" . $p['contenido'] : '')) ?></div></div>
        <?php if ($p['actual']): ?><div class="col-md-6"><div class="fw-semibold">Actual</div><div class="border rounded p-2" style="white-space:pre-wrap"><?= $h(strip_tags((string) $p['actual'])) ?></div></div><?php endif; ?></div>
      </details>
    </div>
  <?php endforeach; ?>
</div>

<div class="tab-pane fade <?= $tab === 'solicitudes' ? 'show active' : '' ?>" id="t-solicitudes" role="tabpanel">
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Fecha</th><th>Persona</th><th>Sobre</th><th>Mensaje</th><th>Respuesta</th></tr></thead><tbody>
  <?php if (!$sol): ?><tr><td colspan="5" class="text-muted small">Sin solicitudes.</td></tr><?php endif; ?>
  <?php foreach ($sol as $s): ?><tr><td class="small"><?= $f($s['created_at']) ?></td><td><?= $h($s['username_cache']) ?><br><small class="text-muted"><?= $h($s['email_cache']) ?></small></td><td class="small"><?= $h($s['tipo']) ?></td><td class="small"><?= $h($s['mensaje']) ?></td>
    <td><?php if ($s['estado'] === 'abierta'): ?><form method="post" class="d-flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_solicitud_atender"><input type="hidden" name="tab" value="solicitudes"><input type="hidden" name="solicitud_id" value="<?= (int) $s['id'] ?>"><input class="form-control form-control-sm" name="respuesta" placeholder="Respuesta para la persona" required style="min-width:200px" aria-label="Respuesta"><button class="btn btn-sm btn-dark" name="estado" value="atendida">Atendida</button><button class="btn btn-sm btn-outline-secondary" name="estado" value="rechazada">No procede</button></form><?php else: ?><span class="small"><?= $h($s['respuesta']) ?></span><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</div>
</div>

<?php $campoPersona = static fn(string $name, string $label, bool $req = true, string $ayuda = '') => '<div class="mb-2"><label class="form-label small fw-semibold">' . $label . '<input class="form-control" name="' . $name . '" placeholder="correo, usuario o código"' . ($req ? ' required' : '') . '></label>' . ($ayuda ? '<div class="form-text">' . $ayuda . '</div>' : '') . '</div>'; ?>
<div class="modal fade" id="rolModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_asignar"><input type="hidden" name="tab" value="roles">
  <div class="modal-header"><h2 class="modal-title h5">Rol</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?= $campoPersona('usuario', 'Persona') ?>
    <div class="row g-2 mb-2"><div class="col-7"><label class="form-label small fw-semibold w-100">Rol<select class="form-select" name="rol"><?php foreach (ROLES_ARJUNA as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></label></div>
      <div class="col-5"><label class="form-label small fw-semibold w-100">Estado<select class="form-select" name="estado"><?php foreach (ROLES_ESTADOS as $k => $t): ?><option value="<?= $k ?>"><?= $t ?></option><?php endforeach; ?></select></label></div></div>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="acreditado" value="1" id="rolAcreditado"><label class="form-check-label small" for="rolAcreditado">Formación y acreditación verificadas por Academia Arjuna</label></div>
    <label class="form-label small fw-semibold w-100">Motivo (nombramiento, acreditación, cambio)<input class="form-control" name="motivo" required maxlength="255"></label>
    <?php if (function_exists('red3_on') && red3_on($conn)): ?><p class="small text-muted mb-0">Para activar una función especializada se requiere acreditación verificada. Nadie puede nombrarse a sí mismo(a).</p><?php endif; ?>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Guardar</button></div>
</form></div></div>
<div class="modal fade" id="facModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_facilitacion"><input type="hidden" name="tab" value="facilitacion">
  <div class="modal-header"><h2 class="modal-title h5">Asignar facilitación</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?= $campoPersona('facilitador', 'Facilitador(a) (con rol activo)') ?>
    <label class="form-label small fw-semibold w-100 mb-2">Curso, evento o grupo<select class="form-select" name="programa" required><option value="">Elige…</option><?= str_replace('label="Ruta"', 'label="Ruta" disabled', $programaOpciones()) ?></select></label>
    <label class="form-label small fw-semibold w-100 mb-2">Alcance (opcional)<input class="form-control" name="alcance" maxlength="160" placeholder="p. ej. sesiones de los martes"></label>
    <div class="row g-2 mb-2"><div class="col-6"><label class="form-label small fw-semibold w-100">Desde<input type="date" class="form-control" name="desde"></label></div><div class="col-6"><label class="form-label small fw-semibold w-100">Hasta<input type="date" class="form-control" name="hasta"></label></div></div>
    <label class="form-label small fw-semibold w-100">Motivo<input class="form-control" name="motivo" maxlength="255"></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Asignar</button></div>
</form></div></div>
<div class="modal fade" id="menModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_mentoria"><input type="hidden" name="tab" value="mentoria">
  <div class="modal-header"><h2 class="modal-title h5">Asignar mentoría</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?= $campoPersona('participante', 'Participante') ?>
    <label class="form-label small fw-semibold w-100 mb-2">Programa<select class="form-select" name="programa" required><option value="">Elige…</option><?= $programaOpciones() ?></select></label>
    <?= $campoPersona('mentor', 'Mentor(a) principal (con rol activo)') ?><?= $campoPersona('suplente', 'Suplente (opcional)', false) ?>
    <div class="row g-2 mb-2"><div class="col-6"><label class="form-label small fw-semibold w-100">Desde<input type="date" class="form-control" name="desde"></label></div><div class="col-6"><label class="form-label small fw-semibold w-100">Hasta<input type="date" class="form-control" name="hasta"></label></div></div>
    <label class="form-label small fw-semibold w-100">Motivo <span class="fw-normal text-muted">(obligatorio si reemplaza a otro mentor)</span><input class="form-control" name="motivo" maxlength="255"></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Asignar</button></div>
</form></div></div>
<div class="modal fade" id="mcModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_mentoria_comercial"><input type="hidden" name="tab" value="comercial">
  <div class="modal-header"><h2 class="modal-title h5">Mentoría comercial</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?= $campoPersona('promotor', 'Promotor(a)') ?><?= $campoPersona('mentor', 'Mentor(a) de promotores (con rol activo)', false) ?>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="excepcion_pionera" value="1" id="mcPionera"><label class="form-check-label small" for="mcPionera">Excepción pionera (líder sin mentor asignado; coordinación directa)</label></div>
    <label class="form-label small fw-semibold w-100">Motivo <span class="fw-normal text-muted">(obligatorio en excepción o cambio)</span><input class="form-control" name="motivo" maxlength="255"></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Asignar</button></div>
</form></div></div>
<div class="modal fade" id="permModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form method="post" class="modal-content"><?= csrf_field() ?><input type="hidden" name="accion" value="rol_permiso"><input type="hidden" name="tab" value="creadores"><input type="hidden" name="tipo"><input type="hidden" name="contenido_id">
  <div class="modal-header"><h2 class="modal-title h5">Permiso de creación</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
  <div class="modal-body"><?= $campoPersona('usuario', 'Creador(a) (con rol activo)') ?>
    <label class="form-label small fw-semibold w-100 mb-2">Contenido<select class="form-select" id="permContenido" required><option value="curso:0">Proponer cursos nuevos</option><option value="evento:0">Proponer eventos nuevos</option><?php foreach (['curso', 'evento'] as $t): ?><optgroup label="<?= ROLES_PROGRAMAS[$t] ?>"><?php foreach ($programas[$t] as $p): ?><option value="<?= $t ?>:<?= (int) $p['id'] ?>"><?= $h($p['nombre']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select></label>
    <label class="form-label small fw-semibold w-100">Motivo<input class="form-control" name="motivo" required maxlength="255"></label>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-dark">Dar permiso</button></div>
</form></div></div>
<script>
(function () {
  // Modales al <body>; tras una navegación asíncrona se descartan los de la visita anterior.
  ['rolModal', 'facModal', 'menModal', 'mcModal', 'permModal'].forEach(function (id) { var m = document.querySelector('.tab-content ~ #' + id) || document.getElementById(id); document.querySelectorAll('body > #' + id).forEach(function (v) { if (v !== m) v.remove(); }); if (m && m.parentElement !== document.body) document.body.appendChild(m); });
  var pc = document.getElementById('permContenido');
  if (pc) { var sync = function () { var p = pc.value.split(':'); pc.form.tipo.value = p[0]; pc.form.contenido_id.value = p[1]; }; pc.addEventListener('change', sync); sync(); }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-rol-modal]');
    if (!b) return;
    var m = document.getElementById(b.getAttribute('data-rol-modal')), f = m.querySelector('form');
    f.reset(); if (pc && f.contains(pc)) pc.dispatchEvent(new Event('change'));
    var v = b.getAttribute('data-valores') ? JSON.parse(b.getAttribute('data-valores')) : {};
    Object.keys(v).forEach(function (k) { var el = f.elements[k]; if (!el) return; if (el.type === 'checkbox') el.checked = !!Number(v[k]); else el.value = v[k]; });
    bootstrap.Modal.getOrCreateInstance(m).show();
  });
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
