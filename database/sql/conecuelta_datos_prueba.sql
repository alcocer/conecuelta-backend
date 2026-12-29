-- =====================================================================
-- CONECULTA - Datos de prueba
-- Ejecutar DESPUÉS de conecuelta_db.sql y conecuelta_estadisticas.sql
-- Todos los usuarios de prueba usan la contraseña: "123456" (hasheada con bcrypt, compatible con Hash::check de Laravel)
-- =====================================================================

USE conecuelta_db;

-- =====================================================================
-- 1. USUARIOS (1 admin, 2 directores, 3 maestros, 5 alumnos)
-- =====================================================================
INSERT INTO usuario
(id_usuario, nombre, apellido_paterno, apellido_materno, documento_identidad, fecha_nacimiento, genero, direccion, telefono, correo_electronico, usuario_login, contrasena, rol, estado)
VALUES
-- Administrador
(1, 'Laura',   'Jiménez',   'Solís',       'CURP-ADM001', '1985-04-12', 'FEMENINO', 'Col. Centro, Tuxtla Gutiérrez', '9611234501', 'ljimenez@conecuelta.gob.mx', 'ljimenez',  '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ADMINISTRADOR', 'ACTIVO'),

-- Directores
(2, 'Roberto', 'Pérez',     'Domínguez',   'CURP-DIR001', '1978-09-03', 'MASCULINO', 'Barrio San Roque, Tuxtla Gutiérrez', '9611234502', 'rperez@conecuelta.gob.mx', 'rperez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'DIRECTOR', 'ACTIVO'),
(3, 'Marisol', 'Gómez',     'Aguilar',     'CURP-DIR002', '1980-11-20', 'FEMENINO', 'Barrio El Cerrillo, San Cristóbal de las Casas', '9671234503', 'mgomez@conecuelta.gob.mx', 'mgomez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'DIRECTOR', 'ACTIVO'),

-- Maestros
(4, 'Carlos',  'Hernández', 'Ruiz',        'CURP-MTR001', '1990-02-15', 'MASCULINO', 'Col. Moctezuma, Tuxtla Gutiérrez', '9611234504', 'chernandez@conecuelta.gob.mx', 'chernandez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'MAESTRO', 'ACTIVO'),
(5, 'Ana',     'Torres',    'Méndez',      'CURP-MTR002', '1988-07-22', 'FEMENINO', 'Col. Terán, Tuxtla Gutiérrez', '9611234505', 'atorres@conecuelta.gob.mx', 'atorres', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'MAESTRO', 'ACTIVO'),
(6, 'Miguel',  'López',     'Castellanos', 'CURP-MTR003', '1985-12-01', 'MASCULINO', 'Barrio de Guadalupe, San Cristóbal de las Casas', '9671234506', 'mlopez@conecuelta.gob.mx', 'mlopez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'MAESTRO', 'ACTIVO'),

-- Alumnos
(7,  'Sofía',    'Ramírez',    'Cruz',    'CURP-ALU001', '2012-03-10', 'FEMENINO', 'Col. Patria Nueva, Tuxtla Gutiérrez', '9611234507', 'sofia.ramirez@correo.com', 'sramirez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ALUMNO', 'ACTIVO'),
(8,  'Diego',    'Martínez',   'Ovando',  'CURP-ALU002', '2010-06-18', 'MASCULINO', 'Col. Bienestar Social, Tuxtla Gutiérrez', '9611234508', 'diego.martinez@correo.com', 'dmartinez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ALUMNO', 'ACTIVO'),
(9,  'Valeria',  'Sánchez',    'Pinto',   'CURP-ALU003', '2005-01-25', 'FEMENINO', 'Col. Vista Hermosa, Tuxtla Gutiérrez', '9611234509', 'valeria.sanchez@correo.com', 'vsanchez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ALUMNO', 'ACTIVO'),
(10, 'Emiliano', 'Gutiérrez',  'Nanjá',   'CURP-ALU004', '2011-09-05', 'MASCULINO', 'Barrio de Santa Lucía, San Cristóbal de las Casas', '9671234510', 'emiliano.gutierrez@correo.com', 'egutierrez', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ALUMNO', 'ACTIVO'),
(11, 'Ximena',   'Díaz',       'Luna',    'CURP-ALU005', '2013-05-30', 'FEMENINO', 'Barrio de Mexicanos, San Cristóbal de las Casas', '9671234511', 'ximena.diaz@correo.com', 'xdiaz', '$2y$12$IBslwqwR39Eu8S/MpH/S5eWv8trAd7RCuLb7hAdJF1i/JyHI3Xlei', 'ALUMNO', 'ACTIVO');

-- =====================================================================
-- 2. CASAS DE CULTURA (sin id_director todavía, se actualiza después)
-- =====================================================================
INSERT INTO casa_cultura (id_casa_cultura, nombre, municipio, cve_mun, direccion, telefono)
VALUES
(1, 'Casa de la Cultura de Tuxtla Gutiérrez',      'Tuxtla Gutiérrez',        '101', 'Av. Central Poniente 123', '9613334501'),
(2, 'Casa de la Cultura de San Cristóbal de las Casas', 'San Cristóbal de las Casas', '078', 'Calle Real de Guadalupe 45', '9673334502');

-- =====================================================================
-- 3. ADMINISTRADOR
-- =====================================================================
INSERT INTO administrador (id_administrador, nombre, apellido_paterno, apellido_materno, nivel_acceso, fecha_asignacion)
VALUES
(1, 'Laura', 'Jiménez', 'Solís', 'TOTAL', '2024-01-15');

-- =====================================================================
-- 4. DIRECTORES
-- =====================================================================
INSERT INTO director (id_director, nombre, apellido_paterno, apellido_materno, id_casa_cultura, fecha_inicio_cargo, numero_nombramiento)
VALUES
(2, 'Roberto', 'Pérez', 'Domínguez', 1, '2023-01-01', 'NOMBR-2023-001'),
(3, 'Marisol', 'Gómez', 'Aguilar', 2, '2023-01-01', 'NOMBR-2023-002');

-- Ahora que existen los directores, se asigna cada uno a su casa
UPDATE casa_cultura SET id_director = 2 WHERE id_casa_cultura = 1;
UPDATE casa_cultura SET id_director = 3 WHERE id_casa_cultura = 2;

-- =====================================================================
-- 5. MAESTROS
-- =====================================================================
INSERT INTO maestro
(id_maestro, nombre, apellido_paterno, apellido_materno, id_casa_cultura, especialidad_artistica, formacion_academica, tipo_contrato, fecha_contratacion, horas_asignadas, curp, ine_numero, ine_documento, comprobante_domicilio, hoja_trayectoria, semblanza, carta_compromiso_1, carta_compromiso_2)
VALUES
-- Los documentos (ine_documento, comprobante_domicilio, etc.) se dejan en
-- NULL: son archivos reales que se suben desde el panel, no hay un PDF de
-- prueba que subir aquí. Con una ruta falsa el enlace "Ver documento" daría
-- error 404 al no existir el archivo.
(4, 'Carlos', 'Hernández', 'Ruiz', 1, 'Danza Folklórica', 'Lic. en Educación Artística', 'DE_CONTRATO', '2023-02-01', 12, 'HERC900215HCSRZL01', 'INE-4455667788', NULL, NULL, NULL, 'Bailarín y coreógrafo con más de 10 años de experiencia en danza folklórica chiapaneca.', NULL, NULL),
(5, 'Ana', 'Torres', 'Méndez', 1, 'Pintura y Artes Plásticas', 'Lic. en Artes Visuales', 'INDEPENDIENTE', '2023-03-10', 8, 'TOMA880722MCSRND02', 'INE-5566778899', NULL, NULL, NULL, 'Artista plástica con exposiciones en Chiapas y Ciudad de México.', NULL, NULL),
(6, 'Miguel', 'López', 'Castellanos', 2, 'Música (Marimba y Teatro)', 'Técnico en Música', 'INDEPENDIENTE', '2023-01-20', 10, 'LOCM851201HCSPST03', 'INE-6677889900', NULL, NULL, NULL, 'Marimbista tradicional, también facilitador de talleres de teatro infantil.', NULL, NULL);

-- =====================================================================
-- 6. ALUMNOS
-- =====================================================================
-- 6a. TUTOR (uno por cada alumno, con los datos formales)
INSERT INTO tutor
(id_tutor, nombre, apellido_paterno, apellido_materno, sexo, telefono1)
VALUES
(1, 'María', 'Cruz',      'Pérez',   'FEMENINO',  '9611119911'),
(2, 'Juan',  'Martínez',  'López',   'MASCULINO', '9611119912'),
(3, 'Rosa',  'Pinto',     'Vidal',   'FEMENINO',  '9611119913'),
(4, 'Pedro', 'Gutiérrez', 'Chan',    'MASCULINO', '9671119914'),
(5, 'Juana', 'Luna',      'Díaz',    'FEMENINO',  '9671119915');

INSERT INTO alumno
(id_alumno, nombre, apellido_paterno, apellido_materno, curp, escolaridad, ocupacion, telefono_1, telefono_2, padece_enfermedad, descripcion_enfermedad_alergia, grupo_indigena, nombre_padre_madre_tutor, parentesco_tutor, telefono_emergencia, id_tutor)
VALUES
(7,  'Sofía',    'Ramírez',   'Cruz',   'RACS120310MCSMRF01', 'Primaria',     'Estudiante', '9611234507', NULL,          FALSE, NULL,                    'NINGUNO', 'María Cruz Pérez',        'MADRE', '9611119911', 1),
(8,  'Diego',    'Martínez',  'Ovando', 'MAOD100618HCSRVG02', 'Primaria',     'Estudiante', '9611234508', '9611234599',  TRUE,  'Alergia a la penicilina', 'NINGUNO', 'Juan Martínez López',     'PADRE', '9611119912', 2),
(9,  'Valeria',  'Sánchez',   'Pinto',  'SAPV050125MCSNLL03', 'Preparatoria', 'Estudiante', '9611234509', NULL,          FALSE, NULL,                    'NINGUNO', 'Rosa Pinto Vidal',        'MADRE', '9611119913', 3),
(10, 'Emiliano', 'Gutiérrez', 'Nanjá',  'GUNE110905HCSTHM04', 'Primaria',     'Estudiante', '9671234510', NULL,          FALSE, NULL,                    'TSOTSIL', 'Pedro Gutiérrez Chan',    'PADRE', '9671119914', 4),
(11, 'Ximena',   'Díaz',      'Luna',   'DILX130530MCSZNM05', 'Preescolar',   'Estudiante', '9671234511', '9671234599',  FALSE, NULL,                    'TSELTAL',  'Juana Luna Díaz',        'MADRE', '9671119915', 5);

-- Enfermedades y alergias por separado (las columnas padece_enfermedad y
-- descripcion_enfermedad_alergia ya no se usan).
UPDATE alumno SET tiene_enfermedad = FALSE, tiene_alergia = FALSE WHERE id_alumno IN (7, 9, 10, 11);
UPDATE alumno SET tiene_enfermedad = FALSE, tiene_alergia = TRUE, alergias = 'Penicilina' WHERE id_alumno = 8;

-- =====================================================================
-- 7. CURSOS
-- =====================================================================
INSERT INTO curso
(id_curso, nombre_curso, disciplina_artistica, id_casa_cultura, id_maestro, fecha_inicio, fecha_fin, dias_clase, hora_inicio, hora_fin, periodo, cupo_maximo, costo_inscripcion, estado)
VALUES
(1, 'Danza Folklórica Chiapaneca', 'Danza',   1, 4, '2026-01-12', '2026-07-03', 'Lunes, Miércoles, Viernes', '16:00:00', '18:00:00', 'ENERO-JULIO',      25, 150.00, 'FINALIZADO'),
(2, 'Pintura al Óleo',             'Pintura', 1, 5, '2026-08-03', '2026-12-11', 'Martes, Jueves',            '17:00:00', '19:00:00', 'AGOSTO-DICIEMBRE', 15, 200.00, 'ACTIVO'),
(3, 'Marimba Tradicional',         'Música',  2, 6, '2026-01-12', '2026-07-03', 'Lunes, Miércoles',          '15:00:00', '17:00:00', 'ENERO-JULIO',      20, 100.00, 'FINALIZADO'),
(4, 'Teatro Infantil de Verano',   'Teatro',  2, 6, '2026-07-06', '2026-08-14', 'Lunes a Viernes',           '09:00:00', '11:00:00', 'JULIO-AGOSTO',     20,  50.00, 'ACTIVO');

-- Días de clase de cada curso (tabla curso_dia).
INSERT INTO curso_dia (id_curso, dia)
VALUES
(1, 'LUNES'), (1, 'MIERCOLES'), (1, 'VIERNES'),
(2, 'MARTES'), (2, 'JUEVES'),
(3, 'LUNES'), (3, 'MIERCOLES'),
(4, 'LUNES'), (4, 'MARTES'), (4, 'MIERCOLES'), (4, 'JUEVES'), (4, 'VIERNES');

-- =====================================================================
-- 8. INSCRIPCIONES
-- =====================================================================
INSERT INTO inscripcion
(id_inscripcion, id_alumno, id_curso, numero_folio, fecha_inscripcion, edad_al_inscribirse, direccion_actual, monto_pagado, estado, situacion_pago)
VALUES
(1, 7,  1, 'FOLIO-2026-0001', '2026-01-10', 13, 'Col. Patria Nueva, Tuxtla Gutiérrez',            150.00, 'COMPLETADA', 'PAGO_COMPLETO'),
(2, 8,  1, 'FOLIO-2026-0002', '2026-01-10', 15, 'Col. Bienestar Social, Tuxtla Gutiérrez',        150.00, 'COMPLETADA', 'PAGO_COMPLETO'),
(3, 9,  2, 'FOLIO-2026-0003', '2026-08-01', 21, 'Col. Vista Hermosa, Tuxtla Gutiérrez',            200.00, 'ACTIVA', 'PAGO_COMPLETO'),
(4, 10, 3, 'FOLIO-2026-0004', '2026-01-08', 14, 'Barrio de Santa Lucía, San Cristóbal de las Casas', 100.00, 'COMPLETADA', 'BECADO'),
(5, 11, 4, 'FOLIO-2026-0005', '2026-07-04', 13, 'Barrio de Mexicanos, San Cristóbal de las Casas',   50.00, 'ACTIVA', 'DESCUENTO');

-- =====================================================================
-- 9. PAGOS
-- =====================================================================
INSERT INTO pago (id_pago, id_inscripcion, fecha_pago, monto, metodo_pago, numero_recibo, id_usuario_recibio)
VALUES
(1, 1, '2026-01-10', 150.00, 'EFECTIVO',      'REC-0001', 2),
(2, 2, '2026-01-10', 150.00, 'EFECTIVO',      'REC-0002', 2),
(3, 3, '2026-08-01', 200.00, 'TRANSFERENCIA', 'REC-0003', 2),
(4, 4, '2026-01-08', 100.00, 'EFECTIVO',      'REC-0004', 3),
(5, 5, '2026-07-04', 50.00,  'EFECTIVO',      'REC-0005', 3);

-- =====================================================================
-- 10. ASISTENCIA (muestra de algunas clases del curso 1 y curso 3, ya finalizados)
-- =====================================================================
INSERT INTO asistencia (id_inscripcion, fecha_clase, presente) VALUES
(1, '2026-01-12', TRUE),
(1, '2026-01-14', TRUE),
(1, '2026-01-16', FALSE),
(2, '2026-01-12', TRUE),
(2, '2026-01-14', FALSE),
(2, '2026-01-16', TRUE),
(4, '2026-01-08', TRUE),
(4, '2026-01-10', TRUE);

-- =====================================================================
-- 11. CONSTANCIAS (solo para inscripciones completadas)
-- =====================================================================
INSERT INTO constancia (id_inscripcion, fecha_emision, codigo_verificacion, porcentaje_asistencia, firmado_por)
VALUES
(1, '2026-07-05', 'CONST-2026-0001', 90.00, 2),
(2, '2026-07-05', 'CONST-2026-0002', 85.00, 2),
(4, '2026-07-05', 'CONST-2026-0003', 95.00, 3);

-- =====================================================================
-- Casa de cultura de tutores y alumnos (aislamiento entre casas): cada
-- alumno queda en la casa del curso donde está inscrito y cada tutor en
-- la casa de su alumno.
-- =====================================================================
UPDATE alumno a
JOIN inscripcion i ON i.id_alumno = a.id_alumno
JOIN curso c ON c.id_curso = i.id_curso
SET a.id_casa_cultura = c.id_casa_cultura;

UPDATE tutor t
JOIN alumno a ON a.id_tutor = t.id_tutor
SET t.id_casa_cultura = a.id_casa_cultura;

-- =====================================================================
-- Dirección por partes: la dirección capturada en una sola línea pasa a
-- "calle" (igual que hace la migración en las bases existentes).
-- =====================================================================
UPDATE usuario SET calle = direccion WHERE direccion IS NOT NULL AND direccion <> '' AND (calle IS NULL OR calle = '');

UPDATE casa_cultura SET calle = direccion WHERE direccion IS NOT NULL AND direccion <> '' AND (calle IS NULL OR calle = '');

-- =====================================================================
-- Administrador general, número de empleado y área, y permisos por área.
-- En los datos de prueba el administrador general es ljimenez (en una base
-- existente la migración marca al usuario "admin").
-- =====================================================================
UPDATE administrador SET es_general = TRUE, numero_empleado = 'EMP-ADM-001', area = 'Dirección de Casas de Cultura' WHERE id_administrador = 1;

UPDATE director SET numero_empleado = 'EMP-DIR-001', area = 'Casa de Cultura Tuxtla' WHERE id_director = 2;
UPDATE director SET numero_empleado = 'EMP-DIR-002', area = 'Casa de Cultura San Cristóbal' WHERE id_director = 3;

INSERT INTO administrador_permiso (id_administrador, area)
SELECT a.id_administrador, p.area
FROM administrador a
CROSS JOIN (
    SELECT 'casas' AS area UNION ALL SELECT 'directores' UNION ALL SELECT 'maestros' UNION ALL SELECT 'cursos'
    UNION ALL SELECT 'tutores' UNION ALL SELECT 'alumnos' UNION ALL SELECT 'inscripciones' UNION ALL SELECT 'pagos'
    UNION ALL SELECT 'asistencia' UNION ALL SELECT 'constancias' UNION ALL SELECT 'estadisticas' UNION ALL SELECT 'modificaciones'
) p;

-- =====================================================================
-- Costo acordado de cada inscripción: el costo de su curso (igual que hace
-- la migración en las bases existentes).
-- =====================================================================
UPDATE inscripcion i
JOIN curso c ON c.id_curso = i.id_curso
SET i.costo_acordado = c.costo_inscripcion;
