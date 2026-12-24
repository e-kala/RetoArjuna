-- Analítica propia. Reemplaza el tráfico que antes salía de Matomo.
-- El histórico importado vive en analitica_archivo_*; lo nuevo, en analitica_visitas.

CREATE TABLE IF NOT EXISTS schema_migraciones (
  id VARCHAR(80) NOT NULL,
  aplicada_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_meta (
  clave VARCHAR(60) NOT NULL,
  valor VARCHAR(190) NOT NULL,
  actualizado_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_visitas (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sitio TINYINT UNSIGNED NOT NULL,
  creado_at DATETIME NOT NULL,
  dia DATE NOT NULL,
  ruta VARCHAR(190) NOT NULL,
  titulo VARCHAR(190) NOT NULL DEFAULT '',
  canal VARCHAR(40) NOT NULL DEFAULT 'directo',
  origen VARCHAR(190) NOT NULL DEFAULT '',
  dispositivo VARCHAR(20) NOT NULL DEFAULT 'otro',
  pais CHAR(2) NOT NULL DEFAULT '',
  visitante CHAR(64) NOT NULL,
  usuario_id INT UNSIGNED DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_av_dia (sitio, dia),
  KEY idx_av_visita (sitio, dia, visitante)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_en_linea (
  sitio TINYINT UNSIGNED NOT NULL,
  visitante CHAR(64) NOT NULL,
  ultimo DATETIME NOT NULL,
  PRIMARY KEY (sitio, visitante),
  KEY idx_ae_ultimo (ultimo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_archivo_dia (
  sitio TINYINT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  visitas INT UNSIGNED NOT NULL,
  visitantes INT UNSIGNED NOT NULL,
  paginas INT UNSIGNED NOT NULL,
  tiempo_seg INT UNSIGNED NOT NULL,
  rebotes INT UNSIGNED NOT NULL,
  fuente VARCHAR(20) NOT NULL DEFAULT 'matomo',
  PRIMARY KEY (sitio, dia, fuente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_archivo_pagina (
  sitio TINYINT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  ruta VARCHAR(190) NOT NULL,
  visitas INT UNSIGNED NOT NULL,
  vistas INT UNSIGNED NOT NULL,
  fuente VARCHAR(20) NOT NULL DEFAULT 'matomo',
  PRIMARY KEY (sitio, dia, ruta, fuente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_archivo_canal (
  sitio TINYINT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  canal VARCHAR(40) NOT NULL,
  origen VARCHAR(190) NOT NULL DEFAULT '',
  visitas INT UNSIGNED NOT NULL,
  fuente VARCHAR(20) NOT NULL DEFAULT 'matomo',
  PRIMARY KEY (sitio, dia, canal, origen, fuente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_archivo_dispositivo (
  sitio TINYINT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  dispositivo VARCHAR(20) NOT NULL,
  visitas INT UNSIGNED NOT NULL,
  fuente VARCHAR(20) NOT NULL DEFAULT 'matomo',
  PRIMARY KEY (sitio, dia, dispositivo, fuente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS analitica_archivo_pais (
  sitio TINYINT UNSIGNED NOT NULL,
  dia DATE NOT NULL,
  pais CHAR(3) NOT NULL,
  visitas INT UNSIGNED NOT NULL,
  fuente VARCHAR(20) NOT NULL DEFAULT 'matomo',
  PRIMARY KEY (sitio, dia, pais, fuente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
