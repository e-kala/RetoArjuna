<?php
// Helper central de sesión/roles para toda la plataforma. usuarios_perfil es la
// fuente de verdad de identidad (usuario/correo/contraseña/Google). Cualquier
// página que necesite saber quién está logueado o proteger una ruta debe incluir
// este archivo en vez de leer $_SESSION directamente.

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/grupos.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_campanas_segmentos.php';
require_once __DIR__ . '/notificaciones.php';
require_once __DIR__ . '/notificaciones_programadas.php';
require_once __DIR__ . '/notificaciones.php';
require_once __DIR__ . '/perfiles.php';
require_once __DIR__ . '/calificaciones.php';
require_once __DIR__ . '/regalos.php';
require_once __DIR__ . '/metricas.php';
require_once __DIR__ . '/sesion_app.php';

/**
 * Detecta la app Android oficial. Centralizarlo evita que cada layout use una
 * regla distinta y permite aplicar una interfaz táctil sin afectar la web.
 */
function es_app_android(): bool
{
    static $resultado = null;
    if ($resultado !== null) return $resultado;
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $requestedWith = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $resultado = strcasecmp($requestedWith, 'mx.arjuna.miapp') === 0
        || stripos($ua, 'AcademiaArjunaApp/') !== false
        || (stripos($ua, 'Android') !== false && stripos($ua, '; wv)') !== false);
    return $resultado;
}

/**
 * La app Android abre por sí misma WhatsApp, tel:, mailto: e intent: desde la 1.3
 * (MainActivity.kt). Las 1.0–1.2 no: ahí se carga assets/app_enlaces_externos.js.
 */
function app_android_abre_externos(): bool
{
    if (!preg_match('#AcademiaArjunaApp/(\d+)\.(\d+)#', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $m)) return false;
    return ((int) $m[1] * 1000 + (int) $m[2]) >= 1003;
}

/*
 * Versión vigente de la app Android = la del APK en plataforma/downloads/academia-arjuna.apk.
 * AL SUBIR UN APK NUEVO, CAMBIAR SOLO ESTE NÚMERO: con eso
 *   - content/app_android.php muestra la versión nueva,
 *   - la app vieja muestra el aviso «Hay una versión nueva» (content/navbar.php),
 *   - backend/app_actualizacion.php manda UNA push a cada dispositivo con versión anterior.
 */
if (!defined('APP_ANDROID_VERSION')) define('APP_ANDROID_VERSION', '1.4');

/** Versión de la app que hace la petición; null si no es la app. La 1.0 no la manda en el UA. */
function app_android_version(): ?string
{
    if (!es_app_android()) return null;
    return preg_match('#AcademiaArjunaApp/([0-9][0-9.]*)#', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), $m) ? $m[1] : '1.0';
}

function app_android_desactualizada(): bool
{
    $v = app_android_version();
    return $v !== null && version_compare($v, APP_ANDROID_VERSION, '<');
}

/**
 * Enlace para bajar el APK. Fuera de la app: el archivo directo. Dentro de la app (1.2+):
 * la PÁGINA de descarga con «?google_app=1», que la app abre en el navegador; ahí el botón
 * baja el archivo con la descarga normal del celular (aviso «Abrir» → instalar).
 * No se manda el .apk directo al navegador: se quedaba en una pestaña negra sin ofrecer
 * instalar (reporte 2026-12-10). El WebView de la app no descarga archivos.
 */
function app_android_url_descarga(): string
{
    return es_app_android()
        ? BASE_URL . '/index.php?action=app&desde_app=1&google_app=1'
        : BASE_URL . '/downloads/academia-arjuna.apk';
}

/**
 * Convierte cualquier formato de URL de YouTube (watch?v=, youtu.be/, shorts/,
 * live/) a su URL de embed (la única que YouTube permite cargar dentro de un
 * <iframe> — cualquier otro formato es rechazado por su X-Frame-Options). Si la
 * URL ya es de embed, o no es de YouTube (p.ej. otro proveedor de video, o una
 * ruta a PDF), se devuelve sin cambios.
 */
