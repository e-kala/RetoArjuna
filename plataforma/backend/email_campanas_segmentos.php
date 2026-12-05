<?php
// Lógica de segmentación compartida entre email_campana_form.php (contar y
// crear la campaña) y email_campana_enviar_lote.php (resolver el mismo
// segmento lote por lote) — un solo lugar para la definición de cada
// segmento, para que contar y enviar nunca puedan divergir.

// Mismo criterio de "inactivo" que panel/admin/inactividad.php (30+ días
// sin ultimo_login, o desde created_at si nunca inició sesión). "Sin
// compra" mira solo pagos confirmados (no inscripciones gratuitas) — es la
// definición más útil para una campaña de "todavía no compras nada".
function email_campana_segmento_sql(string $segmento): string
{
    return match ($segmento) {
        'inactivos' => "SELECT id, username_cache, email_cache FROM usuarios_perfil
                         WHERE activo = 1
                           AND COALESCE(ultimo_login, created_at) < DATE_SUB(NOW(), INTERVAL 30 DAY)
                         ORDER BY id",
        'miembros' => "SELECT DISTINCT u.id, u.username_cache, u.email_cache FROM usuarios_perfil u
                        JOIN membresia_suscripciones s ON s.usuario_id = u.id
                        WHERE u.activo = 1 AND s.estado = 'activa'
                          AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW())
                        ORDER BY u.id",
        'sin_compra' => "SELECT id, username_cache, email_cache FROM usuarios_perfil u
                          WHERE activo = 1
                            AND NOT EXISTS (SELECT 1 FROM pagos p WHERE p.usuario_id = u.id AND p.estado = 'confirmado')
                          ORDER BY id",
        default => "SELECT id, username_cache, email_cache FROM usuarios_perfil WHERE activo = 1 ORDER BY id",
    };
}

function email_campana_contar(mysqli $conn, string $segmento): int
{
    $sql = email_campana_segmento_sql($segmento);
    return (int) $conn->query("SELECT COUNT(*) AS n FROM ({$sql}) t")->fetch_assoc()['n'];
}

$GLOBALS['email_campana_segmento_label'] = [
    'todos' => 'Todos los usuarios activos',
    'inactivos' => 'Inactivos (30+ días sin iniciar sesión)',
    'miembros' => 'Miembros activos',
    'sin_compra' => 'Sin ninguna compra confirmada',
    'personalizado' => 'Personalizado (construir condiciones)',
];

// ---------------------------------------------------------------------
// Condiciones combinables ("Personalizado") — cada condición es
// {campo, operador, valor}; email_condiciones_definicion() es el único
// catálogo de campos válidos, compartido por el formulario (listar
// opciones) y el backend (validar lo que llega del POST antes de armar SQL).
// ---------------------------------------------------------------------

function email_condiciones_definicion(): array
{
    return [
        'antiguedad_mas' => ['etiqueta' => 'Registrado hace más de (días)', 'tipo' => 'dias'],
        'antiguedad_menos' => ['etiqueta' => 'Registrado hace menos de (días)', 'tipo' => 'dias'],
        'inactivo_mas' => ['etiqueta' => 'Inactivo hace más de (días sin sesión)', 'tipo' => 'dias'],
        'tiene_membresia' => ['etiqueta' => 'Tiene membresía activa', 'tipo' => 'ninguno'],
        'sin_membresia' => ['etiqueta' => 'No tiene membresía activa', 'tipo' => 'ninguno'],
        'con_compra' => ['etiqueta' => 'Tiene alguna compra confirmada', 'tipo' => 'ninguno'],
        'sin_compra' => ['etiqueta' => 'Nunca ha comprado nada', 'tipo' => 'ninguno'],
        'tiene_app' => ['etiqueta' => 'Tiene la app Android activa', 'tipo' => 'ninguno'],
        'inscrito_curso' => ['etiqueta' => 'Inscrito a este curso', 'tipo' => 'curso'],
        'no_inscrito_curso' => ['etiqueta' => 'NO inscrito a este curso', 'tipo' => 'curso'],
        'inscrito_evento' => ['etiqueta' => 'Inscrito a este evento', 'tipo' => 'evento'],
        'no_inscrito_evento' => ['etiqueta' => 'NO inscrito a este evento', 'tipo' => 'evento'],
        'es_admin' => ['etiqueta' => 'Es administrador (todos)', 'tipo' => 'ninguno'],
        'admin_especifico' => ['etiqueta' => 'Es este administrador', 'tipo' => 'admin'],
    ];
}

/**
 * Condición SQL (sin paréntesis propios) para una condición individual ya
 * validada contra email_condiciones_definicion(). $conn solo se usa para
 * escapar $valor en los casos que lo necesitan (día/id siempre se castean a
 * entero, nunca se interpolan como texto).
 */
