-- Lo que el script del Takeout sube a una Importación pendiente, por Código, hasta que se aplica o se descarta.
-- `medios` es el conjunto en orden, cada uno {tipo, hash, archivo, nuevo}: `nuevo` si sus archivos están en el
-- área temporal, o si no, `archivo` es el que ya tenía la Creación. `anteriores` son los archivos que tenía la
-- Creación al cerrar, para borrar los que dejan de usarse al aplicar.
CREATE TABLE takeout_subidas (
    importacion_id INT UNSIGNED NOT NULL,
    codigo VARCHAR(32) NOT NULL,
    medios JSON NOT NULL,
    anteriores JSON NULL,
    PRIMARY KEY (importacion_id, codigo),
    FOREIGN KEY (importacion_id) REFERENCES importaciones (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
