-- sql/schema.sql
-- Vales de uniforme (bragatex.com.ar/uniforme)
-- Ejecutar una sola vez contra la base nueva (phpMyAdmin → Importar).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `IdUsuario` int(11) NOT NULL AUTO_INCREMENT,
  `User` varchar(60) NOT NULL,
  `Pass` varchar(255) NOT NULL,
  `Nombre` varchar(80) NOT NULL DEFAULT '',
  `Apellido` varchar(80) NOT NULL DEFAULT '',
  `TipoUser` enum('Admin','Usuario') NOT NULL DEFAULT 'Usuario',
  `Activo` tinyint(1) NOT NULL DEFAULT 1,
  `DebeCambiarPass` tinyint(1) NOT NULL DEFAULT 1,
  `FechaAlta` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`IdUsuario`),
  UNIQUE KEY `uq_usuarios_user` (`User`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Cada entrega de vales (cada 6 meses) es un período. Solo se marcan o anulan canjes entre FechaDesde y FechaHasta.
CREATE TABLE IF NOT EXISTS `periodos` (
  `IdPeriodo` int(11) NOT NULL AUTO_INCREMENT,
  `Nombre` varchar(50) NOT NULL,
  `Monto` decimal(12,2) NOT NULL DEFAULT 0,
  `FechaDesde` date NULL,
  `FechaHasta` date NULL,
  `FechaAlta` datetime NOT NULL DEFAULT current_timestamp(),
  `IdUsuarioAlta` int(11) NULL,
  PRIMARY KEY (`IdPeriodo`),
  UNIQUE KEY `uq_periodos_nombre` (`Nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Padrón de beneficiarios de cada período (se importa desde Excel).
-- Pin: 4 dígitos, único por período. Es lo que el empleado le dice a la cajera para canjear.
-- Cuil: 11 dígitos sin guiones (se muestra 20-12345678-9). Lo usa la plataforma de recibos.
-- Codigo: código interno de 8 caracteres (ya no se muestra).
CREATE TABLE IF NOT EXISTS `beneficiarios` (
  `IdBeneficiario` int(11) NOT NULL AUTO_INCREMENT,
  `IdPeriodo` int(11) NOT NULL,
  `Legajo` varchar(20) NOT NULL,
  `ApellidoNombre` varchar(150) NOT NULL,
  `Dni` varchar(20) NOT NULL DEFAULT '',
  `Cuil` char(11) NOT NULL DEFAULT '',
  `Sector` varchar(100) NOT NULL DEFAULT '',
  `Monto` decimal(12,2) NOT NULL DEFAULT 0,
  `Codigo` varchar(12) NOT NULL,
  `Pin` char(4) NULL,
  PRIMARY KEY (`IdBeneficiario`),
  UNIQUE KEY `uq_benef_legajo` (`IdPeriodo`,`Legajo`),
  UNIQUE KEY `uq_benef_codigo` (`IdPeriodo`,`Codigo`),
  UNIQUE KEY `uq_benef_pin` (`IdPeriodo`,`Pin`),
  KEY `idx_benef_nombre` (`ApellidoNombre`),
  KEY `idx_benef_cuil` (`Cuil`),
  CONSTRAINT `fk_benef_periodo` FOREIGN KEY (`IdPeriodo`) REFERENCES `periodos` (`IdPeriodo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Un canje vigente tiene Vigente = 1. Al anularlo pasa a NULL y queda como historial.
-- La clave única (IdBeneficiario, Vigente) impide dos canjes vigentes del mismo vale.
CREATE TABLE IF NOT EXISTS `canjes` (
  `IdCanje` int(11) NOT NULL AUTO_INCREMENT,
  `IdBeneficiario` int(11) NOT NULL,
  `Vigente` tinyint(1) NULL DEFAULT 1,
  `FechaHora` datetime NOT NULL DEFAULT current_timestamp(),
  `IdUsuario` int(11) NOT NULL,
  `UsuarioWindows` varchar(100) NOT NULL DEFAULT '',
  `Equipo` varchar(100) NOT NULL DEFAULT '',
  `IP` varchar(45) NOT NULL DEFAULT '',
  `UserAgent` varchar(255) NOT NULL DEFAULT '',
  `FechaAnulacion` datetime NULL,
  `IdUsuarioAnulacion` int(11) NULL,
  `MotivoAnulacion` varchar(255) NULL,
  PRIMARY KEY (`IdCanje`),
  UNIQUE KEY `uq_canjes_vigente` (`IdBeneficiario`,`Vigente`),
  KEY `idx_canjes_fecha` (`FechaHora`),
  CONSTRAINT `fk_canjes_benef` FOREIGN KEY (`IdBeneficiario`) REFERENCES `beneficiarios` (`IdBeneficiario`),
  CONSTRAINT `fk_canjes_usuario` FOREIGN KEY (`IdUsuario`) REFERENCES `usuarios` (`IdUsuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `login_intentos` (
  `IdIntento` bigint(20) NOT NULL AUTO_INCREMENT,
  `User` varchar(80) NOT NULL,
  `IP` varchar(45) NOT NULL,
  `Exitoso` tinyint(1) NOT NULL DEFAULT 0,
  `Fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`IdIntento`),
  KEY `idx_login_intentos_ip_fecha` (`IP`,`Fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Entrada directa desde RRHH: pases ya usados (no se pueden reutilizar)
CREATE TABLE IF NOT EXISTS `rrhh_pases` (
  `Nonce` char(32) NOT NULL,
  `Fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`Nonce`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Licencia (igual que RRHH y Muestras)
CREATE TABLE IF NOT EXISTS `licencia_sistema` (
  `Id` int(11) NOT NULL,
  `FechaVencimiento` date NOT NULL,
  `FechaUltimoCambio` datetime DEFAULT NULL,
  PRIMARY KEY (`Id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Fila inicial: vence en 3 meses desde hoy. Después se cambia solo desde el panel oculto.
INSERT IGNORE INTO `licencia_sistema` (`Id`, `FechaVencimiento`, `FechaUltimoCambio`)
VALUES (1, DATE_ADD(CURDATE(), INTERVAL 3 MONTH), NOW());

-- Usuario inicial: admin / cambiar123 (texto plano a propósito: en el primer login se
-- convierte a bcrypt y el sistema obliga a cambiar la contraseña).
INSERT IGNORE INTO `usuarios` (`User`,`Pass`,`Nombre`,`Apellido`,`TipoUser`,`Activo`,`DebeCambiarPass`)
VALUES ('admin','cambiar123','Administrador','','Admin',1,1);