function email_condicion_individual_sql(mysqli $conn, string $campo, $valor): ?string
{
    $dias = max(0, (int) $valor);
    $contenidoId = max(0, (int) $valor);

    return match ($campo) {
        'antiguedad_mas' => "u.created_at < DATE_SUB(NOW(), INTERVAL {$dias} DAY)",
        'antiguedad_menos' => "u.created_at >= DATE_SUB(NOW(), INTERVAL {$dias} DAY)",
        'inactivo_mas' => "COALESCE(u.ultimo_login, u.created_at) < DATE_SUB(NOW(), INTERVAL {$dias} DAY)",
        'tiene_membresia' => "EXISTS (SELECT 1 FROM membresia_suscripciones s WHERE s.usuario_id = u.id AND s.estado = 'activa' AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW()))",
        'sin_membresia' => "NOT EXISTS (SELECT 1 FROM membresia_suscripciones s WHERE s.usuario_id = u.id AND s.estado = 'activa' AND (s.periodo_actual_fin IS NULL OR s.periodo_actual_fin >= NOW()))",
        'con_compra' => "EXISTS (SELECT 1 FROM pagos p WHERE p.usuario_id = u.id AND p.estado = 'confirmado')",
        'sin_compra' => "NOT EXISTS (SELECT 1 FROM pagos p WHERE p.usuario_id = u.id AND p.estado = 'confirmado')",
        'tiene_app' => "EXISTS (SELECT 1 FROM push_dispositivos pd WHERE pd.usuario_id = u.id AND pd.activo = 1)",
        'inscrito_curso' => "EXISTS (SELECT 1 FROM curso_inscripciones ci WHERE ci.usuario_id = u.id AND ci.curso_id = {$contenidoId})",
        'no_inscrito_curso' => "NOT EXISTS (SELECT 1 FROM curso_inscripciones ci WHERE ci.usuario_id = u.id AND ci.curso_id = {$contenidoId})",
        'inscrito_evento' => "EXISTS (SELECT 1 FROM evento_inscripciones ei WHERE ei.usuario_id = u.id AND ei.evento_id = {$contenidoId})",
        'no_inscrito_evento' => "NOT EXISTS (SELECT 1 FROM evento_inscripciones ei WHERE ei.usuario_id = u.id AND ei.evento_id = {$contenidoId})",
        'es_admin' => "u.rol = 'admin'",
        'admin_especifico' => "(u.rol = 'admin' AND u.id = {$contenidoId})",
        default => null,
    };
}

/**
 * Arma la query completa a partir de condiciones ya validadas (ver
 * email_condiciones_sanitizar()). $operadorLogico es 'AND' u 'OR' — toda la
 * cadena de condiciones usa el mismo conector, no se mezclan ambos en una
 * misma regla (mantiene el constructor simple de usar y de leer).
 */
function email_condiciones_audiencia_sql(mysqli $conn, array $condiciones, string $operadorLogico): string
{
    $operadorLogico = $operadorLogico === 'OR' ? 'OR' : 'AND';
    // tiene_app depende de push_dispositivos, que vive en push.php — solo se
    // asegura el esquema si de verdad se usa esa condición, para no acoplar
    // este archivo a push.php en el caso común que no la usa.
    $usaCondicionApp = !empty(array_filter($condiciones, static fn($c) => ($c['campo'] ?? '') === 'tiene_app'));
    if ($usaCondicionApp && function_exists('push_asegurar_esquema')) {
        push_asegurar_esquema();
    }
    $piezas = [];
    foreach ($condiciones as $cond) {
        $sql = email_condicion_individual_sql($conn, $cond['campo'], $cond['valor'] ?? null);
        if ($sql !== null) {
            $piezas[] = $sql;
        }
    }
    if (!$piezas) {
        return "SELECT id, username_cache, email_cache FROM usuarios_perfil u WHERE u.activo = 1 ORDER BY u.id";
    }
    $where = implode(" {$operadorLogico} ", array_map(static fn($p) => "({$p})", $piezas));
    return "SELECT id, username_cache, email_cache FROM usuarios_perfil u WHERE u.activo = 1 AND ({$where}) ORDER BY u.id";
}

/**
 * Lee $_POST['condiciones'] (array de {campo, valor}) y $_POST['operador_logico'],
 * descarta cualquier campo que no esté en el catálogo (nunca confía en lo que
 * llega del formulario) y devuelve [condiciones_validas, operador_logico] listo
 * para json_encode y para pasar a email_condiciones_audiencia_sql().
 */
function email_condiciones_sanitizar(array $post): array
{
    $definicion = email_condiciones_definicion();
    $operadorLogico = ($post['operador_logico'] ?? 'AND') === 'OR' ? 'OR' : 'AND';
    $condicionesRaw = $post['condiciones'] ?? [];
    $condiciones = [];
    if (is_array($condicionesRaw)) {
        foreach ($condicionesRaw as $cond) {
            $campo = (string) ($cond['campo'] ?? '');
            if (!isset($definicion[$campo])) {
                continue;
            }
            $tipo = $definicion[$campo]['tipo'];
            $valor = $tipo === 'ninguno' ? null : (int) ($cond['valor'] ?? 0);
            if ($tipo !== 'ninguno' && $valor <= 0) {
                continue;
            }
            $condiciones[] = ['campo' => $campo, 'valor' => $valor];
        }
    }
    return [$condiciones, $operadorLogico];
}

/**
 * Resuelve la query de un segmento ya guardado en email_campanas — si es
 * 'personalizado', decodifica condiciones_json; si es uno de los segmentos
 * fijos legados, usa email_campana_segmento_sql() como siempre. Único punto
 * usado tanto al contar en el formulario como al enviar cada lote, para que
 * nunca diverjan entre sí.
 */
function email_campana_resolver_sql(mysqli $conn, string $segmento, ?string $condicionesJson): string
{
    if ($segmento === 'personalizado') {
        $datos = json_decode((string) $condicionesJson, true) ?: [];
        $condiciones = is_array($datos['condiciones'] ?? null) ? $datos['condiciones'] : [];
        $operadorLogico = ($datos['operador_logico'] ?? 'AND') === 'OR' ? 'OR' : 'AND';
        return email_condiciones_audiencia_sql($conn, $condiciones, $operadorLogico);
    }
    return email_campana_segmento_sql($segmento);
}
