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
