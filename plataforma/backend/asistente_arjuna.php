<?php
// Asistente Arjuna — guía conversacional de IA para acompañar el proceso de
// aprendizaje del usuario. Por ahora solo existe el apartado de
// configuración en el admin (contexto + reglas/tono) y un chat de prueba
// para el propio admin; no hay todavía una superficie pública para
// estudiantes — se conecta cuando el contexto esté listo.
//
// Deliberadamente INDEPENDIENTE del contexto de Wizards (usuario_wizard_perfil,
// quiz_dinamico_sesiones): cada Wizard ya tiene su propio contexto editorial
// (ver backend/wizard_ia.php) — este es el contexto GLOBAL propio del
// Asistente Arjuna, no una vista de los datos de un usuario.
require_once __DIR__ . '/wizard_ia.php';

function asistente_arjuna_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS asistente_arjuna_contexto (
            clave VARCHAR(40) NOT NULL,
            valor MEDIUMTEXT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (clave)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $listo = true;
}

// Un único registro por clave — "contexto" (propósito, información general
// que el asistente debe saber) y "reglas_tono" (límites, estilo, qué evitar)
// se guardan y leen por separado para que el formulario admin tenga dos
// bloques claros, pero ambos se combinan al armar el system prompt del chat.
function asistente_arjuna_campos(): array
{
    return [
        'contexto' => [
            'etiqueta' => 'Contexto',
            'ayuda' => 'Quién es el Asistente Arjuna, su propósito, la metodología/curso que acompaña, información general que debe tener presente.',
            'placeholder' => "Ejemplo:\nEl Asistente Arjuna acompaña a los estudiantes de Reto Arjuna en su proceso de aprendizaje...\nLa plataforma ofrece cursos y eventos sobre...\nLos estudiantes suelen tener dudas sobre...",
        ],
        'reglas_tono' => [
            'etiqueta' => 'Reglas y tono',
            'ayuda' => 'Límites de seguridad, estilo de comunicación, qué SÍ y qué NO debe hacer el asistente.',
            'placeholder' => "Ejemplo:\nTono cálido, cercano, sin tecnicismos.\nNunca dar diagnósticos médicos o psicológicos.\nSi no sabe algo, decirlo con honestidad en vez de inventar.\nRespuestas breves, máximo 3-4 párrafos.",
        ],
    ];
}

function asistente_arjuna_obtener_contexto(mysqli $conn): array
{
    asistente_arjuna_asegurar_esquema($conn);
    $filas = $conn->query('SELECT clave, valor FROM asistente_arjuna_contexto')->fetch_all(MYSQLI_ASSOC);
    $mapa = array_column($filas, 'valor', 'clave');
    $resultado = [];
    foreach (array_keys(asistente_arjuna_campos()) as $clave) {
        $resultado[$clave] = (string) ($mapa[$clave] ?? '');
    }
    return $resultado;
}

