-- Propuesta de acciones al cerrar el Wizard. No se escribe en Mi proceso hasta que la persona confirma.

ALTER TABLE quiz_dinamico_sesiones
  ADD COLUMN IF NOT EXISTS ia_propuesta_json MEDIUMTEXT NULL AFTER ia_preguntas_json,
  ADD COLUMN IF NOT EXISTS ia_propuesta_estado ENUM('no_aplica','pendiente','confirmada','descartada') NOT NULL DEFAULT 'no_aplica' AFTER ia_propuesta_json;
