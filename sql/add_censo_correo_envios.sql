-- Registro de avisos enviados desde /admin/censo_familiar_correo.
-- La pantalla también crea estas tablas si todavía no existen.

CREATE TABLE IF NOT EXISTS censo_correo_envios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    junta_id INT NOT NULL,
    usuario_id INT NULL,
    tipo VARCHAR(20) NOT NULL,
    asunto VARCHAR(180) NOT NULL,
    aceptados INT UNSIGNED NOT NULL DEFAULT 0,
    fallidos INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY idx_censo_correo_junta (junta_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS censo_correo_destinatarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    envio_id INT UNSIGNED NOT NULL,
    registro_id INT UNSIGNED NULL,
    nombre VARCHAR(180) NOT NULL DEFAULT '',
    rut VARCHAR(12) NOT NULL DEFAULT '',
    email VARCHAR(180) NOT NULL,
    estado VARCHAR(20) NOT NULL,
    error VARCHAR(500) NULL,
    KEY idx_censo_correo_dest_envio (envio_id),
    KEY idx_censo_correo_dest_reg (registro_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