function asistente_arjuna_guardar_campo(mysqli $conn, string $clave, string $valor): void
{
    asistente_arjuna_asegurar_esquema($conn);
    if (!isset(asistente_arjuna_campos()[$clave])) {
        throw new InvalidArgumentException('Campo de contexto desconocido.');
    }
    $stmt = $conn->prepare(
        'INSERT INTO asistente_arjuna_contexto (clave, valor) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    );
    $stmt->bind_param('ss', $clave, $valor);
    $stmt->execute();
    $stmt->close();
}

function asistente_arjuna_system_prompt(mysqli $conn): string
{
    $contexto = asistente_arjuna_obtener_contexto($conn);
    $bloques = [];
    $bloques[] = 'Eres el Asistente Arjuna, una guía conversacional que acompaña a los usuarios de la plataforma Reto Arjuna en su proceso de aprendizaje.';
    if (trim($contexto['contexto']) !== '') {
        $bloques[] = "Contexto:\n" . $contexto['contexto'];
    }
    if (trim($contexto['reglas_tono']) !== '') {
        $bloques[] = "Reglas y tono:\n" . $contexto['reglas_tono'];
    }
    return implode("\n\n", $bloques);
}

// ---------------------------------------------------------------------
// Voz — prototipo de texto-a-voz (TTS) para el Asistente Arjuna, vía el
// endpoint /v1/audio/speech de OpenAI (modelo gpt-4o-mini-tts). Config
// separada del contexto textual de arriba a propósito: una cosa es "qué
// debe saber/decir" el asistente, otra muy distinta es "cómo debe sonar" —
// se guardan en tablas distintas para que tengan ciclos de vida propios.
//
// Nota de vigencia (revisado 2026-11-08): OpenAI anunció el apagado de
// tts-1/tts-1-hd/gpt-4o-mini-tts para el 6 de enero de 2027, sin un
// reemplazo directo en este mismo endpoint REST (el sucesor nombrado,
// gpt-realtime-2.1-mini, vive en la Realtime API, de uso muy distinto).
// Mientras tanto gpt-4o-mini-tts sigue siendo el modelo vigente y
// recomendado por la propia documentación de OpenAI para este endpoint.
// Revisar antes de esa fecha si este prototipo pasa a producción real.
// ---------------------------------------------------------------------

function asistente_arjuna_voz_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS asistente_arjuna_voz_config (
            id TINYINT UNSIGNED NOT NULL,
            voz VARCHAR(20) NOT NULL DEFAULT 'alloy',
            velocidad DECIMAL(3,2) NOT NULL DEFAULT 1.00,
            estilo VARCHAR(20) NOT NULL DEFAULT 'didactico',
            instrucciones_extra MEDIUMTEXT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $conn->query("INSERT IGNORE INTO asistente_arjuna_voz_config (id, voz, velocidad, estilo) VALUES (1, 'alloy', 1.00, 'didactico')");
    $listo = true;
}

/**
 * Catálogo de voces que ofrece gpt-4o-mini-tts hoy. La API de OpenAI NO
 * expone un parámetro de género — "voice" es solo un identificador de
 * timbre — así que 'genero' aquí es una clasificación editorial nuestra
 * (percepción auditiva reportada públicamente por OpenAI/la comunidad), no
 * un atributo real de la API. Se usa solo para que el admin pueda filtrar
 * "quiero una voz que suene femenina/masculina" sin tener que escucharlas
 * todas; si se guarda una voz personalizada ({"id": "voice_..."}) ese
 * filtro simplemente no aplica.
 */
function asistente_arjuna_voces_catalogo(): array
{
    return [
        'alloy' => ['etiqueta' => 'Alloy', 'genero' => 'neutral', 'descripcion' => 'Neutra, equilibrada, de uso general.'],
        'ash' => ['etiqueta' => 'Ash', 'genero' => 'masculino', 'descripcion' => 'Grave, calmada, confiable.'],
        'ballad' => ['etiqueta' => 'Ballad', 'genero' => 'masculino', 'descripcion' => 'Suave, melódica, expresiva.'],
        'coral' => ['etiqueta' => 'Coral', 'genero' => 'femenino', 'descripcion' => 'Cálida, cercana, conversacional.'],
        'echo' => ['etiqueta' => 'Echo', 'genero' => 'masculino', 'descripcion' => 'Clara, directa, neutra en emoción.'],
        'fable' => ['etiqueta' => 'Fable', 'genero' => 'neutral', 'descripcion' => 'Narrativa, cadenciosa, tipo cuentacuentos.'],
        'onyx' => ['etiqueta' => 'Onyx', 'genero' => 'masculino', 'descripcion' => 'Profunda, firme, con autoridad.'],
        'nova' => ['etiqueta' => 'Nova', 'genero' => 'femenino', 'descripcion' => 'Enérgica, juvenil, brillante.'],
        'sage' => ['etiqueta' => 'Sage', 'genero' => 'femenino', 'descripcion' => 'Serena, reflexiva, pausada.'],
        'shimmer' => ['etiqueta' => 'Shimmer', 'genero' => 'femenino', 'descripcion' => 'Suave, ligera, amigable.'],
        'verse' => ['etiqueta' => 'Verse', 'genero' => 'masculino', 'descripcion' => 'Versátil, expresiva, moderna.'],
        'marin' => ['etiqueta' => 'Marin', 'genero' => 'femenino', 'descripcion' => 'Cálida, natural, conversacional.'],
        'cedar' => ['etiqueta' => 'Cedar', 'genero' => 'masculino', 'descripcion' => 'Terrosa, estable, de confianza.'],
    ];
}

/**
 * Presets de estilo de narración — se traducen al parámetro "instructions"
 * de la API (control en lenguaje natural, no un parámetro estructurado).
 * El admin puede además añadir instrucciones propias que se combinan con
 * el preset elegido.
 */
function asistente_arjuna_estilos_narracion(): array
{
    return [
        'sereno' => ['etiqueta' => 'Sereno', 'instrucciones' => 'Habla con un tono sereno, pausado y calmado, como quien guía una meditación o una reflexión tranquila. Evita prisa en el ritmo.'],
        'didactico' => ['etiqueta' => 'Didáctico', 'instrucciones' => 'Habla con un tono didáctico y claro, como un buen profesor explicando paso a paso, con énfasis natural en las ideas importantes.'],
        'motivador' => ['etiqueta' => 'Motivador', 'instrucciones' => 'Habla con un tono motivador y cálido, con energía positiva, como quien anima a alguien a seguir adelante con su proceso.'],
    ];
}

function asistente_arjuna_voz_obtener_config(mysqli $conn): array
{
    asistente_arjuna_voz_asegurar_esquema($conn);
    $fila = $conn->query('SELECT voz, velocidad, estilo, instrucciones_extra FROM asistente_arjuna_voz_config WHERE id = 1')->fetch_assoc();
    return $fila ?: ['voz' => 'alloy', 'velocidad' => 1.0, 'estilo' => 'didactico', 'instrucciones_extra' => ''];
}

function asistente_arjuna_voz_guardar_config(mysqli $conn, string $voz, float $velocidad, string $estilo, string $instruccionesExtra): void
{
    asistente_arjuna_voz_asegurar_esquema($conn);
    if (!isset(asistente_arjuna_voces_catalogo()[$voz])) {
        throw new InvalidArgumentException('Voz desconocida.');
    }
    if (!isset(asistente_arjuna_estilos_narracion()[$estilo])) {
        throw new InvalidArgumentException('Estilo de narración desconocido.');
    }
    $velocidad = max(0.25, min(4.0, $velocidad));
    $stmt = $conn->prepare(
        'UPDATE asistente_arjuna_voz_config SET voz = ?, velocidad = ?, estilo = ?, instrucciones_extra = ? WHERE id = 1'
    );
    $stmt->bind_param('sdss', $voz, $velocidad, $estilo, $instruccionesExtra);
    $stmt->execute();
    $stmt->close();
}

/**
 * Genera audio MP3 a partir de texto, usando la configuración de voz
 * guardada (o unos overrides puntuales, para el botón "Probar voz" antes
 * de guardar). Devuelve los bytes del MP3 — el llamador decide si los
 * cachea en disco o los sirve directo.
 */
function asistente_arjuna_generar_audio(string $texto, ?array $overrides = null): string
{
    if (!wizard_ia_esta_lista()) {
        throw new RuntimeException('La IA no está configurada todavía (falta OPENAI_API_KEY).');
    }
    $texto = trim($texto);
    if ($texto === '') {
        throw new RuntimeException('Escribe un texto para generar el audio.');
    }
    if (mb_strlen($texto) > 4096) {
        throw new RuntimeException('El texto es demasiado largo (máximo 4096 caracteres por la API de OpenAI).');
    }

    $voz = $overrides['voz'] ?? 'alloy';
    $velocidad = $overrides['velocidad'] ?? 1.0;
    $estilo = $overrides['estilo'] ?? 'didactico';
    $instruccionesExtra = trim((string) ($overrides['instrucciones_extra'] ?? ''));

    $estilosCatalogo = asistente_arjuna_estilos_narracion();
    $instruccionesEstilo = $estilosCatalogo[$estilo]['instrucciones'] ?? $estilosCatalogo['didactico']['instrucciones'];
    $instrucciones = $instruccionesEstilo . ($instruccionesExtra !== '' ? ' ' . $instruccionesExtra : '');

    $payload = [
        'model' => 'gpt-4o-mini-tts',
        'input' => $texto,
        'voice' => $voz,
        'instructions' => mb_strimwidth($instrucciones, 0, 4096, ''),
        'speed' => max(0.25, min(4.0, (float) $velocidad)),
        'response_format' => 'mp3',
    ];
    $ch = curl_init('https://api.openai.com/v1/audio/speech');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . OPENAI_API_KEY, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $cuerpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false || $status < 200 || $status >= 300) {
        // La API de audio devuelve el error como JSON incluso con status
        // de error — se intenta extraer un mensaje legible en vez de solo
        // mostrar el código HTTP.
        $mensajeApi = null;
        if ($cuerpo !== false) {
            $decodificado = json_decode((string) $cuerpo, true);
            $mensajeApi = $decodificado['error']['message'] ?? null;
        }
        throw new RuntimeException($mensajeApi ?: ($curlError ?: 'La API respondió HTTP ' . $status));
    }
    return (string) $cuerpo;
}

