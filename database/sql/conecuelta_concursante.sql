-- =====================================================================
-- Agrega la tabla del concurso literario a una base conecuelta_db
-- ya existente (para instalaciones nuevas ya viene en conecuelta_db.sql).
-- =====================================================================
USE conecuelta_db;

CREATE TABLE IF NOT EXISTS concursante (
    id_concursante       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_completo      VARCHAR(255) NOT NULL,
    direccion            VARCHAR(255) NOT NULL,
    correo_electronico   VARCHAR(150) NOT NULL,
    telefono             VARCHAR(20)  NOT NULL,
    seudonimo            VARCHAR(100) NOT NULL UNIQUE,
    nombre_obra          VARCHAR(255) NOT NULL,
    archivo_obra         VARCHAR(255),
    fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_concursante_correo (correo_electronico)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
