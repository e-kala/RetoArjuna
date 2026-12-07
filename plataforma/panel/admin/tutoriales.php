<?php
// Editor de tutoriales guiados (driver.js) — ver backend/tutoriales.php y el
// motor content/_tutoriales.php. ?id=N edita, ?id=nuevo crea.
require_once __DIR__ . '/../../backend/auth.php';
require_once __DIR__ . '/../../backend/tutoriales.php';
require_once __DIR__ . '/../../backend/slug.php';
require_once __DIR__ . '/../../backend/notificaciones.php';
require_role('admin');
requerir_csrf_form();
tutoriales_asegurar_esquema($conn);
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $volver = 'tutoriales.php';
    try {
        if ($accion === 'guardar') {
            $id = (int) ($_POST['id'] ?? 0);
            $titulo = trim(mb_substr((string) ($_POST['titulo'] ?? ''), 0, 160));
            if ($titulo === '') throw new RuntimeException('El tutorial necesita un título.');
            $slug = mb_substr(ra_slug(trim((string) ($_POST['slug'] ?? '')) ?: $titulo, 'tutorial'), 0, 80);
            $s = $conn->prepare('SELECT id FROM tutoriales WHERE slug = ? AND id <> ?'); $s->bind_param('si', $slug, $id); $s->execute();
            if ($s->get_result()->fetch_row()) throw new RuntimeException('Ya existe otro tutorial con el identificador «' . $slug . '».');
            $s->close();
            $pagina = mb_substr(tutorial_normalizar_pagina((string) ($_POST['pagina'] ?? '')), 0, 255);
            $aud = array_key_exists($_POST['audiencia'] ?? '', TUTORIAL_AUDIENCIAS) ? $_POST['audiencia'] : 'todos';
            $auto = !empty($_POST['auto']) && $pagina !== '' ? 1 : 0;
            $activo = !empty($_POST['activo']) ? 1 : 0;
            $desc = trim(mb_substr((string) ($_POST['descripcion'] ?? ''), 0, 500));
            $avT = trim(mb_substr((string) ($_POST['aviso_titulo'] ?? ''), 0, 160));
            $avM = trim(mb_substr((string) ($_POST['aviso_mensaje'] ?? ''), 0, 300));
            $sin = trim(mb_substr((string) ($_POST['mensaje_sin_pasos'] ?? ''), 0, 300));
            $ctaT = trim(mb_substr((string) ($_POST['cta_texto'] ?? ''), 0, 80));
            $ctaD = trim(mb_substr((string) ($_POST['cta_destino'] ?? ''), 0, 255));
            $desT = trim(mb_substr((string) ($_POST['despues_texto'] ?? ''), 0, 160));
            $desU = mb_substr(tutorial_normalizar_pagina((string) ($_POST['despues_url'] ?? '')), 0, 255);
            if (preg_match('~^https?://~i', $ctaD) || str_contains($ctaD, '.php')) $ctaD = mb_substr(tutorial_normalizar_pagina($ctaD), 0, 255);
            $admin = (int) $_SESSION['usuario_perfil_id'];
            if ($id) {
                $s = $conn->prepare('UPDATE tutoriales SET slug=?, titulo=?, descripcion=?, pagina=?, audiencia=?, auto=?, activo=?, aviso_titulo=?, aviso_mensaje=?, mensaje_sin_pasos=?, updated_by=? WHERE id=?');
                $s->bind_param('sssssiisssii', $slug, $titulo, $desc, $pagina, $aud, $auto, $activo, $avT, $avM, $sin, $admin, $id);
            } else {
                $s = $conn->prepare('INSERT INTO tutoriales (slug, titulo, descripcion, pagina, audiencia, auto, activo, aviso_titulo, aviso_mensaje, mensaje_sin_pasos, updated_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $s->bind_param('sssssiisssi', $slug, $titulo, $desc, $pagina, $aud, $auto, $activo, $avT, $avM, $sin, $admin);
            }
            $s->execute(); $id = $id ?: (int) $conn->insert_id; $s->close();
            $s = $conn->prepare('UPDATE tutoriales SET cta_texto=?, cta_destino=?, despues_texto=?, despues_url=? WHERE id=?');
            $s->bind_param('ssssi', $ctaT, $ctaD, $desT, $desU, $id); $s->execute(); $s->close();
            $pasos = [];
            foreach ((array) ($_POST['p_titulo'] ?? []) as $i => $t) {
                $pasos[] = ['titulo' => $t, 'selector' => $_POST['p_selector'][$i] ?? '', 'descripcion' => $_POST['p_texto'][$i] ?? '', 'lado' => $_POST['p_lado'][$i] ?? '', 'abrir' => $_POST['p_abrir'][$i] ?? ''];
            }
            tutorial_guardar_pasos($conn, $id, $pasos);
            $_SESSION['tut_flash'] = ['Tutorial guardado.', false];
            $volver = 'tutoriales.php?id=' . $id;
        } elseif ($accion === 'eliminar') {
            $id = (int) ($_POST['id'] ?? 0);
            $s = $conn->prepare('DELETE FROM tutoriales WHERE id = ?'); $s->bind_param('i', $id); $s->execute(); $s->close();
            $_SESSION['tut_flash'] = ['Tutorial eliminado.', false];
        } elseif ($accion === 'avisar') {
            $t = tutorial_por_id($conn, (int) ($_POST['id'] ?? 0));
            if (!$t || !(int) $t['activo']) throw new RuntimeException('Activa el tutorial antes de avisar.');
            $r = tutorial_avisar($conn, $t, true);
            $_SESSION['tut_flash'] = [$r['enviados'] ? "Aviso enviado a {$r['enviados']} persona(s)." : 'No había nadie nuevo a quien avisar.', false];
        } elseif ($accion === 'reiniciar') {
            $id = (int) ($_POST['id'] ?? 0);
            $s = $conn->prepare('DELETE FROM tutorial_vistos WHERE tutorial_id = ?'); $s->bind_param('i', $id); $s->execute(); $s->close();
            $_SESSION['tut_flash'] = ['Listo: el tutorial automático se volverá a mostrar a todos una vez.', false];
            $volver = 'tutoriales.php?id=' . $id;
        }
    } catch (Throwable $e) {
        $_SESSION['tut_flash'] = [$e->getMessage(), true];
        if (!empty($_POST['id'])) $volver = 'tutoriales.php?id=' . (int) $_POST['id'];
    }
    header('Location: ' . $volver);
    exit;
}

