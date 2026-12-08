<?php
require_once __DIR__ . '/../backend/avatar.php';
// Navbar único para todo el sitio (raíz, plataforma/ y foro/) — un cambio en los
// links solo se hace en un lugar. Quien incluye este archivo puede definir, ANTES
// del include, estas variables opcionales:
//   $navPrefijo         ruta relativa hasta la raíz del sitio: '' en index.php (raíz),
//                       '../' desde plataforma/ o foro/ (ambas un nivel abajo).
//   $navActivoContiene  substring a buscar en la url guardada para resaltar el link activo.
//   $navExtraTrasLinks  HTML crudo a insertar justo después de la lista de links
//                       (el foro lo usa para su buscador).
//   $navExtraEnSesion   HTML crudo a insertar al inicio del bloque de sesión
//                       (el foro lo usa para la campana de notificaciones).
$navPrefijo = $navPrefijo ?? '';
$navActivoContiene = $navActivoContiene ?? '';
$usuarioNav = current_user();
$esAdminNav = $usuarioNav && $usuarioNav['rol'] === 'admin';
// «Ver como cuenta de prueba» en el menú de perfil (solo admins y solo donde existe la herramienta).
$verComoDisponibleNav = $esAdminNav && is_file(__DIR__ . '/../panel/admin/ver_como.php');
// Indicador de membresía activa sobre el avatar (badge con el ícono de
// Camino Arjuna) — informativo únicamente, no es un enlace: el usuario ya
// tiene "Mi membresía" en el menú si quiere gestionarla.
$esMiembroActivoNav = $usuarioNav && usuario_tiene_membresia_activa((int) $usuarioNav['id']);
// La versión 1.0 se reconoce por la firma estándar de Android WebView (`; wv`)
// o por X-Requested-With cuando el proveedor WebView todavía lo envía. Las
// versiones siguientes agregan además AcademiaArjunaApp/<versión> al UA para
// que la detección sea inequívoca. Dentro de la app no tiene sentido promover
// la descarga de la app misma.
$esAppAndroidNav = es_app_android();
$appMenuActivo = '';
$appMenuCerrarUrl = '';
$appMenuUrl = static fn(string $panel): string => '#';
if ($esAppAndroidNav) {
    $appMenuSolicitado = (string) ($_GET['app_menu'] ?? '');
    $appMenuActivo = in_array($appMenuSolicitado, ['nav', 'notificaciones', 'perfil'], true)
        ? $appMenuSolicitado
        : '';
    $appMenuPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $appMenuQueryBase = $_GET;
    unset($appMenuQueryBase['app_menu']);
    $appMenuCerrarUrl = $appMenuPath . ($appMenuQueryBase ? '?' . http_build_query($appMenuQueryBase) : '');
    $appMenuUrl = static function (string $panel) use ($appMenuPath, $appMenuQueryBase): string {
        $query = $appMenuQueryBase;
        $query['app_menu'] = $panel;
        return $appMenuPath . '?' . http_build_query($query);
    };
}
// Campana de notificaciones — visible en TODA la plataforma (antes solo
// vivía en el foro). Ver backend/notificaciones.php.
$noLeidasNav = $usuarioNav ? notificaciones_no_leidas((int) $usuarioNav['id']) : 0;
$notifsDropdownNav = $usuarioNav ? notificaciones_recientes((int) $usuarioNav['id'], 8) : [];
$panelUrlNav = BASE_URL . '/panel/' . ($esAdminNav ? 'index.php' : 'dashboard.php') . '?action=notificaciones';
// El modo prueba de Stripe también lo puede usar una cuenta marcada
// es_prueba (no solo admins) — ver stripe_helper.php.
$puedeStripeModoPrueba = false;
if ($usuarioNav) {
    require_once __DIR__ . '/../backend/pagos/stripe_helper.php';
    $puedeStripeModoPrueba = stripe_modo_prueba_permitido();
}
?>
<?php if (is_file(__DIR__ . '/_barra_ver_como.php')) include __DIR__ . '/_barra_ver_como.php'; // «Ver como cuenta de prueba» (admins) ?>
<?php if (!$esAppAndroidNav): ?>
<nav class="pf-nav" id="navbar">
  <div class="pf-container">
    <a href="<?= htmlspecialchars($navPrefijo) ?>index.php" class="pf-logo pf-logo-img">
      <img src="<?= htmlspecialchars($navPrefijo) ?>plataforma/digital-creative/img/logo.png" alt="Reto Arjuna" width="100" height="45">
      <!--<span>Reto Arjuna</span>-->
    </a>

    <ul class="pf-nav-links">
      <?php foreach (obtener_navbar_links('nav') as $navLink): ?>
        <?php $esActivo = $navActivoContiene !== '' && strpos($navLink['url'], $navActivoContiene) !== false; ?>
        <li><a href="<?= htmlspecialchars(navbar_href($navLink['url'], $navPrefijo)) ?>" class="<?= $esActivo ? 'active' : '' ?>" <?= (int) $navLink['abre_nueva_pestana'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>><?= htmlspecialchars($navLink['texto']) ?></a></li>
      <?php endforeach; ?>
      <?php if (!$esAppAndroidNav): ?>
        <li class="pf-nav-app-item">
          <a href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=app" class="pf-nav-app-link <?= $navActivoContiene === 'action=app' ? 'active' : '' ?>">
            <i class="bi bi-phone"></i><span>Descarga la app</span><small>Android</small>
          </a>
        </li>
      <?php endif; ?>
    </ul>

    <?php if (!empty($navExtraTrasLinks)) echo $navExtraTrasLinks; ?>

    <div class="pf-nav-session">
      <?php if ($esAppAndroidNav): ?>
        <div class="pf-app-nav-menu">
          <a class="pf-app-nav-trigger" href="<?= htmlspecialchars($appMenuUrl('nav')) ?>" aria-label="Abrir menú principal">
            <i class="bi bi-list" aria-hidden="true"></i>
          </a>
          <nav class="pf-app-nav-dropdown pf-app-server-panel<?= $appMenuActivo === 'nav' ? ' pf-app-panel-abierto' : '' ?>" id="pf-app-nav-panel" aria-label="Todas las secciones">
            <div class="pf-app-panel-header">
              <strong>Explorar Arjuna</strong>
              <a class="pf-app-panel-close" href="<?= htmlspecialchars($appMenuCerrarUrl) ?>" aria-label="Cerrar menú"><i class="bi bi-x-lg"></i></a>
            </div>
            <a href="<?= htmlspecialchars(rtrim(dirname(BASE_URL), '/') . '/index.php') ?>"><i class="bi bi-house-door"></i> Inicio</a>
            <?php foreach (obtener_navbar_links('nav') as $navLink): ?>
              <a href="<?= htmlspecialchars(navbar_href($navLink['url'], $navPrefijo)) ?>" <?= (int) $navLink['abre_nueva_pestana'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>>
                <i class="bi bi-chevron-right"></i> <?= htmlspecialchars($navLink['texto']) ?>
              </a>
            <?php endforeach; ?>
          </nav>
        </div>
      <?php endif; ?>
      <?php if (!empty($navExtraEnSesion)) echo $navExtraEnSesion; ?>
      <?php if ($usuarioNav): ?>
        <?php if ($esAppAndroidNav): ?>
          <div class="pf-nav-bell-menu">
          <a class="pf-nav-bell" href="<?= htmlspecialchars($appMenuUrl('notificaciones')) ?>" title="Notificaciones" aria-label="Abrir notificaciones">
            <i class="bi bi-bell-fill"></i><?php if ($noLeidasNav > 0): ?><span class="pf-nav-bell-badge" data-pf-bell-badge><?= $noLeidasNav > 9 ? '9+' : $noLeidasNav ?></span><?php endif; ?>
          </a>
        <?php else: ?>
          <details class="pf-nav-bell-menu" name="pf-nav-popover">
          <summary class="pf-nav-bell" title="Notificaciones" aria-label="Abrir notificaciones">
            <i class="bi bi-bell-fill"></i><?php if ($noLeidasNav > 0): ?><span class="pf-nav-bell-badge" data-pf-bell-badge><?= $noLeidasNav > 9 ? '9+' : $noLeidasNav ?></span><?php endif; ?>
          </summary>
        <?php endif; ?>
          <div class="pf-nav-bell-dropdown<?= $esAppAndroidNav ? ' pf-app-server-panel' . ($appMenuActivo === 'notificaciones' ? ' pf-app-panel-abierto' : '') : '' ?>"<?= $esAppAndroidNav ? ' id="pf-app-notificaciones-panel"' : '' ?>>
            <div class="pf-nav-bell-dropdown-header">
              <span>Notificaciones</span>
              <button type="button" class="pf-nav-bell-marcar-todas" data-pf-marcar-todas <?= $noLeidasNav > 0 ? '' : 'hidden' ?>>
                <i class="bi bi-check2-all"></i> Marcar todas
              </button>
              <?php if ($esAppAndroidNav): ?><a class="pf-app-panel-close" href="<?= htmlspecialchars($appMenuCerrarUrl) ?>" aria-label="Cerrar notificaciones"><i class="bi bi-x-lg"></i></a><?php endif; ?>
            </div>
            <div class="pf-nav-bell-dropdown-lista" data-pf-bell-lista>
              <?php foreach ($notifsDropdownNav as $n): ?>
                <div class="pf-nav-bell-item<?= (int) $n['leida'] === 0 ? ' pf-nav-bell-item-no-leida' : '' ?>" data-pf-notif-item="<?= (int) $n['id'] ?>">
                  <a href="<?= htmlspecialchars(BASE_URL . '/' . $n['enlace']) ?>" class="pf-nav-bell-item-link">
                    <i class="bi <?= notificacion_icono($n['tipo']) ?>"></i>
                    <span>
                      <?= htmlspecialchars($n['titulo']) ?>
                      <small><?= notificacion_tiempo_relativo($n['created_at']) ?></small>
                    </span>
                  </a>
                  <button type="button" class="pf-nav-bell-item-marcar" data-pf-marcar-una title="Marcar como leída" <?= (int) $n['leida'] === 0 ? '' : 'hidden' ?>>
                    <i class="bi bi-check2"></i>
                  </button>
                </div>
              <?php endforeach; ?>
              <?php if (!$notifsDropdownNav): ?>
                <div class="pf-nav-bell-vacio">No tienes notificaciones todavía.</div>
              <?php endif; ?>
            </div>
            <a href="<?= htmlspecialchars($panelUrlNav) ?>" class="pf-nav-bell-ver-todas">Ver todas</a>
          </div>
        <?= $esAppAndroidNav ? '</div>' : '</details>' ?>
        <?php if ($esAppAndroidNav): ?>
          <div class="pf-user-menu">
          <a class="pf-user-chip" href="<?= htmlspecialchars($appMenuUrl('perfil')) ?>" aria-label="Abrir menú de perfil">
            <span class="pf-user-avatar">
              <?= avatar_contenido((string) $usuarioNav['username'], $usuarioNav['avatar'] ?? null) ?>
              <?php if ($esMiembroActivoNav): ?><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-user-avatar-membresia" alt="" title="Miembro Arjuna"><?php endif; ?>
            </span>
            <?= htmlspecialchars((string) $usuarioNav['username']) ?>
          </a>
        <?php else: ?>
          <details class="pf-user-menu" name="pf-nav-popover">
          <summary class="pf-user-chip" aria-label="Abrir menú de perfil">
            <span class="pf-user-avatar">
              <?= avatar_contenido((string) $usuarioNav['username'], $usuarioNav['avatar'] ?? null) ?>
              <?php if ($esMiembroActivoNav): ?><img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" class="pf-user-avatar-membresia" alt="" title="Miembro Arjuna"><?php endif; ?>
            </span>
            <?= htmlspecialchars((string) $usuarioNav['username']) ?>
          </summary>
        <?php endif; ?>
          <div class="pf-user-dropdown<?= $esAppAndroidNav ? ' pf-app-server-panel' . ($appMenuActivo === 'perfil' ? ' pf-app-panel-abierto' : '') : '' ?>"<?= $esAppAndroidNav ? ' id="pf-app-perfil-panel"' : '' ?>>
            <?php if ($esAppAndroidNav): ?>
              <div class="pf-app-panel-header">
                <strong>Mi cuenta</strong>
                <a class="pf-app-panel-close" href="<?= htmlspecialchars($appMenuCerrarUrl) ?>" aria-label="Cerrar menú de perfil"><i class="bi bi-x-lg"></i></a>
              </div>
            <?php endif; ?>
            <?php if ($esMiembroActivoNav): ?>
              <span class="pf-dropdown-insignia" aria-hidden="false">
                <img src="<?= htmlspecialchars(BASE_URL) ?>/img/logo-membresia-camino-arjuna-icono.png" alt=""> Miembro Arjuna
              </span>
            <?php endif; ?>
            <?php if ($esAdminNav): ?>
              <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/index.php"><i class="bi bi-speedometer2"></i> Panel admin</a>
              <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php"><i class="bi bi-mortarboard"></i> Mi espacio</a>
              <?php if ($verComoDisponibleNav): ?><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/admin/ver_como.php"><i class="bi bi-person-bounding-box"></i> Ver como cuenta de prueba</a><?php endif; ?>
            <?php else: ?>
              <a href="<?= htmlspecialchars(BASE_URL) ?>/panel/dashboard.php"><i class="bi bi-mortarboard"></i> Mi espacio</a>
            <?php endif; ?>
            <?php if ($puedeStripeModoPrueba): ?>
              <form method="post" action="<?= htmlspecialchars(BASE_URL) ?>/panel/admin/stripe_modo_prueba.php" class="pf-dropdown-switch-form">
                <?= csrf_field() ?>
                <input type="hidden" name="volver" value="<?= htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
                <div class="form-check form-switch mb-0">
                  <input type="checkbox" class="form-check-input" role="switch" name="activar" value="1" id="navSwitchModoPrueba" <?= stripe_modo_prueba_activo() ? 'checked' : '' ?> onchange="this.form.submit()">
                  <label class="form-check-label" for="navSwitchModoPrueba">🧪 Modo prueba de Stripe</label>
                </div>
              </form>
            <?php endif; ?>
            <div class="pf-dropdown-divider"></div>
            <a href="<?= htmlspecialchars(BASE_URL) ?>/backend/logout.php"><i class="bi bi-box-arrow-right"></i> Salir</a>
          </div>
        <?= $esAppAndroidNav ? '</div>' : '</details>' ?>
      <?php else: ?>
        <?php $navVolver = urlencode((string) ($_SERVER['REQUEST_URI'] ?? '')); ?>
        <a class="pf-btn pf-btn-outline" href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=ingreso&volver=<?= $navVolver ?>">Iniciar sesión</a>
        <a class="pf-btn pf-btn-primary" href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=registro&volver=<?= $navVolver ?>">Crear Cuenta</a>
      <?php endif; ?>
    </div>
  </div>
</nav>
<?php endif; ?>
<?php if ($esAppAndroidNav):
  $appRutaActual = (string) ($_SERVER['REQUEST_URI'] ?? '');
  // "Mi espacio" siempre es el dashboard personal, incluso para admins.
  // El acceso al panel administrativo ya tiene su propio botón separado;
  // usar index.php para ambos hacía que un admin recién autenticado tocara
  // "Mi espacio" y volviera a la misma URL, aparentando que no respondía.
  $appPanelUrl = BASE_URL . '/panel/dashboard.php';
  $appTabs = [
    ['url' => rtrim(dirname(BASE_URL), '/') . '/index.php', 'icono' => 'bi-house-door', 'texto' => 'Inicio', 'clave' => '/index.php'],
    ['url' => BASE_URL . '/index.php?action=cursos', 'icono' => 'bi-mortarboard', 'texto' => 'Cursos', 'clave' => 'action=cursos'],
    ['url' => BASE_URL . '/index.php?action=eventos', 'icono' => 'bi-calendar-event', 'texto' => 'Eventos', 'clave' => 'action=eventos'],
    ['url' => BASE_URL . '/index.php?action=tienda', 'icono' => 'bi-bag', 'texto' => 'Tienda', 'clave' => 'action=tienda'],
    ['url' => $appMenuUrl('nav'), 'icono' => 'bi-grid', 'texto' => 'Menú', 'clave' => 'app_menu=nav'],
  ];
?>
  <nav class="pf-app-tabbar" aria-label="Navegación principal de la app">
    <?php foreach ($appTabs as $appTab):
      $appTabActiva = str_contains($appRutaActual, $appTab['clave']);
      if ($appTab['texto'] === 'Inicio') {
          $appTabActiva = $appRutaActual === '/' || preg_match('~/index\.php(?:\?.*)?$~', $appRutaActual) === 1 && !str_contains($appRutaActual, '/plataforma/');
      }
    ?>
      <a href="<?= htmlspecialchars($appTab['url']) ?>" class="<?= $appTabActiva ? 'active' : '' ?>">
        <i class="bi <?= htmlspecialchars($appTab['icono']) ?>" aria-hidden="true"></i>
        <span><?= htmlspecialchars($appTab['texto']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <aside class="pf-app-menu-sheet pf-app-server-panel<?= $appMenuActivo === 'nav' ? ' pf-app-panel-abierto' : '' ?>" aria-label="Menú de la aplicación">
    <a class="pf-app-menu-backdrop" href="<?= htmlspecialchars($appMenuCerrarUrl) ?>" aria-label="Cerrar menú"></a>
    <div class="pf-app-menu-card">
      <div class="pf-app-menu-handle" aria-hidden="true"></div>
      <header class="pf-app-menu-header">
        <div>
          <small>Academia Arjuna</small>
          <strong>¿A dónde quieres ir?</strong>
        </div>
        <a class="pf-app-menu-close" href="<?= htmlspecialchars($appMenuCerrarUrl) ?>" aria-label="Cerrar menú"><i class="bi bi-x-lg"></i></a>
      </header>

      <?php if ($usuarioNav): ?>
        <section class="pf-app-menu-group">
          <span class="pf-app-menu-label">Tu cuenta</span>
          <div class="pf-app-menu-account">
            <div class="pf-app-menu-identity">
              <span class="pf-user-avatar"><?= avatar_contenido((string) $usuarioNav['username'], $usuarioNav['avatar'] ?? null) ?></span>
              <span><strong><?= htmlspecialchars((string) $usuarioNav['username']) ?></strong><small>Cuenta Arjuna</small></span>
            </div>
            <div class="pf-app-menu-actions">
              <a href="<?= htmlspecialchars($appPanelUrl) ?>"><i class="bi bi-person-circle"></i><span>Mi espacio</span></a>
              <a href="<?= htmlspecialchars($panelUrlNav) ?>" class="pf-app-menu-notifications">
                <i class="bi bi-bell"></i><span>Notificaciones</span>
                <?php if ($noLeidasNav > 0): ?><b><?= $noLeidasNav > 9 ? '9+' : $noLeidasNav ?></b><?php endif; ?>
              </a>
              <?php if ($esAdminNav): ?><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/index.php"><i class="bi bi-speedometer2"></i><span>Administrar</span></a><?php endif; ?>
              <?php if ($verComoDisponibleNav): ?><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/admin/ver_como.php"><i class="bi bi-person-bounding-box"></i><span>Ver como cuenta de prueba</span></a><?php endif; ?>
            </div>
          </div>
        </section>
      <?php else: ?>
        <section class="pf-app-menu-group">
          <span class="pf-app-menu-label">Tu cuenta</span>
          <div class="pf-app-menu-guest">
            <a class="pf-btn pf-btn-primary" href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=ingreso">Iniciar sesión</a>
            <a class="pf-btn pf-btn-outline" href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=registro">Crear cuenta</a>
          </div>
        </section>
      <?php endif; ?>

      <section class="pf-app-menu-group">
        <span class="pf-app-menu-label">Explorar</span>
        <nav class="pf-app-menu-grid" aria-label="Todas las secciones">
          <?php foreach (obtener_navbar_links('nav') as $navLink): ?>
            <a href="<?= htmlspecialchars(navbar_href($navLink['url'], $navPrefijo)) ?>" <?= (int) $navLink['abre_nueva_pestana'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>>
              <i class="bi bi-arrow-up-right-circle"></i>
              <span><?= htmlspecialchars($navLink['texto']) ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
      </section>

      <?php if ($usuarioNav): ?>
        <a class="pf-app-menu-logout" href="<?= htmlspecialchars(BASE_URL) ?>/backend/logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
      <?php endif; ?>
    </div>
  </aside>
<?php endif; ?>
<?php if ($puedeStripeModoPrueba): echo stripe_modo_prueba_banner_html(); endif; ?>
<?php if ($usuarioNav && empty($usuarioNav['email_verificado'])): ?>
  <div class="alert alert-warning rounded-0 mb-0 text-center py-2" role="status">
    <strong>Tu correo está pendiente de confirmación.</strong> Puedes usar la plataforma normalmente; revisa tu bandeja de entrada.
    <form method="post" action="<?=htmlspecialchars(BASE_URL)?>/backend/email_verificacion_reenviar.php" class="d-inline ms-2">
      <?=csrf_field()?><input type="hidden" name="volver" value="<?=htmlspecialchars((string)($_SERVER['REQUEST_URI']??''))?>"><button class="btn btn-sm btn-outline-dark">Reenviar correo</button>
    </form>
  </div>
<?php endif; ?>

<div id="pfToast" class="pf-toast" role="status" aria-live="polite">
  <i class="bi bi-check-circle-fill"></i>
  <div>
    <strong id="pfToastTitulo">Sesión cerrada correctamente</strong>
    <div class="pf-toast-sub" id="pfToastSub">¡Vuelve pronto!</div>
  </div>
</div>

<script>
  (function () {
    // Toast de sesión — logout.php redirige con ?sesion=cerrada; ingreso.php/
    // registro.php/olvide_contrasena.php/restablecer_contrasena.php redirigen
    // aquí con ?sesion=activa cuando alguien ya logueado intenta volver a
    // entrar. Se limpia el parámetro de la URL de inmediato para que no
    // vuelva a mostrarse con un refresh o al navegar hacia atrás/adelante.
    var mensajes = {
      cerrada: { titulo: 'Sesión cerrada correctamente', sub: '¡Vuelve pronto!' },
      activa: { titulo: 'Sesión abierta 😊', sub: 'Ya habías iniciado sesión' }
    };
    var params = new URLSearchParams(window.location.search);
    var estado = params.get('sesion');
    if (mensajes[estado]) {
      var toast = document.getElementById('pfToast');
      document.getElementById('pfToastTitulo').textContent = mensajes[estado].titulo;
      document.getElementById('pfToastSub').textContent = mensajes[estado].sub;
      params.delete('sesion');
      var resto = params.toString();
      window.history.replaceState({}, '', window.location.pathname + (resto ? '?' + resto : ''));
      requestAnimationFrame(function () { toast.classList.add('mostrar'); });
      setTimeout(function () { toast.classList.remove('mostrar'); }, 4000);
    }
  })();
</script>

<?php if ($esAppAndroidNav): ?>
<style>
  /* Reglas críticas inline: el hosting conserva CSS en caché aun cuando
     cambia el query string. En la app no existe navbar superior: el quinto
     botón del dock abre esta hoja inferior ya renderizada por PHP. */
  .pf-app-shell .pf-app-server-panel{display:none!important}
  .pf-app-shell .pf-app-server-panel.pf-app-panel-abierto{display:block!important}
  .pf-app-shell .pf-app-menu-sheet{position:fixed;inset:0;z-index:1090}
  .pf-app-shell .pf-app-menu-backdrop{position:fixed;inset:0;background:rgba(28,23,18,.5)}
  .pf-app-shell .pf-app-menu-card{position:fixed;top:calc(var(--pf-app-safe-top) + 18px);right:0;bottom:calc(var(--pf-app-tabbar-height) + var(--pf-app-safe-bottom));left:0;height:auto;max-height:none;overflow-y:auto;overscroll-behavior:contain;padding:10px 16px 22px;border-radius:24px 24px 0 0;background:var(--pf-surface);box-shadow:0 -18px 50px rgba(25,20,15,.24)}
</style>
<?php endif; ?>

<?php if ($usuarioNav): ?>
<script>
  (function () {
    // Dropdown de notificaciones (campana) — JS puro, sin depender de que
    // jQuery ya haya cargado (el navbar se incluye en TODAS las páginas,
    // algunas cargan jQuery hasta el final del body).
    var csrfToken = <?= json_encode(csrf_token()) ?>;
    var urlMarcarLeida = <?= json_encode(BASE_URL . '/backend/marcar_notificacion_leida.php') ?>;
    var badge = document.querySelector('[data-pf-bell-badge]');
    var btnMarcarTodas = document.querySelector('[data-pf-marcar-todas]');
    var lista = document.querySelector('[data-pf-bell-lista]');

    function actualizarBadge(delta) {
      if (!badge) return;
      var actual = parseInt(badge.textContent, 10);
      if (isNaN(actual)) actual = badge.textContent === '9+' ? 10 : 0;
      var nuevo = Math.max(0, actual + delta);
      if (nuevo <= 0) {
        badge.remove();
        if (btnMarcarTodas) btnMarcarTodas.hidden = true;
      } else {
        badge.textContent = nuevo > 9 ? '9+' : String(nuevo);
      }
    }

    function marcar(datos, callbackExito) {
      fetch(urlMarcarLeida, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        credentials: 'same-origin',
        body: new URLSearchParams(Object.assign({ csrf_token: csrfToken }, datos)),
      })
        .then(function (res) { return res.json(); })
        .then(function (data) { if (data.success) callbackExito(); })
        .catch(function () { /* red caída: no pasa nada, el usuario puede reintentar */ });
    }

    if (btnMarcarTodas) {
      btnMarcarTodas.addEventListener('click', function () {
        marcar({ todas: '1' }, function () {
          document.querySelectorAll('[data-pf-notif-item].pf-nav-bell-item-no-leida').forEach(function (item) {
            item.classList.remove('pf-nav-bell-item-no-leida');
          });
          document.querySelectorAll('[data-pf-marcar-una]').forEach(function (btn) { btn.hidden = true; });
          if (badge) badge.remove();
          btnMarcarTodas.hidden = true;
        });
      });
    }

    if (lista) {
      lista.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-pf-marcar-una]');
        if (!btn) return;
        event.preventDefault();
        var item = btn.closest('[data-pf-notif-item]');
        var id = item ? item.getAttribute('data-pf-notif-item') : null;
        if (!id) return;
        marcar({ notificacion_id: id }, function () {
          item.classList.remove('pf-nav-bell-item-no-leida');
          btn.hidden = true;
          actualizarBadge(-1);
        });
      });
    }
  })();
</script>
<?php endif; ?>
