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
//   $navAccionForo      ['texto','href','registro'?]: acción única del tema del foro
//                       (propuesta v8). Solo aplica sin sesión: en escritorio sustituye
//                       al par Iniciar sesión/Crear cuenta; en móvil y en la app se
//                       oculta aquí porque foro/tema.php la muestra fija abajo. Con
//                       sesión «Responder» va junto al título del tema (en la barra no
//                       cabe junto a la campana y el perfil).
$navAccionForo = $navAccionForo ?? null;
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
    $appMenuActivo = in_array($appMenuSolicitado, ['notificaciones', 'perfil'], true)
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
$panelUrlNav = $esAdminNav ? BASE_URL . '/panel/index.php?action=notificaciones' : url_publica('mi_espacio', '', ['action' => 'notificaciones']);
// El modo prueba de Stripe también lo puede usar una cuenta marcada
// es_prueba (no solo admins) — ver stripe_helper.php.
$puedeStripeModoPrueba = false;
if ($usuarioNav) {
    require_once __DIR__ . '/../backend/pagos/stripe_helper.php';
    $puedeStripeModoPrueba = stripe_modo_prueba_permitido();
}
?>
<?php if (is_file(__DIR__ . '/_barra_ver_como.php')) include __DIR__ . '/_barra_ver_como.php'; // «Ver como cuenta de prueba» (admins) ?>
<nav class="pf-nav" id="navbar">
  <div class="pf-container">
    <a href="<?= htmlspecialchars($navPrefijo) ?>index.php" class="pf-logo pf-logo-img">
      <img src="<?= htmlspecialchars($navPrefijo) ?>plataforma/digital-creative/img/logo.png" alt="Reto Arjuna" width="100" height="45">
      <!--<span>Reto Arjuna</span>-->
    </a>

    <div class="pf-nav-rail">
    <button type="button" class="pf-nav-rail-btn pf-nav-rail-prev" data-pf-rail="-1" aria-label="Ver secciones anteriores" hidden><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
    <ul class="pf-nav-links" id="pfNavLinks" aria-label="Secciones; desliza para ver más">
      <?php
      // «Mi espacio» del carril solo si el menú configurado en Admin no trae ya uno
      // (en producción existe como enlace propio y salía repetido en la app).
      $navLinksLista = obtener_navbar_links('nav');
      $navTraeMiEspacio = (bool) array_filter($navLinksLista, static fn($l) =>
          mb_strtolower(trim((string) $l['texto'])) === 'mi espacio'
          || preg_match('~panel/dashboard\.php/?$~', (string) $l['url']));
      ?>
      <?php foreach ($navLinksLista as $navLink): ?>
        <?php $esActivo = $navActivoContiene !== '' && strpos($navLink['url'], $navActivoContiene) !== false; ?>
        <li><a href="<?= htmlspecialchars(navbar_href($navLink['url'], $navPrefijo)) ?>" class="<?= $esActivo ? 'active' : '' ?>" <?= (int) $navLink['abre_nueva_pestana'] === 1 ? 'target="_blank" rel="noopener"' : '' ?>><?= htmlspecialchars($navLink['texto']) ?></a></li>
      <?php endforeach; ?>
      <?php if ($usuarioNav && !$navTraeMiEspacio): // Propuesta v8: en el carril móvil y en la app, «Mi espacio» a un toque (en escritorio vive en el menú de perfil). ?>
        <li class="pf-nav-solo-movil"><a href="<?= htmlspecialchars(url_publica('mi_espacio')) ?>" class="<?= preg_match('~/(panel/dashboard\.php|mi-espacio)~', (string) ($_SERVER['REQUEST_URI'] ?? '')) ? 'active' : '' ?>">Mi espacio</a></li>
      <?php endif; ?>
      <?php if (!$esAppAndroidNav): ?>
        <li class="pf-nav-app-item">
          <a href="<?= htmlspecialchars(url_publica('app')) ?>" class="pf-nav-app-link <?= $navActivoContiene === 'action=app' ? 'active' : '' ?>">
            <i class="bi bi-phone"></i><span>Descarga la app</span><small>Android</small>
          </a>
        </li>
      <?php endif; ?>
    </ul>
    <button type="button" class="pf-nav-rail-btn pf-nav-rail-next" data-pf-rail="1" aria-label="Ver más secciones" hidden><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
    </div>

    <?php if (!empty($navExtraTrasLinks)) echo $navExtraTrasLinks; ?>

    <div class="pf-nav-session">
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
                  <a href="<?= htmlspecialchars(notificacion_href($n['enlace'])) ?>" class="pf-nav-bell-item-link">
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
              <a href="<?= htmlspecialchars(url_publica('mi_espacio')) ?>"><i class="bi bi-mortarboard"></i> Mi espacio</a>
              <?php if ($verComoDisponibleNav): ?><a href="<?= htmlspecialchars(BASE_URL) ?>/panel/admin/ver_como.php"><i class="bi bi-person-bounding-box"></i> Ver como cuenta de prueba</a><?php endif; ?>
            <?php else: ?>
              <a href="<?= htmlspecialchars(url_publica('mi_espacio')) ?>"><i class="bi bi-mortarboard"></i> Mi espacio</a>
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
        <?php if ($navAccionForo): // En el tema del foro, una sola acción (en móvil va fija abajo, ver foro/tema.php). ?>
          <a class="pf-btn pf-btn-primary pf-nav-accion-foro" href="<?= htmlspecialchars($navAccionForo['href']) ?>"><?= htmlspecialchars($navAccionForo['texto']) ?></a>
          <?php if (!empty($navAccionForo['registro'])): ?><a class="pf-nav-accion-foro pf-nav-crear-cuenta-link" href="<?= htmlspecialchars($navAccionForo['registro']) ?>">Crear cuenta</a><?php endif; ?>
        <?php else: ?>
        <a class="pf-btn pf-btn-outline" href="<?= htmlspecialchars(url_publica('ingreso')) ?>?volver=<?= $navVolver ?>">Iniciar sesión</a>
        <a class="pf-btn pf-btn-primary" href="<?= htmlspecialchars(url_publica('registro')) ?>?volver=<?= $navVolver ?>">Crear cuenta</a>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</nav>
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