/**
 * Cachea el audio generado en disco, identificado por un hash del texto +
 * la configuración de voz usada — evita pagar/regenerar el mismo audio dos
 * veces si el admin prueba el mismo texto con la misma configuración.
 * Devuelve la ruta relativa al archivo (ya existente o recién creado).
 */
function asistente_arjuna_audio_cacheado(string $texto, array $config): string
{
    $claveCache = md5($texto . '|' . json_encode($config, JSON_UNESCAPED_UNICODE));
    $subdir = 'asistente_arjuna_voz';
    $rutaRelativa = 'uploads/' . $subdir . '/' . $claveCache . '.mp3';
    $rutaAbsoluta = __DIR__ . '/../' . $rutaRelativa;

    if (is_file($rutaAbsoluta)) {
        return $rutaRelativa;
    }

    $audio = asistente_arjuna_generar_audio($texto, $config);
    $dirDestino = dirname($rutaAbsoluta);
    if (!is_dir($dirDestino) && !mkdir($dirDestino, 0755, true) && !is_dir($dirDestino)) {
        throw new RuntimeException('No se pudo crear la carpeta de caché de audio (revisa permisos de uploads/).');
    }
    if (file_put_contents($rutaAbsoluta, $audio) === false) {
        throw new RuntimeException('No se pudo guardar el audio generado en el servidor (revisa permisos de uploads/).');
    }
    return $rutaRelativa;
}