function normalizar_url_youtube(string $url): string
{
    $url = trim($url);
    if ($url === '' || stripos($url, 'youtube.com/embed/') !== false) {
        return $url;
    }

    $videoId = null;
    if (preg_match('~youtu\.be/([a-zA-Z0-9_-]{6,})~i', $url, $m)) {
        $videoId = $m[1];
    } elseif (preg_match('~youtube\.com/(?:watch\?v=|shorts/|live/)([a-zA-Z0-9_-]{6,})~i', $url, $m)) {
        $videoId = $m[1];
    }

    return $videoId ? 'https://www.youtube.com/embed/' . $videoId : $url;
}

/**
 * Arranca la sesión de la plataforma para un usuario ya autenticado (contraseña
 * verificada o Google ya validado). Único punto de entrada a la sesión.
 */
function login_user(int $usuarioPerfilId): void
{
    global $conn;

    $stmt = $conn->prepare(
        'SELECT id, rol, es_prueba, avatar_cache, username_cache, email_cache, email_verificado_at FROM usuarios_perfil WHERE id = ?'
    );
    $stmt->bind_param('i', $usuarioPerfilId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return;
    }

    if ($row['rol'] === 'admin' || (int) $row['es_prueba'] === 1) {
        try {
            require_once __DIR__ . '/analitica.php';
            $sitio = analitica_sitio();
            analitica_olvidar($conn, $sitio, analitica_visitante($sitio), (int) $row['id']);
            analitica_marcar_exclusion();
        } catch (Throwable $e) {
            // Entrar no depende de la medición.
        }
    }

    session_regenerate_id(true);
    $_SESSION['login'] = true;
    $_SESSION['usuario_perfil_id'] = (int) $row['id'];
    $_SESSION['rol'] = $row['rol'];
    $_SESSION['es_prueba'] = (int) $row['es_prueba'];
    $_SESSION['username'] = $row['username_cache'];
    $_SESSION['email'] = $row['email_cache'];
    $_SESSION['avatar'] = $row['avatar_cache'];
    $_SESSION['email_verificado'] = $row['email_verificado_at'] !== null;

    // Para el panel de inactividad (panel/admin/inactividad.php) — un solo
    // punto de entrada (login_user() cubre login nativo y Google OAuth por
    // igual, ver ingreso_back.php/google_auth.php), así que no hace falta
    // duplicar este UPDATE en cada flujo de login.
    $stmtLogin = $conn->prepare('UPDATE usuarios_perfil SET ultimo_login = NOW() WHERE id = ?');
    $stmtLogin->bind_param('i', $usuarioPerfilId);
    $stmtLogin->execute();
    $stmtLogin->close();
}

/**
 * Valida una URL de "volver" recibida del cliente (login, registro, Google)
 * — solo se acepta una ruta relativa al propio sitio, nunca un valor que
 * pueda mandar a otro dominio (open redirect). Devuelve '' si no es válida.
 * Mismo criterio que ya usaba panel/admin/stripe_modo_prueba.php para su
 * propio "volver" — centralizado aquí para no repetir la validación en cada
 * punto que la necesite.
 *
 * También rechaza un volver que apunte de regreso a login/registro: el
 * navbar arma sus botones "Iniciar sesión"/"Crear Cuenta" con
 * volver=<URL actual> (ver navbar.php), y ese navbar también se muestra en
 * la propia página de login — sin este filtro, entrar directo a
 * ?action=ingreso y usar ese botón (o recargar esa URL ya con el volver
 * puesto) hacía que, tras autenticarse, se regresara al mismo formulario de
 * login en vez de al panel/dashboard.
 *
 * Mismo criterio para la landing de mercadeo (index.php en la raíz del
 * sitio, fuera de plataforma/ — reto-arjuna.html/asesoria.html/etc. también
 * cargan este navbar): si alguien inicia sesión desde ahí, quiere entrar a
 * su cuenta, no quedarse viendo la misma landing — sin este filtro,
 * `redirect_post_login()` regresaba ahí en vez de mandar al panel.
 */
