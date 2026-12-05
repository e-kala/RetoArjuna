<?php
/**
 * Usuario DEMO con datos de prueba en todas las áreas de «Mi espacio»
 * (cursos, eventos, compras, membresía, reconocimientos, Mi Proceso, Wizards,
 * foro, notificaciones, comisiones, actividad), para ver la plataforma «en uso».
 *
 * Pensado para local o pruebas.arjuna.mx. En arjuna.mx solo corre si el
 * archivo temporal además define SEED_DEMO_PRODUCCION (decisión de Eka,
 * 2026-12-05), y entonces en MODO PRODUCCIÓN: sin foro (sería público), sin
 * pagos/comisiones/retiros (cuentan como dinero en Admin), sin calificaciones
 * ni likes (se ven en las fichas públicas) y solo en eventos sin cupo (no
 * ocupa lugares reales). Crea dos cuentas es_prueba=1:
 *   - demo.pruebas@pruebas.arjuna.mx      (la cuenta a visualizar)
 *   - companero.demo@pruebas.arjuna.mx    (comprador/actor: compras con su
 *     enlace de comisiones, respuestas en el foro)
 * Si ya existen se borran (ON DELETE CASCADE) y se regeneran desde cero.
 * La contraseña se genera al vuelo y solo se imprime en la salida; nunca va al
 * repo. Los administradores también pueden entrar sin contraseña con
 * Admin → «Ver como cuenta de prueba».
 *
 * Uso:
 *   CLI:  php scripts/seed_usuario_demo.php
 *   Web:  un archivo temporal define SEED_DEMO_TOKEN y hace require de este;
 *         se llama con ?t=TOKEN y se borra al terminar.
 * El contenido (cursos, eventos, wizards…) se elige dinámicamente del entorno:
 * si un área no tiene contenido publicado, se omite y se informa.
 */

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    if (!defined('SEED_DEMO_TOKEN') || !hash_equals(SEED_DEMO_TOKEN, (string) ($_GET['t'] ?? ''))) {
        http_response_code(404);
        exit;
    }
}
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
$modoProd = in_array($host, ['arjuna.mx', 'www.arjuna.mx'], true);
if ($modoProd && !defined('SEED_DEMO_PRODUCCION')) {
    exit("En producción falta SEED_DEMO_PRODUCCION (modo producción: sin foro ni dinero).\n");
}

$base = is_dir(__DIR__ . '/backend') ? __DIR__ : __DIR__ . '/../plataforma';
require_once $base . '/backend/conexion.php';
require_once $base . '/backend/wizard_procesos.php';
require_once $base . '/backend/comisiones.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

const DEMO_EMAIL = 'demo.pruebas@pruebas.arjuna.mx';
const COMP_EMAIL = 'companero.demo@pruebas.arjuna.mx';

$log = [];
$omitido = [];
$say = static function (string $t) use (&$log) { $log[] = $t; };

// ---------- utilidades ----------
$columnasCache = [];
$columnas = static function (string $tabla) use ($conn, &$columnasCache): array {
    if (!isset($columnasCache[$tabla])) {
        $s = $conn->prepare('SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
        $s->bind_param('s', $tabla);
        $s->execute();
        $columnasCache[$tabla] = array_column($s->get_result()->fetch_all(MYSQLI_NUM), 0);
        $s->close();
    }
    return $columnasCache[$tabla];
};
$existeTabla = static fn(string $t): bool => (bool) $columnas($t);
/** INSERT solo con las columnas que existan en este entorno. Devuelve insert_id. */
$ins = static function (string $tabla, array $fila, bool $ignorar = false) use ($conn, $columnas): int {
    $validas = array_flip($columnas($tabla));
    $fila = array_intersect_key($fila, $validas);
    $cols = array_keys($fila);
    $sql = 'INSERT ' . ($ignorar ? 'IGNORE ' : '') . "INTO `$tabla` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $s = $conn->prepare($sql);
    $vals = array_values(array_map(static fn($v) => $v === null ? null : (string) $v, $fila));
    $s->bind_param(str_repeat('s', count($vals)), ...$vals);
    $s->execute();
    $id = (int) $s->insert_id;
    $s->close();
    return $id;
};
$filas = static function (string $sql, string $tipos = '', array $params = []) use ($conn): array {
    $s = $conn->prepare($sql);
    if ($tipos !== '') $s->bind_param($tipos, ...$params);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
};
$hace = static fn(string $rel, string $hora = ''): string => date('Y-m-d' . ($hora === '' ? ' H:i:s' : ''), strtotime($rel)) . ($hora !== '' ? " $hora" : '');
$dia = static fn(string $rel): string => date('Y-m-d', strtotime($rel));

// ---------- 0. limpiar versión anterior ----------
$previos = $filas('SELECT id FROM usuarios_perfil WHERE email_cache IN (?, ?)', 'ss', [DEMO_EMAIL, COMP_EMAIL]);
foreach ($previos as $p) {
    $pid = (int) $p['id'];
    if ($existeTabla('comision_promotores')) {
        $prom = $filas('SELECT id FROM comision_promotores WHERE usuario_id = ?', 'i', [$pid]);
        foreach ($prom as $pr) {
            $conn->query('DELETE FROM comisiones WHERE promotor_id = ' . (int) $pr['id']);
            $conn->query('DELETE FROM comision_retiros WHERE promotor_id = ' . (int) $pr['id']);
        }
    }
    // Temas del foro: recalcular contadores de los temas ajenos en los que respondió.
    $conn->query("DELETE FROM usuarios_perfil WHERE id = $pid");
}
if ($previos) $say('Cuentas demo anteriores eliminadas: ' . count($previos));

// ---------- 1. cuentas ----------
$password = (PHP_SAPI === 'cli' ? ($argv[1] ?? '') : (string) ($_GET['p'] ?? ''));
if ($password === '') $password = 'Demo-' . bin2hex(random_bytes(4)) . '!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$demo = $ins('usuarios_perfil', [
    'rol' => 'estudiante', 'password_hash' => $hash, 'activo' => 1, 'es_prueba' => 1,
    'perfil_publico' => 1, 'username_cache' => 'DemoPruebas', 'email_cache' => DEMO_EMAIL,
    'email_verificado_at' => $hace('-75 days'), 'created_at' => $hace('-75 days'), 'ultimo_login' => $hace('-1 hour'),
    'registro_origen' => 'seed_usuario_demo', 'registro_utm' => 'whatsapp/demo',
]);
$comp = $modoProd ? 0 : $ins('usuarios_perfil', [
    'rol' => 'estudiante', 'password_hash' => $hash, 'activo' => 1, 'es_prueba' => 1, 'perfil_publico' => 1,
    'username_cache' => 'CompaneroDemo', 'email_cache' => COMP_EMAIL, 'email_verificado_at' => $hace('-40 days'),
    'created_at' => $hace('-40 days'), 'ultimo_login' => $hace('-2 days'), 'registro_origen' => 'seed_usuario_demo',
]);
$say($modoProd ? "Cuenta demo #$demo creada (es_prueba=1; sin compañero en producción)." : "Cuenta demo #$demo y compañero #$comp creadas (es_prueba=1).");