<style>
  /* Propuesta v8 (Foro/Cursos/Eventos) — reglas en línea a propósito: el
     hosting y el WebView de la app conservan platform.css en caché.
     Carril de secciones: en escritorio .pf-nav-rail no existe (display:contents);
     en ≤860 px y en la app es una sola fila deslizable con flechas. */
  .pf-nav-rail{display:contents}
  .pf-nav-rail-btn{display:none}
  .pf-nav-solo-movil{display:none}
  .pf-nav-crear-cuenta-link{font-size:14px;font-weight:700;white-space:nowrap}
  .pf-nav-accion-foro{white-space:nowrap}
  @media (max-width:860px){
    .pf-nav-rail{order:3;width:100%;display:flex;align-items:center;min-width:0;position:relative}
    .pf-nav-rail .pf-nav-links{flex:1 1 auto;min-width:0;width:auto;order:0;flex-wrap:nowrap;justify-content:flex-start;overflow-x:auto;overscroll-behavior-x:contain;scrollbar-width:none}
    .pf-nav-links .pf-nav-app-item{order:99}
    .pf-nav-solo-movil{display:list-item;list-style:none}
    .pf-nav-rail-btn:not([hidden]){display:grid;place-items:center;flex:0 0 30px;width:30px;min-height:38px;padding:0;border:0;border-radius:9px;background:#fff7eb;color:#805118;font-size:1rem}
    .pf-nav-accion-foro{display:none!important}
  }
  .pf-app-shell .pf-nav-accion-foro{display:none!important}
  /* App Android: misma barra superior que la web móvil; ya no hay barra inferior. */
  body.pf-app-shell{--pf-app-tabbar-height:0px;padding-top:0;padding-bottom:var(--pf-app-safe-bottom,0px)}
  .pf-app-shell .pf-nav{position:sticky;top:0}
  .pf-app-shell .pf-nav .pf-container{flex-wrap:wrap;padding-bottom:4px}
  .pf-app-shell .pf-nav-rail{order:3;width:100%;display:flex;align-items:center;min-width:0}
  .pf-app-shell .pf-nav-links{display:flex!important;flex:1 1 auto;min-width:0;gap:4px;padding:2px 0;overflow-x:auto;flex-wrap:nowrap;scrollbar-width:none}
  .pf-app-shell .pf-nav-links::-webkit-scrollbar{display:none}
  .pf-app-shell .pf-nav-links li{flex:0 0 auto}
  .pf-app-shell .pf-nav-links a{padding:8px 11px;font-size:.82rem;min-height:38px;display:flex;align-items:center}
  .pf-app-shell .pf-nav-solo-movil{display:list-item;list-style:none}
  /* Visitante en la app: «Iniciar sesión» y «Crear cuenta» en la cabecera (antes Iniciar sesión vivía en la hoja «Menú», que ya no existe). */
  .pf-app-shell .pf-nav-session > .pf-btn-outline{display:inline-flex}
  .pf-app-shell .pf-app-server-panel{display:none!important}
  .pf-app-shell .pf-app-server-panel.pf-app-panel-abierto{display:block!important}
  /* App: barra compacta (checklist 2026-12-10: «la barra de la app es muy alta»). ~106 px → ~78 px. */
  .pf-app-shell .pf-nav .pf-container{min-height:0;padding:5px 12px 1px;gap:3px 8px}
  .pf-app-shell .pf-logo-img img{height:26px;max-width:96px}
  .pf-app-shell .pf-nav-bell{width:36px;min-width:36px;height:36px;min-height:36px;padding:0;border-radius:11px}
  .pf-app-shell .pf-user-chip{min-height:36px;max-width:128px;padding:3px 9px 3px 3px;border-radius:11px;font-size:.74rem}
  .pf-app-shell .pf-user-chip .pf-user-avatar{width:29px;height:29px;font-size:.78rem}
  .pf-app-shell .pf-nav-session > .pf-btn{min-height:34px;padding:6px 10px}
  .pf-app-shell .pf-nav-links{padding:0;gap:2px}
  .pf-app-shell .pf-nav-links a{min-height:34px;padding:5px 10px;font-size:.8rem}
  .pf-app-shell .pf-nav-rail-btn:not([hidden]){min-height:32px;flex-basis:28px;width:28px}
  /* App (2026-12-10, pedido de Eka): menos blanco arriba y logo centrado en la mitad izquierda.
     El margen superior era todo el alto del recorte de la cámara (la app oculta la barra de estado y
     dibuja debajo); ahora es de 8 px como máximo. La cámara (orificio al centro en casi todos los
     celulares) cae en el hueco libre entre el logo y los botones; por eso el chip de usuario se
     limita a 110 px. Afecta a todo lo que usa --pf-app-safe-top (paneles, barra del admin, pago). */
<?php if ($usuarioNav): // sin sesión, «Iniciar sesión» llega al centro: ahí se conserva el margen de la cámara ?>
  body.pf-app-shell{--pf-app-safe-top:min(env(safe-area-inset-top,0px),8px)}
  /* Logo centrado entre la orilla y la cámara (centro de pantalla): ocupa exactamente la mitad izquierda (centro = 25 %). */
  body.pf-app-shell .pf-nav .pf-logo{flex:0 0 50vw;margin-left:-12px}
<?php endif; ?>
  .pf-app-shell .pf-logo{flex:1 1 0;min-width:0;display:flex;justify-content:center}
  .pf-app-shell .pf-nav-session{min-width:0}
  .pf-app-shell .pf-user-chip{max-width:110px}
  /* En algunos celulares el WebView de la app da 100dvh ≈ 0: el menú/campana nunca deben quedar sin altura. */
  .pf-app-shell .pf-user-dropdown,.pf-app-shell .pf-nav-bell-dropdown,.pf-app-shell .pf-app-nav-dropdown{max-height:max(320px,calc(100dvh - var(--pf-app-safe-top) - var(--pf-app-safe-bottom) - 120px))}
  @media (prefers-reduced-motion:reduce){.pf-nav{transition:none!important}}
</style>
<?php if ($esAppAndroidNav && $appMenuActivo !== ''): ?>
<script>
  // App: tocar fuera del panel abierto (Mi cuenta / notificaciones) lo cierra sin recargar.
  // Ese toque solo cierra (no activa lo que haya debajo) y quita ?app_menu de la URL.
  (function () {
    var cerrarUrl = <?= json_encode($appMenuCerrarUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    document.addEventListener('click', function (e) {
      var panel = document.querySelector('.pf-app-server-panel.pf-app-panel-abierto');
      if (!panel || panel.contains(e.target) || e.target.closest('.pf-user-chip, .pf-nav-bell')) return;
      e.preventDefault();
      e.stopPropagation();
      panel.classList.remove('pf-app-panel-abierto');
      try { history.replaceState(history.state, '', cerrarUrl); } catch (err) {}
    }, true);
  })();
</script>
<?php endif; ?>
<script>
  (function () {
    // Carril de secciones: flechas solo cuando hay más opciones fuera de la vista.
    var carril = document.getElementById('pfNavLinks');
    if (carril) {
      var prev = document.querySelector('[data-pf-rail="-1"]');
      var next = document.querySelector('[data-pf-rail="1"]');
      var actualizar = function () {
        var desborda = carril.scrollWidth > carril.clientWidth + 3 && getComputedStyle(carril).overflowX !== 'visible';
        prev.hidden = !desborda || carril.scrollLeft < 5;
        next.hidden = !desborda || carril.scrollLeft + carril.clientWidth >= carril.scrollWidth - 5;
      };
      [prev, next].forEach(function (b) {
        b.addEventListener('click', function () { carril.scrollBy({ left: 180 * Number(b.dataset.pfRail), behavior: 'smooth' }); });
      });
      carril.addEventListener('scroll', actualizar, { passive: true });
      window.addEventListener('resize', actualizar);
      // El enlace activo queda a la vista al cargar (p. ej. Foro en un celular angosto).
      // Solo se desplaza lo justo si quedó fuera; si ya se ve, el carril empieza en el primer enlace.
      var activo = carril.querySelector('a.active');
      var mostrarActivo = function () {
        if (!activo || carril.scrollWidth <= carril.clientWidth) return actualizar();
        var rc = carril.getBoundingClientRect(), ra = activo.getBoundingClientRect();
        if (ra.right > rc.right - 34) carril.scrollLeft += ra.right - rc.right + 40;
        actualizar();
      };
      mostrarActivo();
      // Las fuentes web cambian el ancho de los enlaces: se recalcula al terminar de cargar.
      window.addEventListener('load', mostrarActivo);
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(mostrarActivo);
    }
    // La cabecera se oculta al bajar y reaparece al subir (antes solo en las
    // páginas de plataforma/index.php; ahora en todo el sitio). En el panel
    // admin de escritorio se queda fija.
    var nav = document.getElementById('navbar');
    if (!nav) return;
    var ultimo = window.pageYOffset;
    window.addEventListener('scroll', function () {
      var y = window.pageYOffset;
      var adminEscritorio = window.innerWidth > 860 && /pf-admin-(body|home)/.test(document.body.className);
      if (adminEscritorio || y < 90 || nav.contains(document.activeElement)) { nav.classList.remove('navbar-hidden'); ultimo = y; return; }
      if (Math.abs(y - ultimo) > 5) { nav.classList.toggle('navbar-hidden', y > ultimo && y > 120); ultimo = y; }
    }, { passive: true });
  })();
</script>

<?php if ($usuarioNav): ?>
<script>
  // Campana y menú de usuario (<details>): se cierran al hacer clic o tocar fuera
  // de la ventanita, o con Esc (pedido 2026-12-09).
  (function () {
    function cerrarFuera(e) {
      document.querySelectorAll('details[name="pf-nav-popover"][open]').forEach(function (d) {
        if (!d.contains(e.target)) d.removeAttribute('open');
      });
    }
    document.addEventListener('click', cerrarFuera);
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      document.querySelectorAll('details[name="pf-nav-popover"][open]').forEach(function (d) {
        d.removeAttribute('open'); var s = d.querySelector('summary'); if (s) s.focus();
      });
    });
  })();