function volver_validado(string $volver): string
{
    $volver = trim($volver);
    if ($volver === '' || $volver[0] !== '/' || str_starts_with($volver, '//') || str_contains($volver, '://')) {
        return '';
    }
    $path = (string) (parse_url($volver, PHP_URL_PATH) ?? '');
    $raizSitio = rtrim(dirname(BASE_URL), '/');
    if ($path === $raizSitio . '/index.php' || $path === $raizSitio . '/' || $path === $raizSitio) {
        return '';
    }
    // Lo mismo con las direcciones cortas de login/registro (/ingresar,
    // /registro): sin esto vuelve el bucle ingreso↔registro (robot de Meta, 2026-12-15).
    if (in_array(rtrim($path, '/'), [$raizSitio . '/ingresar', $raizSitio . '/registro'], true)) {
        return '';
    }
    $query = (string) (parse_url($volver, PHP_URL_QUERY) ?? '');
    parse_str($query, $params);
    if (in_array($params['action'] ?? '', ['ingreso', 'registro'], true)) {
        return '';
    }
    return $volver;
}

/**
 * A dónde mandar a alguien justo después de autenticarse (login nativo,
 * registro o Google). Un admin SIEMPRE va al panel administrativo
 * (panel/index.php), sin excepción — ignora $volver incluso si venía de un
 * curso/evento público, porque un admin entra a administrar, no a comprar.
 * Para cualquier otro rol, si viene un $volver válido (la página desde la
 * que pidió iniciar sesión/registrarse) tiene prioridad: así quien llega
 * desde un curso/evento regresa ahí en vez de al panel. Sin volver, va al
 * dashboard de estudiante (panel/dashboard.php), pensado para sentirse como
 * plataforma educativa y no como consola admin.
 */
function redirect_post_login(string $accion = '', string $volver = ''): string
{
    $rol = $_SESSION['rol'] ?? 'estudiante';
    if ($rol === 'admin') {
        // Única excepción (2026-12-12): una liga directa a una lección es
        // contenido, no compra — el admin también llega a ella.
        $volverAdmin = volver_validado($volver);
        parse_str((string) (parse_url($volverAdmin, PHP_URL_QUERY) ?? ''), $paramsAdmin);
        if ($volverAdmin !== '' && ($paramsAdmin['action'] ?? '') === 'leccion') {
            return $volverAdmin;
        }
        return BASE_URL . '/panel/index.php';
    }

    $volverValido = volver_validado($volver);
    if ($volverValido !== '') {
        return $volverValido;
    }
    return url_publica('mi_espacio', '', $accion !== '' ? ['action' => $accion] : []); // /mi-espacio
}

/**
 * Igual que redirect_post_login(), para el guard de "ya tienes sesión
 * abierta" al inicio de ingreso.php/registro.php/olvide_contrasena.php/
 * restablecer_contrasena.php — agrega el aviso ?sesion=activa que navbar.php
 * usa para mostrar el toast "Sesión abierta" (ver ahí). Pegarlo siempre con
 * "?" a secas rompía el destino en cuanto $volver ya traía su propia query
 * string (ej. curso_detalle.php?...&auto=1): quedaban dos "?" en la misma
 * URL, "auto=1" dejaba de leerse como "1" exacto y el auto-checkout al
 * volver de iniciar sesión desde una landing se perdía en silencio.
 */
function redirect_post_login_con_aviso_sesion(string $volver = ''): string
{
    $destino = redirect_post_login('', $volver);
    return $destino . (str_contains($destino, '?') ? '&' : '?') . 'sesion=activa';
}