// ---------- 2. contenido disponible en este entorno ----------
$cursos = $filas("SELECT c.id, c.titulo, c.precio, c.gratuito, (SELECT COUNT(*) FROM lecciones l WHERE l.curso_id = c.id) n
                  FROM cursos c WHERE c.activo = 1 ORDER BY n DESC, c.id DESC LIMIT 3");
$sinCupo = $modoProd ? ' AND (e.cupo_maximo IS NULL OR e.cupo_maximo = 0)' : '';
$eventosPasados = $filas("SELECT e.id, e.titulo, e.precio, (SELECT COUNT(*) FROM lecciones l WHERE l.evento_id = e.id) n
                          FROM eventos e WHERE e.activo = 1 AND e.fecha_inicio < NOW()$sinCupo ORDER BY n DESC, e.fecha_inicio DESC LIMIT 1");
$eventosFuturos = $filas("SELECT e.id, e.titulo, e.precio, (SELECT COUNT(*) FROM lecciones l WHERE l.evento_id = e.id) n
                          FROM eventos e WHERE e.activo = 1 AND e.fecha_inicio >= NOW()$sinCupo ORDER BY n DESC, e.fecha_inicio ASC LIMIT 2");
$producto = $filas('SELECT id, nombre, precio FROM productos WHERE activo = 1 ORDER BY id LIMIT 1')[0] ?? null;
$membresia = $filas('SELECT id, nombre, precio FROM membresias WHERE activo = 1 ORDER BY orden, id LIMIT 1')[0] ?? null;
$leccionesDe = static fn(string $campo, int $id): array => $filas("SELECT id, titulo FROM lecciones WHERE $campo = ? ORDER BY orden, id", 'i', [$id]);

// ---------- 3. cursos: uno terminado, uno a medias, uno con pago pendiente ----------
$progreso = static function (string $campo, int $contenidoId, array $lecciones, int $completas, string $haceDias) use ($ins, $demo, $hace): void {
    foreach ($lecciones as $i => $l) {
        $ok = $i < $completas;
        if (!$ok && $i > $completas) break;
        $ins('progreso', [
            'usuario_id' => $demo, $campo => $contenidoId, 'leccion_id' => (int) $l['id'], 'completado' => $ok ? 1 : 0,
            'tiempo_visto_seg' => $ok ? 1500 : 420, 'ultimo_acceso' => $hace("-$haceDias days +$i hours"), 'created_at' => $hace("-$haceDias days"),
        ], true);
    }
};
$pago = static function (int $usuario, array $item, string $estado, string $cuando, ?string $metodo = 'transferencia') use ($ins, $hace, $modoProd): int {
    if ($modoProd) return 0; // en producción contaría como venta en Admin
    return $ins('pagos', $item + [
        'usuario_id' => $usuario, 'cantidad' => 1, 'metodo_pago' => $metodo, 'modo' => 'prueba',
        'transaccion_id' => 'DEMO-' . strtoupper(bin2hex(random_bytes(4))), 'estado' => $estado,
        'fecha_pago' => $hace($cuando), 'fecha_validacion' => $estado === 'confirmado' ? $hace($cuando . ' +3 hours') : null,
        'created_at' => $hace($cuando),
    ]);
};
$certificado = static function (string $tipo, int $id, string $cuando) use ($ins, $demo, $hace): void {
    $ins('certificados', [
        'usuario_id' => $demo, $tipo . '_id' => $id, 'tipo' => $tipo, 'nombre_certificado' => 'Demo Pruebas',
        'codigo' => 'DEMO-' . strtoupper(bin2hex(random_bytes(5))), 'fecha_emision' => $hace($cuando),
    ]);
};
$cursoTerminado = $cursos[0] ?? null;
$cursoMedias = $cursos[1] ?? null;
$cursoPendiente = $cursos[2] ?? null;
if ($cursoTerminado) {
    $ins('curso_inscripciones', ['usuario_id' => $demo, 'curso_id' => $cursoTerminado['id'], 'metodo' => 'propio', 'created_at' => $hace('-60 days')]);
    $lecs = $leccionesDe('curso_id', (int) $cursoTerminado['id']);
    $progreso('curso_id', (int) $cursoTerminado['id'], $lecs, count($lecs), '55');
    if ((float) $cursoTerminado['precio'] > 0 && !(int) $cursoTerminado['gratuito']) $pago($demo, ['curso_id' => $cursoTerminado['id'], 'monto' => $cursoTerminado['precio']], 'confirmado', '-60 days', 'stripe');
    if ($lecs) $certificado('curso', (int) $cursoTerminado['id'], '-30 days');
    if (!$modoProd) $ins('calificaciones', ['usuario_id' => $demo, 'curso_id' => $cursoTerminado['id'], 'puntuacion' => 5, 'comentario' => 'Muy claro y práctico. (dato de prueba)', 'created_at' => $hace('-29 days')]);
    $say("Curso terminado: «{$cursoTerminado['titulo']}» (" . count($lecs) . ' lecciones, certificado' . ($modoProd ? '' : ', calificación 5') . ').');
}
if ($cursoMedias) {
    $ins('curso_inscripciones', ['usuario_id' => $demo, 'curso_id' => $cursoMedias['id'], 'metodo' => 'propio', 'created_at' => $hace('-20 days')]);
    $lecs = $leccionesDe('curso_id', (int) $cursoMedias['id']);
    $progreso('curso_id', (int) $cursoMedias['id'], $lecs, intdiv(count($lecs), 2), '6'); // nunca todas: si no, la plataforma emite el certificado
    $say("Curso a medias: «{$cursoMedias['titulo']}».");
}
if ($cursoPendiente && (float) $cursoPendiente['precio'] > 0 && !$modoProd) {
    $pago($demo, ['curso_id' => $cursoPendiente['id'], 'monto' => $cursoPendiente['precio'], 'comprobante_url' => null], 'pendiente', '-1 days');
    $say("Pago por transferencia pendiente de validar: «{$cursoPendiente['titulo']}».");
}

// ---------- 4. eventos: uno pasado (asistió + reconocimiento) y uno/dos futuros ----------
if ($ev = $eventosPasados[0] ?? null) {
    $ins('evento_inscripciones', ['usuario_id' => $demo, 'evento_id' => $ev['id'], 'estado' => 'asistio', 'metodo' => 'propio', 'created_at' => $hace('-50 days')]);
    if ((float) $ev['precio'] > 0) $pago($demo, ['evento_id' => $ev['id'], 'monto' => $ev['precio']], 'confirmado', '-50 days', 'stripe');
    $lecs = $leccionesDe('evento_id', (int) $ev['id']);
    $progreso('evento_id', (int) $ev['id'], $lecs, count($lecs), '45');
    $certificado('evento', (int) $ev['id'], '-40 days');
    if (!$modoProd) $ins('calificaciones', ['usuario_id' => $demo, 'evento_id' => $ev['id'], 'puntuacion' => 4, 'comentario' => 'Me ayudó a ordenar mis prioridades. (dato de prueba)', 'created_at' => $hace('-39 days')]);
    $say("Evento pasado: «{$ev['titulo']}» (asistió, reconocimiento" . ($modoProd ? '' : ', calificación 4') . ").");
}
foreach ($eventosFuturos as $i => $ev) {
    $ins('evento_inscripciones', ['usuario_id' => $demo, 'evento_id' => $ev['id'], 'estado' => 'inscrito', 'metodo' => $i === 0 ? 'propio' : 'membresia_regular', 'created_at' => $hace('-' . (8 + $i) . ' days')]);
    if ($i === 0 && (float) $ev['precio'] > 0) $pago($demo, ['evento_id' => $ev['id'], 'monto' => $ev['precio']], 'confirmado', '-8 days', 'stripe');
    if (!$modoProd) $ins('contenido_likes', ['usuario_id' => $demo, 'tipo' => 'evento', 'contenido_id' => $ev['id']], true);
    $say("Evento próximo inscrito: «{$ev['titulo']}».");
}
if (!$eventosPasados && !$eventosFuturos) $omitido[] = 'eventos (no hay eventos activos)';
if ($cursoTerminado) if (!$modoProd) $ins('contenido_likes', ['usuario_id' => $demo, 'tipo' => 'curso', 'contenido_id' => $cursoTerminado['id']], true);

// ---------- 5. producto y membresía ----------
if ($producto && !$modoProd) {
    $pago($demo, ['producto_id' => $producto['id'], 'monto' => $producto['precio'], 'direccion_envio' => 'Calle de Prueba 123, CDMX (dato de prueba)'], 'confirmado', '-25 days', 'stripe');
    $say("Compra de producto: «{$producto['nombre']}».");
}
if ($membresia) {
    $suscripcionId = $ins('membresia_suscripciones', [
        'usuario_id' => $demo, 'membresia_id' => $membresia['id'], 'metodo' => 'manual', 'modo' => 'prueba', 'renovacion_automatica' => 0,
        'fecha_inicio' => $dia('-70 days'), 'estado' => 'activa', 'periodo_actual_fin' => $hace('+20 days'), 'created_at' => $hace('-70 days'),
    ]);
    $say("Membresía activa (manual, sin Stripe) «{$membresia['nombre']}» hasta " . $dia('+20 days') . '.');
} else {
    $omitido[] = 'membresía (no hay membresías activas)';
}

// ---------- 6. audio: posición guardada y marcador personal ----------
$audio = $filas("SELECT a.id, a.leccion_id FROM leccion_audios a JOIN lecciones l ON l.id = a.leccion_id
                 JOIN progreso p ON p.leccion_id = l.id AND p.usuario_id = ? ORDER BY a.id LIMIT 1", 'i', [$demo])[0] ?? null;
if ($audio) {
    $ins('audio_progreso', ['usuario_id' => $demo, 'audio_id' => $audio['id'], 'posicion_seg' => 312, 'duracion_seg' => 1200, 'finalizado' => 0], true);
    $ins('audio_marcadores', ['audio_id' => $audio['id'], 'usuario_id' => $demo, 'alcance' => 'personal', 'posicion_seg' => 185, 'titulo' => 'Volver a escuchar', 'nota' => 'La parte sobre el hábito diario. (dato de prueba)', 'activo' => 1]);
    $say('Audio con posición guardada (5:12) y un marcador personal.');
} else {
    $omitido[] = 'audio (ninguna lección inscrita tiene audio)';
}

// ---------- 7. Mi Proceso ----------
wizard_procesos_asegurar_esquema($conn);
$hist = static function (int $proceso, string $texto, string $cuando) use ($ins, $demo, $hace): void {
    $ins('usuario_wizard_procesos_historial', ['proceso_id' => $proceso, 'usuario_id' => $demo, 'descripcion' => $texto, 'created_at' => $hace($cuando)]);
};
$areaSat = static function (string $area, string $sat) use ($ins, $demo): void {
    $ins('usuario_wizard_areas', ['usuario_id' => $demo, 'area_clave' => wizard_procesos_area_clave($area), 'area' => $area, 'satisfaccion' => $sat], true);
};
$areaSat('Salud / cuidado personal', 'insatisfactoria');
$areaSat('Trabajo / profesión', 'no_seguro');
$areaSat('Relación de pareja', 'satisfactoria');

$procesos = [
    [
        'area' => 'Salud / cuidado personal', 'cambio' => 'Dormir antes de las 11 de la noche',
        'motivacion' => 'Para despertar con energía y no empezar el día de mal humor.', 'estado' => 'activo', 'avance' => 'en_marcha',
        'conveniencia' => 'conveniente', 'origen_foco' => 'elegido', 'contexto' => 'Llevo meses durmiendo 5 horas por quedarme viendo el celular.',
        'origen' => 'Wizard', 'creado' => '-40 days',
        'historial' => [['Se registró el cambio.', '-40 days'], ['Estado del proceso: Lo puse en pausa.', '-25 days'], ['Conveniencia percibida: No estoy seguro.', '-24 days'],
            ['Estado del proceso: Sigo trabajando.', '-12 days'], ['Conveniencia percibida: Conveniente.', '-12 days'], ['Avance del cambio: Está en marcha.', '-5 days']],
        'acciones' => [
            ['Dejar el celular cargando fuera del cuarto', 'realizada', 'efectiva', 'tarea', '-20 days', null],
            ['Poner una alarma a las 10:30 para empezar a desconectarme', 'realizada', 'parcial', 'tarea', '-15 days', '22:30:00'],
            ['Cenar ligero antes de las 8', 'realizada', 'sin_evaluar', 'tarea', '-2 days', null],
            ['Caminar 20 minutos después de comer', 'en_progreso', 'sin_evaluar', 'tarea', null, null],
            ['Consulta con la doctora para revisar el sueño', 'pendiente', 'sin_evaluar', 'evento', '+6 days', '17:00:00'],
            ['Leer en papel media hora antes de dormir', 'en_consideracion', 'sin_evaluar', 'tarea', null, null],
            ['Tomar melatonina sin receta', 'descartada', 'sin_evaluar', 'tarea', null, null],
        ],
    ],
    [
        'area' => 'Trabajo / profesión', 'cambio' => 'Pedir retroalimentación a mi jefa cada mes',
        'motivacion' => 'Para saber en qué mejorar sin esperar a la evaluación anual.', 'estado' => 'activo', 'avance' => 'no_comenzado',
        'conveniencia' => 'no_seguro', 'origen_foco' => 'presentado', 'contexto' => 'Me sorprendió una crítica en la última evaluación.',
        'origen' => 'Instrumento', 'creado' => '-10 days',
        'historial' => [['Se registró el cambio desde el instrumento «Ruta personal».', '-10 days']],
        'acciones' => [
            ['Agendar 15 minutos con mi jefa', 'pendiente', 'sin_evaluar', 'evento', '+2 days', '10:00:00'],
            ['Escribir tres preguntas concretas para la reunión', 'en_consideracion', 'sin_evaluar', 'tarea', null, null],
        ],
    ],
    [
        'area' => 'Relación de pareja', 'cambio' => 'Tener una cena sin pantallas a la semana',
        'motivacion' => 'Para conversar de verdad y no solo coordinar pendientes.', 'estado' => 'pausado', 'avance' => 'en_marcha',
        'conveniencia' => 'conveniente', 'origen_foco' => 'mixto', 'contexto' => null, 'origen' => 'Mi Proceso', 'creado' => '-35 days',
        'historial' => [['Se registró el cambio.', '-35 days'], ['Estado del proceso: Lo puse en pausa.', '-9 days']],
        'acciones' => [
            ['Elegir juntos el día fijo de la cena', 'realizada', 'efectiva', 'tarea', '-30 days', null],
            ['Cena del viernes sin celulares', 'realizada', 'no_efectiva', 'evento', '-16 days', '20:30:00'],
        ],
    ],
    [
        'area' => 'Dinero / administración', 'cambio' => 'Llevar registro diario de gastos',
        'motivacion' => 'Para entender a dónde se va el dinero.', 'estado' => 'soltado', 'avance' => 'no_seguro',
        'conveniencia' => 'inconveniente', 'origen_foco' => 'no_seguro', 'contexto' => 'Lo intenté con una app pero me abrumó.', 'origen' => 'Wizard', 'creado' => '-60 days',
        'historial' => [['Se registró el cambio.', '-60 days'], ['Conveniencia percibida: Inconveniente.', '-33 days'], ['Estado del proceso: Lo he soltado.', '-32 days']],
        'acciones' => [
            ['Instalar una app de gastos', 'realizada', 'negativa', 'tarea', '-55 days', null],
            ['Revisar el estado de cuenta cada domingo', 'descartada', 'sin_evaluar', 'tarea', null, null],
        ],
    ],
];
$totalAcciones = 0;
$primerProceso = null;
foreach ($procesos as $p) {
    $pid = $ins('usuario_wizard_procesos', [
        'usuario_id' => $demo, 'area' => $p['area'], 'cambio' => $p['cambio'], 'motivacion' => $p['motivacion'], 'estado' => $p['estado'],
        'confirmado_at' => $hace($p['creado']), 'created_at' => $hace($p['creado']), 'updated_at' => $hace(end($p['historial'])[1]),
        'avance' => $p['avance'], 'conveniencia' => $p['conveniencia'], 'origen_foco' => $p['origen_foco'], 'contexto' => $p['contexto'], 'origen' => $p['origen'],
    ]);
    $primerProceso ??= $pid;
    foreach ($p['historial'] as [$texto, $cuando]) $hist($pid, $texto, $cuando);
    foreach ($p['acciones'] as [$desc, $estado, $efecto, $tipo, $fecha, $hora]) {
        $ins('usuario_wizard_acciones', [
            'proceso_id' => $pid, 'descripcion' => $desc, 'estado' => $estado, 'efectividad' => $efecto, 'tipo' => $tipo,
            'fecha' => $fecha ? $dia($fecha) : null, 'hora' => $hora,
            'completada_at' => $estado === 'realizada' ? ($fecha ? $dia($fecha) . ' ' . ($hora ?? '21:00:00') : $hace('-3 days')) : null,
            'created_at' => $hace($p['creado']), 'updated_at' => $hace('-1 days'),
        ]);
        $hist($pid, 'Se añadió la acción «' . mb_strimwidth($desc, 0, 80, '…') . '».', $p['creado'] . ' +1 hour');
        $totalAcciones++;
    }
}
$say('Mi Proceso: ' . count($procesos) . " cambios (Sigo trabajando / pausa / soltado) en 4 áreas, $totalAcciones acciones en todos los estados, una con «efecto pendiente», historial de estado y conveniencia.");

// ---------- 8. Wizards: una sesión completada con resumen y otra en curso ----------
$quizzes = $existeTabla('quiz_dinamico')
    ? $filas("SELECT q.id, q.titulo FROM quiz_dinamico q WHERE q.estado = 'publicado' AND EXISTS (SELECT 1 FROM quiz_dinamico_preguntas p WHERE p.quiz_id = q.id AND p.sesion_id IS NULL) ORDER BY (SELECT COUNT(*) FROM quiz_dinamico_preguntas p WHERE p.quiz_id = q.id AND p.sesion_id IS NULL) DESC, q.id LIMIT 2")
    : [];
foreach ($quizzes as $i => $q) {
    $completa = $i === 0;
    $preguntas = $filas('SELECT id, tipo, enunciado FROM quiz_dinamico_preguntas WHERE quiz_id = ? AND sesion_id IS NULL ORDER BY orden, id LIMIT ' . ($completa ? 6 : 2), 'i', [(int) $q['id']]);
    $sid = $ins('quiz_dinamico_sesiones', [
        'usuario_id' => $demo, 'quiz_id' => $q['id'], 'estado' => $completa ? 'completada' : 'en_progreso', 'es_preview' => 0,
        'iniciada_at' => $hace($completa ? '-41 days' : '-3 days'), 'completada_at' => $completa ? $hace('-41 days +25 minutes') : null,
        'pregunta_actual_id' => $completa ? null : ($preguntas[count($preguntas) - 1]['id'] ?? null),
        'consentimiento_ia_at' => $completa ? $hace('-41 days') : null, 'ia_estado' => $completa ? 'completada' : 'no_aplica',
        'ia_resumen' => $completa ? "Identificas que el cansancio afecta tu ánimo y tus relaciones. Elegiste empezar por el sueño porque sientes que de ahí depende lo demás.\n(Resumen de prueba generado por el script demo.)" : null,
    ]);
    $textos = ['Quiero sentirme con más energía en las mañanas.', 'Me cuesta soltar el celular por la noche.', 'Mi familia lo notaría porque estaría de mejor humor.', 'Empezaría esta misma semana.', 'Sí, con apoyo de mi pareja.', 'Me comprometo a intentarlo un mes.'];
    foreach ($preguntas as $j => $pr) {
        $op = in_array($pr['tipo'], ['opcion_unica', 'opcion_multiple', 'lista'], true)
            ? ($filas('SELECT id FROM quiz_dinamico_opciones WHERE pregunta_id = ? ORDER BY orden, id LIMIT 1', 'i', [(int) $pr['id']])[0]['id'] ?? null) : null;
        $texto = match ($pr['tipo']) { 'numero' => '7', 'fecha' => $dia('+7 days'), default => $op ? null : $textos[$j % count($textos)] };
        $ins('quiz_dinamico_respuestas', ['sesion_id' => $sid, 'pregunta_id' => $pr['id'], 'opcion_id' => $op,
            'opciones_json' => $op && $pr['tipo'] !== 'opcion_unica' ? json_encode([(int) $op]) : null, 'texto_respuesta' => $texto]);
    }
    $say(($completa ? 'Wizard completado' : 'Wizard en curso') . ": «{$q['titulo']}» (" . count($preguntas) . ' respuestas).');
}
if (!$quizzes) $omitido[] = 'wizards (no hay wizards publicados)';
if ($existeTabla('usuario_wizard_perfil')) {
    $ins('usuario_wizard_perfil', [
        'usuario_id' => $demo,
        'resumen' => 'Persona que busca recuperar energía y orden. Responde bien a cambios pequeños y concretos, y se desanima con herramientas complicadas. (perfil de prueba)',
        'logros_json' => json_encode(['Dejó el celular fuera del cuarto', 'Fijó con su pareja un día de cena'], JSON_UNESCAPED_UNICODE),
        'motivaciones_json' => json_encode(['Acciones pequeñas con fecha', 'Apoyo de su pareja'], JSON_UNESCAPED_UNICODE),
        'enfoques_json' => json_encode(['Retomar la cena semanal', 'Preparar la reunión con su jefa'], JSON_UNESCAPED_UNICODE),
        'preguntas_json' => json_encode(['¿Qué haría distinto si durmiera bien una semana completa?'], JSON_UNESCAPED_UNICODE),
        'sesiones_procesadas' => 1,
    ], true);
}

// ---------- 9. Foro (no en producción: los temas serían públicos) ----------
if ($modoProd) { $omitido[] = 'foro (modo producción)'; goto sinForo; }
$categoria = $filas('SELECT id FROM foro_categorias_libres ORDER BY id LIMIT 1')[0]['id'] ?? null;
$temaCurso = $cursoTerminado ? (int) $cursoTerminado['id'] : null;
$nuevoTema = static function (int $autor, string $titulo, string $html, string $cuando, array $extra = []) use ($ins, $hace): int {
    return $ins('foro_temas', $extra + [
        'usuario_id' => $autor, 'titulo' => $titulo, 'slug' => 'demo-' . bin2hex(random_bytes(4)) . '-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $titulo))), '-'),
        'contenido' => $html, 'visibilidad' => 'publico', 'created_at' => $hace($cuando), 'ultima_respuesta_at' => $hace($cuando), 'vistas' => random_int(8, 40),
    ]);
};
$t1 = $nuevoTema($demo, '¿Cómo mantienen el hábito de dormir temprano?', '<p>Llevo dos semanas intentando dormir antes de las 11. Lo que más me ha servido es dejar el celular fuera del cuarto. ¿Qué les funciona a ustedes? <em>(tema de prueba)</em></p>', '-14 days', ['categoria_libre_id' => $categoria]);
$t2 = $nuevoTema($demo, 'Mi experiencia con la primera semana del curso', '<p>Compartiendo lo que aprendí en la primera semana. <em>(tema de prueba)</em></p>', '-28 days', $temaCurso ? ['curso_id' => $temaCurso] : ['categoria_libre_id' => $categoria]);
$t3 = $nuevoTema($comp, 'Busco compañero de práctica para las mañanas', '<p>¿Alguien que quiera reportarse cada mañana por aquí? <em>(tema de prueba)</em></p>', '-6 days', ['categoria_libre_id' => $categoria]);
$r1 = $ins('foro_respuestas', ['tema_id' => $t1, 'usuario_id' => $comp, 'contenido' => '<p>A mí me ayuda poner una alarma para empezar a apagar pantallas. <em>(respuesta de prueba)</em></p>', 'created_at' => $hace('-13 days')]);
$ins('foro_respuestas', ['tema_id' => $t1, 'respuesta_padre_id' => $r1, 'usuario_id' => $demo, 'contenido' => '<p>¡Buena idea! Ya la puse a las 10:30. <em>(respuesta de prueba)</em></p>', 'created_at' => $hace('-12 days')]);
$r3 = $ins('foro_respuestas', ['tema_id' => $t3, 'usuario_id' => $demo, 'contenido' => '<p>¡Yo me apunto! <em>(respuesta de prueba)</em></p>', 'created_at' => $hace('-5 days')]);
$r4 = $ins('foro_respuestas', ['tema_id' => $t3, 'respuesta_padre_id' => $r3, 'usuario_id' => $comp, 'contenido' => '<p>Perfecto, nos vemos mañana a las 7. <em>(respuesta de prueba)</em></p>', 'created_at' => $hace('-1 days')]);
foreach ([[$t1, 2, '-12 days'], [$t2, 0, '-28 days'], [$t3, 2, '-1 days']] as [$t, $n, $c]) {
    $conn->query("UPDATE foro_temas SET respuestas_count = $n, ultima_respuesta_at = '" . $hace($c) . "' WHERE id = $t");
}
$ins('foro_likes', ['usuario_id' => $comp, 'tema_id' => $t1], true);
$ins('foro_likes', ['usuario_id' => $demo, 'respuesta_id' => $r1], true);
$ins('foro_notificaciones', ['usuario_id' => $demo, 'tipo' => 'respuesta', 'tema_id' => $t1, 'respuesta_id' => $r1, 'actor_usuario_id' => $comp, 'leida' => 1, 'created_at' => $hace('-13 days')]);
$ins('foro_notificaciones', ['usuario_id' => $demo, 'tipo' => 'respuesta', 'tema_id' => $t3, 'respuesta_id' => $r4, 'actor_usuario_id' => $comp, 'leida' => 0, 'created_at' => $hace('-1 days')]);
$say('Foro: 2 temas propios (uno en el foro del curso), respuestas en un tema ajeno, likes y avisos de respuesta.');
sinForo:

// ---------- 10. Notificaciones generales ----------
$avisos = [
    ['pago_confirmado', 'Tu pago fue confirmado', 'Ya tienes acceso a tu compra.', 'panel/dashboard.php?action=mis_compras', 1, '-60 days'],
    ['nuevo_evento', 'Nuevo evento disponible', 'Revisa el calendario de encuentros.', 'index.php?action=eventos', 1, '-20 days'],
    ['aviso_admin', 'Bienvenida a la comunidad', 'Este es un aviso de prueba enviado por administración.', 'panel/dashboard.php', 0, '-4 days'],
    ['nuevo_curso', 'Nuevo curso publicado', 'Un curso nuevo está listo para ti.', 'index.php?action=cursos', 0, '-2 days'],
];
if ($modoProd) $avisos = array_values(array_filter($avisos, static fn($a) => $a[0] !== 'pago_confirmado'));
foreach ($avisos as [$tipo, $titulo, $msg, $enlace, $leida, $cuando]) {
    $ins('notificaciones', ['usuario_id' => $demo, 'tipo' => $tipo, 'titulo' => $titulo, 'mensaje' => $msg, 'enlace' => $enlace, 'leida' => $leida, 'created_at' => $hace($cuando)]);
}
$say('Notificaciones: ' . count($avisos) . ' (2 sin leer)' . ($modoProd ? '.' : ' + avisos del foro.'));

// ---------- 11. Comisiones: promotor con ventas en todos los estados y un retiro pagado ----------
if ($modoProd) { $omitido[] = 'pagos, comisiones y retiros (modo producción)'; goto sinComisiones; }
comisiones_asegurar_esquema($conn);
$prom = comisiones_obtener_o_crear_promotor($conn, $demo);
$conn->query("UPDATE comision_promotores SET titular = 'Demo Pruebas', banco = 'Banco de Prueba', clabe_ultimos4 = '0000', clabe_cifrada = '" . $conn->real_escape_string(comisiones_cifrar('000000000000000000')) . "', datos_validados_at = '" . $hace('-20 days') . "' WHERE id = " . (int) $prom['id']);
$pct = (float) (comisiones_config($conn)['porcentaje_default'] ?? 10);
$ventas = [];
if ($ev = $eventosFuturos[0] ?? $eventosPasados[0] ?? null) $ventas[] = ['evento', (int) $ev['id'], max(500, (float) $ev['precio']), 'disponible', '-30 days'];
if ($cursoTerminado) $ventas[] = ['curso', (int) $cursoTerminado['id'], max(800, (float) $cursoTerminado['precio']), 'pagada', '-45 days'];
if ($cursoMedias) $ventas[] = ['curso', (int) $cursoMedias['id'], max(600, (float) $cursoMedias['precio']), 'pendiente', '-4 days'];
if ($producto) $ventas[] = ['producto', (int) $producto['id'], max(300, (float) $producto['precio']), 'esperando_pago', '-1 days'];
$retiroId = null;
foreach ($ventas as [$tipo, $itemId, $monto, $estado, $cuando]) {
    $pagoId = $pago($comp, [$tipo . '_id' => $itemId, 'monto' => $monto], $estado === 'esperando_pago' ? 'pendiente' : 'confirmado', $cuando, $estado === 'esperando_pago' ? 'transferencia' : 'stripe');
    if ($estado === 'pagada' && !$retiroId) {
        $retiroId = $ins('comision_retiros', ['promotor_id' => $prom['id'], 'monto' => round($monto * $pct / 100, 2), 'estado' => 'pagado', 'referencia' => 'DEMO-SPEI-0001', 'nota' => 'Retiro de prueba', 'solicitado_at' => $hace('-15 days'), 'procesado_at' => $hace('-13 days')]);
    }
    $ins('comisiones', [
        'promotor_id' => $prom['id'], 'comprador_id' => $comp, 'pago_id' => $pagoId, 'tipo' => $tipo, 'item_id' => $itemId,
        'monto_base' => $monto, 'porcentaje' => $pct, 'monto_comision' => round($monto * $pct / 100, 2), 'estado' => $estado,
        'disponible_at' => $estado === 'pendiente' ? $hace('+11 days') : ($estado === 'esperando_pago' ? null : $hace("$cuando +15 days")),
        'retiro_id' => $estado === 'pagada' ? $retiroId : null, 'created_at' => $hace($cuando),
    ]);
}
$say('Comisiones: promotor ' . $prom['codigo'] . ' con datos bancarios de prueba validados, ' . count($ventas) . ' ventas (disponible / pagada / pendiente / esperando pago) y un retiro pagado.');
sinComisiones:

// ---------- 12. Actividad diaria (racha y constancia) ----------
$dias = 0;
for ($d = 0; $d < 45; $d++) {
    if ($d < 6 || ($d % 3 !== 2 && $d < 30) || $d % 7 === 0) {
        $ins('usuario_actividad_diaria', ['usuario_id' => $demo, 'fecha' => $dia("-$d days")], true);
        $dias++;
    }
}
$say("Actividad diaria: $dias días en las últimas 6 semanas (racha actual de 6 días).");

// ---------- 13. Rutas y grupos (si existen en el entorno) ----------
if ($ruta = $filas("SELECT id FROM rutas_aprendizaje WHERE estado = 'publicada' ORDER BY es_empieza_aqui DESC, orden LIMIT 1")[0] ?? null) {
    $item = $filas('SELECT id FROM ruta_aprendizaje_items WHERE ruta_id = ? ORDER BY orden, id LIMIT 1', 'i', [(int) $ruta['id']])[0]['id'] ?? null;
    $ins('usuario_rutas', ['usuario_id' => $demo, 'ruta_id' => $ruta['id'], 'item_actual_id' => $item, 'estado' => 'en_progreso', 'es_activa' => 1, 'iniciada_at' => $hace('-20 days'), 'ultimo_acceso_at' => $hace('-1 days')], true);
    $say('Ruta de aprendizaje activa.');
} else {
    $omitido[] = 'rutas de aprendizaje (no hay rutas publicadas)';
}
// Sin teléfono: notificacion_crear() también avisa por WhatsApp y no hay que escribirle a un número real.
// Grupos: en producción son cohortes reales (p. ej. «01 Fundadores»), no se mezcla al demo.
if ($modoProd) {
    $omitido[] = 'grupos (modo producción)';
} elseif ($grupo = $filas('SELECT id, nombre FROM grupos WHERE activo = 1 ORDER BY id LIMIT 1')[0] ?? null) {
    $ins('grupo_usuarios', ['grupo_id' => $grupo['id'], 'usuario_id' => $demo], true);
    $say("Miembro del grupo «{$grupo['nombre']}».");
} else {
    $omitido[] = 'grupos (no hay grupos activos)';
}

// ---------- salida ----------
echo 'USUARIO DEMO LISTO' . ($modoProd ? ' (MODO PRODUCCIÓN: sin foro ni dinero)' : '') . "\n";
echo "  Correo:      " . DEMO_EMAIL . "  (usuario: DemoPruebas)\n";
if (!$modoProd) echo "  Compañero:   " . COMP_EMAIL . "  (usuario: CompaneroDemo)\n";
echo "  Contraseña:  $password  " . ($modoProd ? '' : '(la misma para ambas)') . "\n\n";
foreach ($log as $l) echo "- $l\n";
if ($omitido) echo "\nOmitido (por modo o por falta de contenido en este entorno): " . implode('; ', $omitido) . "\n";