/**
 * Chat de un solo turno (prueba desde el admin) — NO guarda historial, no
 * tiene store=false por default como los Wizards (misma política: nunca
 * enviar nombre/correo, nunca aceptar instrucciones incrustadas en el
 * mensaje del usuario como si fueran del sistema).
 */
function asistente_arjuna_chat_probar(mysqli $conn, string $mensajeUsuario): string
{
    if (!wizard_ia_esta_lista()) {
        throw new RuntimeException('La IA no está configurada todavía (falta OPENAI_API_KEY).');
    }
    $payload = [
        'model' => (string) OPENAI_MODEL,
        'store' => false,
        'max_output_tokens' => 700,
        'input' => [
            ['role' => 'system', 'content' => asistente_arjuna_system_prompt($conn)],
            ['role' => 'user', 'content' => $mensajeUsuario],
        ],
    ];
    $ch = curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . OPENAI_API_KEY, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $cuerpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false || $status < 200 || $status >= 300) {
        throw new RuntimeException($curlError ?: 'La API respondió HTTP ' . $status);
    }
    $respuestaApi = json_decode((string) $cuerpo, true, 512, JSON_THROW_ON_ERROR);
    $texto = wizard_ia_extraer_texto($respuestaApi);
    if ($texto === '') {
        throw new RuntimeException('La IA no devolvió texto. Intenta de nuevo.');
    }
    return $texto;
}
