<?php
// Envío de correo con la función mail() nativa de PHP (sin PHPMailer, coherente con
// el resto del proyecto). Cada intento se registra en notificaciones_log, éxito o
// error, porque mail() en hosting compartido suele fallar en silencio.
//
// Dos overrides opcionales, activados solo si sus constantes están definidas en
// config.local.php (ver config.example.php para la plantilla comentada):
// - EMAIL_SMTP_HOST (+ _PORT/_USER/_PASS): en vez de mail() nativo, envía por SMTP
//   con el PHPMailer ya vendorizado en plataforma/vendor/PHPMailer/. Pensado para
//   LOCAL, donde no hay ningún servidor de correo (MTA) instalado y mail() no puede
//   enviar nada real — en pruebas.arjuna.mx/producción no se define, ahí sigue
//   usándose mail() nativo del propio hosting.
// - EMAIL_FORZAR_DESTINATARIO: manda TODO correo a esta dirección sin importar el
//   destinatario real (solo cambia a quién LLEGA el correo; notificaciones_log
//   sigue registrando el destinatario original para que quede claro para quién era).
//   Pensado para probar en local/pruebas sin arriesgar mandarle algo a un usuario
//   real — nunca se define en el config.local.php de producción.
/**
 * Completa con el dominio las rutas relativas de imágenes y enlaces
 * (src/href que empiezan con "/" o "../"). El editor guarda las imágenes
 * como /plataforma/uploads/…, que dentro de la plataforma funciona, pero un
 * cliente de correo (Gmail, Outlook) no tiene página contra qué resolverla
 * y la muestra rota.
 */
function email_urls_absolutas(string $html): string
{
    $p = parse_url(SITE_URL);
    if (empty($p['host'])) return $html;
    $origen = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $html = preg_replace_callback(
        '~\b(src|href)=(["\'])(/(?!/)[^"\']*)\2~i',
        static fn (array $m): string => $m[1] . '=' . $m[2] . $origen . $m[3] . $m[2],
        $html
    ) ?? $html;
    return preg_replace_callback(
        '~\b(src|href)=(["\'])(?:\.\./)+([^"\']*)\2~i',
        static fn (array $m): string => $m[1] . '=' . $m[2] . rtrim(SITE_URL, '/') . '/' . $m[3] . $m[2],
        $html
    ) ?? $html;
}

/**
 * Las imágenes del editor (assets/pf_editor.js) no traen tamaño propio:
 * en la plataforma las limita el CSS, pero en un correo nada lo hace y una
 * imagen grande se sale de la columna de 560px (Gmail la muestra a su
 * tamaño real). Aquí cada <img> recibe estilos en línea para ajustarse al
 * ancho del correo, y un atributo width (máx. EMAIL_IMG_ANCHO_MAX) para
 * Outlook de escritorio, que ignora max-width. El ancho real se lee del
 * archivo cuando la imagen es de la propia plataforma.
 */
const EMAIL_IMG_ANCHO_MAX = 496; // 560 de columna − 2×32 de relleno (diseño «tarjeta»)

