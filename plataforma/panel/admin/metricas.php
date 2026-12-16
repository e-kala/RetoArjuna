<?php
require_once __DIR__ . '/../../backend/auth.php';
require_role('admin');
require_once __DIR__ . '/../../backend/metricas.php';
require_once __DIR__ . '/../../backend/matomo.php';
require_once __DIR__ . '/../../backend/metricas_servidor.php';

// Tablero de métricas: negocio (datos propios, backend/metricas.php) +
// tráfico web (Matomo por API, backend/matomo.php — nunca se expone el token).
metricas_asegurar_esquema($conn);

$periodos = ['7' => '7 días', '30' => '30 días', '90' => '90 días', '365' => '12 meses'];
$periodo = (string) ($_GET['periodo'] ?? '30');
$desde = trim((string) ($_GET['desde'] ?? ''));
$hasta = trim((string) ($_GET['hasta'] ?? ''));
$valida = static fn(string $f) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && strtotime($f);
if ($valida($desde) && $valida($hasta) && $desde <= $hasta) {
    $periodo = 'personalizado';
} else {
    if (!isset($periodos[$periodo])) $periodo = '30';
    $hasta = date('Y-m-d');
    $desde = date('Y-m-d', strtotime('-' . ((int) $periodo - 1) . ' days'));
}
$dias = (int) ((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
// Periodo anterior del mismo largo, para comparar.
$antHasta = date('Y-m-d', strtotime($desde . ' -1 day'));
$antDesde = date('Y-m-d', strtotime($antHasta . ' -' . ($dias - 1) . ' days'));

$resumen = metricas_resumen($conn, $desde, $hasta);
$resumenAnt = metricas_resumen($conn, $antDesde, $antHasta);
$registrosDia = metricas_registros_por_dia($conn, $desde, $hasta);
$landings = metricas_landings($conn, $desde, $hasta);
$porFuente = metricas_registros_por_fuente($conn, $desde, $hasta);
$cursos = metricas_cursos($conn);
$constancia = metricas_constancia($conn);
$proceso = metricas_mi_proceso($conn, $desde, $hasta);

// --- Matomo (una sola petición, cacheada 10 min) ---
$rangoMatomo = "$desde,$hasta";
$matomo = matomo_api_lote([
    'resumen' => ['method' => 'VisitsSummary.get', 'period' => 'range', 'date' => $rangoMatomo],
    'resumen_ant' => ['method' => 'VisitsSummary.get', 'period' => 'range', 'date' => "$antDesde,$antHasta"],
    'acciones' => ['method' => 'Actions.get', 'period' => 'range', 'date' => $rangoMatomo],
    'por_dia' => ['method' => 'VisitsSummary.get', 'period' => 'day', 'date' => $rangoMatomo],
    'canales' => ['method' => 'Referrers.getReferrerType', 'period' => 'range', 'date' => $rangoMatomo],
    'sitios' => ['method' => 'Referrers.getAll', 'period' => 'range', 'date' => $rangoMatomo, 'filter_limit' => 10],
    'paginas' => ['method' => 'Actions.getPageTitles', 'period' => 'range', 'date' => $rangoMatomo, 'flat' => 1, 'filter_limit' => 10],
    // Sin filter_pattern: el firewall del hosting responde 403 a cualquier petición que lo lleve.
    // Se piden todas las URLs y las landings se separan abajo por su ?slug=.
    'landings' => ['method' => 'Actions.getPageUrls', 'period' => 'range', 'date' => $rangoMatomo, 'flat' => 1, 'filter_limit' => 2000],
    'dispositivos' => ['method' => 'DevicesDetection.getType', 'period' => 'range', 'date' => $rangoMatomo, 'filter_limit' => 6],
    'paises' => ['method' => 'UserCountry.getCountry', 'period' => 'range', 'date' => $rangoMatomo, 'filter_limit' => 8],
    'vivo' => ['method' => 'Live.getCounters', 'lastMinutes' => 30],
], 600, isset($_GET['actualizar']));
$md = $matomo['datos'];
$matomoOk = !$matomo['error'];
$visitas = (int) ($md['resumen']['nb_visits'] ?? 0);
$visitasAnt = (int) ($md['resumen_ant']['nb_visits'] ?? 0);

// Visitas por landing (por slug en la URL).
$visitasLanding = [];
foreach ((array) ($md['landings'] ?? []) as $fila) {
    $q = (string) parse_url('http://x' . ($fila['label'] ?? ''), PHP_URL_QUERY);
    parse_str(html_entity_decode($q), $params);
    if (($params['action'] ?? '') === 'landing' && !empty($params['slug'])) $visitasLanding[$params['slug']] = ($visitasLanding[$params['slug']] ?? 0) + (int) ($fila['nb_visits'] ?? 0);
}

$mN = static fn($v) => number_format((float) $v, 0, '.', ',');
$mDinero = static fn($v) => '$' . number_format((float) $v, 0, '.', ',');
$mPct = static fn($v) => $v === null ? '—' : number_format($v * 100, 0) . '%';
$mCambio = static function ($actual, $anterior): string {
    if (!$anterior) return $actual ? '<span class="text-success small">nuevo</span>' : '<span class="text-muted small">—</span>';
    $d = ($actual - $anterior) / $anterior;
    $clase = $d > 0 ? 'text-success' : ($d < 0 ? 'text-danger' : 'text-muted');
    return '<span class="' . $clase . ' small">' . ($d > 0 ? '▲' : ($d < 0 ? '▼' : '')) . ' ' . number_format(abs($d) * 100, 0) . '%</span>';
};
$mH = static fn($t) => htmlspecialchars((string) $t, ENT_QUOTES);
$mFecha = static function (string $f): string {
    $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $t = strtotime($f);
    return (int) date('j', $t) . ' ' . $meses[(int) date('n', $t)];
};

// Serie diaria para la gráfica (visitas de Matomo + registros propios).
$serie = [];
foreach ($registrosDia as $dia => $reg) {
    $v = $md['por_dia'][$dia] ?? [];
    $serie[] = ['dia' => $dia, 'visitas' => (int) ($v['nb_visits'] ?? 0), 'registros' => $reg];
}
$agrupar = count($serie) > 120 ? 7 : 1; // 12 meses: por semana
if ($agrupar > 1) {
    $semanas = [];
    foreach (array_chunk($serie, 7) as $bloque) {
        $semanas[] = ['dia' => $bloque[0]['dia'], 'visitas' => array_sum(array_column($bloque, 'visitas')), 'registros' => array_sum(array_column($bloque, 'registros'))];
    }
    $serie = $semanas;
}
$maxVisitas = max(1, ...array_column($serie, 'visitas'));
$maxRegistros = max(1, ...array_column($serie, 'registros'));

$matomoWeb = defined('MATOMO_URL') && MATOMO_URL !== '' ? MATOMO_URL : '';

$pageTitle = 'Métricas';
include __DIR__ . '/_header.php';
?>
<style>
.ra-metricas .ra-kpi .valor{font-size:1.65rem;font-weight:700;line-height:1.1}
.ra-metricas .ra-grafica{display:flex;align-items:flex-end;gap:2px;height:150px;padding-top:8px}
.ra-metricas .ra-grafica .col-dia{flex:1 1 0;display:flex;flex-direction:column;justify-content:flex-end;align-items:stretch;height:100%;position:relative;min-width:0}
.ra-metricas .ra-grafica .barra-visitas{background:rgba(212,160,23,.35);border-radius:3px 3px 0 0;min-height:1px}
.ra-metricas .ra-grafica .punto-registros{position:absolute;left:50%;width:7px;height:7px;margin-left:-3.5px;border-radius:50%;background:#1d1d1d}
.ra-metricas .ra-cohorte td.celda{text-align:center;font-weight:600}
.ra-metricas .ra-indice a{white-space:nowrap}
</style>
<div class="ra-metricas">
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
  <div>
    <h1 class="h4 mb-0">Métricas</h1>
    <div class="text-muted small"><?= $mH($mFecha($desde)) ?> – <?= $mH($mFecha($hasta)) ?> <?= date('Y', strtotime($hasta)) ?> · comparado con los <?= $dias ?> días anteriores · sin cuentas de admin ni de prueba</div>
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <div class="btn-group btn-group-sm" role="group" aria-label="Periodo">
      <?php foreach ($periodos as $valor => $etiqueta): ?>
        <a href="?periodo=<?= $valor ?>" class="btn <?= $periodo === (string) $valor ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $etiqueta ?></a>
      <?php endforeach; ?>
    </div>
    <form method="get" class="d-flex gap-1 align-items-center">
      <input type="date" name="desde" value="<?= $mH($desde) ?>" class="form-control form-control-sm" aria-label="Desde">
      <input type="date" name="hasta" value="<?= $mH($hasta) ?>" class="form-control form-control-sm" aria-label="Hasta">
      <button class="btn btn-sm btn-outline-secondary">Ver</button>
    </form>
  </div>
</div>
<nav class="ra-indice d-flex flex-wrap gap-3 small mb-3">
  <a href="#resumen">Resumen</a><a href="#landings">Ventas por landing</a><a href="#fuentes">Redes</a><a href="#cursos">Avance en cursos</a><a href="#constancia">Constancia</a><a href="#proceso">Mi Proceso</a><a href="#me-gusta">Me gusta</a><a href="#simultaneos">Usuarios simultáneos</a><a href="#trafico">Tráfico web</a>
</nav>

<?php if ($matomo['error'] === 'no_configurado'): ?>
  <div class="alert alert-info py-2 small">El tráfico web (visitas, de dónde llegan, dispositivos) viene de Matomo y aún no está conectado en este entorno: falta <code>MATOMO_TOKEN</code> en la configuración del servidor. Lo demás funciona igual.</div>
<?php elseif ($matomo['error']): ?>
  <div class="alert alert-warning py-2 small">No se pudieron leer los datos de Matomo: <?= $mH($matomo['error']) ?></div>
<?php endif; ?>

<!-- Resumen -->
<section id="resumen" class="mb-4">
  <div class="row g-3 mb-3">
    <?php
    $kpis = [
        ['Visitas al sitio', $matomoOk ? $mN($visitas) : '—', $matomoOk ? $mCambio($visitas, $visitasAnt) : '', 'Matomo'],
        ['Registros nuevos', $mN($resumen['registros']), $mCambio($resumen['registros'], $resumenAnt['registros']), $matomoOk && $visitas ? number_format($resumen['registros'] / $visitas * 100, 1) . '% de las visitas' : ''],
        ['Personas activas', $mN($resumen['activos']), $mCambio($resumen['activos'], $resumenAnt['activos']), 'entraron con su cuenta'],
        ['Ventas', $mN($resumen['ventas']), $mCambio($resumen['ventas'], $resumenAnt['ventas']), $mN($resumen['compradores_nuevos']) . ' compran por primera vez'],
        ['Ingresos', $mDinero($resumen['ingresos']), $mCambio($resumen['ingresos'], $resumenAnt['ingresos']), 'pagos confirmados (MXN)'],
    ];
    foreach ($kpis as [$titulo, $valor, $delta, $nota]): ?>
      <div class="col-6 col-md-4 col-xl"><div class="card ra-kpi h-100 p-3">
        <div class="text-muted small"><?= $titulo ?></div>
        <div class="valor"><?= $valor ?></div>
        <div><?= $delta ?></div>
        <?php if ($nota): ?><div class="text-muted small mt-1"><?= $mH($nota) ?></div><?php endif; ?>
      </div></div>
    <?php endforeach; ?>
  </div>
  <div class="card p-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 small">
      <strong><?= $agrupar > 1 ? 'Por semana' : 'Por día' ?></strong>
      <span><span class="d-inline-block rounded-1 align-middle" style="width:12px;height:12px;background:rgba(212,160,23,.35)"></span> Visitas (máx. <?= $mN($maxVisitas) ?>)
        &nbsp; <span class="d-inline-block rounded-circle align-middle" style="width:8px;height:8px;background:#1d1d1d"></span> Registros (máx. <?= $mN($maxRegistros) ?>)</span>
    </div>
    <div class="ra-grafica" role="img" aria-label="Visitas y registros por <?= $agrupar > 1 ? 'semana' : 'día' ?>">
      <?php foreach ($serie as $s): ?>
        <div class="col-dia" title="<?= $mH(($agrupar > 1 ? 'Semana del ' : '') . $mFecha($s['dia'])) ?>: <?= $s['visitas'] ?> visitas · <?= $s['registros'] ?> registros">
          <div class="barra-visitas" style="height:<?= round($s['visitas'] / $maxVisitas * 100, 1) ?>%"></div>
          <?php if ($s['registros']): ?><span class="punto-registros" style="bottom:calc(<?= round($s['registros'] / $maxRegistros * 100, 1) ?>% - 3.5px)"></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-between text-muted small mt-1"><span><?= $mH($mFecha($serie[0]['dia'])) ?></span><span><?= $mH($mFecha($hasta)) ?></span></div>
  </div>
</section>

<!-- Ventas por landing -->
<section id="landings" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Ventas por landing</h2>
  <p class="text-muted small mb-3">Cuánta gente vio cada landing, cuántos crearon cuenta desde ahí y cuántas compras hubo de lo que vende, en el periodo. «Desde la landing» son compras de personas que se registraron por esa landing.</p>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Landing</th><th class="text-end">Visitas</th><th class="text-end">Registros</th><th class="text-end">Ventas</th><th class="text-end">Desde la landing</th><th class="text-end">Ingresos</th><th class="text-end">Visitas → venta</th></tr></thead>
      <tbody>
      <?php if (!$landings): ?><tr><td colspan="7" class="text-muted">Aún no hay landings.</td></tr><?php endif; ?>
      <?php foreach ($landings as $l):
          $vis = $visitasLanding[$l['slug']] ?? null; ?>
        <tr class="<?= (int) $l['activo'] ? '' : 'text-muted' ?>">
          <td><a href="landing_form.php?id=<?= (int) $l['id'] ?>"><?= $mH($l['titulo_interno'] ?: $l['titulo']) ?></a><?= (int) $l['activo'] ? '' : ' <span class="badge text-bg-light">inactiva</span>' ?>
            <?php if ($l['item_tipo']): ?><div class="small text-muted">Vende: <?= $mH($l['item_tipo']) ?></div><?php endif; ?></td>
          <td class="text-end"><?= $matomoOk ? $mN($vis ?? 0) : '—' ?></td>
          <td class="text-end"><?= $mN($l['registros']) ?></td>
          <td class="text-end"><?= $l['item_tipo'] ? $mN($l['ventas']) : '—' ?></td>
          <td class="text-end"><?= $l['item_tipo'] ? $mN($l['ventas_desde_landing']) : '—' ?></td>
          <td class="text-end"><?= $l['item_tipo'] ? $mDinero($l['ingresos']) : '—' ?></td>
          <td class="text-end"><?= $matomoOk && $vis && $l['item_tipo'] ? number_format($l['ventas'] / $vis * 100, 1) . '%' : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="text-muted small mt-2 mb-0">El origen del registro se guarda desde el <?= $mH($constancia['inicio_datos'] ? $mFecha(date('Y-m-d', $constancia['inicio_datos'])) : 'hoy') ?>; las cuentas anteriores no tienen landing de origen. Si el enlace a la landing trae <code>utm_source</code>/<code>utm_campaign</code>, también se guardan.</p>
</section>

<!-- Registros por red / enlace compartido -->
<section id="fuentes" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Registros por red o enlace compartido</h2>
  <p class="text-muted small mb-3">Cuentas creadas en el periodo que llegaron por un enlace con <code>utm_source</code>, como los del botón «Compartir» (WhatsApp, Facebook, X, Telegram, correo, enlace copiado o menú del celular) o los de anuncios.</p>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Red / fuente</th><th>Contenido o campaña</th><th class="text-end">Registros</th></tr></thead>
      <tbody>
      <?php if (!$porFuente): ?><tr><td colspan="3" class="text-muted">Aún no hay registros que lleguen por enlaces compartidos en este periodo.</td></tr><?php endif; ?>
      <?php foreach ($porFuente as $f): ?>
        <tr><td><?= $mH($f['fuente'] === 'compartir' ? 'menú del celular' : $f['fuente']) ?></td><td><?= $mH($f['campana'] ?: '—') ?></td><td class="text-end"><?= $mN($f['n']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Avance en cursos -->
<section id="cursos" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Avance en cursos</h2>
  <p class="text-muted small mb-3">Acumulado de siempre (no depende del periodo). «Se quedan en» es la primera lección que aún no completan quienes empezaron y no han terminado.</p>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead><tr><th>Curso</th><th class="text-end">Empezaron</th><th class="text-end">Terminaron</th><th style="min-width:150px">Avance promedio</th><th>Se quedan en</th></tr></thead>
      <tbody>
      <?php if (!$cursos): ?><tr><td colspan="5" class="text-muted">Sin cursos con lecciones publicadas.</td></tr><?php endif; ?>
      <?php foreach ($cursos as $c): $av = round($c['avance_promedio'] * 100); ?>
        <tr>
          <td><?= $mH($c['titulo']) ?><div class="small text-muted"><?= (int) $c['lecciones'] ?> lecciones</div></td>
          <td class="text-end"><?= $mN($c['empezaron']) ?></td>
          <td class="text-end"><?= $mN($c['terminaron']) ?> <span class="text-muted small"><?= $c['empezaron'] ? '(' . round($c['terminaron'] / $c['empezaron'] * 100) . '%)' : '' ?></span></td>
          <td><div class="progress" role="progressbar" aria-label="Avance promedio" aria-valuenow="<?= $av ?>" aria-valuemin="0" aria-valuemax="100" style="height:8px"><div class="progress-bar bg-warning" style="width:<?= $av ?>%"></div></div><div class="small text-muted"><?= $av ?>%</div></td>
          <td class="small"><?= $c['se_quedan_leccion'] ? 'Lección ' . (int) $c['se_quedan_pos'] . ': ' . $mH($c['se_quedan_leccion']) . ' <span class="text-muted">· ' . $mN($c['se_quedan_n']) . ' personas</span>' : '<span class="text-muted">—</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Constancia -->
<section id="constancia" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Constancia</h2>
  <p class="text-muted small mb-3">Personas que entraron con su cuenta, y de cada semana de registro, qué parte regresó después.
    <?php if ($constancia['inicio_datos']): ?>Se mide desde el <?= $mH($mFecha(date('Y-m-d', $constancia['inicio_datos']))) ?>: las semanas anteriores aparecerán vacías o bajas.<?php else: ?>Se empieza a medir desde hoy.<?php endif; ?>
    Para ver cuentas dormidas, <a href="inactividad.php">Inactividad</a>.</p>
  <div class="row g-3 mb-3">
    <?php foreach ([1 => 'Hoy', 7 => 'Últimos 7 días', 30 => 'Últimos 30 días'] as $d => $etiqueta): ?>
      <div class="col-4"><div class="card ra-kpi p-3 h-100"><div class="text-muted small"><?= $etiqueta ?></div><div class="valor"><?= $mN($constancia['activos'][$d]) ?></div><div class="text-muted small">personas activas</div></div></div>
    <?php endforeach; ?>
  </div>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0 ra-cohorte">
      <thead><tr><th>Se registraron la semana del</th><th class="text-end">Personas</th><th class="text-center">Volvieron 1 semana después</th><th class="text-center">2 semanas</th><th class="text-center">4 semanas</th></tr></thead>
      <tbody>
      <?php foreach (array_reverse($constancia['cohortes']) as $c): ?>
        <tr>
          <td><?= $mH($mFecha($c['semana'])) ?></td>
          <td class="text-end"><?= $mN($c['registros']) ?></td>
          <?php foreach ([1, 2, 4] as $s): $v = $c['vuelta'][$s]; ?>
            <td class="celda" style="<?= $v !== null ? 'background:rgba(212,160,23,' . round(0.08 + $v * 0.6, 2) . ')' : '' ?>"><?= $c['registros'] ? $mPct($v) : '<span class="text-muted fw-normal">—</span>' ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Mi Proceso -->
<section id="proceso" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Mi Proceso e instrumentos</h2>
  <p class="text-muted small mb-3">Uso en el periodo, salvo «personas con cambios» (acumulado).</p>
  <div class="row g-3">
    <?php
    $efectivas = $proceso['acciones_evaluadas'] ? $proceso['acciones_efectivas'] / $proceso['acciones_evaluadas'] : null;
    $tarjetas = [
        ['Personas con cambios', $mN($proceso['personas_con_cambios']), 'han definido al menos un cambio'],
        ['Cambios nuevos', $mN($proceso['cambios_nuevos']), 'creados en el periodo'],
        ['Acciones nuevas', $mN($proceso['acciones_nuevas']), 'planeadas en el periodo'],
        ['Acciones realizadas', $mN($proceso['acciones_realizadas']), $proceso['acciones_evaluadas'] ? $mPct($efectivas) . ' de las evaluadas fueron efectivas' : 'ninguna evaluada aún'],
        ['Instrumentos completados', $mN($proceso['instrumentos']), 'en lecciones'],
        ['Wizards completados', $mN($proceso['wizards']), 'formularios guiados'],
    ];
    foreach ($tarjetas as [$titulo, $valor, $nota]): ?>
      <div class="col-6 col-md-4 col-xl-2"><div class="card ra-kpi p-3 h-100"><div class="text-muted small"><?= $titulo ?></div><div class="valor"><?= $valor ?></div><div class="text-muted small"><?= $mH($nota) ?></div></div></div>
    <?php endforeach; ?>
  </div>
</section>

<?php include __DIR__ . '/_metricas_me_gusta.php'; ?>

<!-- Tráfico web -->
<!-- Usuarios simultáneos (backend/metricas_servidor.php) -->
<?php
$sim = metricas_servidor_resumen($conn, $desde, $hasta);
$simInicio = $sim['desde_registro'] ? max($desde, substr((string) $sim['desde_registro'], 0, 10)) : null;
$simSerie = [];
if ($simInicio && $simInicio <= $hasta) {
    for ($t = strtotime($simInicio); $t <= strtotime($hasta); $t += 86400) {
        $d = date('Y-m-d', $t);
        $simSerie[] = ['dia' => $d, 'pico' => (int) ($sim['dias'][$d]['pico'] ?? 0), 'activos' => (int) ($sim['dias'][$d]['pico_activos'] ?? 0), 'visitantes' => $sim['dias'][$d]['pico_visitantes'] ?? null];
    }
}
$simMax = max(1, ...array_map(static fn($s) => $s['pico'], $simSerie ?: [['pico' => 1]]));
$simPromedio = $simSerie ? array_sum(array_column($simSerie, 'pico')) / count($simSerie) : 0;
$simHoraTop = null;
foreach ($sim['horas'] as $h => $v) if ($v && ($simHoraTop === null || $v['promedio'] > $sim['horas'][$simHoraTop]['promedio'])) $simHoraTop = $h;
$simMaxHora = max(1, ...array_map(static fn($v) => $v ? $v['maximo'] : 0, $sim['horas']));
$pico = $sim['pico'];
?>
<section id="simultaneos" class="card p-3 mb-4">
  <h2 class="h5 mb-1">Usuarios simultáneos</h2>
  <p class="text-muted small">Cuántas personas con sesión tienen la plataforma abierta <strong>al mismo tiempo</strong> (foto cada 5 minutos). Sirve para dimensionar el servidor: lo que lo exige son los picos, no el total del día.</p>
  <?php if (!$sim['desde_registro']): ?>
    <div class="alert alert-info py-2 small mb-0">Todavía no hay mediciones: empiezan a guardarse en cuanto alguien con sesión navega por la plataforma.</div>
  <?php else: ?>
  <div class="row g-3 mb-3">
    <div class="col-6 col-xl-3"><div class="card ra-kpi h-100 p-3">
      <div class="text-muted small">Ahora</div>
      <div class="valor"><?= $mN($sim['ahora']['con_sesion'] ?? 0) ?></div>
      <div class="text-muted small"><?= $mN($sim['ahora']['activos'] ?? 0) ?> con la pestaña a la vista</div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="card ra-kpi h-100 p-3">
      <div class="text-muted small">Pico del periodo</div>
      <div class="valor"><?= $pico ? $mN($pico['con_sesion']) : '—' ?></div>
      <div class="text-muted small"><?= $pico ? $mH($mFecha(substr($pico['momento'], 0, 10)) . ', ' . substr($pico['momento'], 11, 5)) . ($pico['visitantes'] !== null ? ' · ' . $mN($pico['visitantes']) . ((int) $pico['visitantes'] === 1 ? ' visitante en total' : ' visitantes en total') : '') : 'sin datos' ?></div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="card ra-kpi h-100 p-3">
      <div class="text-muted small">Pico diario promedio</div>
      <div class="valor"><?= number_format($simPromedio, 1) ?></div>
      <div class="text-muted small">personas a la vez en el momento más cargado de cada día</div>
    </div></div>
    <div class="col-6 col-xl-3"><div class="card ra-kpi h-100 p-3">
      <div class="text-muted small">Hora más cargada</div>
      <div class="valor"><?= $simHoraTop !== null ? sprintf('%02d:00', $simHoraTop) : '—' ?></div>
      <div class="text-muted small"><?= $simHoraTop !== null ? 'pico promedio de ' . number_format($sim['horas'][$simHoraTop]['promedio'], 1) . ' personas' : 'sin datos' ?></div>
    </div></div>
  </div>

  <?php if ($simSerie): ?>
  <div class="card p-3 mb-3">
    <strong class="small">Pico de personas con sesión, por día (máx. <?= $mN($simMax) ?>)</strong>
    <div class="ra-grafica" role="img" aria-label="Pico diario de personas con sesión al mismo tiempo">
      <?php foreach ($simSerie as $s): ?>
        <div class="col-dia" title="<?= $mH($mFecha($s['dia'])) ?>: <?= $s['pico'] ?> con sesión a la vez · <?= $s['activos'] ?> con la pestaña a la vista<?= $s['visitantes'] !== null ? ' · ' . (int) $s['visitantes'] . ' visitantes (Matomo)' : '' ?>">
          <div class="barra-visitas" style="height:<?= round($s['pico'] / $simMax * 100, 1) ?>%"></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="d-flex justify-content-between text-muted small mt-1"><span><?= $mH($mFecha($simSerie[0]['dia'])) ?></span><span><?= $mH($mFecha($hasta)) ?></span></div>
  </div>
  <?php endif; ?>

  <h3 class="h6">Por hora del día <span class="text-muted small fw-normal">(promedio del pico de cada hora · entre paréntesis, el máximo)</span></h3>
  <div class="d-grid gap-1 small mb-2" style="grid-template-columns:repeat(auto-fill,minmax(64px,1fr))">
    <?php foreach ($sim['horas'] as $h => $v): $int = $v ? 0.08 + 0.6 * ($v['maximo'] / $simMaxHora) : 0; ?>
      <div class="border rounded-2 text-center py-1" style="background:rgba(212,160,23,<?= round($int, 2) ?>)" title="<?= sprintf('%02d:00–%02d:59', $h, $h) ?>">
        <div class="text-muted"><?= sprintf('%02d h', $h) ?></div>
        <strong><?= $v ? number_format($v['promedio'], 1) : '—' ?></strong> <span class="text-muted">(<?= $v ? $v['maximo'] : 0 ?>)</span>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="text-muted small mb-0">«Con sesión» = tiene la plataforma abierta en alguna pestaña (señal en los últimos 5 min); «a la vista» = la pestaña está visible. Los visitantes totales (con y sin cuenta) vienen de Matomo. Mediciones desde <?= $mH($mFecha(substr((string) $sim['desde_registro'], 0, 10))) ?>; los ratos sin nadie con sesión no generan foto y cuentan como 0.</p>
  <?php endif; ?>
</section>

<section id="trafico" class="card p-3 mb-4">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-1">
    <h2 class="h5 mb-0">Tráfico web <span class="text-muted small fw-normal">(Matomo)</span></h2>
    <div class="small d-flex gap-3 align-items-center">
      <?php if ($matomoOk): ?>
        <span><span class="d-inline-block rounded-circle bg-success" style="width:8px;height:8px"></span> <?php $enVivo = (int) ($md['vivo'][0]['visitors'] ?? 0); ?><?= $mN($enVivo) ?> <?= $enVivo === 1 ? 'persona' : 'personas' ?> en el sitio (últimos 30 min)</span>
        <a href="?<?= $mH(http_build_query(array_merge($_GET, ['actualizar' => 1]))) ?>">Actualizar</a>
      <?php endif; ?>
      <?php if ($matomoWeb): ?><a href="<?= $mH($matomoWeb) ?>" target="_blank" rel="noopener">Abrir Matomo completo <i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?>
    </div>
  </div>
  <?php if (!$matomoOk): ?>
    <p class="text-muted small mb-0">Sin datos de Matomo en este entorno.</p>
  <?php else:
    $tiempo = (int) ($md['resumen']['avg_time_on_site'] ?? 0);
    $mini = [
        ['Páginas vistas', $mN($md['acciones']['nb_pageviews'] ?? 0)],
        ['Páginas por visita', number_format((float) ($md['resumen']['nb_actions_per_visit'] ?? 0), 1)],
        ['Tiempo promedio', sprintf('%d:%02d min', intdiv($tiempo, 60), $tiempo % 60)],
        ['Rebote', $mH($md['resumen']['bounce_rate'] ?? '—')],
    ];
    $tablaMatomo = static function (string $titulo, array $filas, string $columna = 'Visitas') use ($mH, $mN): void {
        $total = array_sum(array_map(static fn($f) => (int) ($f['nb_visits'] ?? 0), $filas)) ?: 1; ?>
        <div class="col-md-6 col-xl-3"><h3 class="h6"><?= $titulo ?></h3>
          <table class="table table-sm small mb-0"><tbody>
          <?php if (!$filas): ?><tr><td class="text-muted">Sin datos.</td></tr><?php endif; ?>
          <?php foreach ($filas as $f): $v = (int) ($f['nb_visits'] ?? 0); ?>
            <tr><td class="text-truncate" style="max-width:220px" title="<?= $mH($f['label'] ?? '') ?>"><?= $mH($f['label'] ?? '') ?></td><td class="text-end text-nowrap"><?= $mN($v) ?> <span class="text-muted"><?= round($v / $total * 100) ?>%</span></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
    <?php }; ?>
    <p class="text-muted small mb-3">Datos actualizados cada 10 minutos (último: <?= date('H:i', $matomo['generado']) ?>).</p>
    <div class="row g-3 mb-3">
      <?php foreach ($mini as [$t, $v]): ?><div class="col-6 col-md-3"><div class="text-muted small"><?= $t ?></div><div class="fw-bold fs-5"><?= $v ?></div></div><?php endforeach; ?>
    </div>
    <div class="row g-4">
      <?php
      $tablaMatomo('¿Cómo llegan?', (array) ($md['canales'] ?? []));
      $tablaMatomo('Sitios y redes que traen gente', (array) ($md['sitios'] ?? []));
      $tablaMatomo('Dispositivos', (array) ($md['dispositivos'] ?? []));
      $tablaMatomo('Países', (array) ($md['paises'] ?? []));
      ?>
      <div class="col-12"><h3 class="h6">Páginas más vistas</h3>
        <div class="table-responsive"><table class="table table-sm small mb-0">
          <thead><tr><th>Página</th><th class="text-end">Visitas</th><th class="text-end">Vistas</th></tr></thead><tbody>
          <?php foreach ((array) ($md['paginas'] ?? []) as $p): ?>
            <tr><td><?= $mH($p['label'] ?? '') ?></td><td class="text-end"><?= $mN($p['nb_visits'] ?? 0) ?></td><td class="text-end"><?= $mN($p['nb_hits'] ?? 0) ?></td></tr>
          <?php endforeach; ?>
          </tbody></table></div>
      </div>
    </div>
  <?php endif; ?>
</section>
</div>
<?php include __DIR__ . '/_footer.php'; ?>
