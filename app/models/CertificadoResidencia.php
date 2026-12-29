<?php
class CertificadoResidencia extends Model {

    public const MONTO_SOCIO = 1000;
    public const MONTO_PUBLICO = 2000;
    public const FOLIO_INICIAL = 129;

    private static $ready = null;

    public function ready(): bool {
        if (self::$ready !== null) {
            return self::$ready;
        }
        try {
            if (!$this->tableExists('certificados_residencia')) {
                $this->db->exec("CREATE TABLE certificados_residencia (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    junta_id INT NOT NULL,
                    origen ENUM('socio','publico') NOT NULL,
                    para ENUM('si_mismo','domicilio','externo') NOT NULL,
                    solicitante_usuario_id INT NULL,
                    beneficiario_nombre VARCHAR(200) NOT NULL,
                    beneficiario_rut VARCHAR(20) NOT NULL,
                    calle_id INT NULL,
                    numero_casa VARCHAR(20) NULL,
                    direccion VARCHAR(255) NOT NULL,
                    motivo VARCHAR(500) NOT NULL,
                    es_tarifa_socio TINYINT(1) NOT NULL DEFAULT 0,
                    monto INT NOT NULL,
                    estado ENUM('pendiente','emitido','rechazado') NOT NULL DEFAULT 'pendiente',
                    fecha_certificado DATE NULL,
                    correlativo INT NULL,
                    metodo_pago ENUM('efectivo','transferencia') NULL,
                    revisado_por INT NULL,
                    emitido_at DATETIME NULL,
                    motivo_rechazo VARCHAR(300) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_cert_junta (junta_id, estado),
                    UNIQUE KEY uk_cert_folio (junta_id, correlativo)
                ) ENGINE=InnoDB");
            }
            if (!$this->columnExists('juntas_vecinos', 'folio_certificado')) {
                $this->db->exec('ALTER TABLE juntas_vecinos ADD COLUMN folio_certificado INT NOT NULL DEFAULT ' . self::FOLIO_INICIAL);
            }
            if (!$this->columnExists('juntas_vecinos', 'certificado_token')) {
                $this->db->exec('ALTER TABLE juntas_vecinos ADD COLUMN certificado_token VARCHAR(64) NULL');
            }
            $this->asegurarCargoPresidente();
            $this->asegurarLog();
        } catch (Throwable $e) {
            self::$ready = false;
            return false;
        }
        self::$ready = $this->tableExists('certificados_residencia')
            && $this->columnExists('juntas_vecinos', 'folio_certificado')
            && $this->columnExists('juntas_vecinos', 'certificado_token');
        return self::$ready;
    }

    public function asegurarToken(int $juntaId): string {
        $this->ready();
        $this->db->query('SELECT certificado_token FROM juntas_vecinos WHERE id = :id LIMIT 1');
        $this->db->bind(':id', $juntaId);
        $row = $this->db->single();
        $token = trim((string)($row->certificado_token ?? ''));
        if ($token !== '') {
            return $token;
        }
        $token = bin2hex(random_bytes(16));
        $this->db->query('UPDATE juntas_vecinos SET certificado_token = :token WHERE id = :id AND (certificado_token IS NULL OR certificado_token = \'\')');
        $this->db->bind(':token', $token);
        $this->db->bind(':id', $juntaId);
        $this->db->execute();
        $this->db->query('SELECT certificado_token FROM juntas_vecinos WHERE id = :id LIMIT 1');
        $this->db->bind(':id', $juntaId);
        $otra = $this->db->single();
        $guardado = trim((string)($otra->certificado_token ?? ''));
        return $guardado !== '' ? $guardado : $token;
    }

    public function juntaPorToken(string $token) {
        if (!$this->ready()) {
            return null;
        }
        $this->db->query('SELECT * FROM juntas_vecinos WHERE certificado_token = :token LIMIT 1');
        $this->db->bind(':token', $token);
        return $this->db->single();
    }

