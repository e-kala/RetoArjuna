<?php
// Dashboard de administración — SOLO datos reales:
//   · personas: cuentas que no son de prueba (es_prueba = 0) ni de administración;
//   · dinero: pagos confirmados en modo live (nunca los de prueba de Stripe) de esas personas.
// Periodo elegible (7/30/90 días o 12 meses) comparado contra el periodo anterior de igual largo.
// Los cobros de membresías con tarjeta viven en Stripe (no en la base): por eso aquí se muestra
// un ingreso mensual ESTIMADO a partir de las membresías activas, marcado como tal.
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');

$opcionesDias = [7 => '7 días', 30 => '30 días', 90 => '90 días', 365 => '12 meses'];
$dias = (int) ($_GET['dias'] ?? 30);
if (!isset($opcionesDias[$dias])) $dias = 30;
$porMes = $dias > 90;
$desde = $porMes ? date('Y-m-01 00:00:00', strtotime('-11 months')) : date('Y-m-d 00:00:00', strtotime('-' . ($dias - 1) . ' days'));
$hasta = date('Y-m-d H:i:s');
$largo = strtotime($hasta) - strtotime($desde);
$antDesde = date('Y-m-d H:i:s', strtotime($desde) - $largo);
$antHasta = $desde;

// «Quién»: de quién se cuentan personas y dinero. Por defecto, usuarios reales. Un admin
// cuenta como admin aunque su cuenta esté marcada de prueba (en producción lo están).
$grupos = [
    'reales' => ['Usuarios reales', "u.es_prueba = 0 AND u.rol <> 'admin'"],
    'admins' => ['Administradores', "u.rol = 'admin'"],
    'prueba' => ['Cuentas de prueba', "u.es_prueba = 1 AND u.rol <> 'admin'"],
    'todos' => ['Todos', '1 = 1'],
];
$quien = (string) ($_GET['quien'] ?? 'reales');
if (!isset($grupos[$quien])) $quien = 'reales';
$REAL = $grupos[$quien][1];
$SOLO_REALES = $grupos['reales'][1]; // pendientes de atención: siempre de personas reales
$FECHA_PAGO = 'COALESCE(p.fecha_pago, p.fecha_validacion, p.created_at)';
$VENTA = "p.estado = 'confirmado' AND p.modo = 'live' AND $REAL";

/** Una fila (o un valor) de una consulta con rango [d, h). */
$uno = static function (string $sql, string $d, string $h) use ($conn): array {
    $s = $conn->prepare($sql);
    $s->bind_param('ss', $d, $h);
    $s->execute();
    $f = $s->get_result()->fetch_assoc() ?: [];
    $s->close();
    return $f;
};
$filas = static function (string $sql, string $d, string $h) use ($conn): array {
    $s = $conn->prepare($sql);
    $s->bind_param('ss', $d, $h);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
};

$sqlVentas = "SELECT COALESCE(SUM(p.monto),0) total, COUNT(*) n FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $VENTA AND $FECHA_PAGO >= ? AND $FECHA_PAGO < ?";
$sqlRegistros = "SELECT COUNT(*) n FROM usuarios_perfil u WHERE $REAL AND u.created_at >= ? AND u.created_at < ?";
$sqlActivos = "SELECT COUNT(DISTINCT a.usuario_id) n FROM usuario_actividad_diaria a JOIN usuarios_perfil u ON u.id = a.usuario_id WHERE $REAL AND a.fecha >= ? AND a.fecha < ?";
$sqlInscripciones = "SELECT (SELECT COUNT(*) FROM curso_inscripciones i JOIN usuarios_perfil u ON u.id = i.usuario_id WHERE $REAL AND i.created_at >= ? AND i.created_at < ?) n";
$sqlInscEventos = "SELECT COUNT(*) n FROM evento_inscripciones i JOIN usuarios_perfil u ON u.id = i.usuario_id WHERE $REAL AND i.estado <> 'cancelado' AND i.created_at >= ? AND i.created_at < ?";
$sqlLecciones = "SELECT COUNT(*) n FROM progreso g JOIN usuarios_perfil u ON u.id = g.usuario_id WHERE $REAL AND g.completado = 1 AND g.ultimo_acceso >= ? AND g.ultimo_acceso < ?";
$sqlForo = "SELECT (SELECT COUNT(*) FROM foro_temas t JOIN usuarios_perfil u ON u.id = t.usuario_id WHERE $REAL AND t.created_at >= ? AND t.created_at < ?) n";
$sqlForoResp = "SELECT COUNT(*) n FROM foro_respuestas r JOIN usuarios_perfil u ON u.id = r.usuario_id WHERE $REAL AND r.eliminado_en IS NULL AND r.created_at >= ? AND r.created_at < ?";
$sqlMembNuevas = "SELECT COUNT(*) n FROM membresia_suscripciones s JOIN usuarios_perfil u ON u.id = s.usuario_id WHERE $REAL AND s.modo = 'live' AND s.estado <> 'pendiente' AND s.created_at >= ? AND s.created_at < ?";
$sqlMembPagos = "SELECT COALESCE(SUM(mp.monto),0) total, COUNT(*) n FROM membresia_pagos mp JOIN membresia_suscripciones s ON s.id = mp.suscripcion_id JOIN usuarios_perfil u ON u.id = mp.usuario_id WHERE $REAL AND s.modo = 'live' AND mp.created_at >= ? AND mp.created_at < ?";

