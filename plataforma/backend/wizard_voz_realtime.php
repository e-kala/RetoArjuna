<?php
// Conversación de voz en tiempo real para un bloque de Wizard (prototipo).
// La clave permanente de OpenAI solo se usa aquí, en el servidor: el navegador
// recibe un token efímero que caduca y no puede usarse para otras operaciones.
// El servidor define las instrucciones y las herramientas de la sesión; el
// modelo no escribe datos por su cuenta (ver confirmar_respuesta en la página
// de prueba, que de momento solo registra el resumen).

const WIZARD_VOZ_REALTIME_MODELO = 'gpt-realtime-2.1';

function wizard_voz_realtime_disponible(): bool
{
    return function_exists('curl_init')
        && defined('OPENAI_API_KEY')
        && config_esta_lista((string) OPENAI_API_KEY);
}

/**
 * Crea un token efímero para una sesión de un bloque de Wizard.
 * Devuelve el valor del token y su caducidad (timestamp Unix).
 */
function wizard_voz_realtime_token(string $instrucciones): array
{
    $payload = [
        'session' => [
            'type' => 'realtime',
            'model' => WIZARD_VOZ_REALTIME_MODELO,
            'instructions' => mb_strimwidth($instrucciones, 0, 6000, ''),
            'audio' => [
                'input' => [
                    'transcription' => ['model' => 'gpt-4o-mini-transcribe'],
                    'turn_detection' => ['type' => 'server_vad', 'interrupt_response' => true],
                ],
                'output' => ['voice' => 'alloy'],
            ],
            'tools' => [[
                'type' => 'function',
                'name' => 'confirmar_respuesta',
                'description' => 'Úsala solo después de que el estudiante confirme en voz el resumen de su respuesta.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['resumen' => ['type' => 'string']],
                    'required' => ['resumen'],
                ],
            ]],
            'tool_choice' => 'auto',
        ],
    ];

    $ch = curl_init('https://api.openai.com/v1/realtime/client_secrets');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . OPENAI_API_KEY, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    $cuerpo = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    $decodificado = $cuerpo !== false ? json_decode((string) $cuerpo, true) : null;
    if ($cuerpo === false || $status < 200 || $status >= 300 || empty($decodificado['value'])) {
        throw new RuntimeException($decodificado['error']['message'] ?? ($curlError ?: 'La API respondió HTTP ' . $status));
    }
    return ['valor' => (string) $decodificado['value'], 'expira' => (int) ($decodificado['expires_at'] ?? 0)];
}
