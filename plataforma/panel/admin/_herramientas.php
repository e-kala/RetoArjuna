<?php
// Catalogo unico de secciones administrativas. Lo consumen tanto la barra
// lateral de panel/admin/_nav.php como las tarjetas de panel/index.php; al
// crear una seccion nueva se agrega aqui una sola vez y aparece en ambos
// lugares. Los formularios y endpoints auxiliares no son secciones propias.
function ra_admin_herramientas(): array
{
    // Solo las que existen en este servidor (algunas viven solo en pruebas).
    return array_values(array_filter([
        ['href' => 'cursos.php', 'icono' => 'bi-book', 'titulo' => 'Cursos', 'texto' => 'Lecciones, materiales y evaluaciones'],
        ['href' => 'eventos.php', 'icono' => 'bi-calendar-event', 'titulo' => 'Eventos', 'texto' => 'Encuentros en línea y presenciales'],
        ['href' => 'rutas.php', 'icono' => 'bi-signpost-split', 'titulo' => 'Rutas de aprendizaje', 'texto' => 'Recorridos ordenados de cursos y eventos'],
        ['href' => 'quiz_dinamico.php', 'icono' => 'bi-diagram-3', 'titulo' => 'Wizards', 'texto' => 'Formularios guiados con IA para lecciones'],
        ['href' => 'wizard_funciones.php', 'icono' => 'bi-tags', 'titulo' => 'Funciones del discernimiento', 'texto' => 'Catálogo versionado de funciones para Wizards e instrumentos'],
        ['href' => 'asistente_arjuna.php', 'icono' => 'bi-stars', 'titulo' => 'Asistente Arjuna', 'texto' => 'Contexto, reglas y tono de la IA guía'],
        ['href' => 'lista_espera_eventos.php', 'icono' => 'bi-envelope-paper', 'titulo' => 'Lista de espera', 'texto' => 'Correos suscritos a próximos eventos'],
        ['href' => 'productos.php', 'icono' => 'bi-shop', 'titulo' => 'Productos', 'texto' => 'Tienda física y digital'],
        ['href' => 'usuarios.php', 'icono' => 'bi-people', 'titulo' => 'Usuarios', 'texto' => 'Cuentas, roles y accesos'],
        ['href' => 'ver_como.php', 'icono' => 'bi-person-bounding-box', 'titulo' => 'Ver como cuenta de prueba', 'texto' => 'Entra a una cuenta de prueba sin salir de tu sesión'],
        ['href' => 'grupos.php', 'icono' => 'bi-people-fill', 'titulo' => 'Grupos', 'texto' => 'Invitaciones y acceso compartido a cursos/eventos'],
        ['href' => 'roles.php', 'icono' => 'bi-person-workspace', 'titulo' => 'Roles y acompañamiento', 'texto' => 'Facilitadores, mentores, creadores y solicitudes'],
        ['href' => 'trayectoria.php', 'icono' => 'bi-signpost-split', 'titulo' => 'Trayectoria de facilitación', 'texto' => 'Solicitudes, formación, acreditación y asignación de Facilitador(a) Arjuna'],
        ['href' => 'inactividad.php', 'icono' => 'bi-hourglass-split', 'titulo' => 'Inactividad', 'texto' => 'Cuentas dormidas y última sesión'],
        ['href' => 'pagos.php', 'icono' => 'bi-cash-coin', 'titulo' => 'Pagos', 'texto' => 'Confirmar transferencias y Stripe'],
        ['href' => 'comisiones.php', 'icono' => 'bi-share', 'titulo' => 'Comisiones', 'texto' => 'Promotores, reglas, ventas y retiros'],
        ['href' => 'certificados.php', 'icono' => 'bi-patch-check', 'titulo' => 'Certificados', 'texto' => 'Reconocimientos emitidos a usuarios'],
        ['href' => 'foro.php', 'icono' => 'bi-chat-square-text', 'titulo' => 'Foro', 'texto' => 'Moderación, etiquetas y categorías'],
        ['href' => 'actividades.php', 'icono' => 'bi-hands', 'titulo' => 'Actividades', 'texto' => 'Prácticas guiadas'],
        ['href' => 'noticias.php', 'icono' => 'bi-newspaper', 'titulo' => 'Noticias', 'texto' => 'Avisos de la comunidad'],
        ['href' => 'membresias.php', 'icono' => 'bi-award', 'titulo' => 'Membresías', 'texto' => 'Camino Arjuna y suscripciones'],
        ['href' => 'promociones.php', 'icono' => 'bi-percent', 'titulo' => 'Promociones / preventa', 'texto' => 'Descuentos temporales y preventas'],
        ['href' => 'cupones.php', 'icono' => 'bi-tag', 'titulo' => 'Cupones', 'texto' => 'Códigos de descuento internos'],
        ['href' => 'regalos.php', 'icono' => 'bi-gift', 'titulo' => 'Regalos', 'texto' => 'Quién regala, quién recibe y qué'],
        ['href' => 'tutoriales.php', 'icono' => 'bi-signpost-2', 'titulo' => 'Tutoriales', 'texto' => 'Recorridos guiados para los usuarios'],
        ['href' => 'navbar_links.php', 'icono' => 'bi-list', 'titulo' => 'Navbar', 'texto' => 'Links del menú y pie de página'],
        ['href' => 'landing_pages.php', 'icono' => 'bi-file-earmark-code', 'titulo' => 'Landing pages', 'texto' => 'Landings HTML y dinámicas de venta'],
        ['href' => 'imagenes.php', 'icono' => 'bi-images', 'titulo' => 'Biblioteca de imágenes', 'texto' => 'Organiza imágenes por carpetas y etiquetas'],
        ['href' => 'badges_ejemplo.php', 'icono' => 'bi-palette', 'titulo' => 'Guía de badges', 'texto' => 'Referencia visual de insignias y colores'],
        ['href' => 'notificaciones_config.php', 'icono' => 'bi-bell', 'titulo' => 'Notificaciones', 'texto' => 'Avisos, difusión y correo masivo segmentado'],
        ['href' => 'email_plantillas.php', 'icono' => 'bi-file-earmark-text', 'titulo' => 'Plantillas de correo', 'texto' => 'Personaliza los correos automáticos'],
        ['href' => 'metricas.php', 'icono' => 'bi-graph-up-arrow', 'titulo' => 'Métricas', 'texto' => 'Ventas por landing, avance, constancia y tráfico web'],
        ['href' => 'reportes.php', 'icono' => 'bi-bar-chart', 'titulo' => 'Reportes', 'texto' => 'Panorama general de la plataforma'],
    ], fn($herramienta) => is_file(__DIR__ . '/' . $herramienta['href'])));
}