// membresia_pagos se crea la primera vez que se registra un pago manual (backend/membresia_pagos.php):
// en un entorno donde aún no existe, esos pagos simplemente valen 0.
$hayMembPagos = (bool) $conn->query("SHOW TABLES LIKE 'membresia_pagos'")->num_rows;
$k = [];
foreach (['act' => [$desde, $hasta], 'ant' => [$antDesde, $antHasta]] as $cual => [$d, $h]) {
    $v = $uno($sqlVentas, $d, $h);
    $mp = $hayMembPagos ? $uno($sqlMembPagos, $d, $h) : ['total' => 0, 'n' => 0];
    $k[$cual] = [
        'ingresos' => (float) $v['total'],
        'ventas' => (int) $v['n'],
        'registros' => (int) $uno($sqlRegistros, $d, $h)['n'],
        'activos' => (int) $uno($sqlActivos, $d, $h)['n'],
        'inscripciones' => (int) $uno($sqlInscripciones, $d, $h)['n'] + (int) $uno($sqlInscEventos, $d, $h)['n'],
        'lecciones' => (int) $uno($sqlLecciones, $d, $h)['n'],
        'foro' => (int) $uno($sqlForo, $d, $h)['n'] + (int) $uno($sqlForoResp, $d, $h)['n'],
        'memb_nuevas' => (int) $uno($sqlMembNuevas, $d, $h)['n'],
        'memb_pagos' => (float) $mp['total'],
    ];
}
$ticket = $k['act']['ventas'] > 0 ? $k['act']['ingresos'] / $k['act']['ventas'] : 0;

// Membresías activas ahora (no dependen del periodo) e ingreso mensual estimado.
$memb = $conn->query("SELECT COUNT(DISTINCT s.usuario_id) miembros, COALESCE(SUM(CASE WHEN m.intervalo = 'anual' THEN m.precio / 12 ELSE m.precio END),0) mensual
    FROM membresia_suscripciones s JOIN membresias m ON m.id = s.membresia_id JOIN usuarios_perfil u ON u.id = s.usuario_id
    WHERE $REAL AND s.modo = 'live' AND s.estado IN ('activa','gracia') AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW())")->fetch_assoc();
$totalReales = (int) $conn->query("SELECT COUNT(*) FROM usuarios_perfil u WHERE $REAL AND u.activo = 1")->fetch_row()[0];

// Requiere atención (estado de hoy).
$pendTransfer = (int) $conn->query("SELECT COUNT(*) FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE p.estado = 'pendiente' AND p.metodo_pago = 'transferencia' AND p.modo = 'live' AND $SOLO_REALES")->fetch_row()[0];
$pendMemb = (int) $conn->query("SELECT COUNT(*) FROM membresia_suscripciones s JOIN usuarios_perfil u ON u.id = s.usuario_id WHERE s.estado = 'pendiente' AND s.modo = 'live' AND s.metodo IN ('transferencia','manual') AND $SOLO_REALES")->fetch_row()[0];
$retiros = ['n' => 0, 'total' => 0];
if ($conn->query("SHOW TABLES LIKE 'comision_retiros'")->num_rows) {
    $retiros = $conn->query("SELECT COUNT(*) n, COALESCE(SUM(monto),0) total FROM comision_retiros WHERE estado = 'solicitado'")->fetch_assoc();
}

