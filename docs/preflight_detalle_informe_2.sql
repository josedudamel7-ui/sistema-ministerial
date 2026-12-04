-- Ejecuta primero esta consulta para confirmar que no hay duplicados.
SELECT id_registro, id_indicador_2, COUNT(*) AS cantidad
FROM detalle_informe_2
GROUP BY id_registro, id_indicador_2
HAVING COUNT(*) > 1;

-- Solo si la consulta anterior no devuelve filas, ejecuta por separado:
-- ALTER TABLE detalle_informe_2
-- ADD UNIQUE KEY uq_detalle_i2_registro_indicador (id_registro, id_indicador_2);
