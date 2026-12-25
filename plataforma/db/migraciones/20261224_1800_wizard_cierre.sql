-- Cierre del Wizard configurable y omisión de una pregunta sin guardar «paso».

ALTER TABLE quiz_dinamico
  ADD COLUMN IF NOT EXISTS ia_generar_resumen TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_max_preguntas,
  ADD COLUMN IF NOT EXISTS ia_generar_preguntas TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_generar_resumen,
  ADD COLUMN IF NOT EXISTS mostrar_respuestas TINYINT(1) NOT NULL DEFAULT 1 AFTER ia_generar_preguntas;

ALTER TABLE quiz_dinamico_preguntas
  ADD COLUMN IF NOT EXISTS permite_omitir TINYINT(1) NOT NULL DEFAULT 0 AFTER mostrar_acciones;

ALTER TABLE quiz_dinamico_respuestas
  ADD COLUMN IF NOT EXISTS omitida TINYINT(1) NOT NULL DEFAULT 0 AFTER texto_respuesta;