// Series en el tiempo: cubetas por día (≤ 90 días) o por mes (12 meses), con ceros donde no hubo nada.
$formatoSql = $porMes ? '%Y-%m' : '%Y-%m-%d';
$cubetas = [];
for ($t = strtotime($desde); $t <= time(); $t = $porMes ? strtotime('+1 month', $t) : strtotime('+1 day', $t)) {
    $cubetas[date($porMes ? 'Y-m' : 'Y-m-d', $t)] = 0;
}
$serie = static function (array $rows, string $campo) use ($cubetas): array {
    $out = $cubetas;
    foreach ($rows as $r) if (isset($out[$r['c']])) $out[$r['c']] = (float) $r[$campo];
    return $out;
};
$serieIngresos = $serie($filas("SELECT DATE_FORMAT($FECHA_PAGO, '$formatoSql') c, SUM(p.monto) total FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $VENTA AND $FECHA_PAGO >= ? AND $FECHA_PAGO < ? GROUP BY c", $desde, $hasta), 'total');
$serieRegistros = $serie($filas("SELECT DATE_FORMAT(u.created_at, '$formatoSql') c, COUNT(*) n FROM usuarios_perfil u WHERE $REAL AND u.created_at >= ? AND u.created_at < ? GROUP BY c", $desde, $hasta), 'n');
$serieActivos = $serie($filas("SELECT DATE_FORMAT(a.fecha, '$formatoSql') c, COUNT(DISTINCT a.usuario_id) n FROM usuario_actividad_diaria a JOIN usuarios_perfil u ON u.id = a.usuario_id WHERE $REAL AND a.fecha >= ? AND a.fecha < ? GROUP BY c", $desde, $hasta), 'n');
$mesesCortos = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$etiquetas = array_map(static function (string $c) use ($porMes, $mesesCortos): string {
    $t = strtotime($porMes ? $c . '-01' : $c);
    return $porMes ? $mesesCortos[(int) date('n', $t) - 1] . ' ' . date('y', $t) : (int) date('j', $t) . ' ' . $mesesCortos[(int) date('n', $t) - 1];
}, array_keys($cubetas));

