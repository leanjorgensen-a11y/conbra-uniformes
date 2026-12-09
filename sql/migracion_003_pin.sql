-- sql/migracion_003_pin.sql
-- PIN de 4 dígitos por beneficiario (único dentro de cada período). Ejecutar una sola vez en phpMyAdmin
-- sobre la base de Uniforme (elegir la base → SQL → pegar y Continuar), ANTES de subir los archivos nuevos.

ALTER TABLE `beneficiarios`
  ADD COLUMN `Pin` char(4) NULL AFTER `Codigo`,
  ADD UNIQUE KEY `uq_benef_pin` (`IdPeriodo`,`Pin`);

-- Los beneficiarios ya importados reciben su PIN automáticamente la primera vez que se abre Canjes.
