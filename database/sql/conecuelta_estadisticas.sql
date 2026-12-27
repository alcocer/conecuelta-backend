-- =====================================================================
-- CONECULTA - Vistas y Procedimientos de Estadísticas
-- Ejecutar DESPUÉS de conecuelta_db.sql. Se puede volver a ejecutar sobre
-- una base existente: las vistas se reemplazan y los procedimientos se
-- borran y se crean de nuevo.
-- =====================================================================

USE conecuelta_db;

-- =====================================================================
-- VISTAS
-- =====================================================================

-- 1. Recaudación total histórica por casa de cultura
CREATE OR REPLACE VIEW vw_recaudacion_por_casa AS
SELECT
    cc.id_casa_cultura,
    cc.nombre                AS nombre_casa,
    COUNT(DISTINCT p.id_pago) AS total_pagos,
    COALESCE(SUM(p.monto), 0) AS total_recaudado
FROM casa_cultura cc
LEFT JOIN curso c        ON c.id_casa_cultura = cc.id_casa_cultura
LEFT JOIN inscripcion i  ON i.id_curso = c.id_curso
LEFT JOIN pago p         ON p.id_inscripcion = i.id_inscripcion
GROUP BY cc.id_casa_cultura, cc.nombre;

-- 2. Recaudación por casa y por período (ENERO-JULIO, JULIO-AGOSTO, AGOSTO-DICIEMBRE)
CREATE OR REPLACE VIEW vw_recaudacion_por_casa_periodo AS
SELECT
    cc.id_casa_cultura,
    cc.nombre           AS nombre_casa,
    c.periodo,
    COALESCE(SUM(p.monto), 0) AS total_recaudado
FROM casa_cultura cc
JOIN curso c        ON c.id_casa_cultura = cc.id_casa_cultura
LEFT JOIN inscripcion i ON i.id_curso = c.id_curso
LEFT JOIN pago p        ON p.id_inscripcion = i.id_inscripcion
GROUP BY cc.id_casa_cultura, cc.nombre, c.periodo;

-- 3. Alumnos activos (inscripción vigente) por casa de cultura
CREATE OR REPLACE VIEW vw_alumnos_activos_por_casa AS
SELECT
    cc.id_casa_cultura,
    cc.nombre AS nombre_casa,
    COUNT(DISTINCT i.id_alumno) AS total_alumnos_activos
FROM casa_cultura cc
JOIN curso c       ON c.id_casa_cultura = cc.id_casa_cultura
JOIN inscripcion i ON i.id_curso = c.id_curso AND i.estado = 'ACTIVA'
GROUP BY cc.id_casa_cultura, cc.nombre;

-- 4. Cantidad de cursos por casa y por estado
CREATE OR REPLACE VIEW vw_cursos_por_casa AS
SELECT
    cc.id_casa_cultura,
    cc.nombre AS nombre_casa,
    c.estado,
    COUNT(*) AS total_cursos
FROM casa_cultura cc
JOIN curso c ON c.id_casa_cultura = cc.id_casa_cultura
GROUP BY cc.id_casa_cultura, cc.nombre, c.estado;

-- 5. Alumnos por disciplina artística (a nivel general, todas las casas)
CREATE OR REPLACE VIEW vw_alumnos_por_disciplina AS
SELECT
    c.disciplina_artistica,
    COUNT(DISTINCT i.id_alumno) AS total_alumnos
FROM curso c
JOIN inscripcion i ON i.id_curso = c.id_curso
GROUP BY c.disciplina_artistica;

-- 6. Alumnos por grupo indígena (para estadísticas de inclusión)
CREATE OR REPLACE VIEW vw_alumnos_por_grupo_indigena AS
SELECT
    a.grupo_indigena,
    COUNT(*) AS total_alumnos
FROM alumno a
GROUP BY a.grupo_indigena;