function logout_user(): void
{
    global $conn;
    // App Android: cerrar sesión también cierra la sesión permanente (ver sesion_app.php).
    sesion_app_revocar_actual($conn);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function is_logged_in(): bool
{
    return !empty($_SESSION['login']) && !empty($_SESSION['usuario_perfil_id']);
}

// App Android: reabre la sesión con la cookie permanente o la emite (ver sesion_app.php).
sesion_app_sincronizar($conn);

// Métricas (panel/admin/metricas.php): anota que el usuario entró hoy — una
// sola escritura por día por sesión (ver metricas_registrar_actividad()).
if (is_logged_in()) metricas_registrar_actividad($conn);

function current_user(): ?array
{
    global $conn;
    if (!is_logged_in()) {
        return null;
    }
    if (!array_key_exists('email_verificado', $_SESSION)) {
        $uid = (int) $_SESSION['usuario_perfil_id'];
        $stmt = $conn->prepare('SELECT email_verificado_at FROM usuarios_perfil WHERE id=?');
        $stmt->bind_param('i', $uid); $stmt->execute();
        $_SESSION['email_verificado'] = $stmt->get_result()->fetch_assoc()['email_verificado_at'] !== null;
        $stmt->close();
    }
    return [
        'id' => (int) $_SESSION['usuario_perfil_id'],
        'rol' => $_SESSION['rol'] ?? 'estudiante',
        'es_prueba' => !empty($_SESSION['es_prueba']),
        'username' => $_SESSION['username'] ?? null,
        'email' => $_SESSION['email'] ?? null,
        'avatar' => $_SESSION['avatar'] ?? null,
        'email_verificado' => !empty($_SESSION['email_verificado']),
    ];
}

/**
 * true si la petición actual viene de fetch()/$.ajax() en vez de una
 * navegación normal del navegador — jQuery manda este header solo, sin que
 * el código que llama tenga que agregarlo a mano. Usado en panel/admin/*.php
 * para responder JSON (sin recargar la página) en vez de header('Location:').
 */
function es_peticion_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

function require_login(?string $redirectTo = null): void
{
    if (!is_logged_in()) {
        header('Location: ' . ($redirectTo ?? BASE_URL . '/index.php?action=ingreso'));
        exit;
    }
}

function require_role(string $rolRequerido): void
{
    require_login();
    $niveles = ['estudiante' => 1, 'instructor' => 2, 'admin' => 3];
    $actual = $niveles[$_SESSION['rol'] ?? 'estudiante'] ?? 1;
    $requerido = $niveles[$rolRequerido] ?? 99;
    if ($actual < $requerido) {
        http_response_code(403);
        echo 'No tienes permiso para acceder a esta sección.';
        exit;
    }
}

/**
 * ID fijo de la única cuenta con acceso a funciones "super admin" — hoy solo
 * el envío de notificaciones por WhatsApp (en pruebas, no lista para
 * cualquier admin todavía). Se ancla al id (67 en este entorno; el
 * correo se compara por su hash SHA-256 para no dejarlo escrito en el
 * código), NUNCA solo al correo: cualquier admin puede eliminar
 * cuentas desde usuarios.php sin protección especial (ver
 * panel/admin/usuarios.php), así que si solo se comparara el correo, borrar
 * esa cuenta y volver a registrarse con el mismo correo heredaría el
 * privilegio — el id de AUTO_INCREMENT nunca se reutiliza en operación
 * normal, así que anclarse ahí cierra esa vía. El correo se revisa además
 * (no en vez de) como defensa en profundidad, por si ese id cambiara de
 * dueño por algún otro medio (ej. un admin lo reasigna a mano en la BD).
 */
function es_super_admin(): bool
{
    return is_logged_in()
        && (int) ($_SESSION['usuario_perfil_id'] ?? 0) === 67
        && hash_equals('c1f6b3205c776c579b43dacbd54a45ab95a589ad13818ca4d46f58a8f4ad6145', hash('sha256', strtolower((string) ($_SESSION['email'] ?? ''))));
}

/**
 * Igual que require_role('admin') pero además exige es_super_admin() — usar
 * solo para funciones deliberadamente restringidas a una sola cuenta, no
 * como reemplazo general de require_role('admin').
 */
function require_super_admin(): void
{
    require_role('admin');
    if (!es_super_admin()) {
        http_response_code(403);
        echo 'No tienes permiso para acceder a esta sección.';
        exit;
    }
}

/**
 * Gate único de acceso a un curso: inscripción persistida (gratuito,
 * incluido_membresia otorgado por membresía, u otorgado manual por admin —
 * ver curso_inscripciones) o pago confirmado. Ni gratuito=1 ni una membresía
 * activa otorgan acceso solo por existir — ambos requieren que el usuario dé
 * clic para inscribirse (curso_inscribir.php), que deja la fila persistida.
 * Así, si la membresía vence después, el acceso ya obtenido se conserva —
 * antes se revisaba la membresía en vivo aquí y el acceso desaparecía en
 * cuanto la membresía vencía, aunque el usuario ya llevara avance en el curso.
 * Se reutiliza en el detalle de curso, el visor de lección y el checkout.
 */
function usuario_tiene_acceso_curso(int $usuarioPerfilId, int $cursoId): bool
{
    global $conn;

    // Un pago en modo prueba de Stripe SÍ otorga acceso (a propósito — quien
    // prueba el flujo completo compra→acceso, sea cuenta de prueba o un admin
    // con el toggle encendido, necesita ver el resultado real). Solo
    // reportes.php sigue filtrando modo = 'live', porque eso sí es dinero
    // real vs. no — el acceso es una pregunta distinta.
    $stmt = $conn->prepare(
        "SELECT 1 FROM curso_inscripciones WHERE usuario_id = ? AND curso_id = ?
         UNION SELECT 1 FROM pagos WHERE usuario_id = ? AND curso_id = ? AND estado = 'confirmado'
         LIMIT 1"
    );
    $stmt->bind_param('iiii', $usuarioPerfilId, $cursoId, $usuarioPerfilId, $cursoId);
    $stmt->execute();
    $tieneAcceso = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Pertenecer a un grupo con acceso a este curso cuenta en vivo (a
    // diferencia de las fuentes de arriba, que persisten el acceso aunque la
    // causa original cambie después) — ver grupos.php.
    return $tieneAcceso || usuario_tiene_acceso_por_grupo($conn, $usuarioPerfilId, 'curso', $cursoId);
}

/**
 * Gate de eventos: inscripción activa (evento_inscripciones, incluida la que
 * se crea gratis por membresía en eventos incluido_membresia/solo_miembros —
 * ver evento_inscribir.php) o pago confirmado. Antes esto se revisaba según
 * `gratuito` (inscripción para eventos gratis, pago para el resto), lo que
 * dejaba sin reconocer la inscripción gratuita por membresía en un evento de
 * pago — nunca aparecía en `pagos`. Revisar ambas fuentes sin importar
 * `gratuito` lo resuelve y evita depender de un bypass aparte para membresía.
 */
function usuario_esta_inscrito_evento(int $usuarioPerfilId, int $eventoId): bool
{
    global $conn;

    // Ver usuario_tiene_acceso_curso() — un pago en modo prueba también
    // otorga acceso aquí.
    $stmt = $conn->prepare(
        "SELECT 1 FROM evento_inscripciones WHERE usuario_id = ? AND evento_id = ? AND estado <> 'cancelado'
         UNION SELECT 1 FROM pagos WHERE usuario_id = ? AND evento_id = ? AND estado = 'confirmado'
         LIMIT 1"
    );
    $stmt->bind_param('iiii', $usuarioPerfilId, $eventoId, $usuarioPerfilId, $eventoId);
    $stmt->execute();
    $tieneAcceso = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Ver usuario_tiene_acceso_curso() — mismo criterio de grupo en vivo.
    return $tieneAcceso || usuario_tiene_acceso_por_grupo($conn, $usuarioPerfilId, 'evento', $eventoId);
}

/**
 * true si el usuario tiene al menos una compra confirmada de este producto.
 * A diferencia de curso/evento, esto NO se usa para bloquear el checkout (un
 * producto sí se puede volver a comprar, p.ej. otra playera) — sirve solo para
 * decidir si se le muestra el enlace de descarga de un producto digital.
 */
function usuario_compro_producto(int $usuarioPerfilId, int $productoId): bool
{
    global $conn;

    // Ver usuario_tiene_acceso_curso() — un pago en modo prueba también
    // otorga acceso aquí.
    $stmt = $conn->prepare(
        "SELECT id FROM pagos WHERE usuario_id = ? AND producto_id = ? AND estado = 'confirmado' LIMIT 1"
    );
    $stmt->bind_param('ii', $usuarioPerfilId, $productoId);
    $stmt->execute();
    $compro = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $compro;
}

/**
 * Gate de membresía: true si el usuario tiene una suscripción activa (y, si
 * Stripe ya reportó fin de periodo, que todavía no haya pasado).
 */
function usuario_tiene_membresia_activa(int $usuarioPerfilId): bool
{
    global $conn;

    // Ver usuario_tiene_acceso_curso() — una suscripción en modo prueba
    // también otorga acceso aquí. estado='gracia' (solo aplica a
    // oxxo_recurrente) también cuenta como acceso: son los 2 días extra
    // tras vencer el voucher del mes, antes de que el cron la pase a
    // 'vencida' — ver backend/membresia_oxxo_generar_vouchers.php. Durante
    // la gracia periodo_actual_fin YA está en el pasado (por eso pasó a ese
    // estado), así que ahí se compara contra periodo_actual_fin + 2 días en
    // vez del propio periodo_actual_fin.
    $stmt = $conn->prepare(
        "SELECT id FROM membresia_suscripciones
         WHERE usuario_id = ?
           AND ((estado = 'activa' AND (periodo_actual_fin IS NULL OR periodo_actual_fin >= NOW()))
                OR (estado = 'gracia' AND periodo_actual_fin >= DATE_SUB(NOW(), INTERVAL 2 DAY)))
         LIMIT 1"
    );
    $stmt->bind_param('i', $usuarioPerfilId);
    $stmt->execute();
    $activa = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Red de seguridad (2026-12-03): si una renovación de Stripe no llegó a la
    // base (webhook perdido o con formato nuevo), la suscripción se ve vencida
    // aunque Stripe siga cobrando. Antes de negar el acceso se le pregunta a
    // Stripe — solo para filas de Stripe «activa/gracia» con fecha pasada, y
    // como máximo una vez cada 10 min por fila (ver stripe_suscripcion_sync.php).
    static $reparados = [];
    if (!$activa && !isset($reparados[$usuarioPerfilId])) {
        $reparados[$usuarioPerfilId] = true;
        require_once __DIR__ . '/pagos/stripe_suscripcion_sync.php';
        try {
            $activa = membresia_stripe_reparar_usuario($conn, $usuarioPerfilId);
        } catch (Throwable $e) {
            ra_registrar_error_suave('Reparar membresía Stripe falló: ' . $e->getMessage());
        }
    }

    return $activa;
}

/**
 * Activa o reactiva una suscripción de membresía ya existente (fila nueva,
 * una 'pendiente' de transferencia, o una ya activa que se está editando),
 * calculando periodo_actual_fin a partir de la fecha de inicio + el intervalo
 * de la membresía — salvo que $caduca sea false, en cuyo caso queda NULL
 * (usuario_tiene_membresia_activa() ya trata NULL como "nunca vence").
 * Único punto de escritura para altas/ediciones manuales o por transferencia,
 * usado por el editor modal compartido (membresia_suscripcion_guardar.php,
 * usado desde panel/admin/usuarios.php y panel/admin/membresias.php).
 */
function activar_suscripcion_membresia(
    mysqli $conn,
    int $suscripcionId,
    string $fechaInicio,
    int $activadaPorId,
    string $metodo,
    bool $caduca = true,
    bool $renovacionAutomatica = false,
    ?string $stripeCustomerId = null,
    ?string $stripeSubscriptionId = null
): void {
    $stmt = $conn->prepare(
        'SELECT s.id, m.intervalo FROM membresia_suscripciones s JOIN membresias m ON m.id = s.membresia_id WHERE s.id = ?'
    );
    $stmt->bind_param('i', $suscripcionId);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$fila) {
        return;
    }

    $inicio = new DateTime($fechaInicio !== '' ? $fechaInicio : 'today');
    $inicioStr = $inicio->format('Y-m-d');

    $finStr = null;
    if ($caduca) {
        $fin = clone $inicio;
        $fin->modify($fila['intervalo'] === 'anual' ? '+1 year' : '+1 month');
        $finStr = $fin->format('Y-m-d H:i:s');
    }

    $renovacionInt = $renovacionAutomatica ? 1 : 0;
    $stmt = $conn->prepare(
        "UPDATE membresia_suscripciones
         SET estado = 'activa', metodo = ?, fecha_inicio = ?, periodo_actual_fin = ?, activada_por = ?, renovacion_automatica = ?,
             stripe_customer_id = COALESCE(?, stripe_customer_id), stripe_subscription_id = COALESCE(?, stripe_subscription_id)
         WHERE id = ?"
    );
    $stmt->bind_param('sssiissi', $metodo, $inicioStr, $finStr, $activadaPorId, $renovacionInt, $stripeCustomerId, $stripeSubscriptionId, $suscripcionId);
    $stmt->execute();
    $stmt->close();
}

/**
 * Links del navbar/footer administrables desde el panel. $area filtra por
 * 'nav'/'footer' pero siempre incluye los marcados 'ambos'. Cada contexto de
 * render (raíz, plataforma/, foro/) antepone el prefijo relativo que le
 * corresponda a la `url` guardada (que siempre es relativa a la raíz del sitio).
 */
function obtener_navbar_links(string $area): array
{
    global $conn;

    $stmt = $conn->prepare(
        "SELECT texto, url, abre_nueva_pestana, requiere_sesion FROM navbar_links
         WHERE activo = 1 AND (area = ? OR area = 'ambos')
         ORDER BY orden ASC, texto ASC"
    );
    $stmt->bind_param('s', $area);
    $stmt->execute();
    $links = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Un Visitante (sin sesión) nunca debe ver links marcados como exclusivos
    // (ej. Membresía) — filtrado aquí, no en cada vista que consuma esta
    // función, para que cualquier consumidor futuro (navbar, footer, foro)
    // herede la regla automáticamente sin repetirla.
    if (!is_logged_in()) {
        $links = array_values(array_filter($links, fn ($link) => (int) $link['requiere_sesion'] === 0));
    }

    return $links;
}

/**
 * Resuelve la `url` guardada (relativa a la raíz del sitio, o absoluta/externa)
 * al href real desde el contexto que esté renderizando: $prefijoRelativo es ''
 * en la raíz del sitio, '../' desde plataforma/ o foro/ (ambas un nivel bajo la
 * raíz). Las URLs externas (http/https) o absolutas (/...) se devuelven tal cual.
 */
function navbar_href(string $url, string $prefijoRelativo): string
{
    $url = url_corta_de_enlace($url); // «plataforma/index.php?action=cursos» → /cursos
    if (preg_match('~^(https?:)?//~i', $url) || strpos($url, '/') === 0) {
        return $url;
    }
    return $prefijoRelativo . $url;
}
