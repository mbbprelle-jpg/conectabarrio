<?php
class CensoFamiliar extends Model {

    /** Preferencia de ID de campaña (JV N° 136 Valle de Peñaflor). */
    public const CAMPAIGN_JUNTA_ID_PREF = 6;

    public function hasTables(): bool {
        try {
            $this->db->query("SHOW TABLES LIKE 'censo_registros'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * Junta de la campaña pública de Navidad.
     * Prefiere ID 6 si existe; si no, busca por nombre (136 / Valle / Peñaflor).
     */
    public function resolveCampaignJuntaId(): int {
        try {
            $this->db->query("SELECT id, nombre FROM juntas_vecinos WHERE id = :id LIMIT 1");
            $this->db->bind(':id', self::CAMPAIGN_JUNTA_ID_PREF);
            $byId = $this->db->single();
            if ($byId) {
                $n = mb_strtoupper((string)($byId->nombre ?? ''), 'UTF-8');
                if (strpos($n, '136') !== false || strpos($n, 'VALLE') !== false || strpos($n, 'PE') !== false) {
                    return (int)$byId->id;
                }
            }

            $this->db->query("SELECT id FROM juntas_vecinos
                WHERE UPPER(nombre) LIKE '%136%'
                  AND (UPPER(nombre) LIKE '%VALLE%' OR UPPER(nombre) LIKE '%PE_AFLOR%' OR UPPER(nombre) LIKE '%PENAFLOR%')
                ORDER BY id ASC LIMIT 1");
            $byName = $this->db->single();
            if ($byName) {
                return (int)$byName->id;
            }
            if ($byId) {
                return (int)$byId->id;
            }
        } catch (Throwable $e) {
            // fallback
        }
        return self::CAMPAIGN_JUNTA_ID_PREF;
    }

    public function getOrCreateLink(int $juntaId, int $createdBy = 0): ?object {
        $this->db->query("SELECT * FROM censo_links WHERE junta_id = :junta_id AND activo = 1 ORDER BY id DESC LIMIT 1");
        $this->db->bind(':junta_id', $juntaId);
        $link = $this->db->single();
        if ($link) {
            return $link;
        }
        $token = bin2hex(random_bytes(24));
        $this->db->query("INSERT INTO censo_links (junta_id, token, activo, titulo, created_by)
            VALUES (:junta_id, :token, 1, 'Registro para juguetes de Navidad 2026', :created_by)");
        $this->db->bind(':junta_id', $juntaId);
        $this->db->bind(':token', $token);
        $this->db->bind(':created_by', $createdBy > 0 ? $createdBy : null);
        if (!$this->db->execute()) {
            return null;
        }
        $this->db->query("SELECT * FROM censo_links WHERE token = :token LIMIT 1");
        $this->db->bind(':token', $token);
        return $this->db->single();
    }

    public function getValidLinkByToken(string $token): ?object {
        $token = trim($token);
        if ($token === '') {
            return null;
        }
        $this->db->query("SELECT l.*, j.nombre AS junta_nombre, j.comuna AS junta_comuna, j.tipo AS junta_tipo
            FROM censo_links l
            INNER JOIN juntas_vecinos j ON j.id = l.junta_id
            WHERE l.token = :token AND l.activo = 1
            LIMIT 1");
        $this->db->bind(':token', $token);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function rutNinoYaRegistrado(int $juntaId, string $rut, string $tipo = 'hijo'): bool {
        $this->db->query("SELECT p.id
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE r.junta_id = :junta_id AND p.rut = :rut AND p.tipo = :tipo
            LIMIT 1");
        $this->db->bind(':junta_id', $juntaId);
        $this->db->bind(':rut', $rut);
        $this->db->bind(':tipo', $tipo);
        return (bool)$this->db->single();
    }

    /**
     * @param array $adulto
     * @param array $personas list of ['tipo','rut','nombre_completo','sexo','edad','fecha_nacimiento','fecha_parto','usa_datos_adulto']
     */
    public function createRegistro(array $adulto, array $personas): array {
        $this->db->query("INSERT INTO censo_registros
            (junta_id, link_id, rut, nombre, calle_id, direccion_texto, telefono,
             registra_hijos, registra_discapacidad, registra_embarazo)
            VALUES
            (:junta_id, :link_id, :rut, :nombre, :calle_id, :direccion_texto, :telefono,
             :registra_hijos, :registra_discapacidad, :registra_embarazo)");
        $this->db->bind(':junta_id', (int)$adulto['junta_id']);
        $this->db->bind(':link_id', $adulto['link_id'] ?? null);
        $this->db->bind(':rut', $adulto['rut']);
        $this->db->bind(':nombre', $adulto['nombre']);
        $this->db->bind(':calle_id', $adulto['calle_id'] ?? null);
        $this->db->bind(':direccion_texto', $adulto['direccion_texto'] ?? null);
        $this->db->bind(':telefono', $adulto['telefono']);
        $this->db->bind(':registra_hijos', !empty($adulto['registra_hijos']) ? 1 : 0);
        $this->db->bind(':registra_discapacidad', !empty($adulto['registra_discapacidad']) ? 1 : 0);
        $this->db->bind(':registra_embarazo', !empty($adulto['registra_embarazo']) ? 1 : 0);
        if (!$this->db->execute()) {
            return ['ok' => false, 'error' => 'No se pudo guardar el registro del adulto.'];
        }

        $registroId = (int)$this->db->lastInsertId();
        if ($registroId <= 0) {
            return ['ok' => false, 'error' => 'No se obtuvo el ID del registro.'];
        }

        foreach ($personas as $p) {
            $this->db->query("INSERT INTO censo_personas
                (registro_id, tipo, rut, nombre_completo, sexo, edad, fecha_nacimiento, fecha_parto, usa_datos_adulto)
                VALUES
                (:registro_id, :tipo, :rut, :nombre_completo, :sexo, :edad, :fecha_nacimiento, :fecha_parto, :usa_datos_adulto)");
            $this->db->bind(':registro_id', $registroId);
            $this->db->bind(':tipo', $p['tipo']);
            $this->db->bind(':rut', $p['rut']);
            $this->db->bind(':nombre_completo', $p['nombre_completo']);
            $this->db->bind(':sexo', $p['sexo']);
            $this->db->bind(':edad', $p['edad'] ?? null);
            $this->db->bind(':fecha_nacimiento', $p['fecha_nacimiento'] ?? null);
            $this->db->bind(':fecha_parto', $p['fecha_parto'] ?? null);
            $this->db->bind(':usa_datos_adulto', !empty($p['usa_datos_adulto']) ? 1 : 0);
            if (!$this->db->execute()) {
                return ['ok' => false, 'error' => 'Error al guardar una persona asociada (RUT ' . ($p['rut'] ?? '') . ').'];
            }
        }

        return ['ok' => true, 'id' => $registroId];
    }

    /**
     * Adultos del censo con el correo de la ficha que tenga el mismo RUT.
     * El formulario público no pidió correo.
     *
     * @return object[]
     */
    public function listDestinatariosCorreo(int $juntaId): array {
        $this->db->query("SELECT r.id, r.nombre, r.rut, r.telefono,
            (
                SELECT u.email
                FROM usuarios u
                WHERE REPLACE(REPLACE(UPPER(u.rut), '.', ''), ' ', '') = REPLACE(REPLACE(UPPER(r.rut), '.', ''), ' ', '')
                  AND u.email IS NOT NULL
                  AND u.email <> ''
                  AND u.email NOT LIKE '%@prevalidar.conectabarrio%'
                ORDER BY u.id ASC
                LIMIT 1
            ) AS email
            FROM censo_registros r
            WHERE r.junta_id = :junta_id
            ORDER BY r.nombre ASC, r.id ASC");
        $this->db->bind(':junta_id', $juntaId);
        return $this->db->resultSet();
    }

    public function ensureCorreoLog(): void {
        $this->db->exec("CREATE TABLE IF NOT EXISTS censo_correo_envios (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            junta_id INT NOT NULL,
            usuario_id INT NULL,
            tipo VARCHAR(20) NOT NULL,
            asunto VARCHAR(180) NOT NULL,
            aceptados INT UNSIGNED NOT NULL DEFAULT 0,
            fallidos INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY idx_censo_correo_junta (junta_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("CREATE TABLE IF NOT EXISTS censo_correo_destinatarios (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * @param array<int, array{registro_id?: int|null, nombre?: string, rut?: string, email: string, estado: string, error?: string}> $destinatarios
     */
    public function registrarEnvioCorreo(int $juntaId, int $usuarioId, string $tipo, string $asunto, array $destinatarios): int {
        $this->ensureCorreoLog();
        $aceptados = 0;
        $fallidos = 0;
        foreach ($destinatarios as $d) {
            if (($d['estado'] ?? '') === 'aceptado') {
                $aceptados++;
            } else {
                $fallidos++;
            }
        }
        $this->db->query("INSERT INTO censo_correo_envios
            (junta_id, usuario_id, tipo, asunto, aceptados, fallidos, created_at)
            VALUES (:junta_id, :usuario_id, :tipo, :asunto, :aceptados, :fallidos, :created_at)");
        $this->db->bind(':junta_id', $juntaId);
        $this->db->bind(':usuario_id', $usuarioId > 0 ? $usuarioId : null);
        $this->db->bind(':tipo', $tipo === 'prueba' ? 'prueba' : 'inscritos');
        $this->db->bind(':asunto', mb_substr($asunto, 0, 180));
        $this->db->bind(':aceptados', $aceptados);
        $this->db->bind(':fallidos', $fallidos);
        $this->db->bind(':created_at', date('Y-m-d H:i:s'));
        if (!$this->db->execute()) {
            return 0;
        }
        $envioId = (int)$this->db->lastInsertId();
        if ($envioId <= 0) {
            return 0;
        }
        foreach ($destinatarios as $d) {
            $this->db->query("INSERT INTO censo_correo_destinatarios
                (envio_id, registro_id, nombre, rut, email, estado, error)
                VALUES (:envio_id, :registro_id, :nombre, :rut, :email, :estado, :error)");
            $this->db->bind(':envio_id', $envioId);
            $reg = (int)($d['registro_id'] ?? 0);
            $this->db->bind(':registro_id', $reg > 0 ? $reg : null);
            $this->db->bind(':nombre', mb_substr((string)($d['nombre'] ?? ''), 0, 180));
            $this->db->bind(':rut', mb_substr((string)($d['rut'] ?? ''), 0, 12));
            $this->db->bind(':email', mb_substr((string)($d['email'] ?? ''), 0, 180));
            $this->db->bind(':estado', ($d['estado'] ?? '') === 'aceptado' ? 'aceptado' : 'error');
            $err = trim((string)($d['error'] ?? ''));
            $this->db->bind(':error', $err !== '' ? mb_substr($err, 0, 500) : null);
            $this->db->execute();
        }
        return $envioId;
    }

    public function listEnviosCorreo(int $juntaId): array {
        $this->ensureCorreoLog();
        $this->db->query("SELECT * FROM censo_correo_envios
            WHERE junta_id = :junta_id
            ORDER BY id DESC
            LIMIT 30");
        $this->db->bind(':junta_id', $juntaId);
        return $this->db->resultSet();
    }

    public function getEnvioCorreo(int $juntaId, int $envioId): ?object {
        $this->ensureCorreoLog();
        $this->db->query("SELECT * FROM censo_correo_envios WHERE id = :id AND junta_id = :junta_id LIMIT 1");
        $this->db->bind(':id', $envioId);
        $this->db->bind(':junta_id', $juntaId);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function listDestinatariosEnvio(int $envioId): array {
        $this->ensureCorreoLog();
        $this->db->query("SELECT * FROM censo_correo_destinatarios
            WHERE envio_id = :id
            ORDER BY estado ASC, nombre ASC, id ASC");
        $this->db->bind(':id', $envioId);
        return $this->db->resultSet();
    }

    /**
     * Último envío a inscritos por registro (no incluye las pruebas).
     * @return array<int, object>
     */
    public function ultimoEnvioPorRegistro(int $juntaId): array {
        $this->ensureCorreoLog();
        $this->db->query("SELECT d.registro_id, d.estado, d.email, d.error, e.created_at, e.id AS envio_id
            FROM censo_correo_destinatarios d
            INNER JOIN censo_correo_envios e ON e.id = d.envio_id
            INNER JOIN (
                SELECT d2.registro_id, MAX(d2.id) AS max_id
                FROM censo_correo_destinatarios d2
                INNER JOIN censo_correo_envios e2 ON e2.id = d2.envio_id
                WHERE e2.junta_id = :junta_id
                  AND e2.tipo = 'inscritos'
                  AND d2.registro_id IS NOT NULL
                GROUP BY d2.registro_id
            ) ult ON ult.max_id = d.id");
        $this->db->bind(':junta_id', $juntaId);
        $map = [];
        foreach ($this->db->resultSet() as $row) {
            $map[(int)$row->registro_id] = $row;
        }
        return $map;
    }

    public function listByJunta(int $juntaId): array {
        $this->db->query("SELECT r.*, c.nombre AS calle_nombre
            FROM censo_registros r
            LEFT JOIN calles c ON c.id = r.calle_id
            WHERE r.junta_id = :junta_id
            ORDER BY r.created_at DESC, r.id DESC");
        $this->db->bind(':junta_id', $juntaId);
        return $this->db->resultSet();
    }

    public function getPersonasByRegistro(int $registroId): array {
        $this->db->query("SELECT * FROM censo_personas WHERE registro_id = :id ORDER BY tipo ASC, id ASC");
        $this->db->bind(':id', $registroId);
        return $this->db->resultSet();
    }

    /**
     * Personas asociadas para exportación, con datos del adulto (vínculo por id_registro).
     * @return object[]
     */
    public function listPersonasExportByJunta(int $juntaId, ?int $registroId = null): array {
        $sql = "SELECT p.id AS id_persona,
                p.registro_id AS id_registro,
                r.rut AS adulto_rut,
                r.nombre AS adulto_nombre,
                p.tipo,
                p.rut AS persona_rut,
                p.nombre_completo,
                p.sexo,
                p.edad,
                p.fecha_nacimiento,
                p.fecha_parto,
                p.usa_datos_adulto,
                p.created_at
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE r.junta_id = :junta_id";
        if ($registroId !== null && $registroId > 0) {
            $sql .= " AND r.id = :registro_id";
        }
        $sql .= " ORDER BY p.registro_id ASC, p.tipo ASC, p.id ASC";
        $this->db->query($sql);
        $this->db->bind(':junta_id', $juntaId);
        if ($registroId !== null && $registroId > 0) {
            $this->db->bind(':registro_id', $registroId);
        }
        return $this->db->resultSet();
    }

    /** @return object[] */
    public function listRegistrosExportByJunta(int $juntaId, ?int $registroId = null): array {
        $sql = "SELECT r.*, c.nombre AS calle_nombre
            FROM censo_registros r
            LEFT JOIN calles c ON c.id = r.calle_id
            WHERE r.junta_id = :junta_id";
        if ($registroId !== null && $registroId > 0) {
            $sql .= " AND r.id = :registro_id";
        }
        $sql .= " ORDER BY r.id ASC";
        $this->db->query($sql);
        $this->db->bind(':junta_id', $juntaId);
        if ($registroId !== null && $registroId > 0) {
            $this->db->bind(':registro_id', $registroId);
        }
        return $this->db->resultSet();
    }

    public function getRegistroDetalle(int $registroId, int $juntaId): ?object {
        $this->db->query("SELECT r.*, c.nombre AS calle_nombre
            FROM censo_registros r
            LEFT JOIN calles c ON c.id = r.calle_id
            WHERE r.id = :id AND r.junta_id = :junta_id
            LIMIT 1");
        $this->db->bind(':id', $registroId);
        $this->db->bind(':junta_id', $juntaId);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function getResumenJunta(int $juntaId): array {
        $this->db->query("SELECT
            COUNT(*) AS total_registros,
            SUM(registra_hijos) AS con_hijos,
            SUM(registra_discapacidad) AS con_discapacidad,
            SUM(registra_embarazo) AS con_embarazo
            FROM censo_registros WHERE junta_id = :junta_id");
        $this->db->bind(':junta_id', $juntaId);
        $row = $this->db->single();

        $this->db->query("SELECT p.tipo, COUNT(*) AS total
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE r.junta_id = :junta_id
            GROUP BY p.tipo");
        $this->db->bind(':junta_id', $juntaId);
        $byTipo = ['hijo' => 0, 'discapacidad' => 0, 'embarazo' => 0];
        foreach ($this->db->resultSet() as $t) {
            $byTipo[$t->tipo] = (int)$t->total;
        }

        return [
            'total_registros' => (int)($row->total_registros ?? 0),
            'con_hijos' => (int)($row->con_hijos ?? 0),
            'con_discapacidad' => (int)($row->con_discapacidad ?? 0),
            'con_embarazo' => (int)($row->con_embarazo ?? 0),
            'total_hijos' => $byTipo['hijo'],
            'total_discapacidad' => $byTipo['discapacidad'],
            'total_embarazo' => $byTipo['embarazo'],
        ];
    }

    public function hasFechaNacimientoColumn(): bool {
        try {
            $this->db->query("SHOW COLUMNS FROM censo_personas LIKE 'fecha_nacimiento'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function contarSinFechaNacimiento(int $juntaId): int {
        $this->db->query("SELECT COUNT(*) AS total
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE r.junta_id = :junta_id
              AND p.tipo IN ('hijo', 'discapacidad')
              AND p.fecha_nacimiento IS NULL");
        $this->db->bind(':junta_id', $juntaId);
        $row = $this->db->single();
        return (int)($row->total ?? 0);
    }

    /**
     * Hijos y personas con discapacidad, para completar la fecha de nacimiento.
     * @return object[]
     */
    public function listPersonasParaFechaNacimiento(int $juntaId, bool $soloPendientes = false): array {
        $sql = "SELECT p.id, p.registro_id, p.tipo, p.rut, p.nombre_completo, p.sexo, p.edad, p.fecha_nacimiento,
                r.nombre AS adulto_nombre, r.rut AS adulto_rut
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE r.junta_id = :junta_id
              AND p.tipo IN ('hijo', 'discapacidad')";
        if ($soloPendientes) {
            $sql .= " AND p.fecha_nacimiento IS NULL";
        }
        $sql .= " ORDER BY (p.fecha_nacimiento IS NULL) DESC, r.nombre ASC, p.nombre_completo ASC, p.id ASC";
        $this->db->query($sql);
        $this->db->bind(':junta_id', $juntaId);
        return $this->db->resultSet();
    }

    public function getPersonaDeJunta(int $personaId, int $juntaId): ?object {
        $this->db->query("SELECT p.*
            FROM censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            WHERE p.id = :id AND r.junta_id = :junta_id
            LIMIT 1");
        $this->db->bind(':id', $personaId);
        $this->db->bind(':junta_id', $juntaId);
        $row = $this->db->single();
        return $row ?: null;
    }

    public function actualizarFechaNacimiento(int $personaId, int $juntaId, string $fecha, int $edad): bool {
        $this->db->query("UPDATE censo_personas p
            INNER JOIN censo_registros r ON r.id = p.registro_id
            SET p.fecha_nacimiento = :fecha, p.edad = :edad
            WHERE p.id = :id AND r.junta_id = :junta_id
              AND p.tipo IN ('hijo', 'discapacidad')");
        $this->db->bind(':fecha', $fecha);
        $this->db->bind(':edad', $edad);
        $this->db->bind(':id', $personaId);
        $this->db->bind(':junta_id', $juntaId);
        return (bool)$this->db->execute();
    }

    /**
     * Años cumplidos al día de hoy.
     *
     * @return array{ok:bool, error?:string, edad?:int, fecha?:string}
     */
    public function validarFechaNacimiento(string $fecha, int $maxEdad): array {
        $fecha = trim($fecha);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return ['ok' => false, 'error' => 'indique la fecha de nacimiento.'];
        }
        $dt = DateTime::createFromFormat('!Y-m-d', $fecha);
        $errores = DateTime::getLastErrors();
        $invalida = !$dt || $dt->format('Y-m-d') !== $fecha
            || (is_array($errores) && (($errores['warning_count'] ?? 0) > 0 || ($errores['error_count'] ?? 0) > 0));
        if ($invalida) {
            return ['ok' => false, 'error' => 'la fecha de nacimiento no es válida.'];
        }
        $hoy = new DateTime('today');
        if ($dt > $hoy) {
            return ['ok' => false, 'error' => 'la fecha de nacimiento no puede ser futura.'];
        }
        $edad = (int)$dt->diff($hoy)->y;
        if ($edad > $maxEdad) {
            return ['ok' => false, 'error' => "con esa fecha la edad es de $edad años. Debe ser entre 0 y $maxEdad."];
        }
        return ['ok' => true, 'edad' => $edad, 'fecha' => $dt->format('Y-m-d')];
    }
}