function email_imagenes_responsivas(string $html): string
{
    return preg_replace_callback('~<img\b([^>]*?)\s*/?>~i', static function (array $m): string {
        $attrs = $m[1];

        $ancho = 0;
        if (preg_match('~\bwidth=(["\']?)(\d+)\1~i', $attrs, $w)) {
            $ancho = (int) $w[2];
        } elseif (preg_match('~\bsrc=(["\'])([^"\']+)\1~i', $attrs, $s)) {
            $ruta = (string) parse_url($s[2], PHP_URL_PATH);
            $base = rtrim((string) BASE_URL, '/') . '/';
            if ($ruta !== '' && str_starts_with($ruta, $base) && !str_contains($ruta, '..')) {
                $archivo = dirname(__DIR__) . '/' . substr($ruta, strlen($base));
                $info = is_file($archivo) ? @getimagesize($archivo) : false;
                if ($info) $ancho = (int) $info[0];
            }
        }
        // Sin ancho conocido (imagen externa) no se fija width: estirar a
        // 496 un icono pequeño sería peor; max-width basta para Gmail.
        if ($ancho > EMAIL_IMG_ANCHO_MAX) $ancho = EMAIL_IMG_ANCHO_MAX;
        if ($ancho > 0) $attrs = preg_replace('~\s(width|height)=(["\']?)[^"\'\s>]*\2~i', '', $attrs) ?? $attrs;

        $ajuste = 'max-width:100%;height:auto;';
        if (preg_match('~\bstyle=(["\'])(.*?)\1~is', $attrs, $st)) {
            $previo = rtrim(trim($st[2]), ';');
            $attrs = str_replace($st[0], 'style=' . $st[1] . ($previo !== '' ? $previo . ';' : '') . $ajuste . $st[1], $attrs);
        } else {
            $attrs .= ' style="display:block;border:0;' . $ajuste . '"';
        }
        return '<img' . $attrs . ($ancho > 0 ? ' width="' . $ancho . '"' : '') . '>';
    }, $html) ?? $html;
}

function enviar_email(?int $usuarioPerfilId, string $destinatario, string $asunto, string $cuerpoHtml, string $tipo): bool
{
    global $conn;

    $cuerpoHtml = email_imagenes_responsivas(email_urls_absolutas($cuerpoHtml));

    $destinatarioEnvio = $destinatario;
    $asuntoEnvio = $asunto;
    if (defined('EMAIL_FORZAR_DESTINATARIO') && EMAIL_FORZAR_DESTINATARIO !== '') {
        $destinatarioEnvio = EMAIL_FORZAR_DESTINATARIO;
        $asuntoEnvio = '[Prueba → ' . $destinatario . '] ' . $asunto;
    }

    if (defined('EMAIL_SMTP_HOST') && EMAIL_SMTP_HOST !== '') {
        $enviado = enviar_email_smtp($destinatarioEnvio, $asuntoEnvio, $cuerpoHtml);
    } else {
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= 'From: ' . EMAIL_REMITENTE_NOMBRE . ' <' . EMAIL_REMITENTE . ">\r\n";
        $enviado = @mail($destinatarioEnvio, $asuntoEnvio, $cuerpoHtml, $headers);
    }

    $estado = $enviado ? 'enviado' : 'error';
    $stmt = $conn->prepare(
        'INSERT INTO notificaciones_log (usuario_id, tipo, destinatario, asunto, estado) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('issss', $usuarioPerfilId, $tipo, $destinatario, $asunto, $estado);
    $stmt->execute();
    $stmt->close();

    return $enviado;
}

function enviar_email_smtp(string $destinatario, string $asunto, string $cuerpoHtml): bool
{
    require_once __DIR__ . '/../vendor/PHPMailer/Exception.php';
    require_once __DIR__ . '/../vendor/PHPMailer/PHPMailer.php';
    require_once __DIR__ . '/../vendor/PHPMailer/SMTP.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        // Sin esto, un SMTP lento o inalcanzable (ej. mail.arjuna.mx desde un
        // entorno local sin salida a ese host) deja el socket esperando el
        // timeout por defecto del sistema — varios minutos — y con eso
        // cuelga toda la petición HTTP que disparó el correo (registro,
        // login, checkout...), aunque el resto de esa petición ya haya
        // terminado su trabajo real. 10s es más que suficiente para un SMTP
        // que sí responde.
        $mail->Timeout = 10;
        $mail->SMTPKeepAlive = false;
        $mail->Host = EMAIL_SMTP_HOST;
        $mail->Port = defined('EMAIL_SMTP_PORT') ? (int) EMAIL_SMTP_PORT : 587;
        $mail->SMTPAuth = true;
        $mail->Username = EMAIL_SMTP_USER;
        $mail->Password = EMAIL_SMTP_PASS;
        // 465 = SSL directo (SMTPS), típico de cPanel; cualquier otro puerto
        // (587 de Gmail, etc.) usa STARTTLS — se detecta solo por el puerto
        // para no necesitar una constante más en config.local.php.
        $mail->SMTPSecure = $mail->Port === 465
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
            : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom(EMAIL_REMITENTE, EMAIL_REMITENTE_NOMBRE);
        $mail->addAddress($destinatario);
        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body = $cuerpoHtml;
        return $mail->send();
    } catch (\Throwable $e) {
        error_log('enviar_email_smtp: ' . $e->getMessage());
        return false;
    }
}