-- 7. Porcentaje de asistencia por curso
CREATE OR REPLACE VIEW vw_asistencia_por_curso AS
SELECT
    c.id_curso,
    c.nombre_curso,
    COUNT(*)                                            AS total_registros,
    SUM(CASE WHEN a.presente THEN 1 ELSE 0 END)         AS total_presentes,
    ROUND(
        SUM(CASE WHEN a.presente THEN 1 ELSE 0 END) * 100.0 / COUNT(*), 2
    ) AS porcentaje_asistencia
FROM curso c
JOIN inscripcion i  ON i.id_curso = c.id_curso
JOIN asistencia a   ON a.id_inscripcion = i.id_inscripcion
GROUP BY c.id_curso, c.nombre_curso;

-- 8. Constancias emitidas por casa de cultura
CREATE OR REPLACE VIEW vw_constancias_por_casa AS
SELECT
    cc.id_casa_cultura,
    cc.nombre AS nombre_casa,
    COUNT(*) AS total_constancias
FROM casa_cultura cc
JOIN curso c        ON c.id_casa_cultura = cc.id_casa_cultura
JOIN inscripcion i  ON i.id_curso = c.id_curso
JOIN constancia co  ON co.id_inscripcion = i.id_inscripcion
GROUP BY cc.id_casa_cultura, cc.nombre;

-- 9. Maestros y carga horaria por casa de cultura
CREATE OR REPLACE VIEW vw_maestros_por_casa AS
SELECT
    cc.id_casa_cultura,
    cc.nombre AS nombre_casa,
    COUNT(*) AS total_maestros,
    COALESCE(SUM(m.horas_asignadas), 0) AS total_horas_asignadas
FROM casa_cultura cc
JOIN maestro m ON m.id_casa_cultura = cc.id_casa_cultura
GROUP BY cc.id_casa_cultura, cc.nombre;

-- =====================================================================
-- PROCEDIMIENTOS ALMACENADOS
-- =====================================================================

DELIMITER //

-- 1. Recaudación por casa en un rango de fechas (para reportes mensuales/anuales)
DROP PROCEDURE IF EXISTS sp_recaudacion_por_rango_fechas //
CREATE PROCEDURE sp_recaudacion_por_rango_fechas(
    IN p_fecha_inicio DATE,
    IN p_fecha_fin DATE
)
BEGIN
    SELECT
        cc.id_casa_cultura,
        cc.nombre AS nombre_casa,
        COUNT(p.id_pago) AS total_pagos,
        COALESCE(SUM(p.monto), 0) AS total_recaudado
    FROM casa_cultura cc
    JOIN curso c        ON c.id_casa_cultura = cc.id_casa_cultura
    JOIN inscripcion i  ON i.id_curso = c.id_curso
    JOIN pago p         ON p.id_inscripcion = i.id_inscripcion
    WHERE p.fecha_pago BETWEEN p_fecha_inicio AND p_fecha_fin
    GROUP BY cc.id_casa_cultura, cc.nombre
    ORDER BY total_recaudado DESC;
END //

-- 2. Recaudación mensual de un año dado, desglosada por casa de cultura
DROP PROCEDURE IF EXISTS sp_recaudacion_mensual //
CREATE PROCEDURE sp_recaudacion_mensual(
    IN p_anio INT
)
BEGIN
    SELECT
        cc.id_casa_cultura,
        cc.nombre AS nombre_casa,
        MONTH(p.fecha_pago) AS mes,
        COALESCE(SUM(p.monto), 0) AS total_recaudado
    FROM casa_cultura cc
    JOIN curso c        ON c.id_casa_cultura = cc.id_casa_cultura
    JOIN inscripcion i  ON i.id_curso = c.id_curso
    JOIN pago p         ON p.id_inscripcion = i.id_inscripcion
    WHERE YEAR(p.fecha_pago) = p_anio
    GROUP BY cc.id_casa_cultura, cc.nombre, MONTH(p.fecha_pago)
    ORDER BY cc.nombre, mes;
END //

