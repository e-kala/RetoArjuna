<?php
// Catalogo unico de secciones administrativas. Lo consumen tanto la barra
// lateral de panel/admin/_nav.php como las tarjetas de panel/index.php; al
// crear una seccion nueva se agrega aqui una sola vez y aparece en ambos
// lugares. Los formularios y endpoints auxiliares no son secciones propias.
function ra_admin_herramientas(): array
{
    return [
        ['href' => 'cursos.php', 'icono' => 'bi-book', 'titulo' => 'Cursos', 'texto' => 'Lecciones, materiales y evaluaciones'],
        ['href' => 'eventos.php', 'icono' => 'bi-calendar-event', 'titulo' => 'Eventos', 'texto' => 'Encuentros en línea y presenciales'],
        ['href' => 'rutas.php', 'icono' => 'bi-signpost-split', 'titulo' => 'Rutas de aprendizaje', 'texto' => 'Recorridos ordenados de cursos y eventos'],
        ['href' => 'quiz_dinamico.php', 'icono' => 'bi-diagram-3', 'titulo' => 'Wizards', 'texto' => 'Formularios guiados con IA para lecciones'],
        ['href' => 'lista_espera_eventos.php', 'icono' => 'bi-envelope-paper', 'titulo' => 'Lista de espera', 'texto' => 'Correos suscritos a próximos eventos'],
        ['href' => 'productos.php', 'icono' => 'bi-shop', 'titulo' => 'Productos', 'texto' => 'Tienda física y digital'],
        ['href' => 'usuarios.php', 'icono' => 'bi-people', 'titulo' => 'Usuarios', 'texto' => 'Cuentas, roles y accesos'],
        ['href' => 'grupos.php', 'icono' => 'bi-people-fill', 'titulo' => 'Grupos', 'texto' => 'Invitaciones y acceso compartido a cursos/eventos'],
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
        ['href' => 'navbar_links.php', 'icono' => 'bi-list', 'titulo' => 'Navbar', 'texto' => 'Links del menú y pie de página'],
        ['href' => 'landing_pages.php', 'icono' => 'bi-file-earmark-code', 'titulo' => 'Landing pages', 'texto' => 'Landings HTML y dinámicas de venta'],
        ['href' => 'imagenes.php', 'icono' => 'bi-images', 'titulo' => 'Biblioteca de imágenes', 'texto' => 'Organiza imágenes por carpetas y etiquetas'],
        ['href' => 'badges_ejemplo.php', 'icono' => 'bi-palette', 'titulo' => 'Guía de badges', 'texto' => 'Referencia visual de insignias y colores'],
        ['href' => 'notificaciones_config.php', 'icono' => 'bi-bell', 'titulo' => 'Notificaciones', 'texto' => 'Avisos y difusión de contenido nuevo'],
        ['href' => 'email_campanas.php', 'icono' => 'bi-envelope-paper-fill', 'titulo' => 'Campañas de correo', 'texto' => 'Correo masivo segmentado por usuario'],
        ['href' => 'email_plantillas.php', 'icono' => 'bi-file-earmark-text', 'titulo' => 'Plantillas de correo', 'texto' => 'Personaliza los correos automáticos'],
        ['href' => 'reportes.php', 'icono' => 'bi-bar-chart', 'titulo' => 'Reportes', 'texto' => 'Panorama general de la plataforma'],
    ];
}