[$flash, $flashError] = $_SESSION['tut_flash'] ?? ['', false];
unset($_SESSION['tut_flash']);
$editarId = $_GET['id'] ?? null;
$tut = null; $pasos = [];
if ($editarId === 'nuevo') {
    $tut = ['id' => 0, 'slug' => '', 'titulo' => '', 'descripcion' => '', 'pagina' => '', 'audiencia' => 'todos', 'auto' => 0, 'activo' => 1, 'aviso_titulo' => '', 'aviso_mensaje' => '', 'mensaje_sin_pasos' => '', 'cta_texto' => '', 'cta_destino' => '', 'despues_texto' => '', 'despues_url' => ''];
    $pasos = [['selector' => '', 'titulo' => '', 'descripcion' => '', 'lado' => '', 'abrir' => '']];
} elseif ($editarId !== null) {
    $tut = tutorial_por_id($conn, (int) $editarId);
    if ($tut) $pasos = tutorial_pasos($conn, (int) $tut['id']);
}
$lista = $tut ? [] : tutoriales_listar($conn);
// «Enlace para compartir» (tutorial_enlace_compartir): el del patrón del tutorial o, si el
// admin pega una página concreta (patrón con «*» como kit=*, o tutorial sin página), el de esa.
$enlacePegado = trim((string) ($_GET['enlace_pagina'] ?? ''));
$enlaceTut = '';
$enlaceAviso = '';
if ($tut && (int) $tut['id']) {
    $enlaceTut = tutorial_enlace_compartir($tut, $enlacePegado);
    if ($enlacePegado !== '' && $tut['pagina'] !== '') {
        $pegada = parse_url(tutorial_normalizar_pagina($enlacePegado));
        parse_str((string) ($pegada['query'] ?? ''), $pegadaGet);
        if (!tutorial_coincide_pagina((string) $tut['pagina'], (string) ($pegada['path'] ?? ''), $pegadaGet)) {
            $enlaceAviso = 'Esa página no corresponde a la del tutorial («' . $tut['pagina'] . '»): el recorrido podría no encontrar sus pasos.';
        }
    }
}
// URL para «Probar»: sin los parámetros-patrón «!»; con «*» (p. ej. kit=*) no hay una página única → ''.
$urlPagina = static function (string $p, array $extra = []): string {
    if ($p === '') return '';
    $partes = parse_url($p); parse_str((string) ($partes['query'] ?? ''), $q);
    if (in_array('*', $q, true)) return '';
    $q = array_filter($q, fn($v) => $v !== '!') + $extra;
    return rtrim(BASE_URL, '/') . '/' . ltrim((string) ($partes['path'] ?? ''), '/') . '?' . http_build_query($q);
};

