-- Historial de certificados de residencia. La aplicación también crea esta tabla al abrir el módulo.

CREATE TABLE IF NOT EXISTS certificados_residencia_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    junta_id INT NOT NULL,
    certificado_id INT NOT NULL,
    usuario_id INT NULL,
    accion VARCHAR(40) NOT NULL,
    detalle TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_cert_log (certificado_id, id),
    KEY idx_cert_log_junta (junta_id, created_at)
) ENGINE=InnoDB;