// Ingresos por tipo y contenidos que más venden.
$porTipo = $filas("SELECT CASE WHEN p.curso_id IS NOT NULL THEN 'Cursos' WHEN p.evento_id IS NOT NULL THEN 'Eventos' ELSE 'Productos' END tipo, SUM(p.monto) total, COUNT(*) n FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE $VENTA AND $FECHA_PAGO >= ? AND $FECHA_PAGO < ? GROUP BY tipo ORDER BY total DESC", $desde, $hasta);
if ($k['act']['memb_pagos'] > 0) $porTipo[] = ['tipo' => 'Membresías (pagos registrados)', 'total' => $k['act']['memb_pagos'], 'n' => $hayMembPagos ? $uno($sqlMembPagos, $desde, $hasta)['n'] : 0];
usort($porTipo, static fn($a, $b) => $b['total'] <=> $a['total']);
$top = $filas("SELECT COALESCE(c.titulo, e.titulo, pr.nombre, 'Contenido') nombre, CASE WHEN p.curso_id IS NOT NULL THEN 'Curso' WHEN p.evento_id IS NOT NULL THEN 'Evento' ELSE 'Producto' END tipo, SUM(p.monto) total, COUNT(*) n
    FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id LEFT JOIN cursos c ON c.id = p.curso_id LEFT JOIN eventos e ON e.id = p.evento_id LEFT JOIN productos pr ON pr.id = p.producto_id
    WHERE $VENTA AND $FECHA_PAGO >= ? AND $FECHA_PAGO < ? GROUP BY nombre, tipo ORDER BY total DESC LIMIT 8", $desde, $hasta);
$topMax = $top ? max(array_map(static fn($r) => (float) $r['total'], $top)) : 0;
$ultimos = $conn->query("SELECT p.monto, p.metodo_pago, $FECHA_PAGO fecha, u.username_cache, COALESCE(c.titulo, e.titulo, pr.nombre, 'Contenido') nombre
    FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id LEFT JOIN cursos c ON c.id = p.curso_id LEFT JOIN eventos e ON e.id = p.evento_id LEFT JOIN productos pr ON pr.id = p.producto_id
    WHERE $VENTA ORDER BY fecha DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);

// ¿De quién viene el dinero? Pagos confirmados del periodo por grupo y por modo (live = dinero
// real; prueba = pagos de prueba de Stripe, que nunca se suman como ingreso).
$desglose = ['reales' => [], 'admins' => [], 'prueba' => []];
foreach ($filas("SELECT CASE WHEN u.rol = 'admin' THEN 'admins' WHEN u.es_prueba = 1 THEN 'prueba' ELSE 'reales' END g, p.modo, COUNT(*) n, COALESCE(SUM(p.monto),0) t
    FROM pagos p JOIN usuarios_perfil u ON u.id = p.usuario_id WHERE p.estado = 'confirmado' AND $FECHA_PAGO >= ? AND $FECHA_PAGO < ? GROUP BY g, p.modo", $desde, $hasta) as $r) {
    $desglose[$r['g']][$r['modo']] = ['n' => (int) $r['n'], 't' => (float) $r['t']];
}

$dinero = static fn(float $v, int $dec = 0): string => '$' . number_format($v, $dec);
/** Variación contra el periodo anterior, como texto y signo. */
$delta = static function (float $act, float $ant): array {
    if ($ant <= 0) return $act > 0 ? ['nuevo', 1] : ['sin cambios', 0];
    $p = ($act - $ant) / $ant * 100;
    return [($p > 0 ? '+' : '') . number_format($p, 0) . '%', $p <=> 0];
};
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$pageTitle = 'Dashboard';
include __DIR__ . '/_header.php';
?>
<style>
  /* Paleta de las gráficas (skill dataviz, slots validados) + tinta del tema. */
  .ra-dash { --serie-1: #f47230; --serie-2: #257de0; --serie-3: #00b894; --tinta: #191919; --tinta-2: #666; --rejilla: #ece6dc; }
  .ra-dash .kpi { font-variant-numeric: tabular-nums; }
  .ra-dash .kpi .valor { font-size: 1.6rem; font-weight: 800; line-height: 1.1; }
  .ra-dash .grafica { position: relative; height: 260px; }
  .ra-dash .vacio { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; color: var(--tinta-2); font-size: .9rem; text-align: center; padding: 1rem; }
  .ra-dash .barra-top { height: 6px; border-radius: 3px; background: var(--serie-1); }
  .ra-dash table { font-variant-numeric: tabular-nums; }
</style>

<div class="ra-dash">
  <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
    <div>
      <h1 class="h4 mb-1">Dashboard</h1>
      <p class="text-muted small mb-0"><?= $quien === 'reales' ? 'Solo usuarios reales: sin cuentas de prueba ni de administración.' : 'Mostrando: <strong>' . $h($grupos[$quien][0]) . '</strong>.' ?> Siempre solo pagos reales confirmados (nunca los de prueba de Stripe). Comparado con los <?= $h(mb_strtolower($opcionesDias[$dias])) ?> anteriores.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <div class="btn-group btn-group-sm" role="group" aria-label="Quién">
        <?php foreach ($grupos as $g => [$txt]): ?>
          <a href="?dias=<?= $dias ?>&amp;quien=<?= $g ?>" class="btn <?= $g === $quien ? 'btn-warning' : 'btn-outline-secondary' ?>" <?= $g === $quien ? 'aria-current="true"' : '' ?>><?= $h($txt) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="btn-group btn-group-sm" role="group" aria-label="Periodo">
        <?php foreach ($opcionesDias as $n => $txt): ?>
          <a href="?dias=<?= $n ?>&amp;quien=<?= $quien ?>" class="btn <?= $n === $dias ? 'btn-dark' : 'btn-outline-dark' ?>" <?= $n === $dias ? 'aria-current="true"' : '' ?>><?= $h($txt) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php if ($pendTransfer || $pendMemb || (int) $retiros['n']): ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body py-2 d-flex flex-wrap align-items-center gap-3 small">
    <span class="fw-bold"><i class="bi bi-exclamation-circle text-warning"></i> Requiere tu atención:</span>
    <?php if ($pendTransfer): ?><a href="pagos.php?tab=pendientes"><?= $pendTransfer ?> transferencia<?= $pendTransfer === 1 ? '' : 's' ?> por validar</a><?php endif; ?>
    <?php if ($pendMemb): ?><a href="membresias.php"><?= $pendMemb ?> membresía<?= $pendMemb === 1 ? '' : 's' ?> por activar</a><?php endif; ?>
    <?php if ((int) $retiros['n']): ?><a href="comisiones.php#ret"><?= (int) $retiros['n'] ?> retiro<?= (int) $retiros['n'] === 1 ? '' : 's' ?> de comisión por pagar (<?= $dinero((float) $retiros['total'], 2) ?>)</a><?php endif; ?>
  </div></div>
  <?php endif; ?>

  <?php
  $tarjetas = [
      ['Ingresos', $dinero($k['act']['ingresos']), $delta($k['act']['ingresos'], $k['ant']['ingresos']), 'Cursos, eventos y productos pagados'],
      ['Ventas', number_format($k['act']['ventas']), $delta($k['act']['ventas'], $k['ant']['ventas']), 'Ticket promedio ' . $dinero($ticket)],
      ['Registros nuevos', number_format($k['act']['registros']), $delta($k['act']['registros'], $k['ant']['registros']), number_format($totalReales) . ' cuentas activas en «' . $grupos[$quien][0] . '»'],
      ['Usuarios activos', number_format($k['act']['activos']), $delta($k['act']['activos'], $k['ant']['activos']), 'Entraron al menos un día'],
      ['Miembros activos', number_format((int) $memb['miembros']), null, '≈ ' . $dinero((float) $memb['mensual']) . ' al mes (estimado) · ' . $k['act']['memb_nuevas'] . ' nuevas en el periodo'],
      ['Inscripciones', number_format($k['act']['inscripciones']), $delta($k['act']['inscripciones'], $k['ant']['inscripciones']), 'A cursos y eventos'],
      ['Lecciones completadas', number_format($k['act']['lecciones']), $delta($k['act']['lecciones'], $k['ant']['lecciones']), 'Avance de estudiantes'],
      ['Participación en el foro', number_format($k['act']['foro']), $delta($k['act']['foro'], $k['ant']['foro']), 'Temas y respuestas'],
  ];
  ?>
  <div class="row row-cols-2 row-cols-lg-4 g-3 mb-3">
    <?php foreach ($tarjetas as [$titulo, $valor, $var, $nota]): ?>
      <div class="col"><div class="card border-0 shadow-sm h-100 kpi"><div class="card-body">
        <div class="small text-muted fw-semibold"><?= $h($titulo) ?></div>
        <div class="valor my-1"><?= $h($valor) ?></div>
        <?php if ($var !== null): ?>
          <span class="badge <?= $var[1] > 0 ? 'text-bg-success' : ($var[1] < 0 ? 'text-bg-danger' : 'text-bg-light border') ?>"><?= $var[1] > 0 ? '▲' : ($var[1] < 0 ? '▼' : '') ?> <?= $h($var[0]) ?></span>
        <?php endif; ?>
        <div class="small text-muted mt-1"><?= $h($nota) ?></div>
      </div></div></div>
    <?php endforeach; ?>
  </div>

  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h6 fw-bold mb-0">¿De quién viene el dinero?</h2>
    <p class="small text-muted mb-2">Pagos confirmados del periodo por tipo de cuenta. Solo la columna «Dinero real» es ingreso; los pagos de prueba de Stripe no son dinero cobrado.</p>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Cuentas</th><th class="text-end">Ventas</th><th class="text-end">Dinero real</th><th class="text-end">Pagos de prueba (Stripe)</th><th></th></tr></thead><tbody>
      <?php $totN = 0; $totT = 0.0; foreach (['reales', 'admins', 'prueba'] as $g): $live = $desglose[$g]['live'] ?? ['n' => 0, 't' => 0.0]; $pr = $desglose[$g]['prueba'] ?? ['n' => 0, 't' => 0.0]; $totN += $live['n']; $totT += $live['t']; ?>
        <tr<?= $g === $quien ? ' class="table-warning"' : '' ?>><td class="fw-semibold"><?= $h($grupos[$g][0]) ?></td><td class="text-end"><?= $live['n'] ?></td><td class="text-end fw-semibold"><?= $dinero($live['t'], 2) ?></td><td class="text-end text-muted"><?= $pr['n'] ? $pr['n'] . ' · ' . $dinero($pr['t'], 2) : '—' ?></td><td class="text-end"><?php if ($g !== $quien): ?><a href="?dias=<?= $dias ?>&amp;quien=<?= $g ?>" class="small">Ver solo estos</a><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <tr class="border-top"><td class="fw-semibold">Total cobrado</td><td class="text-end"><?= $totN ?></td><td class="text-end fw-bold"><?= $dinero($totT, 2) ?></td><td></td><td class="text-end"><?php if ($quien !== 'todos'): ?><a href="?dias=<?= $dias ?>&amp;quien=todos" class="small">Ver todos</a><?php endif; ?></td></tr>
    </tbody></table></div>
  </div></div>

  <div class="row g-3 mb-3">
    <div class="col-lg-7"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-0">Ingresos <?= $porMes ? 'por mes' : 'por día' ?></h2>
      <p class="small text-muted mb-2">Total del periodo: <?= $dinero($k['act']['ingresos'], 2) ?> MXN</p>
      <div class="grafica"><canvas id="gIngresos" role="img" aria-label="Ingresos <?= $porMes ? 'por mes' : 'por día' ?>"></canvas><?php if ($k['act']['ingresos'] <= 0): ?><div class="vacio">Aún no hay ventas reales en este periodo.</div><?php endif; ?></div>
    </div></div></div>
    <div class="col-lg-5"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-0">Ingresos por tipo</h2>
      <p class="small text-muted mb-2">De dónde viene el dinero del periodo</p>
      <div class="grafica"><canvas id="gTipos" role="img" aria-label="Ingresos por tipo de contenido"></canvas><?php if (!$porTipo): ?><div class="vacio">Sin ventas reales en este periodo.</div><?php endif; ?></div>
    </div></div></div>
  </div>

  <div class="row g-3 mb-3">
    <div class="col-12"><div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h6 fw-bold mb-0">Personas: registros nuevos y usuarios activos</h2>
      <p class="small text-muted mb-2">Cuentas reales creadas y personas que entraron a la plataforma, <?= $porMes ? 'por mes' : 'por día' ?></p>
      <div class="grafica"><canvas id="gPersonas" role="img" aria-label="Registros nuevos y usuarios activos"></canvas><?php if (!$k['act']['registros'] && !$k['act']['activos']): ?><div class="vacio">Sin actividad real en este periodo.</div><?php endif; ?></div>
      <details class="small mt-2"><summary>Ver como tabla</summary>
        <div class="table-responsive mt-2" style="max-height:260px;overflow:auto"><table class="table table-sm mb-0"><thead><tr><th><?= $porMes ? 'Mes' : 'Día' ?></th><th class="text-end">Ingresos</th><th class="text-end">Registros</th><th class="text-end">Activos</th></tr></thead><tbody>
          <?php $i = 0; foreach ($cubetas as $c => $_): ?><tr><td><?= $h($etiquetas[$i]) ?></td><td class="text-end"><?= $dinero($serieIngresos[$c], 2) ?></td><td class="text-end"><?= (int) $serieRegistros[$c] ?></td><td class="text-end"><?= (int) $serieActivos[$c] ?></td></tr><?php $i++; endforeach; ?>
        </tbody></table></div>
      </details>
    </div></div></div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <h2 class="h6 fw-bold mb-2">Lo que más vende</h2>
      <?php if ($top): ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Contenido</th><th class="text-end">Ventas</th><th class="text-end">Ingresos</th></tr></thead><tbody>
          <?php foreach ($top as $r): ?><tr><td><?= $h($r['nombre']) ?> <span class="text-muted small">· <?= $h($r['tipo']) ?></span><div class="barra-top mt-1" style="width:<?= $topMax > 0 ? max(3, round((float) $r['total'] / $topMax * 100)) : 0 ?>%"></div></td><td class="text-end"><?= (int) $r['n'] ?></td><td class="text-end fw-semibold"><?= $dinero((float) $r['total']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?><p class="text-muted small mb-0">Aún no hay ventas reales en este periodo.</p><?php endif; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
      <div class="d-flex justify-content-between align-items-baseline mb-2"><h2 class="h6 fw-bold mb-0">Últimos pagos<?= $quien === 'reales' ? ' reales' : ' · ' . $h($grupos[$quien][0]) ?></h2><a href="pagos.php" class="small">Ver todos</a></div>
      <?php if ($ultimos): ?>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th class="d-none d-sm-table-cell">Fecha</th><th>Persona y contenido</th><th class="text-end">Monto</th></tr></thead><tbody>
          <?php foreach ($ultimos as $r): ?><tr><td class="text-nowrap small d-none d-sm-table-cell"><?= $h(date('d/m/y', strtotime((string) $r['fecha']))) ?></td><td><?= $h($r['username_cache']) ?><div class="small text-muted"><?= $h($r['nombre']) ?> · <?= $r['metodo_pago'] === 'stripe' ? 'tarjeta' : 'transferencia' ?></div></td><td class="text-end fw-semibold text-nowrap"><?= $dinero((float) $r['monto'], 2) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?><p class="text-muted small mb-0">Todavía no hay pagos reales confirmados.</p><?php endif; ?>
    </div></div></div>
  </div>
  <p class="small text-muted">Las membresías pagadas con tarjeta se cobran en Stripe y no se guardan aquí: «Miembros activos» muestra un ingreso mensual estimado según el precio de cada membresía activa, y en «Ingresos por tipo» solo entran los pagos de membresía registrados a mano.</p>
</div>

<script type="application/json" id="datosDash"><?= json_encode([
    'etiquetas' => $etiquetas,
    'ingresos' => array_values($serieIngresos),
    'registros' => array_values($serieRegistros),
    'activos' => array_values($serieActivos),
    'tipos' => array_map(static fn($r) => ['tipo' => $r['tipo'], 'total' => (float) $r['total'], 'n' => (int) $r['n']], $porTipo),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  if (!window.Chart) return;
  var D = JSON.parse(document.getElementById('datosDash').textContent);
  var css = getComputedStyle(document.querySelector('.ra-dash'));
  var c = function (v) { return css.getPropertyValue(v).trim(); };
  var dinero = function (v) { return '$' + Number(v).toLocaleString('es-MX', { maximumFractionDigits: 0 }); };
  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = c('--tinta-2');
  var ejes = function (fmt) {
    return {
      x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
      y: { beginAtZero: true, grid: { color: c('--rejilla') }, border: { display: false }, ticks: { precision: 0, callback: fmt || undefined } }
    };
  };
  var tip = { backgroundColor: '#191919', padding: 10, cornerRadius: 6, displayColors: true };
  new Chart(document.getElementById('gIngresos'), {
    type: 'bar',
    data: { labels: D.etiquetas, datasets: [{ label: 'Ingresos', data: D.ingresos, backgroundColor: c('--serie-1'), borderRadius: 4, maxBarThickness: 28 }] },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: Object.assign({}, tip, { callbacks: { label: function (x) { return ' ' + dinero(x.parsed.y) + ' MXN'; } } }) }, scales: ejes(function (v) { return dinero(v); }) }
  });
  new Chart(document.getElementById('gTipos'), {
    type: 'bar',
    data: { labels: D.tipos.map(function (t) { return t.tipo; }), datasets: [{ label: 'Ingresos', data: D.tipos.map(function (t) { return t.total; }), backgroundColor: c('--serie-1'), borderRadius: 4, maxBarThickness: 26 }] },
    options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: Object.assign({}, tip, { callbacks: { label: function (x) { var t = D.tipos[x.dataIndex]; return ' ' + dinero(t.total) + ' MXN · ' + t.n + ' venta' + (t.n === 1 ? '' : 's'); } } }) },
      scales: { x: { beginAtZero: true, grid: { color: c('--rejilla') }, border: { display: false }, ticks: { callback: function (v) { return dinero(v); } } }, y: { grid: { display: false } } } }
  });
  new Chart(document.getElementById('gPersonas'), {
    type: 'line',
    data: { labels: D.etiquetas, datasets: [
      { label: 'Usuarios activos', data: D.activos, borderColor: c('--serie-2'), backgroundColor: c('--serie-2'), borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0 },
      { label: 'Registros nuevos', data: D.registros, borderColor: c('--serie-3'), backgroundColor: c('--serie-3'), borderWidth: 2, pointRadius: 0, pointHoverRadius: 5, tension: 0 }
    ] },
    options: { maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
      plugins: { legend: { position: 'top', align: 'end', labels: { usePointStyle: true, pointStyle: 'line', boxWidth: 24 } }, tooltip: tip },
      scales: ejes() }
  });
})();
</script>
<?php include __DIR__ . '/_footer.php'; ?>
