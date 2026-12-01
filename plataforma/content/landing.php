<?php
// Landing page subida por el admin como HTML (panel/admin/landing_form.php)
// — se muestra envuelta en el navbar/footer de siempre (ya los pone
// plataforma/index.php alrededor de este include), con solo el contenido
// subido en medio. El HTML no se escapa/sanitiza: ya se validó como
// contenido de confianza al subirse (solo un admin puede llegar ahí).
require_once __DIR__ . '/../backend/embeds.php';
require_once __DIR__ . '/../backend/landing_pages.php';
require_once __DIR__ . '/../backend/landing_dinamica.php';
require_once __DIR__ . '/../backend/metricas.php';
require_once __DIR__ . '/_compartir.php';
require_once __DIR__ . '/../backend/hora_local.php';
$slugEsMembresia = ($_GET['slug'] ?? '') === 'membresia-camino-arjuna';
if (!$slugEsMembresia) landing_asegurar_esquema($conn);
$slug = $_GET['slug'] ?? '';

// La membresía tiene una landing base versionada junto al proyecto para que
// el enlace del checkout nunca dependa de que exista primero un registro en
// landing_pages. Se sirve como HTML de confianza igual que las landings que
// sube un admin; si el archivo faltara, se conserva el flujo normal de BD.
$landingMembresiaPath = dirname(__DIR__, 2) . '/landing-membresia-camino-arjuna.html';
if ($slug === 'membresia-camino-arjuna' && is_file($landingMembresiaPath)) {
    metricas_recordar_landing($slug);
    readfile($landingMembresiaPath);
    return;
}

$previewId = (int) ($_GET['preview'] ?? 0);
$usuarioPreview = current_user();
$puedePreview = $previewId > 0 && $usuarioPreview && ($usuarioPreview['rol'] ?? '') === 'admin';
if ($puedePreview) {
    $stmt = $conn->prepare('SELECT * FROM landing_pages WHERE id = ?');
    $stmt->bind_param('i', $previewId);
} else {
    $stmt = $conn->prepare('SELECT * FROM landing_pages WHERE slug = ? AND activo = 1');
    $stmt->bind_param('s', $slug);
}
$stmt->execute();
$landing = $stmt->get_result()->fetch_assoc();
$stmt->close();

// «Vista celular» del editor: el contenido sin guardar que el admin dejó en su sesión (panel/admin/landing_borrador.php).
if ($landing && $puedePreview && !empty($_GET['borrador']) && !empty($_SESSION['landing_borrador'][$previewId])) {
    $borrador = $_SESSION['landing_borrador'][$previewId];
    $landing['modo'] = 'dinamica';
    $landing['editor_version'] = 2;
    $landing['contenido_html'] = $borrador['contenido_html'];
    $landing['css_personalizado'] = $borrador['css_personalizado'];
    if (!empty($borrador['item_tipo'])) { $landing['item_tipo'] = $borrador['item_tipo']; $landing['item_id'] = $borrador['item_id']; }
}

// Métricas: recordar la última landing vista para atribuirle el registro.
if ($landing && !$puedePreview) metricas_recordar_landing((string) $landing['slug']);

if (!$landing) {
    echo '<div class="container" style="margin-top:143px;margin-bottom:60px;"><p>Página no encontrada.</p></div>';
    return;
}

// Se captura el render para poner el bloque «Compartir»: donde el admin haya
// escrito [compartir] o, si no lo usó, al final del contenido.
ob_start();
if (($landing['modo'] ?? 'html') === 'dinamica') {
    if ($puedePreview) echo '<div class="alert alert-warning rounded-0 mb-0 text-center"><strong>Vista previa:</strong> esta landing puede seguir como borrador.</div>';
    echo landing_render_dinamica($conn, $landing);
} else {
    // Las landings HTML históricas también pueden contener grids y avisos creados
    // por el editor visual. El marco evita que el tamaño intrínseco de una columna
    // ensanche el lienzo en Firefox, sin limitar los fondos de ancho completo.
    echo '<style>
    .pf-landing-publicada{width:100%;max-width:100%;min-width:0;overflow-x:clip}
    .pf-landing-publicada [class*="grid"]{min-width:0;max-width:100%}
    .pf-landing-publicada [class*="grid"]>*{min-width:0;max-width:100%}
    .pf-landing-publicada h1,.pf-landing-publicada h2,.pf-landing-publicada h3,
    .pf-landing-publicada h4,.pf-landing-publicada h5,.pf-landing-publicada h6,
    .pf-landing-publicada p{max-width:100%;overflow-wrap:anywhere}
    .pf-landing-publicada .landing-temporizador-flotante{max-width:calc(100vw - 36px)}
    .pf-landing-publicada .landing-temporizador-flotante[data-posicion="bottom-right"]{right:max(18px,calc((100vw - 1180px)/2))}
    .pf-landing-publicada .landing-temporizador-flotante[data-posicion="bottom-left"]{left:max(18px,calc((100vw - 1180px)/2))}
    .pf-landing-publicada .landing-temporizador-flotante[data-forma="pill"]{border-radius:999px}
    .pf-landing-publicada .landing-temporizador-flotante[data-forma="square"]{border-radius:0}
    .pf-landing-publicada .landing-temporizador-flotante[data-forma="circle"]{border-radius:50%}
    </style><div class="pf-landing-publicada">';
    echo reemplazar_embeds_curso_evento($conn, (string) $landing['contenido_html']);
    echo '</div>';
}
$htmlLanding = pf_hora_reemplazar_variables((string) ob_get_clean());
$bloqueCompartir = pf_compartir_bloque_landing($landing);
if (str_contains($htmlLanding, '[compartir]')) {
    $htmlLanding = preg_replace('~<p>\s*\[compartir\]\s*</p>~', '[compartir]', $htmlLanding);
    echo str_replace('[compartir]', $bloqueCompartir, $htmlLanding);
} elseif (($pos = strrpos($htmlLanding, '</main>')) !== false) {
    echo substr($htmlLanding, 0, $pos) . $bloqueCompartir . substr($htmlLanding, $pos);
} else {
    echo $htmlLanding . $bloqueCompartir;
}
