-- Uniforme: entrada directa desde RRHH. Guarda los pases ya usados para que no se puedan reutilizar.
-- Ejecutar una sola vez en phpMyAdmin, ANTES de subir los archivos nuevos.
CREATE TABLE IF NOT EXISTS `rrhh_pases` (
  `Nonce` char(32) NOT NULL,
  `Fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`Nonce`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
