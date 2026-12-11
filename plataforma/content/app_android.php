<?php
$apkNombre = 'academia-arjuna.apk';
$apkRuta = dirname(__DIR__) . '/downloads/' . $apkNombre;
$apkDisponible = is_file($apkRuta) && filesize($apkRuta) > 0;
$apkUrl = app_android_url_descarga(); // en la app: ?google_app=1 → se abre en el navegador, que sí descarga
$apkTamano = $apkDisponible ? number_format(filesize($apkRuta) / 1048576, 1) . ' MB' : '';
$apkVersion = APP_ANDROID_VERSION; // se cambia en backend/auth.php al subir un APK nuevo
$apkEnApp = es_app_android();
$apkVieja = $apkEnApp && version_compare((string) app_android_version(), '1.2', '<'); // 1.0/1.1 no abren el navegador
?>

<main class="pf-app-page">
  <section class="pf-app-hero">
    <div class="pf-container pf-app-hero-grid">
      <div class="pf-app-copy">
        <span class="pf-eyebrow"><i class="bi bi-android2"></i> Academia Arjuna para Android</span>
        <h1>Tu camino, siempre contigo.</h1>
        <p class="pf-app-lead">Entra a tus cursos, descubre próximos eventos y mantente cerca de la comunidad desde una experiencia creada para tu teléfono.</p>

        <?php if ($apkEnApp && $apkDisponible): ?>
          <div class="alert <?= app_android_desactualizada() ? 'alert-warning' : 'alert-success' ?> small">
            <?php if (!app_android_desactualizada()): ?>
              <i class="bi bi-check-circle-fill"></i> Ya tienes la versión más reciente (<?= htmlspecialchars($apkVersion) ?>).
            <?php elseif ($apkVieja): ?>
              <strong>Tu app es la versión <?= htmlspecialchars((string) app_android_version()) ?>.</strong> Para actualizarla, abre <strong><?= htmlspecialchars(rtrim(SITE_URL, '/')) ?>/index.php?action=app</strong> en Chrome y descarga desde ahí; luego instálala encima (no pierdes tu sesión).
            <?php else: ?>
              <strong>Tu app es la versión <?= htmlspecialchars((string) app_android_version()) ?>; ya está la <?= htmlspecialchars($apkVersion) ?>.</strong> Toca «Descargar»: se abrirá tu navegador para bajarla. Al terminar, ábrela e instálala encima (no pierdes tu sesión).
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <?php if (!$apkEnApp && $apkDisponible && !empty($_GET['desde_app'])): // llegó desde la app a actualizar ?>
          <div class="alert alert-warning small text-start">
            <div class="fw-bold mb-1"><i class="bi bi-arrow-up-circle-fill"></i> Para actualizar la app a la versión <?= htmlspecialchars($apkVersion) ?>:</div>
            <ol class="mb-0 ps-3">
              <li>Toca <strong>«Descargar para Android»</strong> (aquí abajo). Si el navegador avisa que el archivo «puede ser dañino», toca <strong>«Descargar de todos modos»</strong>: es la app oficial.</li>
              <li>Al terminar, toca <strong>«Abrir»</strong>. Si no aparece, abre el menú <strong>⋮</strong> del navegador → <strong>«Descargas»</strong> → toca <em>academia-arjuna.apk</em>.</li>
              <li>Si te pregunta si permites que el navegador instale apps, toca <strong>«Permitir»</strong> (o «Solo esta vez»).</li>
              <li>Toca <strong>«Actualizar»</strong>. Si aparece <strong>Google Play Protect</strong>, toca <strong>«Analizar app»</strong> y luego <strong>«Instalar»</strong>.</li>
              <li>Listo: abre la app. Se instaló encima, así que no pierdes tu sesión.</li>
            </ol>
          </div>
        <?php endif; ?>
        <div class="pf-app-actions">
          <?php if ($apkDisponible): ?>
            <a class="pf-btn pf-btn-primary pf-btn-lg pf-app-download" href="<?= htmlspecialchars($apkUrl) ?>"<?= $apkEnApp ? '' : ' download' ?>>
              <i class="bi bi-download"></i>
              <span><small>Descarga directa</small>Descargar para Android</span>
            </a>
          <?php else: ?>
            <span class="pf-btn pf-btn-primary pf-btn-lg pf-app-download pf-app-download-disabled" aria-disabled="true">
              <i class="bi bi-hourglass-split"></i>
              <span><small>Muy pronto</small>Versión Android en preparación</span>
            </span>
          <?php endif; ?>
          <a class="pf-app-secondary-link" href="<?= htmlspecialchars(BASE_URL) ?>/index.php?action=inicio">Explorar la plataforma <span aria-hidden="true">→</span></a>
        </div>

        <div class="pf-app-trust" aria-label="Información de compatibilidad">
          <span><i class="bi bi-shield-check"></i> Descarga oficial</span>
          <span><i class="bi bi-phone"></i> Android 7 o superior</span>
          <span><i class="bi bi-person-check"></i> Tu misma Cuenta Arjuna</span>
          <?php if ($apkDisponible): ?><span><i class="bi bi-bell"></i> Versión <?= htmlspecialchars($apkVersion) ?> con notificaciones</span><?php endif; ?>
          <?php if ($apkDisponible): ?><span><i class="bi bi-box-seam"></i> <?= htmlspecialchars($apkTamano) ?></span><?php endif; ?>
        </div>
      </div>

      <div class="pf-app-showcase" aria-label="Vista de Academia Arjuna en un teléfono Android">
        <div class="pf-app-orbit pf-app-orbit-one"></div>
        <div class="pf-app-orbit pf-app-orbit-two"></div>
        <div class="pf-app-phone">
          <div class="pf-app-phone-speaker"></div>
          <div class="pf-app-phone-screen">
            <img class="pf-app-icon" src="assets/img/academia-arjuna-app.webp" alt="Ícono de Academia Arjuna">
            <strong>Academia Arjuna</strong>
            <span>Claridad · práctica · comunidad</span>
            <div class="pf-app-phone-card">
              <small>CONTINÚA TU CAMINO</small>
              <b>Todo tu aprendizaje en un solo lugar</b>
              <span>Abre la app y retoma desde donde te quedaste.</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="pf-section pf-app-benefits">
    <div class="pf-container">
      <div class="pf-app-section-heading">
        <span class="pf-eyebrow">Una entrada directa a Academia Arjuna</span>
        <h2>Menos pasos. Más espacio para aprender.</h2>
        <p>La plataforma que ya conoces, disponible desde el ícono de tu pantalla de inicio.</p>
      </div>
      <div class="pf-app-benefit-grid">
        <article class="pf-app-benefit-card">
          <i class="bi bi-mortarboard"></i>
          <h3>Aprende a tu ritmo</h3>
          <p>Consulta tus cursos, lecciones y materiales desde el teléfono.</p>
        </article>
        <article class="pf-app-benefit-card">
          <i class="bi bi-calendar2-heart"></i>
          <h3>Encuentra tu próximo evento</h3>
          <p>Revisa encuentros, actividades y contenidos disponibles para ti.</p>
        </article>
        <article class="pf-app-benefit-card">
          <i class="bi bi-people"></i>
          <h3>Sigue cerca de la comunidad</h3>
          <p>Entra al foro y continúa compartiendo con otros miembros.</p>
        </article>
      </div>
    </div>
  </section>

  <section class="pf-section pf-app-install">
    <div class="pf-container pf-app-install-grid">
      <div>
        <span class="pf-eyebrow">Instalación directa</span>
        <h2>Lista en tres pasos</h2>
        <p>Cuando la versión oficial esté disponible, podrás instalarla directamente desde arjuna.mx.</p>
      </div>
      <ol class="pf-app-steps">
        <li><span>1</span><div><strong>Descarga la app</strong><small>Usa únicamente el botón oficial de esta página.</small></div></li>
        <li><span>2</span><div><strong>Autoriza la instalación</strong><small>Android puede pedir permiso para instalar desde tu navegador.</small></div></li>
        <li><span>3</span><div><strong>Inicia sesión</strong><small>Entra con tu Cuenta Arjuna habitual y continúa tu recorrido.</small></div></li>
      </ol>
    </div>
  </section>

  <section class="pf-app-security">
    <div class="pf-container">
      <i class="bi bi-patch-check-fill"></i>
      <div><strong>Instala siempre desde el sitio oficial.</strong><span>La descarga legítima de Academia Arjuna se publicará únicamente en arjuna.mx.</span></div>
    </div>
  </section>
</main>
