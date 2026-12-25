-- Narración, pausa, retoma, salto de bloque y modalidad de presentación del Wizard.

ALTER TABLE quiz_dinamico
  ADD COLUMN IF NOT EXISTS presentacion ENUM('formulario','conversacion','hibrida') NOT NULL DEFAULT 'formulario' AFTER mostrar_respuestas;

ALTER TABLE quiz_dinamico_preguntas
  ADD COLUMN IF NOT EXISTS narracion_modo ENUM('esencia','literal') NOT NULL DEFAULT 'esencia' AFTER narracion_texto,
  ADD COLUMN IF NOT EXISTS solo_informativa TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_omitir,
  ADD COLUMN IF NOT EXISTS objetivo_bloque TEXT NULL AFTER solo_informativa,
  ADD COLUMN IF NOT EXISTS criterio_avance TEXT NULL AFTER objetivo_bloque,
  ADD COLUMN IF NOT EXISTS permite_cubierto TINYINT(1) NOT NULL DEFAULT 0 AFTER criterio_avance,
  ADD COLUMN IF NOT EXISTS bloque_protegido TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_cubierto;

ALTER TABLE quiz_dinamico_sesiones
  ADD COLUMN IF NOT EXISTS pausa_texto_hash CHAR(64) NULL AFTER ia_propuesta_estado,
  ADD COLUMN IF NOT EXISTS retoma_pendiente TINYINT(1) NOT NULL DEFAULT 0 AFTER pausa_texto_hash;
