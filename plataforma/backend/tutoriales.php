<?php
// Tutoriales guiados (recorridos con driver.js) editables desde
// Admin → Tutoriales (panel/admin/tutoriales.php). Cada tutorial tiene una
// lista de pasos (elemento de la página + título + texto) y se lanza:
//  - con ?tour=SLUG en cualquier página (enlace de una notificación o botón),
//  - o solo, la primera vez que la persona entra a su página (si «auto»).
// El motor que los pinta vive en content/_tutoriales.php (incluido desde el
// footer común). Generaliza el recorrido «Cómo regalar» (content/_tour_regalo.php),
// que ahora es el tutorial «regalo» y se puede editar igual que los demás.

const TUTORIAL_AUDIENCIAS = [
    'todos' => 'Todos los usuarios',
    'promotores' => 'Promotores (ya entraron a Promueve y gana)',
    'miembros' => 'Miembros con membresía activa',
    'admins' => 'Solo admins',
];
const TUTORIAL_LADOS = ['' => 'Automático', 'bottom' => 'Abajo', 'top' => 'Arriba', 'left' => 'Izquierda', 'right' => 'Derecha'];

function tutoriales_asegurar_esquema(mysqli $conn): void
{
    static $hecho = false;
    if ($hecho) return;
    $hecho = true;
    $conn->query("CREATE TABLE IF NOT EXISTS tutoriales (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL,
        titulo VARCHAR(160) NOT NULL,
        descripcion VARCHAR(500) NOT NULL DEFAULT '',
        pagina VARCHAR(255) NOT NULL DEFAULT '',
        audiencia VARCHAR(20) NOT NULL DEFAULT 'todos',
        auto TINYINT(1) NOT NULL DEFAULT 0,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        aviso_titulo VARCHAR(160) NOT NULL DEFAULT '',
        aviso_mensaje VARCHAR(300) NOT NULL DEFAULT '',
        mensaje_sin_pasos VARCHAR(300) NOT NULL DEFAULT '',
        updated_by INT UNSIGNED NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_tutorial_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS tutorial_pasos (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        tutorial_id INT UNSIGNED NOT NULL,
        orden SMALLINT NOT NULL DEFAULT 0,
        selector VARCHAR(255) NOT NULL DEFAULT '',
        titulo VARCHAR(160) NOT NULL DEFAULT '',
        descripcion TEXT NULL,
        lado VARCHAR(10) NOT NULL DEFAULT '',
        abrir VARCHAR(255) NOT NULL DEFAULT '',
        KEY idx_tutorial_pasos (tutorial_id, orden),
        CONSTRAINT fk_tutorial_pasos FOREIGN KEY (tutorial_id) REFERENCES tutoriales(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS tutorial_vistos (
        tutorial_id INT UNSIGNED NOT NULL,
        usuario_id INT UNSIGNED NOT NULL,
        completado TINYINT(1) NOT NULL DEFAULT 0,
        visto_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (tutorial_id, usuario_id),
        CONSTRAINT fk_tutorial_vistos FOREIGN KEY (tutorial_id) REFERENCES tutoriales(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach (["cta_texto VARCHAR(80) NOT NULL DEFAULT ''", "cta_destino VARCHAR(255) NOT NULL DEFAULT ''",
              "despues_texto VARCHAR(160) NOT NULL DEFAULT ''", "despues_url VARCHAR(255) NOT NULL DEFAULT ''",
              "semilla_version SMALLINT NOT NULL DEFAULT 0"] as $col) {
        $conn->query('ALTER TABLE tutoriales ADD COLUMN IF NOT EXISTS ' . $col);
    }
    tutoriales_sembrar($conn);
}

/** Tutoriales iniciales (solo si no existen; después se editan desde el admin). */
function tutoriales_sembrar(mysqli $conn): void
{
    $semillas = [
        'regalo' => [
            'version' => 2,
            'titulo' => 'Cómo regalar un curso o evento', 'pagina' => '', 'audiencia' => 'todos', 'auto' => 0,
            'descripcion' => 'Flujo separado: solo se abre desde el aviso «🎁 Puedes regalar…» de Admin → Regalos (enlace con &tour=regalo en la página del curso o evento).',
            'mensaje_sin_pasos' => 'Por ahora no tienes regalos disponibles en este contenido.',
            'despues_texto' => 'También puedes promover contenidos y ganar comisión', 'despues_url' => 'panel/dashboard.php?action=comisiones',
            'pasos' => [
                ['#btnRegalar', '🎁 Puedes regalar este contenido', 'Con este botón lo compartes con alguien especial: un acceso completo o un descuento, según lo disponible para ti.', '', ''],
                ['#modalRegalarEvento .modal-body', 'Elige qué regalar', 'Cada opción indica cuántos enlaces te quedan disponibles.', 'bottom', '#btnRegalar'],
                ['.pf-btn-generar-regalo', 'Genera tu enlace', 'Al pulsar «Generar enlace» se crea un enlace único para una sola persona. Debajo aparece el botón «Copiar enlace».', 'bottom', ''],
                ['', 'Compártelo', 'Envía el enlace por WhatsApp, correo o como prefieras. Tu invitado lo abre, inicia sesión o crea su cuenta y recibe el regalo. Aquí mismo verás si ya lo aceptó.', '', ''],
            ],
        ],
        'promueve-y-gana' => [
            'version' => 3,
            'titulo' => 'Cómo ganar comisiones con Promueve y gana', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'todos', 'auto' => 1,
            'descripcion' => 'Tutorial principal del programa de comisiones: sale solo la primera vez que alguien entra a Promueve y gana (no depende de una notificación).',
            'aviso_titulo' => '📣 Gana comisiones compartiendo Arjuna', 'aviso_mensaje' => 'Te mostramos en 1 minuto cómo usar tu enlace personal y el Kit de promotor.',
            'mensaje_sin_pasos' => 'Entra a Mi espacio → Promueve y gana para ver el recorrido.',
            'cta_texto' => 'Abrir mi primer kit', 'cta_destino' => '#kitLista .pf-kit-item a',
            'pasos' => [
                ['', '👋 Bienvenido a Promueve y gana', 'Gana una comisión por las ventas atribuidas a tu enlace: cuando alguien compra con tu enlace, una parte de la venta es para ti.', '', ''],
                ['#comisionesEnlacePersonal', 'Tu enlace personal', 'Este enlace lleva tu código de promotor. Pulsa <b>Copiar</b> y compártelo donde quieras.', 'bottom', '#pyg-herramientas-tab'],
                ['#kitPromotor', '📣 Kit de promotor', 'Todo listo para compartir cada contenido: mensajes, imágenes, documentos y tu QR personal.', '', '#pyg-herramientas-tab'],
                ['#kitFiltros', 'Cursos, eventos y productos', 'Filtra por tipo, busca por nombre u ordena por «Mayor comisión».', 'bottom', '#pyg-herramientas-tab'],
                ['#kitLista', 'Abre un kit', 'Al pulsar <b>Abrir kit</b> encuentras las pestañas <b>WhatsApp</b>, <b>Imágenes</b> y <b>Documentos</b>, y tu <b>QR</b>, todo con tu enlace ya incluido.', '', '#pyg-herramientas-tab'],
                ['#comisionesEnlaces', 'Enlaces para compartir', 'Si solo necesitas el enlace de un contenido, cópialo desde aquí: ya lleva tu código.', '', '#pyg-herramientas-tab'],
                ['', 'Ya puedes compartir tu primer contenido', 'Abre un kit, elige un mensaje y envíalo por WhatsApp. Cada compra con tu enlace suma a tus comisiones.', '', ''],
            ],
        ],
        'mi-red' => [
            'version' => 2,
            'titulo' => 'Mi red: quién se unió con tu enlace', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'promotores', 'auto' => 0,
            'descripcion' => 'Dónde ver a las personas que se unieron a tu equipo (Mi red → Tu equipo), cómo invitar con tu enlace y cómo invitar por correo a quien ya tiene cuenta.',
            'mensaje_sin_pasos' => 'La sección «Mi red» aún no está disponible en tu cuenta.',
            'pasos' => [
                ['#comisionesRed', '🌱 Tu red', 'Aquí ves tu rango, tus ventas y, sobre todo, <b>a las personas que se unieron contigo</b>.', 'top', '#pyg-red-tab'],
                ['#redInvitaGrupo', '🔗 Tu enlace para invitar', 'Comparte este enlace: quien lo abra verá tu invitación y decide si se une a tu equipo. Pulsa <b>Copiar</b> y envíalo por WhatsApp.', 'bottom', '#pyg-red-tab'],
                ['#redSumarCorreo', '✉️ Invitar por correo', 'Si la persona ya tiene cuenta, escribe el <b>correo exacto</b> con el que se registró y pulsa <b>Invitar</b>. Aquí mismo verás si se envió o por qué no.', 'top', '#pyg-red-tab'],
                ['#redEquipo', '👥 Tu equipo', 'Cada persona que se unió aparece aquí con su nombre, fecha y lo que lleva vendido en el mes.<br><b>Nivel 1</b> = la invitaste tú; <b>nivel 2 y 3</b> = las invitó alguien de tu equipo.', 'top', '#pyg-red-tab'],
            ],
        ],
        'pyg-formacion' => [
            'version' => 3,
            'titulo' => 'Tu orientación y formación', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'promotores', 'auto' => 0,
            'descripcion' => 'Pestaña «Mi formación»: la orientación básica que registra un(a) promotor(a) certificado(a) y la formación continua siguiendo a otros promotores.',
            'mensaje_sin_pasos' => 'La sección «Mi formación» aún no está disponible en tu cuenta.',
            'pasos' => [
                ['#comisionesOrientacion', '🎓 Tu orientación básica', 'Una sola lista: cada tema es un tutorial que te lleva paso a paso por la plataforma. Se marca con ✓ al terminarlo y puedes repetirlo.', 'top', '#pyg-formacion-tab'],
                ['#comisionesOrientacion .list-group', '📖 Empieza por el primero', 'Pulsa <b>Empezar</b> en cada fila. Debajo de cada tema ves si ya lo validaste con un(a) promotor(a) certificado(a).', 'top', '#pyg-formacion-tab'],
                ['#comisionesFormacion', '🤝 Formación continua', 'Sigue a los promotores de quienes quieras aprender (puedes seguir a varios). Es voluntario: seguir a alguien no cambia tu equipo ni tus comisiones.', 'top', '#pyg-formacion-tab'],
            ],
        ],
        'pyg-regalos' => [
            'version' => 1,
            'titulo' => 'Cómo regalar y compartir con respeto', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'promotores', 'auto' => 0,
            'descripcion' => 'Tema 3 de la orientación básica: dónde están tus regalos habilitados y las reglas para regalar.',
            'mensaje_sin_pasos' => 'La sección de regalos aún no está disponible en tu cuenta.',
            'pasos' => [
                ['', '🎁 Regalar con respeto', 'Como promotor(a) activo(a) puedes regalar los contenidos que tengan regalos habilitados, dentro de los cupos disponibles, aunque no los hayas adquirido.', '', ''],
                ['#comisionesRegalos', 'Tus regalos habilitados', 'Aquí ves cada contenido que puedes regalar y cuántos accesos o descuentos te quedan. Pulsa <b>🎁 Regalar</b> para generar un enlace único para una persona.', 'top', '#pyg-herramientas-tab'],
                ['', 'Lo importante', 'Generar un regalo <b>no da comisión</b>: no la prometas. Si la persona acepta y después compra algo elegible, la venta puede beneficiarte según el origen y el plan.', '', ''],
            ],
        ],
        'pyg-referir' => [
            'version' => 1,
            'titulo' => 'Formas de referir y sumar a tu equipo', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'promotores', 'auto' => 0,
            'descripcion' => 'Todas las maneras en que un(a) promotor(a) puede referir a alguien (cliente) o sumarlo a su red de promotores: enlace, kit, regalos, cartera, enlace de invitación, invitación por correo, registrar a una persona y ventas sin enlace.',
            'mensaje_sin_pasos' => 'Estas herramientas aún no están disponibles en tu cuenta.',
            'pasos' => [
                ['', '🤝 Formas de referir', 'Hay dos cosas distintas:<br>• <b>Referir a un cliente</b>: alguien que compra por ti; sus compras elegibles te dan comisión.<br>• <b>Sumar a tu equipo</b>: alguien que también será promotor(a) en tu red.<br>Te mostramos cada camino.', '', ''],
                ['#comisionesEnlacePersonal', '1. Tu enlace personal', 'La forma más directa de referir: quien compra entrando por este enlace queda atribuido a ti. Cópialo y compártelo donde quieras.', 'bottom', '#pyg-herramientas-tab'],
                ['#kitPromotor', '2. Kit de promotor', 'Mensajes de WhatsApp, imágenes, volantes y tu QR para cada contenido, <b>con tu enlace ya incluido</b>.', 'top', '#pyg-herramientas-tab'],
                ['#comisionesEnlaces', '3. Enlace de un contenido', 'Si quieres recomendar un curso o evento en particular, copia aquí su enlace: ya lleva tu código.', 'top', '#pyg-herramientas-tab'],
                ['#comisionesRegalos', '4. Regalar', 'Regala un acceso o un descuento a alguien especial. El regalo no da comisión, pero la persona queda ligada a ti para sus compras elegibles futuras.', 'top', '#pyg-herramientas-tab'],
                ['#comisionesCartera', '5. Tu cartera de clientes', 'Aquí ves a quienes conocieron Arjuna por ti. Si después compran sin tu enlace, la venta sigue siendo tuya mientras tu cuenta esté activa.', 'top', '#pyg-herramientas-tab'],
                ['#redInvitaGrupo', '6. Enlace para invitar a tu equipo', 'Para sumar <b>promotores</b> a tu red: quien abra este enlace verá tu invitación y decide si se une a tu equipo.', 'bottom', '#pyg-red-tab'],
                ['#redSumarCorreo', '7. Invitar por correo', 'Si la persona ya tiene cuenta, escribe su <b>correo exacto</b> y pulsa <b>Invitar</b>. Le llega un aviso y ella acepta o no. Aquí mismo ves si se envió.', 'top', '#pyg-red-tab'],
                ['#pygRegistrar', '8. Registrar a una persona', 'Si alguien te pide ayuda, crea su cuenta tú. Elige <b>Consumidor(a)</b> (queda en tu cartera) o <b>Promotor(a)</b> (entra de inmediato a tu equipo y solo acepta los términos). Necesitas su autorización.', 'top', '#pyg-red-tab'],
                ['#pygVentaSinEnlace', '9. ¿Te compraron sin tu enlace?', 'Si alguien compró por tu recomendación pero sin usar tu enlace, pide aquí que te asignemos la venta; el equipo la revisa.', 'top', '#pyg-ganancias-tab'],
                ['', '✅ En resumen', '<b>Clientes</b>: enlace, kit, enlaces de contenido, regalos y cartera.<br><b>Equipo</b>: enlace de invitación, invitación por correo y registrar como promotor(a).<br>Siempre con el consentimiento de la persona y sin prometer resultados.', '', ''],
            ],
        ],
        'pyg-ganancias' => [
            'version' => 1,
            'titulo' => 'Tus ganancias y cómo cobrarlas', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=!', 'audiencia' => 'promotores', 'auto' => 0,
            'descripcion' => 'Pestaña «Ganancias»: saldos, datos bancarios, solicitar pago e historial de comisiones.',
            'mensaje_sin_pasos' => 'La sección «Ganancias» aún no está disponible en tu cuenta.',
            'pasos' => [
                ['#comisionesSaldos', '💰 Tus saldos', '<b>En espera</b>: comisiones recientes que aún no se liberan. <b>Disponible</b>: lo que ya puedes cobrar. <b>Solicitado</b> y <b>Pagado</b>: tus retiros.', 'bottom', '#pyg-ganancias-tab'],
                ['#comisionesSpei', '🏦 Tus datos bancarios', 'Registra titular, banco y CLABE para recibir tus pagos por SPEI. Se guardan cifrados.', 'top', '#pyg-ganancias-tab'],
                ['#comisionesRetiro', '📤 Solicitar pago', 'Cuando tu saldo disponible llegue al mínimo, solicita tu pago aquí.', 'top', '#pyg-ganancias-tab'],
                ['#comisionesMovimientos', '🧾 Tus comisiones', 'Cada venta atribuida a tu enlace aparece aquí con su porcentaje, su comisión y su estado.', 'top', '#pyg-ganancias-tab'],
                ['#comisionesAyuda', '❓ ¿Dudas?', 'Aquí se explica el camino de una comisión, los plazos y los retiros.', 'top', '#pyg-ganancias-tab'],
            ],
        ],
        'otorgar-acceso' => [
            'version' => 2,
            'titulo' => 'Dar acceso gratis a un curso o evento', 'pagina' => 'panel/admin/usuarios.php', 'audiencia' => 'admins', 'auto' => 0,
            'descripcion' => 'Para el equipo admin: cómo otorgar sin cobro un curso o evento a una persona desde Admin → Usuarios (botón «Dar acceso»), y qué hacer con productos de la tienda (cupón del 100 %).',
            'pasos' => [
                ['', '🎁 Dar acceso gratis', 'Desde aquí le das a una persona un curso o evento <b>sin que pague</b>. Le aparece de inmediato en su espacio.', '', ''],
                ['#usuariosBuscar', '1. Busca a la persona', 'Escribe su <b>usuario o correo</b> y pulsa <b>Buscar</b>.', 'bottom', ''],
                ['[data-tour="opciones"]', '2. Pulsa «Opciones»', 'En la fila de esa persona pulsa <b>Opciones</b>: ahí están todas sus acciones (rol, membresía, accesos, contraseña).', 'left', ''],
                ['#usuarioOpcionesModal [data-tour="dar-acceso"]', '3. «Dar acceso a curso o evento»', 'Pulsa este botón. (Para una membresía usa <b>Otorgar membresía</b>, aquí mismo.)', 'bottom', '[data-tour="opciones"]'],
                ['#amBusca', '4. Elige el curso o evento', 'Escribe parte del título y <b>elige una opción de la lista</b> (dice «Curso:» o «Evento:»).', 'bottom', '#usuarioOpcionesModal [data-tour="dar-acceso"]'],
                ['#amNotificar', '5. ¿Le avisamos?', 'Déjalo encendido para que le llegue un correo avisando que ya tiene acceso.', 'bottom', ''],
                ['#accesoModal .btn-success', '6. Otorgar acceso', 'Pulsa <b>Otorgar acceso</b> y listo: no se registra como venta ni cuenta como ingreso.', 'top', ''],
                ['', '🛍️ ¿Es un producto de la tienda?', 'Los productos no se otorgan aquí. Crea un cupón en <b>Admin → Cupones</b>: descuento de <b>100 %</b>, que aplique solo a ese producto y de <b>un solo uso</b>. Envíale el código: lo usa al comprar y le sale gratis.', '', ''],
            ],
        ],
        'kit-promotor' => [
            'version' => 1,
            'titulo' => 'Tu kit de promotor', 'pagina' => 'panel/dashboard.php?action=comisiones&kit=*', 'audiencia' => 'todos', 'auto' => 1,
            'descripcion' => 'Tutorial contextual: sale la primera vez que se abre un kit. Usa los datos del contenido abierto ({contenido}, {comision}).',
            'mensaje_sin_pasos' => 'Abre el kit de un contenido para ver este recorrido.',
            'pasos' => [
                ['', 'Kit de «{contenido}»', 'Aquí tienes todo para promover <b>{contenido}</b>. Cada compra con tu enlace te da <b>{comision}</b> de comisión.', '', ''],
                ['#kitComision', 'Comisión aplicable', 'Por cada venta de {contenido} atribuida a tu enlace ganas <b>{comision}</b>.', 'bottom', ''],
                ['#kitVistaPrevia', 'Mensaje listo para WhatsApp', 'Elige el tipo de mensaje y, si quieres, agrega un saludo. Ya incluye tu enlace; pulsa <b>Enviar por WhatsApp</b>.', '', 'button[data-bs-target="#kitTabWhatsapp"]'],
                ['#kitGeneradas', 'Imágenes generadas', 'Historia y post hechos con la información de {contenido} y tu QR. Descárgalos o compártelos.', '', 'button[data-bs-target="#kitTabImagenes"]'],
                ['#kitVolante', 'Volante PDF', 'Un volante imprimible de {contenido} con tu QR y tu nombre. Ábrelo y guárdalo como PDF.', 'bottom', 'button[data-bs-target="#kitTabDocumentos"]'],
                ['#kitPiezaQr', 'Tu QR', 'Tu código QR personal: quien lo escanee llega a {contenido} con tu código de promotor.', '', 'button[data-bs-target="#kitTabImagenes"]'],
                ['#kitEnlace', 'Tu enlace personalizado', 'Este es el enlace de {contenido} con tu código (<code>ref</code>). Cópialo con <b>Copiar mi enlace</b>.', 'bottom', ''],
            ],
        ],
    ];
    foreach ($semillas as $slug => $t) {
        $s = $conn->prepare('SELECT id, semilla_version, updated_by FROM tutoriales WHERE slug = ?'); $s->bind_param('s', $slug); $s->execute(); $existe = $s->get_result()->fetch_assoc(); $s->close();
        // Ya existe: solo se actualiza si nadie lo ha editado en el admin y hay versión nueva.
        if ($existe && ((int) $existe['semilla_version'] >= $t['version'] || $existe['updated_by'] !== null)) continue;
        $c = ['titulo' => $t['titulo'], 'descripcion' => $t['descripcion'], 'pagina' => $t['pagina'], 'audiencia' => $t['audiencia'], 'auto' => (int) $t['auto'],
            'aviso_titulo' => $t['aviso_titulo'] ?? '', 'aviso_mensaje' => $t['aviso_mensaje'] ?? '', 'mensaje_sin_pasos' => $t['mensaje_sin_pasos'] ?? '',
            'cta_texto' => $t['cta_texto'] ?? '', 'cta_destino' => $t['cta_destino'] ?? '', 'despues_texto' => $t['despues_texto'] ?? '', 'despues_url' => $t['despues_url'] ?? '', 'semilla_version' => (int) $t['version']];
        if ($existe) {
            $id = (int) $existe['id'];
            $s = $conn->prepare('UPDATE tutoriales SET titulo=?, descripcion=?, pagina=?, audiencia=?, auto=?, aviso_titulo=?, aviso_mensaje=?, mensaje_sin_pasos=?, cta_texto=?, cta_destino=?, despues_texto=?, despues_url=?, semilla_version=? WHERE id=?');
            $s->bind_param('ssssisssssssii', $c['titulo'], $c['descripcion'], $c['pagina'], $c['audiencia'], $c['auto'], $c['aviso_titulo'], $c['aviso_mensaje'], $c['mensaje_sin_pasos'], $c['cta_texto'], $c['cta_destino'], $c['despues_texto'], $c['despues_url'], $c['semilla_version'], $id);
        } else {
            $s = $conn->prepare('INSERT INTO tutoriales (slug, titulo, descripcion, pagina, audiencia, auto, activo, aviso_titulo, aviso_mensaje, mensaje_sin_pasos, cta_texto, cta_destino, despues_texto, despues_url, semilla_version) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?)');
            $s->bind_param('sssssisssssssi', $slug, $c['titulo'], $c['descripcion'], $c['pagina'], $c['audiencia'], $c['auto'], $c['aviso_titulo'], $c['aviso_mensaje'], $c['mensaje_sin_pasos'], $c['cta_texto'], $c['cta_destino'], $c['despues_texto'], $c['despues_url'], $c['semilla_version']);
        }
        $s->execute(); $id = $existe ? (int) $existe['id'] : (int) $conn->insert_id; $s->close();
        tutorial_guardar_pasos($conn, $id, array_map(fn($p) => ['selector' => $p[0], 'titulo' => $p[1], 'descripcion' => $p[2], 'lado' => $p[3], 'abrir' => $p[4]], $t['pasos']));
    }
}

function tutoriales_listar(mysqli $conn): array
{
    return $conn->query('SELECT t.*, (SELECT COUNT(*) FROM tutorial_pasos p WHERE p.tutorial_id = t.id) pasos,
        (SELECT COUNT(*) FROM tutorial_vistos v WHERE v.tutorial_id = t.id) vistos,
        (SELECT COUNT(*) FROM tutorial_vistos v WHERE v.tutorial_id = t.id AND v.completado = 1) completados
        FROM tutoriales t ORDER BY t.activo DESC, t.titulo')->fetch_all(MYSQLI_ASSOC);
}

function tutorial_por_slug(mysqli $conn, string $slug): ?array
{
    $s = $conn->prepare('SELECT * FROM tutoriales WHERE slug = ?'); $s->bind_param('s', $slug); $s->execute(); $t = $s->get_result()->fetch_assoc(); $s->close();
    return $t ?: null;
}

function tutorial_por_id(mysqli $conn, int $id): ?array
{
    $s = $conn->prepare('SELECT * FROM tutoriales WHERE id = ?'); $s->bind_param('i', $id); $s->execute(); $t = $s->get_result()->fetch_assoc(); $s->close();
    return $t ?: null;
}

function tutorial_pasos(mysqli $conn, int $tutorialId): array
{
    $s = $conn->prepare('SELECT selector, titulo, descripcion, lado, abrir FROM tutorial_pasos WHERE tutorial_id = ? ORDER BY orden, id');
    $s->bind_param('i', $tutorialId); $s->execute(); $f = $s->get_result()->fetch_all(MYSQLI_ASSOC); $s->close();
    return $f;
}

/** Reemplaza todos los pasos (en el orden recibido). */
function tutorial_guardar_pasos(mysqli $conn, int $tutorialId, array $pasos): void
{
    $s = $conn->prepare('DELETE FROM tutorial_pasos WHERE tutorial_id = ?'); $s->bind_param('i', $tutorialId); $s->execute(); $s->close();
    $s = $conn->prepare('INSERT INTO tutorial_pasos (tutorial_id, orden, selector, titulo, descripcion, lado, abrir) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $orden = 0;
    foreach ($pasos as $p) {
        $sel = trim(mb_substr((string) ($p['selector'] ?? ''), 0, 255));
        $tit = trim(mb_substr((string) ($p['titulo'] ?? ''), 0, 160));
        $desc = trim(mb_substr((string) ($p['descripcion'] ?? ''), 0, 2000));
        if ($tit === '' && $desc === '') continue;
        $lado = array_key_exists($p['lado'] ?? '', TUTORIAL_LADOS) ? (string) $p['lado'] : '';
        $abrir = trim(mb_substr((string) ($p['abrir'] ?? ''), 0, 255));
        $orden += 10;
        $s->bind_param('iisssss', $tutorialId, $orden, $sel, $tit, $desc, $lado, $abrir);
        $s->execute();
    }
    $s->close();
}

/** Texto del paso: HTML básico permitido (negritas, cursivas, saltos, enlaces). */
function tutorial_html_paso(string $t): string
{
    $t = strip_tags($t, '<b><strong><i><em><br><a><u><ul><ol><li><p>');
    $t = preg_replace('~\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $t);
    $t = preg_replace('~href\s*=\s*(["\'])\s*javascript:[^"\']*\1~i', 'href="#"', $t);
    return nl2br($t, false);
}

/** Enlace (relativo a plataforma/) que abre la página del tutorial y lo lanza. */
function tutorial_enlace(array $t): string
{
    $p = trim((string) $t['pagina']);
    if ($p === '') return '';
    $partes = parse_url($p);
    parse_str((string) ($partes['query'] ?? ''), $q);
    if (in_array('*', $q, true)) return ''; // depende de qué se abra (p. ej. un kit): no hay un enlace único
    $q = array_filter($q, fn($v) => $v !== '!');
    $q['tour'] = (string) $t['slug'];
    return ltrim((string) ($partes['path'] ?? ''), '/') . '?' . http_build_query($q);
}

/** Normaliza lo que el admin pega como página: URL completa, /plataforma/… o relativa. */
function tutorial_normalizar_pagina(string $p): string
{
    $p = trim($p);
    if ($p === '') return '';
    $p = preg_replace('~^https?://[^/]+~i', '', $p);
    $base = rtrim(BASE_URL, '/');
    if ($base !== '' && str_starts_with($p, $base . '/')) $p = substr($p, strlen($base) + 1);
    $p = ltrim($p, '/');
    $p = preg_replace('~([?&])(tour|tour_previa|tour_elegir)=[^&]*&?~', '$1', $p);
    return rtrim($p, '?&');
}

/** ¿La página actual (ruta relativa a plataforma + $_GET) es la del tutorial? */
function tutorial_coincide_pagina(string $pagina, string $rutaActual, array $get): bool
{
    if ($pagina === '') return false;
    $partes = parse_url($pagina);
    if (ltrim((string) ($partes['path'] ?? ''), '/') !== ltrim($rutaActual, '/')) return false;
    parse_str((string) ($partes['query'] ?? ''), $q);
    foreach ($q as $k => $v) {
        $actual = (string) ($get[$k] ?? '');
        if ($v === '*') { if ($actual === '') return false; continue; }   // cualquier valor
        if ($v === '!') { if ($actual !== '') return false; continue; }   // que NO esté
        if ($actual !== (string) $v) return false;
    }
    return true;
}

/**
 * Enlace completo (con dominio) para mandar a las personas y que se les abra
 * el recorrido. $pagina = una URL concreta pegada por el admin; vacía = el
 * patrón del tutorial. Devuelve '' si no se puede armar: sin página, o un patrón con «*»
 * (p. ej. kit=*), que necesita la URL de una página concreta.
 * Páginas del panel (piden sesión): pasa por el ingreso con volver=, así llega
 * al recorrido tenga o no sesión abierta (FLUJO_SESION_REDIRECCIONES.md). Las
 * públicas van directo, sin obligar a entrar.
 */
function tutorial_enlace_compartir(array $t, string $pagina = ''): string
{
    $pagina = preg_replace('~([?&])sesion=[^&]*&?~', '$1', tutorial_normalizar_pagina($pagina !== '' ? $pagina : (string) $t['pagina']));
    $destino = tutorial_enlace(['slug' => (string) $t['slug'], 'pagina' => rtrim((string) $pagina, '?&')]);
    if ($destino === '') return '';
    $sitio = rtrim(SITE_URL, '/');
    // Públicas y del admin van directo: tras el ingreso un admin siempre cae en panel/index.php
    // (FLUJO_SESION_REDIRECCIONES.md), así que pasar por volver= no lo llevaría al recorrido.
    if (!str_starts_with($destino, 'panel/') || str_starts_with($destino, 'panel/admin/')) return $sitio . '/' . $destino;
    return $sitio . '/index.php?action=ingreso&volver=' . rawurlencode(rtrim(BASE_URL, '/') . '/' . $destino);
}

function tutorial_usuario_en_audiencia(mysqli $conn, string $audiencia, ?array $usuario): bool
{
    if ($audiencia === 'todos') return true;
    if (!$usuario) return false;
    if ($audiencia === 'admins') return ($usuario['rol'] ?? '') === 'admin';
    return in_array((int) $usuario['id'], tutorial_audiencia_ids($conn, $audiencia), true);
}

/** IDs de usuarios de una audiencia (para el aviso). */
function tutorial_audiencia_ids(mysqli $conn, string $audiencia): array
{
    $sql = match ($audiencia) {
        'promotores' => "SELECT usuario_id id FROM comision_promotores WHERE estado = 'activo'",
        'miembros' => 'SELECT DISTINCT usuario_id id FROM membresia_suscripciones',
        'admins' => "SELECT id FROM usuarios_perfil WHERE rol = 'admin'",
        default => 'SELECT id FROM usuarios_perfil',
    };
    try { $r = $conn->query($sql); } catch (Throwable $e) { return []; }
    $ids = $r ? array_map('intval', array_column($r->fetch_all(MYSQLI_ASSOC), 'id')) : [];
    // Miembros: la regla oficial de acceso (incluye gracia y modo prueba).
    if ($audiencia === 'miembros') $ids = array_values(array_filter($ids, fn($id) => usuario_tiene_membresia_activa($id)));
    return $ids;
}

/**
 * Aviso por notificación con el enlace que lanza el tutorial. No repite a
 * quien ya lo recibió (mismo enlace). Con $enviar = false solo cuenta.
 */
function tutorial_avisar(mysqli $conn, array $t, bool $enviar = false): array
{
    $enlace = tutorial_enlace($t);
    if ($enlace === '') return ['audiencia' => 0, 'ya_avisados' => 0, 'enviados' => 0];
    $ids = tutorial_audiencia_ids($conn, (string) $t['audiencia']);
    $s = $conn->prepare("SELECT DISTINCT usuario_id FROM notificaciones WHERE tipo = 'aviso_admin' AND enlace = ?");
    $s->bind_param('s', $enlace); $s->execute();
    $ya = array_flip(array_map('intval', array_column($s->get_result()->fetch_all(MYSQLI_ASSOC), 'usuario_id'))); $s->close();
    $pendientes = array_values(array_filter($ids, fn($id) => !isset($ya[$id])));
    $enviados = 0;
    if ($enviar && function_exists('notificacion_crear')) {
        $titulo = trim((string) $t['aviso_titulo']) ?: ('Guía: ' . $t['titulo']);
        $mensaje = trim((string) $t['aviso_mensaje']) ?: 'Te mostramos paso a paso cómo hacerlo.';
        foreach ($pendientes as $uid) { notificacion_crear($uid, 'aviso_admin', $titulo, $mensaje, $enlace); $enviados++; }
    }
    return ['audiencia' => count($ids), 'ya_avisados' => count($ids) - count($pendientes), 'enviados' => $enviados];
}

function tutorial_marcar_visto(mysqli $conn, int $tutorialId, int $usuarioId, bool $completado): void
{
    $c = $completado ? 1 : 0;
    $s = $conn->prepare('INSERT INTO tutorial_vistos (tutorial_id, usuario_id, completado) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE completado = GREATEST(completado, VALUES(completado))');
    $s->bind_param('iii', $tutorialId, $usuarioId, $c); $s->execute(); $s->close();
}

function tutorial_visto(mysqli $conn, int $tutorialId, int $usuarioId): bool
{
    $s = $conn->prepare('SELECT 1 FROM tutorial_vistos WHERE tutorial_id = ? AND usuario_id = ?');
    $s->bind_param('ii', $tutorialId, $usuarioId); $s->execute(); $v = (bool) $s->get_result()->fetch_row(); $s->close();
    return $v;
}

/** Tutoriales «auto» de la página actual que esta persona aún no ha visto. */
function tutorial_auto_pendiente(mysqli $conn, ?array $usuario, string $rutaActual, array $get): ?array
{
    if (!$usuario) return null;
    foreach ($conn->query('SELECT * FROM tutoriales WHERE activo = 1 AND auto = 1 AND pagina <> ""')->fetch_all(MYSQLI_ASSOC) as $t) {
        if (!tutorial_coincide_pagina((string) $t['pagina'], $rutaActual, $get)) continue;
        if (!tutorial_usuario_en_audiencia($conn, (string) $t['audiencia'], $usuario)) continue;
        if (tutorial_visto($conn, (int) $t['id'], (int) $usuario['id'])) continue;
        return $t;
    }
    return null;
}

/** Destino de CTA/enlace: URL relativa a plataforma/ → ruta absoluta; selector o URL completa se dejan igual. */
function tutorial_destino_absoluto(string $d): string
{
    $d = trim($d);
    if ($d === '' || preg_match('~^(https?:)?/~i', $d) || !preg_match('~^[a-z0-9_./-]+\.php~i', $d)) return $d;
    return rtrim(BASE_URL, '/') . '/' . ltrim($d, '/');
}

/** URL absoluta que abre el tutorial (por slug) en su página, o '' si no existe/está inactivo o depende de un kit. */
function tutorial_url_slug(mysqli $conn, string $slug): string
{
    try { tutoriales_asegurar_esquema($conn); $t = tutorial_por_slug($conn, $slug); } catch (Throwable $e) { return ''; }
    if (!$t || !(int) $t['activo']) return '';
    $e = tutorial_enlace($t);
    return $e === '' ? '' : tutorial_destino_absoluto($e);
}
