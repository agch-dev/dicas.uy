-- Si alguna foto de la Creación está hecha con IA (por ejemplo, una persona luciéndola): su detalle lo avisa
ALTER TABLE creaciones
    ADD COLUMN fotos_con_ia BOOLEAN NOT NULL DEFAULT FALSE AFTER destacada;
