<?php
// Conexión y configuración global de la plataforma de cursos.
// La identidad (usuario/correo/contraseña) vive en usuarios_perfil (ver auth.php).

require_once __DIR__ . '/error_logger.php';

// Credenciales reales de este entorno (nunca en git — ver .gitignore). Si no
// existe, el sitio sigue funcionando con los valores de relleno de abajo.
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

date_default_timezone_set('America/Mexico_City');

// BASE_URL se calcula en vez de fijarse a mano: foro/config.php ya tuvo una URL
// obsoleta tras un rename del proyecto, y este cálculo evita repetir ese error.
$raiz_proyecto = realpath(__DIR__ . '/..');
$raiz_publica = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $raiz_proyecto;
$base_url = '';
if ($raiz_proyecto && $raiz_publica && strpos($raiz_proyecto, $raiz_publica) === 0) {
    $base_url = substr($raiz_proyecto, strlen($raiz_publica));
}
define('BASE_URL', str_replace('\\', '/', $base_url));
require_once __DIR__ . '/urls_cortas.php'; // url_publica(): arjuna.mx/cursos, /curso/x…

// SITE_URL es BASE_URL pero con esquema+host — BASE_URL por sí solo es solo una
// ruta relativa (sirve para href/Location, que el navegador resuelve contra la
// página actual), pero Stripe (success_url/cancel_url/return_url) y los enlaces
// dentro de correos NO tienen "página actual" contra qué resolver una ruta
// relativa — ahí hace falta la URL completa, o Stripe rechaza con "Not a valid
// URL" y los botones de los correos apuntarían al dominio equivocado.
$esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('SITE_URL', $esquema . $host . BASE_URL);

// --- Push Android con Firebase Cloud Messaging ---
// La cuenta de servicio vive FUERA del DocumentRoot. En producción y pruebas,
// dirname(DOCUMENT_ROOT) apunta a la raíz privada de la cuenta de hosting; en
// local apunta a /opt/lampp. Puede sobreescribirse desde config.local.php si
// un entorno necesita otra ruta.
if (!defined('FCM_PROJECT_ID')) define('FCM_PROJECT_ID', 'academia-arjuna');
if (!defined('FCM_SERVICE_ACCOUNT_FILE')) define(
    'FCM_SERVICE_ACCOUNT_FILE',
    dirname($raiz_publica) . '/firebase-private/academia-arjuna-service-account.json'
);

