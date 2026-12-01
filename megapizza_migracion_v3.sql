-- ============================================================
-- MIGRACIÓN v3 — Recuperación de contraseña
-- Ejecutar en phpMyAdmin (pestaña SQL o Importar) sobre la base ya creada.
-- Es seguro repetirla: usa IF NOT EXISTS y no borra datos.
-- ============================================================
USE megapizza;

CREATE TABLE IF NOT EXISTS recuperaciones_clave (
    id_recuperacion INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario      INT NOT NULL,
    codigo_hash     VARCHAR(255) NOT NULL,            -- el código de 6 dígitos NUNCA se guarda en claro
    expira          DATETIME NOT NULL,                -- vence a los 10 minutos
    intentos        TINYINT NOT NULL DEFAULT 0,       -- máximo 5 intentos por código
    usado           TINYINT(1) NOT NULL DEFAULT 0,
    fecha           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rec_usuario (id_usuario, fecha),
    CONSTRAINT fk_rec_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios(id_usuario) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Migración v3 aplicada: tabla recuperaciones_clave lista.' AS info;