</script>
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
<?php if ($esAppAndroidNav && !app_android_abre_externos()): // app 1.0–1.2: WhatsApp/tel/mailto daban ERR_UNKNOWN_URL_SCHEME ?>
<script src="<?= htmlspecialchars(BASE_URL) ?>/assets/app_enlaces_externos.js?v=1" defer></script>
<?php endif; ?>
<?php if ($esAppAndroidNav && app_android_desactualizada() && ($_GET['action'] ?? '') !== 'app'):
  // Aviso «Hay una versión nueva de la app» (versión vigente: APP_ANDROID_VERSION en auth.php).
  // 1.2+: el botón abre el APK en el navegador (?google_app=1). 1.0/1.1 no saben abrir el navegador: se copia el enlace.
  $appVerActual = app_android_version();
  $appAbreNavegador = version_compare($appVerActual, '1.2', '>=');
  $appUrlPublica = preg_replace('~' . preg_quote(BASE_URL, '~') . '$~', '', SITE_URL) . url_publica('app');
?>
<div id="pfAppActualizar" class="d-none position-fixed start-0 end-0 bottom-0 p-2" style="z-index:1990">
  <div class="mx-auto bg-dark text-white rounded-4 shadow p-3 d-flex gap-3 align-items-center" style="max-width:520px">
    <i class="bi bi-arrow-up-circle-fill fs-2 text-warning flex-shrink-0"></i>
    <div class="flex-grow-1 small">
      <div class="fw-bold">Hay una versión nueva de la app (<?= htmlspecialchars(APP_ANDROID_VERSION) ?>)</div>
      <?= $appAbreNavegador ? 'Descárgala e instálala encima: no pierdes tu sesión.' : 'Abre <b>arjuna.mx/app</b> en Chrome para descargarla.' ?>
      <div class="mt-2 d-flex gap-2">
        <?php if ($appAbreNavegador): ?>
          <a class="btn btn-warning btn-sm fw-semibold" href="<?= htmlspecialchars(app_android_url_descarga()) ?>">Actualizar</a>
        <?php else: ?>
          <button type="button" class="btn btn-warning btn-sm fw-semibold" data-app-copiar="<?= htmlspecialchars($appUrlPublica) ?>">Copiar enlace</button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-light btn-sm" data-app-luego>Más tarde</button>
      </div>
    </div>
  </div>
</div>
<script>
(function () {
  var caja = document.getElementById('pfAppActualizar'); if (!caja) return;
  var clave = 'pfAppActualizarLuego_<?= htmlspecialchars(APP_ANDROID_VERSION) ?>';
  var luego = 0; try { luego = +localStorage.getItem(clave) || 0; } catch (e) {}
  if (Date.now() - luego < 3 * 86400000) return; // «Más tarde» lo esconde 3 días
  caja.classList.remove('d-none');
  caja.querySelector('[data-app-luego]').addEventListener('click', function () { try { localStorage.setItem(clave, String(Date.now())); } catch (e) {} caja.remove(); });
  var c = caja.querySelector('[data-app-copiar]');
  if (c) c.addEventListener('click', function () {
    var t = c.getAttribute('data-app-copiar'), ok = function () { c.textContent = 'Copiado ✅ — pégalo en Chrome'; };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(ok).catch(function () { window.prompt('Copia este enlace y ábrelo en Chrome:', t); });
    else window.prompt('Copia este enlace y ábrelo en Chrome:', t);
  });
})();
</script>
<?php endif; ?>
