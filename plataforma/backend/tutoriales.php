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
    tutoriales_sembrar($conn);
}

/** Tutoriales iniciales (solo si no existen; después se editan desde el admin). */
function tutoriales_sembrar(mysqli $conn): void
{
    $semillas = [
        'regalo' => [
            'titulo' => 'Cómo regalar un curso o evento', 'pagina' => '', 'audiencia' => 'todos', 'auto' => 0,
            'descripcion' => 'Se lanza desde el aviso de Admin → Regalos (enlace con &tour=regalo en la página del curso o evento).',
            'mensaje_sin_pasos' => 'Por ahora no tienes regalos disponibles en este contenido.',
            'pasos' => [
                ['#btnRegalar', '🎁 Puedes regalar este contenido', 'Con este botón lo compartes con alguien especial: un acceso completo o un descuento, según lo disponible para ti.', '', ''],
                ['#modalRegalarEvento .modal-body', 'Elige qué regalar', 'Cada opción indica cuántos enlaces te quedan disponibles.', 'bottom', '#btnRegalar'],
                ['.pf-btn-generar-regalo', 'Genera tu enlace', 'Al pulsar «Generar enlace» se crea un enlace único para una sola persona. Debajo aparece el botón «Copiar enlace».', 'bottom', ''],
                ['', 'Compártelo', 'Envía el enlace por WhatsApp, correo o como prefieras. Tu invitado lo abre, inicia sesión o crea su cuenta y recibe el regalo. Aquí mismo verás si ya lo aceptó.', '', ''],
            ],
        ],
        'promueve-y-gana' => [
            'titulo' => 'Cómo ganar comisiones con Promueve y gana', 'pagina' => 'panel/dashboard.php?action=comisiones', 'audiencia' => 'todos', 'auto' => 1,
            'descripcion' => 'Recorrido por Promueve y gana: enlace personal, Kit de promotor, enlaces para compartir y cómo cobrar.',
            'aviso_titulo' => '📣 Gana comisiones compartiendo Arjuna', 'aviso_mensaje' => 'Te mostramos en 1 minuto cómo usar tu enlace personal y el Kit de promotor.',
            'mensaje_sin_pasos' => 'Entra a Mi espacio → Promueve y gana para ver el recorrido.',
            'pasos' => [
                ['', '👋 Bienvenido a Promueve y gana', 'Comparte cursos, eventos y productos de Arjuna con tu enlace personal y recibe una comisión por cada compra que llegue por ti.', '', ''],
                ['#comisionesSaldos', 'Tus comisiones', 'Aquí ves lo que ya ganaste: lo disponible para retirar, lo que está en espera y lo que ya se te pagó.', 'bottom', ''],
                ['#comisionesEnlacePersonal', 'Tu enlace personal', 'Este enlace lleva tu código. Quien entre con él y compre en los siguientes días te genera comisión. Cópialo y compártelo donde quieras.', 'bottom', ''],
                ['#kitPromotor', '📣 Kit de promotor', 'Todo listo para compartir cada contenido: mensajes de WhatsApp, imágenes, volante y documentos en PDF con tu QR personal.', '', ''],
                ['#kitFiltros', 'Busca y filtra', 'Filtra por cursos, eventos o productos, o ordena por «Mayor comisión» para ver qué te conviene más.', 'bottom', ''],
                ['#kitLista', 'Abre un kit', 'Pulsa «Abrir kit» en cualquier contenido para ver sus mensajes, imágenes y documentos con tu enlace ya incluido.', '', ''],
                ['#comisionesEnlaces', 'Enlaces para compartir', 'Si solo quieres el enlace de un contenido, cópialo desde aquí: ya lleva tu código.', '', ''],
                ['#comisionesSpei', 'Datos para cobrar', 'Captura tu CLABE para recibir tus pagos por SPEI. Solo se validan cuando pides tu primer retiro.', '', ''],
                ['#comisionesRetiro', 'Solicita tu pago', 'Cuando tu saldo disponible llegue al mínimo, pide tu retiro aquí.', '', ''],
                ['', '¡Listo!', 'Empieza abriendo el kit de un contenido y compartiendo tu primer mensaje. Puedes volver a ver este recorrido cuando quieras desde el botón «Ver recorrido».', '', ''],
            ],
        ],
    ];
    foreach ($semillas as $slug => $t) {
        $s = $conn->prepare('SELECT id FROM tutoriales WHERE slug = ?'); $s->bind_param('s', $slug); $s->execute(); $existe = $s->get_result()->fetch_row(); $s->close();
        if ($existe) continue;
        $avT = $t['aviso_titulo'] ?? ''; $avM = $t['aviso_mensaje'] ?? '';
        $s = $conn->prepare('INSERT INTO tutoriales (slug, titulo, descripcion, pagina, audiencia, auto, activo, aviso_titulo, aviso_mensaje, mensaje_sin_pasos) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?)');
        $s->bind_param('sssssisss', $slug, $t['titulo'], $t['descripcion'], $t['pagina'], $t['audiencia'], $t['auto'], $avT, $avM, $t['mensaje_sin_pasos']);
        $s->execute(); $id = (int) $conn->insert_id; $s->close();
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
    return $p . (str_contains($p, '?') ? '&' : '?') . 'tour=' . rawurlencode((string) $t['slug']);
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
    foreach ($q as $k => $v) if ((string) ($get[$k] ?? '') !== (string) $v) return false;
    return true;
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