    public function folioActual(int $juntaId): int {
        $this->db->query('SELECT folio_certificado FROM juntas_vecinos WHERE id = :id LIMIT 1');
        $this->db->bind(':id', $juntaId);
        $row = $this->db->single();
        return (int)($row->folio_certificado ?? self::FOLIO_INICIAL);
    }

    public function guardarFolioActual(int $juntaId, int $ultimo): bool {
        if ($ultimo < 0 || $ultimo > 999999) {
            return false;
        }
        $this->db->query('UPDATE juntas_vecinos SET folio_certificado = :folio WHERE id = :id');
        $this->db->bind(':folio', $ultimo);
        $this->db->bind(':id', $juntaId);
        return $this->db->execute();
    }

    public function rutEsSocio(int $juntaId, string $rut): bool {
        require_once APPROOT . '/core/RutChile.php';
        $limpio = RutChile::clean($rut);
        if ($limpio === '') {
            return false;
        }
        $this->db->query("SELECT u.id FROM usuarios u
            INNER JOIN usuario_membresias m ON m.usuario_id = u.id AND m.junta_id = :jid AND m.estado = 1
            WHERE REPLACE(REPLACE(REPLACE(UPPER(u.rut), '.', ''), '-', ''), ' ', '') = :rut
            LIMIT 1");
        $this->db->bind(':jid', $juntaId);
        $this->db->bind(':rut', $limpio);
        return (bool)$this->db->single();
    }

    public function montoPara(bool $esSocio): int {
        return $esSocio ? self::MONTO_SOCIO : self::MONTO_PUBLICO;
    }

    public function crear(array $data): int {
        if (!$this->ready()) {
            return 0;
        }
        $this->db->query('INSERT INTO certificados_residencia
            (junta_id, origen, para, solicitante_usuario_id, beneficiario_nombre, beneficiario_rut,
             calle_id, numero_casa, direccion, motivo, es_tarifa_socio, monto)
            VALUES (:junta, :origen, :para, :solicitante, :nombre, :rut, :calle, :numero, :direccion, :motivo, :tarifa, :monto)');
        $this->db->bind(':junta', (int)$data['junta_id']);
        $this->db->bind(':origen', $data['origen'] === 'publico' ? 'publico' : 'socio');
        $para = (string)($data['para'] ?? 'externo');
        if (!in_array($para, ['si_mismo', 'domicilio', 'externo'], true)) {
            $para = 'externo';
        }
        $this->db->bind(':para', $para);
        $this->db->bind(':solicitante', !empty($data['solicitante_usuario_id']) ? (int)$data['solicitante_usuario_id'] : null);
        $this->db->bind(':nombre', (string)$data['beneficiario_nombre']);
        $this->db->bind(':rut', (string)$data['beneficiario_rut']);
        $this->db->bind(':calle', !empty($data['calle_id']) ? (int)$data['calle_id'] : null);
        $this->db->bind(':numero', ($data['numero_casa'] ?? '') !== '' ? (string)$data['numero_casa'] : null);
        $this->db->bind(':direccion', (string)$data['direccion']);
        $this->db->bind(':motivo', (string)$data['motivo']);
        $this->db->bind(':tarifa', !empty($data['es_tarifa_socio']) ? 1 : 0);
        $this->db->bind(':monto', (int)$data['monto']);
        if (!$this->db->execute()) {
            return 0;
        }
        $id = (int)$this->db->lastInsertId();
        if ($id > 0) {
            $origen = ($data['origen'] ?? '') === 'publico' ? 'Solicitud por enlace' : 'Solicitud del socio';
            $this->registrarLog(
                (int)$data['junta_id'],
                $id,
                !empty($data['solicitante_usuario_id']) ? (int)$data['solicitante_usuario_id'] : null,
                'solicitud',
                $origen . '. ' . (string)$data['beneficiario_nombre'] . ', RUT ' . (string)$data['beneficiario_rut']
                    . '. Dirección: ' . (string)$data['direccion'] . '. Motivo: ' . (string)$data['motivo']
                    . '. Valor: $' . number_format((int)$data['monto'], 0, ',', '.') . '.'
            );
        }
        return $id;
    }

    public function getByIdJunta(int $id, int $juntaId) {
        if (!$this->ready()) {
            return null;
        }
        $this->db->query('SELECT * FROM certificados_residencia WHERE id = :id AND junta_id = :junta LIMIT 1');
        $this->db->bind(':id', $id);
        $this->db->bind(':junta', $juntaId);
        return $this->db->single();
    }

    public function listarJunta(int $juntaId): array {
        if (!$this->ready()) {
            return [];
        }
        $this->db->query("SELECT * FROM certificados_residencia
            WHERE junta_id = :junta
            ORDER BY FIELD(estado, 'pendiente', 'emitido', 'rechazado'), created_at DESC, id DESC");
        $this->db->bind(':junta', $juntaId);
        return $this->db->resultSet() ?: [];
    }

    public function listarDeSocio(int $juntaId, int $usuarioId): array {
        if (!$this->ready()) {
            return [];
        }
        $this->db->query('SELECT * FROM certificados_residencia
            WHERE junta_id = :junta AND solicitante_usuario_id = :uid
            ORDER BY created_at DESC, id DESC');
        $this->db->bind(':junta', $juntaId);
        $this->db->bind(':uid', $usuarioId);
        return $this->db->resultSet() ?: [];
    }

    public function corregir(int $id, int $juntaId, string $nombre, string $rut, string $direccion, string $motivo, bool $esSocio): bool {
        $monto = $this->montoPara($esSocio);
        $this->db->query("UPDATE certificados_residencia
            SET beneficiario_nombre = :nombre, beneficiario_rut = :rut, direccion = :direccion,
                motivo = :motivo, es_tarifa_socio = :tarifa, monto = :monto
            WHERE id = :id AND junta_id = :junta AND estado = 'pendiente'");
        $this->db->bind(':nombre', $nombre);
        $this->db->bind(':rut', $rut);
        $this->db->bind(':direccion', $direccion);
        $this->db->bind(':motivo', $motivo);
        $this->db->bind(':tarifa', $esSocio ? 1 : 0);
        $this->db->bind(':monto', $monto);
        $this->db->bind(':id', $id);
        $this->db->bind(':junta', $juntaId);
        return $this->db->execute();
    }

    /** Corrige los datos impresos de un certificado ya emitido. El folio no cambia. */
    public function corregirEmitido(int $id, int $juntaId, string $nombre, string $rut, string $direccion, string $motivo, string $fecha): bool {
        $this->db->query("UPDATE certificados_residencia
            SET beneficiario_nombre = :nombre, beneficiario_rut = :rut, direccion = :direccion,
                motivo = :motivo, fecha_certificado = :fecha
            WHERE id = :id AND junta_id = :junta AND estado = 'emitido'");
        $this->db->bind(':nombre', $nombre);
        $this->db->bind(':rut', $rut);
        $this->db->bind(':direccion', $direccion);
        $this->db->bind(':motivo', $motivo);
        $this->db->bind(':fecha', $fecha);
        $this->db->bind(':id', $id);
        $this->db->bind(':junta', $juntaId);
        return $this->db->execute();
    }

    public function rechazar(int $id, int $juntaId, int $revisorId, string $nota): bool {
        $this->db->query("UPDATE certificados_residencia
            SET estado = 'rechazado', motivo_rechazo = :nota, revisado_por = :revisor
            WHERE id = :id AND junta_id = :junta AND estado = 'pendiente'");
        $this->db->bind(':nota', $nota !== '' ? $nota : null);
        $this->db->bind(':revisor', $revisorId);
        $this->db->bind(':id', $id);
        $this->db->bind(':junta', $juntaId);
        $ok = $this->db->execute();
        if ($ok) {
            $actual = $this->getByIdJunta($id, $juntaId);
            if ($actual && ($actual->estado ?? '') === 'rechazado') {
                $this->registrarLog(
                    $juntaId,
                    $id,
                    $revisorId,
                    'rechazo',
                    $nota !== '' ? 'Solicitud rechazada. Nota: ' . $nota : 'Solicitud rechazada.'
                );
            }
        }
        return $ok;
    }

    /** Asigna el folio siguiente y marca el certificado como emitido. */
    public function emitir(int $id, int $juntaId, int $revisorId, string $fecha, string $metodo): int {
        $this->db->beginTransaction();
        try {
            $this->db->query("SELECT id FROM certificados_residencia WHERE id = :id AND junta_id = :junta AND estado = 'pendiente' LIMIT 1");
            $this->db->bind(':id', $id);
            $this->db->bind(':junta', $juntaId);
            if (!$this->db->single()) {
                $this->db->rollBack();
                return 0;
            }
            $this->db->query('UPDATE juntas_vecinos SET folio_certificado = folio_certificado + 1 WHERE id = :id');
            $this->db->bind(':id', $juntaId);
            if (!$this->db->execute()) {
                $this->db->rollBack();
                return 0;
            }
            $folio = $this->folioActual($juntaId);
            $this->db->query("UPDATE certificados_residencia
                SET estado = 'emitido', fecha_certificado = :fecha, correlativo = :folio,
                    metodo_pago = :metodo, revisado_por = :revisor, emitido_at = NOW()
                WHERE id = :id AND junta_id = :junta AND estado = 'pendiente'");
            $this->db->bind(':fecha', $fecha);
            $this->db->bind(':folio', $folio);
            $this->db->bind(':metodo', $metodo);
            $this->db->bind(':revisor', $revisorId);
            $this->db->bind(':id', $id);
            $this->db->bind(':junta', $juntaId);
            if (!$this->db->execute()) {
                $this->db->rollBack();
                return 0;
            }
            $this->db->commit();
            $this->registrarLog(
                $juntaId,
                $id,
                $revisorId,
                'emision',
                'Emitido con folio ' . $folio . '. Fecha del certificado: ' . date('d/m/Y', strtotime($fecha))
                    . '. Pago: ' . ($metodo === 'transferencia' ? 'transferencia' : 'efectivo') . '.'
            );
            return $folio;
        } catch (Throwable $e) {
            $this->db->rollBack();
            return 0;
        }
    }

    public function presidente(int $juntaId): string {
        $this->db->query("SELECT u.nombre, u.apellido_paterno, u.apellido_materno
            FROM usuario_membresias m
            INNER JOIN usuarios u ON u.id = m.usuario_id
            WHERE m.junta_id = :jid AND m.estado = 1
              AND UPPER(REPLACE(REPLACE(REPLACE(IFNULL(m.cargo, ''), ' ', ''), '/', ''), '.', '')) IN ('PRESIDENTE', 'PRESIDENTA', 'PRESIDENTEA')
            ORDER BY m.id ASC
            LIMIT 1");
        $this->db->bind(':jid', $juntaId);
        $row = $this->db->single();
        $nombre = $row ? self::nombreCompleto($row) : '';
        if ($nombre !== '') {
            return $nombre;
        }
        return $this->esJuntaValle($juntaId) ? 'Sebastián González Rocuant' : '';
    }

    /** La firma digitalizada de la JJ.VV. 136 lleva este nombre. Si el cargo aún no está en la ficha, el certificado igual lo muestra. */
    private function esJuntaValle(int $juntaId): bool {
        $this->db->query('SELECT nombre, personalidad_juridica_num FROM juntas_vecinos WHERE id = :id LIMIT 1');
        $this->db->bind(':id', $juntaId);
        $junta = $this->db->single();
        if (!$junta) {
            return false;
        }
        $pj = strtolower(str_replace([' ', '.'], '', (string)($junta->personalidad_juridica_num ?? '')));
        $org = mb_strtolower((string)($junta->nombre ?? ''), 'UTF-8');
        return str_contains($pj, '03-906-214')
            || str_contains($org, 'peñaflor')
            || str_contains($org, 'penaflor');
    }

    private function asegurarCargoPresidente(): void {
        if (!$this->tableExists('usuario_membresias') || !$this->columnExists('usuario_membresias', 'cargo')) {
            return;
        }
        try {
            $this->db->query("SHOW COLUMNS FROM usuario_membresias LIKE 'cargo'");
            $col = $this->db->single();
            $tipo = strtoupper((string)($col->Type ?? ''));
            if ($tipo !== '' && str_contains($tipo, 'PRESIDENTE')) {
                return;
            }
            $this->db->exec("ALTER TABLE usuario_membresias MODIFY cargo ENUM('PRESIDENTE','PRESIDENTA','SECRETARIO','SECRETARIA','TESORERO','TESORERA','DIRECTOR','DIRECTORA') NULL");
        } catch (Throwable $e) {
        }
    }

    private function asegurarLog(): void {
        $this->db->exec("CREATE TABLE IF NOT EXISTS certificados_residencia_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            junta_id INT NOT NULL,
            certificado_id INT NOT NULL,
            usuario_id INT NULL,
            accion VARCHAR(40) NOT NULL,
            detalle TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cert_log (certificado_id, id),
            KEY idx_cert_log_junta (junta_id, created_at)
        ) ENGINE=InnoDB");
    }

    public function registrarLog(int $juntaId, int $certificadoId, ?int $usuarioId, string $accion, string $detalle, ?string $cuando = null): void {
        try {
            $this->asegurarLog();
            if ($cuando !== null && $cuando !== '') {
                $this->db->query('INSERT INTO certificados_residencia_log
                    (junta_id, certificado_id, usuario_id, accion, detalle, created_at)
                    VALUES (:junta, :cert, :usuario, :accion, :detalle, :cuando)');
                $this->db->bind(':cuando', $cuando);
            } else {
                $this->db->query('INSERT INTO certificados_residencia_log
                    (junta_id, certificado_id, usuario_id, accion, detalle)
                    VALUES (:junta, :cert, :usuario, :accion, :detalle)');
            }
            $this->db->bind(':junta', $juntaId);
            $this->db->bind(':cert', $certificadoId);
            $this->db->bind(':usuario', $usuarioId && $usuarioId > 0 ? $usuarioId : null);
            $this->db->bind(':accion', mb_substr($accion, 0, 40));
            $this->db->bind(':detalle', $detalle);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('No se pudo registrar el historial del certificado: ' . $e->getMessage());
        }
    }

    /** Completa el historial de certificados anteriores a este registro, con las fechas que ya estaban guardadas. */
    public function asegurarHistorialInicial(object $cert): void {
        $juntaId = (int)$cert->junta_id;
        $id = (int)$cert->id;
        try {
            $this->asegurarLog();
            $this->db->query('SELECT id FROM certificados_residencia_log WHERE certificado_id = :id AND junta_id = :junta LIMIT 1');
            $this->db->bind(':id', $id);
            $this->db->bind(':junta', $juntaId);
            if ($this->db->single()) {
                return;
            }
        } catch (Throwable $e) {
            return;
        }
        $origen = (($cert->origen ?? '') === 'publico') ? 'Solicitud por enlace' : 'Solicitud del socio';
        $this->registrarLog(
            $juntaId,
            $id,
            !empty($cert->solicitante_usuario_id) ? (int)$cert->solicitante_usuario_id : null,
            'solicitud',
            $origen . '. ' . (string)$cert->beneficiario_nombre . ', RUT ' . (string)$cert->beneficiario_rut
                . '. Dirección: ' . (string)$cert->direccion . '. Motivo: ' . (string)$cert->motivo
                . '. Valor: $' . number_format((int)$cert->monto, 0, ',', '.') . '.',
            (string)($cert->created_at ?? '')
        );
        if (($cert->estado ?? '') === 'emitido' && !empty($cert->emitido_at)) {
            $fechaCert = !empty($cert->fecha_certificado) ? date('d/m/Y', strtotime((string)$cert->fecha_certificado)) : '';
            $this->registrarLog(
                $juntaId,
                $id,
                !empty($cert->revisado_por) ? (int)$cert->revisado_por : null,
                'emision',
                'Emitido con folio ' . (int)$cert->correlativo
                    . ($fechaCert !== '' ? '. Fecha del certificado: ' . $fechaCert : '')
                    . '. Pago: ' . ((($cert->metodo_pago ?? '') === 'transferencia') ? 'transferencia' : 'efectivo') . '.',
                (string)$cert->emitido_at
            );
        } elseif (($cert->estado ?? '') === 'rechazado') {
            $nota = trim((string)($cert->motivo_rechazo ?? ''));
            $this->registrarLog(
                $juntaId,
                $id,
                !empty($cert->revisado_por) ? (int)$cert->revisado_por : null,
                'rechazo',
                'Solicitud rechazada. La hora exacta del rechazo no quedó guardada antes de este historial.'
                    . ($nota !== '' ? ' Nota: ' . $nota : '')
            );
        }
    }

    public function listarLog(int $certificadoId, int $juntaId): array {
        try {
            $this->asegurarLog();
            $this->db->query('SELECT l.*, u.nombre, u.apellido_paterno, u.apellido_materno
                FROM certificados_residencia_log l
                LEFT JOIN usuarios u ON u.id = l.usuario_id
                WHERE l.certificado_id = :id AND l.junta_id = :junta
                ORDER BY l.created_at ASC, l.id ASC');
            $this->db->bind(':id', $certificadoId);
            $this->db->bind(':junta', $juntaId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @param array<string, string> $despues */
    public function textoCambios(object $antes, array $despues): string {
        $campos = [
            'beneficiario_nombre' => 'Nombre',
            'beneficiario_rut' => 'RUT',
            'direccion' => 'Dirección',
            'motivo' => 'Motivo',
            'fecha_certificado' => 'Fecha',
            'monto' => 'Valor',
        ];
        $lineas = [];
        foreach ($campos as $campo => $etiqueta) {
            if (!array_key_exists($campo, $despues)) {
                continue;
            }
            $viejo = trim((string)($antes->$campo ?? ''));
            $nuevo = trim((string)$despues[$campo]);
            if ($campo === 'fecha_certificado') {
                $viejo = substr($viejo, 0, 10);
            }
            if ($campo === 'monto') {
                $viejo = '$' . number_format((int)$viejo, 0, ',', '.');
                $nuevo = '$' . number_format((int)$nuevo, 0, ',', '.');
            }
            if ($viejo !== $nuevo) {
                $lineas[] = $etiqueta . ': «' . ($viejo !== '' ? $viejo : 'sin dato') . '» → «' . $nuevo . '»';
            }
        }
        return implode("\n", $lineas);
    }

    public static function nombreCompleto(object $usuario): string {
        $partes = [
            trim((string)($usuario->nombre ?? '')),
            trim((string)($usuario->apellido_paterno ?? '')),
            trim((string)($usuario->apellido_materno ?? '')),
        ];
        return trim(implode(' ', array_filter($partes, static fn($p) => $p !== '')));
    }

    public static function armarDireccion(string $calle, string $numero): string {
        $calle = trim($calle);
        $numero = trim($numero);
        if ($calle === '') {
            return $numero;
        }
        if ($numero === '') {
            return $calle;
        }
        return $calle . ' N° ' . $numero;
    }

    public static function fechaLarga(string $fecha): array {
        $ts = strtotime($fecha);
        if ($ts === false) {
            $ts = time();
        }
        $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return [
            'dia' => date('j', $ts),
            'mes' => $meses[(int)date('n', $ts)] ?? '',
            'anio' => date('Y', $ts),
        ];
    }

    private function columnExists(string $table, string $column): bool {
        if (!preg_match('/^[a-z_]+$/', $table) || !preg_match('/^[a-z_]+$/', $column)) {
            return false;
        }
        try {
            $this->db->query("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function tableExists(string $table): bool {
        if (!preg_match('/^[a-z_]+$/', $table)) {
            return false;
        }
        try {
            $this->db->query("SHOW TABLES LIKE '{$table}'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }
}
