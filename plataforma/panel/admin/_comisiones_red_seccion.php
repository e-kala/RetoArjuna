<?php
// Secciones de la red de mercadeo dentro de Admin → Comisiones (panel/admin/comisiones.php):
// plan y rangos, patrocinios (buscar / asignar / árbol / historial) y ventas con filtro
// de ventas reales. Las acciones POST red_* las procesa red_admin_accion().
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$pctTxt = static fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
$redRangosAdm = red_rangos($conn);
$redAccion = (string) ($_POST['accion'] ?? '');
$abrirPlan = in_array($redAccion, ['red_config', 'red_rangos'], true);
$redBuscar = trim((string) ($_GET['red_buscar'] ?? ''));
$redArbolId = (int) ($_GET['red_arbol'] ?? 0);
$abrirPatro = $redBuscar !== '' || $redArbolId > 0 || $redAccion === 'red_asignar';
$abrirVentas = isset($_GET['v']);

$redResultados = [];
if ($redBuscar !== '') {
    $like = '%' . $redBuscar . '%';
    $s = $conn->prepare('SELECT u.id, u.username_cache, u.email_cache, u.es_prueba, u.created_at, r.patrocinador_id, r.origen, pu.username_cache patrocinador_nombre FROM usuarios_perfil u LEFT JOIN red_patrocinios r ON r.usuario_id=u.id LEFT JOIN usuarios_perfil pu ON pu.id=r.patrocinador_id WHERE u.email_cache LIKE ? OR u.username_cache LIKE ? ORDER BY u.id DESC LIMIT 25');
    $s->bind_param('ss', $like, $like);
    $s->execute();
    $redResultados = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
}
if ($redAccion === 'red_asignar' && !$redResultados && !empty($_POST['usuario_id'])) {
    $s = $conn->prepare('SELECT u.id, u.username_cache, u.email_cache, u.es_prueba, u.created_at, r.patrocinador_id, r.origen, pu.username_cache patrocinador_nombre FROM usuarios_perfil u LEFT JOIN red_patrocinios r ON r.usuario_id=u.id LEFT JOIN usuarios_perfil pu ON pu.id=r.patrocinador_id WHERE u.id=?');
    $uid = (int) $_POST['usuario_id'];
    $s->bind_param('i', $uid);
    $s->execute();
    $redResultados = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
}
$redHistorial = $conn->query("SELECT h.*, u.username_cache usuario, a.username_cache anterior, n.username_cache nuevo, x.username_cache hecho FROM red_patrocinios_historial h LEFT JOIN usuarios_perfil u ON u.id=h.usuario_id LEFT JOIN usuarios_perfil a ON a.id=h.anterior_id LEFT JOIN usuarios_perfil n ON n.id=h.nuevo_id LEFT JOIN usuarios_perfil x ON x.id=h.hecho_por ORDER BY h.id DESC LIMIT 20")->fetch_all(MYSQLI_ASSOC);
$redOrigenTxt = ['enlace' => 'Enlace de invitación', 'correo' => 'La líder, por correo', 'admin' => 'Administrador'];

