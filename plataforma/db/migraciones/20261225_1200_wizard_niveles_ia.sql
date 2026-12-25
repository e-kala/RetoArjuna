-- Niveles de intervención de la IA por bloque (NULL = se deduce de ia_adaptativa),
-- etapa terminal, tarjeta comparativa y las tarjetas armadas/corregidas de cada sesión.

ALTER TABLE quiz_dinamico_preguntas
  ADD COLUMN IF NOT EXISTS ia_nivel ENUM('protegido','personalizado','conversacion','bifurcacion') NULL DEFAULT NULL AFTER ia_adaptativa,
  ADD COLUMN IF NOT EXISTS etapa_terminal TINYINT(1) NOT NULL DEFAULT 0 AFTER bloque_protegido,
  ADD COLUMN IF NOT EXISTS comparar_json TEXT NULL AFTER etapa_terminal;

ALTER TABLE quiz_dinamico_sesiones
  ADD COLUMN IF NOT EXISTS tarjetas_json MEDIUMTEXT NULL AFTER retoma_pendiente;