// ---------------------------------------------------------------------
// "Herramientas más usadas" (panel/index.php) — cuenta de visitas por
// admin y por sección, para mostrar un atajo personal de las 5 que cada
// admin usa de verdad, sin tocar el catálogo compartido de arriba.
// ---------------------------------------------------------------------

function ra_admin_herramienta_uso_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS admin_herramienta_uso (
            usuario_id INT UNSIGNED NOT NULL,
            href VARCHAR(80) NOT NULL,
            visitas INT UNSIGNED NOT NULL DEFAULT 0,
            ultima_visita DATETIME NOT NULL,
            PRIMARY KEY (usuario_id, href),
            CONSTRAINT fk_admin_herramienta_uso_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios_perfil (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

/**
 * Registra una visita del admin actual a $href (solo si $href es una de las
 * secciones reales del catálogo — los formularios/endpoints auxiliares, ej.
 * "contenido_form.php" o "*_enviar_lote.php", no cuentan como "herramienta").
 * Pensado para llamarse una vez por carga de página desde _header.php.
 */
function ra_admin_herramienta_registrar_visita(mysqli $conn, int $usuarioId, string $href): void
{
    static $hrefsValidos = null;
    if ($hrefsValidos === null) {
        $hrefsValidos = array_column(ra_admin_herramientas(), 'href');
    }
    if (!in_array($href, $hrefsValidos, true)) return;

    ra_admin_herramienta_uso_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        'INSERT INTO admin_herramienta_uso (usuario_id, href, visitas, ultima_visita) VALUES (?, ?, 1, NOW())
         ON DUPLICATE KEY UPDATE visitas = visitas + 1, ultima_visita = NOW()'
    );
    $stmt->bind_param('is', $usuarioId, $href);
    $stmt->execute();
    $stmt->close();
}

/**
 * Las 5 herramientas más visitadas por este admin, ya resueltas contra el
 * catálogo (con icono/título/texto) — si el admin todavía no acumula
 * ninguna visita registrada, devuelve un array vacío (panel/index.php
 * decide entonces no mostrar la sección en vez de mostrarla vacía).
 */
function ra_admin_herramientas_mas_usadas(mysqli $conn, int $usuarioId, int $limite = 5): array
{
    ra_admin_herramienta_uso_asegurar_esquema($conn);
    $stmt = $conn->prepare(
        'SELECT href FROM admin_herramienta_uso WHERE usuario_id = ? ORDER BY visitas DESC, ultima_visita DESC LIMIT ?'
    );
    $stmt->bind_param('ii', $usuarioId, $limite);
    $stmt->execute();
    $hrefsTop = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'href');
    $stmt->close();

    $catalogoPorHref = array_column(ra_admin_herramientas(), null, 'href');
    $resultado = [];
    foreach ($hrefsTop as $href) {
        if (isset($catalogoPorHref[$href])) $resultado[] = $catalogoPorHref[$href];
    }
    return $resultado;
}