// --- IA de Wizards (OpenAI Responses API) ---
// Además de config.local.php se admite un fragmento privado compartido fuera
// del DocumentRoot. Esto permite provisionar la misma credencial en pruebas y
// producción sin subirla al repo ni dejarla bajo una URL pública.
$wizard_ia_env_candidatos = [dirname($raiz_publica) . '/firebase-private/openai-wizard.env'];
// En el entorno XAMPP local reutiliza la fuente que indicó el propietario; en
// hosting esa ruta no existe y solo se considera el archivo privado anterior.
$wizard_ia_env_local_compartido = realpath(__DIR__ . '/../../../nuywame/agente/.env');
if ($wizard_ia_env_local_compartido) $wizard_ia_env_candidatos[] = $wizard_ia_env_local_compartido;
$wizard_ia_env_privado = null;
foreach ($wizard_ia_env_candidatos as $wizard_ia_env_candidato) {
    if (is_readable($wizard_ia_env_candidato)) { $wizard_ia_env_privado = $wizard_ia_env_candidato; break; }
}
if ((!defined('OPENAI_API_KEY') || !defined('OPENAI_MODEL')) && $wizard_ia_env_privado !== null) {
    $wizard_ia_vars = [];
    foreach (file($wizard_ia_env_privado, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $wizard_ia_linea) {
        $wizard_ia_linea = trim($wizard_ia_linea);
        if ($wizard_ia_linea === '' || str_starts_with($wizard_ia_linea, '#') || !str_contains($wizard_ia_linea, '=')) continue;
        [$wizard_ia_clave, $wizard_ia_valor] = explode('=', $wizard_ia_linea, 2);
        $wizard_ia_clave = trim($wizard_ia_clave);
        if (!in_array($wizard_ia_clave, ['OPENAI_API_KEY', 'OPENAI_MODEL'], true)) continue;
        $wizard_ia_vars[$wizard_ia_clave] = trim($wizard_ia_valor, " \t\n\r\0\x0B\"'");
    }
    if (!defined('OPENAI_API_KEY') && !empty($wizard_ia_vars['OPENAI_API_KEY'])) define('OPENAI_API_KEY', $wizard_ia_vars['OPENAI_API_KEY']);
    if (!defined('OPENAI_MODEL') && !empty($wizard_ia_vars['OPENAI_MODEL'])) define('OPENAI_MODEL', $wizard_ia_vars['OPENAI_MODEL']);
    unset($wizard_ia_vars, $wizard_ia_linea, $wizard_ia_clave, $wizard_ia_valor);
}
unset($wizard_ia_env_candidatos, $wizard_ia_env_candidato, $wizard_ia_env_local_compartido, $wizard_ia_env_privado);
// Los Wizards siguen funcionando y guardando respuestas si la IA no está lista.
if (!defined('OPENAI_API_KEY')) define('OPENAI_API_KEY', 'reemplazar_openai_api_key');
if (!defined('OPENAI_MODEL')) define('OPENAI_MODEL', 'gpt-6-luna');

// --- Base de datos de la plataforma de cursos ---
// DB_HOST/DB_USER/DB_NAME antes se fijaban sin guardia — un config.local.php de
// otro entorno (ej. pruebas.arjuna.mx con retoarju_pruebas) no podía cambiarlos.
// Con el guardia, cualquier entorno puede definir su propia base sin tocar este
// archivo (que sí va en git).
if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
if (!defined('DB_PASS')) define('DB_PASS', 'reemplazar_db_password');
if (!defined('DB_USER')) define('DB_USER', 'retoarju_platform');
if (!defined('DB_NAME')) define('DB_NAME', 'retoarju_platform');
//if (!defined('DB_NAME')) define('DB_NAME', 'retoarju_pruebas');
// Protege backend/cron_notificaciones_programadas.php de invocarse sin el
// secreto correcto — ver panel/admin/notificaciones_config.php para la URL
// exacta a dar de alta en el cron job de cPanel.
if (!defined('CRON_NOTIFICACIONES_SECRETO')) define('CRON_NOTIFICACIONES_SECRETO', 'reemplazar_cron_notificaciones_secreto');
// --- Login con Google (placeholders: reemplazar antes de anunciar la plataforma) ---
if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', 'reemplazar_google_client_id');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', 'reemplazar_google_client_secret');

// --- Pagos (placeholders: reemplazar antes de anunciar la plataforma) ---
if (!defined('STRIPE_PUBLISHABLE_KEY')) define('STRIPE_PUBLISHABLE_KEY', 'reemplazar_stripe_publishable');
if (!defined('STRIPE_SECRET_KEY')) define('STRIPE_SECRET_KEY', 'reemplazar_stripe_secret');
if (!defined('STRIPE_WEBHOOK_SECRET')) define('STRIPE_WEBHOOK_SECRET', 'reemplazar_stripe_webhook_secret');
// Llaves TEST opcionales — solo hacen falta si se quiere que el modo prueba de
// Stripe (activable por un admin, ver stripe_helper.php) tenga efecto real en
// este entorno. Si no se definen, el toggle sigue existiendo pero no cambia
// nada (siempre cae de vuelta a las llaves LIVE de arriba).
if (!defined('STRIPE_PUBLISHABLE_KEY_PRUEBA')) define('STRIPE_PUBLISHABLE_KEY_PRUEBA', 'reemplazar_stripe_publishable_prueba');
if (!defined('STRIPE_SECRET_KEY_PRUEBA')) define('STRIPE_SECRET_KEY_PRUEBA', 'reemplazar_stripe_secret_prueba');
if (!defined('STRIPE_WEBHOOK_SECRET_PRUEBA')) define('STRIPE_WEBHOOK_SECRET_PRUEBA', 'reemplazar_stripe_webhook_secret_prueba');
if (!defined('BANCO_NOMBRE')) define('BANCO_NOMBRE', 'BBVA');
if (!defined('BANCO_CLABE')) define('BANCO_CLABE', '012 320 01513856243 2');
if (!defined('BANCO_TITULAR')) define('BANCO_TITULAR', 'Srivas Das Cervantes Torres');
if (!defined('BANCO_SWIFT')) define('BANCO_SWIFT', 'BCMRMXMMPYM');
// Pagos en ventanilla o tiendas de conveniencia (depósito en efectivo, no es
// Stripe/OXXO automático) — dos números de cuenta distintos según dónde se
// haga el depósito, a diferencia de la transferencia (que solo usa la CLABE).
if (!defined('BANCO_VENTANILLA')) define('BANCO_VENTANILLA', '151 385 6243');
if (!defined('BANCO_VENTANILLA_OXXO')) define('BANCO_VENTANILLA_OXXO', '4152 3146 5079 3113');
if (!defined('WHATSAPP_PAGOS')) define('WHATSAPP_PAGOS', '523321868372');