-- 3. Resumen estadístico completo de una casa de cultura específica
DROP PROCEDURE IF EXISTS sp_estadisticas_casa //
CREATE PROCEDURE sp_estadisticas_casa(
    IN p_id_casa INT UNSIGNED
)
BEGIN
    -- Datos generales de la casa. El municipio sale del catálogo (cve_mun);
    -- si la casa aún no tiene clave, se usa el texto anterior.
    SELECT cc.nombre,
           COALESCE(m.nombre, cc.municipio) AS municipio,
           cc.cve_mun,
           cc.localidad
    FROM casa_cultura cc
    LEFT JOIN municipio m ON m.cve_mun = cc.cve_mun
    WHERE cc.id_casa_cultura = p_id_casa;

    -- Cursos por estado
    SELECT estado, COUNT(*) AS total
    FROM curso
    WHERE id_casa_cultura = p_id_casa
    GROUP BY estado;

    -- Alumnos activos
    SELECT COUNT(DISTINCT i.id_alumno) AS total_alumnos_activos
    FROM curso c
    JOIN inscripcion i ON i.id_curso = c.id_curso
    WHERE c.id_casa_cultura = p_id_casa AND i.estado = 'ACTIVA';

    -- Maestros y horas asignadas
    SELECT COUNT(*) AS total_maestros, COALESCE(SUM(horas_asignadas), 0) AS total_horas
    FROM maestro
    WHERE id_casa_cultura = p_id_casa;

    -- Recaudación total
    SELECT COALESCE(SUM(p.monto), 0) AS total_recaudado
    FROM curso c
    JOIN inscripcion i ON i.id_curso = c.id_curso
    JOIN pago p        ON p.id_inscripcion = i.id_inscripcion
    WHERE c.id_casa_cultura = p_id_casa;

    -- Constancias emitidas
    SELECT COUNT(*) AS total_constancias
    FROM curso c
    JOIN inscripcion i ON i.id_curso = c.id_curso
    JOIN constancia co ON co.id_inscripcion = i.id_inscripcion
    WHERE c.id_casa_cultura = p_id_casa;
END //

-- 4. Top N cursos con más inscripciones (a nivel general o por casa)
DROP PROCEDURE IF EXISTS sp_top_cursos_mas_inscritos //
CREATE PROCEDURE sp_top_cursos_mas_inscritos(
    IN p_id_casa INT UNSIGNED,  -- pasar NULL para todas las casas
    IN p_limite INT
)
BEGIN
    SELECT
        c.id_curso,
        c.nombre_curso,
        cc.nombre AS nombre_casa,
        COUNT(i.id_inscripcion) AS total_inscritos
    FROM curso c
    JOIN casa_cultura cc ON cc.id_casa_cultura = c.id_casa_cultura
    LEFT JOIN inscripcion i ON i.id_curso = c.id_curso
    WHERE p_id_casa IS NULL OR c.id_casa_cultura = p_id_casa
    GROUP BY c.id_curso, c.nombre_curso, cc.nombre
    ORDER BY total_inscritos DESC
    LIMIT p_limite;
END //

-- 5. Estadísticas generales de todo el sistema (para el dashboard del ADMINISTRADOR)
DROP PROCEDURE IF EXISTS sp_estadisticas_generales //
CREATE PROCEDURE sp_estadisticas_generales()
BEGIN
    SELECT
        (SELECT COUNT(*) FROM casa_cultura)                        AS total_casas_cultura,
        (SELECT COUNT(*) FROM curso WHERE estado = 'ACTIVO')       AS total_cursos_activos,
        (SELECT COUNT(*) FROM alumno)                              AS total_alumnos,
        (SELECT COUNT(*) FROM maestro)                             AS total_maestros,
        (SELECT COUNT(*) FROM constancia)                          AS total_constancias_emitidas,
        (SELECT COALESCE(SUM(monto), 0) FROM pago)                 AS total_recaudado_general;
END //

DELIMITER ;
