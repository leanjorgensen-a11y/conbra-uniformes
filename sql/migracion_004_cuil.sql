-- Uniforme: agrega el CUIL de cada beneficiario (lo pide la plataforma de recibos).
-- Ejecutar una sola vez en phpMyAdmin, ANTES de subir los archivos nuevos.
ALTER TABLE beneficiarios
  ADD COLUMN Cuil char(11) NOT NULL DEFAULT '' AFTER Dni,
  ADD KEY idx_benef_cuil (Cuil);