// Ventas: por defecto solo reales (pago confirmado, comprador que no es cuenta de prueba).
$vReales = !isset($_GET['v']) || !empty($_GET['v_reales']);
$vNivel = (int) ($_GET['v_nivel'] ?? 0);
$vEstado = (string) ($_GET['v_estado'] ?? '');
$where = ['1=1'];
if ($vReales) $where[] = red_sql_venta_real('c', 'u');
if ($vNivel >= 1 && $vNivel <= RED_NIVELES_MAX) $where[] = 'c.nivel=' . $vNivel;
$estadosValidos = ['esperando_pago', 'pendiente', 'disponible', 'solicitada', 'pagada', 'cancelada'];
if (in_array($vEstado, $estadosValidos, true)) $where[] = "c.estado='" . $vEstado . "'";
$sqlVentas = "SELECT c.*, COALESCE(cu.titulo,ev.titulo,pr.nombre,m.nombre,'Contenido') item, u.username_cache comprador, u.es_prueba comprador_prueba, pu.username_cache promotor FROM comisiones c JOIN usuarios_perfil u ON u.id=c.comprador_id JOIN comision_promotores p ON p.id=c.promotor_id JOIN usuarios_perfil pu ON pu.id=p.usuario_id LEFT JOIN cursos cu ON c.tipo='curso' AND cu.id=c.item_id LEFT JOIN eventos ev ON c.tipo='evento' AND ev.id=c.item_id LEFT JOIN productos pr ON c.tipo='producto' AND pr.id=c.item_id LEFT JOIN membresias m ON c.tipo='membresia' AND m.id=c.item_id WHERE " . implode(' AND ', $where);
$ventas = $conn->query($sqlVentas . ' ORDER BY c.id DESC LIMIT 200')->fetch_all(MYSQLI_ASSOC);
$ventasTot = $conn->query("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN c.nivel=1 THEN c.monto_base ELSE 0 END),0) vendido, COALESCE(SUM(c.monto_comision),0) comision FROM comisiones c JOIN usuarios_perfil u ON u.id=c.comprador_id WHERE " . implode(' AND ', $where))->fetch_assoc();
$estadoTxt = ['esperando_pago' => 'esperando pago', 'pendiente' => 'en retención', 'disponible' => 'disponible', 'solicitada' => 'solicitada', 'pagada' => 'pagada', 'cancelada' => 'cancelada'];
?>
<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $abrirPlan ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#redPlan">Red de mercadeo: plan y rangos</button></h2>
<div id="redPlan" class="accordion-collapse collapse <?= $abrirPlan ? 'show' : '' ?>"><div class="accordion-body">
  <p class="small text-muted">Plan unilevel de 3 niveles sobre ventas reales. Nivel 1 = la comisión del contenido (general o específica); niveles 2 y 3 = los % de abajo, para su patrocinador(a) y el patrocinador(a) de esa persona. Cada nivel se paga solo si el rango de quien lo cobra lo desbloquea.</p>
  <form method="post" class="row g-3 mb-4"><?= csrf_field() ?><input type="hidden" name="accion" value="red_config">
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100 d-flex justify-content-between gap-3"><div><label class="fw-semibold" for="redActiva">Red activa</label><div class="small text-muted">Apagada: solo se paga la venta directa (como antes), sin niveles ni «Mi red».</div></div><div class="form-check form-switch fs-4 mb-0"><input class="form-check-input" type="checkbox" role="switch" name="red_activa" id="redActiva" <?= (int) ($cfg['red_activa'] ?? 0) ? 'checked' : '' ?>></div></div></div>
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100 d-flex justify-content-between gap-3"><div><label class="fw-semibold" for="redPerm">Cliente permanente</label><div class="small text-muted">Si alguien de la red compra sin enlace, la venta directa es para su patrocinador(a).</div></div><div class="form-check form-switch fs-4 mb-0"><input class="form-check-input" type="checkbox" role="switch" name="cliente_permanente" id="redPerm" <?= (int) ($cfg['cliente_permanente'] ?? 0) ? 'checked' : '' ?>></div></div></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="redN2">Nivel 2</label><div class="input-group"><input type="number" step=".01" min="0" max="100" class="form-control" id="redN2" name="nivel2_pct" value="<?= $pctTxt($cfg['nivel2_pct'] ?? 0) ?>"><span class="input-group-text">%</span></div></div>
    <div class="col-6 col-lg-3"><label class="form-label small fw-semibold" for="redN3">Nivel 3</label><div class="input-group"><input type="number" step=".01" min="0" max="100" class="form-control" id="redN3" name="nivel3_pct" value="<?= $pctTxt($cfg['nivel3_pct'] ?? 0) ?>"><span class="input-group-text">%</span></div></div>
    <div class="col-12 col-lg-6 d-flex align-items-end"><button class="btn btn-primary">Guardar plan</button></div>
  </form>
  <h3 class="h6">Rangos</h3>
  <p class="small text-muted">Se mide cada mes con ventas reales (vale el mejor entre el mes en curso y el anterior). «Directos activos» = invitados directos con al menos una venta en el mes. «Grupo» = la persona + su red hasta 3 niveles. Deja el nombre vacío en la fila nueva si no quieres agregar uno.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="red_rangos">
    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Orden</th><th>Nombre</th><th>Mis ventas mín.</th><th>Grupo mín.</th><th>Directos activos mín.</th><th>Niveles que cobra</th><th>Quitar</th></tr></thead><tbody>
      <?php foreach (array_merge($redRangosAdm, [['id' => 'nuevo', 'nombre' => '', 'orden' => count($redRangosAdm) + 1, 'min_ventas_personales' => 0, 'min_ventas_grupo' => 0, 'min_directos_activos' => 0, 'niveles' => 1]]) as $r): $k = $r['id'] === 'nuevo' ? '0' : (int) $r['id']; ?>
        <tr<?= $r['id'] === 'nuevo' ? ' class="table-light"' : '' ?>>
          <td style="width:5rem"><input type="number" class="form-control form-control-sm" name="rango[<?= $k ?>][orden]" value="<?= (int) $r['orden'] ?>"></td>
          <td style="min-width:10rem"><input class="form-control form-control-sm" name="rango[<?= $k ?>][nombre]" maxlength="60" value="<?= $h($r['nombre']) ?>" placeholder="<?= $r['id'] === 'nuevo' ? 'Nuevo rango' : '' ?>"></td>
          <td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" min="0" step="1" class="form-control" name="rango[<?= $k ?>][min_ventas_personales]" value="<?= (float) $r['min_ventas_personales'] ?>"></div></td>
          <td><div class="input-group input-group-sm"><span class="input-group-text">$</span><input type="number" min="0" step="1" class="form-control" name="rango[<?= $k ?>][min_ventas_grupo]" value="<?= (float) $r['min_ventas_grupo'] ?>"></div></td>
          <td style="width:7rem"><input type="number" min="0" class="form-control form-control-sm" name="rango[<?= $k ?>][min_directos_activos]" value="<?= (int) $r['min_directos_activos'] ?>"></td>
          <td style="width:8rem"><select class="form-select form-select-sm" name="rango[<?= $k ?>][niveles]"><?php for ($n = 1; $n <= RED_NIVELES_MAX; $n++): ?><option value="<?= $n ?>" <?= (int) $r['niveles'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endfor; ?></select></td>
          <td><?php if ($r['id'] !== 'nuevo'): ?><input type="checkbox" class="form-check-input" name="rango[<?= $k ?>][quitar]" value="1" aria-label="Quitar <?= $h($r['nombre']) ?>"><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <button class="btn btn-primary">Guardar rangos</button>
  </form>
</div></div></div>

<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $abrirPatro ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#redPatro">Patrocinios y árbol de la red</button></h2>
<div id="redPatro" class="accordion-collapse collapse <?= $abrirPatro ? 'show' : '' ?>"><div class="accordion-body">
  <form method="get" class="d-flex flex-wrap gap-2 mb-3"><input class="form-control" style="max-width:24rem" name="red_buscar" value="<?= $h($redBuscar) ?>" placeholder="Buscar persona por correo o usuario"><button class="btn btn-outline-dark">Buscar</button></form>
  <?php if ($redBuscar !== '' && !$redResultados): ?><p class="text-muted small">Nadie coincide con «<?= $h($redBuscar) ?>».</p><?php endif; ?>
  <?php if ($redResultados): ?>
    <div class="table-responsive mb-3"><table class="table table-sm align-middle"><thead><tr><th>Persona</th><th>Patrocinador(a) actual</th><th>Asignar / cambiar</th><th></th></tr></thead><tbody>
      <?php foreach ($redResultados as $u): ?><tr>
        <td><strong><?= $h($u['username_cache']) ?></strong><?= (int) $u['es_prueba'] ? ' <span class="badge bg-secondary">prueba</span>' : '' ?><br><small class="text-muted"><?= $h($u['email_cache']) ?> · alta <?= $h(date('d/m/Y', strtotime((string) $u['created_at']))) ?></small></td>
        <td><?= $u['patrocinador_id'] ? $h($u['patrocinador_nombre']) . '<br><small class="text-muted">' . $h($redOrigenTxt[$u['origen']] ?? '') . '</small>' : '<span class="text-muted">Sin patrocinador(a)</span>' ?></td>
        <td><form method="post" class="d-flex gap-1"><?= csrf_field() ?><input type="hidden" name="accion" value="red_asignar"><input type="hidden" name="usuario_id" value="<?= (int) $u['id'] ?>"><input class="form-control form-control-sm" name="patrocinador" placeholder="correo, usuario o código" aria-label="Patrocinador(a) de <?= $h($u['username_cache']) ?>"><button class="btn btn-sm btn-primary">Guardar</button></form><small class="text-muted">Vacío = quitar patrocinador(a).</small></td>
        <td><a class="btn btn-sm btn-outline-secondary" href="?red_arbol=<?= (int) $u['id'] ?>#redPatro">Ver su árbol</a></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
  <?php if ($redArbolId > 0): $arbolAdm = red_arbol($conn, $redArbolId, true); $rangoAdm = red_rango($conn, $redArbolId); ?>
    <div class="border rounded-3 p-3 mb-3">
      <div class="d-flex flex-wrap justify-content-between gap-2"><h3 class="h6 mb-1">Árbol de <?= $h(red_nombre_usuario($conn, $redArbolId)) ?></h3><span class="badge bg-dark"><?= $h($rangoAdm['rango']['nombre']) ?> · cobra <?= (int) $rangoAdm['rango']['niveles'] ?> nivel(es)</span></div>
      <p class="small text-muted">Este mes: ventas $<?= number_format($rangoAdm['mes']['personales'], 2) ?> · grupo $<?= number_format($rangoAdm['mes']['grupo'], 2) ?> · directos activos <?= (int) $rangoAdm['mes']['directos_activos'] ?>/<?= (int) $rangoAdm['mes']['directos'] ?> · <?= (int) $rangoAdm['mes']['red_total'] ?> personas en 3 niveles.</p>
      <?= $arbolAdm ? '<div class="small">' . red_arbol_html($arbolAdm) . '</div>' : '<p class="small text-muted mb-0">Aún no tiene personas en su red.</p>' ?>
    </div>
  <?php endif; ?>
  <h3 class="h6 mb-1">Historial: quién entró a la red de quién</h3>
  <p class="small text-muted mb-2">Cada fila es un momento en que una persona quedó debajo de un patrocinador(a), o en que se le cambió o quitó. «El sistema» = la persona se registró con un enlace de invitación y entró sola, sin que nadie la asignara. Pulsa un nombre para ver su árbol.</p>
  <div class="table-responsive"><table class="table table-sm small"><thead><tr><th>Fecha</th><th>Persona que entró</th><th>Patrocinador(a) antes</th><th>Patrocinador(a) ahora</th><th>Cómo entró</th><th>Quién lo hizo</th></tr></thead><tbody>
    <?php foreach ($redHistorial as $x): ?><tr><td><?= $h(date('d/m/Y H:i', strtotime((string) $x['created_at']))) ?></td><td><?= $x['usuario'] !== null ? '<a href="?red_arbol=' . (int) $x['usuario_id'] . '#redPatro">' . $h($x['usuario']) . '</a>' : '<span class="text-muted">Cuenta eliminada</span>' ?></td><td><?= $h($x['anterior'] ?: '—') ?></td><td><?= !$x['nuevo_id'] ? '— (se quitó)' : ($x['nuevo'] !== null ? '<a href="?red_arbol=' . (int) $x['nuevo_id'] . '#redPatro">' . $h($x['nuevo']) . '</a>' : '<span class="text-muted">Cuenta eliminada</span>') ?></td><td><?= $h($redOrigenTxt[$x['origen']] ?? $x['origen']) ?></td><td><?= $h($x['hecho'] ?: 'El sistema, al registrarse') ?></td></tr><?php endforeach; ?>
    <?php if (!$redHistorial): ?><tr><td colspan="6" class="text-muted text-center">Sin cambios todavía.</td></tr><?php endif; ?>
  </tbody></table></div>
</div></div></div>

<div class="accordion-item"><h2 class="accordion-header"><button class="accordion-button <?= $abrirVentas ? '' : 'collapsed' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#redVentas">Ventas y comisiones</button></h2>
<div id="redVentas" class="accordion-collapse collapse <?= $abrirVentas ? 'show' : '' ?>"><div class="accordion-body">
  <form method="get" class="row g-2 align-items-end mb-3"><input type="hidden" name="v" value="1">
    <div class="col-auto"><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" id="vReales" name="v_reales" value="1" <?= $vReales ? 'checked' : '' ?>><label class="form-check-label" for="vReales">Solo ventas reales</label></div></div>
    <div class="col-auto"><label class="form-label small mb-0" for="vNivel">Nivel</label><select class="form-select form-select-sm" id="vNivel" name="v_nivel"><option value="0">Todos</option><?php for ($n = 1; $n <= RED_NIVELES_MAX; $n++): ?><option value="<?= $n ?>" <?= $vNivel === $n ? 'selected' : '' ?>><?= $n === 1 ? 'Directa' : 'Nivel ' . $n ?></option><?php endfor; ?></select></div>
    <div class="col-auto"><label class="form-label small mb-0" for="vEstado">Estado</label><select class="form-select form-select-sm" id="vEstado" name="v_estado"><option value="">Todos</option><?php foreach ($estadoTxt as $k => $t): ?><option value="<?= $k ?>" <?= $vEstado === $k ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-dark">Filtrar</button></div>
  </form>
  <p class="small text-muted">«Venta real» = pago confirmado (no esperando pago ni cancelada) y comprador que no es cuenta de prueba. <?= number_format((int) $ventasTot['n']) ?> movimientos · vendido $<?= number_format((float) $ventasTot['vendido'], 2) ?> · comisiones $<?= number_format((float) $ventasTot['comision'], 2) ?>.</p>
  <div class="table-responsive"><table class="table table-sm align-middle small"><thead><tr><th>Fecha</th><th>Contenido</th><th>Comprador</th><th>Cobra</th><th>Nivel</th><th>Venta</th><th>Comisión</th><th>Estado</th></tr></thead><tbody>
    <?php foreach ($ventas as $v): ?><tr>
      <td><?= $h(date('d/m/Y', strtotime((string) $v['created_at']))) ?></td><td><?= $h($v['item']) ?></td>
      <td><?= $h($v['comprador']) ?><?= (int) $v['comprador_prueba'] ? ' <span class="badge bg-secondary">prueba</span>' : '' ?></td>
      <td><?= $h($v['promotor']) ?></td><td><?= (int) $v['nivel'] === 1 ? 'Directa' : 'Nivel ' . (int) $v['nivel'] ?></td>
      <td>$<?= number_format((float) $v['monto_base'], 2) ?></td><td><strong>$<?= number_format((float) $v['monto_comision'], 2) ?></strong> <span class="text-muted">(<?= $pctTxt($v['porcentaje']) ?>%)</span></td>
      <td><?= $h($estadoTxt[$v['estado']] ?? $v['estado']) ?><?= $v['estado'] === 'pendiente' && $v['disponible_at'] ? '<br><span class="text-muted">libera ' . $h(date('d/m/Y', strtotime((string) $v['disponible_at']))) . '</span>' : '' ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$ventas): ?><tr><td colspan="8" class="text-center text-muted">No hay ventas con estos filtros.</td></tr><?php endif; ?>
  </tbody></table></div>
</div></div></div>
