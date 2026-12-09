-- sql/migracion_002_vigencia.sql
-- Vigencia (desde / hasta) de cada período. Ejecutar una sola vez en phpMyAdmin sobre la base de Uniforme
-- (elegir la base → SQL → pegar y Continuar), ANTES de subir los archivos nuevos.

ALTER TABLE `periodos`
  ADD COLUMN `FechaDesde` date NULL AFTER `Monto`,
  ADD COLUMN `FechaHasta` date NULL AFTER `FechaDesde`;

-- Los períodos ya creados quedan sin vigencia (no limita fechas) hasta que se les cargue en Períodos → Modificar.
