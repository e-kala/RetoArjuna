<?php

/** Configuracion y calculo de eventos que comparten una misma pagina/inscripcion en cada ocurrencia. */
function eventos_recurrentes_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $columnas = [];
    foreach ($conn->query('SHOW COLUMNS FROM eventos')->fetch_all(MYSQLI_ASSOC) as $columna) {
        $columnas[$columna['Field']] = true;
    }
    if (!isset($columnas['recurrencia_activa'])) {
        $conn->query("ALTER TABLE eventos ADD COLUMN IF NOT EXISTS recurrencia_activa TINYINT(1) NOT NULL DEFAULT 0 AFTER fecha_fin");
    }
    if (!isset($columnas['recurrencia_frecuencia'])) {
        $conn->query("ALTER TABLE eventos ADD COLUMN IF NOT EXISTS recurrencia_frecuencia ENUM('diario','semanal','quincenal','mensual','trimestral','anual') NULL AFTER recurrencia_activa");
    }
    if (!isset($columnas['notificacion_evento_activa'])) {
        $conn->query("ALTER TABLE eventos ADD COLUMN IF NOT EXISTS notificacion_evento_activa TINYINT(1) NOT NULL DEFAULT 1 AFTER recurrencia_frecuencia");
    }
    if (!isset($columnas['notificacion_evento_audiencia'])) {
        $conn->query("ALTER TABLE eventos ADD COLUMN IF NOT EXISTS notificacion_evento_audiencia ENUM('registrados','app','miembros','inscritos') NOT NULL DEFAULT 'registrados' AFTER notificacion_evento_activa");
    }
    if (!isset($columnas['notificacion_evento_enviada_at'])) {
        $conn->query("ALTER TABLE eventos ADD COLUMN IF NOT EXISTS notificacion_evento_enviada_at DATETIME NULL AFTER notificacion_evento_audiencia");
        // Los eventos que ya existian antes de esta funcion no deben generar
        // una difusion tardia solo por volver a guardarlos en el admin.
        $conn->query('UPDATE eventos SET notificacion_evento_enviada_at = created_at WHERE notificacion_evento_enviada_at IS NULL');
    }
    $listo = true;
}

function evento_recurrencia_frecuencias(): array
{
    return [
        'diario' => 'Diario',
        'semanal' => 'Semanal',
        'quincenal' => 'Quincenal',
        'mensual' => 'Mensual',
        'trimestral' => 'Trimestral',
        'anual' => 'Anual',
    ];
}

function evento_notificacion_audiencias(): array
{
    return [
        'registrados' => 'Todos los usuarios registrados',
        'app' => 'Solo usuarios con la app activa',
        'miembros' => 'Solo miembros con membresía activa',
        'inscritos' => 'Solo inscritos en este evento',
    ];
}

/** Devuelve la proxima ocurrencia sin alterar la fecha base guardada. */
function evento_recurrencia_aplicar_fecha(array $evento, ?DateTimeImmutable $ahora = null): array
{
    if (empty($evento['recurrencia_activa']) || empty($evento['recurrencia_frecuencia']) || empty($evento['fecha_inicio'])) {
        return $evento;
    }
    $frecuencias = [
        'diario' => '+1 day', 'semanal' => '+1 week', 'quincenal' => '+2 weeks',
        'mensual' => '+1 month', 'trimestral' => '+3 months', 'anual' => '+1 year',
    ];
    $paso = $frecuencias[$evento['recurrencia_frecuencia']] ?? null;
    if ($paso === null) return $evento;

    $ahora = $ahora ?: new DateTimeImmutable('now');
    $inicioBase = new DateTimeImmutable($evento['fecha_inicio']);
    $inicio = $inicioBase;
    $limite = 10000;
    while ($inicio < $ahora && $limite-- > 0) {
        $inicio = $inicio->modify($paso);
    }
    if ($inicio === $inicioBase) return $evento;

    $evento['fecha_inicio_base'] = $evento['fecha_inicio'];
    $evento['fecha_inicio'] = $inicio->format('Y-m-d H:i:s');
    if (!empty($evento['fecha_fin'])) {
        $finBase = new DateTimeImmutable($evento['fecha_fin']);
        $duracion = max(0, $finBase->getTimestamp() - $inicioBase->getTimestamp());
        $evento['fecha_fin_base'] = $evento['fecha_fin'];
        $evento['fecha_fin'] = $inicio->modify('+' . $duracion . ' seconds')->format('Y-m-d H:i:s');
    }
    return $evento;
}

/** Columna de fecha de ocurrencia para "lecciones" que en realidad son grabaciones de un evento recurrente. */
function lecciones_grabaciones_asegurar_esquema(mysqli $conn): void
{
    static $listo = false;
    if ($listo) return;

    $columnas = [];
    foreach ($conn->query('SHOW COLUMNS FROM lecciones')->fetch_all(MYSQLI_ASSOC) as $columna) {
        $columnas[$columna['Field']] = true;
    }
    if (!isset($columnas['fecha_sesion'])) {
        $conn->query("ALTER TABLE lecciones ADD COLUMN IF NOT EXISTS fecha_sesion DATE NULL AFTER orden");
    }
    $listo = true;
}

function evento_recurrencia_guardar(mysqli $conn, int $eventoId, array $datos, bool $soloMiembros): void
{
    $frecuencia = (string) ($datos['recurrencia_frecuencia'] ?? '');
    $recurrenciaActiva = isset($datos['recurrencia_activa']) && isset(evento_recurrencia_frecuencias()[$frecuencia]) ? 1 : 0;
    if (!$recurrenciaActiva) $frecuencia = null;

    $notificar = isset($datos['notificacion_evento_activa']) ? 1 : 0;
    $audiencia = (string) ($datos['notificacion_evento_audiencia'] ?? 'registrados');
    if (!isset(evento_notificacion_audiencias()[$audiencia])) $audiencia = 'registrados';
    // Un evento exclusivo nunca se anuncia a personas que no sean miembros,
    // aun si el navegador envia manualmente otra opcion.
    if ($soloMiembros && in_array($audiencia, ['registrados', 'app'], true)) $audiencia = 'miembros';

    $stmt = $conn->prepare(
        'UPDATE eventos SET recurrencia_activa=?, recurrencia_frecuencia=?, notificacion_evento_activa=?, notificacion_evento_audiencia=? WHERE id=?'
    );
    $stmt->bind_param('isisi', $recurrenciaActiva, $frecuencia, $notificar, $audiencia, $eventoId);
    $stmt->execute();
    $stmt->close();
}