function plantilla_email(string $titulo, string $mensajeHtml, string $botonTexto = '', string $botonUrl = ''): string
{
    $boton = '';
    if ($botonTexto !== '' && $botonUrl !== '') {
        $boton = '<p style="margin:24px 0;"><a href="' . htmlspecialchars($botonUrl, ENT_QUOTES) . '" '
            . 'style="background:#f7931e;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:bold;">'
            . htmlspecialchars($botonTexto, ENT_QUOTES) . '</a></p>';
    }

    return '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;">'
        . '<h2 style="color:#f7931e;">' . htmlspecialchars($titulo, ENT_QUOTES) . '</h2>'
        . '<div style="color:#333;line-height:1.5;">' . $mensajeHtml . '</div>'
        . $boton
        . '<hr style="border:none;border-top:1px solid #eee;margin:24px 0;">'
        . '<p style="color:#999;font-size:12px;">Reto Arjuna</p>'
        . '</div>';
}

// Migración en caliente: email_campanas.segmento nació como ENUM fijo
// ('todos','inactivos','miembros','sin_compra') — las condiciones
// combinables necesitan guardar también 'personalizado', así que pasa a
// VARCHAR, más las columnas condiciones_json/diseno. Sin esto, la primera
// campaña "Personalizado" creada en un entorno con el esquema viejo
// fallaría el INSERT (el ENUM rechaza el valor nuevo).
function email_campanas_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $tipoColumna = $conn->query("SHOW COLUMNS FROM email_campanas LIKE 'segmento'")->fetch_assoc();
    if ($tipoColumna && stripos((string) $tipoColumna['Type'], 'enum') === 0) {
        $conn->query("ALTER TABLE email_campanas MODIFY COLUMN segmento VARCHAR(30) NOT NULL DEFAULT 'todos'");
    }
    $conn->query("ALTER TABLE email_campanas ADD COLUMN IF NOT EXISTS condiciones_json TEXT DEFAULT NULL AFTER segmento");
    $conn->query("ALTER TABLE email_campanas ADD COLUMN IF NOT EXISTS diseno VARCHAR(40) DEFAULT 'clasico' AFTER cuerpo_html");
    $listo = true;
}

// Diseños visuales prehechos para el cuerpo de una campaña de correo (ver
// panel/admin/email_campana_form.php) — el admin elige uno y escribe su
// contenido encima en el editor; esto decide cómo se ve envuelto ese
// contenido, no reemplaza plantilla_email() (que sigue siendo el envoltorio
// de los correos transaccionales automáticos).
function email_disenos_plantilla_catalogo(): array
{
    return [
        'clasico' => ['nombre' => 'Clásico dorado', 'descripcion' => 'Encabezado dorado, cuerpo claro — el estilo de siempre de la plataforma.'],
        'tarjeta' => ['nombre' => 'Tarjeta con acento', 'descripcion' => 'Contenido dentro de una tarjeta blanca con sombra sobre fondo crema — más moderno y espacioso.'],
    ];
}

function email_diseno_plantilla_render(string $clave, string $titulo, string $contenidoHtml): string
{
    if ($clave === 'tarjeta') {
        return '<div style="background:#f4efe6;padding:32px 16px;font-family:Arial,sans-serif;">'
            . '<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:14px;padding:32px;box-shadow:0 10px 30px rgba(0,0,0,.06);">'
            . '<h2 style="color:#171717;border-bottom:3px solid #f7931e;padding-bottom:12px;margin-top:0;">' . htmlspecialchars($titulo, ENT_QUOTES) . '</h2>'
            . '<div style="color:#333;line-height:1.6;">' . $contenidoHtml . '</div>'
            . '<hr style="border:none;border-top:1px solid #eee;margin:28px 0 12px;">'
            . '<p style="color:#999;font-size:12px;margin:0;">Reto Arjuna</p>'
            . '</div></div>';
    }
    // 'clasico' (default): mismo envoltorio que ya usan los correos
    // transaccionales, para que una campaña "clásica" se vea consistente
    // con el resto de correos que manda la plataforma.
    return plantilla_email($titulo, $contenidoHtml);
}

