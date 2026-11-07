<?php

require_once __DIR__ . '/uploads.php';

function biblioteca_imagenes_asegurar_esquema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS biblioteca_imagen_carpetas (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        creado_por INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biblioteca_carpeta_nombre (nombre)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $conn->query("CREATE TABLE IF NOT EXISTS biblioteca_imagenes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ruta VARCHAR(500) NOT NULL,
        carpeta_id INT UNSIGNED NULL,
        titulo VARCHAR(180) NOT NULL DEFAULT '',
        alt_text VARCHAR(255) NOT NULL DEFAULT '',
        etiquetas VARCHAR(500) NOT NULL DEFAULT '',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_biblioteca_imagen_ruta (ruta),
        KEY idx_biblioteca_imagen_carpeta (carpeta_id),
        CONSTRAINT fk_biblioteca_imagen_carpeta FOREIGN KEY (carpeta_id) REFERENCES biblioteca_imagen_carpetas(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function biblioteca_imagenes_listar(mysqli $conn): array
{
    biblioteca_imagenes_asegurar_esquema($conn);
    $meta = [];
    $res = $conn->query('SELECT i.*, c.nombre AS carpeta_nombre FROM biblioteca_imagenes i LEFT JOIN biblioteca_imagen_carpetas c ON c.id=i.carpeta_id');
    while ($row = $res->fetch_assoc()) $meta[$row['ruta']] = $row;
    $grupos = ['contenido'=>'Contenido y landings','cursos'=>'Cursos','eventos'=>'Eventos','productos'=>'Productos','noticias'=>'Noticias'];
    $imagenes = [];
    foreach ($grupos as $dir => $nombreGrupo) {
        foreach (listar_imagenes_subidas($dir) as $ruta) {
            $ruta = preg_replace('~^plataforma/~', '', $ruta);
            $abs = __DIR__ . '/../' . $ruta;
            $m = $meta[$ruta] ?? [];
            $imagenes[] = [
                'ruta'=>$ruta, 'url'=>'../../'.ltrim($ruta, '/'), 'grupo'=>$dir,
                'grupo_nombre'=>$nombreGrupo, 'nombre'=>basename($ruta),
                'fecha'=>is_file($abs) ? filemtime($abs) : 0,
                'carpeta_id'=>(int)($m['carpeta_id'] ?? 0),
                'carpeta_nombre'=>(string)($m['carpeta_nombre'] ?? ''),
                'titulo'=>(string)($m['titulo'] ?? ''), 'alt_text'=>(string)($m['alt_text'] ?? ''),
                'etiquetas'=>(string)($m['etiquetas'] ?? ''),
            ];
        }
    }
    usort($imagenes, static fn($a, $b) => $b['fecha'] <=> $a['fecha']);
    return $imagenes;
}

function biblioteca_carpetas_listar(mysqli $conn): array
{
    biblioteca_imagenes_asegurar_esquema($conn);
    return $conn->query('SELECT id,nombre FROM biblioteca_imagen_carpetas ORDER BY nombre')->fetch_all(MYSQLI_ASSOC);
}

