<?php
// Acciones "Eliminar" y "Publicar/Ocultar" (toggle_activo) de los listados del
// admin — antes cada listado (cursos, eventos, productos, noticias, etc.)
// repetía el mismo bloque de ~35 líneas cambiando solo tabla y textos.
//
// Responde el contrato JSON de los <form data-ajax> (ver _footer.php):
//   eliminar → { success, eliminado:true, mensaje }
//   toggle   → { success, mensaje, boton_texto, boton_accion, estado_html }
// En una petición Ajax termina con exit; sin Ajax no hace nada más y el
// listado sigue con sus acciones propias y su header('Location: …').
//
// $config:
//   'eliminar'    string   valor de "accion" del botón de borrar (ej. 'eliminar_curso')
//   'eliminado'   string   mensaje tras borrar
//   'mensajes'    [activo, inactivo]  aviso tras el toggle
//   'botones'     [activo, inactivo]  texto del botón tras el toggle
//   'estados'     [activo, inactivo]  HTML de la columna Estado, o
//                 callable(array $fila): string cuando depende de más campos
function admin_listado_acciones_basicas(mysqli $conn, string $tabla, array $config): void
{
    // $tabla siempre es un literal del código, nunca del usuario; aun así se
    // limita a un identificador simple porque va interpolado en el SQL.
    if (!preg_match('/^[a-z_]+$/', $tabla)) {
        throw new InvalidArgumentException('Tabla no válida: ' . $tabla);
    }
    $accion = (string) ($_POST['accion'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $esAjax = es_peticion_ajax();

    if ($accion === $config['eliminar']) {
        $stmt = $conn->prepare("DELETE FROM {$tabla} WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        if ($esAjax) {
            echo json_encode(['success' => true, 'eliminado' => true, 'mensaje' => $config['eliminado']]);
            exit;
        }
        return;
    }

    if ($accion !== 'toggle_activo') {
        return;
    }
    $stmt = $conn->prepare("UPDATE {$tabla} SET activo = 1 - activo WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();
    if (!$esAjax) {
        return;
    }
    $stmt = $conn->prepare("SELECT * FROM {$tabla} WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc() ?: ['activo' => 0];
    $stmt->close();
    $i = (int) $fila['activo'] ? 0 : 1;
    $estados = $config['estados'];
    echo json_encode([
        'success' => true,
        'mensaje' => $config['mensajes'][$i],
        'boton_texto' => $config['botones'][$i],
        'boton_accion' => 'toggle_activo',
        'estado_html' => is_callable($estados) ? $estados($fila) : $estados[$i],
    ]);
    exit;
}