// Busca una plantilla personalizada activa para este tipo (ver
// panel/admin/email_plantillas.php) — la tabla es un override opcional,
// nunca la única fuente de verdad: sin fila (o con activo=0), el llamador
// se queda con su texto default hardcodeado.
function email_plantilla_personalizada(string $tipo): ?array
{
    global $conn;
    $stmt = $conn->prepare('SELECT asunto, titulo, mensaje_html, boton_texto FROM email_plantillas WHERE tipo = ? AND activo = 1');
    $stmt->bind_param('s', $tipo);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $fila ?: null;
}

// Placeholders simples disponibles en el mensaje/asunto de una plantilla
// personalizada — %usuario% es el único dato que cada correo transaccional
// ya trae siempre a mano (los demás, como %curso%, varían por tipo y se
// arman aparte en cada función de abajo antes de llegar aquí).
function email_reemplazar_placeholders(string $texto, array $valores): string
{
    foreach ($valores as $clave => $valor) {
        $texto = str_replace('%' . $clave . '%', $valor, $texto);
    }
    return $texto;
}

function enviar_email_bienvenida(int $usuarioPerfilId, string $destinatario): bool
{
    $personalizada = email_plantilla_personalizada('bienvenida');
    if ($personalizada) {
        $html = plantilla_email($personalizada['titulo'], $personalizada['mensaje_html'], $personalizada['boton_texto'] ?? '', SITE_URL . '/index.php?action=cursos');
        return enviar_email($usuarioPerfilId, $destinatario, $personalizada['asunto'], $html, 'bienvenida');
    }
    $html = plantilla_email(
        '¡Bienvenido a Reto Arjuna!',
        '<p>Tu cuenta ya está lista. Explora el catálogo de cursos cuando quieras.</p>',
        'Ver cursos',
        SITE_URL . '/index.php?action=cursos'
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Bienvenido a Reto Arjuna', $html, 'bienvenida');
}

function enviar_email_verificacion(int $usuarioPerfilId, string $destinatario): bool
{
    global $conn;
    $stmt = $conn->prepare('SELECT created_at FROM email_verificacion_tokens WHERE usuario_id=? AND usado_at IS NULL ORDER BY id DESC LIMIT 1');
    $stmt->bind_param('i', $usuarioPerfilId); $stmt->execute();
    $reciente = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if ($reciente && strtotime($reciente['created_at']) > time() - 120) return true;
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $stmt = $conn->prepare('DELETE FROM email_verificacion_tokens WHERE usuario_id = ?');
    $stmt->bind_param('i', $usuarioPerfilId); $stmt->execute(); $stmt->close();
    $stmt = $conn->prepare('INSERT INTO email_verificacion_tokens (usuario_id, token_hash, expira_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))');
    $stmt->bind_param('is', $usuarioPerfilId, $hash); $stmt->execute(); $stmt->close();
    $url = SITE_URL . '/backend/email_verificar.php?token=' . urlencode($token);
    $html = plantilla_email(
        'Confirma tu correo',
        '<p>Tu Cuenta Arjuna ya está activa y puedes usarla desde ahora.</p><p>Confirma que este correo te pertenece para mantener tu cuenta protegida. El enlace vence en 24 horas.</p>',
        'Confirmar mi correo',
        $url
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Confirma tu correo — Reto Arjuna', $html, 'verificacion_email');
}

function enviar_email_inscripcion(int $usuarioPerfilId, string $destinatario, string $cursoTitulo, string $cursoUrl): bool
{
    $personalizada = email_plantilla_personalizada('inscripcion');
    if ($personalizada) {
        $mensaje = email_reemplazar_placeholders($personalizada['mensaje_html'], ['curso' => htmlspecialchars($cursoTitulo, ENT_QUOTES)]);
        $html = plantilla_email($personalizada['titulo'], $mensaje, $personalizada['boton_texto'] ?? '', $cursoUrl);
        return enviar_email($usuarioPerfilId, $destinatario, $personalizada['asunto'], $html, 'inscripcion');
    }
    $html = plantilla_email(
        '¡Tu pago fue confirmado!',
        '<p>Tu acceso a <strong>' . htmlspecialchars($cursoTitulo, ENT_QUOTES) . '</strong> ya está activo.</p>',
        'Ir al curso',
        $cursoUrl
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Inscripción confirmada', $html, 'inscripcion');
}

function enviar_email_membresia_activada(int $usuarioPerfilId, string $destinatario, string $membresiaNombre): bool
{
    $personalizada = email_plantilla_personalizada('membresia');
    if ($personalizada) {
        $mensaje = email_reemplazar_placeholders($personalizada['mensaje_html'], ['membresia' => htmlspecialchars($membresiaNombre, ENT_QUOTES)]);
        $html = plantilla_email($personalizada['titulo'], $mensaje, $personalizada['boton_texto'] ?? '', SITE_URL . '/index.php?action=membresia');
        return enviar_email($usuarioPerfilId, $destinatario, $personalizada['asunto'], $html, 'membresia');
    }
    $html = plantilla_email(
        '¡Tu membresía ya está activa!',
        '<p>Tu membresía <strong>' . htmlspecialchars($membresiaNombre, ENT_QUOTES) . '</strong> fue activada — ya tienes acceso a todos los cursos y a los eventos exclusivos para miembros.</p>',
        'Entrar a mi membresía',
        SITE_URL . '/index.php?action=membresia'
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Tu membresía Camino Arjuna está activa', $html, 'membresia');
}

function enviar_email_recuperar_contrasena(int $usuarioPerfilId, string $destinatario, string $enlaceUrl): bool
{
    $personalizada = email_plantilla_personalizada('recuperar_contrasena');
    if ($personalizada) {
        $html = plantilla_email($personalizada['titulo'], $personalizada['mensaje_html'], $personalizada['boton_texto'] ?? '', $enlaceUrl);
        return enviar_email($usuarioPerfilId, $destinatario, $personalizada['asunto'], $html, 'recuperar_contrasena');
    }
    $html = plantilla_email(
        'Recupera tu contraseña',
        '<p>Recibimos una solicitud para restablecer tu contraseña. Si no fuiste tú, ignora este correo.</p>'
        . '<p>El enlace vence en 1 hora.</p>',
        'Restablecer contraseña',
        $enlaceUrl
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Recupera tu contraseña — Reto Arjuna', $html, 'recuperar_contrasena');
}

function enviar_email_finalizacion(int $usuarioPerfilId, string $destinatario, string $cursoTitulo, string $certificadoUrl): bool
{
    $personalizada = email_plantilla_personalizada('finalizacion');
    if ($personalizada) {
        $mensaje = email_reemplazar_placeholders($personalizada['mensaje_html'], ['curso' => htmlspecialchars($cursoTitulo, ENT_QUOTES)]);
        $html = plantilla_email($personalizada['titulo'], $mensaje, $personalizada['boton_texto'] ?? '', $certificadoUrl);
        return enviar_email($usuarioPerfilId, $destinatario, $personalizada['asunto'], $html, 'finalizacion');
    }
    $html = plantilla_email(
        '¡Completaste el curso!',
        '<p>Terminaste <strong>' . htmlspecialchars($cursoTitulo, ENT_QUOTES) . '</strong>. Tu certificado ya está disponible.</p>',
        'Ver certificado',
        $certificadoUrl
    );
    return enviar_email($usuarioPerfilId, $destinatario, 'Certificado emitido', $html, 'finalizacion');
}
