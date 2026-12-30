-- =====================================================================
-- Base de datos: CONECULTA - Sistema de Administración de Cursos Artísticos
-- Motor: MySQL 8.0+
-- =====================================================================

CREATE DATABASE IF NOT EXISTS conecuelta_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_spanish_ci;

USE conecuelta_db;

-- =====================================================================
-- TABLA: municipio (catálogo de los 124 municipios de Chiapas, claves INEGI)
-- Fuente: database/data/municipios-chiapas.txt (la clave 095 no existe).
-- Se corrigen los nombres de 008 (Ángel Albino Corzo) y 017 (Cintalapa de
-- Figueroa). También lo llenan la migración 2026_12_26_000006 y MunicipioSeeder.
-- =====================================================================
CREATE TABLE municipio (
    cve_mun   CHAR(3)      NOT NULL PRIMARY KEY COMMENT 'clave INEGI del municipio',
    nombre    VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

INSERT INTO municipio (cve_mun, nombre) VALUES
('001', 'Acacoyagua'),
('002', 'Acala'),
('003', 'Acapetahua'),
('004', 'Altamirano'),
('005', 'Amatán'),
('006', 'Amatenango de la Frontera'),
('007', 'Amatenango del Valle'),
('008', 'Ángel Albino Corzo'),
('009', 'Arriaga'),
('010', 'Bejucal de Ocampo'),
('011', 'Bella Vista'),
('012', 'Berriozábal'),
('013', 'Bochil'),
('014', 'El Bosque'),
('015', 'Cacahoatán'),
('016', 'Catazajá'),
('017', 'Cintalapa de Figueroa'),
('018', 'Coapilla'),
('019', 'Comitán de Domínguez'),
('020', 'La Concordia'),
('021', 'Copainalá'),
('022', 'Chalchihuitán'),
('023', 'Chamula'),
('024', 'Chanal'),
('025', 'Chapultenango'),
('026', 'Chenalhó'),
('027', 'Chiapa de Corzo'),
('028', 'Chiapilla'),
('029', 'Chicoasén'),
('030', 'Chicomuselo'),
('031', 'Chilón'),
('032', 'Escuintla'),
('033', 'Francisco León'),
('034', 'Frontera Comalapa'),
('035', 'Frontera Hidalgo'),
('036', 'La Grandeza'),
('037', 'Huehuetán'),
('038', 'Huixtán'),
('039', 'Huitiupán'),
('040', 'Huixtla'),
('041', 'La Independencia'),
('042', 'Ixhuatán'),
('043', 'Ixtacomitán'),
('044', 'Ixtapa'),
('045', 'Ixtapangajoya'),
('046', 'Jiquipilas'),
('047', 'Jitotol'),
('048', 'Juárez'),
('049', 'Larráinzar'),
('050', 'La Libertad'),
('051', 'Mapastepec'),
('052', 'Las Margaritas'),
('053', 'Mazapa de Madero'),
('054', 'Mazatán'),
('055', 'Metapa'),
('056', 'Mitontic'),
('057', 'Motozintla'),
('058', 'Nicolás Ruíz'),
('059', 'Ocosingo'),
('060', 'Ocotepec'),
('061', 'Ocozocoautla de Espinosa'),
('062', 'Ostuacán'),
('063', 'Osumacinta'),
('064', 'Oxchuc'),
('065', 'Palenque'),
('066', 'Pantelhó'),
('067', 'Pantepec'),
('068', 'Pichucalco'),
('069', 'Pijijiapan'),
('070', 'El Porvenir'),
('071', 'Villa Comaltitlán'),
('072', 'Pueblo Nuevo Solistahuacán'),
('073', 'Rayón'),
('074', 'Reforma'),
('075', 'Las Rosas'),
('076', 'Sabanilla'),
('077', 'Salto de Agua'),
('078', 'San Cristóbal de las Casas'),
('079', 'San Fernando'),
('080', 'Siltepec'),
('081', 'Simojovel'),
('082', 'Sitalá'),
('083', 'Socoltenango'),
('084', 'Solosuchiapa'),
('085', 'Soyaló'),
('086', 'Suchiapa'),
('087', 'Suchiate'),
('088', 'Sunuapa'),
('089', 'Tapachula'),
('090', 'Tapalapa'),
('091', 'Tapilula'),
('092', 'Tecpatán'),
('093', 'Tenejapa'),
('094', 'Teopisca'),
('096', 'Tila'),
('097', 'Tonalá'),
('098', 'Totolapa'),
('099', 'La Trinitaria'),
('100', 'Tumbalá'),
('101', 'Tuxtla Gutiérrez'),
('102', 'Tuxtla Chico'),
('103', 'Tuzantán'),
('104', 'Tzimol'),
('105', 'Unión Juárez'),
('106', 'Venustiano Carranza'),
('107', 'Villa Corzo'),
('108', 'Villaflores'),
('109', 'Yajalón'),
('110', 'San Lucas'),
('111', 'Zinacantán'),
('112', 'San Juan Cancuc'),
('113', 'Aldama'),
('114', 'Benemérito de las Américas'),
('115', 'Maravilla Tenejapa'),
('116', 'Marqués de Comillas'),
('117', 'Montecristo de Guerrero'),
('118', 'San Andrés Duraznal'),
('119', 'Santiago el Pinar'),
('120', 'Capitán Luis Ángel Vidal'),
('121', 'Rincón Chamula San Pedro'),
('122', 'El Parral'),
('123', 'Emiliano Zapata'),
('124', 'Mezcalapa'),
('125', 'Honduras de la Sierra');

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
    direccion            VARCHAR(255) COMMENT 'dirección anterior en una sola línea; ya no se usa (se copió a calle)',
    calle                VARCHAR(255),
    numero               VARCHAR(20),
    colonia              VARCHAR(100),
    municipio            VARCHAR(100),
    cve_mun              CHAR(3) COLLATE utf8mb4_spanish_ci NULL COMMENT 'municipio del catálogo (tabla municipio); "municipio" guarda su nombre',
    cp                   VARCHAR(5),
    referencia           VARCHAR(255),
    telefono             VARCHAR(20),
    correo_electronico   VARCHAR(150) UNIQUE,
    usuario_login        VARCHAR(50)  NULL UNIQUE COMMENT 'solo administradores y directores; NULL en maestros y alumnos (no inician sesión)',
    contrasena           VARCHAR(255) NULL COMMENT 'cifrada; NULL en maestros y alumnos',
    rol                  ENUM('ADMINISTRADOR','DIRECTOR','MAESTRO','ALUMNO') NOT NULL,
    foto                 VARCHAR(255),
    estado               ENUM('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
    fecha_baja           DATETIME NULL COMMENT 'fecha de la última baja (las anteriores quedan en la bitácora)',
    motivo_baja          VARCHAR(500) NULL COMMENT 'motivo de la última baja',
    fecha_registro       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_usuario_municipio FOREIGN KEY (cve_mun)
        REFERENCES municipio(cve_mun) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: casa_cultura
-- (id_director se agrega como FK al final, por dependencia circular con director)
-- =====================================================================
CREATE TABLE casa_cultura (
    id_casa_cultura   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre            VARCHAR(150) NOT NULL,
    municipio         VARCHAR(100),
    cve_mun           CHAR(3) COLLATE utf8mb4_spanish_ci NULL COMMENT 'municipio del catálogo (tabla municipio); "municipio" guarda su nombre',
    localidad         VARCHAR(100),
    direccion         VARCHAR(255) COMMENT 'dirección anterior en una sola línea; ya no se usa (se copió a calle)',
    calle             VARCHAR(255),
    numero            VARCHAR(20),
    colonia           VARCHAR(100),
    codigo_postal     VARCHAR(10),
    referencia        VARCHAR(255),
    telefono          VARCHAR(20),
    redes_sociales    VARCHAR(255),
    correo            VARCHAR(150),
    fecha_alta        DATE,
    logotipo          VARCHAR(255),
    id_director       INT UNSIGNED NULL,
    fecha_registro    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_casa_cultura_municipio FOREIGN KEY (cve_mun)
        REFERENCES municipio(cve_mun) ON DELETE RESTRICT ON UPDATE CASCADE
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
    numero_empleado     VARCHAR(30) NULL COMMENT 'obligatorio en el sistema; NULL solo en registros viejos',
    area                VARCHAR(150) NULL COMMENT 'área de adscripción; obligatoria en el sistema',
    es_general          BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'administrador general: todas las áreas y gestiona administradores',
    CONSTRAINT uq_administrador_numero_empleado UNIQUE (numero_empleado),
    CONSTRAINT fk_admin_usuario FOREIGN KEY (id_administrador)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: administrador_permiso (áreas a las que tiene acceso cada
-- administrador que no es el general; claves en PermisoAreaService::AREAS)
-- =====================================================================
CREATE TABLE administrador_permiso (
    id_administrador   INT UNSIGNED NOT NULL,
    area               VARCHAR(50)  NOT NULL,
    PRIMARY KEY (id_administrador, area),
    CONSTRAINT fk_permiso_administrador FOREIGN KEY (id_administrador)
        REFERENCES administrador(id_administrador) ON DELETE CASCADE ON UPDATE CASCADE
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
    numero_empleado       VARCHAR(30) NULL COMMENT 'obligatorio en el sistema; NULL solo en registros viejos',
    area                  VARCHAR(150) NULL COMMENT 'área de adscripción; obligatoria en el sistema',
    CONSTRAINT uq_director_numero_empleado UNIQUE (numero_empleado),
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
    carta_compromiso_1       VARCHAR(255) COMMENT 'ruta del archivo escaneado; solo consulta (la carta compromiso ahora es del curso)',
    carta_compromiso_2       VARCHAR(255) COMMENT 'ruta del archivo escaneado; solo consulta (la carta compromiso ahora es del curso)',
    CONSTRAINT fk_maestro_usuario FOREIGN KEY (id_maestro)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_maestro_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: tutor
-- Datos formales del padre/madre/tutor de un alumno. El alumno guarda solo
-- id_tutor y su parentesco con él (parentesco_tutor); el nombre sale de aquí.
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
    cve_mun            CHAR(3) COLLATE utf8mb4_spanish_ci NULL COMMENT 'municipio del catálogo (tabla municipio); "municipio" guarda su nombre',
    referencia         VARCHAR(255),
    telefono1          VARCHAR(20),
    email              VARCHAR(150),
    curp               CHAR(18) UNIQUE,
    foto               VARCHAR(255),
    id_casa_cultura    INT UNSIGNED NULL COMMENT 'casa de cultura a la que pertenece; NULL solo en registros viejos sin casa deducible',
    estado             ENUM('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
    fecha_baja         DATETIME NULL COMMENT 'fecha de la última baja (las anteriores quedan en la bitácora)',
    motivo_baja        VARCHAR(500) NULL COMMENT 'motivo de la última baja',
    fecha_registro     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tutor_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_tutor_municipio FOREIGN KEY (cve_mun)
        REFERENCES municipio(cve_mun) ON DELETE RESTRICT ON UPDATE CASCADE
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
    padece_enfermedad                BOOLEAN NOT NULL DEFAULT FALSE COMMENT 'sin uso: reemplazado por tiene_enfermedad (se quitará)',
    descripcion_enfermedad_alergia   VARCHAR(255) COMMENT 'sin uso: reemplazado por enfermedades y alergias (se quitará)',
    tiene_enfermedad                 BOOLEAN NULL COMMENT 'NULL: no se ha preguntado',
    enfermedades                     VARCHAR(255),
    tiene_alergia                    BOOLEAN NULL COMMENT 'NULL: no se ha preguntado',
    alergias                         VARCHAR(255),
    grupo_indigena                   VARCHAR(100) DEFAULT 'NINGUNO',
    grupo_indigena_otro              VARCHAR(100) COMMENT 'lo especificado cuando grupo_indigena es OTRO',
    nombre_padre_madre_tutor         VARCHAR(150) COMMENT 'sin uso: el nombre sale de la tabla tutor (se quitará)',
    parentesco_tutor                 VARCHAR(50) COMMENT 'parentesco de este alumno con su tutor',
    telefono_emergencia              VARCHAR(20),
    foto                              VARCHAR(255),
    id_tutor                         INT UNSIGNED NOT NULL,
    tipo_tutor                       ENUM('FAMILIAR','CONOCIDO'),
    id_casa_cultura                  INT UNSIGNED NULL COMMENT 'casa de cultura a la que pertenece; NULL solo en registros viejos sin casa deducible',
    CONSTRAINT fk_alumno_usuario FOREIGN KEY (id_alumno)
        REFERENCES usuario(id_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_alumno_tutor FOREIGN KEY (id_tutor)
        REFERENCES tutor(id_tutor) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_alumno_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE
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
    dias_clase              VARCHAR(100) COMMENT 'texto libre anterior, sin uso: solo respaldo (los días están en curso_dia)',
    hora_inicio             TIME,
    hora_fin                TIME,
    periodo                 ENUM('ENERO-JULIO','JULIO-AGOSTO','AGOSTO-DICIEMBRE') NOT NULL,
    cupo_maximo             SMALLINT UNSIGNED,
    costo_inscripcion       DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    estado                  ENUM('ACTIVO','FINALIZADO','CANCELADO') NOT NULL DEFAULT 'ACTIVO',
    carta_compromiso        VARCHAR(255) COMMENT 'ruta del archivo en el disco privado',
    CONSTRAINT fk_curso_casa FOREIGN KEY (id_casa_cultura)
        REFERENCES casa_cultura(id_casa_cultura) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_curso_maestro FOREIGN KEY (id_maestro)
        REFERENCES maestro(id_maestro) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- TABLA: curso_dia (días de la semana en que se imparte cada curso; con
-- el horario sirven para evitar choques de horario del maestro)
-- =====================================================================
CREATE TABLE curso_dia (
    id_curso   INT UNSIGNED NOT NULL,
    dia        ENUM('LUNES','MARTES','MIERCOLES','JUEVES','VIERNES','SABADO','DOMINGO') NOT NULL,
    PRIMARY KEY (id_curso, dia),
    CONSTRAINT fk_curso_dia_curso FOREIGN KEY (id_curso)
        REFERENCES curso(id_curso) ON DELETE CASCADE ON UPDATE CASCADE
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
    direccion_actual         VARCHAR(255) COMMENT 'ya no se pide en el formulario; se conserva la de registros viejos',
    monto_pagado             DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    costo_acordado           DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'lo que se paga en una sola exhibición: el costo del curso, o menos con beca o descuento',
    estado                   ENUM('ACTIVA','RETIRADA','COMPLETADA') NOT NULL DEFAULT 'ACTIVA',
    fecha_retiro             DATE NULL COMMENT 'cuándo pasó a RETIRADA; vacía si nunca se retiró o se reactivó',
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
    nombre_recibio          VARCHAR(255) NULL COMMENT 'nombre de quien recibió, guardado en el momento; se conserva si se elimina',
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
    nombre_firmante           VARCHAR(255) NULL COMMENT 'nombre de quien firmó, guardado en el momento; se conserva si se elimina',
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
    id_usuario        INT UNSIGNED NULL COMMENT 'quién hizo el cambio; NULL si esa persona se eliminó definitivamente',
    nombre_usuario    VARCHAR(255) NULL COMMENT 'nombre de quien hizo el cambio, guardado en el momento',
    accion            ENUM('CREAR','ACTUALIZAR','ELIMINAR','BAJA') NOT NULL,
    entidad           VARCHAR(100) NOT NULL,
    id_registro       INT UNSIGNED NULL COMMENT 'id del registro afectado (persona, curso...); NULL en registros viejos',
    descripcion       VARCHAR(1000) NOT NULL,
    fecha_hora        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_modificacion_registro (entidad, id_registro),
    CONSTRAINT fk_modificacion_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuario(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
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