$pageTitle = 'Tutoriales';
include __DIR__ . '/_header.php';
?>
<h1 class="h4 mb-1">🧭 Tutoriales guiados</h1>
<p class="text-muted small mb-3">Recorridos paso a paso que resaltan partes de la página (como el de «Cómo regalar»). Se abren desde una notificación, con el botón «Ver recorrido» de su página o solos la primera vez.</p>
<?php if ($flash): ?><div class="alert <?= $flashError ? 'alert-danger' : 'alert-success' ?> py-2 small"><?= $h($flash) ?></div><?php endif; ?>

<?php if (!$tut): ?>
  <a href="tutoriales.php?id=nuevo" class="btn btn-primary btn-sm mb-3"><i class="bi bi-plus-lg"></i> Nuevo tutorial</a>
  <div class="table-responsive"><table class="table align-middle small">
    <thead><tr><th>Tutorial</th><th>Página</th><th>Audiencia</th><th class="text-center">Pasos</th><th class="text-center">Vistos / completos</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($lista as $t): $av = tutorial_avisar($conn, $t); $pend = $av['audiencia'] - $av['ya_avisados']; ?>
        <tr>
          <td><a href="tutoriales.php?id=<?= (int) $t['id'] ?>" class="fw-semibold"><?= $h($t['titulo']) ?></a>
            <div class="text-muted"><code><?= $h($t['slug']) ?></code> <?= (int) $t['activo'] ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Inactivo</span>' ?> <?= (int) $t['auto'] ? '<span class="badge bg-info text-dark">Automático</span>' : '' ?></div>
            <?php $enlaceFila = tutorial_enlace_compartir($t); ?>
            <div class="mt-1">
              <?php if ($enlaceFila !== ''): ?>
                <button type="button" class="btn btn-sm btn-outline-dark" data-tut-copiar="<?= $h($enlaceFila) ?>" title="<?= $h($enlaceFila) ?>" aria-label="Copiar el enlace para compartir «<?= $h($t['titulo']) ?>»"><i class="bi bi-link-45deg"></i> Copiar enlace</button>
              <?php else: ?>
                <a href="tutoriales.php?id=<?= (int) $t['id'] ?>#enlace" class="small"><i class="bi bi-link-45deg"></i> Armar enlace para compartir (necesita una página concreta)</a>
              <?php endif; ?>
              <?php if (!(int) $t['activo']): ?><div class="small text-danger">Inactivo: el enlace no abre el recorrido hasta activarlo.</div><?php endif; ?>
            </div></td>
          <td><?= $t['pagina'] !== '' ? '<code>' . $h($t['pagina']) . '</code>' : '<span class="text-muted">Varias (se lanza con un enlace)</span>' ?></td>
          <td><?= $h(TUTORIAL_AUDIENCIAS[$t['audiencia']] ?? $t['audiencia']) ?></td>
          <td class="text-center"><?= (int) $t['pasos'] ?></td>
          <td class="text-center"><?= (int) $t['vistos'] ?> / <?= (int) $t['completados'] ?></td>
          <td class="text-nowrap text-end">
            <a href="tutoriales.php?id=<?= (int) $t['id'] ?>" class="btn btn-sm btn-outline-primary">Editar</a>
            <?php if ($t['pagina'] !== ''): $uProbar = $urlPagina($t['pagina'], ['tour' => $t['slug'], 'tour_previa' => 1]); ?><?php if ($uProbar !== ''): ?><a href="<?= $h($uProbar) ?>" target="_blank" class="btn btn-sm btn-outline-dark">Probar</a><?php else: ?><span class="small text-muted" title="Abre una página que cumpla el patrón y agrega &tour=<?= $h($t['slug']) ?>&tour_previa=1">Probar: abre un ejemplo</span><?php endif; ?>
              <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="accion" value="avisar"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-sm btn-warning" <?= $pend > 0 && (int) $t['activo'] ? '' : 'disabled' ?> onclick="return confirm('¿Enviar la notificación a <?= $pend ?> persona(s)?')" title="Notificación con enlace al recorrido">Enviar aviso<?= $pend > 0 ? " ({$pend})" : '' ?></button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
