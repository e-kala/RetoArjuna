<?php
// Datos de ensayo de la vista previa del Wizard (W08). Lo que el admin agrega
// a mano mientras prueba un Wizard («Agregar cambio», «Agregar acción») vive
// solo en su sesión de PHP: nunca se escribe en Mi proceso. Los ids empiezan en
// WIZARD_ENSAYO_BASE para no chocar con ids reales (las columnas proceso_id y
// accion_id de la sesión no tienen llave foránea).
//
// Solo se aceptan cuando el código lo permite explícitamente con
// wizard_ensayo_permitir(true): la página en vista previa, el inicio de una
// vista previa y los endpoints que trabajan sobre una sesión es_preview=1.

const WIZARD_ENSAYO_BASE = 4000000000;

function wizard_ensayo_permitir(?bool $valor = null): bool
{
    static $permitido = false;
    if ($valor !== null) $permitido = $valor && (($_SESSION['rol'] ?? '') === 'admin');
    return $permitido;
}

function wizard_ensayo_es_id(int $id): bool
{
    return $id >= WIZARD_ENSAYO_BASE;
}

function &wizard_ensayo_datos(): array
{
    if (!isset($_SESSION['wizard_ensayo']) || !is_array($_SESSION['wizard_ensayo'])) {
        $_SESSION['wizard_ensayo'] = ['siguiente' => WIZARD_ENSAYO_BASE, 'cambios' => [], 'acciones' => []];
    }
    return $_SESSION['wizard_ensayo'];
}

function wizard_ensayo_nuevo_id(): int
{
    $d = &wizard_ensayo_datos();
    $d['siguiente'] = max(WIZARD_ENSAYO_BASE, (int) ($d['siguiente'] ?? WIZARD_ENSAYO_BASE)) + 1;
    return (int) $d['siguiente'];
}

function wizard_ensayo_crear_cambio(string $cambio, string $area): array
{
    $d = &wizard_ensayo_datos();
    $id = wizard_ensayo_nuevo_id();
    $d['cambios'][$id] = ['id' => $id, 'cambio' => $cambio, 'area' => $area, 'estado' => 'activo', 'motivacion' => '', 'origen' => 'Vista previa', 'updated_at' => date('Y-m-d H:i:s'), 'fuentes' => [], 'ensayo' => true];
    return $d['cambios'][$id];
}

/** Acción de ensayo; el cambio puede ser real (del admin) o de ensayo. */
function wizard_ensayo_crear_accion(int $procesoId, string $descripcion): array
{
    $d = &wizard_ensayo_datos();
    $id = wizard_ensayo_nuevo_id();
    $d['acciones'][$id] = ['id' => $id, 'proceso_id' => $procesoId, 'descripcion' => $descripcion, 'estado' => 'en_consideracion', 'efectividad' => 'sin_evaluar', 'tipo' => 'tarea', 'fecha' => null, 'hora' => null, 'notas' => '', 'updated_at' => date('Y-m-d H:i:s'), 'ensayo' => true];
    return $d['acciones'][$id];
}

function wizard_ensayo_cambio(int $id): ?array
{
    if (!wizard_ensayo_permitir() || !wizard_ensayo_es_id($id)) return null;
    $d = wizard_ensayo_datos();
    return $d['cambios'][$id] ?? null;
}

function wizard_ensayo_accion(int $id): ?array
{
    if (!wizard_ensayo_permitir() || !wizard_ensayo_es_id($id)) return null;
    $d = wizard_ensayo_datos();
    return $d['acciones'][$id] ?? null;
}

/** Acciones de ensayo de un cambio (real o de ensayo). */
function wizard_ensayo_acciones_de(int $procesoId): array
{
    if (!wizard_ensayo_permitir()) return [];
    $d = wizard_ensayo_datos();
    return array_values(array_filter($d['acciones'] ?? [], static fn ($a) => (int) $a['proceso_id'] === $procesoId));
}

/**
 * Agrega los cambios y acciones de ensayo a una lista con la forma de
 * wizard_procesos_usuario(). Fuera de la vista previa la devuelve intacta.
 */
function wizard_ensayo_mezclar(array $procesos): array
{
    if (!wizard_ensayo_permitir()) return $procesos;
    $d = wizard_ensayo_datos();
    foreach ($procesos as &$p) {
        foreach (wizard_ensayo_acciones_de((int) $p['id']) as $a) $p['acciones'][] = $a;
    }
    unset($p);
    foreach ($d['cambios'] ?? [] as $c) {
        $c['acciones'] = wizard_ensayo_acciones_de((int) $c['id']);
        array_unshift($procesos, $c);
    }
    return $procesos;
}

function wizard_ensayo_vaciar(): void
{
    unset($_SESSION['wizard_ensayo']);
}
