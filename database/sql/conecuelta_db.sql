-- =====================================================================
-- Base de datos: CONECULTA - Sistema de Administración de Cursos Artísticos
-- Motor: MySQL 8.0+
-- =====================================================================

CREATE DATABASE IF NOT EXISTS conecuelta_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_spanish_ci;

USE conecuelta_db;

-- =====================================================================
-- TABLA: usuario (datos comunes a los 4 roles)
-- =====================================================================
CREATE TABLE usuario (
    id_usuario           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre               VARCHAR(100) NOT NULL,
    apellido_paterno     VARCHAR(100) NOT NULL,
    apellido_materno     VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    documento_identidad  VARCHAR(20)  UNIQUE,
    fecha_nacimiento     DATE,
    genero               ENUM('MASCULINO','FEMENINO','OTRO','PREFIERO NO DECIRLO'),
    direccion            VARCHAR(255),
    referencia           VARCHAR(255),
    telefono             VARCHAR(20),
    correo_electronico   VARCHAR(150) UNIQUE,
    usuario_login        VARCHAR(50)  NOT NULL UNIQUE,
    contrasena           VARCHAR(255) NOT NULL,
    rol                  ENUM('ADMINISTRADOR','DIRECTOR','MAESTRO','ALUMNO') NOT NULL,
    foto                 VARCHAR(255),
    estado               ENUM('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
    fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: casa_cultura
-- (id_director se agrega como FK al final, por dependencia circular con director)
-- =====================================================================
CREATE TABLE casa_cultura (
    id_casa_cultura   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre            VARCHAR(150) NOT NULL,
    municipio         VARCHAR(100),
    localidad         VARCHAR(100),
    direccion         VARCHAR(255),
    codigo_postal     VARCHAR(10),
    telefono          VARCHAR(20),
    redes_sociales    VARCHAR(255),
    correo            VARCHAR(150),
    fecha_alta        DATE,
    logotipo          VARCHAR(255),
    id_director       INT UNSIGNED NULL,
    fecha_registro    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: administrador (extiende usuario)
-- =====================================================================
CREATE TABLE administrador (
    id_administrador   INT UNSIGNED PRIMARY KEY,
    nombre              VARCHAR(100) NOT NULL,
    apellido_paterno    VARCHAR(100) NOT NULL,
    apellido_materno    VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    nivel_acceso        VARCHAR(50) DEFAULT 'TOTAL',
    fecha_asignacion    DATE,
    CONSTRAINT fk_admin_usuario FOREIGN KEY (id_administrador)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: director (extiende usuario)
-- =====================================================================
CREATE TABLE director (
    id_director          INT UNSIGNED PRIMARY KEY,
    nombre                VARCHAR(100) NOT NULL,
    apellido_paterno      VARCHAR(100) NOT NULL,
    apellido_materno      VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    id_casa_cultura       INT UNSIGNED NOT NULL,
    fecha_inicio_cargo    DATE,
    fecha_fin_cargo       DATE NULL,
    numero_nombramiento   VARCHAR(50),
    CONSTRAINT fk_director_usuario FOREIGN KEY (id_director)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_director_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: maestro (extiende usuario)
-- =====================================================================
CREATE TABLE maestro (
    id_maestro              INT UNSIGNED PRIMARY KEY,
    nombre                   VARCHAR(100) NOT NULL,
    apellido_paterno         VARCHAR(100) NOT NULL,
    apellido_materno         VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    id_casa_cultura          INT UNSIGNED NOT NULL,
    numero_empleado          VARCHAR(50),
    numero_contrato          VARCHAR(50),
    especialidad_artistica   VARCHAR(100),
    formacion_academica      VARCHAR(255),
    tipo_contrato            ENUM('INDEPENDIENTE','DE_CONTRATO','INBAL') DEFAULT 'INDEPENDIENTE',
    fecha_contratacion       DATE,
    horas_asignadas          SMALLINT UNSIGNED,
    curp                     CHAR(18),
    foto                     VARCHAR(255),
    ine_numero               VARCHAR(20),
    ine_documento            VARCHAR(255) COMMENT 'ruta/URL del archivo escaneado',
    comprobante_domicilio    VARCHAR(255) COMMENT 'ruta/URL del archivo escaneado',
    hoja_trayectoria         VARCHAR(255) COMMENT 'ruta/URL del archivo escaneado',
    semblanza                TEXT,
    carta_compromiso_1       VARCHAR(255) COMMENT 'ruta/URL del archivo escaneado',
    carta_compromiso_2       VARCHAR(255) COMMENT 'ruta/URL del archivo escaneado',
    CONSTRAINT fk_maestro_usuario FOREIGN KEY (id_maestro)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_maestro_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: tutor
-- Datos formales del padre/madre/tutor de un alumno (independiente de los
-- campos simples nombre_padre_madre_tutor/parentesco_tutor de alumno).
-- =====================================================================
CREATE TABLE tutor (
    id_tutor           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre             VARCHAR(100) NOT NULL,
    apellido_paterno   VARCHAR(100) NOT NULL,
    apellido_materno   VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    sexo               ENUM('MASCULINO','FEMENINO','OTRO','PREFIERO NO DECIRLO'),
    calle              VARCHAR(150),
    colonia            VARCHAR(100),
    numero             VARCHAR(20),
    cp                 VARCHAR(10),
    municipio          VARCHAR(100),
    referencia         VARCHAR(255),
    telefono1          VARCHAR(20),
    email              VARCHAR(150),
    curp               CHAR(18) UNIQUE,
    foto               VARCHAR(255),
    fecha_registro     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: alumno (extiende usuario)
-- =====================================================================
CREATE TABLE alumno (
    id_alumno                       INT UNSIGNED PRIMARY KEY,
    nombre                           VARCHAR(100) NOT NULL,
    apellido_paterno                 VARCHAR(100) NOT NULL,
    apellido_materno                 VARCHAR(100) NOT NULL DEFAULT 'SIN APELLIDO',
    curp                             CHAR(18) NOT NULL UNIQUE,
    escolaridad                      VARCHAR(100),
    ocupacion                        VARCHAR(100),
    telefono_1                       VARCHAR(20),
    telefono_2                       VARCHAR(20),
    padece_enfermedad                BOOLEAN NOT NULL DEFAULT FALSE,
    descripcion_enfermedad_alergia   VARCHAR(255),
    grupo_indigena                   VARCHAR(100) DEFAULT 'NINGUNO',
    nombre_padre_madre_tutor         VARCHAR(150),
    parentesco_tutor                 VARCHAR(50),
    telefono_emergencia              VARCHAR(20),
    foto                              VARCHAR(255),
    id_tutor                         INT UNSIGNED NOT NULL,
    tipo_tutor                       ENUM('FAMILIAR','CONOCIDO'),
    CONSTRAINT fk_alumno_usuario FOREIGN KEY (id_alumno)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_alumno_tutor FOREIGN KEY (id_tutor)
        REFERENCES tutor(id_tutor) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: curso
-- =====================================================================
CREATE TABLE curso (
    id_curso               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_curso            VARCHAR(150) NOT NULL,
    disciplina_artistica    VARCHAR(100),
    id_casa_cultura         INT UNSIGNED NOT NULL,
    id_maestro              INT UNSIGNED NOT NULL,
    fecha_inicio            DATE,
    fecha_fin               DATE,
    dias_clase              VARCHAR(100) COMMENT 'Ej: Lunes, Miercoles, Viernes',
    hora_inicio             TIME,
    hora_fin                TIME,
    periodo                 ENUM('ENERO-JULIO','JULIO-AGOSTO','AGOSTO-DICIEMBRE') NOT NULL,
    cupo_maximo             SMALLINT UNSIGNED,
    costo_inscripcion       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado                  ENUM('ACTIVO','FINALIZADO','CANCELADO') NOT NULL DEFAULT 'ACTIVO',
    CONSTRAINT fk_curso_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_curso_maestro FOREIGN KEY (id_maestro)
        REFERENCES maestro(id_maestro) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: inscripcion (documento que avala la inscripción)
-- =====================================================================
CREATE TABLE inscripcion (
    id_inscripcion         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_alumno               INT UNSIGNED NOT NULL,
    id_curso                INT UNSIGNED NOT NULL,
    numero_folio             VARCHAR(30) NOT NULL UNIQUE,
    fecha_inscripcion        DATE NOT NULL,
    edad_al_inscribirse      TINYINT UNSIGNED,
    direccion_actual         VARCHAR(255),
    monto_pagado             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado                   ENUM('ACTIVA','RETIRADA','COMPLETADA') NOT NULL DEFAULT 'ACTIVA',
    situacion_pago           ENUM('PAGO_COMPLETO','BECADO','DESCUENTO') NOT NULL DEFAULT 'PAGO_COMPLETO',
    CONSTRAINT fk_inscripcion_alumno FOREIGN KEY (id_alumno)
        REFERENCES alumno(id_alumno) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_inscripcion_curso FOREIGN KEY (id_curso)
        REFERENCES curso(id_curso) ON DELETE RESTRICT ON UPDATE CASCADE,
    UNIQUE KEY uq_alumno_curso (id_alumno, id_curso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: pago (para estadísticas de recaudación por casa de cultura)
-- =====================================================================
CREATE TABLE pago (
    id_pago              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_inscripcion         INT UNSIGNED NOT NULL,
    fecha_pago              DATE NOT NULL,
    monto                   DECIMAL(10,2) NOT NULL,
    metodo_pago             ENUM('EFECTIVO','TRANSFERENCIA','DEPOSITO') NOT NULL DEFAULT 'EFECTIVO',
    numero_recibo           VARCHAR(30) UNIQUE,
    id_usuario_recibio      INT UNSIGNED,
    CONSTRAINT fk_pago_inscripcion FOREIGN KEY (id_inscripcion)
        REFERENCES inscripcion(id_inscripcion) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pago_usuario FOREIGN KEY (id_usuario_recibio)
        REFERENCES usuario(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: asistencia (respalda la emisión de la constancia)
-- =====================================================================
CREATE TABLE asistencia (
    id_asistencia      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_inscripcion       INT UNSIGNED NOT NULL,
    fecha_clase           DATE NOT NULL,
    presente              BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT fk_asistencia_inscripcion FOREIGN KEY (id_inscripcion)
        REFERENCES inscripcion(id_inscripcion) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_inscripcion_fecha (id_inscripcion, fecha_clase)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: constancia
-- =====================================================================
CREATE TABLE constancia (
    id_constancia          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_inscripcion           INT UNSIGNED NOT NULL UNIQUE,
    fecha_emision             DATE NOT NULL,
    codigo_verificacion       VARCHAR(50) NOT NULL UNIQUE,
    porcentaje_asistencia     DECIMAL(5,2),
    firmado_por               INT UNSIGNED,
    CONSTRAINT fk_constancia_inscripcion FOREIGN KEY (id_inscripcion)
        REFERENCES inscripcion(id_inscripcion) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_constancia_firmante FOREIGN KEY (firmado_por)
        REFERENCES usuario(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: modificacion
-- Bitácora de auditoría: registra quién hizo qué cambio (alta, edición o
-- baja de un registro) y cuándo. Se muestra en la sección de
-- administradores/directores, visible solo para el rol ADMINISTRADOR.
-- =====================================================================
CREATE TABLE modificacion (
    id_modificacion   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usuario        INT UNSIGNED NOT NULL,
    accion            ENUM('CREAR','ACTUALIZAR','ELIMINAR') NOT NULL,
    entidad           VARCHAR(100) NOT NULL,
    descripcion       VARCHAR(255) NOT NULL,
    fecha_hora        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_modificacion_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: concursante
-- Participantes del concurso literario. Guarda los datos de contacto,
-- el seudónimo (con el que la obra se evalúa de forma anónima) y la
-- ruta del archivo del trabajo que sube el concursante.
-- =====================================================================
CREATE TABLE concursante (
    id_concursante       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_completo      VARCHAR(255) NOT NULL,
    direccion            VARCHAR(255) NOT NULL,
    correo_electronico   VARCHAR(150) NOT NULL,
    telefono             VARCHAR(20)  NOT NULL,
    seudonimo            VARCHAR(100) NOT NULL UNIQUE,
    nombre_obra          VARCHAR(255) NOT NULL,
    archivo_obra         VARCHAR(255),
    fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- Se agrega al final la FK de casa_cultura -> director
-- (se crea después porque director depende de casa_cultura)
-- =====================================================================
ALTER TABLE casa_cultura
    ADD CONSTRAINT fk_casa_director FOREIGN KEY (id_director)
        REFERENCES director(id_director) ON DELETE SET NULL ON UPDATE CASCADE;

-- =====================================================================
-- Índices adicionales recomendados para consultas de estadísticas
-- =====================================================================
CREATE INDEX idx_curso_periodo ON curso(periodo);
CREATE INDEX idx_pago_fecha ON pago(fecha_pago);
CREATE INDEX idx_inscripcion_fecha ON inscripcion(fecha_inscripcion);
CREATE INDEX idx_modificacion_usuario ON modificacion(id_usuario);
CREATE INDEX idx_modificacion_fecha ON modificacion(fecha_hora);
CREATE INDEX idx_concursante_correo ON concursante(correo_electronico);