<?php else: ?>
  <a href="tutoriales.php" class="d-inline-block mb-2">&larr; Todos los tutoriales</a>
  <?php if ((int) $tut['id']): ?>
  <div class="card p-3 mb-3" id="enlace">
    <h2 class="h6 fw-bold mb-1"><i class="bi bi-link-45deg"></i> Enlace para compartir</h2>
    <p class="small text-muted mb-2">Mándalo por WhatsApp o correo: abre la página y lanza el recorrido. Si la persona no ha iniciado sesión, primero entra y después llega directo al recorrido.</p>
    <?php if ($enlaceTut !== ''): ?>
      <div class="input-group input-group-sm mb-2"><input class="form-control" readonly value="<?= $h($enlaceTut) ?>" aria-label="Enlace para compartir"><button type="button" class="btn btn-dark" data-tut-copiar="<?= $h($enlaceTut) ?>"><i class="bi bi-clipboard"></i> Copiar enlace</button></div>
      <?php if ($enlacePegado !== ''): ?><div class="small text-muted mb-2">Enlace para la página que pegaste. <a href="tutoriales.php?id=<?= (int) $tut['id'] ?>#enlace">Volver al enlace general</a></div><?php endif; ?>
    <?php else: ?>
      <div class="alert alert-light border small py-2 mb-2"><?= $tut['pagina'] === '' ? 'Este tutorial no tiene una página fija: pega abajo la página donde quieres que se abra (por ejemplo, la de un curso o evento).' : 'La página de este tutorial depende de lo que se abra (<code>' . $h($tut['pagina']) . '</code>): pega abajo una página concreta, por ejemplo el kit de un evento.' ?></div>
    <?php endif; ?>
    <?php if ($enlaceAviso !== ''): ?><div class="alert alert-warning small py-2 mb-2"><?= $h($enlaceAviso) ?></div><?php endif; ?>
    <?php if (!(int) $tut['activo']): ?><div class="alert alert-danger small py-2 mb-2">El tutorial está inactivo: el enlace no abrirá el recorrido hasta que lo actives.</div><?php endif; ?>
    <form method="get" action="tutoriales.php#enlace" class="d-flex flex-wrap gap-2"><input type="hidden" name="id" value="<?= (int) $tut['id'] ?>"><input class="form-control form-control-sm" style="flex:1 1 18rem" name="enlace_pagina" value="<?= $h($enlacePegado) ?>" placeholder="Opcional: pega la URL de una página concreta (cópiala de la barra del navegador)" aria-label="URL de una página concreta"><button class="btn btn-sm btn-outline-dark">Armar enlace</button></form>
  </div>
  <?php endif; ?>
  <form method="post" id="tutForm" class="row g-3">
    <?= csrf_field() ?><input type="hidden" name="accion" value="guardar"><input type="hidden" name="id" value="<?= (int) $tut['id'] ?>">
    <div class="col-lg-5">
      <div class="card p-3 h-100">
        <h2 class="h6 fw-bold">Datos del tutorial</h2>
        <div class="mb-2"><label class="form-label small fw-semibold mb-0" for="tTitulo">Título</label><input class="form-control form-control-sm" id="tTitulo" name="titulo" maxlength="160" required value="<?= $h($tut['titulo']) ?>"></div>
        <div class="mb-2"><label class="form-label small fw-semibold mb-0" for="tSlug">Identificador <span class="fw-normal text-muted">(va en el enlace: ?tour=…)</span></label><input class="form-control form-control-sm" id="tSlug" name="slug" maxlength="80" value="<?= $h($tut['slug']) ?>" placeholder="se genera del título"></div>
        <div class="mb-2"><label class="form-label small fw-semibold mb-0" for="tPagina">Página donde ocurre</label><input class="form-control form-control-sm" id="tPagina" name="pagina" maxlength="255" value="<?= $h($tut['pagina']) ?>" placeholder="Pega la URL, p. ej. https://arjuna.mx/plataforma/panel/dashboard.php?action=comisiones"><div class="form-text">Vacía si el tutorial sirve en varias páginas (como «Cómo regalar», que se abre con un enlace desde cada curso/evento). Patrones: <code>kit=*</code> = con cualquier kit abierto; <code>kit=!</code> = sin kit abierto.</div></div>
        <div class="mb-2"><label class="form-label small fw-semibold mb-0" for="tAud">Para quién</label><select class="form-select form-select-sm" id="tAud" name="audiencia"><?php foreach (TUTORIAL_AUDIENCIAS as $k => $v): ?><option value="<?= $k ?>" <?= $tut['audiencia'] === $k ? 'selected' : '' ?>><?= $h($v) ?></option><?php endforeach; ?></select></div>
        <div class="form-check form-switch mb-1"><input class="form-check-input" type="checkbox" role="switch" name="activo" id="tActivo" value="1" <?= (int) $tut['activo'] ? 'checked' : '' ?>><label class="form-check-label small" for="tActivo">Activo</label></div>
        <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" name="auto" id="tAuto" value="1" <?= (int) $tut['auto'] ? 'checked' : '' ?>><label class="form-check-label small" for="tAuto">Mostrarlo solo la primera vez que entren a la página</label></div>
        <details class="mb-2" <?= $tut['aviso_titulo'] !== '' || $tut['mensaje_sin_pasos'] !== '' || ($tut['cta_texto'] ?? '') !== '' || ($tut['despues_texto'] ?? '') !== '' ? 'open' : '' ?>>
          <summary class="small fw-semibold">Aviso, botón final y mensajes</summary>
          <div class="mt-2"><label class="form-label small mb-0" for="tAvT">Título de la notificación</label><input class="form-control form-control-sm" id="tAvT" name="aviso_titulo" maxlength="160" value="<?= $h($tut['aviso_titulo']) ?>" placeholder="Guía: <?= $h($tut['titulo'] ?: 'título del tutorial') ?>"></div>
          <div class="mt-2"><label class="form-label small mb-0" for="tAvM">Mensaje de la notificación</label><input class="form-control form-control-sm" id="tAvM" name="aviso_mensaje" maxlength="300" value="<?= $h($tut['aviso_mensaje']) ?>" placeholder="Te mostramos paso a paso cómo hacerlo."></div>
          <div class="mt-2"><label class="form-label small mb-0" for="tCtaT">Botón en el último paso <span class="text-muted">(opcional)</span></label>
            <div class="input-group input-group-sm"><input class="form-control" id="tCtaT" name="cta_texto" maxlength="80" value="<?= $h($tut['cta_texto'] ?? '') ?>" placeholder="Ej. Abrir mi primer kit"><input class="form-control font-monospace" name="cta_destino" maxlength="255" value="<?= $h($tut['cta_destino'] ?? '') ?>" placeholder="URL o selector (p. ej. #kitLista .pf-kit-item a)" aria-label="Destino del botón"></div></div>
          <div class="mt-2"><label class="form-label small mb-0" for="tDesT">Enlace al terminar <span class="text-muted">(aparece después, fuera de los pasos)</span></label>
            <div class="input-group input-group-sm"><input class="form-control" id="tDesT" name="despues_texto" maxlength="160" value="<?= $h($tut['despues_texto'] ?? '') ?>" placeholder="Ej. También puedes promover contenidos y ganar comisión"><input class="form-control font-monospace" name="despues_url" maxlength="255" value="<?= $h($tut['despues_url'] ?? '') ?>" placeholder="URL" aria-label="URL del enlace"></div></div>
          <div class="mt-2"><label class="form-label small mb-0" for="tSin">Si en la página no está nada de lo que señala</label><input class="form-control form-control-sm" id="tSin" name="mensaje_sin_pasos" maxlength="300" value="<?= $h($tut['mensaje_sin_pasos']) ?>" placeholder="Este recorrido no aplica en esta página."></div>
        </details>
        <div class="mb-2"><label class="form-label small fw-semibold mb-0" for="tDesc">Nota interna</label><textarea class="form-control form-control-sm" id="tDesc" name="descripcion" rows="2" maxlength="500"><?= $h($tut['descripcion']) ?></textarea></div>
        <?php if ((int) $tut['id']): $vis = (int) $conn->query('SELECT COUNT(*) n FROM tutorial_vistos WHERE tutorial_id = ' . (int) $tut['id'])->fetch_assoc()['n']; ?>
          <p class="small text-muted mb-1">Variables en títulos y textos: las que publique la página (en el kit: <code>{contenido}</code> <code>{comision}</code> <code>{tipo}</code>).</p>
          <p class="small text-muted mb-0">Lo han visto <?= $vis ?> persona(s). <?php if ($vis && (int) $tut['auto']): ?><button form="tutReiniciar" class="btn btn-link btn-sm p-0 align-baseline" onclick="return confirm('¿Volver a mostrarlo una vez a todos?')">Volver a mostrarlo a todos</button><?php endif; ?></p>
        <?php endif; ?>
      </div>
    </div>
    <div class="col-lg-7">
      <div class="card p-3">
        <div class="d-flex align-items-center gap-2 mb-2"><h2 class="h6 fw-bold mb-0">Pasos</h2><span class="small text-muted">Sin elemento = mensaje centrado en la pantalla.</span></div>
        <div id="tPasos">
          <?php foreach ($pasos as $p): ?>
            <div class="border rounded p-2 mb-2 pf-tpaso" style="background:#fffdf7;">
              <div class="d-flex align-items-center gap-2 mb-2">
                <span class="badge bg-dark pf-tnum">1</span>
                <input class="form-control form-control-sm fw-semibold" name="p_titulo[]" maxlength="160" value="<?= $h($p['titulo']) ?>" placeholder="Título del paso" aria-label="Título del paso">
                <div class="btn-group btn-group-sm flex-none">
                  <button type="button" class="btn btn-outline-secondary" data-tmover="-1" title="Subir">↑</button>
                  <button type="button" class="btn btn-outline-secondary" data-tmover="1" title="Bajar">↓</button>
                  <button type="button" class="btn btn-outline-danger" data-tquitar title="Quitar paso">✕</button>
                </div>
              </div>
              <textarea class="form-control form-control-sm mb-2" name="p_texto[]" rows="2" maxlength="2000" placeholder="Texto (admite <b>negritas</b>, <i>cursivas</i> y enlaces)" aria-label="Texto del paso"><?= $h($p['descripcion']) ?></textarea>
              <div class="row g-2 align-items-end">
                <div class="col-md-7"><label class="form-label small mb-0">Elemento a resaltar</label>
                  <div class="input-group input-group-sm"><input class="form-control font-monospace" name="p_selector[]" maxlength="255" value="<?= $h($p['selector']) ?>" placeholder="(centrado)"><button type="button" class="btn btn-outline-primary" data-telegir title="Abre la página y haz clic en el elemento">🎯 Elegir en la página</button></div></div>
                <div class="col-md-5"><label class="form-label small mb-0">Posición del globo</label><select class="form-select form-select-sm" name="p_lado[]"><?php foreach (TUTORIAL_LADOS as $k => $v): ?><option value="<?= $k ?>" <?= $p['lado'] === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
                <div class="col-12"><details <?= $p['abrir'] !== '' ? 'open' : '' ?>><summary class="small text-muted">Avanzado: abrir algo antes (modal, pestaña)</summary>
                  <div class="input-group input-group-sm mt-1"><span class="input-group-text">Si está oculto, hacer clic en</span><input class="form-control font-monospace" name="p_abrir[]" maxlength="255" value="<?= $h($p['abrir']) ?>" placeholder="selector del botón o pestaña"><button type="button" class="btn btn-outline-primary" data-telegir="abrir" title="Elegir en la página">🎯</button></div></details></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" id="tAgregar"><i class="bi bi-plus-lg"></i> Agregar paso</button>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button class="btn btn-primary">Guardar tutorial</button>
        <?php $uProbar = (int) $tut['id'] ? $urlPagina((string) $tut['pagina'], ['tour' => $tut['slug'], 'tour_previa' => 1]) : ''; ?>
        <?php if ($uProbar !== ''): ?><a href="<?= $h($uProbar) ?>" target="_blank" class="btn btn-outline-dark"><i class="bi bi-play-circle"></i> Probar (guardado)</a>
        <?php elseif ((int) $tut['id'] && $tut['pagina'] !== ''): ?><span class="small text-muted align-self-center">Para probarlo abre una página que cumpla el patrón y agrega <code>&amp;tour=<?= $h($tut['slug']) ?>&amp;tour_previa=1</code>.</span><?php endif; ?>
        <?php if ((int) $tut['id']): ?><button form="tutEliminar" class="btn btn-outline-danger ms-auto" onclick="return confirm('¿Eliminar este tutorial y todos sus pasos?')">Eliminar</button><?php endif; ?>
      </div>
    </div>
  </form>
  <form method="post" id="tutEliminar" class="d-none"><?= csrf_field() ?><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int) $tut['id'] ?>"></form>
  <form method="post" id="tutReiniciar" class="d-none"><?= csrf_field() ?><input type="hidden" name="accion" value="reiniciar"><input type="hidden" name="id" value="<?= (int) $tut['id'] ?>"></form>
  <script>
  (function () {
    var cont = document.getElementById('tPasos'), BASE = <?= json_encode(rtrim(BASE_URL, '/') . '/', JSON_UNESCAPED_SLASHES) ?>;
    function numerar() { cont.querySelectorAll('.pf-tnum').forEach(function (n, i) { n.textContent = i + 1; }); }
    document.getElementById('tAgregar').addEventListener('click', function () {
      var nuevo = cont.querySelector('.pf-tpaso').cloneNode(true);
      nuevo.querySelectorAll('input, textarea').forEach(function (i) { i.value = ''; });
      nuevo.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
      nuevo.querySelectorAll('details').forEach(function (d) { d.open = false; });
      cont.appendChild(nuevo); numerar(); nuevo.querySelector('[name="p_titulo[]"]').focus();
    });
    cont.addEventListener('click', function (e) {
      var paso = e.target.closest('.pf-tpaso'); if (!paso) return;
      var mov = e.target.closest('[data-tmover]');
      if (mov) { var d = +mov.dataset.tmover, otro = d < 0 ? paso.previousElementSibling : paso.nextElementSibling; if (otro) cont.insertBefore(paso, d < 0 ? otro : otro.nextElementSibling); numerar(); return; }
      if (e.target.closest('[data-tquitar]')) { if (cont.querySelectorAll('.pf-tpaso').length > 1) paso.remove(); else paso.querySelectorAll('input, textarea').forEach(function (i) { i.value = ''; }); numerar(); return; }
      var eg = e.target.closest('[data-telegir]');
      if (eg) {
        var pagina = document.getElementById('tPagina').value.trim();
        if (!pagina) { alert('Primero escribe la «Página donde ocurre» (o pega la URL de cualquier página de ejemplo).'); return; }
        var url = /^https?:\/\//i.test(pagina) ? new URL(pagina) : new URL(pagina.replace(/^\/+/, ''), location.origin + BASE);
        url.searchParams.set('tour_elegir', '1');
        destino = eg.dataset.telegir === 'abrir' ? paso.querySelector('[name="p_abrir[]"]') : paso.querySelector('[name="p_selector[]"]');
        window.open(url.toString(), 'pfTutElegir');
      }
    });
    var destino = null;
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.tipo !== 'pf-tutorial-selector' || !destino) return;
      destino.value = e.data.selector; destino.classList.add('is-valid'); setTimeout(function () { destino.classList.remove('is-valid'); }, 1500);
    });
    numerar();
  })();
  </script>
<?php endif; ?>
<script>
// «Copiar enlace» de los tutoriales (lista y tarjeta «Enlace para compartir»).
document.querySelectorAll('[data-tut-copiar]').forEach(function (b) {
  b.addEventListener('click', function () {
    var orig = b.innerHTML;
    navigator.clipboard.writeText(b.dataset.tutCopiar).then(function () {
      b.innerHTML = '<i class="bi bi-check2"></i> Copiado';
      setTimeout(function () { b.innerHTML = orig; }, 1600);
    }).catch(function () {
      var campo = b.parentNode.querySelector('input'); if (campo) { campo.select(); }
      b.textContent = 'Selecciónalo y cópialo';
    });
  });
});
</script>
<?php include __DIR__ . '/_footer.php'; ?>