/**
 * WHATSAPP_PAGOS legible para mostrar como dato de contacto (ej. junto a
 * Banco/CLABE en el formulario de transferencia) — la constante en sí es
 * solo dígitos (formato que necesita el link wa.me/), esto es puramente
 * cosmético. Asume código de país de 2 dígitos + 10 dígitos de número (caso
 * de México, "52" + 10) — si algún día el número tiene otro largo, esta
 * función simplemente no reformatea y devuelve el original tal cual.
 */
function whatsapp_pagos_legible(): string
{
    $digitos = preg_replace('/\D+/', '', WHATSAPP_PAGOS);
    if (strlen($digitos) !== 12) {
        return WHATSAPP_PAGOS;
    }
    return '+' . substr($digitos, 0, 2) . ' ' . substr($digitos, 2, 2) . ' ' . substr($digitos, 4, 4) . ' ' . substr($digitos, 8, 4);
}

// --- WhatsApp Cloud API (envío saliente automático, distinto de WHATSAPP_PAGOS
// de arriba) — experimental, ver backend/whatsapp.php y es_super_admin() en
// auth.php. Sin estas dos, whatsapp_esta_listo() da false y no se manda nada. ---
if (!defined('WHATSAPP_TOKEN')) define('WHATSAPP_TOKEN', 'reemplazar_whatsapp_token');
if (!defined('WHATSAPP_PHONE_ID')) define('WHATSAPP_PHONE_ID', 'reemplazar_whatsapp_phone_id');
// Código de país que se antepone a un teléfono guardado a 10 dígitos (ver
// whatsapp_normalizar_telefono()) — 52 (México) por default porque hoy toda
// la base de usuarios es de ahí; solo hace falta tocarlo si eso cambia.
if (!defined('WHATSAPP_LADA_DEFECTO')) define('WHATSAPP_LADA_DEFECTO', '52');

// --- Correo saliente ---
if (!defined('EMAIL_REMITENTE')) define('EMAIL_REMITENTE', 'noreply@retoarjuna.local');
if (!defined('EMAIL_REMITENTE_NOMBRE')) define('EMAIL_REMITENTE_NOMBRE', 'Reto Arjuna');

function config_esta_lista(string $valor): bool
{
    return stripos($valor, 'reemplazar') === false;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    ra_registrar_error('No se pudo conectar a la base de datos: ' . $conn->connect_error);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No se pudo conectar a la base de datos.']);
    exit;
}
$conn->set_charset('utf8mb4');

// date_default_timezone_set() de arriba solo afecta las funciones de fecha
// de PHP — MySQL calcula NOW()/CURRENT_TIMESTAMP() con el huso horario del
// propio sistema operativo del servidor de base de datos (casi siempre UTC
// en hosting compartido), sin importar nada de lo que haga PHP. Todo lo que
// compara contra NOW() en SQL (fecha_inicio de eventos, expira_en de
// recuperar contraseña, periodo_actual_fin de membresías, vigencia de
// promociones, publicada_at de noticias...) quedaba comparando una fecha en
// hora de CDMX contra un "ahora" en UTC — hasta 6 horas de diferencia. Se
// fija aquí con un offset numérico fijo (no por nombre de zona, que requiere
// las tablas de zonas horarias de MySQL cargadas — no garantizado en hosting
// compartido) — México ya no tiene horario de verano nacional desde 2022,
// así que CDMX es UTC-6 fijo todo el año, sin casos especiales que manejar.
$conn->query("SET time_zone = '-06:00'");
