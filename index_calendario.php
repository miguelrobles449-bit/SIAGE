<?php
session_start();
require_once 'config.inc.php';

/**
 * Bitácora/Reportes — asegura tablas y columnas mínimas institucionales.
 * No falla el sistema: si no se puede alterar/crear, se continúa sin bloquear.
 */
function br_ensure_schema(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS bitacoras (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              alumno_id BIGINT UNSIGNED NULL,
              codigo_alumno_app VARCHAR(32) NOT NULL,
              usuario_id BIGINT UNSIGNED NULL,
              username VARCHAR(64) NULL,
              docente_nombre VARCHAR(255) NULL,
              escuela_id BIGINT UNSIGNED NULL,
              escuela_code VARCHAR(32) NULL,
              grado VARCHAR(16) NULL,
              grupo VARCHAR(16) NULL,
              grupo_key VARCHAR(32) NULL,
              materia_id BIGINT UNSIGNED NULL,
              materia VARCHAR(255) NULL,
              tipo VARCHAR(64) NULL,
              categoria VARCHAR(255) NULL,
              gravedad VARCHAR(64) NULL,
              observaciones TEXT NULL,
              pasos TEXT NULL,
              estatus VARCHAR(64) NULL,
              fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              folio VARCHAR(40) NULL,
              estado_registro ENUM('activo','anulado','validado') NOT NULL DEFAULT 'activo',
              anulado_motivo TEXT NULL,
              anulado_at DATETIME NULL,
              anulado_por_username VARCHAR(64) NULL,
              anulado_por_docente VARCHAR(255) NULL,
              validado_at DATETIME NULL,
              validado_por_username VARCHAR(64) NULL,
              validado_por_docente VARCHAR(255) NULL,
              UNIQUE KEY uq_bit_folio (folio),
              KEY idx_bit_sid (codigo_alumno_app),
              KEY idx_bit_ctx (escuela_code, grupo_key, materia),
              KEY idx_bit_estado (estado_registro)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // Si la tabla ya existe con otro esquema, el CREATE no la rompe.
    }

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS reportes (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              alumno_id BIGINT UNSIGNED NULL,
              codigo_alumno_app VARCHAR(32) NOT NULL,
              usuario_id BIGINT UNSIGNED NULL,
              username VARCHAR(64) NULL,
              docente_nombre VARCHAR(255) NULL,
              escuela_id BIGINT UNSIGNED NULL,
              escuela_code VARCHAR(32) NULL,
              grado VARCHAR(16) NULL,
              grupo VARCHAR(16) NULL,
              grupo_key VARCHAR(32) NULL,
              materia_id BIGINT UNSIGNED NULL,
              materia VARCHAR(255) NULL,
              tipo VARCHAR(64) NULL,
              categoria VARCHAR(255) NULL,
              gravedad VARCHAR(64) NULL,
              observaciones TEXT NULL,
              pasos TEXT NULL,
              estatus VARCHAR(64) NULL,
              fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              folio VARCHAR(40) NULL,
              estado_registro ENUM('activo','anulado','validado') NOT NULL DEFAULT 'activo',
              anulado_motivo TEXT NULL,
              anulado_at DATETIME NULL,
              anulado_por_username VARCHAR(64) NULL,
              anulado_por_docente VARCHAR(255) NULL,
              validado_at DATETIME NULL,
              validado_por_username VARCHAR(64) NULL,
              validado_por_docente VARCHAR(255) NULL,
              UNIQUE KEY uq_rep_folio (folio),
              KEY idx_rep_sid (codigo_alumno_app),
              KEY idx_rep_ctx (escuela_code, grupo_key, materia),
              KEY idx_rep_estado (estado_registro)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        // idem
    }

    // Intenta agregar columnas faltantes si la tabla existe sin ellas.
    foreach (['bitacoras', 'reportes'] as $t) {
        try {
            $cols = [];
            foreach ($pdo->query("DESCRIBE `{$t}`")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cols[(string)($r['Field'] ?? '')] = true;
            }
            $adds = [];
            if (!isset($cols['folio'])) $adds[] = "ADD COLUMN folio VARCHAR(40) NULL";
            if (!isset($cols['estado_registro'])) $adds[] = "ADD COLUMN estado_registro ENUM('activo','anulado','validado') NOT NULL DEFAULT 'activo'";
            if (!isset($cols['anulado_motivo'])) $adds[] = "ADD COLUMN anulado_motivo TEXT NULL";
            if (!isset($cols['anulado_at'])) $adds[] = "ADD COLUMN anulado_at DATETIME NULL";
            if (!isset($cols['anulado_por_username'])) $adds[] = "ADD COLUMN anulado_por_username VARCHAR(64) NULL";
            if (!isset($cols['anulado_por_docente'])) $adds[] = "ADD COLUMN anulado_por_docente VARCHAR(255) NULL";
            if (!isset($cols['validado_at'])) $adds[] = "ADD COLUMN validado_at DATETIME NULL";
            if (!isset($cols['validado_por_username'])) $adds[] = "ADD COLUMN validado_por_username VARCHAR(64) NULL";
            if (!isset($cols['validado_por_docente'])) $adds[] = "ADD COLUMN validado_por_docente VARCHAR(255) NULL";
            if ($adds) {
                $pdo->exec("ALTER TABLE `{$t}` " . implode(', ', $adds));
            }
        } catch (Throwable $e) {
            // Si no hay permisos ALTER, seguimos sin romper.
        }
        try {
            $pdo->exec("ALTER TABLE `{$t}` ADD UNIQUE KEY uq_folio (folio)");
        } catch (Throwable $e) {}
    }
}

function br_format_folio(string $type, string $escuela_code): string {
    $pref = ($type === 'reporte') ? 'REP' : 'BIT';
    $esc = preg_replace('/[^0-9A-Za-z]/', '', $escuela_code);
    if ($esc === '') $esc = 'NA';
    $dt = date('Ymd-His');
    $rnd = bin2hex(random_bytes(3)); // 6 hex
    return "SIGAE-{$pref}-{$esc}-{$dt}-{$rnd}";
}

function db_insert_record(string $type, array $payload): bool {
    // GUARDA BITÁCORA / GUARDA REPORTES (INSERT en MySQL)
    // $type determina la tabla destino: bitacoras o reportes.
    $pdo = sigae_pdo();
    if (!$pdo) return false;
    br_ensure_schema($pdo);
    $table = ($type === 'reporte') ? 'reportes' : 'bitacoras';
    // Nota: las tablas actuales incluyen columnas extra (tipo, gravedad, ids opcionales).
    // Aquí llenamos lo necesario para mantener la interfaz sin cambios.
    $folio = br_format_folio((string)$type, (string)($payload['escuela_code'] ?? ''));
    $sql = "INSERT INTO {$table}
      (alumno_id, codigo_alumno_app, usuario_id, username, docente_nombre, escuela_id, escuela_code, grado, grupo, grupo_key, materia_id, materia, tipo, categoria, gravedad, observaciones, pasos, estatus, fecha_registro, folio, estado_registro)
      VALUES
      (:alumno_id, :codigo_alumno_app, :usuario_id, :username, :docente_nombre, :escuela_id, :escuela_code, :grado, :grupo, :grupo_key, :materia_id, :materia, :tipo, :categoria, :gravedad, :observaciones, :pasos, :estatus, NOW(), :folio, 'activo')";
    $stmt = $pdo->prepare($sql);
    try {
        return $stmt->execute([
        ':alumno_id' => $payload['alumno_id'] ?? null,
        ':codigo_alumno_app' => (string)($payload['student_id'] ?? ''),
        ':usuario_id' => $payload['usuario_id'] ?? null,
        ':username' => $payload['username'] ?? null,
        ':docente_nombre' => $payload['docente_nombre'] ?? null,
        ':escuela_id' => $payload['escuela_id'] ?? null,
        ':escuela_code' => $payload['escuela_code'] ?? null,
        ':grado' => (string)($payload['grado'] ?? ''),
        ':grupo' => (string)($payload['grupo'] ?? ''),
        ':grupo_key' => (string)($payload['grupo_key'] ?? ''),
        ':materia_id' => $payload['materia_id'] ?? null,
        ':materia' => (string)($payload['materia'] ?? ''),
        ':tipo' => (string)($payload['tipo'] ?? $type),
        ':categoria' => (string)($payload['categoria'] ?? ''),
        ':gravedad' => (string)($payload['gravedad'] ?? 'Sin definir'),
        ':observaciones' => (string)($payload['observaciones'] ?? ''),
        ':pasos' => (string)($payload['pasos'] ?? ''),
        ':estatus' => (string)($payload['estatus'] ?? 'Abierto'),
        ':folio' => $folio,
        ]);
    } catch (Throwable $e) {
        // Reintenta por si hubo colisión de folio.
        try {
            $folio2 = br_format_folio((string)$type, (string)($payload['escuela_code'] ?? ''));
            return $stmt->execute([
                ':alumno_id' => $payload['alumno_id'] ?? null,
                ':codigo_alumno_app' => (string)($payload['student_id'] ?? ''),
                ':usuario_id' => $payload['usuario_id'] ?? null,
                ':username' => $payload['username'] ?? null,
                ':docente_nombre' => $payload['docente_nombre'] ?? null,
                ':escuela_id' => $payload['escuela_id'] ?? null,
                ':escuela_code' => $payload['escuela_code'] ?? null,
                ':grado' => (string)($payload['grado'] ?? ''),
                ':grupo' => (string)($payload['grupo'] ?? ''),
                ':grupo_key' => (string)($payload['grupo_key'] ?? ''),
                ':materia_id' => $payload['materia_id'] ?? null,
                ':materia' => (string)($payload['materia'] ?? ''),
                ':tipo' => (string)($payload['tipo'] ?? $type),
                ':categoria' => (string)($payload['categoria'] ?? ''),
                ':gravedad' => (string)($payload['gravedad'] ?? 'Sin definir'),
                ':observaciones' => (string)($payload['observaciones'] ?? ''),
                ':pasos' => (string)($payload['pasos'] ?? ''),
                ':estatus' => (string)($payload['estatus'] ?? 'Abierto'),
                ':folio' => $folio2,
            ]);
        } catch (Throwable $e2) {
            return false;
        }
    }
}

function db_fetch_history(string $type, string $student_id, ?int $case_id = null, ?int $alumno_mysql_id = null): ?array {
    // LEE BITÁCORA / LEE REPORTES (SELECT en MySQL)
    // Si $case_id viene, filtra por un caso específico (para impresión individual).
    // $alumno_mysql_id > 0: también coincide con columna alumno_id (expediente / ids numéricos).
    $pdo = sigae_pdo();
    if (!$pdo) {
        return null;
    }
    $table = ($type === 'reporte') ? 'reportes' : 'bitacoras';
    $use_aid = $alumno_mysql_id !== null && $alumno_mysql_id > 0;
    if ($case_id !== null) {
        if ($use_aid) {
            $stmt = $pdo->prepare(
                "SELECT * FROM {$table} WHERE id = :id AND (codigo_alumno_app = :sid OR alumno_id = :aid) ORDER BY fecha_registro DESC, id DESC"
            );
            $stmt->execute([':id' => $case_id, ':sid' => $student_id, ':aid' => $alumno_mysql_id]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = :id AND codigo_alumno_app = :sid ORDER BY fecha_registro DESC, id DESC");
            $stmt->execute([':id' => $case_id, ':sid' => $student_id]);
        }
    } else {
        if ($use_aid) {
            $stmt = $pdo->prepare(
                "SELECT * FROM {$table} WHERE (codigo_alumno_app = :sid OR alumno_id = :aid) ORDER BY fecha_registro DESC, id DESC"
            );
            $stmt->execute([':sid' => $student_id, ':aid' => $alumno_mysql_id]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE codigo_alumno_app = :sid ORDER BY fecha_registro DESC, id DESC");
            $stmt->execute([':sid' => $student_id]);
        }
    }
    return $stmt->fetchAll();
}

function db_fetch_bitacora_case(int $case_id): ?array {
    // LEE BITÁCORA (MySQL) por case_id para impresión individual.
    $pdo = sigae_pdo();
    if (!$pdo) return null;
    $stmt = $pdo->prepare("SELECT * FROM bitacoras WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $case_id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function expediente_ensure_schema(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS sigae_expediente_extra (
              alumno_id BIGINT UNSIGNED NOT NULL,
              escuela_code VARCHAR(32) NOT NULL,
              padecimientos TEXT NULL,
              desarrollo_alumno TEXT NULL,
              updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (alumno_id, escuela_code),
              KEY idx_sigae_exp_extra_esc (escuela_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec('ALTER TABLE sigae_expediente_extra ADD COLUMN desarrollo_alumno TEXT NULL');
    } catch (Throwable $e) {
        // Columna ya existe u otro error ignorado
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS sigae_expediente_documentos (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              alumno_id BIGINT UNSIGNED NOT NULL,
              escuela_code VARCHAR(32) NOT NULL,
              ruta VARCHAR(512) NOT NULL,
              nombre_original VARCHAR(255) NOT NULL,
              mime VARCHAR(128) NULL,
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_sigae_exp_doc_al (alumno_id, escuela_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
}

function expediente_docs_dir(): string {
    return rtrim(str_replace('\\', '/', __DIR__), '/') . '/expedientes/docs';
}

function expediente_alumno_id_valid_for_escuela(PDO $pdo, int $alumno_id, string $escuela_code): bool {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return false;
    }
    $cols = admin_db_cols('alumnos');
    if (!$cols) {
        return false;
    }
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colId) {
        return false;
    }
    try {
        if ($colEscCode) {
            $st = $pdo->prepare("SELECT 1 FROM `alumnos` WHERE `{$colId}` = :id AND `{$colEscCode}` = :esc LIMIT 1");
            $st->execute([':id' => $alumno_id, ':esc' => $escuela_code]);
        } elseif ($colEscId) {
            $escId = admin_resolve_escuela_id_by_code($escuela_code);
            if ($escId === null) {
                return false;
            }
            $st = $pdo->prepare("SELECT 1 FROM `alumnos` WHERE `{$colId}` = :id AND `{$colEscId}` = :eid LIMIT 1");
            $st->execute([':id' => $alumno_id, ':eid' => $escId]);
        } else {
            return false;
        }
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function expediente_fetch_padecimientos(PDO $pdo, int $alumno_id, string $escuela_code): string {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return '';
    }
    try {
        expediente_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT padecimientos FROM sigae_expediente_extra WHERE alumno_id = :a AND escuela_code = :e LIMIT 1'
        );
        $st->execute([':a' => $alumno_id, ':e' => $escuela_code]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return trim((string)($r['padecimientos'] ?? ''));
    } catch (Throwable $e) {
        return '';
    }
}

function expediente_fetch_desarrollo_alumno(PDO $pdo, int $alumno_id, string $escuela_code): string {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return '';
    }
    try {
        expediente_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT desarrollo_alumno FROM sigae_expediente_extra WHERE alumno_id = :a AND escuela_code = :e LIMIT 1'
        );
        $st->execute([':a' => $alumno_id, ':e' => $escuela_code]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return trim((string)($r['desarrollo_alumno'] ?? ''));
    } catch (Throwable $e) {
        return '';
    }
}

function expediente_save_desarrollo_alumno_db(PDO $pdo, int $alumno_id, string $escuela_code, string $texto): bool {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return false;
    }
    try {
        expediente_ensure_schema($pdo);
        $txt = mb_substr(trim($texto), 0, 12000);
        $st = $pdo->prepare(
            'INSERT INTO sigae_expediente_extra (alumno_id, escuela_code, padecimientos, desarrollo_alumno)
             VALUES (:a, :e, NULL, :d)
             ON DUPLICATE KEY UPDATE desarrollo_alumno = VALUES(desarrollo_alumno), updated_at = CURRENT_TIMESTAMP'
        );
        return $st->execute([':a' => $alumno_id, ':e' => $escuela_code, ':d' => $txt !== '' ? $txt : null]);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * @return list<array{fecha:string,estado:string}>
 */
function expediente_asistencias_filas_periodo(
    PDO $pdo,
    string $escuela_code,
    int $grupo_id,
    string $materia,
    int $alumno_id,
    string $f_ini,
    string $f_fin
): array {
    if ($escuela_code === '' || $grupo_id <= 0 || $alumno_id <= 0 || $materia === ''
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return [];
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT fecha, estado FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat AND alumno_id = :aid
               AND fecha >= :fi AND fecha <= :ff
             ORDER BY fecha ASC, id ASC'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':aid' => $alumno_id,
            ':fi' => $f_ini,
            ':ff' => $f_fin,
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = [
                'fecha' => (string)($r['fecha'] ?? ''),
                'estado' => (string)($r['estado'] ?? ''),
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function seguimiento_rezago_fetch_en_periodo(
    PDO $pdo,
    string $escuela_code,
    int $alumno_id,
    string $f_ini,
    string $f_fin,
    int $maxRows = 80
): array {
    if ($escuela_code === '' || $alumno_id <= 0
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return [];
    }
    try {
        seguimiento_rezago_ensure_table($pdo);
        $lim = max(1, min(200, $maxRows));
        $st = $pdo->prepare(
            "SELECT fecha, trimestre, trabajo, material, tarea, observaciones
             FROM seguimiento_rezago
             WHERE escuela_code = :esc AND alumno_id = :aid
               AND fecha >= :fi AND fecha <= :ff
             ORDER BY fecha DESC, id DESC
             LIMIT {$lim}"
        );
        $st->execute([':esc' => $escuela_code, ':aid' => $alumno_id, ':fi' => $f_ini, ':ff' => $f_fin]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/** Ruta relativa del proyecto → data URI para Dompdf, o cadena vacía. */
function expediente_abs_path_from_web_rel(string $rel): string {
    $rel = str_replace(['../', '..\\', "\0"], '', trim(str_replace('\\', '/', $rel)));
    if ($rel === '' || strpos($rel, '//') !== false) {
        return '';
    }
    $abs = rtrim(str_replace('\\', '/', __DIR__), '/') . '/' . $rel;
    return is_file($abs) ? $abs : '';
}

function expediente_file_to_data_uri(string $absPath, string $mime = 'image/jpeg'): string {
    if ($absPath === '' || !is_readable($absPath)) {
        return '';
    }
    $raw = @file_get_contents($absPath);
    if ($raw === false || $raw === '') {
        return '';
    }
    return 'data:' . $mime . ';base64,' . base64_encode($raw);
}

/**
 * Ruta absoluta local del logo institucional (prioridad: assets/img/logo_escolar.jpg).
 */
function sigae_official_logo_abs_path(): ?string {
    $base = __DIR__;
    $candidates = [
        $base . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'logo_escolar.jpg',
        $base . DIRECTORY_SEPARATOR . 'logo_escolar.jpg',
        $base . DIRECTORY_SEPARATOR . 'logo_sigae.jpg',
        $base . DIRECTORY_SEPARATOR . 'gestion escolar .jpeg',
    ];
    foreach ($candidates as $p) {
        if (is_file($p) && is_readable($p)) {
            return $p;
        }
    }
    return null;
}

/** Ruta relativa al proyecto para <img src="…"> y favicon en la interfaz. */
function sigae_official_logo_web_src(): string {
    $preferred = 'assets/img/logo_escolar.jpg';
    $absPref = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $preferred);
    if (is_file($absPref)) {
        return $preferred;
    }
    $abs = sigae_official_logo_abs_path();
    if ($abs === null) {
        return $preferred;
    }
    $rel = str_replace('\\', '/', substr($abs, strlen(__DIR__) + 1));
    return $rel !== '' ? $rel : $preferred;
}

/**
 * Data URI para Dompdf a partir de la ruta absoluta del logo (recomendado vs. file:// en Windows).
 */
function sigae_official_logo_pdf_data_uri(): string {
    $path = sigae_official_logo_abs_path();
    if ($path === null) {
        return '';
    }
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if ($ext === 'png') {
        $mime = 'image/png';
    } elseif ($ext === 'gif') {
        $mime = 'image/gif';
    } elseif ($ext === 'webp') {
        $mime = 'image/webp';
    } else {
        $mime = 'image/jpeg';
    }
    return expediente_file_to_data_uri($path, $mime);
}

function expediente_pdf_sanitize_filename_piece(string $s): string {
    $s = preg_replace('/[^\p{L}\p{N}\s._-]+/u', '', $s) ?? '';
    $s = trim(preg_replace('/\s+/u', '_', $s) ?? '');
    if ($s === '') {
        $s = 'Alumno';
    }
    return mb_substr($s, 0, 80);
}

/** Periodo activo o primer periodo registrado (etiqueta para formatos PDF). */
function sigae_formatos_ciclo_escolar_label(PDO $pdo, string $escuela_code): string {
    if ($escuela_code === '') {
        return 'Ciclo escolar';
    }
    $rows = escuela_periodos_fetch_all($pdo, $escuela_code);
    foreach ($rows as $r) {
        if (($r['estado'] ?? '') === 'activo') {
            $n = trim((string)($r['nombre'] ?? ''));
            return $n !== '' ? $n : 'Periodo escolar activo';
        }
    }
    if ($rows) {
        $n = trim((string)($rows[0]['nombre'] ?? ''));
        return $n !== '' ? $n : 'Ciclo escolar';
    }
    return 'Ciclo escolar en curso';
}

/**
 * Datos básicos del alumno para formatos (validado contra escuela activa).
 *
 * @return array{nombre:string,grado:string,grupo:string,cct:string}|null
 */
function sigae_formatos_fetch_alumno_basico(PDO $pdo, int $alumno_id, string $escuela_code): ?array {
    if ($alumno_id <= 0 || $escuela_code === '' || !expediente_alumno_id_valid_for_escuela($pdo, $alumno_id, $escuela_code)) {
        return null;
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    $colGrado = admin_pick_col($cols, ['grado']);
    $colGrupo = admin_pick_col($cols, ['grupo']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colId || !$colNombre) {
        return null;
    }
    $select = ["`{$colNombre}` AS nombre"];
    if ($colGrado) {
        $select[] = "`{$colGrado}` AS grado";
    }
    if ($colGrupo) {
        $select[] = "`{$colGrupo}` AS grupo";
    }
    if ($colEscCode) {
        $select[] = "`{$colEscCode}` AS cct";
    }
    $w = ["`{$colId}` = :id"];
    $p = [':id' => $alumno_id];
    if ($colEscCode) {
        $w[] = "`{$colEscCode}` = :esc";
        $p[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $eid = admin_resolve_escuela_id_by_code($escuela_code);
        if ($eid === null) {
            return null;
        }
        $w[] = "`{$colEscId}` = :eid";
        $p[':eid'] = $eid;
    } else {
        return null;
    }
    try {
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM `alumnos` WHERE ' . implode(' AND ', $w) . ' LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->execute($p);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        $cct = trim((string)($r['cct'] ?? ''));
        if ($cct === '') {
            $cct = $escuela_code;
        }
        return [
            'nombre' => trim((string)($r['nombre'] ?? '')) ?: ('Alumno_' . $alumno_id),
            'grado' => trim((string)($r['grado'] ?? '')),
            'grupo' => trim((string)($r['grupo'] ?? '')),
            'cct' => $cct,
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/** Líneas para escritura a mano en PDF. */
function sigae_formatos_pdf_write_lines(int $n): string {
    $n = max(1, min(16, $n));
    $h = '';
    for ($i = 0; $i < $n; $i++) {
        $h .= '<div class="write-line">&nbsp;</div>';
    }
    return $h;
}

/**
 * HTML del documento (Dompdf). $ctx: nombre_escuela, cct_plantel, ciclo, fecha, hora, ciudad, alumno (nombre, grado, grupo, cct), logos data-uri, semaforo (rezago).
 */
function sigae_formatos_build_pdf_html(string $formato, array $ctx): string {
    $esc = h((string)($ctx['nombre_escuela'] ?? ''));
    $cct_p = h((string)($ctx['cct_plantel'] ?? ''));
    $ciclo = h((string)($ctx['ciclo'] ?? ''));
    $fecha = h((string)($ctx['fecha'] ?? ''));
    $hora = h((string)($ctx['hora'] ?? ''));
    $ciudad = h((string)($ctx['ciudad'] ?? ''));
    $nom_a = h((string)($ctx['alumno_nombre'] ?? ''));
    $gd = h((string)($ctx['alumno_grado'] ?? ''));
    $gp = h((string)($ctx['alumno_grupo'] ?? ''));
    $cct_a = h((string)($ctx['alumno_cct'] ?? ''));
    $sigae_logo = (string)($ctx['sigae_logo_data_uri'] ?? '');
    $esc_logo = (string)($ctx['escuela_logo_data_uri'] ?? '');
    $grupo_txt = ($gd !== '' && $gp !== '') ? ($gd . '° ' . $gp) : (($gp !== '') ? $gp : '_______');

    $css = '@page{margin:20mm;}
body{font-family:DejaVu Sans,Helvetica,Arial,sans-serif;font-size:11pt;line-height:1.45;color:#000;margin:0;padding:0;}
.hdr-table{width:100%;border-collapse:collapse;margin-bottom:12pt;}
.hdr-table td{vertical-align:top;padding:4pt 8pt 4pt 0;}
.hdr-table img{max-height:52pt;max-width:100%;}
h1.doc-title{font-size:13pt;margin:0 0 4pt;font-weight:bold;}
.meta-head{font-size:9.5pt;color:#222;}
.alumno-box{border:1pt solid #000;padding:8pt 10pt;margin:10pt 0 14pt;}
.alumno-box strong{display:inline-block;min-width:88pt;}
.section{margin-top:12pt;page-break-inside:avoid;}
.section h2{font-size:11pt;margin:0 0 6pt;border-bottom:1pt solid #000;padding-bottom:3pt;}
.legal{text-align:justify;margin:8pt 0;line-height:1.5;}
.write-line{border-bottom:1pt solid #000;min-height:20pt;margin-bottom:10pt;}
.firmas{margin-top:20pt;width:100%;}
.firma{float:left;width:30%;text-align:center;border-top:1pt solid #000;padding-top:6pt;font-size:9pt;margin-right:3%;}
.firma-wide{float:left;width:45%;text-align:center;border-top:1pt solid #000;padding-top:6pt;font-size:9pt;margin-right:4%;}
.clear{clear:both;}
.talon{margin-top:28pt;padding-top:10pt;border-top:1pt dashed #000;}
.talon .hint{font-size:9pt;margin-bottom:8pt;}
.rezago-pdf .section{margin-top:8pt;}
.rezago-pdf h2{margin-bottom:4pt;}
.rezago-motivo{font-size:10pt;margin:4pt 0 8pt;color:#000;}
.rezago-motivo .rezago-write-line{display:block;width:100%;border-bottom:1px solid #000;box-sizing:border-box;margin-bottom:10px;min-height:2em;line-height:2.0;}
.rezago-motivo .rz-after-lines{display:block;margin-top:2pt;font-size:10pt;line-height:1.3;font-weight:normal;}
.rezago-talon{margin-top:14pt;padding-top:8pt;font-size:9.5pt;}
.rezago-talon .talon-title{font-weight:bold;text-align:center;margin:0 0 8pt;font-size:10pt;}
.rezago-talon .legal-talon{text-align:justify;line-height:1.45;margin:0 0 10pt;}
.rezago-firma-line{font-family:DejaVu Sans Mono,monospace;font-size:9pt;margin:10pt 0 4pt;letter-spacing:0.02em;}
.rezago-firma-padre{margin:0;text-align:center;font-size:9pt;}
.disclaimer{font-size:8.5pt;font-style:italic;margin-top:8pt;border:1pt solid #000;padding:6pt;}
.alumno-box span.alv{font-weight:bold;}
.acta-pdf.section{margin-top:8pt;page-break-inside:auto;}
.acta-pdf h2{margin-bottom:5pt;}
.acta-pdf table.acta-firmas-table{page-break-inside:avoid;}
.acta-pdf .acta-meta-manual{font-size:10pt;margin:0 0 8pt;line-height:1.35;}
.acta-pdf .acta-block{margin-top:6pt;}
.acta-pdf .acta-block-title{font-weight:bold;margin:0 0 3pt;font-size:10pt;}
.acta-pdf .acta-hand-block{margin:0;padding:0;}
.acta-pdf .acta-write-line{display:block;width:100%;border-bottom:1px solid #000;box-sizing:border-box;margin-bottom:10px;min-height:2em;line-height:2.1;}
.acta-pdf .acta-firma-gap{height:80px;min-height:80px;margin:0;padding:0;}
.acta-pdf .acta-page-break{page-break-after:always;break-after:page;height:1px;margin:0;padding:0;font-size:0;line-height:0;overflow:hidden;}
.acta-pdf .acta-alumno-repeat{margin-top:0;margin-bottom:12pt;padding:6pt 10pt;font-size:10pt;}
.acta-pdf table.acta-firmas-table{width:100%;border-collapse:collapse;border:none;margin:0;}
.acta-pdf table.acta-firmas-table td{width:33.33%;vertical-align:top;text-align:center;padding:6pt 4pt 0;border:none;}
.acta-pdf .acta-firma-underscore{font-family:DejaVu Sans Mono,monospace;font-size:8.5pt;margin:0 0 10pt;letter-spacing:0.02em;line-height:1.3;}
.acta-pdf .acta-firma-label{margin:0;font-size:9pt;line-height:1.25;}
p{margin:6pt 0;}';

    $head = '<!DOCTYPE html><html lang="es"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/><style>' . $css . '</style></head><body>';
    $head .= '<table class="hdr-table"><tr><td style="width:26%;">';
    if ($sigae_logo !== '') {
        $head .= '<img src="' . $sigae_logo . '" alt="Logo Gestión Escolar" style="max-width:100%;max-height:52pt;width:auto;"/>';
    }
    $head .= '</td><td style="width:26%;">';
    if ($esc_logo !== '') {
        $head .= '<img src="' . $esc_logo . '" alt="Escuela"/>';
    }
    $head .= '</td><td style="width:48%;text-align:right;">';
    $head .= '<div class="doc-title">' . $esc . '</div>';
    $head .= '<div class="meta-head">CCT: ' . $cct_p . ' · Ciclo escolar: ' . $ciclo . '<br/>Fecha: ' . $fecha . ' · Hora: ' . $hora . '</div>';
    $head .= '</td></tr></table>';

    $head .= '<div class="alumno-box">';
    $head .= '<div><strong>Alumno(a):</strong> <span class="alv">' . $nom_a . '</span></div>';
    $head .= '<div><strong>Grado y grupo:</strong> <span class="alv">' . $grupo_txt . '</span></div>';
    $head .= '<div><strong>CCT (registro):</strong> ' . $cct_a . '</div>';
    $head .= '</div>';

    $body = '';
    switch ($formato) {
        case 'acta':
            $acta_hand = function (int $n): string {
                $n = max(1, min(24, $n));
                $out = '<div class="acta-hand-block">';
                for ($i = 0; $i < $n; $i++) {
                    $out .= '<span class="acta-write-line">&nbsp;</span>';
                }
                $out .= '</div>';
                return $out;
            };
            $acta_alumno_ref = '<div class="alumno-box acta-alumno-repeat"><div><strong>Alumno(a):</strong> <span class="alv">' . $nom_a . '</span></div><div><strong>Grado y grupo:</strong> <span class="alv">' . $grupo_txt . '</span></div></div>';
            $body .= '<div class="section acta-pdf"><h2>Acta de acuerdos y compromisos</h2>';
            $body .= '<p class="acta-meta-manual">Fecha: ___ / ___ / 202__ &nbsp;|&nbsp; Hora: ____ : ____ hrs. &nbsp;|&nbsp; Lugar: ______________________</p>';
            $body .= '<div class="acta-block"><p class="acta-block-title">MOTIVO DE LA REUNIÓN:</p>' . $acta_hand(6) . '</div>';
            $body .= '<div class="acta-block"><p class="acta-block-title">I. COMPROMISOS DEL PADRE DE FAMILIA / TUTOR:</p>' . $acta_hand(12) . '</div>';
            $body .= '<div class="acta-page-break" style="page-break-after:always;" aria-hidden="true">&nbsp;</div>';
            $body .= $acta_alumno_ref;
            $body .= '<div class="acta-block"><p class="acta-block-title">II. COMPROMISOS DEL ALUMNO(A):</p>' . $acta_hand(8) . '</div>';
            $body .= '<div class="acta-block"><p class="acta-block-title">III. ACUERDOS Y APOYOS DE LA ESCUELA:</p>' . $acta_hand(8) . '</div>';
            $body .= '<div class="acta-firma-gap" aria-hidden="true"></div>';
            $body .= '<table class="acta-firmas-table" role="presentation"><tr>';
            $body .= '<td><p class="acta-firma-underscore">_______________________</p><p class="acta-firma-label">Firma del Docente</p></td>';
            $body .= '<td><p class="acta-firma-underscore">_______________________</p><p class="acta-firma-label">Dirección / Sello</p></td>';
            $body .= '<td><p class="acta-firma-underscore">_______________________</p><p class="acta-firma-label">Padre de Familia / Tutor</p></td>';
            $body .= '</tr></table></div>';
            break;
        case 'citatorio':
            $body .= '<div class="section"><h2>Citatorio oficial</h2>';
            $body .= '<p class="legal">Se convoca a usted a una reunión de carácter <strong>Ordinario / Urgente</strong> (marque) el día ________ a las ________ horas, en las instalaciones del plantel <strong>' . $esc . '</strong>, CCT ' . $cct_p . ', respecto al alumno(a) <strong>' . $nom_a . '</strong>, del grupo <strong>' . $grupo_txt . '</strong>.</p>';
            $body .= '<p>Atentamente<br/><br/>_________________________________<br/>Nombre y cargo</p>';
            $body .= '<div class="talon"><div class="hint"><strong>Talón de acuse de recibo</strong> (recortar sobre la línea punteada)</div>';
            $body .= '<p>Recibí el presente citatorio. Me comprometo a asistir en la fecha y hora indicadas (o contactar a la escuela en caso de imposibilidad).</p>';
            $body .= '<div style="margin-top:24pt">' . sigae_formatos_pdf_write_lines(2) . '</div>';
            $body .= '<p style="text-align:center;margin-top:12pt;">Firma del padre, madre o tutor &nbsp;&nbsp;&nbsp; Fecha: _______________</p></div>';
            break;
        case 'canalizacion':
            $body .= '<div class="section"><h2>Canalización a especialista</h2>';
            $body .= '<p><strong>Dirigido a:</strong> A quien corresponda / Institución de salud o psicología.</p>';
            $body .= '<p class="legal">Por medio de la presente, la escuela <strong>' . $esc . '</strong> (CCT ' . $cct_p . ') sugiere la valoración especializada del alumno(a) <strong>' . $nom_a . '</strong>, del grupo <strong>' . $grupo_txt . '</strong>, debido a las siguientes observaciones detectadas en el aula:</p>';
            $body .= sigae_formatos_pdf_write_lines(6);
            $body .= '<div class="disclaimer">Nota: <strong>Sugerencia pedagógica; no constituye diagnóstico médico ni psicológico.</strong> La valoración clínica corresponde a instancias especializadas.</div></div>';
            break;
        case 'incidente':
            $body .= '<div class="section"><h2>Registro de incidente grave</h2>';
            $body .= '<div class="section"><h2>Descripción de los hechos</h2>' . sigae_formatos_pdf_write_lines(5) . '</div>';
            $body .= '<div class="section"><h2>Lugar del incidente</h2>' . sigae_formatos_pdf_write_lines(2) . '</div>';
            $body .= '<div class="section"><h2>Testigos presentes</h2>' . sigae_formatos_pdf_write_lines(3) . '</div>';
            $body .= '<div class="section"><h2>Medidas disciplinarias aplicadas (según reglamento escolar)</h2>' . sigae_formatos_pdf_write_lines(4) . '</div>';
            $body .= '<p class="legal" style="margin-top:12pt;">Alumno(a) involucrado(a): <strong>' . $nom_a . '</strong> · Grupo: <strong>' . $grupo_txt . '</strong></p>';
            $body .= '<div class="firmas"><div class="firma-wide">Docente que reporta</div><div class="firma-wide">Testigo (si aplica)</div><div class="clear"></div></div></div>';
            break;
        case 'rezago':
            $motivo_lines = '<span class="rezago-write-line">&nbsp;</span><span class="rezago-write-line">&nbsp;</span><span class="rz-after-lines"> .</span>';
            $body .= '<div class="section rezago-pdf"><h2>Notificación de rezago</h2>';
            $body .= '<p class="legal">Se informa que el alumno(a) <strong>' . $nom_a . '</strong>, del grupo _______, presenta un nivel de riesgo _______________________________ debido a:</p>';
            $body .= '<div class="rezago-motivo">' . $motivo_lines . '</div>';
            $body .= '<p class="legal">Es imperativo el apoyo en casa para evitar la reprobación.</p>';
            $body .= '<div class="firmas" style="margin-top:12pt;"><div class="firma-wide">Firma de enterado — Tutor</div><div class="firma-wide">Firma — Docente</div><div class="clear"></div></div>';
            $body .= '<div class="talon rezago-talon">';
            $body .= '<p class="talon-title">TALÓN DE ACUSE DE RECIBO - NOTIFICACIÓN DE REZAGO</p>';
            $body .= '<p class="legal-talon">Confirmo que he recibido la notificación de riesgo de reprobación del alumno(a) <strong>' . $nom_a . '</strong> correspondiente al trimestre en curso. Me doy por enterado de las causas y me comprometo a brindar el apoyo necesario en casa para mejorar su desempeño académico.</p>';
            $body .= '<p style="margin:0 0 10pt;">Fecha de recibido: ____ / ____ / 202__</p>';
            $body .= '<p class="rezago-firma-line">_________________________________________</p>';
            $body .= '<p class="rezago-firma-padre">Firma del Padre, Madre o Tutor</p>';
            $body .= '</div></div>';
            break;
        default:
            $body .= '<p>Formato no reconocido.</p>';
    }

    return $head . $body . '</body></html>';
}

function sigae_formatos_tipo_label(string $tipo): string {
    return match ($tipo) {
        'acta' => 'Acta de acuerdos y compromisos',
        'citatorio' => 'Citatorio oficial',
        'canalizacion' => 'Canalización a especialista',
        'incidente' => 'Registro de incidente grave',
        'rezago' => 'Notificación de rezago',
        default => $tipo,
    };
}

function sigae_formatos_log_ensure_schema(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS alumno_formatos_generados (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              alumno_id BIGINT UNSIGNED NOT NULL,
              escuela_code VARCHAR(32) NOT NULL,
              tipo_formato VARCHAR(64) NOT NULL,
              fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              folio VARCHAR(48) NOT NULL,
              usuario_id BIGINT UNSIGNED NULL,
              KEY idx_afg_alumno_esc (alumno_id, escuela_code),
              KEY idx_afg_esc_fecha (escuela_code, fecha)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
}

function sigae_formatos_log_new_folio(string $tipo, string $escuela_code): string {
    $esc = preg_replace('/[^0-9A-Za-z]/', '', $escuela_code);
    if ($esc === '') {
        $esc = 'NA';
    }
    $t = preg_replace('/[^a-z]/', '', strtolower($tipo));
    if ($t === '') {
        $t = 'fmt';
    }
    return 'FMT-' . strtoupper($t) . '-' . $esc . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2));
}

function sigae_formatos_log_insert(PDO $pdo, int $alumno_id, string $escuela_code, string $tipo_formato, string $folio, ?int $usuario_id): bool {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return false;
    }
    sigae_formatos_log_ensure_schema($pdo);
    try {
        $st = $pdo->prepare(
            'INSERT INTO alumno_formatos_generados (alumno_id, escuela_code, tipo_formato, fecha, folio, usuario_id)
             VALUES (:aid, :esc, :tipo, NOW(), :folio, :uid)'
        );
        return $st->execute([
            ':aid' => $alumno_id,
            ':esc' => $escuela_code,
            ':tipo' => $tipo_formato,
            ':folio' => mb_substr($folio, 0, 48),
            ':uid' => $usuario_id,
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

/** @return list<array{id:int,tipo_formato:string,fecha:string,folio:string}> */
function sigae_formatos_log_fetch_for_alumno(PDO $pdo, int $alumno_id, string $escuela_code, int $limit = 200): array {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return [];
    }
    $lim = max(1, min(500, $limit));
    try {
        sigae_formatos_log_ensure_schema($pdo);
        $st = $pdo->prepare(
            "SELECT id, tipo_formato, fecha, folio FROM alumno_formatos_generados
             WHERE alumno_id = :aid AND escuela_code = :esc
             ORDER BY fecha DESC, id DESC
             LIMIT {$lim}"
        );
        $st->execute([':aid' => $alumno_id, ':esc' => $escuela_code]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function expediente_xml_text(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/** Gráfico de barras por actividad (escala NEM 5–10) para Dompdf. */
function expediente_pdf_build_performance_svg(PDO $pdo, int $grupo_id, string $materia, int $periodo_num, int $alumno_id): string {
    if ($grupo_id <= 0 || $alumno_id <= 0 || $materia === '') {
        return '<p style="font-size:9pt;color:#555;">Sin datos de desempeño.</p>';
    }
    try {
        $pid = calif_prueba_lookup_periodo_id($pdo, $grupo_id, $materia, $periodo_num);
        if ($pid <= 0) {
            return '<p style="font-size:9pt;color:#555;">Sin periodo de calificaciones vinculado.</p>';
        }
        $acts = calif_prueba_fetch_actividades($pdo, $pid);
        $map = calif_prueba_fetch_notas_map($pdo, $pid);
        if (!$acts) {
            return '<p style="font-size:9pt;color:#555;">No hay actividades en la hoja del periodo.</p>';
        }
        $w = 520;
        $labelW = 150;
        $scaleW = $w - $labelW - 36;
        $barH = 14;
        $rowStep = 28;
        $rows = count($acts);
        $h = 36 + $rows * $rowStep;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">';
        $svg .= '<text x="0" y="14" font-size="10" font-family="DejaVu Sans,sans-serif" font-weight="bold">' . expediente_xml_text('Calificación por actividad (5–10)') . '</text>';
        $i = 0;
        foreach ($acts as $act) {
            $actId = (int)($act['id'] ?? 0);
            $nom = (string)($act['nombre'] ?? 'Actividad');
            if (function_exists('mb_substr')) {
                $nom = mb_substr($nom, 0, 42) . (mb_strlen($nom) > 42 ? '…' : '');
            } elseif (strlen($nom) > 42) {
                $nom = substr($nom, 0, 40) . '…';
            }
            $valRaw = $map[$actId][$alumno_id] ?? null;
            $val = null;
            if ($valRaw !== null && $valRaw !== '' && is_numeric($valRaw)) {
                $val = max(5.0, min(10.0, (float)$valRaw));
            }
            $y = 24 + $i * $rowStep;
            $svg .= '<text x="0" y="' . ($y + 11) . '" font-size="8" font-family="DejaVu Sans,sans-serif">' . expediente_xml_text($nom) . '</text>';
            $svg .= '<rect x="' . $labelW . '" y="' . $y . '" width="' . $scaleW . '" height="' . $barH . '" fill="#e5e7eb" rx="2"/>';
            if ($val !== null) {
                $frac = ($val - 5.0) / 5.0;
                $barW = max(1, (int)round($frac * $scaleW));
                $fill = $val >= 8.0 ? '#16a34a' : ($val >= 6.5 ? '#ca8a04' : '#dc2626');
                $svg .= '<rect x="' . $labelW . '" y="' . $y . '" width="' . $barW . '" height="' . $barH . '" fill="' . $fill . '" rx="2"/>';
                $svg .= '<text x="' . ($labelW + $scaleW + 4) . '" y="' . ($y + 11) . '" font-size="9" font-family="DejaVu Sans,sans-serif">' . expediente_xml_text((string)$val) . '</text>';
            } else {
                $svg .= '<text x="' . ($labelW + 4) . '" y="' . ($y + 11) . '" font-size="8" font-family="DejaVu Sans,sans-serif">' . expediente_xml_text('—') . '</text>';
            }
            $i++;
        }
        $svg .= '</svg>';
        return '<div style="margin-top:8pt;">' . $svg . '</div>';
    } catch (Throwable $e) {
        return '<p style="font-size:9pt;color:#555;">No se pudo generar el gráfico de desempeño.</p>';
    }
}

function expediente_save_padecimientos_db(PDO $pdo, int $alumno_id, string $escuela_code, string $texto): bool {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return false;
    }
    try {
        expediente_ensure_schema($pdo);
        $st = $pdo->prepare(
            'INSERT INTO sigae_expediente_extra (alumno_id, escuela_code, padecimientos)
             VALUES (:a, :e, :p)
             ON DUPLICATE KEY UPDATE padecimientos = VALUES(padecimientos), updated_at = CURRENT_TIMESTAMP'
        );
        return $st->execute([':a' => $alumno_id, ':e' => $escuela_code, ':p' => $texto]);
    } catch (Throwable $e) {
        return false;
    }
}

function expediente_list_documentos(PDO $pdo, int $alumno_id, string $escuela_code): array {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return [];
    }
    try {
        expediente_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT id, ruta, nombre_original, mime, created_at FROM sigae_expediente_documentos
             WHERE alumno_id = :a AND escuela_code = :e ORDER BY id DESC'
        );
        $st->execute([':a' => $alumno_id, ':e' => $escuela_code]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function expediente_insert_documento(PDO $pdo, int $alumno_id, string $escuela_code, string $ruta, string $nombreOriginal, string $mime): bool {
    try {
        expediente_ensure_schema($pdo);
        $st = $pdo->prepare(
            'INSERT INTO sigae_expediente_documentos (alumno_id, escuela_code, ruta, nombre_original, mime)
             VALUES (:a, :e, :r, :n, :m)'
        );
        return $st->execute([
            ':a' => $alumno_id,
            ':e' => $escuela_code,
            ':r' => $ruta,
            ':n' => $nombreOriginal,
            ':m' => $mime,
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

/** Catálogo BAP (NEM) — categoría → barreras permitidas. */
function bap_catalogo_barreras(): array {
    return [
        'Estructural' => ['Infraestructura', 'Falta de materiales', 'Entorno familiar', 'Tecnología'],
        'Normativa' => ['Evaluación estandarizada', 'Reglamento rígido', 'Planeación'],
        'Didáctica' => ['Ritmo de aprendizaje', 'Motivación', 'Barrera lingüística', 'Metodología'],
    ];
}

function bap_ensure_table(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS alumno_bap (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      alumno_id BIGINT UNSIGNED NOT NULL,
      escuela_code VARCHAR(32) NOT NULL,
      categoria VARCHAR(32) NOT NULL,
      barrera VARCHAR(128) NOT NULL,
      ajuste TEXT NULL,
      fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_bap_alumno_esc (alumno_id, escuela_code),
      KEY idx_bap_esc (escuela_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function bap_fetch_by_alumno(PDO $pdo, int $alumno_id, string $escuela_code): array {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return [];
    }
    try {
        bap_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT id, categoria, barrera, ajuste, fecha FROM alumno_bap
             WHERE alumno_id = :a AND escuela_code = :e
             ORDER BY fecha DESC, id DESC'
        );
        $st->execute([':a' => $alumno_id, ':e' => $escuela_code]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function bap_validar_categoria_barrera(string $cat, string $bar): bool {
    $cat = trim($cat);
    $bar = trim($bar);
    $map = bap_catalogo_barreras();
    if (!isset($map[$cat])) {
        return false;
    }
    return in_array($bar, $map[$cat], true);
}

function bap_insert(PDO $pdo, int $alumno_id, string $escuela_code, string $categoria, string $barrera, string $ajuste): bool {
    if (!bap_validar_categoria_barrera($categoria, $barrera)) {
        return false;
    }
    try {
        bap_ensure_table($pdo);
        $aj = mb_substr(trim($ajuste), 0, 4000);
        $st = $pdo->prepare(
            'INSERT INTO alumno_bap (alumno_id, escuela_code, categoria, barrera, ajuste) VALUES (:a, :e, :c, :b, :aj)'
        );
        return $st->execute([
            ':a' => $alumno_id,
            ':e' => $escuela_code,
            ':c' => $categoria,
            ':b' => $barrera,
            ':aj' => $aj !== '' ? $aj : null,
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

function expediente_dias_trimestre(string $f_ini, string $f_fin): int {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 1;
    }
    try {
        $a = new DateTime($f_ini);
        $b = new DateTime($f_fin);
        if ($b < $a) {
            $t = $a;
            $a = $b;
            $b = $t;
        }
        return max(1, (int)$a->diff($b)->days + 1);
    } catch (Throwable $e) {
        return 1;
    }
}

function expediente_count_dias_asistencia_capturados(
    PDO $pdo,
    string $escuela_code,
    int $grupo_id,
    string $materia,
    string $f_ini,
    string $f_fin
): int {
    if ($escuela_code === '' || $grupo_id <= 0 || $materia === '') {
        return 0;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 0;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT COUNT(DISTINCT fecha) AS c FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat
             AND fecha >= :fi AND fecha <= :ff'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':fi' => $f_ini,
            ':ff' => $f_fin,
        ]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return (int)($r['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function expediente_count_faltas_trimestre(
    PDO $pdo,
    string $escuela_code,
    int $grupo_id,
    string $materia,
    int $alumno_id,
    string $f_ini,
    string $f_fin
): int {
    if ($escuela_code === '' || $grupo_id <= 0 || $alumno_id <= 0 || $materia === '') {
        return 0;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 0;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT COUNT(DISTINCT fecha) AS c FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat AND alumno_id = :aid
             AND estado = \'Falta\' AND fecha >= :fi AND fecha <= :ff'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':aid' => $alumno_id,
            ':fi' => $f_ini,
            ':ff' => $f_fin,
        ]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return (int)($r['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function expediente_count_asistencias_trimestre(
    PDO $pdo,
    string $escuela_code,
    int $grupo_id,
    string $materia,
    int $alumno_id,
    string $f_ini,
    string $f_fin
): int {
    if ($escuela_code === '' || $grupo_id <= 0 || $alumno_id <= 0 || $materia === '') {
        return 0;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 0;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT COUNT(DISTINCT fecha) AS c FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat AND alumno_id = :aid
             AND estado = \'Asistencia\' AND fecha >= :fi AND fecha <= :ff'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':aid' => $alumno_id,
            ':fi' => $f_ini,
            ':ff' => $f_fin,
        ]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return (int)($r['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function expediente_promedio_calificaciones_trimestre(
    PDO $pdo,
    int $grupo_id,
    string $materia,
    int $periodo_num,
    int $alumno_id
): ?float {
    if ($grupo_id <= 0 || $alumno_id <= 0 || $materia === '') {
        return null;
    }
    try {
        $pid = calif_prueba_lookup_periodo_id($pdo, $grupo_id, $materia, $periodo_num);
        if ($pid <= 0) {
            return null;
        }
        $st = $pdo->prepare(
            'SELECT AVG(CAST(valor AS DECIMAL(10,4))) AS promedio FROM calif_calificaciones
             WHERE periodo_id = :p AND alumno_id = :a AND valor IS NOT NULL AND TRIM(CAST(valor AS CHAR)) <> \'\''
        );
        $st->execute([':p' => $pid, ':a' => $alumno_id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['promedio'] === null) {
            return null;
        }
        return round((float)$r['promedio'], 2);
    } catch (Throwable $e) {
        return null;
    }
}

function expediente_escuela_logo_src(string $escuela_code): string {
    if ($escuela_code === '') {
        return '';
    }
    $pdo = sigae_pdo();
    if ($pdo) {
        try {
            $cols = admin_db_cols('escuelas');
            if ($cols) {
                $colLogo = admin_pick_col($cols, ['logo', 'logotipo', 'logo_url', 'imagen', 'foto_escuela', 'escudo']);
                $colCode = admin_pick_col($cols, ['clave', 'escuela_code', 'codigo', 'code']);
                if ($colLogo && $colCode) {
                    $st = $pdo->prepare("SELECT `{$colLogo}` AS lg FROM `escuelas` WHERE `{$colCode}` = :e LIMIT 1");
                    $st->execute([':e' => $escuela_code]);
                    $row = $st->fetch(PDO::FETCH_ASSOC);
                    $lg = trim((string)($row['lg'] ?? ''));
                    if ($lg !== '') {
                        if (preg_match('#^https?://#i', $lg)) {
                            return $lg;
                        }
                        $lg = str_replace(['../', '..\\'], '', $lg);
                        if ($lg !== '' && is_file(__DIR__ . '/' . $lg)) {
                            return $lg;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }
    $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $escuela_code);
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif'] as $ext) {
        $rel = 'uploads/escuelas/' . $safe . '_logo.' . $ext;
        if (is_file(__DIR__ . '/' . $rel)) {
            return $rel;
        }
    }
    return '';
}

function expediente_registro_en_trimestre(string $fechaRegistro, string $f_ini, string $f_fin): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return true;
    }
    $ts = strtotime($fechaRegistro);
    if ($ts === false) {
        return true;
    }
    $d = date('Y-m-d', $ts);
    return ($d >= $f_ini && $d <= $f_fin);
}

function seguimiento_rezago_si_no(string $v): string {
    return trim($v) === 'No' ? 'No' : 'Si';
}

/** Material y tarea: Sí | No | No aplica (no penaliza promedios). */
function seguimiento_rezago_normalizar_tres(string $v): string {
    $t = trim($v);
    if ($t === 'No' || strcasecmp($t, 'No') === 0) {
        return 'No';
    }
    if ($t === 'No aplica' || strcasecmp($t, 'No aplica') === 0) {
        return 'No aplica';
    }
    return 'Si';
}

/** Etiqueta para tablas (valores almacenados: Si, No, No aplica). */
function seguimiento_rezago_etiqueta_visual(string $v): string {
    if ($v === 'Si') {
        return 'Sí';
    }
    if ($v === 'No aplica') {
        return 'No aplica';
    }
    return $v;
}

/**
 * Ajusta esquema de seguimiento_rezago en instalaciones previas (trimestre, ENUM extendido).
 */
function seguimiento_rezago_migrate_schema(PDO $pdo): void {
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM seguimiento_rezago LIKE 'trimestre'");
        if ($chk && $chk->rowCount() === 0) {
            $pdo->exec(
                'ALTER TABLE seguimiento_rezago ADD COLUMN trimestre TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER fecha'
            );
        }
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec(
            "ALTER TABLE seguimiento_rezago MODIFY material ENUM('Si','No','No aplica') NOT NULL DEFAULT 'Si'"
        );
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec(
            "ALTER TABLE seguimiento_rezago MODIFY tarea ENUM('Si','No','No aplica') NOT NULL DEFAULT 'Si'"
        );
    } catch (Throwable $e) {
    }
}

function seguimiento_rezago_ensure_table(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS seguimiento_rezago (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      alumno_id BIGINT UNSIGNED NOT NULL,
      escuela_code VARCHAR(32) NOT NULL,
      fecha DATE NOT NULL,
      trimestre TINYINT UNSIGNED NOT NULL DEFAULT 1,
      trabajo ENUM('Si','No') NOT NULL DEFAULT 'Si',
      material ENUM('Si','No','No aplica') NOT NULL DEFAULT 'Si',
      tarea ENUM('Si','No','No aplica') NOT NULL DEFAULT 'Si',
      observaciones TEXT NULL,
      docente_nombre VARCHAR(255) NULL,
      username VARCHAR(64) NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      KEY idx_rezago_alumno_fecha (escuela_code, alumno_id, fecha),
      KEY idx_rezago_alumno_trim (escuela_code, alumno_id, trimestre),
      KEY idx_rezago_alumno (alumno_id, escuela_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    seguimiento_rezago_migrate_schema($pdo);
}

/** Últimos registros del alumno (más recientes primero). */
function seguimiento_rezago_fetch_ultimos(PDO $pdo, string $escuela_code, int $alumno_id, int $limit = 5): array {
    if ($escuela_code === '' || $alumno_id <= 0) {
        return [];
    }
    try {
        seguimiento_rezago_ensure_table($pdo);
        $lim = max(1, min(50, $limit));
        $st = $pdo->prepare(
            "SELECT id, fecha, trimestre, trabajo, material, tarea, observaciones, created_at
             FROM seguimiento_rezago
             WHERE escuela_code = :esc AND alumno_id = :aid
             ORDER BY fecha DESC, id DESC
             LIMIT {$lim}"
        );
        $st->execute([':esc' => $escuela_code, ':aid' => $alumno_id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function seguimiento_rezago_insert_fila(
    PDO $pdo,
    int $alumno_id,
    string $escuela_code,
    string $fechaYmd,
    int $trimestre,
    string $trabajo,
    string $material,
    string $tarea,
    string $observaciones,
    string $docente_nombre,
    string $username
): bool {
    if ($alumno_id <= 0 || $escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaYmd)) {
        return false;
    }
    if ($trimestre < 1 || $trimestre > 3) {
        return false;
    }
    try {
        seguimiento_rezago_ensure_table($pdo);
        $st = $pdo->prepare(
            'INSERT INTO seguimiento_rezago (alumno_id, escuela_code, fecha, trimestre, trabajo, material, tarea, observaciones, docente_nombre, username)
             VALUES (:aid, :esc, :fec, :tri, :tr, :mat, :tar, :obs, :doc, :usr)'
        );
        return $st->execute([
            ':aid' => $alumno_id,
            ':esc' => $escuela_code,
            ':fec' => $fechaYmd,
            ':tri' => $trimestre,
            ':tr' => seguimiento_rezago_si_no($trabajo),
            ':mat' => seguimiento_rezago_normalizar_tres($material),
            ':tar' => seguimiento_rezago_normalizar_tres($tarea),
            ':obs' => $observaciones !== '' ? $observaciones : null,
            ':doc' => $docente_nombre !== '' ? $docente_nombre : null,
            ':usr' => $username !== '' ? $username : null,
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

/** Cuenta "No" solo en ítems evaluables (material/tarea con «No aplica» no cuentan). */
function seguimiento_rezago_contar_nos_periodo(
    PDO $pdo,
    string $escuela_code,
    int $alumno_id,
    int $trimestre,
    string $d_ini,
    string $d_fin
): int {
    if ($escuela_code === '' || $alumno_id <= 0 || $trimestre < 1 || $trimestre > 3
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d_fin)) {
        return 0;
    }
    if ($d_ini > $d_fin) {
        return 0;
    }
    try {
        seguimiento_rezago_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT trabajo, material, tarea FROM seguimiento_rezago
             WHERE escuela_code = :esc AND alumno_id = :aid AND trimestre = :tri
               AND fecha >= :i AND fecha <= :f'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':aid' => $alumno_id,
            ':tri' => $trimestre,
            ':i' => $d_ini,
            ':f' => $d_fin,
        ]);
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (($r['trabajo'] ?? '') === 'No') {
                $n++;
            }
            $mat = (string)($r['material'] ?? '');
            if ($mat !== 'No aplica' && $mat === 'No') {
                $n++;
            }
            $tar = (string)($r['tarea'] ?? '');
            if ($tar !== 'No aplica' && $tar === 'No') {
                $n++;
            }
        }
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * Rango [inicio, fin] como fechas Y-m-d intersectado con el periodo escolar del trimestre.
 *
 * @return array{0:string,1:string}|null
 */
function seguimiento_rezago_intersectar_rango(string $f_ini_p, string $f_fin_p, string $r_ini, string $r_fin): ?array {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini_p) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin_p)
        || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $r_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $r_fin)) {
        return null;
    }
    $a = max($f_ini_p, $r_ini);
    $b = min($f_fin_p, $r_fin);
    if ($a > $b) {
        return null;
    }
    return [$a, $b];
}

/**
 * @return array{
 *   total_sesiones:int,
 *   faltas_tarea_mes:int,
 *   faltas_material_mes:int,
 *   nos_ultima_semana:int,
 *   nos_ultimo_mes:int,
 *   cumplimiento_pct:?float,
 *   cumplimiento_items:int
 * }
 */
function seguimiento_rezago_resumen_expediente(
    PDO $pdo,
    string $escuela_code,
    int $alumno_id,
    int $trimestre_sigae,
    string $periodo_f_ini,
    string $periodo_f_fin
): array {
    $empty = [
        'total_sesiones' => 0,
        'faltas_tarea_mes' => 0,
        'faltas_material_mes' => 0,
        'nos_ultima_semana' => 0,
        'nos_ultimo_mes' => 0,
        'cumplimiento_pct' => null,
        'cumplimiento_items' => 0,
    ];
    if ($escuela_code === '' || $alumno_id <= 0 || $trimestre_sigae < 1 || $trimestre_sigae > 3) {
        return $empty;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodo_f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodo_f_fin)) {
        return $empty;
    }
    try {
        seguimiento_rezago_ensure_table($pdo);
        $stAll = $pdo->prepare(
            'SELECT COUNT(*) FROM seguimiento_rezago
             WHERE escuela_code = :esc AND alumno_id = :aid AND trimestre = :tri
               AND fecha >= :fi AND fecha <= :ff'
        );
        $stAll->execute([
            ':esc' => $escuela_code,
            ':aid' => $alumno_id,
            ':tri' => $trimestre_sigae,
            ':fi' => $periodo_f_ini,
            ':ff' => $periodo_f_fin,
        ]);
        $total = (int)$stAll->fetchColumn();

        $hoy = date('Y-m-d');
        $ini7 = date('Y-m-d', strtotime('-7 days'));
        $ini30 = date('Y-m-d', strtotime('-30 days'));

        $r7 = seguimiento_rezago_intersectar_rango($periodo_f_ini, $periodo_f_fin, $ini7, $hoy);
        $r30 = seguimiento_rezago_intersectar_rango($periodo_f_ini, $periodo_f_fin, $ini30, $hoy);
        $r30t = seguimiento_rezago_intersectar_rango($periodo_f_ini, $periodo_f_fin, $ini30, $hoy);

        $ft = 0;
        $fm = 0;
        if ($r30t !== null) {
            [$t_i, $t_f] = $r30t;
            $stT = $pdo->prepare(
                'SELECT COUNT(*) FROM seguimiento_rezago
                 WHERE escuela_code = :esc AND alumno_id = :aid AND trimestre = :tri
                   AND fecha >= :i AND fecha <= :f AND tarea = \'No\''
            );
            $stT->execute([
                ':esc' => $escuela_code,
                ':aid' => $alumno_id,
                ':tri' => $trimestre_sigae,
                ':i' => $t_i,
                ':f' => $t_f,
            ]);
            $ft = (int)$stT->fetchColumn();

            $stM = $pdo->prepare(
                'SELECT COUNT(*) FROM seguimiento_rezago
                 WHERE escuela_code = :esc AND alumno_id = :aid AND trimestre = :tri
                   AND fecha >= :i AND fecha <= :f AND material = \'No\''
            );
            $stM->execute([
                ':esc' => $escuela_code,
                ':aid' => $alumno_id,
                ':tri' => $trimestre_sigae,
                ':i' => $t_i,
                ':f' => $t_f,
            ]);
            $fm = (int)$stM->fetchColumn();
        }

        $nw = ($r7 !== null)
            ? seguimiento_rezago_contar_nos_periodo($pdo, $escuela_code, $alumno_id, $trimestre_sigae, $r7[0], $r7[1])
            : 0;
        $nm = ($r30 !== null)
            ? seguimiento_rezago_contar_nos_periodo($pdo, $escuela_code, $alumno_id, $trimestre_sigae, $r30[0], $r30[1])
            : 0;

        $cumpl_items = 0;
        $cumpl_si = 0;
        $stC = $pdo->prepare(
            'SELECT trabajo, material, tarea FROM seguimiento_rezago
             WHERE escuela_code = :esc AND alumno_id = :aid AND trimestre = :tri
               AND fecha >= :fi AND fecha <= :ff'
        );
        $stC->execute([
            ':esc' => $escuela_code,
            ':aid' => $alumno_id,
            ':tri' => $trimestre_sigae,
            ':fi' => $periodo_f_ini,
            ':ff' => $periodo_f_fin,
        ]);
        foreach ($stC->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tr = (string)($row['trabajo'] ?? '');
            if ($tr === 'Si' || $tr === 'No') {
                $cumpl_items++;
                if ($tr === 'Si') {
                    $cumpl_si++;
                }
            }
            $mat = (string)($row['material'] ?? '');
            if ($mat !== 'No aplica') {
                $cumpl_items++;
                if ($mat === 'Si') {
                    $cumpl_si++;
                }
            }
            $tar = (string)($row['tarea'] ?? '');
            if ($tar !== 'No aplica') {
                $cumpl_items++;
                if ($tar === 'Si') {
                    $cumpl_si++;
                }
            }
        }
        $cumpl_pct = ($cumpl_items > 0) ? round(($cumpl_si / $cumpl_items) * 100, 1) : null;

        return [
            'total_sesiones' => $total,
            'faltas_tarea_mes' => $ft,
            'faltas_material_mes' => $fm,
            'nos_ultima_semana' => $nw,
            'nos_ultimo_mes' => $nm,
            'cumplimiento_pct' => $cumpl_pct,
            'cumplimiento_items' => $cumpl_items,
        ];
    } catch (Throwable $e) {
        return $empty;
    }
}

/**
 * Panel admin — estadísticas (solo lectura, sin POST).
 */
function admin_stats_rezago_semaforo(array $rz): string {
    $nw = (int)($rz['nos_ultima_semana'] ?? 0);
    $nm = (int)($rz['nos_ultimo_mes'] ?? 0);
    if ($nw >= 3 || $nm >= 5) {
        return 'rojo';
    }
    if ($nw >= 1 || $nm >= 1) {
        return 'amarillo';
    }
    return 'verde';
}

/**
 * @return array{ok:bool,text?:string,msg?:string,raw?:string}
 */
function sigae_ia360_call_gemini(string $fullPrompt): array {
    $api_key = 'AIzaSyDbN43j0Zu5wdSqLb_kWhS-I4DKpBo46HI';
    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent?key=' . $api_key;
    $data = [
        'contents' => [
            ['parts' => [['text' => $fullPrompt]]],
        ],
    ];
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['ok' => false, 'msg' => 'No se pudo serializar la petición a Gemini.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'msg' => 'cURL no está habilitado en este servidor PHP.'];
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'msg' => 'No se pudo inicializar cURL.'];
    }
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'x-goog-api-client: genai-js/1.0.0',
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $raw = curl_exec($ch);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($curlErrno !== 0) {
        error_log('[SIGAE Gemini] cURL errno=' . $curlErrno . ' error=' . $curlError);
        return ['ok' => false, 'msg' => 'Error de conexión: ' . $curlError];
    }
    if ($raw === false || $raw === '') {
        error_log('[SIGAE Gemini] Cuerpo vacío HTTP=' . $httpCode);
        return ['ok' => false, 'msg' => 'No hubo respuesta del servicio Gemini (cuerpo vacío o tiempo agotado).'];
    }
    if ($httpCode !== 200) {
        error_log('[SIGAE Gemini] HTTP ' . $httpCode . ' cuerpo completo: ' . $raw);
    }
    $dec = json_decode($raw, true);
    if (!is_array($dec)) {
        error_log('[SIGAE Gemini] JSON inválido HTTP=' . $httpCode . ' cuerpo completo: ' . $raw);
        return ['ok' => false, 'msg' => 'Respuesta JSON inválida de Gemini.', 'raw' => $raw];
    }
    if (!empty($dec['error']['message'])) {
        error_log('[SIGAE Gemini] Error API HTTP=' . $httpCode . ' cuerpo completo: ' . $raw);
        return ['ok' => false, 'msg' => (string)$dec['error']['message'], 'raw' => $raw];
    }
    $parts = $dec['candidates'][0]['content']['parts'] ?? null;
    if (!is_array($parts)) {
        error_log('[SIGAE Gemini] Formato inesperado HTTP=' . $httpCode . ' cuerpo completo: ' . $raw);
        return ['ok' => false, 'msg' => 'Formato de respuesta inesperado.', 'raw' => $raw];
    }
    $text = '';
    foreach ($parts as $p) {
        if (isset($p['text'])) {
            $text .= (string)$p['text'];
        }
    }
    $text = trim($text);
    if ($text === '') {
        error_log('[SIGAE Gemini] Texto vacío HTTP=' . $httpCode . ' cuerpo completo: ' . $raw);
        return ['ok' => false, 'msg' => 'La IA devolvió texto vacío.', 'raw' => $raw];
    }
    return ['ok' => true, 'text' => $text];
}

/**
 * Recolección multidimensional para análisis 360° (texto plano para el prompt).
 */
function sigae_ia360_recolectar_datos(
    PDO $pdo,
    string $escuela_code,
    int $alumno_id,
    string $student_sid,
    string $grado,
    string $grupo,
    int $trimestre_num,
    string $f_ini,
    string $f_fin,
    string $nombre_alumno,
    string $materia_contexto
): string {
    $trimestre_num = ($trimestre_num >= 1 && $trimestre_num <= 3) ? $trimestre_num : 1;
    $gid = ($escuela_code !== '') ? asistencias_resolve_grupo_id($escuela_code, $grado, $grupo) : null;
    $bloques = [];

    $bloques[] = '=== IDENTIFICACIÓN ===';
    $bloques[] = 'Nombre: ' . $nombre_alumno;
    $bloques[] = 'Grado y grupo: ' . $grado . '° ' . $grupo;
    $bloques[] = 'Materia de contexto (expediente): ' . ($materia_contexto !== '' ? $materia_contexto : '—');
    $bloques[] = 'Trimestre SIGAE: ' . $trimestre_num;
    $bloques[] = 'Rango de fechas del periodo: ' . $f_ini . ' a ' . $f_fin;

    // Rendimiento académico
    $promedios_materia = [];
    $calif_recientes = [];
    $reprobadas = [];
    if ($gid !== null && $gid > 0 && $alumno_id > 0) {
        try {
            $st = $pdo->prepare(
                'SELECT cp.materia, AVG(CAST(cc.valor AS DECIMAL(10,4))) AS promedio
                 FROM calif_calificaciones cc
                 INNER JOIN calif_periodos cp ON cp.id = cc.periodo_id
                 WHERE cp.grupo_id = :g AND cc.alumno_id = :a AND cp.ciclo_escolar = \'\'
                   AND cp.periodo_num = :tn
                   AND cc.valor IS NOT NULL AND TRIM(CAST(cc.valor AS CHAR)) <> \'\'
                 GROUP BY cp.materia
                 ORDER BY cp.materia ASC'
            );
            $st->execute([':g' => $gid, ':a' => $alumno_id, ':tn' => $trimestre_num]);
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $mat = trim((string)($r['materia'] ?? ''));
                if ($mat === '') {
                    continue;
                }
                $pr = round((float)($r['promedio'] ?? 0), 2);
                $promedios_materia[] = $mat . ': ' . $pr;
                if ($pr < 6.0) {
                    $reprobadas[] = $mat . ' (promedio periodo ' . $trimestre_num . ': ' . $pr . ')';
                }
            }
        } catch (Throwable $e) {
            $promedios_materia[] = '(Error al leer calificaciones por materia.)';
        }
        try {
            $st2 = $pdo->prepare(
                'SELECT cp.materia, ca.nombre AS actividad, ca.fecha_actividad, cc.valor
                 FROM calif_calificaciones cc
                 INNER JOIN calif_actividades ca ON ca.id = cc.actividad_id
                 INNER JOIN calif_periodos cp ON cp.id = cc.periodo_id
                 WHERE cp.grupo_id = :g AND cc.alumno_id = :a AND cp.ciclo_escolar = \'\'
                   AND cc.valor IS NOT NULL AND TRIM(CAST(cc.valor AS CHAR)) <> \'\'
                 ORDER BY ca.fecha_actividad DESC, ca.id DESC, cc.id DESC
                 LIMIT 25'
            );
            $st2->execute([':g' => $gid, ':a' => $alumno_id]);
            while ($r = $st2->fetch(PDO::FETCH_ASSOC)) {
                $fd = (string)($r['fecha_actividad'] ?? '');
                $calif_recientes[] = trim((string)($r['materia'] ?? '')) . ' | ' . trim((string)($r['actividad'] ?? ''))
                    . ' | fecha ' . ($fd !== '' ? $fd : '—') . ' | calificación ' . (string)($r['valor'] ?? '');
            }
        } catch (Throwable $e) {
            $calif_recientes[] = '(Error al leer calificaciones recientes.)';
        }
    }
    $bloques[] = '';
    $bloques[] = '=== RENDIMIENTO ACADÉMICO ===';
    if ($promedios_materia) {
        $bloques[] = 'Promedio por materia (trimestre ' . $trimestre_num . '): ' . implode('; ', $promedios_materia);
        $nums = [];
        foreach ($promedios_materia as $line) {
            if (preg_match('/:\s*([0-9]+(?:\.[0-9]+)?)\s*$/', $line, $m)) {
                $nums[] = (float)$m[1];
            }
        }
        $bloques[] = 'Promedio general (media de materias con datos en el trimestre): '
            . ($nums ? (string)round(array_sum($nums) / count($nums), 2) : '—');
    } else {
        $bloques[] = 'Sin promedios por materia registrados en el trimestre (o grupo no resuelto).';
    }
    $bloques[] = 'Materias reprobadas (promedio trimestral < 6): ' . ($reprobadas ? implode('; ', $reprobadas) : 'Ninguna detectada con datos.');
    $bloques[] = 'Calificaciones recientes (actividades): ' . ($calif_recientes ? implode("\n", $calif_recientes) : 'Sin registros.');

    // Asistencia: Asistencia | Falta | Retardo (minutos opcionales en BD)
    $bloques[] = '';
    $bloques[] = '=== ASISTENCIA ===';
    if ($gid !== null && $gid > 0 && $alumno_id > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        try {
            asistencias_ensure_table($pdo);
            $stA = $pdo->prepare(
                'SELECT COUNT(*) AS n,
                        SUM(estado = \'Asistencia\') AS a,
                        SUM(estado = \'Falta\') AS f,
                        SUM(estado = \'Retardo\') AS r
                 FROM asistencias
                 WHERE escuela_code = :e AND grupo_id = :g AND alumno_id = :a
                   AND fecha >= :fi AND fecha <= :ff'
            );
            $stA->execute([
                ':e' => $escuela_code,
                ':g' => $gid,
                ':a' => $alumno_id,
                ':fi' => $f_ini,
                ':ff' => $f_fin,
            ]);
            $ra = $stA->fetch(PDO::FETCH_ASSOC);
            $n = (int)($ra['n'] ?? 0);
            $a = (int)($ra['a'] ?? 0);
            $f = (int)($ra['f'] ?? 0);
            $r = (int)($ra['r'] ?? 0);
            if ($n > 0) {
                $bloques[] = 'Marcaciones en el periodo (todas las materias del grupo): ' . $n . ' registros.';
                $bloques[] = 'Asistencias: ' . $a . ' (' . round(($a / $n) * 100, 1) . '%).';
                $bloques[] = 'Faltas: ' . $f . ' (' . round(($f / $n) * 100, 1) . '%).';
                $bloques[] = 'Retardos: ' . $r . ' (' . round(($r / $n) * 100, 1) . '%; no equivalen a falta).';
            } else {
                $bloques[] = 'Sin registros de asistencia en el rango (todas las materias).';
            }
        } catch (Throwable $e) {
            $bloques[] = 'No se pudo leer asistencia.';
        }
    } else {
        $bloques[] = 'Sin datos de asistencia (grupo no resuelto o fechas inválidas).';
    }

    // Bitácora completa (observaciones y pasos)
    $bloques[] = '';
    $bloques[] = '=== HISTORIAL CONDUCTUAL (BITÁCORAS) ===';
    $histAid = $alumno_id > 0 ? $alumno_id : null;
    $rowsB = db_fetch_history('bitacora', $student_sid, null, $histAid);
    $alertas_prev = [];
    if (is_array($rowsB)) {
        $rowsB = array_slice($rowsB, 0, 120);
        $idx = 0;
        foreach ($rowsB as $row) {
            $idx++;
            $fr = (string)($row['fecha_registro'] ?? '');
            $tipo = trim((string)($row['tipo'] ?? ''));
            $cat = trim((string)($row['categoria'] ?? ''));
            $grav = trim((string)($row['gravedad'] ?? ''));
            $obs = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string)($row['observaciones'] ?? ''))));
            $pas = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n"], ' ', (string)($row['pasos'] ?? ''))));
            if (function_exists('mb_substr')) {
                if (mb_strlen($obs) > 1200) {
                    $obs = mb_substr($obs, 0, 1197) . '…';
                }
                if (mb_strlen($pas) > 800) {
                    $pas = mb_substr($pas, 0, 797) . '…';
                }
            } else {
                $obs = strlen($obs) > 1200 ? substr($obs, 0, 1197) . '…' : $obs;
                $pas = strlen($pas) > 800 ? substr($pas, 0, 797) . '…' : $pas;
            }
            $bloques[] = '— Registro #' . $idx . ' | ' . $fr . ' | tipo: ' . ($tipo !== '' ? $tipo : '—') . ' | categoría: ' . ($cat !== '' ? $cat : '—') . ' | gravedad: ' . ($grav !== '' ? $grav : '—');
            $bloques[] = '  Observaciones: ' . ($obs !== '' ? $obs : '—');
            $bloques[] = '  Pasos a seguir: ' . ($pas !== '' ? $pas : '—');
            $tl = strtolower($tipo . ' ' . $cat . ' ' . $grav);
            if (strpos($tl, 'análisis') !== false || strpos($tl, 'analisis') !== false || strpos($tl, 'alerta') !== false
                || strpos($tl, 'alta') !== false || strpos($tl, 'grave') !== false || strpos($tl, 'canaliz') !== false) {
                $alertas_prev[] = $fr . ': [' . $tipo . '] ' . ($cat !== '' ? $cat : '') . ' / ' . ($grav !== '' ? $grav : '');
            }
        }
    } else {
        $bloques[] = 'No se pudo leer la bitácora desde MySQL.';
    }

    // Contexto: rezago / semáforo y alertas
    $bloques[] = '';
    $bloques[] = '=== CONTEXTO (REZAGO / SEGUIMIENTO) ===';
    if ($escuela_code !== '' && $alumno_id > 0) {
        $rz = seguimiento_rezago_resumen_expediente($pdo, $escuela_code, $alumno_id, $trimestre_num, $f_ini, $f_fin);
        $sem = admin_stats_rezago_semaforo($rz);
        $bloques[] = 'Nivel de atención (semáforo seguimiento de rezago en el periodo): ' . $sem
            . ' (índices: incumplimientos recientes en trabajo/material/tarea según tabla seguimiento_rezago).';
        $bloques[] = 'Detalle rezago: sesiones registradas=' . (int)($rz['total_sesiones'] ?? 0)
            . '; cumplimiento aprox.=' . ($rz['cumplimiento_pct'] !== null ? (string)$rz['cumplimiento_pct'] . '%' : '—')
            . '; ítems evaluados=' . (int)($rz['cumplimiento_items'] ?? 0)
            . '; faltas tarea (ventana ~30 d): ' . (int)($rz['faltas_tarea_mes'] ?? 0)
            . '; faltas material (ventana ~30 d): ' . (int)($rz['faltas_material_mes'] ?? 0);
    } else {
        $bloques[] = 'Sin datos de seguimiento de rezago.';
    }
    $bloques[] = '';
    $bloques[] = '=== ALERTAS / ANTECEDENTES RELEVANTES (resumen) ===';
    $bloques[] = $alertas_prev ? implode("\n", array_slice($alertas_prev, 0, 25)) : 'Sin alertas explícitas detectadas en metadatos de bitácora (revisar texto completo arriba).';

    return implode("\n", $bloques);
}

function sigae_ia360_build_manual_copy_pack(string $datosTexto, string $materia, string $nombreAlumno): string {
    $mat = trim($materia) !== '' ? trim($materia) : 'la asignatura del expediente';
    $nom = trim($nombreAlumno) !== '' ? trim($nombreAlumno) : 'el alumno';
    $bloques = [
        '=== COPIAR TODO EL BLOQUE SIGUIENTE EN GEMINI, CHATGPT U OTRA IA ===',
        '',
        'Actúa como docente de secundaria con experiencia en seguimiento escolar. Analiza el desempeño de ' . $nom . ' exclusivamente en la asignatura de ' . $mat . '. Evalúa bitácora, asistencia, seguimiento y calificaciones usando únicamente la información proporcionada.',
        '',
        'Redacta desde el punto de vista del docente que conoce a su grupo y a sus alumnos, con un tono claro, humano, profesional y natural. No inventes datos, no exageres conclusiones y no hagas diagnósticos médicos, clínicos o psicológicos. Si faltan elementos, señálalo brevemente.',
        '',
        '[DATOS]',
        $datosTexto,
        '',
        'Además:',
        '- relaciona asistencia, rendimiento y conducta solo si los datos realmente lo permiten;',
        '- prioriza la asignatura indicada y solo menciona otras materias si es necesario;',
        '- identifica puntos fuertes del alumno cuando los datos lo permitan;',
        '- señala áreas de oportunidad concretas y observables;',
        '- distingue si la principal dificultad se ubica más en lo académico, conductual o en el seguimiento escolar;',
        '- propone acciones breves, realistas y útiles para el trabajo docente;',
        '- evita lenguaje robótico, rebuscado o demasiado institucional;',
        '- no repitas los datos tal como vienen; interprétalos.',
        '',
        'Entrega la respuesta en este formato exacto:',
        '',
        'Análisis de asistencia:',
        '[máximo 4 líneas]',
        '',
        'Situación académica:',
        '[máximo 5 líneas]',
        '',
        'Diagnóstico conductual:',
        '[máximo 4 líneas]',
        '',
        'Puntos fuertes del alumno:',
        '[máximo 3 líneas]',
        '',
        'Áreas de oportunidad:',
        '[máximo 3 líneas]',
        '',
        'Sugerencias del docente:',
        '[máximo 5 líneas]',
        '',
        'Línea para expediente:',
        '[1 o 2 líneas, breve y formal]',
        '',
        'Línea para acta de acuerdos:',
        '[1 línea]',
    ];
    return implode("\n", $bloques);
}

function sigae_ia360_build_super_prompt(string $datosTexto, string $materiaEtiqueta = ''): string {
    $matLine = trim($materiaEtiqueta) !== '' ? trim($materiaEtiqueta) : 'la asignatura registrada en el expediente';
    $intro = implode("\n", [
        'Actúa como docente de secundaria con experiencia en seguimiento escolar. Analiza el desempeño del alumno exclusivamente en la asignatura de ' . $matLine . '. Evalúa bitácora, asistencia, seguimiento y calificaciones usando únicamente la información proporcionada.',
        '',
        'Redacta desde el punto de vista del docente que conoce a su grupo y a sus alumnos, con un tono claro, humano, profesional y natural. No inventes datos, no exageres conclusiones y no hagas diagnósticos médicos, clínicos o psicológicos. Si faltan elementos, señálalo brevemente.',
        '',
        '[DATOS]',
    ]);
    $cierre = implode("\n", [
        '',
        'Además:',
        '- relaciona asistencia, rendimiento y conducta solo si los datos realmente lo permiten;',
        '- prioriza la asignatura indicada y solo menciona otras materias si es necesario;',
        '- identifica puntos fuertes del alumno cuando los datos lo permitan;',
        '- señala áreas de oportunidad concretas y observables;',
        '- distingue si la principal dificultad se ubica más en lo académico, conductual o en el seguimiento escolar;',
        '- propone acciones breves, realistas y útiles para el trabajo docente;',
        '- evita lenguaje robótico, rebuscado o demasiado institucional;',
        '- no repitas los datos tal como vienen; interprétalos.',
        '',
        'Entrega la respuesta en este formato exacto:',
        '',
        'Análisis de asistencia:',
        '[máximo 4 líneas]',
        '',
        'Situación académica:',
        '[máximo 5 líneas]',
        '',
        'Diagnóstico conductual:',
        '[máximo 4 líneas]',
        '',
        'Puntos fuertes del alumno:',
        '[máximo 3 líneas]',
        '',
        'Áreas de oportunidad:',
        '[máximo 3 líneas]',
        '',
        'Sugerencias del docente:',
        '[máximo 5 líneas]',
        '',
        'Línea para expediente:',
        '[1 o 2 líneas, breve y formal]',
        '',
        'Línea para acta de acuerdos:',
        '[1 línea]',
    ]);
    return $intro . "\n" . $datosTexto . $cierre;
}

function admin_stats_count_incidencias_escuela(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): int {
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 0;
    }
    try {
        br_ensure_schema($pdo);
        $n = 0;
        foreach (['bitacoras', 'reportes'] as $tbl) {
            $st = $pdo->prepare(
                "SELECT COUNT(*) FROM `{$tbl}` WHERE escuela_code = :e AND estado_registro = 'activo'
                 AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f"
            );
            $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
            $n += (int)$st->fetchColumn();
        }
        return $n;
    } catch (Throwable $e) {
        return 0;
    }
}

function admin_stats_count_bitacoras_escuela(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): int {
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return 0;
    }
    try {
        br_ensure_schema($pdo);
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM bitacoras WHERE escuela_code = :e AND estado_registro = 'activo'
             AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f"
        );
        $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * @return array<int,int> alumno_id => registros en bitácora (periodo)
 */
function admin_stats_bitacora_map_alumno(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): array {
    $map = [];
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return $map;
    }
    try {
        br_ensure_schema($pdo);
        $add = static function (array &$m, int $aid, int $c): void {
            if ($aid <= 0 || $c <= 0) {
                return;
            }
            $m[$aid] = ($m[$aid] ?? 0) + $c;
        };
        $st = $pdo->prepare(
            "SELECT alumno_id, COUNT(*) AS c FROM bitacoras WHERE escuela_code = :e AND estado_registro = 'activo'
             AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f AND alumno_id > 0 GROUP BY alumno_id"
        );
        $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $add($map, (int)($r['alumno_id'] ?? 0), (int)($r['c'] ?? 0));
        }
        $st2 = $pdo->prepare(
            "SELECT codigo_alumno_app, COUNT(*) AS c FROM bitacoras WHERE escuela_code = :e AND estado_registro = 'activo'
             AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f
             AND (alumno_id IS NULL OR alumno_id = 0) AND codigo_alumno_app <> '' GROUP BY codigo_alumno_app"
        );
        $st2->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
        foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sid = trim((string)($r['codigo_alumno_app'] ?? ''));
            if ($sid !== '' && ctype_digit($sid)) {
                $add($map, (int)$sid, (int)($r['c'] ?? 0));
            }
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * @return array<int,int> alumno_id => total incidencias (bitácora + reporte)
 */
function admin_stats_incidencias_map_alumno(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): array {
    $map = [];
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return $map;
    }
    try {
        br_ensure_schema($pdo);
        $add = static function (array &$m, int $aid, int $c): void {
            if ($aid <= 0 || $c <= 0) {
                return;
            }
            $m[$aid] = ($m[$aid] ?? 0) + $c;
        };
        foreach (['bitacoras', 'reportes'] as $tbl) {
            $st = $pdo->prepare(
                "SELECT alumno_id, COUNT(*) AS c FROM `{$tbl}` WHERE escuela_code = :e AND estado_registro = 'activo'
                 AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f AND alumno_id > 0 GROUP BY alumno_id"
            );
            $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $add($map, (int)($r['alumno_id'] ?? 0), (int)($r['c'] ?? 0));
            }
            $st2 = $pdo->prepare(
                "SELECT codigo_alumno_app, COUNT(*) AS c FROM `{$tbl}` WHERE escuela_code = :e AND estado_registro = 'activo'
                 AND DATE(fecha_registro) >= :i AND DATE(fecha_registro) <= :f
                 AND (alumno_id IS NULL OR alumno_id = 0) AND codigo_alumno_app <> '' GROUP BY codigo_alumno_app"
            );
            $st2->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
            foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $sid = trim((string)($r['codigo_alumno_app'] ?? ''));
                if ($sid !== '' && ctype_digit($sid)) {
                    $add($map, (int)$sid, (int)($r['c'] ?? 0));
                }
            }
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array<int, array{faltas:int, asistencias:int, retardos:int}> */
function admin_stats_asistencia_map_alumno(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): array {
    $map = [];
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return $map;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT alumno_id,
                    SUM(estado = \'Falta\') AS f,
                    SUM(estado = \'Asistencia\') AS a,
                    SUM(estado = \'Retardo\') AS r
             FROM asistencias
             WHERE escuela_code = :e AND fecha >= :i AND fecha <= :f
             GROUP BY alumno_id'
        );
        $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $aid = (int)($r['alumno_id'] ?? 0);
            if ($aid > 0) {
                $map[$aid] = [
                    'faltas' => (int)($r['f'] ?? 0),
                    'asistencias' => (int)($r['a'] ?? 0),
                    'retardos' => (int)($r['r'] ?? 0),
                ];
            }
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

function admin_stats_asistencia_pct_grupo(PDO $pdo, string $escuela_code, int $grupo_id, string $f_ini, string $f_fin): ?float {
    if ($escuela_code === '' || $grupo_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return null;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT SUM(estado = \'Asistencia\') AS a, SUM(estado = \'Falta\') AS f, SUM(estado = \'Retardo\') AS r
             FROM asistencias
             WHERE escuela_code = :e AND grupo_id = :gid AND fecha >= :i AND fecha <= :f'
        );
        $st->execute([':e' => $escuela_code, ':gid' => $grupo_id, ':i' => $f_ini, ':f' => $f_fin]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        $a = (int)($r['a'] ?? 0);
        $f = (int)($r['f'] ?? 0);
        $rr = (int)($r['r'] ?? 0);
        $t = $a + $f + $rr;
        if ($t <= 0) {
            return null;
        }
        return round((($a + $rr) / $t) * 100, 1);
    } catch (Throwable $e) {
        return null;
    }
}

function admin_stats_asistencia_pct_escuela(PDO $pdo, string $escuela_code, string $f_ini, string $f_fin): ?float {
    if ($escuela_code === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        return null;
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT SUM(estado = \'Asistencia\') AS a, SUM(estado = \'Falta\') AS f, SUM(estado = \'Retardo\') AS r
             FROM asistencias
             WHERE escuela_code = :e AND fecha >= :i AND fecha <= :f'
        );
        $st->execute([':e' => $escuela_code, ':i' => $f_ini, ':f' => $f_fin]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        $a = (int)($r['a'] ?? 0);
        $f = (int)($r['f'] ?? 0);
        $rr = (int)($r['r'] ?? 0);
        $t = $a + $f + $rr;
        if ($t <= 0) {
            return null;
        }
        return round((($a + $rr) / $t) * 100, 1);
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * @return array{
 *   trimestre:int,
 *   periodo_nombre:string,
 *   f_ini:string,
 *   f_fin:string,
 *   kpi_asistencia_pct:?float,
 *   kpi_incidencias:int,
 *   kpi_alumnos_riesgo_rojo:int,
 *   top_riesgo:array<int,array>,
 *   por_grupo:array<int,array>,
 *   alumnos_evaluados:int,
 *   materia_expediente_default:string
 * }
 */
function admin_stats_panel_collect(PDO $pdo, string $escuela_code, int $trimestre): array {
    $out = [
        'trimestre' => max(1, min(3, $trimestre)),
        'periodo_nombre' => '',
        'f_ini' => '',
        'f_fin' => '',
        'kpi_asistencia_pct' => null,
        'kpi_incidencias' => 0,
        'kpi_alumnos_riesgo_rojo' => 0,
        'top_riesgo' => [],
        'por_grupo' => [],
        'alumnos_evaluados' => 0,
        'materia_expediente_default' => 'Historia',
    ];
    if ($escuela_code === '') {
        return $out;
    }
    $tri = max(1, min(3, $trimestre));
    $ctx = sigae_resolve_periodo_escolar($pdo, $escuela_code, 0, $tri);
    $f_ini = (string)($ctx['f_ini'] ?? '');
    $f_fin = (string)($ctx['f_fin'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
        [$f_ini, $f_fin] = eval_trimestre_rango_fechas($tri);
    }
    $out['trimestre'] = (int)($ctx['trimestre'] ?? $tri);
    $out['periodo_nombre'] = (string)($ctx['nombre'] ?? ('Trimestre ' . $out['trimestre']));
    $out['f_ini'] = $f_ini;
    $out['f_fin'] = $f_fin;

    $out['kpi_asistencia_pct'] = admin_stats_asistencia_pct_escuela($pdo, $escuela_code, $f_ini, $f_fin);
    $out['kpi_incidencias'] = admin_stats_count_bitacoras_escuela($pdo, $escuela_code, $f_ini, $f_fin);

    $matDef = 'Historia';
    $mrows = selector_fetch_materias($escuela_code);
    if ($mrows) {
        $n0 = trim((string)($mrows[0]['nombre'] ?? ''));
        if ($n0 !== '') {
            $matDef = $n0;
        }
    }
    $out['materia_expediente_default'] = $matDef;

    $mapF = admin_stats_asistencia_map_alumno($pdo, $escuela_code, $f_ini, $f_fin);
    $mapI = admin_stats_bitacora_map_alumno($pdo, $escuela_code, $f_ini, $f_fin);

    $alumnos = [];
    foreach (admin_fetch_grupos($escuela_code) as $g) {
        $gid = (int)($g['id'] ?? 0);
        if ($gid <= 0) {
            continue;
        }
        $gGrado = trim((string)($g['grado'] ?? ''));
        $gGrupo = trim((string)($g['grupo'] ?? ''));
        foreach (admin_fetch_alumnos($escuela_code, $gid, '') as $a) {
            if (isset($a['activo']) && (int)$a['activo'] !== 1) {
                continue;
            }
            $aid = (int)($a['id'] ?? 0);
            if ($aid <= 0) {
                continue;
            }
            $alumnos[] = [
                'id' => $aid,
                'nombre' => (string)($a['nombre'] ?? ''),
                'grado' => trim((string)($a['grado'] ?? '')) !== '' ? trim((string)($a['grado'] ?? '')) : $gGrado,
                'grupo' => trim((string)($a['grupo'] ?? '')) !== '' ? trim((string)($a['grupo'] ?? '')) : $gGrupo,
                'grupo_id' => $gid,
            ];
        }
    }
    $out['alumnos_evaluados'] = count($alumnos);

    $porG = [];
    foreach (admin_fetch_grupos($escuela_code) as $g) {
        $gid = (int)($g['id'] ?? 0);
        if ($gid <= 0) {
            continue;
        }
        $gd = trim((string)($g['grado'] ?? ''));
        $gp = trim((string)($g['grupo'] ?? ''));
        $label = ($gd !== '' ? $gd . '° ' : '') . 'Grupo ' . ($gp !== '' ? $gp : '?');
        $porG[$gid] = [
            'grupo_id' => $gid,
            'label' => $label,
            'pct_asistencia' => admin_stats_asistencia_pct_grupo($pdo, $escuela_code, $gid, $f_ini, $f_fin),
            'cumpl_sum' => 0.0,
            'cumpl_n' => 0,
            'alertas' => 0,
        ];
    }

    $top = [];
    $rojos = 0;
    foreach ($alumnos as $st) {
        $aid = (int)$st['id'];
        $gid = (int)$st['grupo_id'];
        $rz = seguimiento_rezago_resumen_expediente($pdo, $escuela_code, $aid, $out['trimestre'], $f_ini, $f_fin);
        $sem = admin_stats_rezago_semaforo($rz);
        if ($sem === 'rojo') {
            $rojos++;
        }
        $cump = $rz['cumplimiento_pct'];
        if ($cump !== null && is_numeric($cump) && isset($porG[$gid])) {
            $porG[$gid]['cumpl_sum'] += (float)$cump;
            $porG[$gid]['cumpl_n']++;
        }
        if ($sem === 'rojo' || $sem === 'amarillo') {
            if (isset($porG[$gid])) {
                $porG[$gid]['alertas']++;
            }
        }

        $faltas = (int)($mapF[$aid]['faltas'] ?? 0);
        $inc = (int)($mapI[$aid] ?? 0);
        $pctRez = ($cump !== null && (int)($rz['cumplimiento_items'] ?? 0) > 0)
            ? round(100.0 - (float)$cump, 1)
            : null;

        $riesgoScore = ($sem === 'rojo' ? 400 : ($sem === 'amarillo' ? 200 : 0))
            + (int)min(100, (float)($pctRez ?? 0) * 2)
            + min(80, $faltas * 4)
            + min(60, $inc * 6);

        $top[] = [
            'id' => $aid,
            'nombre' => $st['nombre'],
            'grado' => (string)$st['grado'],
            'grupo' => (string)$st['grupo'],
            'grupo_label' => $st['grado'] . '° ' . $st['grupo'],
            'faltas' => $faltas,
            'incidencias' => $inc,
            'pct_rezago' => $pctRez,
            'semaforo' => $sem,
            'riesgo_score' => $riesgoScore,
        ];
    }
    $out['kpi_alumnos_riesgo_rojo'] = $rojos;

    usort($top, static function (array $x, array $y): int {
        return ($y['riesgo_score'] ?? 0) <=> ($x['riesgo_score'] ?? 0);
    });
    $out['top_riesgo'] = array_slice(array_values(array_filter($top, static function (array $r): bool {
        return ($r['riesgo_score'] ?? 0) > 0;
    })), 0, 30);

    $rowsG = [];
    foreach ($porG as $row) {
        $pctC = ($row['cumpl_n'] > 0) ? round($row['cumpl_sum'] / $row['cumpl_n'], 1) : null;
        $pa = $row['pct_asistencia'];
        $aln = (int)$row['alertas'];
        $heat = 'admin-heat-amarillo';
        if ($pa !== null && (float)$pa >= 80 && ($pctC === null || (float)$pctC >= 75) && $aln <= 1) {
            $heat = 'admin-heat-verde';
        }
        if (($pa !== null && (float)$pa < 65) || ($pctC !== null && (float)$pctC < 60) || $aln >= 4) {
            $heat = 'admin-heat-rojo';
        }
        $rowsG[] = [
            'label' => $row['label'],
            'pct_asistencia' => $row['pct_asistencia'],
            'pct_cumplimiento' => $pctC,
            'alertas' => $aln,
            'heat_class' => $heat,
        ];
    }
    usort($rowsG, static function (array $a, array $b): int {
        return strcmp((string)$a['label'], (string)$b['label']);
    });
    $out['por_grupo'] = $rowsG;

    return $out;
}

/**
 * Asistencias docentes — persistencia en MySQL (por escuela, grupo, materia, fecha, alumno).
 * Retardo: minutos_retardo 5|10|15|20|21 (21 = más de 20 min).
 */
function asistencias_ensure_table(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asistencias (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      escuela_code VARCHAR(32) NOT NULL,
      grupo_id INT UNSIGNED NOT NULL,
      grupo_key VARCHAR(16) NOT NULL,
      materia VARCHAR(255) NOT NULL,
      fecha DATE NOT NULL,
      alumno_id BIGINT UNSIGNED NOT NULL,
      estado ENUM('Asistencia','Falta','Retardo') NOT NULL,
      minutos_retardo TINYINT UNSIGNED NULL DEFAULT NULL,
      docente_nombre VARCHAR(255) NULL,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_asist_ctx (grupo_id, fecha, materia, alumno_id),
      KEY idx_asist_lookup (escuela_code, grupo_id, fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
    try {
        $cols = [];
        foreach ($pdo->query('DESCRIBE asistencias')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cols[(string)($r['Field'] ?? '')] = (string)($r['Type'] ?? '');
        }
        if (!isset($cols['minutos_retardo'])) {
            $pdo->exec(
                'ALTER TABLE asistencias ADD COLUMN minutos_retardo TINYINT UNSIGNED NULL DEFAULT NULL AFTER estado'
            );
        }
        $estType = $cols['estado'] ?? '';
        if ($estType !== '' && stripos($estType, 'retardo') === false) {
            $pdo->exec(
                "ALTER TABLE asistencias MODIFY COLUMN estado ENUM('Asistencia','Falta','Retardo') NOT NULL"
            );
        }
    } catch (Throwable $e) {
    }
}

/** Minutos válidos para retardo: 21 significa «más de 20». */
function asistencias_minutos_retardo_validos(): array {
    return [5, 10, 15, 20, 21];
}

/**
 * @param mixed $v Valor legacy (string) o fila ['estado','minutos_retardo']
 * @return array{estado:string,minutos_retardo:?int}
 */
function asistencias_normalizar_fila_mapa($v): array {
    if (is_array($v)) {
        $est = (string)($v['estado'] ?? 'Asistencia');
        $m = $v['minutos_retardo'] ?? null;
        $mi = ($m !== null && $m !== '') ? (int)$m : null;

        return [
            'estado' => in_array($est, ['Asistencia', 'Falta', 'Retardo'], true) ? $est : 'Asistencia',
            'minutos_retardo' => ($mi !== null && $mi > 0) ? $mi : null,
        ];
    }
    $s = (string)$v;

    return [
        'estado' => ($s === 'Falta') ? 'Falta' : (($s === 'Retardo') ? 'Retardo' : 'Asistencia'),
        'minutos_retardo' => null,
    ];
}

function asistencias_etiqueta_corta(string $estado, ?int $minutos_retardo): string {
    if ($estado === 'Falta') {
        return 'F';
    }
    if ($estado === 'Retardo') {
        if ($minutos_retardo === 21) {
            return 'R>20';
        }
        if ($minutos_retardo !== null && $minutos_retardo > 0) {
            return 'R' . (string)$minutos_retardo;
        }

        return 'R';
    }

    return 'A';
}

function asistencias_css_clase_celda(string $estado): string {
    if ($estado === 'Falta') {
        return 'sigae-att-f';
    }
    if ($estado === 'Retardo') {
        return 'sigae-att-r';
    }

    return 'sigae-att-a';
}

function asistencias_resolve_grupo_id(string $escuela_code, string $grado, string $grupo): ?int {
    $gd = trim($grado);
    $gp = trim($grupo);
    if ($escuela_code === '' || $gd === '' || $gp === '') {
        return null;
    }
    $best = null;
    foreach (admin_fetch_grupos($escuela_code) as $g_row) {
        $gg = trim((string)($g_row['grado'] ?? ''));
        $gl = trim((string)($g_row['grupo'] ?? ''));
        if ($gg !== $gd || $gl !== $gp) {
            continue;
        }
        $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
        if ($cid > 0 && ($best === null || $cid < $best)) {
            $best = $cid;
        }
    }
    return $best;
}

function asistencias_fetch_map(string $escuela_code, int $grupo_id, string $materia, string $fecha): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return [];
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT alumno_id, estado, minutos_retardo FROM asistencias WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat AND fecha = :fec'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':fec' => $fecha,
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $aid = (string)$r['alumno_id'];
            $mr = $r['minutos_retardo'] ?? null;
            $out[$aid] = [
                'estado' => (string)($r['estado'] ?? 'Asistencia'),
                'minutos_retardo' => ($mr !== null && $mr !== '') ? (int)$mr : null,
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function asistencias_save_batch(string $escuela_code, int $grupo_id, string $grupo_key, string $materia, string $fecha, array $items, string $docente): bool {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return false;
    }
    $validMin = asistencias_minutos_retardo_validos();
    try {
        asistencias_ensure_table($pdo);
        $stmt = $pdo->prepare(
            'INSERT INTO asistencias (escuela_code, grupo_id, grupo_key, materia, fecha, alumno_id, estado, minutos_retardo, docente_nombre)
             VALUES (:esc, :gid, :gk, :mat, :fec, :aid, :est, :minr, :doc)
             ON DUPLICATE KEY UPDATE estado = VALUES(estado), minutos_retardo = VALUES(minutos_retardo), docente_nombre = VALUES(docente_nombre),
               escuela_code = VALUES(escuela_code), grupo_key = VALUES(grupo_key), updated_at = CURRENT_TIMESTAMP'
        );
        foreach ($items as $alumno_id => $payload) {
            $aid = (int)$alumno_id;
            if ($aid <= 0) {
                continue;
            }
            $row = is_array($payload) ? $payload : ['estado' => $payload, 'minutos_retardo' => null];
            $est = (string)($row['estado'] ?? 'Asistencia');
            if (!in_array($est, ['Asistencia', 'Falta', 'Retardo'], true)) {
                $est = 'Asistencia';
            }
            $minr = null;
            if ($est === 'Retardo') {
                $rawM = $row['minutos_retardo'] ?? null;
                $minr = ($rawM !== null && $rawM !== '') ? (int)$rawM : null;
                if ($minr === null || !in_array($minr, $validMin, true)) {
                    return false;
                }
            }
            $stmt->execute([
                ':esc' => $escuela_code,
                ':gid' => $grupo_id,
                ':gk' => $grupo_key,
                ':mat' => $materia,
                ':fec' => $fecha,
                ':aid' => $aid,
                ':est' => $est,
                ':minr' => $minr,
                ':doc' => $docente !== '' ? $docente : null,
            ]);
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** Filas de alumnos activos del grupo (misma lógica que la vista de asistencia) para PDF. */
function asistencias_student_rows_for_context(string $escuela_code, string $grado, string $grupo, string $materia): array {
    $gd = trim($grado);
    $gp = trim($grupo);
    if ($escuela_code === '') {
        return [];
    }
    $gid = asistencias_resolve_grupo_id($escuela_code, $gd, $gp);
    if ($gid === null) {
        return [];
    }
    $rows = [];
    foreach (admin_fetch_alumnos($escuela_code, $gid, '') as $r) {
        if (isset($r['activo']) && (int)$r['activo'] !== 1) {
            continue;
        }
        $rows[] = [
            'id' => (string)($r['id'] ?? ''),
            'nl' => $r['numero_lista'] ?? '',
            'nombre' => (string)($r['nombre'] ?? ''),
            'grado' => $gd,
            'grupo' => $gp,
            'materia' => $materia,
        ];
    }
    return $rows;
}

/** Normaliza rango de fechas Y-m-d; si faltan o son inválidas usa mes en curso → hoy; si inicio > fin, intercambia. */
function asistencias_resumen_normalize_dates(?string $f_ini, ?string $f_fin): array {
    $a = trim((string)$f_ini);
    $b = trim((string)$f_fin);
    if ($a === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $a)) {
        $a = date('Y-m-01');
    }
    if ($b === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $b)) {
        $b = date('Y-m-d');
    }
    if (strcmp($a, $b) > 0) {
        $t = $a;
        $a = $b;
        $b = $t;
    }
    return [$a, $b];
}

/** Fechas distintas con al menos un registro de asistencia en el rango. */
function asistencias_resumen_fetch_fechas(string $escuela_code, int $grupo_id, string $materia, string $f_ini, string $f_fin): array {
    $pdo = sigae_pdo();
    if (!$pdo || $escuela_code === '' || $grupo_id <= 0 || trim($materia) === '') {
        return [];
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT DISTINCT fecha FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat
               AND fecha BETWEEN :f1 AND :f2
             ORDER BY fecha ASC'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':f1' => $f_ini,
            ':f2' => $f_fin,
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[] = (string)$r['fecha'];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Totales por alumno_id en el rango.
 * @return array<string, array{asistencias:int,faltas:int,retardos:int,total_pases:int}>
 */
function asistencias_resumen_fetch_totales_por_alumno(string $escuela_code, int $grupo_id, string $materia, string $f_ini, string $f_fin): array {
    $pdo = sigae_pdo();
    if (!$pdo || $escuela_code === '' || $grupo_id <= 0 || trim($materia) === '') {
        return [];
    }
    try {
        asistencias_ensure_table($pdo);
        $st = $pdo->prepare(
            'SELECT alumno_id,
                    SUM(estado = \'Asistencia\') AS asistencias,
                    SUM(estado = \'Falta\') AS faltas,
                    SUM(estado = \'Retardo\') AS retardos,
                    COUNT(*) AS total_pases
             FROM asistencias
             WHERE escuela_code = :esc AND grupo_id = :gid AND materia = :mat
               AND fecha BETWEEN :f1 AND :f2
             GROUP BY alumno_id'
        );
        $st->execute([
            ':esc' => $escuela_code,
            ':gid' => $grupo_id,
            ':mat' => $materia,
            ':f1' => $f_ini,
            ':f2' => $f_fin,
        ]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $aid = (string)$r['alumno_id'];
            $out[$aid] = [
                'asistencias' => (int)$r['asistencias'],
                'faltas' => (int)$r['faltas'],
                'retardos' => (int)$r['retardos'],
                'total_pases' => (int)$r['total_pases'],
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * ===== ADMINISTRACIÓN (MySQL): helpers flexibles por columnas existentes =====
 * Nota: se diseñan para adaptarse a esquemas reales sin rehacer el sistema.
 */
function admin_db_cols(string $table): array {
    $pdo = sigae_pdo();
    if (!$pdo) return [];
    try {
        $stmt = $pdo->query("DESCRIBE `{$table}`");
        $rows = $stmt->fetchAll();
        $cols = [];
        foreach ($rows as $r) {
            if (!empty($r['Field'])) $cols[] = (string)$r['Field'];
        }
        return $cols;
    } catch (Throwable $e) {
        return [];
    }
}

function admin_pick_col(array $cols, array $candidates): ?string {
    foreach ($candidates as $c) {
        if (in_array($c, $cols, true)) return $c;
    }
    return null;
}

/**
 * Nombres oficiales de referencia (SIGAE) por código interno de escuela.
 *
 * @return array<string,string>
 */
function sigae_escuela_fallback_nombres_largos(): array {
    return [
        '88' => 'Escuela Secundaria Mixta No. 88 José Adem Chaín',
        '142' => 'Escuela Secundaria Federal Guillermo González Camarena',
        '145' => 'Escuela Secundaria Federal Luis Montejano',
    ];
}

/**
 * CCT oficiales de referencia por código interno (no sustituyen al código de sesión).
 *
 * @return array<string,string>
 */
function sigae_escuela_fallback_ccts(): array {
    return [
        '88' => '14EES0103O',
        '142' => '14DES0148L',
        '145' => '14DES0139D',
    ];
}

/**
 * Asegura columnas `cct` y `nombre_completo` en `escuelas` si no existen.
 */
function sigae_escuelas_ensure_identity_columns(PDO $pdo): void {
    try {
        $cols = admin_db_cols('escuelas');
        if (!$cols) {
            return;
        }
        if (!in_array('cct', $cols, true)) {
            try {
                $pdo->exec('ALTER TABLE `escuelas` ADD COLUMN `cct` VARCHAR(32) NULL DEFAULT NULL');
            } catch (Throwable $e) {
            }
        }
        if (!in_array('nombre_completo', $cols, true)) {
            try {
                $pdo->exec('ALTER TABLE `escuelas` ADD COLUMN `nombre_completo` VARCHAR(255) NULL DEFAULT NULL');
            } catch (Throwable $e) {
            }
        }
    } catch (Throwable $e) {
    }
}

/**
 * Rellena nombre_completo y cct solo cuando están vacíos y coincide el código interno.
 */
function sigae_escuelas_seed_identity_demo_data(PDO $pdo): void {
    $nomMap = sigae_escuela_fallback_nombres_largos();
    $cctMap = sigae_escuela_fallback_ccts();
    sigae_escuelas_ensure_identity_columns($pdo);
    $cols = admin_db_cols('escuelas');
    if (!$cols) {
        return;
    }
    $colKey = admin_pick_col($cols, ['clave', 'escuela_code', 'codigo', 'code']);
    if (!$colKey) {
        return;
    }
    $colNC = admin_pick_col($cols, ['nombre_completo']);
    $colCct = admin_pick_col($cols, ['cct']);
    if (!$colNC && !$colCct) {
        return;
    }
    $sameKeyAsCct = ($colCct !== null && $colKey === $colCct);
    foreach ($nomMap as $code => $nomLargo) {
        if (!isset($cctMap[$code])) {
            continue;
        }
        $cctVal = $cctMap[$code];
        try {
            if ($colNC) {
                $st = $pdo->prepare(
                    "UPDATE `escuelas` SET `{$colNC}` = :nc WHERE `{$colKey}` = :code AND (NULLIF(TRIM(`{$colNC}`), '') IS NULL)"
                );
                $st->execute([':nc' => $nomLargo, ':code' => $code]);
            }
            if ($colCct && !$sameKeyAsCct) {
                $st2 = $pdo->prepare(
                    "UPDATE `escuelas` SET `{$colCct}` = :cct WHERE `{$colKey}` = :code AND (NULLIF(TRIM(`{$colCct}`), '') IS NULL)"
                );
                $st2->execute([':cct' => $cctVal, ':code' => $code]);
            }
        } catch (Throwable $e) {
        }
    }
}

/**
 * Identidad institucional por código de escuela activa (nombre completo, CCT SEP, logo).
 * No usa escuela_code como CCT: si no hay CCT en BD ni fallback, devuelve cadena vacía en cct.
 *
 * @return array{nombre_completo:string,cct:string,escuela_code:string,logo_src:string}
 */
function sigae_escuela_identidad_por_code(string $escuela_code, ?PDO $pdo = null): array {
    global $escuelas_sigae;
    $out = [
        'nombre_completo' => '',
        'cct' => '',
        'escuela_code' => $escuela_code,
        'logo_src' => '',
    ];
    if ($escuela_code === '') {
        return $out;
    }
    $pdo = $pdo ?? sigae_pdo();
    $fbNom = sigae_escuela_fallback_nombres_largos();
    $fbCct = sigae_escuela_fallback_ccts();
    $nomShort = is_array($escuelas_sigae ?? null) && isset($escuelas_sigae[$escuela_code])
        ? trim((string)$escuelas_sigae[$escuela_code])
        : '';
    if (!$pdo) {
        $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
        $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    }
    sigae_escuelas_ensure_identity_columns($pdo);
    sigae_escuelas_seed_identity_demo_data($pdo);
    $cols = admin_db_cols('escuelas');
    if (!$cols) {
        $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
        $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    }
    $colKey = admin_pick_col($cols, ['clave', 'escuela_code', 'codigo', 'code']);
    $colNC = admin_pick_col($cols, ['nombre_completo', 'nombre_oficial', 'denominacion', 'razon_social']);
    $colNombre = admin_pick_col($cols, ['nombre', 'name', 'plantel', 'escuela', 'descripcion', 'titulo']);
    $colCct = admin_pick_col($cols, ['cct', 'cct_sep', 'clave_sep']);
    if (!$colKey) {
        $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
        $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    }
    $sel = [];
    if ($colNC) {
        $sel[] = "`{$colNC}` AS nombre_completo_raw";
    }
    if ($colNombre) {
        $sel[] = "`{$colNombre}` AS nombre_corto_raw";
    }
    if ($colCct) {
        $sel[] = "`{$colCct}` AS cct_raw";
    }
    if (!$sel) {
        $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
        $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    }
    try {
        $sql = 'SELECT ' . implode(', ', $sel) . ' FROM `escuelas` WHERE `' . $colKey . '` = :k LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->execute([':k' => $escuela_code]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
            $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
            $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
            return $out;
        }
        $nc = trim((string)($r['nombre_completo_raw'] ?? ''));
        $ns = trim((string)($r['nombre_corto_raw'] ?? ''));
        $cctDb = trim((string)($r['cct_raw'] ?? ''));
        $out['nombre_completo'] = $nc !== '' ? $nc : ($ns !== '' ? $ns : (trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code)));
        $out['cct'] = $cctDb !== '' ? $cctDb : trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    } catch (Throwable $e) {
        $out['nombre_completo'] = trim((string)($fbNom[$escuela_code] ?? '')) ?: ($nomShort !== '' ? $nomShort : $escuela_code);
        $out['cct'] = trim((string)($fbCct[$escuela_code] ?? ''));
        $out['logo_src'] = expediente_escuela_logo_src($escuela_code);
        return $out;
    }
}

function admin_resolve_escuela_id_by_code(string $escuela_code): ?int {
    $pdo = sigae_pdo();
    if (!$pdo) return null;
    $cols = admin_db_cols('escuelas');
    $colId = admin_pick_col($cols, ['id', 'escuela_id']);
    $colCode = admin_pick_col($cols, ['clave', 'escuela_code', 'codigo', 'code']);
    if (!$colId || !$colCode) return null;
    try {
        $st = $pdo->prepare("SELECT `{$colId}` AS id FROM `escuelas` WHERE `{$colCode}` = :code LIMIT 1");
        $st->execute([':code' => $escuela_code]);
        $row = $st->fetch();
        if (!$row) return null;
        return isset($row['id']) ? (int)$row['id'] : null;
    } catch (Throwable $e) {
        return null;
    }
}

function admin_fetch_escuelas(): array {
    // ADMIN: LISTA ESCUELAS (incluye nombre completo, CCT, clave explícita y conteo por alumnos.escuela_id)
    $pdo = sigae_pdo();
    if (!$pdo) {
        return [];
    }
    sigae_escuelas_ensure_identity_columns($pdo);
    $colsE = admin_db_cols('escuelas');
    if (!$colsE) {
        return [];
    }
    $colsA = admin_db_cols('alumnos');
    $colId = admin_pick_col($colsE, ['id', 'escuela_id']);
    $colCode = admin_pick_col($colsE, ['clave', 'escuela_code', 'codigo', 'code']);
    $colName = admin_pick_col($colsE, ['nombre', 'name', 'plantel', 'escuela', 'descripcion', 'titulo']);
    $colActive = admin_pick_col($colsE, ['activo', 'estatus', 'status', 'habilitado']);
    $colNomLargo = admin_pick_col($colsE, ['nombre_completo', 'nombre_oficial', 'denominacion']);
    $colCctSep = admin_pick_col($colsE, ['cct_sep', 'clave_sep']);
    $colCct = $colCctSep ?: (in_array('cct', $colsE, true) && $colCode !== 'cct' ? 'cct' : null);
    $colAlEscId = admin_pick_col($colsA ?: [], ['escuela_id']);

    $select = [];
    if ($colId) {
        $select[] = "`e`.`{$colId}` AS id";
    }
    if ($colCode) {
        $select[] = "`e`.`{$colCode}` AS code";
        $select[] = "`e`.`{$colCode}` AS clave";
    }
    if ($colName) {
        $select[] = "`e`.`{$colName}` AS nombre";
    }
    if ($colActive) {
        $select[] = "`e`.`{$colActive}` AS activo";
    }
    if ($colNomLargo) {
        $select[] = "`e`.`{$colNomLargo}` AS nombre_completo";
    }
    if ($colCct) {
        $select[] = "`e`.`{$colCct}` AS cct_plantel";
    }
    if ($colAlEscId && $colId) {
        $select[] = "(SELECT COUNT(*) FROM `alumnos` `a` WHERE `a`.`{$colAlEscId}` = `e`.`{$colId}`) AS total_alumnos";
    } else {
        $select[] = '0 AS total_alumnos';
    }
    if (!$select) {
        $select[] = '1 AS ok';
    }

    $order = '1';
    if ($colName) {
        $order = "`e`.`{$colName}`";
    } elseif ($colId) {
        $order = "`e`.`{$colId}`";
    }

    try {
        $sql = 'SELECT ' . implode(', ', $select) . ' FROM `escuelas` `e` ORDER BY ' . $order;
        $st = $pdo->query($sql);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$row) {
            $row['nombre_completo'] = trim((string)($row['nombre_completo'] ?? ''));
            $row['cct_plantel'] = trim((string)($row['cct_plantel'] ?? ''));
            $row['clave'] = trim((string)($row['clave'] ?? ($row['code'] ?? '')));
            $row['total_alumnos'] = (int)($row['total_alumnos'] ?? 0);
        }
        unset($row);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

function admin_fetch_grupos(string $escuela_code): array {
    // ADMIN: LISTA GRUPOS — solo WHERE escuela_id (no escuela_code en tabla grupos)
    $pdo = sigae_pdo();
    if (!$pdo) {
        return [];
    }
    $cols = admin_db_cols('grupos');
    if (!$cols) {
        return [];
    }
    $colId = admin_pick_col($cols, ['id', 'grupo_id']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colEscId) {
        return [];
    }
    $escId = admin_resolve_escuela_id_by_code($escuela_code);
    if ($escId === null) {
        return [];
    }

    $colGrado = admin_pick_col($cols, ['grado', 'grado_id']);
    $colGrupo = admin_pick_col($cols, ['grupo', 'letra', 'grupo_letra']);
    $colKey = admin_pick_col($cols, ['grupo_key', 'group_key']);
    $colTurno = admin_pick_col($cols, ['turno', 'turno_id']);
    $colCreated = admin_pick_col($cols, ['created_at']);
    $colActive = admin_pick_col($cols, ['activo', 'estatus', 'status', 'habilitado']);

    $select = [];
    if ($colId) {
        $select[] = "`{$colId}` AS id";
    }
    $select[] = "`{$colEscId}` AS escuela_id";
    if ($colGrado) {
        $select[] = "`{$colGrado}` AS grado";
    }
    if ($colGrupo) {
        $select[] = "`{$colGrupo}` AS grupo";
    }
    if ($colKey) {
        $select[] = "`{$colKey}` AS grupo_key";
    }
    if ($colTurno) {
        $select[] = "`{$colTurno}` AS turno";
    }
    if ($colCreated) {
        $select[] = "`{$colCreated}` AS created_at";
    }
    if ($colActive) {
        $select[] = "`{$colActive}` AS activo";
    }
    if (!$select) {
        $select[] = '1 AS ok';
    }

    $sql = 'SELECT ' . implode(', ', $select) . " FROM `grupos` WHERE `{$colEscId}` = :esc_id";
    if ($colGrado && $colGrupo) {
        $sql .= " ORDER BY CAST(`{$colGrado}` AS UNSIGNED), `{$colGrupo}` ASC";
    } else {
        $sql .= ' ORDER BY ' . ($colGrado ? "`{$colGrado}`" : '1') . ', ' . ($colGrupo ? "`{$colGrupo}`" : ($colId ? "`{$colId}`" : '1'));
    }

    try {
        $st = $pdo->prepare($sql);
        $st->execute([':esc_id' => $escId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Catálogo de materias para el selector de contexto (page=selector).
 * Lee tabla materias; filtra por escuela si la tabla tiene columnas de escuela.
 */
function selector_fetch_materias(string $escuela_code): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return [];
    }
    $cols = admin_db_cols('materias');
    if (!$cols) {
        return [];
    }
    $colId = admin_pick_col($cols, ['id', 'materia_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'name', 'materia', 'descripcion', 'titulo']);
    if (!$colNombre) {
        return [];
    }
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colActive = admin_pick_col($cols, ['activo', 'estatus', 'status', 'habilitado']);

    $select = [];
    if ($colId) {
        $select[] = "`{$colId}` AS id";
    }
    $select[] = "`{$colNombre}` AS nombre";

    $where = [];
    $params = [];
    if ($escuela_code !== '') {
        if ($colEscCode) {
            $where[] = "`{$colEscCode}` = :esc";
            $params[':esc'] = $escuela_code;
        } elseif ($colEscId) {
            $escId = admin_resolve_escuela_id_by_code($escuela_code);
            if ($escId !== null) {
                $where[] = "`{$colEscId}` = :esc_id";
                $params[':esc_id'] = $escId;
            }
        }
    }

    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `materias`';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY `' . $colNombre . '` ASC';

    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function admin_fetch_alumnos(string $escuela_code, $grupo_id = null, string $q = ''): array {
    // ADMIN: LISTA ALUMNOS
    $pdo = sigae_pdo();
    if (!$pdo) return [];
    $cols = admin_db_cols('alumnos');
    if (!$cols) return [];
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
    $colCurp = admin_pick_col($cols, ['curp']);
    $colMat = admin_pick_col($cols, ['matricula', 'matrícula', 'codigo', 'codigo_alumno', 'codigo_alumno_app']);
    $colGrupoId = admin_pick_col($cols, ['grupo_id']);
    $colGrupoKey = admin_pick_col($cols, ['grupo_key', 'group_key']);
    $colGrado = admin_pick_col($cols, ['grado']);
    $colGrupo = admin_pick_col($cols, ['grupo']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colActive = admin_pick_col($cols, ['activo', 'estatus', 'status', 'habilitado', 'baja']);
    $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);

    $select = [];
    if ($colId) $select[] = "`{$colId}` AS id";
    if ($colNombre) $select[] = "`{$colNombre}` AS nombre";
    if ($colNL) $select[] = "`{$colNL}` AS numero_lista";
    if ($colCurp) $select[] = "`{$colCurp}` AS curp";
    if ($colMat) $select[] = "`{$colMat}` AS matricula";
    if ($colGrupoId) $select[] = "`{$colGrupoId}` AS grupo_id";
    if ($colGrupoKey) $select[] = "`{$colGrupoKey}` AS grupo_key";
    if ($colGrado) $select[] = "`{$colGrado}` AS grado";
    if ($colGrupo) $select[] = "`{$colGrupo}` AS grupo";
    if ($colEscId) $select[] = "`{$colEscId}` AS escuela_id";
    if ($colEscCode) $select[] = "`{$colEscCode}` AS escuela_code";
    if ($colActive) $select[] = "`{$colActive}` AS activo";
    if ($colFoto) $select[] = "`{$colFoto}` AS foto";
    if (!$select) $select[] = "1 AS ok";

    $where = [];
    $params = [];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId !== null) {
            $where[] = "`{$colEscId}` = :esc_id";
            $params[':esc_id'] = $escId;
        }
    }
    if ($grupo_id !== null && $colGrupoId) {
        $where[] = "`{$colGrupoId}` = :gid";
        $params[':gid'] = (int)$grupo_id;
    }
    if ($q !== '' && $colNombre) {
        $where[] = "`{$colNombre}` LIKE :q";
        $params[':q'] = '%' . $q . '%';
    }

    $sql = "SELECT " . implode(', ', $select) . " FROM `alumnos`";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY " . ($colNL ? "`{$colNL}`+0" : ($colNombre ? "`{$colNombre}`" : ($colId ? "`{$colId}`" : "1")));

    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Valores DISTINCT de grado en alumnos de la escuela (ORDER BY grado ASC).
 *
 * @return list<string>
 */
function admin_distinct_grados_alumnos(string $escuela_code): array {
    $pdo = sigae_pdo();
    if (!$pdo || $escuela_code === '') {
        return [];
    }
    $cols = admin_db_cols('alumnos');
    $colGrado = admin_pick_col($cols, ['grado']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    if (!$colGrado) {
        return [];
    }
    $where = [];
    $params = [];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $eid = admin_resolve_escuela_id_by_code($escuela_code);
        if ($eid === null) {
            return [];
        }
        $where[] = "`{$colEscId}` = :eid";
        $params[':eid'] = $eid;
    } else {
        return [];
    }
    $where[] = "`{$colGrado}` IS NOT NULL";
    $where[] = "TRIM(CAST(`{$colGrado}` AS CHAR)) <> ''";
    $sql = "SELECT DISTINCT TRIM(CAST(`{$colGrado}` AS CHAR)) AS grado FROM `alumnos` WHERE " . implode(' AND ', $where)
        . ' ORDER BY grado ASC';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $g = trim((string)($r['grado'] ?? ''));
            if ($g !== '') {
                $out[] = $g;
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Valores DISTINCT de grupo en alumnos de la escuela; opcionalmente restringido a un grado.
 *
 * @return list<string>
 */
function admin_distinct_grupos_alumnos(string $escuela_code, ?string $grado_filter): array {
    $pdo = sigae_pdo();
    if (!$pdo || $escuela_code === '') {
        return [];
    }
    $cols = admin_db_cols('alumnos');
    $colGrado = admin_pick_col($cols, ['grado']);
    $colGrupo = admin_pick_col($cols, ['grupo']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    if (!$colGrupo) {
        return [];
    }
    $where = [];
    $params = [];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $eid = admin_resolve_escuela_id_by_code($escuela_code);
        if ($eid === null) {
            return [];
        }
        $where[] = "`{$colEscId}` = :eid";
        $params[':eid'] = $eid;
    } else {
        return [];
    }
    $gf = $grado_filter !== null ? trim($grado_filter) : '';
    if ($gf !== '' && $colGrado) {
        $where[] = "TRIM(CAST(`{$colGrado}` AS CHAR)) = :gf";
        $params[':gf'] = $gf;
    }
    $where[] = "`{$colGrupo}` IS NOT NULL";
    $where[] = "TRIM(CAST(`{$colGrupo}` AS CHAR)) <> ''";
    $sql = "SELECT DISTINCT TRIM(CAST(`{$colGrupo}` AS CHAR)) AS grupo FROM `alumnos` WHERE " . implode(' AND ', $where) . ' ORDER BY grupo ASC';
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $g = trim((string)($r['grupo'] ?? ''));
            if ($g !== '') {
                $out[] = $g;
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Lista alumnos para el modal de formatos: solo `alumnos` (sin JOIN a historial de formatos u otras tablas).
 * Búsqueda rápida (toda la escuela) o filtro por grado/grupo + nombre en WHERE.
 *
 * @return list<array<string,mixed>>
 */
function admin_formatos_api_fetch_alumnos(string $escuela_code, bool $rapid, string $grado_sel, string $grupo_sel, string $q_nombre): array {
    $pdo = sigae_pdo();
    if (!$pdo || $escuela_code === '') {
        return [];
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
    $colGrado = admin_pick_col($cols, ['grado']);
    $colGrupo = admin_pick_col($cols, ['grupo']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    if (!$colId || !$colNombre) {
        return [];
    }
    $where = [];
    $params = [];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $eid = admin_resolve_escuela_id_by_code($escuela_code);
        if ($eid === null) {
            return [];
        }
        $where[] = "`{$colEscId}` = :esc_id";
        $params[':esc_id'] = $eid;
    } else {
        return [];
    }
    if ($rapid) {
        $q = trim($q_nombre);
        if ($q !== '') {
            $where[] = "`{$colNombre}` LIKE :q";
            $params[':q'] = '%' . $q . '%';
        }
    } else {
        $gd = trim($grado_sel);
        if ($gd !== '' && $colGrado) {
            $where[] = "TRIM(CAST(`{$colGrado}` AS CHAR)) = :fil_gd";
            $params[':fil_gd'] = $gd;
        }
        $gp = trim($grupo_sel);
        if ($gp !== '' && $colGrupo) {
            $where[] = "TRIM(CAST(`{$colGrupo}` AS CHAR)) = :fil_gp";
            $params[':fil_gp'] = $gp;
        }
        $q = trim($q_nombre);
        if ($q !== '') {
            $where[] = "`{$colNombre}` LIKE :q";
            $params[':q'] = '%' . $q . '%';
        }
    }
    // Solo tabla alumnos (sin JOIN a formatos u otras tablas) para evitar filas duplicadas por documento.
    $select = ["`{$colId}` AS id", "`{$colNombre}` AS nombre"];
    if ($colGrado) {
        $select[] = "TRIM(CAST(`{$colGrado}` AS CHAR)) AS grado";
    }
    if ($colGrupo) {
        $select[] = "TRIM(CAST(`{$colGrupo}` AS CHAR)) AS grupo";
    }
    $orderSql = $colNL
        ? "`{$colNL}`+0 ASC, `{$colNombre}` ASC"
        : "`{$colNombre}` ASC";
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `alumnos` WHERE ' . implode(' AND ', $where)
        . " ORDER BY {$orderSql} LIMIT 500";
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Devuelve el id de grupo si ya existe la combinación escuela + grado + grupo (sin insertar).
 */
function admin_find_grupo_id_by_escuela_grado_grupo(string $escuela_code, string $grado, string $grupo): ?int {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return null;
    }
    $cols = admin_db_cols('grupos');
    if (!$cols) {
        return null;
    }
    $colId = admin_pick_col($cols, ['id', 'grupo_id']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colGrado = admin_pick_col($cols, ['grado', 'grado_id']);
    $colGrupo = admin_pick_col($cols, ['grupo', 'letra', 'grupo_letra']);
    if (!$colId || !$colEscId || !$colGrado || !$colGrupo) {
        return null;
    }
    $escId = admin_resolve_escuela_id_by_code($escuela_code);
    if ($escId === null) {
        return null;
    }
    $gd = trim($grado);
    $gp = trim($grupo);
    if ($gd === '' || $gp === '') {
        return null;
    }
    try {
        $st = $pdo->prepare(
            "SELECT `{$colId}` AS id FROM `grupos` WHERE `{$colEscId}` = :eid AND `{$colGrado}` = :gd AND `{$colGrupo}` = :gp LIMIT 1"
        );
        $st->execute([':eid' => $escId, ':gd' => $gd, ':gp' => $gp]);
        $r = $st->fetch();
        if (!$r || !isset($r['id'])) {
            return null;
        }
        return (int)$r['id'];
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Periodos escolares por escuela (calendario: fechas y estado; no confundir con calif_periodos).
 */
function escuela_periodos_ensure_schema(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS escuela_periodos (
              id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              escuela_code VARCHAR(32) NOT NULL,
              nombre VARCHAR(255) NOT NULL,
              fecha_inicio DATE NOT NULL,
              fecha_fin DATE NOT NULL,
              estado ENUM('activo','cerrado','proximo') NOT NULL DEFAULT 'proximo',
              numero_trimestre TINYINT UNSIGNED NULL DEFAULT NULL COMMENT '1-3 enlaza con calif_periodos.periodo_num',
              created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
              updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              KEY idx_escuela_periodos_esc (escuela_code),
              KEY idx_escuela_periodos_esc_est (escuela_code, estado)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
    try {
        $cols = [];
        foreach ($pdo->query('DESCRIBE escuela_periodos')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cols[(string)($r['Field'] ?? '')] = true;
        }
        if (!isset($cols['numero_trimestre'])) {
            $pdo->exec(
                "ALTER TABLE escuela_periodos ADD COLUMN numero_trimestre TINYINT UNSIGNED NULL DEFAULT NULL COMMENT '1-3 enlaza con calif_periodos.periodo_num' AFTER estado"
            );
        }
    } catch (Throwable $e) {
    }
}

function escuela_periodos_normalize_estado(string $raw): string {
    $r = strtolower(trim($raw));
    if ($r === 'activo') {
        return 'activo';
    }
    if ($r === 'cerrado') {
        return 'cerrado';
    }
    return 'proximo';
}

function escuela_periodos_label_estado(string $db): string {
    return match ($db) {
        'activo' => 'Activo',
        'cerrado' => 'Cerrado',
        'proximo' => 'Próximo',
        default => $db,
    };
}

function escuela_periodos_fetch_all(PDO $pdo, string $escuela_code): array {
    if ($escuela_code === '') {
        return [];
    }
    try {
        escuela_periodos_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT id, nombre, fecha_inicio, fecha_fin, estado, numero_trimestre FROM escuela_periodos WHERE escuela_code = :e ORDER BY fecha_inicio ASC, id ASC'
        );
        $st->execute([':e' => $escuela_code]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function escuela_periodos_get_one(PDO $pdo, int $id, string $escuela_code): ?array {
    if ($id <= 0 || $escuela_code === '') {
        return null;
    }
    try {
        escuela_periodos_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT id, nombre, fecha_inicio, fecha_fin, estado, numero_trimestre FROM escuela_periodos WHERE id = :id AND escuela_code = :e LIMIT 1'
        );
        $st->execute([':id' => $id, ':e' => $escuela_code]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function escuela_periodos_demote_other_activos(PDO $pdo, string $escuela_code, int $except_id): void {
    if ($except_id > 0) {
        $st = $pdo->prepare(
            "UPDATE escuela_periodos SET estado = 'cerrado' WHERE escuela_code = :e AND estado = 'activo' AND id <> :id"
        );
        $st->execute([':e' => $escuela_code, ':id' => $except_id]);
    } else {
        $st = $pdo->prepare("UPDATE escuela_periodos SET estado = 'cerrado' WHERE escuela_code = :e AND estado = 'activo'");
        $st->execute([':e' => $escuela_code]);
    }
}

/**
 * @return int|null 1–3 o null (automático por orden cronológico)
 */
function admin_periodo_normalize_num_trimestre($raw): ?int {
    if ($raw === null || $raw === '') {
        return null;
    }
    $n = (int)$raw;
    if ($n < 1 || $n > 3) {
        return null;
    }
    return $n;
}

function escuela_periodos_num_trimestre_ocupado(PDO $pdo, string $escuela_code, int $num, int $except_id): bool {
    if ($escuela_code === '' || $num < 1 || $num > 3) {
        return false;
    }
    try {
        escuela_periodos_ensure_schema($pdo);
        $sql = 'SELECT id FROM escuela_periodos WHERE escuela_code = :e AND numero_trimestre = :n';
        if ($except_id > 0) {
            $sql .= ' AND id <> :xid';
        }
        $sql .= ' LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->bindValue(':e', $escuela_code);
        $st->bindValue(':n', $num, PDO::PARAM_INT);
        if ($except_id > 0) {
            $st->bindValue(':xid', $except_id, PDO::PARAM_INT);
        }
        $st->execute();
        return (bool)$st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * id de periodo → trimestre SIGAE 1–3 (calif_periodos.periodo_num).
 */
function escuela_periodos_effective_trimestre_map(array $rows): array {
    $sorted = $rows;
    usort($sorted, static function ($a, $b): int {
        $c = strcmp((string)($a['fecha_inicio'] ?? ''), (string)($b['fecha_inicio'] ?? ''));
        if ($c !== 0) {
            return $c;
        }
        return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
    });
    $used = [];
    $map = [];
    foreach ($sorted as $r) {
        $id = (int)($r['id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        $nt = isset($r['numero_trimestre']) && $r['numero_trimestre'] !== null && $r['numero_trimestre'] !== ''
            ? (int)$r['numero_trimestre'] : 0;
        if ($nt >= 1 && $nt <= 3 && !isset($used[$nt])) {
            $map[$id] = $nt;
            $used[$nt] = true;
        } else {
            $map[$id] = 0;
        }
    }
    foreach ($sorted as $r) {
        $id = (int)($r['id'] ?? 0);
        if ($id <= 0 || ($map[$id] ?? 0) !== 0) {
            continue;
        }
        for ($t = 1; $t <= 3; $t++) {
            if (!isset($used[$t])) {
                $map[$id] = $t;
                $used[$t] = true;
                break;
            }
        }
    }
    return $map;
}

function admin_periodo_parse_dates(string $fi, string $ff): array {
    $fi = trim($fi);
    $ff = trim($ff);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fi) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ff)) {
        return ['ok' => false, 'msg' => 'Use fechas válidas (AAAA-MM-DD).'];
    }
    $t1 = strtotime($fi . ' 00:00:00');
    $t2 = strtotime($ff . ' 00:00:00');
    if ($t1 === false || $t2 === false) {
        return ['ok' => false, 'msg' => 'Fechas no válidas.'];
    }
    if ($t1 > $t2) {
        return ['ok' => false, 'msg' => 'La fecha de inicio no puede ser posterior a la de fin.'];
    }
    return ['ok' => true, 'fi' => $fi, 'ff' => $ff];
}

function admin_periodo_crear(string $escuela_code, string $nombre, string $fi, string $ff, string $estado, $num_trim_raw = null): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if ($escuela_code === '') {
        return ['ok' => false, 'msg' => 'Seleccione una escuela activa.'];
    }
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'Indique el nombre del periodo.'];
    }
    $pd = admin_periodo_parse_dates($fi, $ff);
    if (empty($pd['ok'])) {
        return ['ok' => false, 'msg' => (string)($pd['msg'] ?? 'Error en fechas.')];
    }
    $estado = escuela_periodos_normalize_estado($estado);
    $numTrim = admin_periodo_normalize_num_trimestre($num_trim_raw);
    try {
        escuela_periodos_ensure_schema($pdo);
        if ($numTrim !== null && escuela_periodos_num_trimestre_ocupado($pdo, $escuela_code, $numTrim, 0)) {
            return ['ok' => false, 'msg' => 'Ese número de trimestre (1–3) ya está asignado a otro periodo.'];
        }
        $pdo->beginTransaction();
        if ($estado === 'activo') {
            escuela_periodos_demote_other_activos($pdo, $escuela_code, 0);
        }
        $ins = $pdo->prepare(
            'INSERT INTO escuela_periodos (escuela_code, nombre, fecha_inicio, fecha_fin, estado, numero_trimestre) VALUES (:e, :n, :fi, :ff, :st, :nt)'
        );
        $ins->execute([
            ':e' => $escuela_code,
            ':n' => $nombre,
            ':fi' => $pd['fi'],
            ':ff' => $pd['ff'],
            ':st' => $estado,
            ':nt' => $numTrim,
        ]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Periodo registrado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'No se pudo guardar el periodo.'];
    }
}

function admin_periodo_actualizar(int $id, string $escuela_code, string $nombre, string $fi, string $ff, string $estado, $num_trim_raw = null): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if ($id <= 0 || $escuela_code === '') {
        return ['ok' => false, 'msg' => 'Datos no válidos.'];
    }
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'Indique el nombre del periodo.'];
    }
    $pd = admin_periodo_parse_dates($fi, $ff);
    if (empty($pd['ok'])) {
        return ['ok' => false, 'msg' => (string)($pd['msg'] ?? 'Error en fechas.')];
    }
    $estado = escuela_periodos_normalize_estado($estado);
    $numTrim = admin_periodo_normalize_num_trimestre($num_trim_raw);
    try {
        escuela_periodos_ensure_schema($pdo);
        $cur = escuela_periodos_get_one($pdo, $id, $escuela_code);
        if (!$cur) {
            return ['ok' => false, 'msg' => 'Periodo no encontrado.'];
        }
        if ($numTrim !== null && escuela_periodos_num_trimestre_ocupado($pdo, $escuela_code, $numTrim, $id)) {
            return ['ok' => false, 'msg' => 'Ese número de trimestre (1–3) ya está asignado a otro periodo.'];
        }
        $pdo->beginTransaction();
        if ($estado === 'activo') {
            escuela_periodos_demote_other_activos($pdo, $escuela_code, $id);
        }
        $up = $pdo->prepare(
            'UPDATE escuela_periodos SET nombre = :n, fecha_inicio = :fi, fecha_fin = :ff, estado = :st, numero_trimestre = :nt WHERE id = :id AND escuela_code = :e LIMIT 1'
        );
        $up->execute([
            ':n' => $nombre,
            ':fi' => $pd['fi'],
            ':ff' => $pd['ff'],
            ':st' => $estado,
            ':nt' => $numTrim,
            ':id' => $id,
            ':e' => $escuela_code,
        ]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Periodo actualizado.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'No se pudo actualizar el periodo.'];
    }
}

function admin_periodo_eliminar(int $id, string $escuela_code): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if ($id <= 0 || $escuela_code === '') {
        return ['ok' => false, 'msg' => 'Datos no válidos.'];
    }
    try {
        escuela_periodos_ensure_schema($pdo);
        $st = $pdo->prepare('DELETE FROM escuela_periodos WHERE id = :id AND escuela_code = :e LIMIT 1');
        $st->execute([':id' => $id, ':e' => $escuela_code]);
        if ($st->rowCount() < 1) {
            return ['ok' => false, 'msg' => 'No se eliminó ningún registro.'];
        }
        return ['ok' => true, 'msg' => 'Periodo eliminado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo eliminar el periodo.'];
    }
}

// --- Calendario escolar institucional (capa aislada: ciclos_escolares, periodos_escolares, calendario_escolar) ---
// Enlace con el resto del sistema: no sustituir selectores de trimestre ni hacer este módulo obligatorio.
// Usar sigae_calendario_sugerir_trimestre_sigae() solo como valor inicial cuando no venga trimestre en la URL.

function sigae_calendario_institucional_ensure_schema(PDO $pdo): void {
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS ciclos_escolares (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              nombre VARCHAR(255) NOT NULL,
              fecha_inicio DATE NOT NULL,
              fecha_fin DATE NOT NULL,
              estado VARCHAR(32) NOT NULL DEFAULT 'proximo',
              created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
              KEY idx_ciclos_estado (estado),
              KEY idx_ciclos_rango (fecha_inicio, fecha_fin)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
    try {
        $cols = [];
        foreach ($pdo->query('DESCRIBE ciclos_escolares')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cols[(string)($r['Field'] ?? '')] = true;
        }
        if (!isset($cols['created_at'])) {
            $pdo->exec('ALTER TABLE ciclos_escolares ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
        }
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS periodos_escolares (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              ciclo_id INT UNSIGNED NOT NULL,
              nombre VARCHAR(255) NOT NULL,
              numero_periodo TINYINT UNSIGNED NOT NULL,
              fecha_inicio DATE NOT NULL,
              fecha_fin DATE NOT NULL,
              estado VARCHAR(32) NOT NULL DEFAULT 'proximo',
              UNIQUE KEY uq_periodo_ciclo_num (ciclo_id, numero_periodo),
              KEY idx_pe_ciclo (ciclo_id),
              KEY idx_pe_rango (fecha_inicio, fecha_fin)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS calendario_escolar (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              ciclo_id INT UNSIGNED NOT NULL,
              fecha DATE NOT NULL,
              tipo VARCHAR(64) NOT NULL,
              descripcion VARCHAR(512) NULL,
              UNIQUE KEY uq_cal_ciclo_fecha (ciclo_id, fecha),
              KEY idx_cal_ciclo (ciclo_id),
              KEY idx_cal_fecha (fecha)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
    }
}

function sigae_calendario_institucional_estado_normalize(string $raw): string {
    $r = strtolower(trim($raw));
    return in_array($r, ['activo', 'cerrado', 'proximo'], true) ? $r : 'proximo';
}

function sigae_calendario_fetch_ciclos(PDO $pdo): array {
    try {
        sigae_calendario_institucional_ensure_schema($pdo);
        $st = $pdo->query('SELECT id, nombre, fecha_inicio, fecha_fin, estado FROM ciclos_escolares ORDER BY fecha_inicio DESC, id DESC');
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function sigae_calendario_fetch_periodos_por_ciclo(PDO $pdo, int $ciclo_id): array {
    if ($ciclo_id <= 0) {
        return [];
    }
    try {
        sigae_calendario_institucional_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT id, ciclo_id, nombre, numero_periodo, fecha_inicio, fecha_fin, estado FROM periodos_escolares WHERE ciclo_id = :c ORDER BY numero_periodo ASC, fecha_inicio ASC'
        );
        $st->execute([':c' => $ciclo_id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function sigae_calendario_fetch_eventos_por_ciclo(PDO $pdo, int $ciclo_id): array {
    if ($ciclo_id <= 0) {
        return [];
    }
    try {
        sigae_calendario_institucional_ensure_schema($pdo);
        $st = $pdo->prepare(
            'SELECT id, ciclo_id, fecha, tipo, descripcion FROM calendario_escolar WHERE ciclo_id = :c ORDER BY fecha ASC, id ASC'
        );
        $st->execute([':c' => $ciclo_id]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Ciclo marcado activo; si no hay ninguno, el que contiene la fecha de hoy por rango.
 *
 * @return array<string,mixed>|null
 */
function sigae_ciclo_escolar_activo(?PDO $pdo = null): ?array {
    $pdo = $pdo ?? sigae_pdo();
    if (!$pdo) {
        return null;
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    try {
        $st = $pdo->query("SELECT * FROM ciclos_escolares WHERE estado = 'activo' ORDER BY id DESC LIMIT 1");
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($r)) {
            return $r;
        }
        $hoy = date('Y-m-d');
        $st2 = $pdo->prepare('SELECT * FROM ciclos_escolares WHERE fecha_inicio <= :d AND fecha_fin >= :d ORDER BY id DESC LIMIT 1');
        $st2->execute([':d' => $hoy]);
        $r2 = $st2->fetch(PDO::FETCH_ASSOC);
        return is_array($r2) ? $r2 : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Periodo institucional vigente según fecha de referencia dentro del ciclo activo.
 *
 * @return array<string,mixed>|null
 */
function sigae_trimestre_actual(?PDO $pdo = null, ?string $fechaRef = null): ?array {
    $pdo = $pdo ?? sigae_pdo();
    if (!$pdo) {
        return null;
    }
    $ref = trim((string)($fechaRef ?? ''));
    if ($ref === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ref)) {
        $ref = date('Y-m-d');
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    $ciclo = sigae_ciclo_escolar_activo($pdo);
    if (!$ciclo) {
        return null;
    }
    $cid = (int)($ciclo['id'] ?? 0);
    if ($cid <= 0) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            "SELECT p.*, c.nombre AS ciclo_nombre, c.fecha_inicio AS ciclo_fecha_inicio, c.fecha_fin AS ciclo_fecha_fin
             FROM periodos_escolares p
             INNER JOIN ciclos_escolares c ON c.id = p.ciclo_id
             WHERE p.ciclo_id = :cid AND :ref BETWEEN p.fecha_inicio AND p.fecha_fin
             ORDER BY p.numero_periodo ASC LIMIT 1"
        );
        $st->execute([':cid' => $cid, ':ref' => $ref]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (is_array($p)) {
            return $p;
        }
        $st2 = $pdo->prepare(
            "SELECT p.*, c.nombre AS ciclo_nombre, c.fecha_inicio AS ciclo_fecha_inicio, c.fecha_fin AS ciclo_fecha_fin
             FROM periodos_escolares p
             INNER JOIN ciclos_escolares c ON c.id = p.ciclo_id
             WHERE p.ciclo_id = :cid AND p.fecha_inicio <= :ref
             ORDER BY p.fecha_inicio DESC LIMIT 1"
        );
        $st2->execute([':cid' => $cid, ':ref' => $ref]);
        $p2 = $st2->fetch(PDO::FETCH_ASSOC);
        return is_array($p2) ? $p2 : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Sugerencia opcional de trimestre SIGAE (1–3) según periodos institucionales del calendario escolar.
 *
 * Para enlazar otras pantallas sin hacer el calendario obligatorio: usar solo como valor por defecto
 * cuando el usuario no haya fijado trimestre en la URL (p. ej. `$_GET['trimestre']`). Mantener siempre
 * el selector manual; si esta función devuelve null, seguir con la lógica previa (p. ej. 1 o escuela_periodos).
 *
 * @return int|null 1–3 o null si no aplica
 */
function sigae_calendario_sugerir_trimestre_sigae(?PDO $pdo = null, ?string $fechaRef = null): ?int {
    $pdo = $pdo ?? sigae_pdo();
    if (!$pdo) {
        return null;
    }
    $p = sigae_trimestre_actual($pdo, $fechaRef);
    if (!is_array($p)) {
        return null;
    }
    $n = (int)($p['numero_periodo'] ?? 0);
    return ($n >= 1 && $n <= 3) ? $n : null;
}

/**
 * @return list<string>
 */
function sigae_calendario_tipos_evento(): array {
    return [
        'inicio_ciclo',
        'fin_ciclo',
        'vacaciones',
        'suspension',
        'cte',
        'evaluacion',
        'habil',
        'festivo',
        'inhabil',
        'dia_lectivo',
        'otro',
    ];
}

/**
 * @return array<string,string>
 */
function sigae_calendario_tipos_evento_etiquetas(): array {
    return [
        'inicio_ciclo' => 'Inicio de ciclo',
        'fin_ciclo' => 'Fin de ciclo',
        'vacaciones' => 'Vacaciones',
        'suspension' => 'Suspensión',
        'cte' => 'Consejo técnico escolar (CTE)',
        'evaluacion' => 'Evaluación / resultados',
        'habil' => 'Día hábil forzado',
        'festivo' => 'Festivo',
        'inhabil' => 'Inhábil',
        'dia_lectivo' => 'Día lectivo (fin de semana)',
        'otro' => 'Otro',
    ];
}

function sigae_es_dia_habil(string $fecha, ?PDO $pdo = null): bool {
    $d = trim($fecha);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $ts = strtotime($d . ' 12:00:00');
    if ($ts === false) {
        return false;
    }
    $w = (int)date('w', $ts);
    $pdo = $pdo ?? sigae_pdo();
    $ciclo = ($pdo) ? sigae_ciclo_escolar_activo($pdo) : null;
    if ($pdo && $ciclo) {
        $cid = (int)($ciclo['id'] ?? 0);
        if ($cid > 0) {
            try {
                sigae_calendario_institucional_ensure_schema($pdo);
                $st = $pdo->prepare('SELECT tipo FROM calendario_escolar WHERE ciclo_id = :c AND fecha = :f LIMIT 1');
                $st->execute([':c' => $cid, ':f' => $d]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $t = strtolower(trim((string)($row['tipo'] ?? '')));
                    if ($t === 'habil' || $t === 'dia_lectivo' || $t === 'lectivo') {
                        return true;
                    }
                    if (in_array($t, [
                        'festivo', 'inhabil', 'suspension', 'suspendido', 'vacaciones', 'cte', 'evaluacion',
                    ], true)) {
                        return false;
                    }
                }
            } catch (Throwable $e) {
            }
        }
    }
    if ($w === 0 || $w === 6) {
        return false;
    }
    return true;
}

/**
 * @return list<array<string,mixed>>
 */
function sigae_calendario_fetch_proximos_eventos(PDO $pdo, int $ciclo_id, string $desdeYmd, int $limit = 12): array {
    if ($ciclo_id <= 0 || $limit < 1) {
        return [];
    }
    $d = trim($desdeYmd);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        $d = date('Y-m-d');
    }
    try {
        sigae_calendario_institucional_ensure_schema($pdo);
        $lim = min(50, $limit);
        $st = $pdo->prepare(
            "SELECT fecha, tipo, descripcion FROM calendario_escolar
             WHERE ciclo_id = :c AND fecha >= :fd
             ORDER BY fecha ASC, id ASC
             LIMIT {$lim}"
        );
        $st->execute([':c' => $ciclo_id, ':fd' => $d]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function sigae_calendario_institucional_evento_insertar_si_ausente(
    PDO $pdo,
    int $ciclo_id,
    string $fecha,
    string $tipo,
    string $descripcion
): bool {
    if ($ciclo_id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($fecha))) {
        return false;
    }
    $tipo = strtolower(trim($tipo));
    if (!in_array($tipo, sigae_calendario_tipos_evento(), true)) {
        return false;
    }
    $descripcion = trim($descripcion);
    if (function_exists('mb_strlen') && mb_strlen($descripcion) > 512) {
        $descripcion = mb_substr($descripcion, 0, 512);
    } elseif (strlen($descripcion) > 512) {
        $descripcion = substr($descripcion, 0, 512);
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    try {
        $st = $pdo->prepare('SELECT id FROM calendario_escolar WHERE ciclo_id = :c AND fecha = :f LIMIT 1');
        $st->execute([':c' => $ciclo_id, ':f' => $fecha]);
        if ($st->fetchColumn()) {
            return false;
        }
        $ins = $pdo->prepare(
            'INSERT INTO calendario_escolar (ciclo_id, fecha, tipo, descripcion) VALUES (:c, :f, :t, :d)'
        );
        $ins->execute([
            ':c' => $ciclo_id,
            ':f' => $fecha,
            ':t' => $tipo,
            ':d' => $descripcion !== '' ? $descripcion : null,
        ]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** @return array{nombre:string,fecha_inicio:string,fecha_fin:string} */
function sigae_calendario_plantilla_2025_2026_ciclo(): array {
    return [
        'nombre' => '2025-2026',
        'fecha_inicio' => '2025-09-01',
        'fecha_fin' => '2026-07-15',
    ];
}

/** @return list<array{0:int,1:string,2:string,3:string}> */
function sigae_calendario_plantilla_2025_2026_trimestres(): array {
    return [
        [1, 'Trimestre 1', '2025-09-01', '2025-11-30'],
        [2, 'Trimestre 2', '2025-12-01', '2026-03-31'],
        [3, 'Trimestre 3', '2026-04-01', '2026-07-15'],
    ];
}

/** @return list<array{0:string,1:string,2:string}> */
function sigae_calendario_plantilla_2025_2026_eventos_clave(): array {
    return [
        ['2025-09-01', 'inicio_ciclo', 'Inicio del ciclo escolar 2025-2026'],
        ['2025-09-26', 'cte', 'Consejo Técnico Escolar'],
        ['2025-11-17', 'suspension', 'Suspensión oficial de labores'],
        ['2025-11-28', 'cte', 'Consejo Técnico Escolar'],
        ['2025-12-19', 'cte', 'Consejo Técnico Escolar'],
        ['2025-12-22', 'vacaciones', 'Inicio de vacaciones de invierno'],
        ['2026-01-08', 'habil', 'Reanudación de clases después de vacaciones de invierno'],
        ['2026-01-30', 'cte', 'Consejo Técnico Escolar'],
        ['2026-02-02', 'suspension', 'Suspensión oficial de labores'],
        ['2026-02-27', 'cte', 'Consejo Técnico Escolar'],
        ['2026-03-16', 'suspension', 'Suspensión oficial de labores'],
        ['2026-03-27', 'cte', 'Consejo Técnico Escolar'],
        ['2026-03-30', 'vacaciones', 'Inicio de vacaciones de Semana Santa'],
        ['2026-04-13', 'habil', 'Reanudación de clases después de Semana Santa'],
        ['2026-05-01', 'suspension', 'Suspensión oficial de labores'],
        ['2026-05-05', 'suspension', 'Suspensión oficial de labores'],
        ['2026-05-15', 'suspension', 'Suspensión oficial de labores por Día del Maestro'],
        ['2026-05-29', 'cte', 'Consejo Técnico Escolar'],
        ['2026-06-26', 'cte', 'Consejo Técnico Escolar'],
        ['2026-07-15', 'fin_ciclo', 'Fin del ciclo escolar 2025-2026'],
    ];
}

function sigae_calendario_institucional_periodo_insertar_si_ausente(
    PDO $pdo,
    int $ciclo_id,
    string $nombre,
    int $numero_periodo,
    string $fi,
    string $ff,
    string $estado = 'proximo'
): bool {
    if ($ciclo_id <= 0) {
        return false;
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    try {
        $st = $pdo->prepare(
            'SELECT id FROM periodos_escolares WHERE ciclo_id = :c AND numero_periodo = :n LIMIT 1'
        );
        $st->execute([':c' => $ciclo_id, ':n' => $numero_periodo]);
        if ($st->fetchColumn()) {
            return false;
        }
        $pd = admin_periodo_parse_dates($fi, $ff);
        if (empty($pd['ok'])) {
            return false;
        }
        $estado = sigae_calendario_institucional_estado_normalize($estado);
        $ins = $pdo->prepare(
            'INSERT INTO periodos_escolares (ciclo_id, nombre, numero_periodo, fecha_inicio, fecha_fin, estado)
             VALUES (:c, :nom, :num, :fi, :ff, :e)'
        );
        $ins->execute([
            ':c' => $ciclo_id,
            ':nom' => trim($nombre),
            ':num' => $numero_periodo,
            ':fi' => $pd['fi'],
            ':ff' => $pd['ff'],
            ':e' => $estado,
        ]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/** @return array{ok:bool,msg:string,ciclo_id:int,periodos_insertados:int,ciclo_creado:bool} */
function sigae_calendario_plantilla_aplicar_ciclo_y_trimestres_2025_2026(PDO $pdo): array {
    sigae_calendario_institucional_ensure_schema($pdo);
    $c = sigae_calendario_plantilla_2025_2026_ciclo();
    $nombre = $c['nombre'];
    $fi = $c['fecha_inicio'];
    $ff = $c['fecha_fin'];
    try {
        $st = $pdo->prepare(
            'SELECT id FROM ciclos_escolares WHERE nombre = :n AND fecha_inicio = :fi AND fecha_fin = :ff LIMIT 1'
        );
        $st->execute([':n' => $nombre, ':fi' => $fi, ':ff' => $ff]);
        $cid = (int)$st->fetchColumn();
        $creado = false;
        if ($cid <= 0) {
            $ins = $pdo->prepare(
                'INSERT INTO ciclos_escolares (nombre, fecha_inicio, fecha_fin, estado) VALUES (:n, :fi, :ff, \'proximo\')'
            );
            $ins->execute([':n' => $nombre, ':fi' => $fi, ':ff' => $ff]);
            $cid = (int)$pdo->lastInsertId();
            $creado = true;
        }
        if ($cid <= 0) {
            return ['ok' => false, 'msg' => 'No se pudo obtener el ciclo plantilla.', 'ciclo_id' => 0, 'periodos_insertados' => 0, 'ciclo_creado' => false];
        }
        $n = 0;
        foreach (sigae_calendario_plantilla_2025_2026_trimestres() as $row) {
            if (sigae_calendario_institucional_periodo_insertar_si_ausente(
                $pdo,
                $cid,
                $row[1],
                (int)$row[0],
                $row[2],
                $row[3],
                'proximo'
            )) {
                $n++;
            }
        }
        $msg = ($creado ? 'Ciclo 2025-2026 creado. ' : 'Ciclo 2025-2026 ya existía. ');
        $msg .= $n > 0 ? "Se agregaron {$n} trimestre(s) nuevos." : 'Los tres trimestres ya estaban registrados.';
        $msg .= ' Plantilla preliminar: valide fechas con el calendario oficial; aún no es cierre institucional.';
        return ['ok' => true, 'msg' => $msg, 'ciclo_id' => $cid, 'periodos_insertados' => $n, 'ciclo_creado' => $creado];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo aplicar la plantilla de ciclo/trimestres.', 'ciclo_id' => 0, 'periodos_insertados' => 0, 'ciclo_creado' => false];
    }
}

/** @return array{ok:bool,msg:string,eventos_insertados:int,eventos_omitidos:int,ciclo_id:int} */
function sigae_calendario_cargar_base_eventos_2025_2026(PDO $pdo): array {
    sigae_calendario_institucional_ensure_schema($pdo);
    $c = sigae_calendario_plantilla_2025_2026_ciclo();
    try {
        $st = $pdo->prepare(
            'SELECT id FROM ciclos_escolares WHERE nombre = :n AND fecha_inicio = :fi AND fecha_fin = :ff LIMIT 1'
        );
        $st->execute([':n' => $c['nombre'], ':fi' => $c['fecha_inicio'], ':ff' => $c['fecha_fin']]);
        $cid = (int)$st->fetchColumn();
        if ($cid <= 0) {
            return [
                'ok' => false,
                'msg' => 'Primero cree el ciclo y trimestres con «Crear ciclo y 3 trimestres (2025-2026)».',
                'eventos_insertados' => 0,
                'eventos_omitidos' => 0,
                'ciclo_id' => 0,
            ];
        }
        $ins = 0;
        $skip = 0;
        foreach (sigae_calendario_plantilla_2025_2026_eventos_clave() as $ev) {
            if (sigae_calendario_institucional_evento_insertar_si_ausente($pdo, $cid, $ev[0], $ev[1], $ev[2])) {
                $ins++;
            } else {
                $skip++;
            }
        }
        return [
            'ok' => true,
            'msg' => "Eventos nuevos: {$ins}. Sin cambios (fecha ya ocupada): {$skip}. Carga preliminar y editable: confirme con el calendario oficial.",
            'eventos_insertados' => $ins,
            'eventos_omitidos' => $skip,
            'ciclo_id' => $cid,
        ];
    } catch (Throwable $e) {
        return [
            'ok' => false,
            'msg' => 'No se pudo cargar la base de eventos.',
            'eventos_insertados' => 0,
            'eventos_omitidos' => 0,
            'ciclo_id' => 0,
        ];
    }
}

function sigae_calendario_institucional_ciclo_crear(PDO $pdo, string $nombre, string $fi, string $ff, string $estado): array {
    sigae_calendario_institucional_ensure_schema($pdo);
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'Indique el nombre del ciclo escolar.'];
    }
    $pd = admin_periodo_parse_dates($fi, $ff);
    if (empty($pd['ok'])) {
        return ['ok' => false, 'msg' => (string)($pd['msg'] ?? 'Fechas no válidas.')];
    }
    $estado = sigae_calendario_institucional_estado_normalize($estado);
    try {
        $st = $pdo->prepare(
            'INSERT INTO ciclos_escolares (nombre, fecha_inicio, fecha_fin, estado) VALUES (:n, :fi, :ff, :e)'
        );
        $st->execute([':n' => $nombre, ':fi' => $pd['fi'], ':ff' => $pd['ff'], ':e' => $estado]);
        $newId = (int)$pdo->lastInsertId();
        if ($estado === 'activo' && $newId > 0) {
            $u = $pdo->prepare("UPDATE ciclos_escolares SET estado = 'cerrado' WHERE id <> :id AND estado = 'activo'");
            $u->execute([':id' => $newId]);
        }
        return ['ok' => true, 'msg' => 'Ciclo registrado.', 'id' => $newId];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el ciclo.'];
    }
}

function sigae_calendario_institucional_ciclo_marcar_activo(PDO $pdo, int $id): array {
    if ($id <= 0) {
        return ['ok' => false, 'msg' => 'Ciclo no válido.'];
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    try {
        $st = $pdo->prepare('SELECT id FROM ciclos_escolares WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        if (!$st->fetchColumn()) {
            return ['ok' => false, 'msg' => 'Ciclo no encontrado.'];
        }
        $pdo->beginTransaction();
        $pdo->exec("UPDATE ciclos_escolares SET estado = 'cerrado' WHERE estado = 'activo'");
        $u = $pdo->prepare("UPDATE ciclos_escolares SET estado = 'activo' WHERE id = :id LIMIT 1");
        $u->execute([':id' => $id]);
        $pdo->commit();
        return ['ok' => true, 'msg' => 'Ciclo marcado como activo.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => 'No se pudo actualizar el ciclo activo.'];
    }
}

function sigae_calendario_institucional_periodo_crear(
    PDO $pdo,
    int $ciclo_id,
    string $nombre,
    int $numero_periodo,
    string $fi,
    string $ff,
    string $estado
): array {
    if ($ciclo_id <= 0) {
        return ['ok' => false, 'msg' => 'Seleccione un ciclo escolar.'];
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'Indique el nombre del periodo.'];
    }
    if ($numero_periodo < 1 || $numero_periodo > 12) {
        return ['ok' => false, 'msg' => 'El número de periodo debe estar entre 1 y 12.'];
    }
    $pd = admin_periodo_parse_dates($fi, $ff);
    if (empty($pd['ok'])) {
        return ['ok' => false, 'msg' => (string)($pd['msg'] ?? 'Fechas no válidas.')];
    }
    $estado = sigae_calendario_institucional_estado_normalize($estado);
    try {
        $st = $pdo->prepare(
            'INSERT INTO periodos_escolares (ciclo_id, nombre, numero_periodo, fecha_inicio, fecha_fin, estado)
             VALUES (:c, :n, :num, :fi, :ff, :e)'
        );
        $st->execute([
            ':c' => $ciclo_id,
            ':n' => $nombre,
            ':num' => $numero_periodo,
            ':fi' => $pd['fi'],
            ':ff' => $pd['ff'],
            ':e' => $estado,
        ]);
        return ['ok' => true, 'msg' => 'Periodo registrado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar (¿número de periodo duplicado en ese ciclo?).'];
    }
}

function sigae_calendario_institucional_evento_guardar(PDO $pdo, int $ciclo_id, string $fecha, string $tipo, string $descripcion): array {
    if ($ciclo_id <= 0) {
        return ['ok' => false, 'msg' => 'Seleccione un ciclo escolar.'];
    }
    $fecha = trim($fecha);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return ['ok' => false, 'msg' => 'Fecha no válida (AAAA-MM-DD).'];
    }
    $tipo = strtolower(trim($tipo));
    if (!in_array($tipo, sigae_calendario_tipos_evento(), true)) {
        return ['ok' => false, 'msg' => 'Tipo de día no reconocido.'];
    }
    $descripcion = trim($descripcion);
    if (function_exists('mb_strlen') && mb_strlen($descripcion) > 512) {
        $descripcion = mb_substr($descripcion, 0, 512);
    } elseif (strlen($descripcion) > 512) {
        $descripcion = substr($descripcion, 0, 512);
    }
    sigae_calendario_institucional_ensure_schema($pdo);
    try {
        $st = $pdo->prepare(
            'INSERT INTO calendario_escolar (ciclo_id, fecha, tipo, descripcion) VALUES (:c, :f, :t, :d)
             ON DUPLICATE KEY UPDATE tipo = VALUES(tipo), descripcion = VALUES(descripcion)'
        );
        $st->execute([':c' => $ciclo_id, ':f' => $fecha, ':t' => $tipo, ':d' => $descripcion !== '' ? $descripcion : null]);
        return ['ok' => true, 'msg' => 'Evento de calendario guardado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el evento.'];
    }
}

function sigae_calendario_institucional_evento_eliminar(PDO $pdo, int $id): array {
    if ($id <= 0) {
        return ['ok' => false, 'msg' => 'Evento no válido.'];
    }
    try {
        sigae_calendario_institucional_ensure_schema($pdo);
        $st = $pdo->prepare('DELETE FROM calendario_escolar WHERE id = :id LIMIT 1');
        $st->execute([':id' => $id]);
        return ['ok' => true, 'msg' => 'Evento eliminado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo eliminar.'];
    }
}

function admin_create_grupo(string $escuela_code, string $grado, string $grupo, string $turno = ''): array {
    // ADMIN: CREA GRUPO
    $pdo = sigae_pdo();
    if (!$pdo) return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    $cols = admin_db_cols('grupos');
    if (!$cols) return ['ok' => false, 'msg' => 'No se pudo leer la estructura de la tabla grupos.'];

    $existing = admin_find_grupo_id_by_escuela_grado_grupo($escuela_code, $grado, $grupo);
    if ($existing !== null) {
        return [
            'ok' => true,
            'msg' => 'El grupo ya existía para esta escuela; no se creó un duplicado.',
            'grupo_id' => $existing,
            'reused' => true,
        ];
    }

    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colGrado = admin_pick_col($cols, ['grado', 'grado_id']);
    $colGrupo = admin_pick_col($cols, ['grupo', 'letra', 'grupo_letra']);
    $colKey = admin_pick_col($cols, ['grupo_key', 'group_key']);
    $colTurno = admin_pick_col($cols, ['turno', 'turno_id']);
    $colActive = admin_pick_col($cols, ['activo', 'estatus', 'status', 'habilitado']);

    $fields = [];
    $params = [];
    if ($colEscCode) { $fields[] = "`{$colEscCode}`"; $params[':esc'] = $escuela_code; }
    if ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId !== null) { $fields[] = "`{$colEscId}`"; $params[':esc_id'] = $escId; }
    }
    if ($colGrado) { $fields[] = "`{$colGrado}`"; $params[':grado'] = $grado; }
    if ($colGrupo) { $fields[] = "`{$colGrupo}`"; $params[':grupo'] = $grupo; }
    if ($colKey) { $fields[] = "`{$colKey}`"; $params[':gk'] = $grado . $grupo; }
    if ($colTurno && $turno !== '') { $fields[] = "`{$colTurno}`"; $params[':turno'] = $turno; }
    if ($colActive) {
        $fields[] = "`{$colActive}`";
        $params[':activo'] = in_array($colActive, ['activo','habilitado'], true) ? 1 : 'Activo';
    }
    if (!$fields) return ['ok' => false, 'msg' => 'La tabla grupos no tiene columnas compatibles para insertar.'];

    $placeholders = [];
    foreach ($fields as $f) {
        $placeholders[] = match ($f) {
            "`{$colEscCode}`" => ':esc',
            "`{$colEscId}`" => ':esc_id',
            "`{$colGrado}`" => ':grado',
            "`{$colGrupo}`" => ':grupo',
            "`{$colKey}`" => ':gk',
            "`{$colTurno}`" => ':turno',
            "`{$colActive}`" => ':activo',
            default => ':x',
        };
    }
    // Filtra placeholders que no existan por el match anterior (fallback)
    $phFinal = [];
    for ($i=0;$i<count($fields);$i++){
        $ph = $placeholders[$i] ?? ':x';
        if ($ph === ':x') { $ph = ':p'.$i; $params[$ph] = null; }
        $phFinal[] = $ph;
    }

    try {
        $sql = "INSERT INTO `grupos` (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $phFinal) . ")";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return ['ok' => true, 'msg' => 'Grupo creado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo crear el grupo. Verifique duplicados o estructura.'];
    }
}

function admin_create_alumno(string $escuela_code, $grupo_id, array $data): array {
    // ADMIN: CREA ALUMNO
    $pdo = sigae_pdo();
    if (!$pdo) return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    $cols = admin_db_cols('alumnos');
    if (!$cols) return ['ok' => false, 'msg' => 'No se pudo leer la estructura de la tabla alumnos.'];

    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    if (!$colNombre) return ['ok' => false, 'msg' => 'La tabla alumnos no tiene columna de nombre compatible.'];
    $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
    $colCurp = admin_pick_col($cols, ['curp']);
    $colMat = admin_pick_col($cols, ['matricula', 'codigo_alumno', 'codigo_alumno_app', 'matrícula']);
    $colGrupoId = admin_pick_col($cols, ['grupo_id']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colActive = admin_pick_col($cols, ['activo', 'estatus', 'status', 'habilitado', 'baja']);

    $fields = ["`{$colNombre}`"];
    $params = [':nombre' => (string)($data['nombre'] ?? '')];
    $ph = [':nombre'];

    if ($colNL && ($data['numero_lista'] ?? '') !== '') { $fields[] = "`{$colNL}`"; $params[':nl'] = (string)$data['numero_lista']; $ph[] = ':nl'; }
    if ($colCurp && ($data['curp'] ?? '') !== '') { $fields[] = "`{$colCurp}`"; $params[':curp'] = (string)$data['curp']; $ph[] = ':curp'; }
    if ($colMat && ($data['matricula'] ?? '') !== '') { $fields[] = "`{$colMat}`"; $params[':mat'] = (string)$data['matricula']; $ph[] = ':mat'; }
    if ($colGrupoId && $grupo_id !== null) { $fields[] = "`{$colGrupoId}`"; $params[':gid'] = (int)$grupo_id; $ph[] = ':gid'; }
    if ($colEscCode) { $fields[] = "`{$colEscCode}`"; $params[':esc'] = $escuela_code; $ph[] = ':esc'; }
    if ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId !== null) { $fields[] = "`{$colEscId}`"; $params[':esc_id'] = $escId; $ph[] = ':esc_id'; }
    }
    if ($colActive) {
        $fields[] = "`{$colActive}`";
        if ($colActive === 'baja') { $params[':activo'] = 0; }
        else { $params[':activo'] = in_array($colActive, ['activo','habilitado'], true) ? 1 : 'Activo'; }
        $ph[] = ':activo';
    }

    $nombreTrim = trim((string)($data['nombre'] ?? ''));
    if ($grupo_id !== null && $nombreTrim !== '') {
        $dup = admin_find_alumno_by_escuela_grupo_nombre($cols, $escuela_code, $grupo_id, $nombreTrim);
        if ($dup && !empty($dup['id'])) {
            $updData = [
                'nombre' => $nombreTrim,
                'numero_lista' => (string)($data['numero_lista'] ?? ''),
            ];
            $res = admin_update_alumno((int)$dup['id'], $updData);
            if (!empty($res['ok'])) {
                return ['ok' => true, 'msg' => 'El alumno ya existía en este grupo; se actualizó la información.', 'reused' => true];
            }
            return $res;
        }
    }

    try {
        $sql = "INSERT INTO `alumnos` (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $ph) . ")";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return ['ok' => true, 'msg' => 'Alumno creado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo crear el alumno.'];
    }
}

function admin_update_alumno(int $alumno_id, array $data): array {
    // ADMIN: EDITA ALUMNO
    $pdo = sigae_pdo();
    if (!$pdo) return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    $cols = admin_db_cols('alumnos');
    if (!$cols) return ['ok' => false, 'msg' => 'No se pudo leer la estructura de la tabla alumnos.'];
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
    $colCurp = admin_pick_col($cols, ['curp']);
    $colMat = admin_pick_col($cols, ['matricula', 'codigo_alumno', 'codigo_alumno_app', 'matrícula']);
    $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);
    if (!$colId) return ['ok' => false, 'msg' => 'No se detectó llave primaria compatible en alumnos.'];

    $sets = [];
    $params = [':id' => $alumno_id];
    if ($colNombre && isset($data['nombre'])) { $sets[] = "`{$colNombre}` = :nombre"; $params[':nombre'] = (string)$data['nombre']; }
    if ($colNL && array_key_exists('numero_lista', $data)) { $sets[] = "`{$colNL}` = :nl"; $params[':nl'] = (string)$data['numero_lista']; }
    if ($colCurp && array_key_exists('curp', $data)) { $sets[] = "`{$colCurp}` = :curp"; $params[':curp'] = (string)$data['curp']; }
    if ($colMat && array_key_exists('matricula', $data)) { $sets[] = "`{$colMat}` = :mat"; $params[':mat'] = (string)$data['matricula']; }
    if ($colFoto && array_key_exists('foto', $data)) { $sets[] = "`{$colFoto}` = :foto"; $params[':foto'] = (string)$data['foto']; }
    if (!$sets) return ['ok' => false, 'msg' => 'No hay campos para actualizar.'];

    try {
        $sql = "UPDATE `alumnos` SET " . implode(', ', $sets) . " WHERE `{$colId}` = :id LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return ['ok' => true, 'msg' => 'Alumno actualizado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo actualizar el alumno.'];
    }
}

function admin_deactivate_alumno(int $alumno_id): array {
    // ADMIN: DESACTIVA ALUMNO
    $pdo = sigae_pdo();
    if (!$pdo) return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    $cols = admin_db_cols('alumnos');
    if (!$cols) return ['ok' => false, 'msg' => 'No se pudo leer la estructura de la tabla alumnos.'];
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colActive = admin_pick_col($cols, ['activo', 'habilitado', 'estatus', 'status', 'baja']);
    if (!$colId || !$colActive) return ['ok' => false, 'msg' => 'No se detectó columna de estatus/activo para desactivar.'];

    $val = 0;
    if (in_array($colActive, ['estatus','status'], true)) $val = 'Inactivo';
    if ($colActive === 'baja') $val = 1;

    try {
        $sql = "UPDATE `alumnos` SET `{$colActive}` = :v WHERE `{$colId}` = :id LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([':v' => $val, ':id' => $alumno_id]);
        return ['ok' => true, 'msg' => 'Alumno dado de baja correctamente (baja lógica).'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo dar de baja al alumno.'];
    }
}

/**
 * Cuenta filas en alumnos con el grupo_id dado, acotadas a la escuela activa cuando la tabla lo permite.
 */
function admin_count_alumnos_in_grupo(int $grupo_id, string $escuela_code): int {
    if ($grupo_id <= 0 || $escuela_code === '') {
        return -1;
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return -1;
    }
    $cols = admin_db_cols('alumnos');
    $colGrupoId = admin_pick_col($cols, ['grupo_id']);
    if (!$colGrupoId) {
        return -1;
    }
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    $where = ["`{$colGrupoId}` = :gid"];
    $params = [':gid' => $grupo_id];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId === null) {
            return -1;
        }
        $where[] = "`{$colEscId}` = :eid";
        $params[':eid'] = $escId;
    }
    try {
        $sql = 'SELECT COUNT(*) AS c FROM `alumnos` WHERE ' . implode(' AND ', $where);
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return (int)($r['c'] ?? 0);
    } catch (Throwable $e) {
        return -1;
    }
}

function admin_verify_grupo_belongs_escuela(int $grupo_id, string $escuela_code): bool {
    if ($grupo_id <= 0 || $escuela_code === '') {
        return false;
    }
    foreach (admin_fetch_grupos($escuela_code) as $g) {
        if ((int)($g['id'] ?? 0) === $grupo_id) {
            return true;
        }
    }
    return false;
}

/**
 * Para acciones masivas: devuelve solo los IDs que existen en alumnos, pertenecen a la escuela activa
 * y tienen el grupo_id indicado.
 */
function admin_filter_alumno_ids_in_grupo(array $ids, int $grupo_id, string $escuela_code): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function (int $n): bool {
        return $n > 0;
    })));
    if ($ids === [] || $grupo_id <= 0 || $escuela_code === '') {
        return [];
    }
    if (!admin_verify_grupo_belongs_escuela($grupo_id, $escuela_code)) {
        return [];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return [];
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colGid = admin_pick_col($cols, ['grupo_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colId || !$colGid) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $where = ["`{$colId}` IN ($placeholders)", "`{$colGid}` = ?"];
    $params = array_merge($ids, [$grupo_id]);
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = ?";
        $params[] = $escuela_code;
    } elseif ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId === null) {
            return [];
        }
        $where[] = "`{$colEscId}` = ?";
        $params[] = $escId;
    } else {
        return [];
    }
    try {
        $sql = "SELECT `{$colId}` AS id FROM `alumnos` WHERE " . implode(' AND ', $where);
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $out = [];
        while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
            $out[] = (int)($row['id'] ?? 0);
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/** Elimina grupo en BD solo si pertenece a la escuela y no tiene alumnos en alumnos.grupo_id. */
function admin_delete_grupo(int $grupo_id, string $escuela_code): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if (!admin_verify_grupo_belongs_escuela($grupo_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'El grupo no existe en la escuela activa o no tiene permiso para eliminarlo.'];
    }
    $n = admin_count_alumnos_in_grupo($grupo_id, $escuela_code);
    if ($n < 0) {
        return ['ok' => false, 'msg' => 'No se pudo verificar si el grupo tiene alumnos.'];
    }
    if ($n > 0) {
        return [
            'ok' => false,
            'msg' => 'No se puede eliminar el grupo: tiene ' . $n . ' alumno(s) relacionados en la base de datos. Reasigne o elimine esos alumnos primero.',
        ];
    }
    $cols = admin_db_cols('grupos');
    $colId = admin_pick_col($cols, ['id', 'grupo_id']);
    if (!$colId) {
        return ['ok' => false, 'msg' => 'No se detectó la llave del grupo en la tabla grupos.'];
    }
    try {
        $st = $pdo->prepare("DELETE FROM `grupos` WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':id' => $grupo_id]);
        return ['ok' => true, 'msg' => 'Grupo eliminado correctamente.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo eliminar el grupo.'];
    }
}

function admin_alumno_belongs_escuela(int $alumno_id, string $escuela_code): bool {
    if ($alumno_id <= 0 || $escuela_code === '') {
        return false;
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return false;
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colId) {
        return false;
    }
    $where = ["`{$colId}` = :id"];
    $params = [':id' => $alumno_id];
    if ($colEscCode) {
        $where[] = "`{$colEscCode}` = :esc";
        $params[':esc'] = $escuela_code;
    } elseif ($colEscId) {
        $escId = admin_resolve_escuela_id_by_code($escuela_code);
        if ($escId === null) {
            return false;
        }
        $where[] = "`{$colEscId}` = :eid";
        $params[':eid'] = $escId;
    } else {
        return false;
    }
    try {
        $sql = 'SELECT 1 FROM `alumnos` WHERE ' . implode(' AND ', $where) . ' LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return (bool)$st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/** Borrado físico del alumno; solo si pertenece a la escuela activa. */
function admin_delete_alumno(int $alumno_id, string $escuela_code): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if (!admin_alumno_belongs_escuela($alumno_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'El alumno no pertenece a la escuela activa o no existe.'];
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    if (!$colId) {
        return ['ok' => false, 'msg' => 'No se detectó la llave del alumno.'];
    }
    $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);
    $oldFoto = null;
    if ($colFoto) {
        try {
            $stf = $pdo->prepare("SELECT `{$colFoto}` AS foto FROM `alumnos` WHERE `{$colId}` = :id LIMIT 1");
            $stf->execute([':id' => $alumno_id]);
            $rf = $stf->fetch(PDO::FETCH_ASSOC);
            $oldFoto = isset($rf['foto']) ? trim((string)$rf['foto']) : '';
        } catch (Throwable $e) {
            $oldFoto = null;
        }
    }
    try {
        $st = $pdo->prepare("DELETE FROM `alumnos` WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':id' => $alumno_id]);
        if ($oldFoto !== null && $oldFoto !== '') {
            admin_alumno_unlink_stored_photo($oldFoto);
        }
        return ['ok' => true, 'msg' => 'Alumno eliminado permanentemente de la base de datos.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo eliminar el alumno (puede haber registros relacionados en otras tablas).'];
    }
}

/** Ruta absoluta del directorio uploads/alumnos (junto a este script). */
function admin_alumno_foto_upload_dir(): string {
    return rtrim(str_replace('\\', '/', __DIR__), '/') . '/uploads/alumnos';
}

/** Ruta absoluta en disco para una ruta relativa guardada en BD (solo bajo uploads/alumnos/). */
function admin_alumno_foto_abs_path(string $relative): ?string {
    $rel = trim(str_replace('\\', '/', $relative));
    if ($rel === '' || !preg_match('#^uploads/alumnos/[^/]+$#', $rel)) {
        return null;
    }
    $bn = basename($rel);
    if ($bn === '' || $bn === '.' || $bn === '..') {
        return null;
    }
    return admin_alumno_foto_upload_dir() . '/' . $bn;
}

function admin_alumno_unlink_stored_photo(string $relative): void {
    $abs = admin_alumno_foto_abs_path($relative);
    if ($abs !== null && is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * Sube imagen jpg/jpeg/png, guarda en uploads/alumnos/ y actualiza columna foto.
 * @param array $file elemento $_FILES['foto_archivo']
 */
function admin_save_alumno_foto_from_upload(int $alumno_id, string $escuela_code, array $file): array {
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    if (!admin_alumno_belongs_escuela($alumno_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'El alumno no pertenece a la escuela activa.'];
    }
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'msg' => 'No se recibió ningún archivo.'];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'msg' => 'Error al subir el archivo.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'msg' => 'Archivo de subida no válido.'];
    }
    $origName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
        return ['ok' => false, 'msg' => 'Solo se permiten imágenes JPG, JPEG o PNG.'];
    }
    $mime = '';
    if (function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = (string)@finfo_file($fi, $tmp);
            finfo_close($fi);
        }
    }
    if ($mime === '') {
        $mime = (string)($file['type'] ?? '');
    }
    $allowedMime = ['image/jpeg', 'image/png'];
    if (!in_array($mime, $allowedMime, true)) {
        return ['ok' => false, 'msg' => 'El archivo no es una imagen JPEG o PNG válida.'];
    }

    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);
    if (!$colId || !$colFoto) {
        return ['ok' => false, 'msg' => 'No hay columna de foto en la tabla alumnos.'];
    }

    $oldRel = '';
    try {
        $st0 = $pdo->prepare("SELECT `{$colFoto}` AS foto FROM `alumnos` WHERE `{$colId}` = :id LIMIT 1");
        $st0->execute([':id' => $alumno_id]);
        $r0 = $st0->fetch(PDO::FETCH_ASSOC);
        $oldRel = isset($r0['foto']) ? trim((string)$r0['foto']) : '';
    } catch (Throwable $e) {
        $oldRel = '';
    }

    $dir = admin_alumno_foto_upload_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return ['ok' => false, 'msg' => 'No se pudo crear la carpeta uploads/alumnos.'];
    }
    $outExt = ($ext === 'png') ? 'png' : 'jpg';
    $newBase = 'alumno_' . $alumno_id . '_' . bin2hex(random_bytes(6)) . '.' . $outExt;
    $destFs = $dir . '/' . $newBase;
    $relPath = 'uploads/alumnos/' . $newBase;

    if (!@move_uploaded_file($tmp, $destFs)) {
        return ['ok' => false, 'msg' => 'No se pudo guardar la imagen en el servidor.'];
    }

    try {
        $st = $pdo->prepare("UPDATE `alumnos` SET `{$colFoto}` = :foto WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':foto' => $relPath, ':id' => $alumno_id]);
    } catch (Throwable $e) {
        @unlink($destFs);
        return ['ok' => false, 'msg' => 'No se pudo actualizar la ruta de la foto en la base de datos.'];
    }

    if ($oldRel !== '') {
        admin_alumno_unlink_stored_photo($oldRel);
    }

    return ['ok' => true, 'msg' => 'Foto guardada correctamente.'];
}

/**
 * Busca alumno por escuela + grupo + nombre (trim, comparación insensible a mayúsculas en nombre).
 */
function admin_find_alumno_by_escuela_grupo_nombre(array $cols, string $escuela_code, $grupo_id, string $nombre): ?array {
    $pdo = sigae_pdo();
    if (!$pdo || $grupo_id === null) {
        return null;
    }
    $nom = trim($nombre);
    if ($nom === '') {
        return null;
    }
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
    $colGrupoId = admin_pick_col($cols, ['grupo_id']);
    $colEscId = admin_pick_col($cols, ['escuela_id']);
    if (!$colId || !$colNombre || !$colGrupoId || !$colEscId) {
        return null;
    }
    $escId = admin_resolve_escuela_id_by_code($escuela_code);
    if ($escId === null) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            "SELECT `{$colId}` AS id FROM `alumnos` WHERE `{$colEscId}` = :eid AND `{$colGrupoId}` = :gid AND LOWER(TRIM(`{$colNombre}`)) = LOWER(:nom) LIMIT 1"
        );
        $st->execute([':eid' => $escId, ':gid' => (int)$grupo_id, ':nom' => $nom]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Asigna o cambia el grupo de un alumno (solo escuela activa). */
function admin_assign_alumno_grupo(int $alumno_id, int $grupo_id, string $escuela_code): array {
    if ($alumno_id <= 0 || $grupo_id <= 0 || $escuela_code === '') {
        return ['ok' => false, 'msg' => 'Datos incompletos.'];
    }
    if (!admin_alumno_belongs_escuela($alumno_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'El alumno no pertenece a la escuela activa.'];
    }
    if (!admin_verify_grupo_belongs_escuela($grupo_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'El grupo no pertenece a la escuela activa.'];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    $cols = admin_db_cols('alumnos');
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    $colGrupoId = admin_pick_col($cols, ['grupo_id']);
    if (!$colId || !$colGrupoId) {
        return ['ok' => false, 'msg' => 'La tabla alumnos no permite asignar grupo.'];
    }
    try {
        $st = $pdo->prepare("UPDATE `alumnos` SET `{$colGrupoId}` = :gid WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':gid' => $grupo_id, ':id' => $alumno_id]);
        return ['ok' => true, 'msg' => 'Grupo actualizado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo actualizar el grupo.'];
    }
}

/** Etiqueta legible para un grupo (grado + grupo, sin claves técnicas). */
function admin_grupo_label(array $g): string {
    $a = trim((string)($g['grado'] ?? ''));
    $b = trim((string)($g['grupo'] ?? ''));
    $t = trim($a . ' ' . $b);
    return $t !== '' ? $t : ('Grupo #' . (int)($g['id'] ?? 0));
}

/** Una fila de escuela por id (mismo esquema que admin_fetch_escuelas). */
function admin_get_escuela_by_id(int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    foreach (admin_fetch_escuelas() as $r) {
        if ((int)($r['id'] ?? 0) === $id) {
            return $r;
        }
    }
    return null;
}

function admin_update_escuela_nombre(int $escuela_id, string $nombre): array {
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'El nombre no puede quedar vacío.'];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    $cols = admin_db_cols('escuelas');
    $colId = admin_pick_col($cols, ['id', 'escuela_id']);
    $colName = admin_pick_col($cols, ['nombre', 'name', 'plantel', 'escuela', 'descripcion', 'titulo']);
    if (!$colId || !$colName) {
        return ['ok' => false, 'msg' => 'No se detectó columna de nombre en escuelas.'];
    }
    try {
        $st = $pdo->prepare("UPDATE `escuelas` SET `{$colName}` = :n WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':n' => $nombre, ':id' => $escuela_id]);
        return ['ok' => true, 'msg' => 'Escuela actualizada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar el nombre.'];
    }
}

/**
 * Actualiza nombre corto, nombre completo institucional y CCT SEP (si existen columnas).
 * No escribe en la columna CCT si es la misma que la clave interna de la escuela (evita romper códigos tipo 88).
 */
function admin_update_escuela_panel(int $escuela_id, string $nombre, string $nombre_completo, string $cct_sep): array {
    $nombre = trim($nombre);
    if ($nombre === '') {
        return ['ok' => false, 'msg' => 'El nombre no puede quedar vacío.'];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    sigae_escuelas_ensure_identity_columns($pdo);
    $cols = admin_db_cols('escuelas');
    $colId = admin_pick_col($cols, ['id', 'escuela_id']);
    $colName = admin_pick_col($cols, ['nombre', 'name', 'plantel', 'escuela', 'descripcion', 'titulo']);
    $colCode = admin_pick_col($cols, ['clave', 'escuela_code', 'codigo', 'code']);
    if (!$colId || !$colName) {
        return ['ok' => false, 'msg' => 'No se detectó estructura de escuelas.'];
    }
    $sets = ["`{$colName}` = :n"];
    $params = [':n' => $nombre, ':id' => $escuela_id];
    $colNC = admin_pick_col($cols, ['nombre_completo', 'nombre_oficial', 'denominacion']);
    if ($colNC) {
        $sets[] = "`{$colNC}` = :nc";
        $params[':nc'] = trim($nombre_completo);
    }
    $colCctSep = admin_pick_col($cols, ['cct_sep', 'clave_sep']);
    $colCctPlantel = $colCctSep ?: (in_array('cct', $cols, true) && $colCode !== 'cct' ? 'cct' : null);
    if ($colCctPlantel) {
        $sets[] = "`{$colCctPlantel}` = :cct";
        $params[':cct'] = trim($cct_sep);
    }
    try {
        $st = $pdo->prepare('UPDATE `escuelas` SET ' . implode(', ', $sets) . " WHERE `{$colId}` = :id LIMIT 1");
        $st->execute($params);
        return ['ok' => true, 'msg' => 'Escuela actualizada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar.'];
    }
}

/** Elimina escuela solo si no tiene grupos registrados. */
function admin_delete_escuela_if_empty(int $escuela_id): array {
    if ($escuela_id <= 0) {
        return ['ok' => false, 'msg' => 'Identificador no válido.'];
    }
    $row = admin_get_escuela_by_id($escuela_id);
    if (!$row) {
        return ['ok' => false, 'msg' => 'Escuela no encontrada.'];
    }
    $code = (string)($row['code'] ?? '');
    if ($code !== '' && admin_fetch_grupos($code)) {
        return ['ok' => false, 'msg' => 'No se puede eliminar: la escuela tiene grupos. Elimine primero los grupos.'];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    $cols = admin_db_cols('escuelas');
    $colId = admin_pick_col($cols, ['id', 'escuela_id']);
    if (!$colId) {
        return ['ok' => false, 'msg' => 'No se detectó llave en escuelas.'];
    }
    try {
        $st = $pdo->prepare("DELETE FROM `escuelas` WHERE `{$colId}` = :id LIMIT 1");
        $st->execute([':id' => $escuela_id]);
        return ['ok' => true, 'msg' => 'Escuela eliminada.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo eliminar (puede haber datos relacionados).'];
    }
}

function admin_update_grupo_datos(int $grupo_id, string $escuela_code, string $grado, string $grupo, string $turno): array {
    $grado = trim($grado);
    $grupo = trim($grupo);
    if ($grupo_id <= 0 || !admin_verify_grupo_belongs_escuela($grupo_id, $escuela_code)) {
        return ['ok' => false, 'msg' => 'Grupo no válido para la escuela activa.'];
    }
    if ($grado === '' || $grupo === '') {
        return ['ok' => false, 'msg' => 'Grado y grupo son obligatorios.'];
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        return ['ok' => false, 'msg' => 'Sin conexión a MySQL.'];
    }
    $cols = admin_db_cols('grupos');
    $colId = admin_pick_col($cols, ['id', 'grupo_id']);
    $colGrado = admin_pick_col($cols, ['grado', 'grado_id']);
    $colGrupo = admin_pick_col($cols, ['grupo', 'letra', 'grupo_letra']);
    $colTurno = admin_pick_col($cols, ['turno', 'turno_id']);
    $colKey = admin_pick_col($cols, ['grupo_key', 'group_key']);
    if (!$colId || !$colGrado || !$colGrupo) {
        return ['ok' => false, 'msg' => 'Estructura de tabla grupos incompatible.'];
    }
    $newKey = $grado . $grupo;
    try {
        $sets = ["`{$colGrado}` = :grado", "`{$colGrupo}` = :grupo"];
        $params = [':grado' => $grado, ':grupo' => $grupo, ':id' => $grupo_id];
        if ($colTurno) {
            $sets[] = "`{$colTurno}` = :turno";
            $params[':turno'] = $turno;
        }
        if ($colKey) {
            $sets[] = "`{$colKey}` = :gk";
            $params[':gk'] = $newKey;
        }
        $sql = 'UPDATE `grupos` SET ' . implode(', ', $sets) . " WHERE `{$colId}` = :id LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return ['ok' => true, 'msg' => 'Grupo actualizado.'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'No se pudo guardar (¿duplicado de grado/grupo?).'];
    }
}

function admin_find_alumno_by_unique(array $cols, array $row): ?array {
    $pdo = sigae_pdo();
    if (!$pdo) return null;
    $colId = admin_pick_col($cols, ['id', 'alumno_id']);
    if (!$colId) return null;
    $colCurp = admin_pick_col($cols, ['curp']);
    $colMat = admin_pick_col($cols, ['matricula', 'codigo_alumno', 'codigo_alumno_app', 'matrícula']);
    try {
        if ($colCurp && !empty($row['curp'])) {
            $st = $pdo->prepare("SELECT `{$colId}` AS id FROM `alumnos` WHERE `{$colCurp}` = :v LIMIT 1");
            $st->execute([':v' => (string)$row['curp']]);
            $r = $st->fetch();
            return $r ?: null;
        }
        if ($colMat && !empty($row['matricula'])) {
            $st = $pdo->prepare("SELECT `{$colId}` AS id FROM `alumnos` WHERE `{$colMat}` = :v LIMIT 1");
            $st->execute([':v' => (string)$row['matricula']]);
            $r = $st->fetch();
            return $r ?: null;
        }
        return null;
    } catch (Throwable $e) {
        return null;
    }
}

$valid_user = 'miromdocente';
$valid_pass = 'Mirom2026!';
$docente_nombre = 'Miguel Ángel Robles';
$students_by_group = json_decode(<<<'JSON'
{
  "1A": [
    {
      "id": "1A1",
      "nl": 1,
      "nombre": "ACEVEDO VEGA YAJAIRA JACQUELINE",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A2",
      "nl": 2,
      "nombre": "ALDRETE GARCIA JONATHAN AXEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A3",
      "nl": 3,
      "nombre": "ANGUIANO PACHECO HILARY ROCIO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A4",
      "nl": 4,
      "nombre": "BAÑUELOS PLASCENCIA PAULINA JOCELYN",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A5",
      "nl": 5,
      "nombre": "BENITEZ HERNANDEZ DENIS VALENTINA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A6",
      "nl": 6,
      "nombre": "BERNAL SANCHEZ MIA NICOLE",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A7",
      "nl": 7,
      "nombre": "CELIS AREVALO DOMINIC MATEO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A8",
      "nl": 8,
      "nombre": "COLES DE HORTA JOSEMARIA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A9",
      "nl": 9,
      "nombre": "CRUZ BALTAZAR ABRIL MONCERRAT",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A10",
      "nl": 10,
      "nombre": "CURIEL HARO JOSUE ISRAEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A11",
      "nl": 11,
      "nombre": "DIAZ MORENO XIMENA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A12",
      "nl": 12,
      "nombre": "DOÑO ROMO SANTIAGO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A13",
      "nl": 13,
      "nombre": "GALLEGOS ALCALA JADE JAZMIN",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A14",
      "nl": 14,
      "nombre": "GARCIA GARCIA CRISTOBAL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A15",
      "nl": 15,
      "nombre": "GARCIA PICENO ALEXA GABRIELA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A16",
      "nl": 16,
      "nombre": "GONZALEZ MARTINEZ VICTORIA ABIGAIL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A17",
      "nl": 17,
      "nombre": "HERNANDEZ SANCHEZ ADRIANA MONSERRAT",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A18",
      "nl": 18,
      "nombre": "HERRERA RUBIO JOHAN JOSUE",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A19",
      "nl": 19,
      "nombre": "HUERTA MUÑOZ MARIO ISRAEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A20",
      "nl": 20,
      "nombre": "JARDON VAZQUEZ CRISTOPHER ALEXANDER",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A21",
      "nl": 21,
      "nombre": "LOPEZ HERNANDEZ NAOMI",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A22",
      "nl": 22,
      "nombre": "LUNA DELGADO BLANCA GUADALUPE",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A23",
      "nl": 23,
      "nombre": "MARTINEZ BERMEJO AXEL URIEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A24",
      "nl": 24,
      "nombre": "MEDINA LOPEZ JIMENA YUVIRITZI",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A25",
      "nl": 25,
      "nombre": "MUÑOZ GARCIA EDWIN MIGUEL ANGEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A26",
      "nl": 26,
      "nombre": "OROZCO IBARRA MELANIE ALONDRA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A27",
      "nl": 27,
      "nombre": "PADILLA MACIAS OCTAVIO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A28",
      "nl": 28,
      "nombre": "PEDROZA MARTINEZ ABRIL STEPHANIA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A29",
      "nl": 29,
      "nombre": "PEREZ SANCHEZ DYLAN ALEXIS",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A30",
      "nl": 30,
      "nombre": "RAMIREZ LOPEZ PEDRO DANIEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A31",
      "nl": 31,
      "nombre": "REYNA ALCALA XIMENA PATRICIA",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A32",
      "nl": 32,
      "nombre": "RODRIGUEZ AVILA ZAID GERARDO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A33",
      "nl": 33,
      "nombre": "ROJAS HERNANDEZ BRANDON MISAEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A34",
      "nl": 34,
      "nombre": "SALAZAR LANDEROS ANDRES EMANUEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A35",
      "nl": 35,
      "nombre": "SANCHEZ IBARRA DYLAN ABEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A36",
      "nl": 36,
      "nombre": "SAUCEDO CASTAÑEDA ALEXA MAYTE",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A37",
      "nl": 37,
      "nombre": "TORRES GONZALEZ JESUS ALEJANDRO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A38",
      "nl": 38,
      "nombre": "TORRES SANDOVAL JAZMIN MERCEDES",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A39",
      "nl": 39,
      "nombre": "VALIENTE PINALES SERGIO ISAI",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A40",
      "nl": 40,
      "nombre": "VEGA ALVAREZ IKER URIEL",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A41",
      "nl": 41,
      "nombre": "VILLARREAL DE JESUS DERECK SAID",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A42",
      "nl": 42,
      "nombre": "VELAZQUEZ ORDORICA RENATO JESUS ANTONIO",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    },
    {
      "id": "1A43",
      "nl": 43,
      "nombre": "RAMÍREZ COVARRUBIAS ABEL ZAHID",
      "grado": "1",
      "grupo": "A",
      "materia": "Historia"
    }
  ],
  "1B": [
    {
      "id": "1B1",
      "nl": 1,
      "nombre": "AGUILAR GARCIA KAITLIN YESENIA",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B2",
      "nl": 2,
      "nombre": "ANAYA ROBLEDO BRAYAN YAHIR",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B3",
      "nl": 3,
      "nombre": "ARTEAGA OÑATE ANGEL RODRIGO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B4",
      "nl": 4,
      "nombre": "BAUTISTA ROSAS VALERIA MONSERRAT",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B5",
      "nl": 5,
      "nombre": "BERNAL CONTRERAS JENNIFER HACIEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B6",
      "nl": 6,
      "nombre": "CARDENAS RIOS ALAN ALBERTO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B7",
      "nl": 7,
      "nombre": "CASTRO HERNANDEZ JOSE ANTONIO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B8",
      "nl": 8,
      "nombre": "CERVANTES PUGA XIMENA ITZEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B9",
      "nl": 9,
      "nombre": "CONCHAS ALCARAZ ABRAHAM UZIEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B10",
      "nl": 10,
      "nombre": "CRUZ PROAÑO MARIA GUADALUPE",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B11",
      "nl": 11,
      "nombre": "DE JESUS FLORES CAMILA YAMILET",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B12",
      "nl": 12,
      "nombre": "DIAZ SUAREZ BRILLITH JANERY",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B13",
      "nl": 13,
      "nombre": "ESPARZA TOPETE BRIGITTE JULIETT",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B14",
      "nl": 14,
      "nombre": "ESTRADA URISTA AIRIN NIKOLE",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B15",
      "nl": 15,
      "nombre": "GALLEGOS AVALOS JONATHAN GEOVANI",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B16",
      "nl": 16,
      "nombre": "GARCIA GOMEZ ASHLEY SUGEY",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B17",
      "nl": 17,
      "nombre": "GOMEZ MARTINEZ TANIA SOFIA",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B18",
      "nl": 18,
      "nombre": "GONZALEZ NUÑO JUAN PABLO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B19",
      "nl": 19,
      "nombre": "HERNANDEZ LOPEZ JONATHAN ALEJANDRO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B20",
      "nl": 20,
      "nombre": "HERRERA CERVANTES EDUARDO EMANUEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B21",
      "nl": 21,
      "nombre": "IBARRA NUÑEZ JADE AMBER ADALY",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B22",
      "nl": 22,
      "nombre": "JAVIER CARDENAS HECTOR SAHID",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B23",
      "nl": 23,
      "nombre": "LOPEZ IBARRA DYLAN EMMANUEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B24",
      "nl": 24,
      "nombre": "MACIAS HERNANDEZ GRECIA MILAN",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B25",
      "nl": 25,
      "nombre": "MARTINEZ ORTEGA MIGUEL ANGEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B26",
      "nl": 26,
      "nombre": "MEJIA GUTIERREZ SOFIA",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B27",
      "nl": 27,
      "nombre": "MUNDO NAVARRO MARIAM YERALDIN",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B28",
      "nl": 28,
      "nombre": "MURILLO ORTIZ KEILA MITZHUL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B29",
      "nl": 29,
      "nombre": "NUÑEZ ESTRADA LUIS MARTIN",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B30",
      "nl": 30,
      "nombre": "ORTIZ TRIGUEROS EDWIN DAMIAN",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B31",
      "nl": 31,
      "nombre": "PADILLA SAUCEDO JAIME ALFONZO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B32",
      "nl": 32,
      "nombre": "PEÑA GONZALEZ ERNESTO DANIEL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B33",
      "nl": 33,
      "nombre": "PREZA HERNANDEZ AYLIN ANTONELLA",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B34",
      "nl": 34,
      "nombre": "RAMIREZ AGUAYO RANDY TADEO CHISTOPHER",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B35",
      "nl": 35,
      "nombre": "RAMOS CEJA RENATA QUETZALLI",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B36",
      "nl": 36,
      "nombre": "RICO VILLARREAL JUAN PABLO MOISES",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B37",
      "nl": 37,
      "nombre": "RODRIGUEZ SALCEDO JENNIFER MONTSERRATH",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B38",
      "nl": 38,
      "nombre": "ROJO HERRERA KIMBERLY NAOMI",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B39",
      "nl": 39,
      "nombre": "SALDIVAR AGUAYO AILIN ARAXI",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B40",
      "nl": 40,
      "nombre": "SANDOVAL BALDERRAMA IKER PAUL",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B41",
      "nl": 41,
      "nombre": "SIORDIA RAMIREZ VICTOR EZAU",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B42",
      "nl": 42,
      "nombre": "TORRES JAUREGUI MAURO SANTIAGO",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B43",
      "nl": 43,
      "nombre": "TRUJILLO CORTÉS MERY DEE ARIANA",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B44",
      "nl": 44,
      "nombre": "VALLADARES GONZALEZ JESUS SALVADOR",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    },
    {
      "id": "1B45",
      "nl": 45,
      "nombre": "VELAZCO RUVALCABA EMILY GUADALUPE",
      "grado": "1",
      "grupo": "B",
      "materia": "Historia"
    }
  ],
  "1C": [
    {
      "id": "1C1",
      "nl": 1,
      "nombre": "ALCANTAR RAMIREZ RENATA ELIZA",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C2",
      "nl": 2,
      "nombre": "ANDRADE ESTRADA VANESSA JACQUELINE",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C3",
      "nl": 3,
      "nombre": "AVILA ALCALA ANGEL MANUEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C4",
      "nl": 4,
      "nombre": "BECERRA ESTRADA AXEL LEONEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C5",
      "nl": 5,
      "nombre": "BERNAL ESPARZA EDGAR SAID",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C6",
      "nl": 6,
      "nombre": "CARDENAS SIERRA ROBERTO GAEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C7",
      "nl": 7,
      "nombre": "CEJA LEDEZMA DILAN URIEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C8",
      "nl": 8,
      "nombre": "CHAVARRIA MUÑIZ ANA MARIA",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C9",
      "nl": 9,
      "nombre": "CORONADO ALCALA SUSANA ADANET",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C10",
      "nl": 10,
      "nombre": "CORTEZ AVILA DYLAN JARED",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C11",
      "nl": 11,
      "nombre": "CUEVAS MENDOZA JUAN JESUS",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C12",
      "nl": 12,
      "nombre": "DEL REAL LUNA DHARIUS ADAN",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C13",
      "nl": 13,
      "nombre": "DOMINGUEZ GUZMAN ANGEL GABRIEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C14",
      "nl": 14,
      "nombre": "ESPINOSA GONZALEZ OMAR SAHID",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C15",
      "nl": 15,
      "nombre": "FREGOSO MACIAS GIOVANNI ASAEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C16",
      "nl": 16,
      "nombre": "GAMEZ CUEVAS ASHLEY NICOL GUADALUPE",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C17",
      "nl": 17,
      "nombre": "GARCIA LOPEZ XIMENA ESCARLET",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C18",
      "nl": 18,
      "nombre": "GUZMAN CRUZ EVELYN RUBI",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C19",
      "nl": 19,
      "nombre": "HERNANDEZ ROSAS ASHLY ANAHI",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C20",
      "nl": 20,
      "nombre": "HILARIO TORRES DIEGO ALEXANDER",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C21",
      "nl": 21,
      "nombre": "INFANTE JAVANA JONATHAN ALEJANDRO",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C22",
      "nl": 22,
      "nombre": "IÑIGUEZ GALINDO VICENTE YAMIL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C23",
      "nl": 23,
      "nombre": "LOPEZ ALVAREZ ANGEL URIEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C24",
      "nl": 24,
      "nombre": "LOPEZ RAMIREZ LEONARDO GAEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C25",
      "nl": 25,
      "nombre": "MARQUEZ GALVAN OMAR EDUARDO",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C26",
      "nl": 26,
      "nombre": "MAYORGA BERNAL BRITANI GUADALUPE",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C27",
      "nl": 27,
      "nombre": "MUÑOZ ALVAREZ ZAIDA MELISA",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C28",
      "nl": 28,
      "nombre": "ORTIZ VAZQUEZ EMILIANO",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C29",
      "nl": 29,
      "nombre": "PAREDES ZEPEDA ERICK RAMSES",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C30",
      "nl": 30,
      "nombre": "PEREZ GONZALEZ MILAGROS",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C31",
      "nl": 31,
      "nombre": "RAMIREZ HERNANDEZ ANGEL LEONARDO",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C32",
      "nl": 32,
      "nombre": "REYES NIETO KENIA YAMILETH",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C33",
      "nl": 33,
      "nombre": "RIVERA QUEVEDO ALDO YAHEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C34",
      "nl": 34,
      "nombre": "ROJAS GARCIA DOMINIKC ADRIAN",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C35",
      "nl": 35,
      "nombre": "RUIZ VICTORIO MARIZA HAZEL",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C36",
      "nl": 36,
      "nombre": "SANCHEZ BARAJAS EVELIN VALENTINA",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C37",
      "nl": 37,
      "nombre": "SANTOYO MURILLO TANIA LIZETH",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C38",
      "nl": 38,
      "nombre": "SOLANO BOLAÑOS ITZIA ALEJANDRA",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C39",
      "nl": 39,
      "nombre": "TORRES MARTINEZ LILIAN MONSERRAT",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C40",
      "nl": 40,
      "nombre": "TRUJILLO CORTES MESLY CITLALY",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C41",
      "nl": 41,
      "nombre": "VAZQUEZ MARTINEZ ANGEL MATIAS",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    },
    {
      "id": "1C42",
      "nl": 42,
      "nombre": "VELAZQUEZ VAZQUEZ ALVARO ROMAN",
      "grado": "1",
      "grupo": "C",
      "materia": "Historia"
    }
  ]
}
JSON, true);

/**
 * Si no hay lista explícita para 2° (ej. 2A, 2B), clona desde 1° con ids y grado corregidos.
 */
function ensure_grade_grid_groups(array $students_by_group) {
    $clones = [
        '2A' => '1A',
        '2B' => '1B',
        '2C' => '1C',
    ];
    foreach ($clones as $newKey => $srcKey) {
        if (isset($students_by_group[$newKey]) || !isset($students_by_group[$srcKey])) {
            continue;
        }
        $prefixLen = strlen($srcKey);
        $grado = $newKey[0];
        $grupo = $newKey[1];
        $clone = [];
        foreach ($students_by_group[$srcKey] as $row) {
            $row['id'] = $newKey . substr($row['id'], $prefixLen);
            $row['grado'] = $grado;
            $row['grupo'] = $grupo;
            $clone[] = $row;
        }
        $students_by_group[$newKey] = $clone;
    }
    return $students_by_group;
}

$students_by_group = ensure_grade_grid_groups($students_by_group);

if (!isset($_SESSION['records'])) {
    $_SESSION['records'] = [
        'reporte' => [],
        'bitacora' => []
    ];
}

$escuelas_sigae = [
    '88' => 'Secundaria 88',
    '142' => 'Secundaria 142',
    '145' => 'Secundaria 145',
];

if (isset($_GET['logout'])) {
    unset($_SESSION['escuela_seleccionada']);
    session_destroy();
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $user = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    if ($user === $valid_user && $pass === $valid_pass) {
        $_SESSION['logged_in'] = true;
        $_SESSION['docente_nombre'] = $docente_nombre;
        $_SESSION['username'] = $valid_user;
        unset($_SESSION['escuela_seleccionada']);
        header('Location: index.php?page=welcome');
        exit;
    } else {
        $error = 'Usuario o contraseña incorrectos.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'select_escuela') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $code = (string)($_POST['escuela'] ?? '');
    if (isset($escuelas_sigae[$code])) {
        $_SESSION['escuela_seleccionada'] = $code;
        $redir = (string)($_POST['redirect_to'] ?? '');
        if ($redir === 'admin_escuelas') {
            header('Location: index.php?page=admin_escuelas&ok=1&msg=' . urlencode('Escuela seleccionada como activa.'));
        } else {
            header('Location: index.php?page=menu');
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_record') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $type = $_POST['record_type'] ?? 'bitacora';
    $student_id = $_POST['student_id'] ?? '';
    $group_key = $_POST['group_key'] ?? '';
    $payload = [
        'student_id' => $student_id,
        'fecha' => date('d/m/Y H:i'),
        'categoria' => trim($_POST['categoria'] ?? ''),
        'observaciones' => trim($_POST['observaciones'] ?? ''),
        'pasos' => trim($_POST['pasos'] ?? ''),
        'estatus' => trim($_POST['estatus'] ?? 'Abierto'),
        'grupo_key' => $group_key,
        'grado' => (string)($_POST['grado'] ?? ''),
        'grupo' => (string)($_POST['grupo'] ?? ''),
        'materia' => (string)($_POST['materia'] ?? ''),
        'escuela_code' => (string)($_SESSION['escuela_seleccionada'] ?? ''),
        'docente_nombre' => (string)($_SESSION['docente_nombre'] ?? ''),
        'username' => (string)($_SESSION['username'] ?? ''),
    ];
    $saved_db = false;
    try {
        // GUARDA BITÁCORA (MySQL) cuando $type === 'bitacora'
        // GUARDA REPORTES (MySQL) cuando $type === 'reporte'
        $saved_db = db_insert_record((string)$type, $payload);
    } catch (Throwable $e) {
        $saved_db = false;
    }
    $module = $_POST['module'] ?? 'bitacora';
    if ($saved_db) {
        header('Location: index.php?page=list&module=' . urlencode($module) . '&grado=' . urlencode($_POST['grado']) . '&grupo=' . urlencode($_POST['grupo']) . '&materia=' . urlencode($_POST['materia']) . '&saved=1');
    } else {
        header('Location: index.php?page=form&module=' . urlencode($module) . '&grado=' . urlencode($_POST['grado']) . '&grupo=' . urlencode($_POST['grupo']) . '&materia=' . urlencode($_POST['materia']) . '&student=' . urlencode($student_id) . '&error=record_save');
    }
    exit;
}

// Bitácora/Reportes — anulación y validación institucional (sin borrado físico).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'br_update_estado') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $type = (string)($_POST['record_type'] ?? 'bitacora'); // bitacora|reporte
    $table = ($type === 'reporte') ? 'reportes' : 'bitacoras';
    $id = (int)($_POST['record_id'] ?? 0);
    $op = (string)($_POST['op'] ?? '');
    $grado_post = (string)($_POST['grado'] ?? '1');
    $grupo_post = (string)($_POST['grupo'] ?? 'A');
    $materia_post = (string)($_POST['materia'] ?? 'Historia');
    $student_id = (string)($_POST['student_id'] ?? '');
    $module = (string)($_POST['module'] ?? ($type === 'reporte' ? 'reporte' : 'bitacora'));

    $back = 'index.php?page=form&module=' . urlencode($module) .
        '&grado=' . urlencode($grado_post) . '&grupo=' . urlencode($grupo_post) . '&materia=' . urlencode($materia_post) .
        '&student=' . urlencode($student_id);

    if ($id <= 0 || ($op !== 'anular' && $op !== 'validar')) {
        header('Location: ' . $back . '&error=br_estado');
        exit;
    }

    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $back . '&error=br_db');
        exit;
    }
    br_ensure_schema($pdo);

    $username = (string)($_SESSION['username'] ?? '');
    $docente = (string)($_SESSION['docente_nombre'] ?? '');

    try {
        if ($op === 'anular') {
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if ($motivo === '') {
                header('Location: ' . $back . '&error=br_motivo');
                exit;
            }
            $st = $pdo->prepare(
                "UPDATE `{$table}` 
                 SET estado_registro = 'anulado',
                     anulado_motivo = :motivo,
                     anulado_at = NOW(),
                     anulado_por_username = :u,
                     anulado_por_docente = :d
                 WHERE id = :id
                 LIMIT 1"
            );
            $st->execute([':motivo' => $motivo, ':u' => $username, ':d' => $docente, ':id' => $id]);
        } else { // validar
            $st = $pdo->prepare(
                "UPDATE `{$table}` 
                 SET estado_registro = 'validado',
                     validado_at = NOW(),
                     validado_por_username = :u,
                     validado_por_docente = :d
                 WHERE id = :id
                 LIMIT 1"
            );
            $st->execute([':u' => $username, ':d' => $docente, ':id' => $id]);
        }
        header('Location: ' . $back . '&saved=1');
        exit;
    } catch (Throwable $e) {
        header('Location: ' . $back . '&error=br_estado');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'expediente_save_padecimientos') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $app = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $aid = (int)($_POST['alumno_id'] ?? 0);
    $gd = (string)($_POST['grado'] ?? '1');
    $gp = (string)($_POST['grupo'] ?? 'A');
    $mat = (string)($_POST['materia'] ?? 'Historia');
    $tri = isset($_POST['trimestre']) ? (int)$_POST['trimestre'] : 1;
    if ($tri < 1 || $tri > 3) {
        $tri = 1;
    }
    $pid = isset($_POST['periodo_id']) ? (int)$_POST['periodo_id'] : 0;
    $pad = mb_substr(trim((string)($_POST['padecimientos'] ?? '')), 0, 8000);
    $back = $app . '?' . http_build_query([
        'page' => 'expediente',
        'student' => (string)$aid,
        'grado' => $gd,
        'grupo' => $gp,
        'materia' => $mat,
        'trimestre' => $tri,
        'periodo_id' => $pid > 0 ? $pid : null,
    ]);
    $pdo = sigae_pdo();
    if (!$pdo || $esc === '' || $aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
        header('Location: ' . $back . '&exp_err=1');
        exit;
    }
    expediente_save_padecimientos_db($pdo, $aid, $esc, $pad);
    header('Location: ' . $back . '&exp_ok=pad');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'expediente_save_desarrollo') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $app = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $aid = (int)($_POST['alumno_id'] ?? 0);
    $gd = (string)($_POST['grado'] ?? '1');
    $gp = (string)($_POST['grupo'] ?? 'A');
    $mat = (string)($_POST['materia'] ?? 'Historia');
    $mod = trim((string)($_POST['module'] ?? 'alumnos'));
    if ($mod === '') {
        $mod = 'alumnos';
    }
    $tri = isset($_POST['trimestre']) ? (int)$_POST['trimestre'] : 1;
    if ($tri < 1 || $tri > 3) {
        $tri = 1;
    }
    $pid = isset($_POST['periodo_id']) ? (int)$_POST['periodo_id'] : 0;
    $des = (string)($_POST['desarrollo_alumno'] ?? '');
    $back = $app . '?' . http_build_query(array_filter([
        'page' => 'expediente',
        'student' => (string)$aid,
        'grado' => $gd,
        'grupo' => $gp,
        'materia' => $mat,
        'module' => $mod,
        'trimestre' => $tri,
        'periodo_id' => $pid > 0 ? $pid : null,
    ], static function ($v) {
        return $v !== null && $v !== '';
    }));
    $pdo = sigae_pdo();
    if (!$pdo || $esc === '' || $aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
        header('Location: ' . $back . '&exp_err=1');
        exit;
    }
    expediente_save_desarrollo_alumno_db($pdo, $aid, $esc, $des);
    header('Location: ' . $back . '&exp_ok=des');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'expediente_upload_doc') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $app = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $aid = (int)($_POST['alumno_id'] ?? 0);
    $gd = (string)($_POST['grado'] ?? '1');
    $gp = (string)($_POST['grupo'] ?? 'A');
    $mat = (string)($_POST['materia'] ?? 'Historia');
    $tri = isset($_POST['trimestre']) ? (int)$_POST['trimestre'] : 1;
    if ($tri < 1 || $tri > 3) {
        $tri = 1;
    }
    $pid = isset($_POST['periodo_id']) ? (int)$_POST['periodo_id'] : 0;
    $back = $app . '?' . http_build_query([
        'page' => 'expediente',
        'student' => (string)$aid,
        'grado' => $gd,
        'grupo' => $gp,
        'materia' => $mat,
        'trimestre' => $tri,
        'periodo_id' => $pid > 0 ? $pid : null,
    ]);
    $pdo = sigae_pdo();
    $file = $_FILES['expediente_archivo'] ?? null;
    if (!$pdo || $esc === '' || $aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc) || !is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        header('Location: ' . $back . '&exp_err=doc');
        exit;
    }
    $maxBytes = 8 * 1024 * 1024;
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        header('Location: ' . $back . '&exp_err=size');
        exit;
    }
    $nameOrig = (string)($file['name'] ?? 'documento');
    $ext = strtolower(pathinfo($nameOrig, PATHINFO_EXTENSION));
    $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($ext, $allowed, true)) {
        header('Location: ' . $back . '&exp_err=type');
        exit;
    }
    $mime = 'application/octet-stream';
    if (function_exists('mime_content_type')) {
        $mt = @mime_content_type((string)($file['tmp_name'] ?? ''));
        if (is_string($mt) && $mt !== '') {
            $mime = $mt;
        }
    }
    $dir = expediente_docs_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        header('Location: ' . $back . '&exp_err=dir');
        exit;
    }
    $base = 'exp_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $esc) . '_' . $aid . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destAbs = $dir . '/' . $base;
    if (!@move_uploaded_file((string)$file['tmp_name'], $destAbs)) {
        header('Location: ' . $back . '&exp_err=up');
        exit;
    }
    $rel = 'expedientes/docs/' . $base;
    if (!expediente_insert_documento($pdo, $aid, $esc, $rel, $nameOrig, $mime)) {
        @unlink($destAbs);
        header('Location: ' . $back . '&exp_err=db');
        exit;
    }
    header('Location: ' . $back . '&exp_ok=doc');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'expediente_save_bap') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $app = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $aid = (int)($_POST['alumno_id'] ?? 0);
    $gd = (string)($_POST['grado'] ?? '1');
    $gp = (string)($_POST['grupo'] ?? 'A');
    $mat = (string)($_POST['materia'] ?? 'Historia');
    $mod = trim((string)($_POST['module'] ?? 'alumnos'));
    if ($mod === '') {
        $mod = 'alumnos';
    }
    $tri = isset($_POST['trimestre']) ? (int)$_POST['trimestre'] : 1;
    if ($tri < 1 || $tri > 3) {
        $tri = 1;
    }
    $pid = isset($_POST['periodo_id']) ? (int)$_POST['periodo_id'] : 0;
    $back = $app . '?' . http_build_query(array_filter([
        'page' => 'expediente',
        'student' => (string)$aid,
        'grado' => $gd,
        'grupo' => $gp,
        'materia' => $mat,
        'module' => $mod,
        'trimestre' => $tri,
        'periodo_id' => $pid > 0 ? $pid : null,
    ], static function ($v) {
        return $v !== null && $v !== '';
    }));
    $pdo = sigae_pdo();
    if (!$pdo || $esc === '' || $aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
        header('Location: ' . $back . '&exp_err=bap');
        exit;
    }
    $cat = trim((string)($_POST['bap_categoria'] ?? ''));
    $bar = trim((string)($_POST['bap_barrera'] ?? ''));
    $aj = trim((string)($_POST['bap_ajuste'] ?? ''));
    if (!bap_insert($pdo, $aid, $esc, $cat, $bar, $aj)) {
        header('Location: ' . $back . '&exp_err=bap');
        exit;
    }
    header('Location: ' . $back . '&exp_ok=bap');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_attendance') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $asist_redir = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $grado_post = (string)($_POST['grado'] ?? '1');
    $grupo_post = (string)($_POST['grupo'] ?? 'A');
    $materia_post = (string)($_POST['materia'] ?? 'Historia');
    $attendance_date = (string)($_POST['attendance_date'] ?? date('Y-m-d'));
    $group_key_post = $grado_post . $grupo_post;
    $esc_asist = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $q_asist = http_build_query([
        'page' => 'list',
        'module' => 'asistencias',
        'grado' => $grado_post,
        'grupo' => $grupo_post,
        'materia' => $materia_post,
        'attendance_date' => $attendance_date,
    ]);
    if ($esc_asist === '') {
        header('Location: ' . $asist_redir . '?' . $q_asist . '&error=asistencia_escuela');
        exit;
    }
    $gid_asist = asistencias_resolve_grupo_id($esc_asist, $grado_post, $grupo_post);
    if ($gid_asist === null) {
        header('Location: ' . $asist_redir . '?' . $q_asist . '&error=asistencia_grupo');
        exit;
    }
    $items_post = $_POST['attendance'] ?? [];
    if (!is_array($items_post)) {
        $items_post = [];
    }
    $mins_post = $_POST['attendance_min'] ?? [];
    if (!is_array($mins_post)) {
        $mins_post = [];
    }
    $items_merged = [];
    foreach ($items_post as $aid_k => $est_v) {
        $est_s = is_string($est_v) ? $est_v : 'Asistencia';
        $rawM = $mins_post[$aid_k] ?? null;
        $items_merged[(string)$aid_k] = [
            'estado' => $est_s,
            'minutos_retardo' => ($rawM !== null && $rawM !== '') ? (int)$rawM : null,
        ];
    }
    $doc_asist = (string)($_SESSION['docente_nombre'] ?? '');
    if (!asistencias_save_batch($esc_asist, $gid_asist, $group_key_post, $materia_post, $attendance_date, $items_merged, $doc_asist)) {
        header('Location: ' . $asist_redir . '?' . $q_asist . '&error=asistencia_db');
        exit;
    }
    header('Location: ' . $asist_redir . '?' . $q_asist . '&saved=1');
    exit;
}

// === SEMÁFORO (MySQL) — guardado permanente por alumno/contexto ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_semaforo') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $grado_post = (string)($_POST['grado'] ?? '1');
    $grupo_post = (string)($_POST['grupo'] ?? 'A');
    $materia_post = (string)($_POST['materia'] ?? 'Historia');
    $group_key_post = $grado_post . $grupo_post;
    $escuela_code = (string)($_SESSION['escuela_seleccionada'] ?? '');

    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: index.php?page=list&module=semaforo&grado=' . urlencode($grado_post) . '&grupo=' . urlencode($grupo_post) . '&materia=' . urlencode($materia_post) . '&error=semaforo_db');
        exit;
    }
    // Si no existe tabla, se crea (propuesta e implementación en runtime).
    $pdo->exec("CREATE TABLE IF NOT EXISTS semaforos (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      escuela_code VARCHAR(16) NOT NULL,
      grupo_key VARCHAR(16) NOT NULL,
      materia VARCHAR(128) NOT NULL,
      codigo_alumno_app VARCHAR(32) NOT NULL,
      academico ENUM('Verde','Amarillo','Rojo') NULL,
      conductual ENUM('Verde','Amarillo','Rojo') NULL,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      UNIQUE KEY uq_ctx_alumno (escuela_code, grupo_key, materia, codigo_alumno_app),
      KEY idx_ctx (escuela_code, grupo_key, materia),
      KEY idx_alumno (codigo_alumno_app)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $allowed = ['' => true, 'Verde' => true, 'Amarillo' => true, 'Rojo' => true];
    $items = $_POST['semaforo'] ?? [];
    if (!is_array($items)) $items = [];

    $stmt = $pdo->prepare(
        "INSERT INTO semaforos (escuela_code, grupo_key, materia, codigo_alumno_app, academico, conductual)
         VALUES (:escuela_code, :grupo_key, :materia, :sid, :academico, :conductual)
         ON DUPLICATE KEY UPDATE academico = VALUES(academico), conductual = VALUES(conductual), updated_at = NOW()"
    );

    foreach ($items as $sid => $vals) {
        if (!is_array($vals)) continue;
        $sid = (string)$sid;
        $acad = (string)($vals['academico'] ?? '');
        $cond = (string)($vals['conductual'] ?? '');
        if (!isset($allowed[$acad]) || !isset($allowed[$cond])) continue;
        $stmt->execute([
            ':escuela_code' => $escuela_code !== '' ? $escuela_code : 'NA',
            ':grupo_key' => $group_key_post,
            ':materia' => $materia_post,
            ':sid' => $sid,
            ':academico' => $acad !== '' ? $acad : null,
            ':conductual' => $cond !== '' ? $cond : null,
        ]);
    }

    header('Location: index.php?page=list&module=semaforo&grado=' . urlencode($grado_post) . '&grupo=' . urlencode($grupo_post) . '&materia=' . urlencode($materia_post) . '&saved=1');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_seguimiento_rezago') {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $aid = (int)($_POST['rz_alumno_id'] ?? 0);
    $gd = trim((string)($_POST['rz_grado'] ?? ''));
    $gp = trim((string)($_POST['rz_grupo'] ?? ''));
    $mat = trim((string)($_POST['rz_materia'] ?? ''));
    $mod_back = trim((string)($_POST['rz_module'] ?? 'alumnos'));
    if ($mod_back === '') {
        $mod_back = 'alumnos';
    }
    $fec = trim((string)($_POST['rz_fecha'] ?? ''));
    $rz_tri = (int)($_POST['rz_trimestre'] ?? 0);
    $q_ok = http_build_query([
        'page' => 'seguimiento',
        'student' => (string)$aid,
        'grado' => $gd,
        'grupo' => $gp,
        'materia' => $mat,
        'module' => $mod_back,
    ]);
    if ($esc === '' || $aid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fec) || $rz_tri < 1 || $rz_tri > 3) {
        header('Location: index.php?' . $q_ok . '&rez_err=1');
        exit;
    }
    $pdo = sigae_pdo();
    if (!$pdo || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
        header('Location: index.php?' . $q_ok . '&rez_err=1');
        exit;
    }
    $obs = trim((string)($_POST['rz_observaciones'] ?? ''));
    if (strlen($obs) > 4000) {
        $obs = substr($obs, 0, 4000);
    }
    $ok = seguimiento_rezago_insert_fila(
        $pdo,
        $aid,
        $esc,
        $fec,
        $rz_tri,
        (string)($_POST['rz_trabajo'] ?? 'Si'),
        (string)($_POST['rz_material'] ?? 'Si'),
        (string)($_POST['rz_tarea'] ?? 'Si'),
        $obs,
        (string)($_SESSION['docente_nombre'] ?? ''),
        (string)($_SESSION['username'] ?? '')
    );
    if (!$ok) {
        header('Location: index.php?' . $q_ok . '&rez_err=db');
        exit;
    }
    header('Location: index.php?' . $q_ok . '&rez_ok=1');
    exit;
}

/**
 * ===== ADMINISTRACIÓN (acciones POST) =====
 * Reglas: no toca login/bienvenida/selección/asistencia/semaforo/bitácora/reportes/expediente.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_grupo_crear') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') { header('Location: index.php?page=menu'); exit; }
    $grado = trim((string)($_POST['grado'] ?? ''));
    $grupo = trim((string)($_POST['grupo'] ?? ''));
    $turno = trim((string)($_POST['turno'] ?? ''));
    if ($grado === '' || $grupo === '') {
        header('Location: index.php?page=admin_grupos&err=datos');
        exit;
    }
    $res = admin_create_grupo($esc, $grado, $grupo, $turno);
    header('Location: index.php?page=admin_grupos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_crear') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') { header('Location: index.php?page=menu'); exit; }
    $gid = isset($_POST['grupo_id']) && $_POST['grupo_id'] !== '' ? (int)$_POST['grupo_id'] : null;
    $nombre = trim((string)($_POST['nombre'] ?? ''));
    if ($nombre === '') {
        header('Location: index.php?page=admin_alumnos&err=datos');
        exit;
    }
    $data = [
        'nombre' => $nombre,
        'numero_lista' => trim((string)($_POST['numero_lista'] ?? '')),
    ];
    $res = admin_create_alumno($esc, $gid, $data);
    header('Location: index.php?page=admin_alumnos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_editar') {
    require_login();
    $id = (int)($_POST['alumno_id'] ?? 0);
    if ($id <= 0) { header('Location: index.php?page=admin_alumnos&err=id'); exit; }
    $data = [
        'nombre' => trim((string)($_POST['nombre'] ?? '')),
        'numero_lista' => trim((string)($_POST['numero_lista'] ?? '')),
    ];
    $res = admin_update_alumno($id, $data);
    header('Location: index.php?page=admin_alumnos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_desactivar') {
    require_login();
    $id = (int)($_POST['alumno_id'] ?? 0);
    if ($id <= 0) { header('Location: index.php?page=admin_alumnos&err=id'); exit; }
    $res = admin_deactivate_alumno($id);
    $redir_al = 'index.php?page=admin_alumnos';
    if (isset($_POST['ret_grupo_id']) && $_POST['ret_grupo_id'] !== '') {
        $redir_al .= '&grupo_id=' . urlencode((string)$_POST['ret_grupo_id']);
    }
    if (isset($_POST['ret_q']) && trim((string)$_POST['ret_q']) !== '') {
        $redir_al .= '&q=' . urlencode(trim((string)$_POST['ret_q']));
    }
    header('Location: ' . $redir_al . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_eliminar') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') { header('Location: index.php?page=menu'); exit; }
    $id = (int)($_POST['alumno_id'] ?? 0);
    if ($id <= 0) { header('Location: index.php?page=admin_alumnos&err=id'); exit; }
    $res = admin_delete_alumno($id, $esc);
    $redir_el = 'index.php?page=admin_alumnos';
    if (isset($_POST['ret_grupo_id']) && $_POST['ret_grupo_id'] !== '') {
        $redir_el .= '&grupo_id=' . urlencode((string)$_POST['ret_grupo_id']);
    }
    if (isset($_POST['ret_q']) && trim((string)$_POST['ret_q']) !== '') {
        $redir_el .= '&q=' . urlencode(trim((string)$_POST['ret_q']));
    }
    header('Location: ' . $redir_el . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_eliminar_varios') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $bulkGid = (int)($_POST['bulk_grupo_id'] ?? 0);
    $raw = $_POST['alumno_ids'] ?? [];
    if (!is_array($raw)) {
        $raw = [];
    }
    $safe = admin_filter_alumno_ids_in_grupo($raw, $bulkGid, $esc);
    $ok = 0;
    $fail = 0;
    foreach ($safe as $aid) {
        $res = admin_delete_alumno($aid, $esc);
        if (!empty($res['ok'])) {
            $ok++;
        } else {
            $fail++;
        }
    }
    if ($safe === []) {
        $msg = 'No hay alumnos seleccionados o no pertenecen a este grupo.';
    } else {
        $msg = 'Eliminados: ' . $ok . ($fail > 0 ? ' · No eliminados: ' . $fail : '') . '.';
    }
    $redir_ev = 'index.php?page=admin_alumnos';
    if (isset($_POST['ret_grupo_id']) && $_POST['ret_grupo_id'] !== '') {
        $redir_ev .= '&grupo_id=' . urlencode((string)$_POST['ret_grupo_id']);
    }
    if (isset($_POST['ret_q']) && trim((string)$_POST['ret_q']) !== '') {
        $redir_ev .= '&q=' . urlencode(trim((string)$_POST['ret_q']));
    }
    header('Location: ' . $redir_ev . '&' . ($ok > 0 ? 'ok=1' : 'err=1') . '&msg=' . urlencode($msg));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_foto') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') { header('Location: index.php?page=menu'); exit; }
    $id = (int)($_POST['alumno_id'] ?? 0);
    if ($id <= 0) { header('Location: index.php?page=admin_alumnos&err=id'); exit; }
    $file = $_FILES['foto_archivo'] ?? null;
    if (!is_array($file)) {
        header('Location: index.php?page=admin_alumnos&err=1&msg=' . urlencode('No se recibió archivo.'));
        exit;
    }
    $res = admin_save_alumno_foto_from_upload($id, $esc, $file);
    $redir_f = 'index.php?page=admin_alumnos';
    if (isset($_POST['ret_grupo_id']) && $_POST['ret_grupo_id'] !== '') {
        $redir_f .= '&grupo_id=' . urlencode((string)$_POST['ret_grupo_id']);
    }
    if (isset($_POST['ret_q']) && trim((string)$_POST['ret_q']) !== '') {
        $redir_f .= '&q=' . urlencode(trim((string)$_POST['ret_q']));
    }
    header('Location: ' . $redir_f . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_grupo_eliminar') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') { header('Location: index.php?page=menu'); exit; }
    $gid = (int)($_POST['grupo_id'] ?? 0);
    $res = admin_delete_grupo($gid, $esc);
    header('Location: index.php?page=admin_grupos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_alumno_asignar_grupo') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $aid = (int)($_POST['alumno_id'] ?? 0);
    $gid = (int)($_POST['grupo_id'] ?? 0);
    $res = admin_assign_alumno_grupo($aid, $gid, $esc);
    $redir = 'index.php?page=admin_alumnos';
    if (isset($_POST['ret_grupo_id']) && $_POST['ret_grupo_id'] !== '') {
        $redir .= '&grupo_id=' . urlencode((string)$_POST['ret_grupo_id']);
    }
    if (isset($_POST['ret_q']) && trim((string)$_POST['ret_q']) !== '') {
        $redir .= '&q=' . urlencode(trim((string)$_POST['ret_q']));
    }
    header('Location: ' . $redir . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_escuela_guardar') {
    require_login();
    $id = (int)($_POST['escuela_id'] ?? 0);
    $nombre = trim((string)($_POST['nombre'] ?? ''));
    $nombre_completo = trim((string)($_POST['nombre_completo'] ?? ''));
    $cct_sep = trim((string)($_POST['cct_plantel'] ?? ''));
    $res = admin_update_escuela_panel($id, $nombre, $nombre_completo, $cct_sep);
    header('Location: index.php?page=admin_escuela_editar&escuela_id=' . (int)$id . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_escuela_eliminar') {
    require_login();
    $id = (int)($_POST['escuela_id'] ?? 0);
    $res = admin_delete_escuela_if_empty($id);
    header('Location: index.php?page=admin_escuelas&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_grupo_actualizar') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $gid = (int)($_POST['grupo_id'] ?? 0);
    $grado = trim((string)($_POST['grado'] ?? ''));
    $grupo = trim((string)($_POST['grupo'] ?? ''));
    $turno = trim((string)($_POST['turno'] ?? ''));
    $res = admin_update_grupo_datos($gid, $esc, $grado, $grupo, $turno);
    header('Location: index.php?page=admin_grupo_editar&grupo_id=' . (int)$gid . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_periodo_crear') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $res = admin_periodo_crear(
        $esc,
        (string)($_POST['nombre'] ?? ''),
        (string)($_POST['fecha_inicio'] ?? ''),
        (string)($_POST['fecha_fin'] ?? ''),
        (string)($_POST['estado'] ?? 'proximo'),
        $_POST['numero_trimestre'] ?? null
    );
    header('Location: index.php?page=admin_periodos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_periodo_actualizar') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $id = (int)($_POST['periodo_id'] ?? 0);
    $res = admin_periodo_actualizar(
        $id,
        $esc,
        (string)($_POST['nombre'] ?? ''),
        (string)($_POST['fecha_inicio'] ?? ''),
        (string)($_POST['fecha_fin'] ?? ''),
        (string)($_POST['estado'] ?? 'proximo'),
        $_POST['numero_trimestre'] ?? null
    );
    header('Location: index.php?page=admin_periodos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_periodo_eliminar') {
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: index.php?page=menu');
        exit;
    }
    $id = (int)($_POST['periodo_id'] ?? 0);
    $res = admin_periodo_eliminar($id, $esc);
    header('Location: index.php?page=admin_periodos&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

$sigae_cal_redirect_self = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_ciclo_crear') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $res = sigae_calendario_institucional_ciclo_crear(
        $pdo,
        (string)($_POST['nombre'] ?? ''),
        (string)($_POST['fecha_inicio'] ?? ''),
        (string)($_POST['fecha_fin'] ?? ''),
        (string)($_POST['estado'] ?? 'proximo')
    );
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_ciclo_activar') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $cidAct = (int)($_POST['ciclo_id'] ?? 0);
    $res = sigae_calendario_institucional_ciclo_marcar_activo($pdo, $cidAct);
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&ciclo_id=' . $cidAct . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_periodo_crear') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $res = sigae_calendario_institucional_periodo_crear(
        $pdo,
        (int)($_POST['ciclo_id'] ?? 0),
        (string)($_POST['nombre'] ?? ''),
        (int)($_POST['numero_periodo'] ?? 1),
        (string)($_POST['fecha_inicio'] ?? ''),
        (string)($_POST['fecha_fin'] ?? ''),
        (string)($_POST['estado'] ?? 'proximo')
    );
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&ciclo_id=' . (int)($_POST['ciclo_id'] ?? 0) . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_evento_guardar') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $cid = (int)($_POST['ciclo_id'] ?? 0);
    $res = sigae_calendario_institucional_evento_guardar(
        $pdo,
        $cid,
        (string)($_POST['fecha'] ?? ''),
        (string)($_POST['tipo'] ?? ''),
        (string)($_POST['descripcion'] ?? '')
    );
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&ciclo_id=' . $cid . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_evento_eliminar') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $res = sigae_calendario_institucional_evento_eliminar($pdo, (int)($_POST['evento_id'] ?? 0));
    $cr = (int)($_POST['ciclo_id_redirect'] ?? 0);
    $qc = $cr > 0 ? '&ciclo_id=' . $cr : '';
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar' . $qc . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_plantilla_ciclo_trimestres_2026') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $res = sigae_calendario_plantilla_aplicar_ciclo_y_trimestres_2025_2026($pdo);
    $q = $res['ok'] && !empty($res['ciclo_id']) ? '&ciclo_id=' . (int)$res['ciclo_id'] : '';
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar' . $q . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_cal_cargar_base_2026') {
    require_login();
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar&err=1&msg=' . urlencode('Sin conexión a MySQL.'));
        exit;
    }
    $res = sigae_calendario_cargar_base_eventos_2025_2026($pdo);
    $q = $res['ok'] && !empty($res['ciclo_id']) ? '&ciclo_id=' . (int)$res['ciclo_id'] : '';
    header('Location: ' . $sigae_cal_redirect_self . '?page=admin_calendario_escolar' . $q . '&' . ($res['ok'] ? 'ok=1' : 'err=1') . '&msg=' . urlencode($res['msg'] ?? ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'admin_importar_csv') {
    // ADMIN: IMPORTA CSV (solo columnas numero_lista y nombre; grupo obligatorio)
    $sigae_self = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    require_login();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        header('Location: ' . $sigae_self . '?page=menu');
        exit;
    }
    $gid = isset($_POST['grupo_id']) && $_POST['grupo_id'] !== '' ? (int)$_POST['grupo_id'] : 0;
    if ($gid <= 0 || !admin_verify_grupo_belongs_escuela($gid, $esc)) {
        header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=grupo');
        exit;
    }
    if (!isset($_FILES['archivo']) || ($_FILES['archivo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=archivo');
        exit;
    }
    $name = (string)($_FILES['archivo']['name'] ?? '');
    $tmp = (string)($_FILES['archivo']['tmp_name'] ?? '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($ext !== 'csv') {
        header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=formato');
        exit;
    }
    $pdo = sigae_pdo();
    if (!$pdo) {
        header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=db');
        exit;
    }
    $cols = admin_db_cols('alumnos');
    if (!$cols) {
        header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=cols');
        exit;
    }

    $norm_header = static function (string $h): string {
        $k = mb_strtolower(trim($h), 'UTF-8');
        $k = strtr($k, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','°'=>'']);
        $k = preg_replace('/[^a-z0-9]+/u', '_', $k);
        return trim((string)$k, '_');
    };

    $headers = [];
    $total = 0;
    $ins = 0;
    $upd = 0;
    $skip = 0;
    if (($fh = fopen($tmp, 'r')) !== false) {
        $first = fgetcsv($fh, 0, ',');
        if (is_array($first)) {
            foreach ($first as $h) {
                $headers[] = $norm_header((string)$h);
            }
        }
        $headerKeys = [];
        foreach ($headers as $h) {
            if ($h !== '') {
                $headerKeys[] = $h;
            }
        }
        $headerUniq = array_unique($headerKeys);
        $hasNombre = in_array('nombre', $headerUniq, true);
        $hasNl = in_array('numero_lista', $headerUniq, true);
        if (count($headerUniq) !== 2 || count($headerKeys) !== count($headerUniq) || !$hasNombre || !$hasNl) {
            fclose($fh);
            header('Location: ' . $sigae_self . '?page=admin_importar_alumnos&err=cols');
            exit;
        }
        while (($row = fgetcsv($fh, 0, ',')) !== false) {
            $total++;
            $assoc = [];
            for ($i = 0; $i < count($headers); $i++) {
                $key = $headers[$i] ?? '';
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = trim((string)($row[$i] ?? ''));
            }
            $nombre = (string)($assoc['nombre'] ?? '');
            if (trim($nombre) === '') {
                $skip++;
                continue;
            }
            $numero_lista = (string)($assoc['numero_lista'] ?? '');

            $payload = [
                'nombre' => $nombre,
                'numero_lista' => $numero_lista,
            ];

            $found = admin_find_alumno_by_escuela_grupo_nombre($cols, $esc, $gid, $nombre);
            if ($found && !empty($found['id'])) {
                $res = admin_update_alumno((int)$found['id'], $payload);
                if (!empty($res['ok'])) {
                    $upd++;
                } else {
                    $skip++;
                }
            } else {
                $res = admin_create_alumno($esc, $gid, $payload);
                if (!empty($res['ok'])) {
                    if (!empty($res['reused'])) {
                        $upd++;
                    } else {
                        $ins++;
                    }
                } else {
                    $skip++;
                }
            }
        }
        fclose($fh);
    }
    $imp_msg = 'Importación finalizada. Total filas: ' . (int)$total . ' · Insertados: ' . (int)$ins . ' · Actualizados: ' . (int)$upd . ' · Omitidos: ' . (int)$skip;
    header(
        'Location: ' . $sigae_self . '?page=admin_alumnos&grupo_id=' . (int)$gid . '&ok=1&msg=' . urlencode($imp_msg)
    );
    exit;
}

/** Directorio de archivos JSON por escuela / grupo / materia / periodo (persistente al recargar). */
function grade_grid_data_dir() {
    return __DIR__ . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'grade_grids';
}

function grade_grid_ensure_dir() {
    $d = grade_grid_data_dir();
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    return is_dir($d) && is_writable($d);
}

function grade_grid_normalize_escuela($raw) {
    $raw = trim((string)$raw);
    if (preg_match('/^[0-9A-Za-z_-]{1,32}$/', $raw)) {
        return $raw;
    }
    return '88';
}

function grade_grid_file_slug_materia($materia) {
    $m = preg_replace('/[^a-zA-Z0-9]+/', '_', trim((string)$materia));
    $m = trim($m, '_');
    return $m !== '' ? $m : 'Materia';
}

function grade_grid_storage_path($escuela, $grado, $grupo, $materia, $periodo_id) {
    $e = grade_grid_normalize_escuela($escuela);
    $gk = preg_replace('/[^0-9A-Za-z]/', '', (string)$grado . (string)$grupo);
    if ($gk === '') {
        $gk = '1A';
    }
    $m = preg_replace('/[^a-zA-Z0-9._-]/', '', grade_grid_file_slug_materia($materia));
    if ($m === '') {
        $m = 'Materia';
    }
    $p = preg_replace('/[^a-z0-9_]/', '', (string)$periodo_id);
    if ($p === '') {
        $p = 'p1';
    }
    return grade_grid_data_dir() . DIRECTORY_SEPARATOR . 'grade_' . $e . '_' . $gk . '_' . $m . '_' . $p . '.json';
}

function grade_grid_default_activity_headers() {
    $h = [];
    for ($i = 1; $i <= 20; $i++) {
        $h['act' . $i] = 'Act. ' . $i;
    }
    return $h;
}

function grade_grid_parse_number($s) {
    $s = trim((string)$s);
    if ($s === '') {
        return null;
    }
    $s = str_replace([',', ' '], ['.', ''], $s);
    if ($s === '' || !is_numeric($s)) {
        return null;
    }
    return (float)$s;
}

/** Promedio solo de act1..act20; vacíos y no numéricos se ignoran. */
function grade_grid_activity_average(array $row_cells) {
    // CALCULA EL PROMEDIO (Seguimiento de desempeño): solo act1..act20.
    $sum = 0.0;
    $n = 0;
    for ($i = 1; $i <= 20; $i++) {
        $k = 'act' . $i;
        if (!isset($row_cells[$k])) {
            continue;
        }
        $v = grade_grid_parse_number($row_cells[$k]);
        if ($v !== null) {
            $sum += $v;
            $n++;
        }
    }
    if ($n === 0) {
        return '';
    }
    return (string)round($sum / $n, 2);
}

// === SEGUIMIENTO DE DESEMPEÑO (MySQL) — persistencia permanente ===
function desempeno_db_ensure_tables(PDO $pdo): void {
    // LEE/GUARDA SEGUIMIENTO DE DESEMPEÑO EN MYSQL usando tablas existentes:
    // - desempeno_contextos
    // - desempeno_headers
    // - desempeno_celdas
    // Aquí solo validamos conexión; las tablas ya fueron creadas en phpMyAdmin.
}

function desempeno_db_get_or_create_grid_id(PDO $pdo, string $escuela_code, string $grado, string $grupo, string $materia, string $periodo): int {
    $gk = $grado . $grupo;
    $stmt = $pdo->prepare(
        "INSERT INTO desempeno_contextos (escuela_code, grado, grupo, grupo_key, materia, periodo)
         VALUES (:esc, :grado, :grupo, :gk, :mat, :per)
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), updated_at = NOW()"
    );
    $stmt->execute([
        ':esc' => $escuela_code,
        ':grado' => $grado,
        ':grupo' => $grupo,
        ':gk' => $gk,
        ':mat' => $materia,
        ':per' => $periodo,
    ]);
    return (int)$pdo->lastInsertId();
}

function desempeno_db_load(PDO $pdo, string $escuela_code, string $grado, string $grupo, string $materia, string $periodo): array {
    // LEE SEGUIMIENTO DE DESEMPEÑO DESDE MYSQL (headers + celdas)
    $defaults = ['cells' => [], 'activity_headers' => grade_grid_default_activity_headers()];
    $gk = $grado . $grupo;
    $st = $pdo->prepare("SELECT id FROM desempeno_contextos WHERE escuela_code = :esc AND grupo_key = :gk AND materia = :mat AND periodo = :per LIMIT 1");
    $st->execute([':esc' => $escuela_code, ':gk' => $gk, ':mat' => $materia, ':per' => $periodo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || !isset($row['id'])) return $defaults;
    $grid_id = (int)$row['id'];

    $headers = $defaults['activity_headers'];
    $stH = $pdo->prepare("SELECT col_id, label FROM desempeno_headers WHERE contexto_id = :gid");
    $stH->execute([':gid' => $grid_id]);
    foreach ($stH->fetchAll(PDO::FETCH_ASSOC) as $hr) {
        $cid = (string)($hr['col_id'] ?? '');
        if ($cid !== '' && isset($headers[$cid])) {
            $lab = trim((string)($hr['label'] ?? ''));
            if ($lab !== '') $headers[$cid] = $lab;
        }
    }

    $cells = [];
    $stC = $pdo->prepare("SELECT codigo_alumno_app, col_id, val FROM desempeno_celdas WHERE contexto_id = :gid");
    $stC->execute([':gid' => $grid_id]);
    foreach ($stC->fetchAll(PDO::FETCH_ASSOC) as $cr) {
        $sid = (string)($cr['codigo_alumno_app'] ?? '');
        $cid = (string)($cr['col_id'] ?? '');
        if ($sid === '' || $cid === '') continue;
        $cells[$sid][$cid] = (string)($cr['val'] ?? '');
    }
    return ['cells' => $cells, 'activity_headers' => $headers];
}

function desempeno_db_save(PDO $pdo, string $escuela_code, string $grado, string $grupo, string $materia, string $periodo, array $cells, array $activity_headers): bool {
    // GUARDA SEGUIMIENTO DE DESEMPEÑO EN MYSQL (persistencia permanente)
    $pdo->beginTransaction();
    try {
        $grid_id = desempeno_db_get_or_create_grid_id($pdo, $escuela_code, $grado, $grupo, $materia, $periodo);
        if ($grid_id <= 0) {
            $pdo->rollBack();
            return false;
        }

        $stH = $pdo->prepare(
            "INSERT INTO desempeno_headers (contexto_id, col_id, label)
             VALUES (:gid, :cid, :lab)
             ON DUPLICATE KEY UPDATE label = VALUES(label), updated_at = NOW()"
        );
        foreach ($activity_headers as $cid => $lab) {
            $cid = preg_replace('/[^a-z0-9_]/', '', (string)$cid);
            if ($cid === '' || strpos($cid, 'act') !== 0) continue;
            $lab = mb_substr(trim((string)$lab), 0, 48);
            if ($lab === '') continue;
            $stH->execute([':gid' => $grid_id, ':cid' => $cid, ':lab' => $lab]);
        }

        $stC = $pdo->prepare(
            "INSERT INTO desempeno_celdas (contexto_id, codigo_alumno_app, col_id, val)
             VALUES (:gid, :sid, :cid, :val)
             ON DUPLICATE KEY UPDATE val = VALUES(val), updated_at = NOW()"
        );
        foreach ($cells as $sid => $cols) {
            if (!is_array($cols)) continue;
            $sid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)$sid);
            if ($sid === '') continue;
            foreach ($cols as $cid => $val) {
                $cid = preg_replace('/[^a-z0-9_]/', '', (string)$cid);
                if ($cid === '' || $cid === 'prom_act') continue;
                // En esta versi\u00f3n solo guardamos act1..act20 (la vista ya no mostrar\u00e1 Desempe\u00f1o acad. ni Estad\u00edsticas).
                if (!preg_match('/^act([1-9]|1[0-9]|20)$/', $cid)) continue;
                $stC->execute([
                    ':gid' => $grid_id,
                    ':sid' => $sid,
                    ':cid' => $cid,
                    ':val' => trim((string)$val),
                ]);
            }
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

/**
 * @return array{cells: array, activity_headers: array<string,string>}
 */
function grade_grid_load_file_data($escuela, $grado, $grupo, $materia, $periodo_id) {
    $defaults = [
        'cells' => [],
        'activity_headers' => grade_grid_default_activity_headers(),
    ];
    $path = grade_grid_storage_path($escuela, $grado, $grupo, $materia, $periodo_id);
    if (!is_readable($path)) {
        return $defaults;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return $defaults;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return $defaults;
    }
    $cells = isset($data['cells']) && is_array($data['cells']) ? $data['cells'] : [];
    $headers = isset($data['activity_headers']) && is_array($data['activity_headers']) ? $data['activity_headers'] : grade_grid_default_activity_headers();
    foreach (grade_grid_default_activity_headers() as $k => $def) {
        if (!isset($headers[$k]) || trim((string)$headers[$k]) === '') {
            $headers[$k] = $def;
        }
    }
    return ['cells' => $cells, 'activity_headers' => $headers];
}

/**
 * @return array<string, array<string, string>> student_id => column_id => value
 */
function grade_grid_load_cells($escuela, $grado, $grupo, $materia, $periodo_id) {
    return grade_grid_load_file_data($escuela, $grado, $grupo, $materia, $periodo_id)['cells'];
}

function grade_grid_save_payload($escuela, $grado, $grupo, $materia, $periodo_id, array $cells, array $activity_headers) {
    if (!grade_grid_ensure_dir()) {
        return false;
    }
    $path = grade_grid_storage_path($escuela, $grado, $grupo, $materia, $periodo_id);
    $payload = [
        'escuela' => grade_grid_normalize_escuela($escuela),
        'grado' => (string)$grado,
        'grupo' => (string)$grupo,
        'group_key' => (string)$grado . (string)$grupo,
        'materia' => (string)$materia,
        'periodo_id' => (string)$periodo_id,
        'periodo_label' => desempeno_periodo_meta($periodo_id)['periodo_label'],
        'updated_at' => date('c'),
        'docente' => $_SESSION['docente_nombre'] ?? '',
        'activity_headers' => $activity_headers,
        'cells' => $cells,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        return false;
    }
    return @file_put_contents($path, $json, LOCK_EX) !== false;
}

// Módulos retirados: se desactiva el guardado de Seguimiento de desempeño.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_grade_grid') {
    header('Location: index.php?page=menu');
    exit;
}

function require_login() {
    if (empty($_SESSION['logged_in'])) {
        header('Location: index.php');
        exit;
    }
}


if (($_GET['action'] ?? '') === 'download_attendance_pdf') {
    require_login();
    $grado_pdf = (string)($_GET['grado'] ?? '1');
    $grupo_pdf = (string)($_GET['grupo'] ?? 'A');
    $materia_pdf = (string)($_GET['materia'] ?? 'Historia');
    $date_pdf = (string)($_GET['attendance_date'] ?? date('Y-m-d'));
    $esc_pdf = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $gid_pdf = $esc_pdf !== '' ? asistencias_resolve_grupo_id($esc_pdf, $grado_pdf, $grupo_pdf) : null;
    $students_pdf = $esc_pdf !== '' ? asistencias_student_rows_for_context($esc_pdf, $grado_pdf, $grupo_pdf, $materia_pdf) : [];
    $attendance_items_pdf = ($esc_pdf !== '' && $gid_pdf !== null)
        ? asistencias_fetch_map($esc_pdf, $gid_pdf, $materia_pdf, $date_pdf)
        : [];
    download_attendance_pdf($grado_pdf, $grupo_pdf, $materia_pdf, $date_pdf, $students_pdf, $attendance_items_pdf, $_SESSION['docente_nombre'] ?? '');
}

function initials($name) {
    $parts = preg_split('/\s+/', trim($name));
    $result = '';
    foreach ($parts as $p) {
        if ($p !== '') $result .= mb_substr($p, 0, 1);
        if (mb_strlen($result) >= 2) break;
    }
    return mb_strtoupper($result);
}

function h($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

/**
 * @return array{periodo_id:string,periodo_label:string}
 */
function desempeno_periodo_meta($periodo_id) {
    $map = [
        'p1' => 'Primer periodo',
        'p2' => 'Segundo periodo',
        'p3' => 'Tercer periodo',
    ];
    $pid = preg_replace('/[^a-z0-9_]/', '', (string)$periodo_id);
    if ($pid === '' || !isset($map[$pid])) {
        $pid = 'p1';
    }
    return ['periodo_id' => $pid, 'periodo_label' => $map[$pid]];
}

function desempeno_normalize_periodo($raw) {
    return desempeno_periodo_meta($raw)['periodo_id'];
}

/**
 * Definición de columnas del seguimiento tipo Excel (misma estructura por periodo; archivos separados por periodo_id).
 * @return array{periodo_label:string,periodo_id:string,blocks:array}
 */
function desempeno_grid_layout($periodo_id = 'p1') {
    $meta = desempeno_periodo_meta($periodo_id);
    $actCols = [];
    for ($i = 1; $i <= 20; $i++) {
        $actCols[] = [
            'id' => 'act' . $i,
            'title' => 'Act. ' . $i,
            'editable_header' => true,
            'cell_class' => 'cell-input cell-act',
        ];
    }
    return array_merge($meta, [
        'blocks' => [
            [
                'key' => 'programatico',
                'label' => 'Contenido programático',
                'th_class' => 'gg-head-programatico',
                'cols' => $actCols,
            ],
            [
                'key' => 'promedio_act',
                'label' => 'Promedio',
                'th_class' => 'gg-head-prom',
                'cols' => [
                    ['id' => 'prom_act', 'title' => 'Prom.', 'kind' => 'prom_display'],
                ],
            ],
        ],
    ]);
}

function pdf_escape($text) {
    $text = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string)$text);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function download_attendance_pdf($grado, $grupo, $materia, $attendance_date, $students, $attendance_items, $docente_nombre) {
    $pageW = 595;
    $pageH = 842;
    $margin = 40;
    $lineH = 16;
    $y = $pageH - 50;
    $pages = [];
    $stream = [];
    $add = function($txt, $x, $y, $size = 12) use (&$stream) {
        $stream[] = sprintf("BT /F1 %d Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET", $size, $x, $y, pdf_escape($txt));
    };
    $newPage = function() use (&$pages, &$stream, &$y, $pageH) {
        if ($stream) $pages[] = implode("\n", $stream);
        $stream = [];
        $y = $pageH - 50;
    };

    $add('Sistema de Gestion Escolar - Reporte de asistencia', $margin, $y, 16); $y -= 22;
    $add("Grupo: {$grado}° {$grupo}", $margin, $y, 12); $y -= $lineH;
    $add("Materia: {$materia}", $margin, $y, 12); $y -= $lineH;
    $add("Fecha: {$attendance_date}", $margin, $y, 12); $y -= $lineH;
    $add("Docente: {$docente_nombre}", $margin, $y, 12); $y -= 24;
    $add('N.L.', $margin, $y, 11);
    $add('Alumno', $margin + 45, $y, 11);
    $add('Estatus', $pageW - 140, $y, 11); $y -= 14;
    $stream[] = sprintf('%.2f %.2f m %.2f %.2f l S', $margin, $y, $pageW-$margin, $y); $y -= 16;

    foreach ($students as $stu) {
        if ($y < 55) {
            $newPage();
            $add('Sistema de Gestion Escolar - Reporte de asistencia (continuacion)', $margin, $y, 14); $y -= 22;
            $add('N.L.', $margin, $y, 11);
            $add('Alumno', $margin + 45, $y, 11);
            $add('Estatus', $pageW - 140, $y, 11); $y -= 14;
            $stream[] = sprintf('%.2f %.2f m %.2f %.2f l S', $margin, $y, $pageW-$margin, $y); $y -= 16;
        }
        $rowPdf = asistencias_normalizar_fila_mapa($attendance_items[$stu['id']] ?? 'Asistencia');
        $status = asistencias_etiqueta_corta($rowPdf['estado'], $rowPdf['minutos_retardo']);
        $name = $stu['nombre'];
        if (mb_strlen($name) > 48) $name = mb_substr($name, 0, 48) . '...';
        $add((string)$stu['nl'], $margin, $y, 10);
        $add($name, $margin + 45, $y, 10);
        $add($status, $pageW - 140, $y, 10);
        $y -= $lineH;
    }
    $pages[] = implode("\n", $stream);

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    $objnum = 1;
    $catalog = $objnum; $objnum++;
    $pagesObj = $objnum; $objnum++;
    $fontObj = $objnum; $objnum++;
    $pageObjs = [];
    $contentObjs = [];
    foreach ($pages as $_) { $pageObjs[] = $objnum++; $contentObjs[] = $objnum++; }

    $writeObj = function($num, $body) use (&$pdf, &$offsets) {
        $offsets[$num] = strlen($pdf);
        $pdf .= $num . " 0 obj\n" . $body . "\nendobj\n";
    };

    $writeObj($catalog, "<< /Type /Catalog /Pages {$pagesObj} 0 R >>");
    $kids = implode(' ', array_map(fn($n) => "{$n} 0 R", $pageObjs));
    $writeObj($pagesObj, "<< /Type /Pages /Count " . count($pageObjs) . " /Kids [ {$kids} ] >>");
    $writeObj($fontObj, "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>");

    foreach ($pages as $i => $streamTxt) {
        $contentNum = $contentObjs[$i];
        $pageNum = $pageObjs[$i];
        $writeObj($contentNum, "<< /Length " . strlen($streamTxt) . " >>\nstream\n{$streamTxt}\nendstream");
        $writeObj($pageNum, "<< /Type /Page /Parent {$pagesObj} 0 R /MediaBox [0 0 {$pageW} {$pageH}] /Resources << /Font << /F1 {$fontObj} 0 R >> >> /Contents {$contentNum} 0 R >>");
    }

    $xrefPos = strlen($pdf);
    $maxObj = $objnum - 1;
    $pdf .= "xref\n0 " . ($maxObj + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i=1; $i<=$maxObj; $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer\n<< /Size " . ($maxObj + 1) . " /Root {$catalog} 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="asistencia_' . $grado . $grupo . '_' . $attendance_date . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/**
 * Hoja calif_prueba — periodo, actividades y notas en MySQL (tablas calif_*).
 */
function calif_prueba_ensure_periodo(PDO $pdo, string $escuela_code, int $grupo_id, string $grupo_key, string $materia, int $periodo_num): int {
    $pn = $periodo_num >= 1 && $periodo_num <= 3 ? $periodo_num : 1;
    $st = $pdo->prepare(
        'SELECT id FROM calif_periodos WHERE grupo_id = :g AND materia = :m AND periodo_num = :pn AND ciclo_escolar = \'\' LIMIT 1'
    );
    $st->execute([':g' => $grupo_id, ':m' => $materia, ':pn' => $pn]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row && isset($row['id'])) {
        return (int)$row['id'];
    }
    $ins = $pdo->prepare(
        'INSERT INTO calif_periodos (escuela_code, grupo_id, grupo_key, materia, periodo_num, ciclo_escolar, titulo)
         VALUES (:e, :g, :k, :m, :pn, \'\', NULL)'
    );
    $ins->execute([':e' => $escuela_code, ':g' => $grupo_id, ':k' => $grupo_key, ':m' => $materia, ':pn' => $pn]);
    return (int)$pdo->lastInsertId();
}

/** Solo lectura: no crea fila en calif_periodos (para vistas que consumen calificaciones sin alterar la hoja). */
function calif_prueba_lookup_periodo_id(PDO $pdo, int $grupo_id, string $materia, int $periodo_num): int {
    $pn = $periodo_num >= 1 && $periodo_num <= 3 ? $periodo_num : 1;
    $st = $pdo->prepare(
        'SELECT id FROM calif_periodos WHERE grupo_id = :g AND materia = :m AND periodo_num = :pn AND ciclo_escolar = \'\' LIMIT 1'
    );
    $st->execute([':g' => $grupo_id, ':m' => $materia, ':pn' => $pn]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return ($row && isset($row['id'])) ? (int)$row['id'] : 0;
}

function calif_prueba_fetch_actividades(PDO $pdo, int $periodoId): array {
    $st = $pdo->prepare(
        'SELECT id, orden, nombre, fecha_actividad FROM calif_actividades WHERE periodo_id = :p ORDER BY orden ASC, id ASC'
    );
    $st->execute([':p' => $periodoId]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function calif_prueba_seed_actividades(PDO $pdo, int $periodoId, array $demoRows): void {
    if (calif_prueba_fetch_actividades($pdo, $periodoId)) {
        return;
    }
    $ins = $pdo->prepare(
        'INSERT INTO calif_actividades (periodo_id, orden, nombre, fecha_actividad) VALUES (:p, :o, :n, :f)'
    );
    foreach ($demoRows as $idx => $row) {
        $o = (int)$idx + 1;
        $nom = (string)($row['nombre'] ?? '');
        $f = isset($row['fecha']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$row['fecha']) ? (string)$row['fecha'] : null;
        $ins->execute([':p' => $periodoId, ':o' => $o, ':n' => $nom, ':f' => $f]);
    }
}

/** Mapa [actividad_id][alumno_id] => valor|null */
function calif_prueba_fetch_notas_map(PDO $pdo, int $periodoId): array {
    $st = $pdo->prepare('SELECT actividad_id, alumno_id, valor FROM calif_calificaciones WHERE periodo_id = :p');
    $st->execute([':p' => $periodoId]);
    $map = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $aid = (int)($r['actividad_id'] ?? 0);
        $al = (int)($r['alumno_id'] ?? 0);
        if ($aid > 0 && $al > 0) {
            $map[$aid][$al] = $r['valor'];
        }
    }
    return $map;
}

function calif_prueba_api_dispatch(): void {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = sigae_pdo();
    if (!$pdo) {
        echo json_encode(['ok' => false, 'msg' => 'MySQL no disponible']);
        return;
    }
    $raw = (string)file_get_contents('php://input');
    $in = json_decode($raw !== '' ? $raw : '{}', true);
    if (!is_array($in)) {
        echo json_encode(['ok' => false, 'msg' => 'JSON inválido']);
        return;
    }
    $action = (string)($in['action'] ?? '');
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        echo json_encode(['ok' => false, 'msg' => 'Sin escuela en sesión']);
        return;
    }
    try {
        if ($action === 'save_cell') {
            $periodoId = (int)($in['periodo_id'] ?? 0);
            $actividadId = (int)($in['actividad_id'] ?? 0);
            $alumnoId = (int)($in['alumno_id'] ?? 0);
            $valorRaw = $in['valor'] ?? null;
            $valor = null;
            if ($valorRaw === '' || $valorRaw === null) {
                $valor = null;
            } else {
                $v = (int)$valorRaw;
                if ($v < 5) {
                    $v = 5;
                }
                if ($v > 10) {
                    $v = 10;
                }
                $valor = $v;
            }
            if ($periodoId <= 0 || $actividadId <= 0 || $alumnoId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare('SELECT id FROM calif_periodos WHERE id = :p AND escuela_code = :e LIMIT 1');
            $st->execute([':p' => $periodoId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Periodo no válido']);
                return;
            }
            $st2 = $pdo->prepare('SELECT id FROM calif_actividades WHERE id = :a AND periodo_id = :p LIMIT 1');
            $st2->execute([':a' => $actividadId, ':p' => $periodoId]);
            if (!$st2->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Actividad no válida']);
                return;
            }
            if ($valor === null) {
                $del = $pdo->prepare(
                    'DELETE FROM calif_calificaciones WHERE periodo_id = :p AND actividad_id = :a AND alumno_id = :al LIMIT 1'
                );
                $del->execute([':p' => $periodoId, ':a' => $actividadId, ':al' => $alumnoId]);
            } else {
                $sql = 'INSERT INTO calif_calificaciones (periodo_id, actividad_id, alumno_id, valor)
                    VALUES (:p, :a, :al, :v)
                    ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = CURRENT_TIMESTAMP';
                $up = $pdo->prepare($sql);
                $up->execute([':p' => $periodoId, ':a' => $actividadId, ':al' => $alumnoId, ':v' => $valor]);
            }
            echo json_encode(['ok' => true]);
            return;
        }
        if ($action === 'sync_actividad_meta') {
            $periodoId = (int)($in['periodo_id'] ?? 0);
            $actividadId = (int)($in['actividad_id'] ?? 0);
            $nombre = mb_substr((string)($in['nombre'] ?? ''), 0, 255);
            $fecha = (string)($in['fecha'] ?? '');
            $fd = ($fecha !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) ? $fecha : null;
            if ($periodoId <= 0 || $actividadId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare(
                'SELECT ca.id FROM calif_actividades ca INNER JOIN calif_periodos cp ON cp.id = ca.periodo_id
                 WHERE ca.id = :a AND ca.periodo_id = :p AND cp.escuela_code = :e LIMIT 1'
            );
            $st->execute([':a' => $actividadId, ':p' => $periodoId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Actividad no válida']);
                return;
            }
            $upd = $pdo->prepare('UPDATE calif_actividades SET nombre = :n, fecha_actividad = :f WHERE id = :a AND periodo_id = :p LIMIT 1');
            $upd->execute([':n' => $nombre, ':f' => $fd, ':a' => $actividadId, ':p' => $periodoId]);
            echo json_encode(['ok' => true]);
            return;
        }
        if ($action === 'create_actividad') {
            $periodoId = (int)($in['periodo_id'] ?? 0);
            $nombre = mb_substr((string)($in['nombre'] ?? ''), 0, 255);
            $fecha = (string)($in['fecha'] ?? '');
            $fd = ($fecha !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) ? $fecha : null;
            if ($periodoId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare('SELECT id FROM calif_periodos WHERE id = :p AND escuela_code = :e LIMIT 1');
            $st->execute([':p' => $periodoId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Periodo no válido']);
                return;
            }
            $stMax = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 AS n FROM calif_actividades WHERE periodo_id = :p');
            $stMax->execute([':p' => $periodoId]);
            $orden = (int)$stMax->fetchColumn();
            $ins = $pdo->prepare(
                'INSERT INTO calif_actividades (periodo_id, orden, nombre, fecha_actividad) VALUES (:p, :o, :n, :f)'
            );
            $ins->execute([':p' => $periodoId, ':o' => $orden, ':n' => $nombre, ':f' => $fd]);
            $newId = (int)$pdo->lastInsertId();
            echo json_encode(['ok' => true, 'id' => $newId, 'orden' => $orden]);
            return;
        }
        if ($action === 'delete_actividad') {
            $periodoId = (int)($in['periodo_id'] ?? 0);
            $actividadId = (int)($in['actividad_id'] ?? 0);
            if ($periodoId <= 0 || $actividadId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare(
                'SELECT ca.id FROM calif_actividades ca INNER JOIN calif_periodos cp ON cp.id = ca.periodo_id
                 WHERE ca.id = :a AND ca.periodo_id = :p AND cp.escuela_code = :e LIMIT 1'
            );
            $st->execute([':a' => $actividadId, ':p' => $periodoId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Actividad no válida']);
                return;
            }
            $del = $pdo->prepare('DELETE FROM calif_actividades WHERE id = :a AND periodo_id = :p LIMIT 1');
            $del->execute([':a' => $actividadId, ':p' => $periodoId]);
            echo json_encode(['ok' => true]);
            return;
        }
        echo json_encode(['ok' => false, 'msg' => 'Acción no reconocida']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'msg' => 'Error al guardar']);
    }
}

require_once __DIR__ . '/eval_ensure_schema.php';

/** Rango de fechas aproximado por trimestre (ciclo ago–jul). */
function eval_trimestre_rango_fechas(int $trimestre): array {
    $t = $trimestre >= 1 && $trimestre <= 3 ? $trimestre : 1;
    $y = (int)date('Y');
    $m = (int)date('n');
    $y0 = $m >= 8 ? $y : ($y - 1);
    if ($t === 1) {
        return [sprintf('%04d-08-01', $y0), sprintf('%04d-10-31', $y0)];
    }
    if ($t === 2) {
        return [sprintf('%04d-11-01', $y0), sprintf('%04d-01-31', $y0 + 1)];
    }
    return [sprintf('%04d-02-01', $y0 + 1), sprintf('%04d-07-31', $y0 + 1)];
}

/**
 * Resuelve periodo escolar (escuela_periodos) para vistas SIGAE: trimestre 1–3 (calif), fechas y etiqueta.
 *
 * @return array{trimestre:int,periodo_id:int,nombre:string,f_ini:string,f_fin:string,estado:string,rows:array,active_id:int,from_db:bool}
 */
function sigae_resolve_periodo_escolar(PDO $pdo, string $escuela_code, int $req_periodo_id, int $req_trimestre): array {
    $t = $req_trimestre >= 1 && $req_trimestre <= 3 ? $req_trimestre : 1;
    $def = eval_trimestre_rango_fechas($t);
    $out = [
        'trimestre' => $t,
        'periodo_id' => 0,
        'nombre' => 'Trimestre ' . $t,
        'f_ini' => $def[0],
        'f_fin' => $def[1],
        'estado' => '',
        'rows' => [],
        'active_id' => 0,
        'from_db' => false,
    ];
    if ($escuela_code === '') {
        return $out;
    }
    $rows = escuela_periodos_fetch_all($pdo, $escuela_code);
    if (!$rows) {
        return $out;
    }
    $out['rows'] = $rows;
    $map = escuela_periodos_effective_trimestre_map($rows);
    foreach ($rows as $r) {
        if (($r['estado'] ?? '') === 'activo') {
            $out['active_id'] = (int)($r['id'] ?? 0);
            break;
        }
    }
    $pick = null;
    if ($req_periodo_id > 0) {
        foreach ($rows as $r) {
            if ((int)($r['id'] ?? 0) === $req_periodo_id) {
                $pick = $r;
                break;
            }
        }
    }
    if ($pick === null) {
        foreach ($rows as $r) {
            $rid = (int)($r['id'] ?? 0);
            if ($rid > 0 && ($map[$rid] ?? 0) === $t) {
                $pick = $r;
                break;
            }
        }
    }
    if ($pick === null && $out['active_id'] > 0) {
        foreach ($rows as $r) {
            if ((int)($r['id'] ?? 0) === $out['active_id']) {
                $pick = $r;
                break;
            }
        }
    }
    if ($pick === null && $rows) {
        $pick = $rows[0];
    }
    if (!$pick) {
        return $out;
    }
    $pid = (int)($pick['id'] ?? 0);
    $out['from_db'] = true;
    $out['periodo_id'] = $pid;
    $out['nombre'] = (string)($pick['nombre'] ?? '');
    $out['f_ini'] = (string)($pick['fecha_inicio'] ?? '');
    $out['f_fin'] = (string)($pick['fecha_fin'] ?? '');
    $out['estado'] = (string)($pick['estado'] ?? '');
    $eff = $map[$pid] ?? 0;
    if ($eff >= 1 && $eff <= 3) {
        $out['trimestre'] = $eff;
    }
    return $out;
}

/** Misma regla que la hoja de calificaciones: entero con umbral 0,6. */
function eval_redondeo_calific(float $valor): int {
    if ($valor <= 0 && $valor > -0.0001) {
        return 0;
    }
    $i = (int)floor($valor);
    $f = $valor - $i;
    if ($f >= 0.6) {
        return $i + 1;
    }
    return $i;
}

function eval_promedio_entero_suma(float $suma, int $n): int {
    if ($n <= 0) {
        return 0;
    }
    return eval_redondeo_calific($suma / $n);
}

function eval_prueba_ensure_hoja(PDO $pdo, string $escuela_code, int $grupo_id, string $grupo_key, string $materia, int $periodo_num, ?int $calif_periodo_id): int {
    $pn = $periodo_num >= 1 && $periodo_num <= 3 ? $periodo_num : 1;
    $st = $pdo->prepare(
        'SELECT id FROM eval_hojas WHERE grupo_id = :g AND materia = :m AND periodo_num = :pn AND ciclo_escolar = \'\' LIMIT 1'
    );
    $st->execute([':g' => $grupo_id, ':m' => $materia, ':pn' => $pn]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if ($row && isset($row['id'])) {
        $hid = (int)$row['id'];
        if ($calif_periodo_id !== null && $calif_periodo_id > 0) {
            $up = $pdo->prepare('UPDATE eval_hojas SET calif_periodo_id = COALESCE(calif_periodo_id, :c) WHERE id = :id LIMIT 1');
            $up->execute([':c' => $calif_periodo_id, ':id' => $hid]);
        }
        return $hid;
    }
    $ins = $pdo->prepare(
        'INSERT INTO eval_hojas (escuela_code, grupo_id, grupo_key, materia, periodo_num, ciclo_escolar, calif_periodo_id, porcentaje_prom_hoja)
         VALUES (:e, :g, :k, :m, :pn, \'\', :cp, 0)'
    );
    $ins->execute([
        ':e' => $escuela_code,
        ':g' => $grupo_id,
        ':k' => $grupo_key,
        ':m' => $materia,
        ':pn' => $pn,
        ':cp' => ($calif_periodo_id !== null && $calif_periodo_id > 0) ? $calif_periodo_id : null,
    ]);
    return (int)$pdo->lastInsertId();
}

function eval_fetch_columnas(PDO $pdo, int $hojaId): array {
    $st = $pdo->prepare(
        'SELECT id, orden, nombre, porcentaje FROM eval_columnas WHERE hoja_id = :h ORDER BY orden ASC, id ASC'
    );
    $st->execute([':h' => $hojaId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$r) {
        $r['porcentaje'] = (float)($r['porcentaje'] ?? 0);
    }
    unset($r);
    return $rows;
}

function eval_seed_columnas(PDO $pdo, int $hojaId): void {
    if (eval_fetch_columnas($pdo, $hojaId)) {
        return;
    }
    $seed = [
        ['n' => 'Cuaderno', 'p' => 40],
        ['n' => 'Participación', 'p' => 20],
        ['n' => 'Conducta', 'p' => 20],
        ['n' => 'Proyecto', 'p' => 20],
        ['n' => 'Examen', 'p' => 0],
        ['n' => 'Otro', 'p' => 0],
    ];
    $ins = $pdo->prepare(
        'INSERT INTO eval_columnas (hoja_id, orden, nombre, porcentaje) VALUES (:h, :o, :n, :p)'
    );
    foreach ($seed as $idx => $row) {
        $ins->execute([
            ':h' => $hojaId,
            ':o' => (int)$idx + 1,
            ':n' => (string)$row['n'],
            ':p' => (float)$row['p'],
        ]);
    }
}

/** @return array<int, array<int, mixed>> columna_id => alumno_id => valor|null */
function eval_fetch_valores_map(PDO $pdo, int $hojaId): array {
    $cols = eval_fetch_columnas($pdo, $hojaId);
    if (!$cols) {
        return [];
    }
    $ids = [];
    foreach ($cols as $c) {
        $ids[] = (int)$c['id'];
    }
    $place = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT columna_id, alumno_id, valor FROM eval_valores WHERE columna_id IN ({$place})");
    $st->execute($ids);
    $map = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $cid = (int)($r['columna_id'] ?? 0);
        $al = (int)($r['alumno_id'] ?? 0);
        if ($cid > 0 && $al > 0) {
            $map[$cid][$al] = $r['valor'];
        }
    }
    return $map;
}

/** Id de la columna de criterio cuyo nombre (normalizado) es «Conducta», o 0. */
function eval_find_columna_conducta_id(array $columnas): int {
    foreach ($columnas as $col) {
        $nom = mb_strtolower(trim((string)($col['nombre'] ?? '')), 'UTF-8');
        if ($nom === 'conducta') {
            return (int)($col['id'] ?? 0);
        }
    }
    return 0;
}

function calif_promedio_alumno_desde_map(array $actividades, array $notas_map, int $alumno_id): int {
    $n = count($actividades);
    if ($n <= 0) {
        return 0;
    }
    $suma = 0;
    foreach ($actividades as $act) {
        $aid = (int)($act['id'] ?? 0);
        $v = $notas_map[$aid][$alumno_id] ?? null;
        if ($v === null || $v === '') {
            $ev = 5;
        } else {
            $ev = (int)$v;
            if ($ev < 5) {
                $ev = 5;
            }
            if ($ev > 10) {
                $ev = 10;
            }
        }
        $suma += $ev;
    }
    return eval_promedio_entero_suma((float)$suma, $n);
}

function eval_final_ponderada(
    array $columnas,
    array $valores_map,
    int $alumno_id,
    bool $hay_prom_hoja_calif,
    int $prom_hoja_calif,
    float $pct_prom_hoja
): int {
    $evProm = $hay_prom_hoja_calif ? max(5, min(10, $prom_hoja_calif)) : 5;
    $pp = $pct_prom_hoja >= 0 && $pct_prom_hoja <= 100 ? $pct_prom_hoja : 0.0;
    $raw = $evProm * ($pp / 100.0);
    $pctSum = $pp;
    foreach ($columnas as $col) {
        $cid = (int)($col['id'] ?? 0);
        $pct = (float)($col['porcentaje'] ?? 0);
        $v = $valores_map[$cid][$alumno_id] ?? null;
        if ($v === null || $v === '') {
            $ev = 5;
        } else {
            $ev = (int)$v;
            if ($ev < 5) {
                $ev = 5;
            }
            if ($ev > 10) {
                $ev = 10;
            }
        }
        $raw += $ev * ($pct / 100.0);
        $pctSum += $pct;
    }
    if ($pctSum <= 0.0001) {
        $suma = $evProm;
        $n = 1;
        foreach ($columnas as $col) {
            $cid = (int)($col['id'] ?? 0);
            $v = $valores_map[$cid][$alumno_id] ?? null;
            if ($v === null || $v === '') {
                $ev = 5;
            } else {
                $ev = max(5, min(10, (int)$v));
            }
            $suma += $ev;
            $n++;
        }
        return $n > 0 ? eval_promedio_entero_suma((float)$suma, $n) : 0;
    }
    return eval_redondeo_calific($raw);
}

function eval_prueba_api_dispatch(): void {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = sigae_pdo();
    if (!$pdo) {
        echo json_encode(['ok' => false, 'msg' => 'MySQL no disponible']);
        return;
    }
    eval_ensure_schema($pdo);
    $raw = (string)file_get_contents('php://input');
    $in = json_decode($raw !== '' ? $raw : '{}', true);
    if (!is_array($in)) {
        echo json_encode(['ok' => false, 'msg' => 'JSON inválido']);
        return;
    }
    $action = (string)($in['action'] ?? '');
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        echo json_encode(['ok' => false, 'msg' => 'Sin escuela en sesión']);
        return;
    }
    try {
        if ($action === 'save_eval_cell') {
            $hojaId = (int)($in['hoja_id'] ?? 0);
            $columnaId = (int)($in['columna_id'] ?? 0);
            $alumnoId = (int)($in['alumno_id'] ?? 0);
            $valorRaw = $in['valor'] ?? null;
            $valor = null;
            if ($valorRaw === '' || $valorRaw === null) {
                $valor = null;
            } else {
                $v = (int)$valorRaw;
                if ($v < 5) {
                    $v = 5;
                }
                if ($v > 10) {
                    $v = 10;
                }
                $valor = $v;
            }
            if ($hojaId <= 0 || $columnaId <= 0 || $alumnoId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare(
                'SELECT ec.id FROM eval_columnas ec INNER JOIN eval_hojas eh ON eh.id = ec.hoja_id
                 WHERE ec.id = :c AND ec.hoja_id = :h AND eh.escuela_code = :e LIMIT 1'
            );
            $st->execute([':c' => $columnaId, ':h' => $hojaId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Columna no válida']);
                return;
            }
            if ($valor === null) {
                $del = $pdo->prepare('DELETE FROM eval_valores WHERE columna_id = :c AND alumno_id = :al LIMIT 1');
                $del->execute([':c' => $columnaId, ':al' => $alumnoId]);
            } else {
                $sql = 'INSERT INTO eval_valores (columna_id, alumno_id, valor) VALUES (:c, :al, :v)
                    ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = CURRENT_TIMESTAMP';
                $up = $pdo->prepare($sql);
                $up->execute([':c' => $columnaId, ':al' => $alumnoId, ':v' => $valor]);
            }
            echo json_encode(['ok' => true]);
            return;
        }
        if ($action === 'sync_eval_columna_meta') {
            $hojaId = (int)($in['hoja_id'] ?? 0);
            $columnaId = (int)($in['columna_id'] ?? 0);
            $nombre = mb_substr((string)($in['nombre'] ?? ''), 0, 255);
            $pct = isset($in['porcentaje']) ? (float)$in['porcentaje'] : 0.0;
            if ($pct < 0) {
                $pct = 0.0;
            }
            if ($pct > 100) {
                $pct = 100.0;
            }
            if ($hojaId <= 0 || $columnaId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare(
                'SELECT ec.id FROM eval_columnas ec INNER JOIN eval_hojas eh ON eh.id = ec.hoja_id
                 WHERE ec.id = :c AND ec.hoja_id = :h AND eh.escuela_code = :e LIMIT 1'
            );
            $st->execute([':c' => $columnaId, ':h' => $hojaId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Columna no válida']);
                return;
            }
            $upd = $pdo->prepare('UPDATE eval_columnas SET nombre = :n, porcentaje = :p WHERE id = :c AND hoja_id = :h LIMIT 1');
            $upd->execute([':n' => $nombre, ':p' => $pct, ':c' => $columnaId, ':h' => $hojaId]);
            echo json_encode(['ok' => true]);
            return;
        }
        if ($action === 'sync_eval_hoja_prom_pct') {
            $hojaId = (int)($in['hoja_id'] ?? 0);
            $pct = isset($in['porcentaje_prom_hoja']) ? (float)$in['porcentaje_prom_hoja'] : 0.0;
            if ($pct < 0) {
                $pct = 0.0;
            }
            if ($pct > 100) {
                $pct = 100.0;
            }
            if ($hojaId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare('SELECT id FROM eval_hojas WHERE id = :h AND escuela_code = :e LIMIT 1');
            $st->execute([':h' => $hojaId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Hoja no válida']);
                return;
            }
            $upd = $pdo->prepare('UPDATE eval_hojas SET porcentaje_prom_hoja = :p WHERE id = :h LIMIT 1');
            $upd->execute([':p' => $pct, ':h' => $hojaId]);
            echo json_encode(['ok' => true]);
            return;
        }
        if ($action === 'create_eval_columna') {
            $hojaId = (int)($in['hoja_id'] ?? 0);
            $nombre = mb_substr((string)($in['nombre'] ?? 'Otro'), 0, 255);
            $pct = isset($in['porcentaje']) ? (float)$in['porcentaje'] : 0.0;
            if ($pct < 0) {
                $pct = 0.0;
            }
            if ($pct > 100) {
                $pct = 100.0;
            }
            if ($hojaId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare('SELECT id FROM eval_hojas WHERE id = :h AND escuela_code = :e LIMIT 1');
            $st->execute([':h' => $hojaId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Hoja no válida']);
                return;
            }
            $stMax = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 AS n FROM eval_columnas WHERE hoja_id = :h');
            $stMax->execute([':h' => $hojaId]);
            $orden = (int)$stMax->fetchColumn();
            $ins = $pdo->prepare(
                'INSERT INTO eval_columnas (hoja_id, orden, nombre, porcentaje) VALUES (:h, :o, :n, :p)'
            );
            $ins->execute([':h' => $hojaId, ':o' => $orden, ':n' => $nombre, ':p' => $pct]);
            $newId = (int)$pdo->lastInsertId();
            echo json_encode(['ok' => true, 'id' => $newId, 'orden' => $orden]);
            return;
        }
        if ($action === 'delete_eval_columna') {
            $hojaId = (int)($in['hoja_id'] ?? 0);
            $columnaId = (int)($in['columna_id'] ?? 0);
            if ($hojaId <= 0 || $columnaId <= 0) {
                echo json_encode(['ok' => false, 'msg' => 'Parámetros incompletos']);
                return;
            }
            $st = $pdo->prepare(
                'SELECT ec.id FROM eval_columnas ec INNER JOIN eval_hojas eh ON eh.id = ec.hoja_id
                 WHERE ec.id = :c AND ec.hoja_id = :h AND eh.escuela_code = :e LIMIT 1'
            );
            $st->execute([':c' => $columnaId, ':h' => $hojaId, ':e' => $esc]);
            if (!$st->fetch()) {
                echo json_encode(['ok' => false, 'msg' => 'Columna no válida']);
                return;
            }
            $cnt = $pdo->prepare('SELECT COUNT(*) FROM eval_columnas WHERE hoja_id = :h');
            $cnt->execute([':h' => $hojaId]);
            if ((int)$cnt->fetchColumn() <= 1) {
                echo json_encode(['ok' => false, 'msg' => 'Debe quedar al menos una columna de evaluación']);
                return;
            }
            $del = $pdo->prepare('DELETE FROM eval_columnas WHERE id = :c AND hoja_id = :h LIMIT 1');
            $del->execute([':c' => $columnaId, ':h' => $hojaId]);
            echo json_encode(['ok' => true]);
            return;
        }
        echo json_encode(['ok' => false, 'msg' => 'Acción no reconocida']);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'msg' => 'Error al guardar']);
    }
}

if (($_GET['page'] ?? '') === 'calif_prueba_api' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['logged_in'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => 'No autorizado']);
        exit;
    }
    calif_prueba_api_dispatch();
    exit;
}

if (($_GET['page'] ?? '') === 'hoja_evaluacion_api' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['logged_in'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => 'No autorizado']);
        exit;
    }
    eval_prueba_api_dispatch();
    exit;
}

if (($_GET['page'] ?? '') === 'formatos_api') {
    header('Content-Type: application/json; charset=utf-8');
    if (empty($_SESSION['logged_in'])) {
        echo json_encode(['ok' => false, 'msg' => 'No autorizado'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $esc_fa = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $pdo_fa = sigae_pdo();
    if ($esc_fa === '' || !$pdo_fa) {
        echo json_encode(['ok' => false, 'msg' => 'Sin escuela activa o sin MySQL'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $raw_in = file_get_contents('php://input');
        $body_fa = json_decode((string)$raw_in, true);
        if (!is_array($body_fa)) {
            $body_fa = [];
        }
        $act_post = (string)($body_fa['action'] ?? '');
        if ($act_post === 'guardar_registro') {
            $fmt_post = strtolower(trim((string)($body_fa['formato'] ?? '')));
            $fmt_ok = ['acta', 'citatorio', 'canalizacion', 'incidente', 'rezago'];
            if (!in_array($fmt_post, $fmt_ok, true)) {
                echo json_encode(['ok' => false, 'msg' => 'Formato no válido'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $aid_post = isset($body_fa['alumno_id']) ? (int)$body_fa['alumno_id'] : 0;
            if ($aid_post <= 0 || !expediente_alumno_id_valid_for_escuela($pdo_fa, $aid_post, $esc_fa)) {
                echo json_encode(['ok' => false, 'msg' => 'Alumno no válido para la escuela activa'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $folio_post = sigae_formatos_log_new_folio($fmt_post, $esc_fa);
            $uid_post = null;
            if (isset($_SESSION['usuario_id'])) {
                $u_p = (int)$_SESSION['usuario_id'];
                $uid_post = $u_p > 0 ? $u_p : null;
            }
            $ok_ins = sigae_formatos_log_insert($pdo_fa, $aid_post, $esc_fa, $fmt_post, $folio_post, $uid_post);
            if (!$ok_ins) {
                echo json_encode(['ok' => false, 'msg' => 'No se pudo guardar en el expediente'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => true, 'folio' => $folio_post], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['ok' => false, 'msg' => 'Acción POST no válida'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $action_fa = (string)($_GET['action'] ?? 'alumnos');
    if ($action_fa === 'grados') {
        $grados_fa = admin_distinct_grados_alumnos($esc_fa);
        echo json_encode(['ok' => true, 'grados' => $grados_fa], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action_fa === 'grupos') {
        $gd_fa = trim((string)($_GET['grado'] ?? ''));
        $grupos_fa = admin_distinct_grupos_alumnos($esc_fa, $gd_fa === '' ? null : $gd_fa);
        echo json_encode(['ok' => true, 'grupos' => $grupos_fa], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action_fa === 'alumnos') {
        $rapid_fa = isset($_GET['rapid']) && (string)$_GET['rapid'] === '1';
        $q_fa = trim((string)($_GET['q'] ?? ''));
        $gd_sel = trim((string)($_GET['grado'] ?? ''));
        $gp_sel = trim((string)($_GET['grupo'] ?? ''));
        $rows_fa = admin_formatos_api_fetch_alumnos($esc_fa, $rapid_fa, $gd_sel, $gp_sel, $q_fa);
        $out_fa = [];
        foreach ($rows_fa as $r_fa) {
            $out_fa[] = [
                'id' => (int)($r_fa['id'] ?? 0),
                'nombre' => (string)($r_fa['nombre'] ?? ''),
                'grado' => (string)($r_fa['grado'] ?? ''),
                'grupo' => (string)($r_fa['grupo'] ?? ''),
            ];
        }
        echo json_encode(['ok' => true, 'alumnos' => $out_fa], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Acción no válida'], JSON_UNESCAPED_UNICODE);
    exit;
}

$page = $_GET['page'] ?? 'login';
if (empty($_SESSION['logged_in'])) {
    $page = 'login';
}
if ($page === 'calif_prueba_api' || $page === 'hoja_evaluacion_api' || $page === 'formatos_api') {
    $page = 'menu';
}

if (!empty($_SESSION['logged_in']) && $page === 'premenu') {
    header('Location: index.php?page=select_escuela');
    exit;
}

if (!empty($_SESSION['logged_in']) && $page === 'menu' && empty($_SESSION['escuela_seleccionada'])) {
    header('Location: index.php?page=select_escuela');
    exit;
}

if (!empty($_SESSION['logged_in']) && $page === 'admin_importar_alumnos' && isset($_GET['download']) && $_GET['download'] === 'plantilla') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="plantilla_alumnos_sigae.csv"');
    echo "\xEF\xBB\xBF";
    echo "numero_lista,nombre\n";
    exit;
}

// Módulos retirados del sistema activo: redirigir a menú.
if (!empty($_SESSION['logged_in']) && in_array($page, ['evaluacion_grid','evaluacion_print','desempeno_selector','desempeno_grid'], true)) {
    header('Location: index.php?page=menu');
    exit;
}

$module = $_GET['module'] ?? 'alumnos';
// Módulos retirados del sistema activo: bloquear acceso por URL directa.
if (!empty($_SESSION['logged_in']) && in_array($module, ['evaluacion', 'calificaciones'], true)) {
    header('Location: index.php?page=menu');
    exit;
}
$grado = $_GET['grado'] ?? '1';
$grupo = $_GET['grupo'] ?? 'A';
$materia = $_GET['materia'] ?? 'Historia';
$trimestre_explicito_url = isset($_GET['trimestre']);
$trimestre = $trimestre_explicito_url ? (int)$_GET['trimestre'] : 1;
if ($trimestre < 1 || $trimestre > 3) {
    $trimestre = 1;
}
// Calendario institucional: sugerencia de trimestre por defecto solo si el usuario no envió trimestre en la URL
// (los selectores siguen pudiendo cambiarlo; al enviar el formulario queda explícito en $_GET).
if (!$trimestre_explicito_url && !empty($_SESSION['logged_in'])) {
    $pdo_tri_sug = sigae_pdo();
    if ($pdo_tri_sug) {
        $tri_sug = sigae_calendario_sugerir_trimestre_sigae($pdo_tri_sug, date('Y-m-d'));
        if ($tri_sug !== null) {
            $trimestre = $tri_sug;
        }
    }
}
$periodo_escuela_id = isset($_GET['periodo_id']) ? (int)$_GET['periodo_id'] : 0;
$sigae_periodo_ctx = null;
if (!empty($_SESSION['logged_in'])) {
    $pdo_pe_ctx = sigae_pdo();
    $esc_pe_ctx = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($pdo_pe_ctx && $esc_pe_ctx !== '' && in_array($page, ['calif_prueba', 'hoja_evaluacion', 'boleta_evaluacion', 'expediente'], true)) {
        $sigae_periodo_ctx = sigae_resolve_periodo_escolar($pdo_pe_ctx, $esc_pe_ctx, $periodo_escuela_id, $trimestre);
        if (!empty($sigae_periodo_ctx['from_db'])) {
            $te = (int)($sigae_periodo_ctx['trimestre'] ?? 1);
            if ($te >= 1 && $te <= 3) {
                $trimestre = $te;
            }
            if ((int)($sigae_periodo_ctx['periodo_id'] ?? 0) > 0) {
                $periodo_escuela_id = (int)$sigae_periodo_ctx['periodo_id'];
            }
        }
    }
}

if (!empty($_SESSION['logged_in']) && ($_GET['expediente_ajax'] ?? '') === '1' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $pdo = sigae_pdo();
    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $sub = (string)($_POST['ajax_action'] ?? '');
    if ($sub === 'save_padecimientos') {
        $aid = (int)($_POST['alumno_id'] ?? 0);
        $pad = mb_substr(trim((string)($_POST['padecimientos'] ?? '')), 0, 8000);
        if (!$pdo || $esc === '' || $aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
            echo json_encode(['ok' => false, 'msg' => 'No se pudo validar el alumno o la sesión.']);
            exit;
        }
        $ok = expediente_save_padecimientos_db($pdo, $aid, $esc, $pad);
        echo json_encode(['ok' => $ok, 'msg' => $ok ? 'Información guardada correctamente.' : 'Error al guardar en la base de datos.']);
        exit;
    }
    if ($sub === 'ia360_analizar') {
        if (!$pdo || $esc === '') {
            echo json_encode(['ok' => false, 'msg' => 'Sin conexión a datos o escuela activa.']);
            exit;
        }
        $aid = (int)($_POST['alumno_id'] ?? 0);
        $grado_ia = trim((string)($_POST['grado'] ?? ''));
        $grupo_ia = trim((string)($_POST['grupo'] ?? ''));
        $mat_ia = trim((string)($_POST['materia'] ?? ''));
        $trim_ia = (int)($_POST['trimestre'] ?? 1);
        if ($trim_ia < 1 || $trim_ia > 3) {
            $trim_ia = 1;
        }
        if ($aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
            echo json_encode(['ok' => false, 'msg' => 'Alumno no válido para la escuela activa.']);
            exit;
        }
        $sid_ia = (string)($_POST['student_sid'] ?? (string)$aid);
        $nombre_ia = trim((string)($_POST['nombre_alumno'] ?? ''));
        if ($nombre_ia === '') {
            $nombre_ia = 'Alumno ID ' . $aid;
        }
        $exp_ctx_ia = sigae_resolve_periodo_escolar($pdo, $esc, 0, $trim_ia);
        if (!is_array($exp_ctx_ia)) {
            $exp_ctx_ia = ['trimestre' => $trim_ia, 'f_ini' => '', 'f_fin' => ''];
        }
        $f_ini_ia = (string)($exp_ctx_ia['f_ini'] ?? '');
        $f_fin_ia = (string)($exp_ctx_ia['f_fin'] ?? '');
        $tn_ia = (int)($exp_ctx_ia['trimestre'] ?? $trim_ia);
        if ($tn_ia < 1 || $tn_ia > 3) {
            $tn_ia = $trim_ia;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini_ia) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin_ia)) {
            $defRi = eval_trimestre_rango_fechas($tn_ia >= 1 && $tn_ia <= 3 ? $tn_ia : 1);
            $f_ini_ia = $defRi[0];
            $f_fin_ia = $defRi[1];
        }
        $datosTxt = sigae_ia360_recolectar_datos(
            $pdo,
            $esc,
            $aid,
            $sid_ia,
            $grado_ia !== '' ? $grado_ia : '1',
            $grupo_ia !== '' ? $grupo_ia : 'A',
            $tn_ia,
            $f_ini_ia,
            $f_fin_ia,
            $nombre_ia,
            $mat_ia
        );
        $prompt = sigae_ia360_build_super_prompt($datosTxt, $mat_ia);
        $gem = sigae_ia360_call_gemini($prompt);
        if (empty($gem['ok'])) {
            $manual = sigae_ia360_build_manual_copy_pack($datosTxt, $mat_ia, $nombre_ia);
            echo json_encode([
                'ok' => false,
                'msg' => (string)($gem['msg'] ?? 'Error en IA.'),
                'manual_copy' => $manual,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok' => true,
            'text' => (string)($gem['text'] ?? ''),
            'msg' => 'Análisis generado.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($sub === 'ia360_guardar_bitacora') {
        if (!$pdo || $esc === '') {
            echo json_encode(['ok' => false, 'msg' => 'Sin conexión a datos o escuela activa.']);
            exit;
        }
        $aid = (int)($_POST['alumno_id'] ?? 0);
        $grado_ia = trim((string)($_POST['grado'] ?? ''));
        $grupo_ia = trim((string)($_POST['grupo'] ?? ''));
        $mat_ia = trim((string)($_POST['materia'] ?? ''));
        if ($aid <= 0 || !expediente_alumno_id_valid_for_escuela($pdo, $aid, $esc)) {
            echo json_encode(['ok' => false, 'msg' => 'Alumno no válido para la escuela activa.']);
            exit;
        }
        $texto = trim((string)($_POST['texto_analisis'] ?? ''));
        if ($texto === '') {
            echo json_encode(['ok' => false, 'msg' => 'No hay texto de análisis para guardar.']);
            exit;
        }
        if (function_exists('mb_strlen') && mb_strlen($texto) > 60000) {
            $texto = mb_substr($texto, 0, 60000) . "\n…[texto truncado por límite de almacenamiento]";
        } elseif (strlen($texto) > 60000) {
            $texto = substr($texto, 0, 60000) . "\n…[texto truncado por límite de almacenamiento]";
        }
        $sid_ia = (string)($_POST['student_sid'] ?? (string)$aid);
        $gk = ($grado_ia !== '' ? $grado_ia : '1') . ($grupo_ia !== '' ? $grupo_ia : 'A');
        $eid = admin_resolve_escuela_id_by_code($esc);
        $payload = [
            'student_id' => $sid_ia,
            'alumno_id' => $aid,
            'fecha' => date('d/m/Y H:i'),
            'categoria' => 'ANÁLISIS IA',
            'tipo' => 'ANÁLISIS IA',
            'observaciones' => $texto,
            'pasos' => 'Registro generado por Análisis Integral 360° (IA). Conservar en expediente y dar seguimiento institucional según dictamen.',
            'estatus' => 'En seguimiento',
            'grupo_key' => $gk,
            'grado' => $grado_ia !== '' ? $grado_ia : '1',
            'grupo' => $grupo_ia !== '' ? $grupo_ia : 'A',
            'materia' => $mat_ia !== '' ? $mat_ia : 'Integración',
            'escuela_code' => $esc,
            'escuela_id' => $eid,
            'docente_nombre' => (string)($_SESSION['docente_nombre'] ?? ''),
            'username' => (string)($_SESSION['username'] ?? ''),
            'gravedad' => 'Informativo / prospectivo',
        ];
        $saved = false;
        try {
            $saved = db_insert_record('bitacora', $payload);
        } catch (Throwable $e) {
            $saved = false;
        }
        echo json_encode([
            'ok' => $saved,
            'msg' => $saved ? 'Análisis guardado en bitácora como ANÁLISIS IA.' : 'No se pudo guardar en bitácora. Revise la conexión o permisos MySQL.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => false, 'msg' => 'Acción no reconocida.']);
    exit;
}

$group_key = $grado . $grupo;
$current_students = $students_by_group[$group_key] ?? [];
$attendance_date = $_GET['attendance_date'] ?? date('Y-m-d');
$current_attendance = [];
if (!empty($_SESSION['logged_in']) && $module === 'asistencias') {
    $esc_ctx_asist = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc_ctx_asist !== '') {
        $gid_ctx_asist = asistencias_resolve_grupo_id($esc_ctx_asist, (string)$grado, (string)$grupo);
        if ($gid_ctx_asist !== null) {
            $current_attendance = asistencias_fetch_map($esc_ctx_asist, $gid_ctx_asist, (string)$materia, (string)$attendance_date);
        }
    }
}
$selected_student_id = $_GET['student'] ?? '';
$selected_student = null;
foreach ($current_students as $stu) {
    if ($stu['id'] === $selected_student_id) {
        $selected_student = $stu;
        break;
    }
}

// Bitácora/Reportes (form) y Expediente: si student no coincide con $current_students
// (p.ej. id numérico de MySQL), resolver desde tabla alumnos. Expediente no envía module=bitacora|reporte
// (por defecto module=alumnos), por eso aquí se trata form y expediente por separado.
if (
    $selected_student === null
    && $selected_student_id !== ''
    && ctype_digit((string)$selected_student_id)
    && (
        $page === 'expediente'
        || $page === 'seguimiento'
        || ($page === 'form' && ($module === 'bitacora' || $module === 'reporte'))
    )
) {
    $pdo = sigae_pdo();
    $esc_activa_br = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($pdo && $esc_activa_br !== '') {
        try {
            $cols = admin_db_cols('alumnos');
            $colId = admin_pick_col($cols, ['id', 'alumno_id']);
            $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
            $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
            $colGrado = admin_pick_col($cols, ['grado']);
            $colGrupo = admin_pick_col($cols, ['grupo']);
            $colEscId = admin_pick_col($cols, ['escuela_id']);
            $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
            $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);

            if ($colId && $colNombre && ($colEscCode || $colEscId)) {
                $sel = ["`{$colId}` AS id", "`{$colNombre}` AS nombre"];
                if ($colNL) $sel[] = "`{$colNL}` AS numero_lista";
                if ($colGrado) $sel[] = "`{$colGrado}` AS grado";
                if ($colGrupo) $sel[] = "`{$colGrupo}` AS grupo";
                if ($colFoto) {
                    $sel[] = "`{$colFoto}` AS foto";
                }

                $where = ["`{$colId}` = :id"];
                $params = [':id' => (int)$selected_student_id];
                if ($colEscCode) {
                    $where[] = "`{$colEscCode}` = :esc";
                    $params[':esc'] = $esc_activa_br;
                } else {
                    $escId = admin_resolve_escuela_id_by_code($esc_activa_br);
                    if ($escId !== null) {
                        $where[] = "`{$colEscId}` = :eid";
                        $params[':eid'] = $escId;
                    }
                }

                $st = $pdo->prepare("SELECT " . implode(', ', $sel) . " FROM `alumnos` WHERE " . implode(' AND ', $where) . " LIMIT 1");
                $st->execute($params);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($r) && ($r['id'] ?? '') !== '') {
                    // Mantiene el contexto de la URL cuando existe; si no, usa grado/grupo de MySQL.
                    $gd_url = trim((string)$grado);
                    $gp_url = trim((string)$grupo);
                    $gd_db = isset($r['grado']) ? trim((string)$r['grado']) : '';
                    $gp_db = isset($r['grupo']) ? trim((string)$r['grupo']) : '';
                    $gd_final = $gd_url !== '' ? $gd_url : $gd_db;
                    $gp_final = $gp_url !== '' ? $gp_url : $gp_db;

                    $selected_student = [
                        'id' => (string)($r['id'] ?? $selected_student_id),
                        'nl' => (string)($r['numero_lista'] ?? ''),
                        'nombre' => (string)($r['nombre'] ?? ''),
                        'grado' => $gd_final !== '' ? $gd_final : (string)$grado,
                        'grupo' => $gp_final !== '' ? $gp_final : (string)$grupo,
                        'materia' => (string)$materia,
                        'foto' => trim((string)($r['foto'] ?? '')),
                    ];
                }
            }
        } catch (Throwable $e) {
            // sin resolución: se mantiene null y la UI mostrará ruta para elegir alumno
        }
    }
}

if (
    $page === 'expediente'
    && is_array($selected_student)
    && trim((string)($selected_student['foto'] ?? '')) === ''
    && $selected_student_id !== ''
    && ctype_digit((string)$selected_student_id)
) {
    $pdo_foto = sigae_pdo();
    $esc_foto = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($pdo_foto && $esc_foto !== '') {
        try {
            $cols = admin_db_cols('alumnos');
            $colId = admin_pick_col($cols, ['id', 'alumno_id']);
            $colFoto = admin_pick_col($cols, ['foto', 'fotografia', 'imagen', 'photo', 'url_foto']);
            $colEscCode = admin_pick_col($cols, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
            $colEscId = admin_pick_col($cols, ['escuela_id']);
            if ($colId && $colFoto && ($colEscCode || $colEscId)) {
                $where = ["`{$colId}` = :id"];
                $params = [':id' => (int)$selected_student_id];
                if ($colEscCode) {
                    $where[] = "`{$colEscCode}` = :esc";
                    $params[':esc'] = $esc_foto;
                } else {
                    $eid = admin_resolve_escuela_id_by_code($esc_foto);
                    if ($eid === null) {
                        $where = [];
                    } else {
                        $where[] = "`{$colEscId}` = :eid";
                        $params[':eid'] = $eid;
                    }
                }
                if ($where) {
                    $stf = $pdo_foto->prepare(
                        "SELECT `{$colFoto}` AS foto FROM `alumnos` WHERE " . implode(' AND ', $where) . ' LIMIT 1'
                    );
                    $stf->execute($params);
                    $rf = $stf->fetch(PDO::FETCH_ASSOC);
                    if (is_array($rf) && trim((string)($rf['foto'] ?? '')) !== '') {
                        $selected_student['foto'] = trim((string)$rf['foto']);
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }
}

if ($page === 'expediente_pdf_registro') {
    require_login();
    $self_pdf = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $back_q = array_filter([
        'page' => 'expediente',
        'student' => ($t = trim((string)($_GET['student'] ?? ''))) !== '' ? $t : null,
        'grado' => $_GET['grado'] ?? null,
        'grupo' => $_GET['grupo'] ?? null,
        'materia' => $_GET['materia'] ?? null,
        'module' => isset($_GET['module']) ? trim((string)$_GET['module']) : null,
        'trimestre' => isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : null,
        'periodo_id' => isset($_GET['periodo_id']) && (int)$_GET['periodo_id'] > 0 ? (int)$_GET['periodo_id'] : null,
    ], static function ($v) {
        return $v !== null && $v !== '';
    });
    $pdf_emit_html = static function (string $title, string $body_html, string $self, array $back_q): void {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . h($title) . ' — SIGAE</title>';
        echo '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#f8fafc;color:#0f172a;margin:0;padding:28px;max-width:560px}h1{font-size:1.25rem;margin:0 0 12px;color:#0b2c5f}p{font-size:14px;line-height:1.5;color:#475569;margin:0 0 10px}.box{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-top:16px}a{display:inline-block;margin-top:14px;padding:10px 16px;border-radius:10px;background:#0b2c5f;color:#fff;font-weight:600;text-decoration:none;font-size:14px}</style></head><body>';
        echo '<h1>' . h($title) . '</h1>';
        echo $body_html;
        echo '<div class="box"><p>Volver al expediente del alumno.</p><a href="' . h($self) . '?' . h(http_build_query($back_q)) . '">← Expediente</a></div></body></html>';
    };

    $tipo_pdf = strtolower(trim((string)($_GET['tipo'] ?? '')));
    $case_pdf = isset($_GET['case_id']) ? (int)$_GET['case_id'] : 0;
    $stu_pdf = trim((string)($_GET['student'] ?? ''));
    $ok_tipo = ($tipo_pdf === 'bitacora' || $tipo_pdf === 'reporte');
    if (!$ok_tipo || $case_pdf <= 0 || $stu_pdf === '') {
        $pdf_emit_html('PDF registro', '<p>Parámetros incompletos. Use <strong>tipo</strong>=bitacora|reporte, <strong>case_id</strong> y <strong>student</strong> desde el expediente.</p>', $self_pdf, $back_q);
        exit;
    }

    $esc_pdf = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc_pdf === '') {
        $pdf_emit_html('PDF registro', '<p>Seleccione una escuela activa para generar el PDF.</p>', $self_pdf, $back_q);
        exit;
    }

    $pdo_pdf = sigae_pdo();
    if (!$pdo_pdf) {
        $pdf_emit_html('PDF registro', '<p>No hay conexión a la base de datos.</p>', $self_pdf, $back_q);
        exit;
    }

    $hist_type = $tipo_pdf === 'reporte' ? 'reporte' : 'bitacora';
    $hist_aid = (ctype_digit($stu_pdf) && (int)$stu_pdf > 0) ? (int)$stu_pdf : null;
    $rows_pdf = db_fetch_history($hist_type, $stu_pdf, $case_pdf, $hist_aid);
    if (!is_array($rows_pdf) || !isset($rows_pdf[0]) || !is_array($rows_pdf[0])) {
        $pdf_emit_html('PDF registro', '<p>Registro no encontrado o sin permiso para verlo.</p>', $self_pdf, $back_q);
        exit;
    }
    $row_pdf = $rows_pdf[0];

    $row_esc_pdf = trim((string)($row_pdf['escuela_code'] ?? ''));
    $aid_row_pdf = isset($row_pdf['alumno_id']) && $row_pdf['alumno_id'] !== null && $row_pdf['alumno_id'] !== ''
        ? (int)$row_pdf['alumno_id'] : 0;
    $ok_escuela_pdf = false;
    if ($row_esc_pdf !== '' && $row_esc_pdf === $esc_pdf) {
        $ok_escuela_pdf = true;
    }
    if (!$ok_escuela_pdf && $aid_row_pdf > 0 && expediente_alumno_id_valid_for_escuela($pdo_pdf, $aid_row_pdf, $esc_pdf)) {
        $ok_escuela_pdf = true;
    }
    if (!$ok_escuela_pdf) {
        $pdf_emit_html('PDF registro', '<p>No se pudo validar que el registro pertenezca a su escuela activa.</p>', $self_pdf, $back_q);
        exit;
    }

    $nombre_alum_pdf = '';
    if (ctype_digit($stu_pdf) && (int)$stu_pdf > 0) {
        try {
            $cols_na = admin_db_cols('alumnos');
            $colId_na = admin_pick_col($cols_na, ['id', 'alumno_id']);
            $colNombre_na = admin_pick_col($cols_na, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
            $colEscCode_na = admin_pick_col($cols_na, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
            $colEscId_na = admin_pick_col($cols_na, ['escuela_id']);
            if ($colId_na && $colNombre_na && ($colEscCode_na || $colEscId_na)) {
                $w_na = ["`{$colId_na}` = :id"];
                $p_na = [':id' => (int)$stu_pdf];
                if ($colEscCode_na) {
                    $w_na[] = "`{$colEscCode_na}` = :esc";
                    $p_na[':esc'] = $esc_pdf;
                } else {
                    $eid_na = admin_resolve_escuela_id_by_code($esc_pdf);
                    if ($eid_na === null) {
                        $w_na = [];
                    } else {
                        $w_na[] = "`{$colEscId_na}` = :eid";
                        $p_na[':eid'] = $eid_na;
                    }
                }
                if ($w_na) {
                    $st_na = $pdo_pdf->prepare(
                        "SELECT `{$colNombre_na}` AS nombre_al FROM `alumnos` WHERE " . implode(' AND ', $w_na) . ' LIMIT 1'
                    );
                    $st_na->execute($p_na);
                    $r_na = $st_na->fetch(PDO::FETCH_ASSOC);
                    if (is_array($r_na)) {
                        $nombre_alum_pdf = trim((string)($r_na['nombre_al'] ?? ''));
                    }
                }
            }
        } catch (Throwable $e) {
            $nombre_alum_pdf = '';
        }
    }
    if ($nombre_alum_pdf === '') {
        $nombre_alum_pdf = 'Alumno (código: ' . $stu_pdf . ')';
    }

    $grado_pdf = trim((string)($row_pdf['grado'] ?? ''));
    if ($grado_pdf === '') {
        $grado_pdf = trim((string)($_GET['grado'] ?? ''));
    }
    $grupo_pdf = trim((string)($row_pdf['grupo'] ?? ''));
    if ($grupo_pdf === '') {
        $grupo_pdf = trim((string)($_GET['grupo'] ?? ''));
    }
    $mat_pdf = trim((string)($row_pdf['materia'] ?? ''));
    if ($mat_pdf === '') {
        $mat_pdf = trim((string)($_GET['materia'] ?? ''));
    }
    $docente_pdf = (string)($_SESSION['docente_nombre'] ?? '');
    $tri_pdf = isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : 1;
    if ($tri_pdf < 1 || $tri_pdf > 3) {
        $tri_pdf = 1;
    }
    $ctx_pdf = sigae_resolve_periodo_escolar($pdo_pdf, $esc_pdf, 0, $tri_pdf);
    $periodo_txt_pdf = (string)($ctx_pdf['nombre'] ?? ('Trimestre ' . $tri_pdf));
    $ident_reg = sigae_escuela_identidad_por_code($esc_pdf, $pdo_pdf);
    $escuela_nombre_pdf = (string)($ident_reg['nombre_completo'] ?? '');
    $cct_plantel_reg = (string)($ident_reg['cct'] ?? '');

    $fecha_reg_pdf = isset($row_pdf['fecha_registro']) ? strtotime((string)$row_pdf['fecha_registro']) : false;
    $fecha_str_pdf = ($fecha_reg_pdf !== false) ? date('d/m/Y H:i', $fecha_reg_pdf) : '—';
    $tipo_doc_pdf = $tipo_pdf === 'reporte' ? 'Reporte académico' : 'Bitácora';
    $tipo_inci_pdf = (string)($row_pdf['tipo'] ?? '');
    $categoria_pdf = (string)($row_pdf['categoria'] ?? '');
    $gravedad_pdf = (string)($row_pdf['gravedad'] ?? '');
    $estado_reg_pdf = (string)($row_pdf['estado_registro'] ?? 'activo');
    $estatus_pdf = (string)($row_pdf['estatus'] ?? '');
    $folio_pdf = (string)($row_pdf['folio'] ?? '');
    $obs_pdf = (string)($row_pdf['observaciones'] ?? '');
    $pasos_pdf = (string)($row_pdf['pasos'] ?? '');

    $autoload_pdf = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload_pdf)) {
        $pdf_emit_html(
            'PDF no disponible',
            '<p><strong>PDF no disponible (Dompdf no instalado).</strong> En la carpeta del proyecto ejecute: <code>composer install</code> (o <code>composer require dompdf/dompdf</code>).</p>',
            $self_pdf,
            $back_q
        );
        exit;
    }
    require_once $autoload_pdf;
    if (!class_exists(\Dompdf\Dompdf::class)) {
        $pdf_emit_html(
            'PDF no disponible',
            '<p><strong>PDF no disponible (Dompdf no instalado).</strong> La librería no se cargó correctamente.</p>',
            $self_pdf,
            $back_q
        );
        exit;
    }

    $html_pdf = '<!DOCTYPE html><html lang="es"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>';
    $html_pdf .= '<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11pt;color:#111;margin:12mm;}
h1{font-size:15pt;color:#0b2c5f;margin:0 0 8pt;}
.meta{font-size:9pt;color:#333;margin-bottom:14pt;line-height:1.35;}
.section{margin-top:10pt;}
.label{font-weight:bold;color:#222;}
.box{border:1px solid #999;padding:8pt;margin-top:4pt;min-height:36pt;white-space:pre-wrap;}
.firmas{margin-top:28pt;width:100%;}
.firma{float:left;width:46%;text-align:center;border-top:1px solid #000;padding-top:6pt;font-size:9pt;margin-right:4%;}
.clear{clear:both;}
</style></head><body>';
    $html_pdf .= '<h1>' . h($escuela_nombre_pdf) . '</h1>';
    $html_pdf .= '<div class="meta">';
    if ($cct_plantel_reg !== '') {
        $html_pdf .= 'CCT: ' . h($cct_plantel_reg) . ' · ';
    }
    $html_pdf .= 'Materia: ' . h($mat_pdf !== '' ? $mat_pdf : '—') . ' · Docente: ' . h($docente_pdf !== '' ? $docente_pdf : '—');
    $html_pdf .= ' · Periodo: ' . h($periodo_txt_pdf) . ' (SIGAE T' . (int)$tri_pdf . ')</div>';

    $html_pdf .= '<div class="section"><span class="label">Alumno:</span> ' . h($nombre_alum_pdf) . '<br/>';
    $html_pdf .= '<span class="label">Grupo:</span> ' . h($grado_pdf !== '' ? $grado_pdf . '° ' . $grupo_pdf : ($grupo_pdf !== '' ? $grupo_pdf : '—')) . '</div>';

    $html_pdf .= '<div class="section"><span class="label">Documento:</span> ' . h($tipo_doc_pdf) . '<br/>';
    $html_pdf .= '<span class="label">Fecha:</span> ' . h($fecha_str_pdf) . '<br/>';
    if ($tipo_doc_pdf === 'Bitácora' && $tipo_inci_pdf !== '') {
        $html_pdf .= '<span class="label">Tipo de incidencia:</span> ' . h($tipo_inci_pdf) . '<br/>';
    } elseif ($tipo_inci_pdf !== '') {
        $html_pdf .= '<span class="label">Tipo:</span> ' . h($tipo_inci_pdf) . '<br/>';
    }
    $html_pdf .= '<span class="label">Categoría:</span> ' . h($categoria_pdf !== '' ? $categoria_pdf : '—') . '<br/>';
    $html_pdf .= '<span class="label">Gravedad:</span> ' . h($gravedad_pdf !== '' ? $gravedad_pdf : '—') . '<br/>';
    $html_pdf .= '<span class="label">Estado del registro:</span> ' . h($estado_reg_pdf) . '<br/>';
    if ($estatus_pdf !== '') {
        $html_pdf .= '<span class="label">Estatus:</span> ' . h($estatus_pdf) . '<br/>';
    }
    if ($folio_pdf !== '') {
        $html_pdf .= '<span class="label">Folio:</span> ' . h($folio_pdf) . '<br/>';
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><div class="label">Observaciones</div><div class="box">' . ($obs_pdf !== '' ? nl2br(h($obs_pdf)) : '—') . '</div></div>';
    $html_pdf .= '<div class="section"><div class="label">Seguimiento / acciones</div><div class="box">' . ($pasos_pdf !== '' ? nl2br(h($pasos_pdf)) : '—') . '</div></div>';

    $html_pdf .= '<div class="firmas"><div class="firma">Firma del docente</div><div class="firma">Firma del padre o madre de familia</div><div class="clear"></div></div>';
    $html_pdf .= '</body></html>';

    try {
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html_pdf, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();
        $dompdf->stream('registro.pdf', ['Attachment' => false]);
    } catch (Throwable $e) {
        $pdf_emit_html('PDF registro', '<p>No se pudo generar el PDF. Intente de nuevo o revise que la extensión mbstring esté habilitada en PHP.</p>', $self_pdf, $back_q);
        exit;
    }
    exit;
}

if ($page === 'print_expediente_pdf') {
    require_login();
    $self_pdf = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $back_q = array_filter([
        'page' => 'expediente',
        'student' => ($t = trim((string)($_GET['student'] ?? ''))) !== '' ? $t : null,
        'grado' => $_GET['grado'] ?? null,
        'grupo' => $_GET['grupo'] ?? null,
        'materia' => $_GET['materia'] ?? null,
        'module' => isset($_GET['module']) ? trim((string)$_GET['module']) : null,
        'trimestre' => isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : null,
        'periodo_id' => isset($_GET['periodo_id']) && (int)$_GET['periodo_id'] > 0 ? (int)$_GET['periodo_id'] : null,
    ], static function ($v) {
        return $v !== null && $v !== '';
    });
    $pdf_emit_html = static function (string $title, string $body_html, string $self, array $back_q): void {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . h($title) . ' — SIGAE</title>';
        echo '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#f8fafc;color:#0f172a;margin:0;padding:28px;max-width:560px}h1{font-size:1.25rem;margin:0 0 12px;color:#0b2c5f}p{font-size:14px;line-height:1.5;color:#475569;margin:0 0 10px}.box{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-top:16px}a{display:inline-block;margin-top:14px;padding:10px 16px;border-radius:10px;background:#0b2c5f;color:#fff;font-weight:600;text-decoration:none;font-size:14px}</style></head><body>';
        echo '<h1>' . h($title) . '</h1>';
        echo $body_html;
        echo '<div class="box"><p>Volver al expediente del alumno.</p><a href="' . h($self) . '?' . h(http_build_query($back_q)) . '">← Expediente</a></div></body></html>';
    };

    $stu_pdf = trim((string)($_GET['student'] ?? ''));
    if ($stu_pdf === '' || !ctype_digit($stu_pdf) || (int)$stu_pdf <= 0) {
        $pdf_emit_html('PDF expediente', '<p>Falta un <strong>student</strong> válido (id numérico del alumno).</p>', $self_pdf, $back_q);
        exit;
    }
    $aid_pdf = (int)$stu_pdf;
    $esc_pdf = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc_pdf === '') {
        $pdf_emit_html('PDF expediente', '<p>Seleccione una escuela activa.</p>', $self_pdf, $back_q);
        exit;
    }
    $pdo_pdf = sigae_pdo();
    if (!$pdo_pdf || !expediente_alumno_id_valid_for_escuela($pdo_pdf, $aid_pdf, $esc_pdf)) {
        $pdf_emit_html('PDF expediente', '<p>No se pudo validar el alumno para su escuela activa.</p>', $self_pdf, $back_q);
        exit;
    }

    $tri_pdf = isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : 1;
    if ($tri_pdf < 1 || $tri_pdf > 3) {
        $tri_pdf = 1;
    }
    $gd_pdf = (string)($_GET['grado'] ?? '1');
    $gp_pdf = (string)($_GET['grupo'] ?? 'A');
    $mat_pdf = (string)($_GET['materia'] ?? 'Historia');
    $ctx_pdf = sigae_resolve_periodo_escolar($pdo_pdf, $esc_pdf, 0, $tri_pdf);
    if (!is_array($ctx_pdf)) {
        $ctx_pdf = ['trimestre' => $tri_pdf, 'nombre' => 'Trimestre ' . $tri_pdf, 'f_ini' => '', 'f_fin' => ''];
    }
    $f_ini_pdf = (string)($ctx_pdf['f_ini'] ?? '');
    $f_fin_pdf = (string)($ctx_pdf['f_fin'] ?? '');
    $trim_label_pdf = (string)($ctx_pdf['nombre'] ?? ('Trimestre ' . $tri_pdf));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini_pdf) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin_pdf)) {
        $defR = eval_trimestre_rango_fechas($tri_pdf >= 1 && $tri_pdf <= 3 ? $tri_pdf : 1);
        $f_ini_pdf = $defR[0];
        $f_fin_pdf = $defR[1];
    }

    $nombre_alum_pdf = '';
    try {
        $cols_na = admin_db_cols('alumnos');
        $colId_na = admin_pick_col($cols_na, ['id', 'alumno_id']);
        $colNombre_na = admin_pick_col($cols_na, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
        $colEscCode_na = admin_pick_col($cols_na, ['escuela_code', 'codigo_escuela', 'codigo', 'clave', 'code']);
        $colEscId_na = admin_pick_col($cols_na, ['escuela_id']);
        if ($colId_na && $colNombre_na && ($colEscCode_na || $colEscId_na)) {
            $w_na = ["`{$colId_na}` = :id"];
            $p_na = [':id' => $aid_pdf];
            if ($colEscCode_na) {
                $w_na[] = "`{$colEscCode_na}` = :esc";
                $p_na[':esc'] = $esc_pdf;
            } else {
                $eid_na = admin_resolve_escuela_id_by_code($esc_pdf);
                if ($eid_na === null) {
                    $w_na = [];
                } else {
                    $w_na[] = "`{$colEscId_na}` = :eid";
                    $p_na[':eid'] = $eid_na;
                }
            }
            if ($w_na) {
                $st_na = $pdo_pdf->prepare(
                    "SELECT `{$colNombre_na}` AS nombre_al FROM `alumnos` WHERE " . implode(' AND ', $w_na) . ' LIMIT 1'
                );
                $st_na->execute($p_na);
                $r_na = $st_na->fetch(PDO::FETCH_ASSOC);
                if (is_array($r_na)) {
                    $nombre_alum_pdf = trim((string)($r_na['nombre_al'] ?? ''));
                }
            }
        }
    } catch (Throwable $e) {
        $nombre_alum_pdf = '';
    }
    if ($nombre_alum_pdf === '') {
        $nombre_alum_pdf = 'Alumno_' . $aid_pdf;
    }

    $gid_pdf = asistencias_resolve_grupo_id($esc_pdf, $gd_pdf, $gp_pdf);
    $exp_prom_pdf = null;
    $exp_dias_pdf = 0;
    $exp_asist_n_pdf = 0;
    $exp_pct_pdf = null;
    if ($gid_pdf !== null && $gid_pdf > 0) {
        $exp_prom_pdf = expediente_promedio_calificaciones_trimestre($pdo_pdf, $gid_pdf, $mat_pdf, $tri_pdf, $aid_pdf);
        $exp_dias_pdf = expediente_count_dias_asistencia_capturados($pdo_pdf, $esc_pdf, $gid_pdf, $mat_pdf, $f_ini_pdf, $f_fin_pdf);
        $exp_asist_n_pdf = expediente_count_asistencias_trimestre($pdo_pdf, $esc_pdf, $gid_pdf, $mat_pdf, $aid_pdf, $f_ini_pdf, $f_fin_pdf);
        if ($exp_dias_pdf > 0) {
            $exp_pct_pdf = round(($exp_asist_n_pdf / $exp_dias_pdf) * 100, 1);
        }
    }
    $asist_filas = ($gid_pdf !== null && $gid_pdf > 0)
        ? expediente_asistencias_filas_periodo($pdo_pdf, $esc_pdf, $gid_pdf, $mat_pdf, $aid_pdf, $f_ini_pdf, $f_fin_pdf)
        : [];
    expediente_ensure_schema($pdo_pdf);
    $pad_pdf = expediente_fetch_padecimientos($pdo_pdf, $aid_pdf, $esc_pdf);
    $des_pdf = expediente_fetch_desarrollo_alumno($pdo_pdf, $aid_pdf, $esc_pdf);
    $bap_pdf = bap_fetch_by_alumno($pdo_pdf, $aid_pdf, $esc_pdf);
    $rz_res = seguimiento_rezago_resumen_expediente($pdo_pdf, $esc_pdf, $aid_pdf, $tri_pdf, $f_ini_pdf, $f_fin_pdf);
    $sem_pdf = admin_stats_rezago_semaforo($rz_res);
    $sem_hex = $sem_pdf === 'rojo' ? '#b91c1c' : ($sem_pdf === 'amarillo' ? '#ca8a04' : '#15803d');
    $sem_txt = $sem_pdf === 'rojo' ? 'Rojo — riesgo elevado (seguimiento de rezago)' : ($sem_pdf === 'amarillo' ? 'Amarillo — atención (seguimiento de rezago)' : 'Verde — sin umbral crítico de rezago');

    $rz_filas = seguimiento_rezago_fetch_en_periodo($pdo_pdf, $esc_pdf, $aid_pdf, $f_ini_pdf, $f_fin_pdf, 60);

    $push_hist_pdf = static function (array $r, string $tipo): array {
        $fr = (string)($r['fecha_registro'] ?? '');
        $obs = (string)($r['observaciones'] ?? '');
        $obsLine = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n", "\t"], ' ', $obs)));
        $lim = 220;
        if (function_exists('mb_strlen') && $obsLine !== '') {
            $snip = mb_strlen($obsLine) > $lim ? mb_substr($obsLine, 0, $lim) . '…' : $obsLine;
        } else {
            $snip = strlen($obsLine) > $lim ? substr($obsLine, 0, $lim) . '…' : $obsLine;
        }
        return [
            'fecha' => $fr !== '' ? date('d/m/Y H:i', strtotime($fr)) : '',
            'categoria' => (string)($r['categoria'] ?? ''),
            'tipo' => (string)($r['tipo'] ?? ''),
            'snippet' => $snip,
        ];
    };
    $exp_bit_pdf = [];
    $exp_rep_pdf = [];
    $hist_aid_pdf = $aid_pdf;
    try {
        $rows_b_pdf = db_fetch_history('bitacora', (string)$aid_pdf, null, $hist_aid_pdf);
        if (is_array($rows_b_pdf)) {
            foreach ($rows_b_pdf as $r) {
                if (!expediente_registro_en_trimestre((string)($r['fecha_registro'] ?? ''), $f_ini_pdf, $f_fin_pdf)) {
                    continue;
                }
                $exp_bit_pdf[] = $push_hist_pdf($r, 'bit');
            }
        }
    } catch (Throwable $e) {
    }
    try {
        $rows_r_pdf = db_fetch_history('reporte', (string)$aid_pdf, null, $hist_aid_pdf);
        if (is_array($rows_r_pdf)) {
            foreach ($rows_r_pdf as $r) {
                if (!expediente_registro_en_trimestre((string)($r['fecha_registro'] ?? ''), $f_ini_pdf, $f_fin_pdf)) {
                    continue;
                }
                $exp_rep_pdf[] = $push_hist_pdf($r, 'rep');
            }
        }
    } catch (Throwable $e) {
    }

    $exp_formatos_pdf_rows = sigae_formatos_log_fetch_for_alumno($pdo_pdf, $aid_pdf, $esc_pdf, 100);

    $autoload_pdf = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload_pdf)) {
        $pdf_emit_html(
            'PDF no disponible',
            '<p><strong>Dompdf no instalado.</strong> Ejecute <code>composer install</code> en la carpeta del proyecto.</p>',
            $self_pdf,
            $back_q
        );
        exit;
    }
    require_once $autoload_pdf;
    if (!class_exists(\Dompdf\Dompdf::class)) {
        $pdf_emit_html('PDF no disponible', '<p>No se cargó Dompdf correctamente.</p>', $self_pdf, $back_q);
        exit;
    }

    $sigae_data_uri = sigae_official_logo_pdf_data_uri();
    $ident_exp = sigae_escuela_identidad_por_code($esc_pdf, $pdo_pdf);
    $esc_logo_rel = (string)($ident_exp['logo_src'] ?? '');
    if ($esc_logo_rel === '') {
        $esc_logo_rel = expediente_escuela_logo_src($esc_pdf);
    }
    $esc_data_uri = '';
    if ($esc_logo_rel !== '' && !preg_match('#^https?://#i', $esc_logo_rel)) {
        $abs_esc = expediente_abs_path_from_web_rel($esc_logo_rel);
        if ($abs_esc !== '') {
            $ext = strtolower(pathinfo($abs_esc, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'gif') ? 'image/gif' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg'));
            $esc_data_uri = expediente_file_to_data_uri($abs_esc, $mime);
        }
    }

    $escuela_nombre_pdf = (string)($ident_exp['nombre_completo'] ?? '');
    $cct_plantel_exp = (string)($ident_exp['cct'] ?? '');
    $docente_pdf = (string)($_SESSION['docente_nombre'] ?? '');
    $chart_html = ($gid_pdf !== null && $gid_pdf > 0)
        ? expediente_pdf_build_performance_svg($pdo_pdf, $gid_pdf, $mat_pdf, $tri_pdf, $aid_pdf)
        : '<p style="font-size:9pt;color:#555;">Grupo no resuelto; sin gráfico de actividades.</p>';

    $html_pdf = '<!DOCTYPE html><html lang="es"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>';
    $html_pdf .= '<style>
body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#111;margin:10mm 12mm;}
.semaforo-franja{height:10pt;width:100%;margin:0 0 10pt 0;border-radius:2pt;}
.hdr-table{width:100%;border-collapse:collapse;margin-bottom:10pt;}
.hdr-table td{vertical-align:middle;padding:4pt;}
h1{font-size:14pt;color:#0b2c5f;margin:0 0 4pt;}
.sub{font-size:9pt;color:#333;line-height:1.35;}
.section{margin-top:11pt;page-break-inside:avoid;}
h2{font-size:11pt;color:#0b2c5f;margin:0 0 6pt;border-bottom:1pt solid #cbd5e1;padding-bottom:3pt;}
table.data{width:100%;border-collapse:collapse;font-size:8.5pt;}
table.data th,table.data td{border:1pt solid #94a3b8;padding:4pt;text-align:left;vertical-align:top;}
table.data th{background:#e2e8f0;font-weight:bold;}
.muted{color:#555;font-size:9pt;}
.box{border:1pt solid #94a3b8;padding:6pt;white-space:pre-wrap;font-size:9pt;}
.firmas{margin-top:22pt;width:100%;}
.firma{float:left;width:46%;text-align:center;border-top:1pt solid #000;padding-top:6pt;font-size:9pt;margin-right:3%;}
.clear{clear:both;}
</style></head><body>';

    $html_pdf .= '<div class="semaforo-franja" style="background:' . $sem_hex . ';" title="' . h($sem_txt) . '"></div>';
    $html_pdf .= '<table class="hdr-table"><tr>';
    $html_pdf .= '<td style="width:22%;">';
    if ($sigae_data_uri !== '') {
        $html_pdf .= '<img src="' . $sigae_data_uri . '" style="width:80px;max-width:100%;height:auto;" alt="Logo Gestión Escolar"/>';
    }
    $html_pdf .= '</td><td style="width:22%;">';
    if ($esc_data_uri !== '') {
        $html_pdf .= '<img src="' . $esc_data_uri . '" style="max-height:46pt;max-width:100%;" alt="Escuela"/>';
    }
    $html_pdf .= '</td><td style="width:56%;text-align:right;">';
    $html_pdf .= '<h1>' . h('Expediente escolar') . '</h1>';
    $sub_esc = $escuela_nombre_pdf;
    if ($cct_plantel_exp !== '') {
        $sub_esc .= ' · CCT ' . $cct_plantel_exp;
    }
    $html_pdf .= '<div class="sub">' . h($sub_esc) . '<br/>' . h($trim_label_pdf) . ' (SIGAE T' . (int)$tri_pdf . ') · ' . h(date('d/m/Y')) . '</div>';
    $html_pdf .= '</td></tr></table>';

    $html_pdf .= '<div class="sub"><strong>Alumno:</strong> ' . h($nombre_alum_pdf) . '<br/>';
    $html_pdf .= '<strong>Grupo:</strong> ' . h($gd_pdf . '° ' . $gp_pdf) . ' · <strong>Materia:</strong> ' . h($mat_pdf) . '<br/>';
    $html_pdf .= '<strong>Docente:</strong> ' . h($docente_pdf !== '' ? $docente_pdf : '—') . '<br/>';
    $html_pdf .= '<strong>Semáforo (rezago):</strong> ' . h($sem_txt) . '</div>';

    $html_pdf .= '<div class="section"><h2>Desarrollo del alumno (resumen cualitativo)</h2>';
    $html_pdf .= '<div class="box">' . ($des_pdf !== '' ? nl2br(h($des_pdf)) : '—') . '</div></div>';

    $html_pdf .= '<div class="section"><h2>Desempeño académico</h2>';
    $html_pdf .= '<p class="muted"><strong>Promedio de actividades (NEM):</strong> ' . ($exp_prom_pdf !== null ? h((string)$exp_prom_pdf) : '—') . '</p>';
    $html_pdf .= $chart_html . '</div>';

    $html_pdf .= '<div class="section"><h2>Asistencias (periodo)</h2>';
    if ($exp_pct_pdf !== null) {
        $html_pdf .= '<p class="muted">' . h((string)$exp_asist_n_pdf . ' asistencias / ' . (string)$exp_dias_pdf . ' días con lista capturada → ' . (string)$exp_pct_pdf . '%') . '</p>';
    } else {
        $html_pdf .= '<p class="muted">Sin porcentaje (sin datos o grupo no resuelto).</p>';
    }
    if ($asist_filas) {
        $html_pdf .= '<table class="data"><thead><tr><th>Fecha</th><th>Estado</th></tr></thead><tbody>';
        foreach ($asist_filas as $af) {
            $html_pdf .= '<tr><td>' . h($af['fecha']) . '</td><td>' . h($af['estado']) . '</td></tr>';
        }
        $html_pdf .= '</tbody></table>';
    } else {
        $html_pdf .= '<p class="muted">No hay filas de asistencia en el periodo.</p>';
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Barreras al aprendizaje y la participación (BAP)</h2>';
    if (!$bap_pdf) {
        $html_pdf .= '<p class="muted">Sin registros BAP.</p>';
    } else {
        foreach ($bap_pdf as $br) {
            $bf = strtotime((string)($br['fecha'] ?? ''));
            $fts = $bf ? date('d/m/Y H:i', $bf) : (string)($br['fecha'] ?? '');
            $html_pdf .= '<div style="margin-bottom:8pt;padding:6pt;border-left:3pt solid #0b2c5f;">';
            $html_pdf .= '<strong>' . h((string)($br['barrera'] ?? '')) . '</strong> <span class="muted">(' . h($fts) . ')</span><br/>';
            $html_pdf .= '<span class="muted">Categoría:</span> ' . h((string)($br['categoria'] ?? '')) . '<br/>';
            $aj = trim((string)($br['ajuste'] ?? ''));
            if ($aj !== '') {
                $html_pdf .= nl2br(h($aj));
            }
            $html_pdf .= '</div>';
        }
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Seguimiento de rezago (periodo)</h2>';
    $html_pdf .= '<p class="muted">Sesiones registradas en periodo: ' . h((string)(int)($rz_res['total_sesiones'] ?? 0)) . ' · ';
    $html_pdf .= 'Cumplimiento (ítems): ' . ($rz_res['cumplimiento_pct'] !== null ? h((string)$rz_res['cumplimiento_pct']) . '%' : '—') . '</p>';
    if ($rz_filas) {
        $html_pdf .= '<table class="data"><thead><tr><th>Fecha</th><th>Trabajo</th><th>Material</th><th>Tarea</th><th>Observaciones</th></tr></thead><tbody>';
        foreach ($rz_filas as $hr) {
            $html_pdf .= '<tr><td>' . h((string)($hr['fecha'] ?? '')) . '</td>';
            $html_pdf .= '<td>' . h(seguimiento_rezago_etiqueta_visual((string)($hr['trabajo'] ?? ''))) . '</td>';
            $html_pdf .= '<td>' . h(seguimiento_rezago_etiqueta_visual((string)($hr['material'] ?? ''))) . '</td>';
            $html_pdf .= '<td>' . h(seguimiento_rezago_etiqueta_visual((string)($hr['tarea'] ?? ''))) . '</td>';
            $obs_cell = trim((string)($hr['observaciones'] ?? ''));
            if (function_exists('mb_substr')) {
                $obs_cell = mb_strlen($obs_cell) > 200 ? mb_substr($obs_cell, 0, 197) . '…' : $obs_cell;
            } elseif (strlen($obs_cell) > 200) {
                $obs_cell = substr($obs_cell, 0, 197) . '…';
            }
            $html_pdf .= '<td>' . h($obs_cell) . '</td></tr>';
        }
        $html_pdf .= '</tbody></table>';
    } else {
        $html_pdf .= '<p class="muted">Sin registros de seguimiento en el periodo.</p>';
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Bitácora (periodo)</h2>';
    if (!$exp_bit_pdf) {
        $html_pdf .= '<p class="muted">Sin registros.</p>';
    } else {
        foreach ($exp_bit_pdf as $it) {
            $html_pdf .= '<div style="margin-bottom:6pt;font-size:9pt;"><strong>' . h($it['fecha']) . '</strong> — ' . h($it['tipo']) . ' / ' . h($it['categoria']) . '<br/>' . h($it['snippet']) . '</div>';
        }
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Formatos de gestión administrativa (emitidos)</h2>';
    if (!$exp_formatos_pdf_rows) {
        $html_pdf .= '<p class="muted">Sin formatos registrados en el historial.</p>';
    } else {
        $html_pdf .= '<table class="data"><thead><tr><th>Fecha</th><th>Documento</th><th>Folio</th></tr></thead><tbody>';
        foreach ($exp_formatos_pdf_rows as $frow) {
            $fts = strtotime((string)($frow['fecha'] ?? ''));
            $fstr = $fts ? date('d/m/Y H:i', $fts) : (string)($frow['fecha'] ?? '');
            $tipo_f = (string)($frow['tipo_formato'] ?? '');
            $html_pdf .= '<tr><td>' . h($fstr) . '</td><td>' . h(sigae_formatos_tipo_label($tipo_f)) . '</td><td>' . h((string)($frow['folio'] ?? '')) . '</td></tr>';
        }
        $html_pdf .= '</tbody></table>';
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Reportes académicos (periodo)</h2>';
    if (!$exp_rep_pdf) {
        $html_pdf .= '<p class="muted">Sin registros.</p>';
    } else {
        foreach ($exp_rep_pdf as $it) {
            $html_pdf .= '<div style="margin-bottom:6pt;font-size:9pt;"><strong>' . h($it['fecha']) . '</strong> — ' . h($it['tipo']) . ' / ' . h($it['categoria']) . '<br/>' . h($it['snippet']) . '</div>';
        }
    }
    $html_pdf .= '</div>';

    $html_pdf .= '<div class="section"><h2>Padecimientos e información médica</h2><div class="box">' . ($pad_pdf !== '' ? nl2br(h($pad_pdf)) : '—') . '</div></div>';

    $html_pdf .= '<div class="firmas"><div class="firma">' . h('Firma del docente') . '</div><div class="firma">' . h('Firma del padre, madre o tutor') . '</div><div class="clear"></div></div>';
    $html_pdf .= '</body></html>';

    $fname_pdf = 'Expediente_' . expediente_pdf_sanitize_filename_piece($nombre_alum_pdf) . '_T' . (int)$tri_pdf . '.pdf';

    try {
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html_pdf, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();
        $dompdf->stream($fname_pdf, ['Attachment' => true]);
    } catch (Throwable $e) {
        $pdf_emit_html('PDF expediente', '<p>No se pudo generar el PDF del expediente.</p>', $self_pdf, $back_q);
        exit;
    }
    exit;
}

if ($page === 'print_formato_pdf') {
    require_login();
    $self_pdf = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $back_q = ['page' => 'admin', 'admin_view' => 'formatos'];
    $pdf_emit_html = static function (string $title, string $body_html, string $self, array $back_q): void {
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . h($title) . ' — SIGAE</title>';
        echo '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#f8fafc;color:#0f172a;margin:0;padding:28px;max-width:560px}h1{font-size:1.25rem;margin:0 0 12px;color:#0b2c5f}p{font-size:14px;line-height:1.5;color:#475569;margin:0 0 10px}.box{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin-top:16px}a{display:inline-block;margin-top:14px;padding:10px 16px;border-radius:10px;background:#0b2c5f;color:#fff;font-weight:600;text-decoration:none;font-size:14px}</style></head><body>';
        echo '<h1>' . h($title) . '</h1>';
        echo $body_html;
        echo '<div class="box"><p>Volver a Formatos de gestión.</p><a href="' . h($self) . '?' . h(http_build_query($back_q)) . '">← Formatos</a></div></body></html>';
    };

    $fmt_raw = strtolower((string)($_GET['formato'] ?? ''));
    $fmt_allowed = ['acta', 'citatorio', 'canalizacion', 'incidente', 'rezago'];
    if (!in_array($fmt_raw, $fmt_allowed, true)) {
        $pdf_emit_html('Formato PDF', '<p>Parámetro <strong>formato</strong> no válido.</p>', $self_pdf, $back_q);
        exit;
    }
    $fmt = $fmt_raw;

    $aid = isset($_GET['alumno_id']) ? (int)$_GET['alumno_id'] : (isset($_GET['student']) ? (int)$_GET['student'] : 0);
    if ($aid <= 0) {
        $pdf_emit_html('Formato PDF', '<p>Indique un <strong>alumno_id</strong> válido.</p>', $self_pdf, $back_q);
        exit;
    }

    $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc === '') {
        $pdf_emit_html('Formato PDF', '<p>Seleccione una escuela activa.</p>', $self_pdf, $back_q);
        exit;
    }

    $pdo = sigae_pdo();
    $rowA = ($pdo && $esc !== '') ? sigae_formatos_fetch_alumno_basico($pdo, $aid, $esc) : null;
    if (!$rowA) {
        $pdf_emit_html('Formato PDF', '<p>No se encontró el alumno o no pertenece a la escuela activa.</p>', $self_pdf, $back_q);
        exit;
    }

    $autoload_pdf = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload_pdf)) {
        $pdf_emit_html('PDF no disponible', '<p><strong>Dompdf no instalado.</strong> Ejecute <code>composer install</code> en la carpeta del proyecto.</p>', $self_pdf, $back_q);
        exit;
    }
    require_once $autoload_pdf;
    if (!class_exists(\Dompdf\Dompdf::class)) {
        $pdf_emit_html('PDF no disponible', '<p>No se cargó Dompdf correctamente.</p>', $self_pdf, $back_q);
        exit;
    }

    $ident_fmt = sigae_escuela_identidad_por_code($esc, $pdo);
    $nombre_esc = (string)($ident_fmt['nombre_completo'] ?? '');
    $cct_plantel_fmt = (string)($ident_fmt['cct'] ?? '');
    $ciclo = ($pdo) ? sigae_formatos_ciclo_escolar_label($pdo, $esc) : 'Ciclo escolar';
    $fecha_str = date('d/m/Y');
    $hora_str = date('H:i');

    $sigae_data_uri = sigae_official_logo_pdf_data_uri();
    $esc_logo_rel = (string)($ident_fmt['logo_src'] ?? '');
    if ($esc_logo_rel === '') {
        $esc_logo_rel = expediente_escuela_logo_src($esc);
    }
    $esc_data_uri = '';
    if ($esc_logo_rel !== '' && !preg_match('#^https?://#i', $esc_logo_rel)) {
        $abs_esc = expediente_abs_path_from_web_rel($esc_logo_rel);
        if ($abs_esc !== '') {
            $ext = strtolower(pathinfo($abs_esc, PATHINFO_EXTENSION));
            $mime = ($ext === 'png') ? 'image/png' : (($ext === 'gif') ? 'image/gif' : (($ext === 'webp') ? 'image/webp' : 'image/jpeg'));
            $esc_data_uri = expediente_file_to_data_uri($abs_esc, $mime);
        }
    }

    $semaforo_txt = '—';
    if ($fmt === 'rezago' && $pdo) {
        $tri_fmt = 1;
        $ctx_p = sigae_resolve_periodo_escolar($pdo, $esc, 0, $tri_fmt);
        $f_ini = (string)($ctx_p['f_ini'] ?? '');
        $f_fin = (string)($ctx_p['f_fin'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin)) {
            $defR = eval_trimestre_rango_fechas($tri_fmt >= 1 && $tri_fmt <= 3 ? $tri_fmt : 1);
            $f_ini = $defR[0];
            $f_fin = $defR[1];
        }
        $te = (int)($ctx_p['trimestre'] ?? $tri_fmt);
        if ($te < 1 || $te > 3) {
            $te = $tri_fmt;
        }
        $rz_res = seguimiento_rezago_resumen_expediente($pdo, $esc, $aid, $te, $f_ini, $f_fin);
        $sk = admin_stats_rezago_semaforo($rz_res);
        $semaforo_txt = $sk === 'rojo' ? 'Rojo — riesgo elevado' : ($sk === 'amarillo' ? 'Amarillo — atención' : 'Verde — sin umbral crítico');
    }

    $ctx_pdf = [
        'nombre_escuela' => $nombre_esc,
        'cct_plantel' => $cct_plantel_fmt,
        'ciclo' => $ciclo,
        'fecha' => $fecha_str,
        'hora' => $hora_str,
        'ciudad' => '________________________',
        'alumno_nombre' => $rowA['nombre'],
        'alumno_grado' => $rowA['grado'],
        'alumno_grupo' => $rowA['grupo'],
        'alumno_cct' => $rowA['cct'],
        'sigae_logo_data_uri' => $sigae_data_uri,
        'escuela_logo_data_uri' => $esc_data_uri,
        'semaforo_txt' => $semaforo_txt,
    ];

    $html_pdf = sigae_formatos_build_pdf_html($fmt, $ctx_pdf);
    $titles = [
        'acta' => 'Acta_acuerdos',
        'citatorio' => 'Citatorio',
        'canalizacion' => 'Canalizacion_especialista',
        'incidente' => 'Incidente_grave',
        'rezago' => 'Notificacion_rezago',
    ];
    $fname_pdf = ($titles[$fmt] ?? 'Formato') . '_' . expediente_pdf_sanitize_filename_piece($rowA['nombre']) . '.pdf';

    try {
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html_pdf, 'UTF-8');
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->render();
        $dompdf->stream($fname_pdf, ['Attachment' => false]);
    } catch (Throwable $e) {
        $pdf_emit_html('Formato PDF', '<p>No se pudo generar el PDF.</p>', $self_pdf, $back_q);
        exit;
    }
    exit;
}

if ($page === 'bitacora_print') {
    require_login();
    // IMPRIME BITÁCORA POR case_id (opcional): si viene, muestra solo ese registro.
    $bp_case_id = isset($_GET['case_id']) ? (int)$_GET['case_id'] : null;
    $self = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));

    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Bitácora y reportes — Vista imprimible</title>';
    echo '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#fff;color:#111;margin:24px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:8px;font-size:13px;text-align:left;vertical-align:top}th{background:#f8fafc}.subheader{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 16px}.subheader h3{margin:0;font-size:24px}.subheader p{margin:4px 0 0;color:#475569}.actions{display:flex;gap:8px;flex-wrap:wrap}.btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border:none;border-radius:10px;background:#0b2c5f;color:#fff;font-weight:700;cursor:pointer;text-decoration:none}.btn.secondary{background:#e7eef7;color:#0b2c5f}.btn.gold{background:#a47148;color:#fff}.card{padding:0}.no-print{display:block}@media print{.no-print{display:none!important}body{margin:0}}</style></head><body>';

    $escuela_activa = (string)($_SESSION['escuela_seleccionada'] ?? '');
    $bp_docente = (string)($_SESSION['docente_nombre'] ?? '');

    if (!$bp_case_id) {
        echo '<div class="subheader no-print"><div><h3>Vista imprimible de bitácora</h3><p>Falta el parámetro <strong>case_id</strong>.</p></div><div class="actions"><a class="btn secondary" href="' . h($self) . '?page=menu">Volver</a></div></div>';
        echo '<div class="card"><p>Caso no encontrado.</p></div></body></html>';
        exit;
    }

    $row = null;
    try {
        $row = db_fetch_bitacora_case($bp_case_id);
    } catch (Throwable $e) {
        $row = null;
    }

    if (!$row) {
        echo '<div class="subheader no-print"><div><h3>Vista imprimible de bitácora</h3><p>No se encontró el caso solicitado.</p></div><div class="actions"><a class="btn secondary" href="' . h($self) . '?page=menu">Volver</a></div></div>';
        echo '<div class="card"><p>Caso no encontrado.</p></div></body></html>';
        exit;
    }

    $sid = (string)($row['codigo_alumno_app'] ?? '');
    $stu = null;
    foreach ($students_by_group as $gk => $arr) {
        foreach ($arr as $s) {
            if (($s['id'] ?? '') === $sid) { $stu = $s; break 2; }
        }
    }

    $alumno_nombre = $stu['nombre'] ?? ('Alumno ' . $sid);
    $grado = (string)($row['grado'] ?? ($stu['grado'] ?? ''));
    $grupo = (string)($row['grupo'] ?? ($stu['grupo'] ?? ''));
    $materia = (string)($row['materia'] ?? ($stu['materia'] ?? ''));
    $fecha = isset($row['fecha_registro']) ? date('d/m/Y H:i:s', strtotime((string)$row['fecha_registro'])) : '';
    $folio = (string)($row['folio'] ?? '');
    $estado_registro = (string)($row['estado_registro'] ?? 'activo');
    $anulado_motivo = (string)($row['anulado_motivo'] ?? '');
    $tipo = (string)($row['tipo'] ?? '');
    $categoria = (string)($row['categoria'] ?? '');
    $gravedad = (string)($row['gravedad'] ?? '');
    $obs = (string)($row['observaciones'] ?? '');
    $pasos = (string)($row['pasos'] ?? '');
    $estatus = (string)($row['estatus'] ?? '');

    $backHref = h($self) . '?' . h(http_build_query(['page' => 'form', 'module' => 'bitacora', 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia, 'student' => $sid]));

    echo '<div class="subheader no-print"><div><h3>Vista imprimible de bitácora</h3><p>Use imprimir del navegador y guarde como PDF.</p></div><div class="actions"><a class="btn secondary" href="' . $backHref . '">Volver</a><button class="btn gold" type="button" onclick="window.print()">Imprimir / Guardar PDF</button></div></div>';

    echo '<div class="card"><h2 style="margin-top:0">Bitácora y reportes — Caso</h2>';
    echo '<p><strong>Alumno:</strong> ' . h($alumno_nombre) . '</p>';
    if ($escuela_activa !== '') {
        echo '<p><strong>Escuela activa:</strong> ' . h($escuela_activa) . '</p>';
    }
    echo '<p><strong>Grado:</strong> ' . h($grado) . '° &nbsp; <strong>Grupo:</strong> ' . h($grupo) . ' &nbsp; <strong>Materia:</strong> ' . h($materia) . '</p>';
    echo '<p><strong>Docente:</strong> ' . h($bp_docente) . '</p>';
    echo '<div style="border:1px solid #cbd5e1;border-radius:10px;padding:14px;margin:16px 0">';
    if ($folio !== '') {
        echo '<p><strong>Folio:</strong> ' . h($folio) . '</p>';
    }
    echo '<p><strong>Estado del registro:</strong> ' . h($estado_registro) . '</p>';
    echo '<p><strong>Fecha:</strong> ' . h($fecha) . '</p>';
    echo '<p><strong>Tipo de incidencia:</strong> ' . h($tipo) . '</p>';
    echo '<p><strong>Categoría:</strong> ' . h($categoria) . '</p>';
    echo '<p><strong>Gravedad:</strong> ' . h($gravedad) . '</p>';
    echo '<p><strong>Estatus:</strong> ' . h($estatus) . '</p>';
    if ($estado_registro === 'anulado' && $anulado_motivo !== '') {
        echo '<p><strong>Motivo de anulación:</strong> ' . h($anulado_motivo) . '</p>';
    }
    echo '<div style="margin-top:14px"><strong>Observaciones:</strong><div style="border:1px solid #cbd5e1;border-radius:8px;min-height:120px;padding:10px;margin-top:6px;white-space:pre-wrap;word-break:break-word">' . nl2br(h($obs)) . '</div></div>';
    echo '<div style="margin-top:14px"><strong>Pasos a seguir:</strong><div style="border:1px solid #cbd5e1;border-radius:8px;min-height:90px;padding:10px;margin-top:6px;white-space:pre-wrap;word-break:break-word">' . nl2br(h($pasos)) . '</div></div>';
    echo '</div>';
    echo '<div style="margin-top:50px;display:flex;justify-content:space-between;gap:20px"><div style="width:45%;border-top:1px solid #111;padding-top:8px;text-align:center">Firma del docente</div><div style="width:45%;border-top:1px solid #111;padding-top:8px;text-align:center">Firma del directivo</div></div>';
    echo '</div></body></html>';
    exit;
}

$categorias = [
    'No trabaja en clase',
    'No entrega actividades',
    'Se distrae constantemente',
    'Interrumpe la clase',
    'Falta de respeto a compañeros',
    'Falta de respeto al docente',
    'Uso inadecuado del celular',
    'No trae material',
    'Inasistencia recurrente',
    'Retardo frecuente',
    'Bajo interés académico',
    'Incumplimiento de indicaciones',
    'Conducta agresiva verbal',
    'Conducta agresiva física',
    'Otro'
];

$pasos_seguir = [
    'Continuar observación en próximas sesiones',
    'Dialogar con el alumno',
    'Reubicar de lugar',
    'Informar a madre, padre o tutor',
    'Solicitar firma de enterado',
    'Establecer compromiso de mejora',
    'Canalizar a orientación',
    'Canalizar a trabajo social',
    'Dar seguimiento académico',
    'Dar seguimiento conductual',
    'Otro'
];

$sigae_brand_icon = sigae_official_logo_web_src();
$sigae_doc_title = 'SIGAE — Sistema de gestión escolar';
if (!empty($_SESSION['logged_in']) && ($page ?? '') === 'calif_prueba') {
    $sigae_doc_title = 'Hoja de Actividades — SIGAE';
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($sigae_doc_title) ?></title>
<meta name="description" content="SIGAE: sistema de gestión escolar.">
<meta name="theme-color" content="#0b2c5f">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="SIGAE">
<meta name="mobile-web-app-capable" content="yes">
<link rel="icon" type="image/jpeg" href="<?= h($sigae_brand_icon) ?>">
<link rel="manifest" href="site.webmanifest">
<link rel="stylesheet" href="_main_extract.css">
<?php if (($page ?? '') === 'admin'): ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
<?php endif; ?>
<style id="sigae-expediente-print-css">
.expediente-print-only { display: none; }
@media print {
  #expediente-root .expediente-no-print,
  #expediente-root .expediente-bap-admin { display: none !important; }
  #expediente-root .expediente-print-only { display: block !important; }
  #expediente-root .expediente-print-header,
  #expediente-root .expediente-stats-print { display: block !important; }
  body.expediente-print-mode .topbar,
  body.expediente-print-mode .page-wrap > .topbar { display: none !important; }
}
</style>
</head>
<body>
<?php if ($page === 'login'): ?>
<div class="shell">
  <div class="card">
    <div class="hero">
      <div class="badge">Acceso docente</div>
      <img src="<?= h($sigae_brand_icon) ?>" alt="Logo Gestión Escolar" style="height:60px;width:auto;display:block;margin:0 auto 14px;object-fit:contain;">
      <h1>SIGAE</h1>
      <p>Sistema de gestión escolar — acceso institucional</p>
    </div>
    <div class="content">
      <?php if (!empty($error)): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="action" value="login">
        <div class="field">
          <label>Usuario</label>
          <input type="text" name="username" placeholder="Ingrese su usuario" required>
        </div>
        <div class="field">
          <label>Contraseña</label>
          <input type="password" name="password" placeholder="Ingrese su contraseña" required>
        </div>
        <button class="btn" type="submit">Iniciar sesión</button>
      </form>
      <div class="mini">Usuario inicial: <strong><?= h($valid_user) ?></strong></div>
    </div>
  </div>
</div>
<?php else:
    require_login();
    $sigae_app_file = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
    $esc_code_topbar = (string)($_SESSION['escuela_seleccionada'] ?? '');
    if ($esc_code_topbar !== '' && isset($escuelas_sigae[$esc_code_topbar])) {
        $topbar_escuela_text = 'Escuela activa: ' . $escuelas_sigae[$esc_code_topbar];
    } elseif ($esc_code_topbar !== '') {
        $topbar_escuela_text = 'Escuela activa: ' . $esc_code_topbar;
    } else {
        $topbar_escuela_text = 'Escuela activa: no seleccionada';
    }
    $topbar_back_href = null;
    switch ($page) {
        case 'welcome':
            break;
        case 'menu':
            $topbar_back_href = $sigae_app_file . '?page=welcome';
            break;
        case 'select_escuela':
            $topbar_back_href = $sigae_app_file . '?page=menu';
            break;
        case 'selector':
            $topbar_back_href = ($module === 'asistencias')
                ? $sigae_app_file . '?page=asistencias_hub'
                : $sigae_app_file . '?page=menu';
            break;
        case 'asistencias_hub':
            $topbar_back_href = $sigae_app_file . '?page=menu';
            break;
        case 'asistencias_resumen':
            $topbar_back_href = $sigae_app_file . '?page=asistencias_hub';
            break;
        case 'list':
            $topbar_back_href = $sigae_app_file . '?' . http_build_query([
                'page' => 'selector',
                'module' => $module,
                'grado' => $grado,
                'grupo' => $grupo,
                'materia' => $materia,
            ]);
            break;
        case 'form':
            $list_mod_form = ($module === 'reporte') ? 'alumnos' : (($module === 'bitacora') ? 'bitacora' : $module);
            $topbar_back_href = $sigae_app_file . '?' . http_build_query([
                'page' => 'list',
                'module' => $list_mod_form,
                'grado' => $grado,
                'grupo' => $grupo,
                'materia' => $materia,
            ]);
            break;
        case 'expediente':
            $topbar_back_href = $sigae_app_file . '?' . http_build_query([
                'page' => 'list',
                'module' => 'alumnos',
                'grado' => $grado,
                'grupo' => $grupo,
                'materia' => $materia,
            ]);
            break;
        case 'seguimiento':
            $topbar_back_href = $sigae_app_file . '?' . http_build_query([
                'page' => 'list',
                'module' => (string)($_GET['module'] ?? 'alumnos'),
                'grado' => $grado,
                'grupo' => $grupo,
                'materia' => $materia,
            ]);
            break;
        case 'admin': {
            $av = isset($_GET['admin_view']) ? (string)$_GET['admin_view'] : '';
            $topbar_back_href = ($av === 'estadisticas' || $av === 'formatos')
                ? $sigae_app_file . '?page=admin'
                : $sigae_app_file . '?page=menu';
            break;
        }
        case 'admin_escuelas':
        case 'admin_grupos':
        case 'admin_alumnos':
        case 'admin_alumno_editar':
        case 'admin_escuela_editar':
        case 'admin_grupo_editar':
        case 'admin_importar_alumnos':
        case 'admin_periodos':
        case 'admin_calendario_escolar':
            $topbar_back_href = $sigae_app_file . '?page=admin';
            break;
        case 'evaluacion_academica':
            $topbar_back_href = $sigae_app_file . '?page=menu';
            break;
        case 'calif_prueba':
        case 'hoja_evaluacion':
        case 'boleta_evaluacion': {
            $hub_eval_q = [
                'page' => 'evaluacion_academica',
                'grado' => $grado,
                'grupo' => $grupo,
                'materia' => $materia,
                'trimestre' => $trimestre,
            ];
            if ($periodo_escuela_id > 0) {
                $hub_eval_q['periodo_id'] = $periodo_escuela_id;
            }
            $topbar_back_href = $sigae_app_file . '?' . http_build_query($hub_eval_q);
            break;
        }
        default:
            $topbar_back_href = $sigae_app_file . '?page=menu';
    }
?>
<div class="page-wrap">
  <div class="topbar">
    <div class="brand">
      <a class="brand-link" href="<?= h($sigae_app_file) ?>?page=menu" title="Ir al menú principal">
        <img src="<?= h($sigae_brand_icon) ?>" alt="Logo Gestión Escolar" style="height:60px;max-height:60px;width:auto;display:block;object-fit:contain;">
        <p class="brand-sub">Sistema de gestión escolar</p>
      </a>
      <p class="brand-escuela"><?= h($topbar_escuela_text) ?></p>
    </div>
    <div class="topbar-actions">
      <?php if ($topbar_back_href !== null): ?>
        <a class="navbtn back-nav" href="<?= h($topbar_back_href) ?>">← Regresar</a>
      <?php endif; ?>
      <a class="navbtn primary" href="<?= h($sigae_app_file) ?>?page=menu">Menú principal</a>
      <a class="navbtn" href="<?= h($sigae_app_file) ?>?page=select_escuela">Cambiar escuela</a>
      <a class="logout" href="<?= h($sigae_app_file) ?>?logout=1">Cerrar sesión</a>
    </div>
  </div>

  <div class="panel<?= $page === 'desempeno_grid' ? ' panel-fluid' : '' ?>">
    <?php if ($page === 'welcome'): ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <div class="entry-card">
          <h3 class="welcome-title">Bienvenido</h3>
          <div class="welcome-name">Maestro <?= h($_SESSION['docente_nombre']) ?></div>
          <div class="welcome-subtitle">Plataforma institucional para registro y seguimiento escolar. Acceso docente validado.</div>
          <div class="welcome-actions">
            <form action="index.php" method="get" style="margin:0;">
              <input type="hidden" name="page" value="select_escuela">
              <button type="submit" class="btn">Continuar</button>
            </form>
          </div>
        </div>
      </div>
    <?php elseif ($page === 'select_escuela'): ?>
      <?php
        $school_cards = [
          '88' => ['name' => 'Secundaria Mixta 88', 'meta' => 'Historia y Tutoría', 'desc' => 'Seguimiento académico y registro institucional.', 'icon' => '🏫'],
          '142' => ['name' => 'Secundaria General 142', 'meta' => 'Historia, FORCE e Integración curricular', 'desc' => 'Planeación y control de incidencias por grupo.', 'icon' => '🏫'],
          '145' => ['name' => 'Secundaria Mixta 145', 'meta' => 'Historia', 'desc' => 'Captura rápida y consulta de expedientes.', 'icon' => '🏫'],
        ];
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <div class="school-select-box">
          <div class="entry-card" style="padding:26px 24px;">
            <div class="school-head">
              <h3>Selección de escuela</h3>
              <p>Seleccione el plantel para continuar. Esta elección se mantendrá activa durante la sesión.</p>
            </div>
            <form method="post" style="margin:0;">
              <input type="hidden" name="action" value="select_escuela">
              <div class="school-cards">
                <?php foreach ($school_cards as $code => $card): ?>
                  <div class="school-card">
                    <div class="sc-icon" aria-hidden="true"><?= h($card['icon']) ?></div>
                    <h4 class="sc-title"><?= h($card['name']) ?></h4>
                    <p class="sc-meta"><?= h($card['meta']) ?></p>
                    <p class="sc-desc"><?= h($card['desc']) ?></p>
                    <div class="sc-actions">
                      <button type="submit" name="escuela" value="<?= h($code) ?>" class="btn">Seleccionar</button>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </form>
            <div class="school-back">
              <a href="index.php?page=welcome">Volver</a>
            </div>
          </div>
        </div>
      </div>
    <?php elseif ($page === 'menu'): ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Menú principal docente</h3>
        <?php
        $esc_activa = $_SESSION['escuela_seleccionada'] ?? '';
        if ($esc_activa !== '' && isset($escuelas_sigae[$esc_activa])):
        ?>
        <div class="header-actions" style="justify-content:center; margin-top:10px;">
          <span class="tag">Escuela activa: <?= h($escuelas_sigae[$esc_activa]) ?></span>
        </div>
        <?php endif; ?>
      </div>
      <div class="grid">
        <a href="index.php?page=selector&module=alumnos" class="module"><div class="icon">👨‍🎓</div><h4>Alumnos</h4><p>Consulta de alumnado, fotografía y seguimiento general del grupo.</p></a>
        <a href="index.php?page=asistencias_hub" class="module"><div class="icon">🗓️</div><h4>Asistencias</h4><p>Nombrar lista o consultar faltas y reportes de asistencia por periodo.</p></a>
        <a href="index.php?page=selector&module=semaforo" class="module"><div class="icon">🚦</div><h4>Semáforo</h4><p>Espacio reservado para rezago y alertas por alumno.</p></a>
        <a href="index.php?page=selector&module=planeacion" class="module"><div class="icon">📚</div><h4>Planeación</h4><p>Organiza planeaciones docentes, archivos y enlaces por grado, grupo y materia.</p></a>
        <a href="index.php?page=selector&module=bitacora" class="module"><div class="icon">📒</div><h4>Bitácora y reportes</h4><p>Registro institucional de incidencias y reportes académicos con folio y estado.</p></a>
        <?php
        $menu_eval_q = ['grado' => $grado, 'grupo' => $grupo, 'materia' => $materia, 'trimestre' => $trimestre];
        $menu_eval_pdo = sigae_pdo();
        $menu_eval_esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        if ($menu_eval_pdo && $menu_eval_esc !== '') {
            $menu_eval_ctx = sigae_resolve_periodo_escolar($menu_eval_pdo, $menu_eval_esc, 0, (int)$trimestre);
            $menu_eval_q['trimestre'] = (int)($menu_eval_ctx['trimestre'] ?? $trimestre);
            if (!empty($menu_eval_ctx['periodo_id'])) {
                $menu_eval_q['periodo_id'] = (int)$menu_eval_ctx['periodo_id'];
            }
        }
        ?>
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(['page' => 'evaluacion_academica'] + $menu_eval_q)) ?>" class="module"><div class="icon">📊</div><h4>Evaluación Académica</h4><p>Centro de captura, integración y salida de resultados del grupo.</p></a>
      </div>
      <div class="grid">
        <a href="index.php?page=admin" class="module"><div class="icon">🏛️</div><h4>Administración</h4><p>Escuelas, grupos y alumnos (altas, edición e importación CSV).</p></a>
      </div>

    <?php elseif ($page === 'admin'): ?>
      <?php
        require_login();
        $esc_activa = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $admin_view = isset($_GET['admin_view']) ? (string)$_GET['admin_view'] : 'home';
        $adm_tri = isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : 1;
        if ($adm_tri < 1 || $adm_tri > 3) {
            $adm_tri = 1;
        }
        $pdo_adm = sigae_pdo();
        $admin_stats = null;
        if ($admin_view === 'estadisticas' && $pdo_adm && $esc_activa !== '') {
            $admin_stats = admin_stats_panel_collect($pdo_adm, $esc_activa, $adm_tri);
        }
        $admin_tab_q_home = ['page' => 'admin'];
        $admin_tab_q_stats = ['page' => 'admin', 'admin_view' => 'estadisticas', 'trimestre' => $adm_tri];
        $admin_tab_q_formatos = ['page' => 'admin', 'admin_view' => 'formatos'];
      ?>
      <style>
        .admin-subtabs { display:flex; flex-wrap:wrap; gap:10px; margin:14px 0 18px; align-items:center; }
        .admin-subtabs a.admin-subtab {
          display:inline-flex; align-items:center; padding:10px 18px; border-radius:10px; font-weight:700; text-decoration:none;
          border:2px solid #c8d4e3; background:#f8fafc; color:#0f172a;
        }
        .admin-subtabs a.admin-subtab.is-active { border-color:#0b2c5f; background:#0b2c5f; color:#fff; }
        .admin-kpi-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:14px; margin-bottom:22px; }
        .admin-kpi-card {
          border:1px solid #e2e8f0; border-radius:14px; padding:16px 18px; background:#fff;
          box-shadow:0 1px 2px rgba(15,23,42,.06);
        }
        .admin-kpi-card strong { display:block; font-size:13px; color:#64748b; margin-bottom:8px; text-transform:uppercase; letter-spacing:.04em; }
        .admin-kpi-val { font-size:1.85rem; font-weight:800; line-height:1.1; }
        table.grade-grid-table { width:100%; border-collapse:collapse; font-size:14px; margin-top:8px; }
        table.grade-grid-table th, table.grade-grid-table td {
          border:1px solid #cbd5e1; padding:10px 12px; text-align:left; vertical-align:middle;
        }
        table.grade-grid-table th { background:#f1f5f9; font-weight:700; color:#334155; }
        table.grade-grid-table tbody tr:nth-child(even) { background:#fafbfc; }
        .admin-stat-ok { color:#047857; font-weight:800; }
        .admin-stat-warn { color:#b45309; font-weight:800; }
        .admin-stat-bad { color:#b91c1c; font-weight:800; }
        .admin-stat-na { color:#64748b; font-weight:600; }
        .admin-bar-track {
          height:10px; border-radius:999px; background:#e2e8f0; overflow:hidden; margin-top:6px; max-width:220px;
        }
        .admin-bar-fill { height:100%; border-radius:999px; transition:width .2s ease; }
        .admin-bar-fill.ok { background:linear-gradient(90deg,#34d399,#059669); }
        .admin-bar-fill.warn { background:linear-gradient(90deg,#fbbf24,#d97706); }
        .admin-bar-fill.bad { background:linear-gradient(90deg,#f87171,#dc2626); }
        .admin-bar-fill.na { background:#94a3b8; }
        .admin-stats-section h4 { margin:0 0 8px; font-size:1.15rem; color:#0f172a; }
        .admin-stats-section { margin-top:26px; }
        .admin-formatos-grid {
          display:grid; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); gap:18px; margin-top:18px;
        }
        button.admin-formato-card {
          display:block; width:100%; text-align:left; cursor:pointer; border:1px solid #e2e8f0; border-radius:14px;
          padding:20px 18px; background:#fff; box-shadow:0 1px 2px rgba(15,23,42,.06); transition:border-color .15s, box-shadow .15s;
          font:inherit; color:inherit;
        }
        button.admin-formato-card:hover { border-color:#0b2c5f; box-shadow:0 4px 14px rgba(11,44,95,.12); }
        .admin-formato-card .fmt-ico { font-size:1.75rem; color:#0b2c5f; margin-bottom:10px; display:block; }
        .admin-formato-card h4 { margin:0 0 6px; font-size:1.05rem; color:#0f172a; }
        .admin-formato-card p { margin:0; font-size:13px; color:#64748b; line-height:1.45; }
        .admin-formato-modal-overlay {
          display:none; position:fixed; inset:0; background:rgba(15,23,42,.45); z-index:9998; align-items:center; justify-content:center; padding:16px;
        }
        .admin-formato-modal-overlay.is-open { display:flex; }
        .admin-formato-modal {
          background:#fff; border-radius:16px; max-width:480px; width:100%; padding:22px 20px 18px;
          box-shadow:0 20px 50px rgba(15,23,42,.2);
        }
        .admin-formato-modal h4 { margin:0 0 12px; font-size:1.15rem; color:#0f172a; }
        .admin-formato-modal .fmt-modal-filters {
          display:grid; grid-template-columns:1fr 1fr; gap:12px 14px; margin-bottom:14px;
        }
        @media (max-width:520px) { .admin-formato-modal .fmt-modal-filters { grid-template-columns:1fr; } }
        .admin-formato-modal .fmt-modal-filters label {
          display:block; font-size:12px; font-weight:700; color:#475569; margin-bottom:4px;
        }
        .admin-formato-modal .fmt-modal-filters select {
          width:100%; box-sizing:border-box; padding:10px 12px; border-radius:10px; border:1px solid #cbd5e1; font-size:14px; background:#fff;
        }
        .admin-formato-modal .fmt-hint { font-size:12px; color:#64748b; margin:0 0 6px; }
        .admin-formato-modal input[type="search"] {
          width:100%; box-sizing:border-box; padding:12px 14px; border-radius:10px; border:1px solid #cbd5e1; font-size:15px; margin-bottom:10px;
        }
        .admin-formato-modal ul { list-style:none; margin:0; padding:0; max-height:280px; overflow:auto; border:1px solid #e2e8f0; border-radius:10px; }
        .admin-formato-modal li button {
          width:100%; text-align:left; padding:12px 14px; border:none; border-bottom:1px solid #f1f5f9; background:#fff; cursor:pointer; font-size:14px;
        }
        .admin-formato-modal li button:hover { background:#f8fafc; }
        .admin-formato-modal li.is-selected button { background:#e0e7ff; box-shadow:inset 0 0 0 2px #4338ca; }
        .admin-formato-modal li:last-child button { border-bottom:none; }
        .admin-formato-modal .fmt-formato-actions { display:flex; gap:10px; flex-wrap:wrap; margin-top:12px; align-items:center; }
        .admin-formato-modal .btn.btn-success { background:#15803d; color:#fff; border:none; font-weight:600; cursor:pointer; border-radius:10px; padding:10px 14px; font-size:14px; }
        .admin-formato-modal .btn.btn-success:hover:not(:disabled) { background:#166534; }
        .admin-formato-modal .btn.btn-success:disabled { opacity:0.45; cursor:not-allowed; }
        .admin-formato-modal .fmt-actions { display:flex; gap:10px; justify-content:flex-end; margin-top:14px; flex-wrap:wrap; }
        .module .icon .fa-fw { width:1.1em; }
        table.grade-grid-table tbody tr.admin-heat-verde > td:first-child { box-shadow:inset 4px 0 0 #059669; background:linear-gradient(90deg,rgba(52,211,153,.1),transparent 55%); }
        table.grade-grid-table tbody tr.admin-heat-amarillo > td:first-child { box-shadow:inset 4px 0 0 #d97706; background:linear-gradient(90deg,rgba(251,191,36,.12),transparent 55%); }
        table.grade-grid-table tbody tr.admin-heat-rojo > td:first-child { box-shadow:inset 4px 0 0 #dc2626; background:linear-gradient(90deg,rgba(248,113,113,.12),transparent 55%); }
      </style>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración</h3>
        <p>Gestión institucional de <strong>escuelas</strong>, <strong>grupos</strong> y <strong>alumnos</strong> desde la sesión activa.</p>
        <?php if ($esc_activa !== '' && isset($escuelas_sigae[$esc_activa])): ?>
          <div class="header-actions" style="justify-content:center; margin-top:10px;">
            <span class="tag">Escuela activa: <?= h($escuelas_sigae[$esc_activa]) ?></span>
          </div>
        <?php endif; ?>
      </div>
      <div class="admin-subtabs">
        <a class="admin-subtab<?= $admin_view === 'home' ? ' is-active' : '' ?>" href="<?= h($sigae_app_file) ?>?<?= h(http_build_query($admin_tab_q_home)) ?>">Inicio</a>
        <a class="admin-subtab<?= $admin_view === 'estadisticas' ? ' is-active' : '' ?>" href="<?= h($sigae_app_file) ?>?<?= h(http_build_query($admin_tab_q_stats)) ?>">Estadísticas</a>
        <a class="admin-subtab<?= $admin_view === 'formatos' ? ' is-active' : '' ?>" href="<?= h($sigae_app_file) ?>?<?= h(http_build_query($admin_tab_q_formatos)) ?>">Formatos de gestión</a>
      </div>

      <?php if ($admin_view === 'estadisticas'): ?>
        <?php if ($esc_activa === ''): ?>
          <div class="notice" style="margin-top:8px;">Seleccione una escuela activa para ver estadísticas.</div>
        <?php elseif (!$pdo_adm): ?>
          <div class="error" style="margin-top:8px;">No hay conexión a la base de datos.</div>
        <?php else: ?>
          <?php
            $st = $admin_stats;
            $fi = (string)($st['f_ini'] ?? '');
            $ff = (string)($st['f_fin'] ?? '');
            $pn = (string)($st['periodo_nombre'] ?? '');
            $k_as = $st['kpi_asistencia_pct'];
            $k_in = (int)($st['kpi_incidencias'] ?? 0);
            $k_rj = (int)($st['kpi_alumnos_riesgo_rojo'] ?? 0);
            $cls_as = $k_as === null ? 'admin-stat-na' : ($k_as >= 85 ? 'admin-stat-ok' : ($k_as >= 70 ? 'admin-stat-warn' : 'admin-stat-bad'));
            $bar_as = $k_as === null ? 'na' : ($k_as >= 85 ? 'ok' : ($k_as >= 70 ? 'warn' : 'bad'));
            $w_as = $k_as === null ? 0 : min(100, max(0, (float)$k_as));
            $cls_in = $k_in >= 40 ? 'admin-stat-bad' : ($k_in >= 15 ? 'admin-stat-warn' : 'admin-stat-ok');
            $cls_rj = $k_rj >= 8 ? 'admin-stat-bad' : ($k_rj >= 1 ? 'admin-stat-warn' : 'admin-stat-ok');
          ?>
          <div class="form-card card" style="padding:18px 20px;border-radius:14px;margin-bottom:18px;">
            <form method="get" action="<?= h($sigae_app_file) ?>" style="margin:0;display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;">
              <input type="hidden" name="page" value="admin">
              <input type="hidden" name="admin_view" value="estadisticas">
              <div class="field" style="margin:0;">
                <label for="adm_stats_trim">Trimestre</label>
                <select id="adm_stats_trim" name="trimestre" onchange="this.form.submit()" style="padding:10px 14px;border-radius:10px;border:1px solid #c8d4e3;min-width:200px;font-weight:600;">
                  <option value="1" <?= $adm_tri === 1 ? 'selected' : '' ?>>1.er trimestre</option>
                  <option value="2" <?= $adm_tri === 2 ? 'selected' : '' ?>>2.o trimestre</option>
                  <option value="3" <?= $adm_tri === 3 ? 'selected' : '' ?>>3.er trimestre</option>
                </select>
              </div>
              <p class="mini" style="margin:0;color:#475569;max-width:520px;">
                Periodo: <strong><?= h($pn) ?></strong>
                <?php if ($fi !== '' && $ff !== ''): ?> · <?= h($fi) ?> al <?= h($ff) ?><?php endif; ?>
                · Alumnos en catálogo: <?= (int)($st['alumnos_evaluados'] ?? 0) ?>.
              </p>
            </form>
          </div>

          <div class="admin-kpi-row">
            <div class="admin-kpi-card">
              <strong>% Asistencia general</strong>
              <div class="admin-kpi-val <?= h($cls_as) ?>"><?= $k_as !== null ? h((string)$k_as) . '%' : '—' ?></div>
              <div class="admin-bar-track"><div class="admin-bar-fill <?= h($bar_as) ?>" style="width:<?= h((string)$w_as) ?>%;"></div></div>
              <p class="mini" style="margin:8px 0 0;color:#64748b;">Sobre registros de lista (todas las materias) en el periodo.</p>
            </div>
            <div class="admin-kpi-card">
              <strong>Total incidencias (bitácora)</strong>
              <div class="admin-kpi-val <?= h($cls_in) ?>"><?= h((string)$k_in) ?></div>
              <p class="mini" style="margin:8px 0 0;color:#64748b;">Registros activos en <strong>bitácoras</strong> del periodo.</p>
            </div>
            <div class="admin-kpi-card">
              <strong>Alumnos en riesgo (semáforo rojo)</strong>
              <div class="admin-kpi-val <?= h($cls_rj) ?>"><?= h((string)$k_rj) ?></div>
              <p class="mini" style="margin:8px 0 0;color:#64748b;">Criterio rezago: ≥3 &ldquo;No&rdquo; en 7 días o ≥5 en 30 días (dentro del trimestre).</p>
            </div>
          </div>

          <div class="admin-stats-section form-card card" style="padding:18px 20px;border-radius:14px;">
            <h4>Top riesgo</h4>
            <p class="mini" style="margin:0 0 10px;color:#64748b;">Cruce <strong>faltas</strong> (lista), <strong>incidencias</strong> (bitácora) y <strong>% rezago</strong>. Orden por score compuesto. Máx. 30 filas.</p>
            <?php $topr = $st['top_riesgo'] ?? []; ?>
            <?php if (!$topr): ?>
              <div class="notice" style="margin:0;">No hay alumnos con señales de riesgo en este periodo (o aún no hay datos).</div>
            <?php else: ?>
              <div class="table-wrap" style="overflow-x:auto;">
                <table class="grade-grid-table">
                  <thead>
                    <tr>
                      <th>Nombre</th>
                      <th>Grupo</th>
                      <th>Faltas</th>
                      <th>Incidencias</th>
                      <th>% Rezago</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($topr as $row): ?>
                      <?php
                        $pr = $row['pct_rezago'];
                        $cls_pr = $pr === null ? 'admin-stat-na' : ((float)$pr < 15 ? 'admin-stat-ok' : ((float)$pr < 35 ? 'admin-stat-warn' : 'admin-stat-bad'));
                        $bf = $pr === null ? 'na' : ((float)$pr < 15 ? 'ok' : ((float)$pr < 35 ? 'warn' : 'bad'));
                        $wp = $pr === null ? 0 : min(100, max(0, (float)$pr));
                        $cf = (string)($row['faltas'] ?? '0');
                        $cls_f = (int)$cf >= 12 ? 'admin-stat-bad' : ((int)$cf >= 4 ? 'admin-stat-warn' : 'admin-stat-ok');
                        $ci = (string)($row['incidencias'] ?? '0');
                        $cls_i = (int)$ci >= 6 ? 'admin-stat-bad' : ((int)$ci >= 2 ? 'admin-stat-warn' : 'admin-stat-ok');
                      ?>
                      <tr>
                        <td><?= h((string)($row['nombre'] ?? '')) ?></td>
                        <td><?= h((string)($row['grupo_label'] ?? '')) ?></td>
                        <td><span class="<?= h($cls_f) ?>"><?= h($cf) ?></span></td>
                        <td><span class="<?= h($cls_i) ?>"><?= h($ci) ?></span></td>
                        <td>
                          <span class="<?= h($cls_pr) ?>"><?= $pr !== null ? h((string)$pr) . '%' : '—' ?></span>
                          <div class="admin-bar-track"><div class="admin-bar-fill <?= h($bf) ?>" style="width:<?= h((string)$wp) ?>%;"></div></div>
                        </td>
                        <td>
                          <?php
                            $exp_m = (string)($st['materia_expediente_default'] ?? 'Historia');
                            $exp_q = array_filter([
                                'page' => 'expediente',
                                'student' => (string)($row['id'] ?? ''),
                                'grado' => (string)($row['grado'] ?? ''),
                                'grupo' => (string)($row['grupo'] ?? ''),
                                'materia' => $exp_m,
                                'module' => 'alumnos',
                                'trimestre' => (int)$adm_tri,
                            ], static function ($v) {
                                return $v !== null && $v !== '';
                            });
                          ?>
                          <a class="btn secondary" style="width:auto;padding:8px 12px;font-size:13px;white-space:nowrap;" href="<?= h($sigae_app_file) ?>?<?= h(http_build_query($exp_q)) ?>">Ver expediente</a>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>

          <div class="admin-stats-section form-card card" style="padding:18px 20px;border-radius:14px;">
            <h4>Mapa de calor por grupo</h4>
            <p class="mini" style="margin:0 0 10px;color:#64748b;">La franja de color indica desempeño global del grupo (asistencia, cumplimiento y alertas). Asistencia: todas las materias. Cumplimiento: promedio de seguimiento de rezago. Alertas: semáforo amarillo/rojo.</p>
            <?php $grrows = $st['por_grupo'] ?? []; ?>
            <?php if (!$grrows): ?>
              <div class="notice" style="margin:0;">No hay grupos registrados para esta escuela.</div>
            <?php else: ?>
              <div class="table-wrap" style="overflow-x:auto;">
                <table class="grade-grid-table">
                  <thead>
                    <tr>
                      <th>Grado / Grupo</th>
                      <th>% Asistencia</th>
                      <th>% Cumplimiento</th>
                      <th>Alertas</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($grrows as $gr): ?>
                      <?php
                        $pa = $gr['pct_asistencia'] ?? null;
                        $cls_pa = $pa === null ? 'admin-stat-na' : ($pa >= 85 ? 'admin-stat-ok' : ($pa >= 70 ? 'admin-stat-warn' : 'admin-stat-bad'));
                        $bf_pa = $pa === null ? 'na' : ($pa >= 85 ? 'ok' : ($pa >= 70 ? 'warn' : 'bad'));
                        $wpa = $pa === null ? 0 : min(100, max(0, (float)$pa));
                        $pc = $gr['pct_cumplimiento'] ?? null;
                        $cls_pc = $pc === null ? 'admin-stat-na' : ($pc >= 85 ? 'admin-stat-ok' : ($pc >= 70 ? 'admin-stat-warn' : 'admin-stat-bad'));
                        $bf_pc = $pc === null ? 'na' : ($pc >= 85 ? 'ok' : ($pc >= 70 ? 'warn' : 'bad'));
                        $wpc = $pc === null ? 0 : min(100, max(0, (float)$pc));
                        $al = (int)($gr['alertas'] ?? 0);
                        $cls_al = $al >= 5 ? 'admin-stat-bad' : ($al >= 1 ? 'admin-stat-warn' : 'admin-stat-ok');
                      ?>
                      <tr class="<?= h((string)($gr['heat_class'] ?? 'admin-heat-amarillo')) ?>">
                        <td><?= h((string)($gr['label'] ?? '')) ?></td>
                        <td>
                          <span class="<?= h($cls_pa) ?>"><?= $pa !== null ? h((string)$pa) . '%' : '—' ?></span>
                          <div class="admin-bar-track"><div class="admin-bar-fill <?= h($bf_pa) ?>" style="width:<?= h((string)$wpa) ?>%;"></div></div>
                        </td>
                        <td>
                          <span class="<?= h($cls_pc) ?>"><?= $pc !== null ? h((string)$pc) . '%' : '—' ?></span>
                          <div class="admin-bar-track"><div class="admin-bar-fill <?= h($bf_pc) ?>" style="width:<?= h((string)$wpc) ?>%;"></div></div>
                        </td>
                        <td><span class="<?= h($cls_al) ?>"><?= h((string)$al) ?></span></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      <?php elseif ($admin_view === 'formatos'): ?>
        <div class="welcome-box" style="padding-bottom:0;">
          <h3>Formatos de gestión</h3>
          <p>Genere PDF imprimibles (Dompdf) con encabezado institucional y datos del alumno. Elija un formato, filtre o busque al alumno, selecciónelo en la lista y use <strong>Imprimir</strong> o <strong>Confirmar y Guardar en Expediente</strong> según corresponda.</p>
        </div>
        <?php if ($esc_activa === ''): ?>
          <div class="notice" style="margin-top:14px;">Seleccione una escuela activa para usar los formatos.</div>
        <?php elseif (!$pdo_adm): ?>
          <div class="error" style="margin-top:14px;">No hay conexión a MySQL.</div>
        <?php else: ?>
          <?php
            $fmt_grados_opts = admin_distinct_grados_alumnos($esc_activa);
            $fmt_grupos_opts = admin_distinct_grupos_alumnos($esc_activa, null);
          ?>
          <div class="admin-formatos-grid">
            <button type="button" class="admin-formato-card" data-formato="acta" aria-label="Generar acta de acuerdos">
              <span class="fmt-ico" aria-hidden="true"><i class="fa-solid fa-file-signature"></i></span>
              <h4>Acta de acuerdos y compromisos</h4>
              <p>Constancia de reuniones y compromisos con tutoría.</p>
            </button>
            <button type="button" class="admin-formato-card" data-formato="citatorio" aria-label="Generar citatorio oficial">
              <span class="fmt-ico" aria-hidden="true"><i class="fa-solid fa-envelope-open-text"></i></span>
              <h4>Citatorio oficial</h4>
              <p>Convocatoria a reunión y talón de acuse de recibo.</p>
            </button>
            <button type="button" class="admin-formato-card" data-formato="canalizacion" aria-label="Generar canalización a especialista">
              <span class="fmt-ico" aria-hidden="true"><i class="fa-solid fa-hospital-user"></i></span>
              <h4>Canalización a especialista</h4>
              <p>Derivación sugerida con leyenda pedagógica (no diagnóstico).</p>
            </button>
            <button type="button" class="admin-formato-card" data-formato="incidente" aria-label="Generar registro de incidente grave">
              <span class="fmt-ico" aria-hidden="true"><i class="fa-solid fa-gavel"></i></span>
              <h4>Registro de incidente grave</h4>
              <p>Hechos, lugar, testigos y medidas disciplinarias.</p>
            </button>
            <button type="button" class="admin-formato-card" data-formato="rezago" aria-label="Generar notificación de rezago">
              <span class="fmt-ico" aria-hidden="true"><i class="fa-solid fa-triangle-exclamation"></i></span>
              <h4>Notificación de rezago</h4>
              <p>Alerta con nivel de riesgo (semáforo) cuando hay datos de seguimiento.</p>
            </button>
          </div>
          <div id="admin_formato_modal" class="admin-formato-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="admin_formato_modal_title" aria-hidden="true">
            <div class="admin-formato-modal">
              <h4 id="admin_formato_modal_title">Elegir alumno</h4>
              <p class="mini" style="margin:0 0 12px;color:#64748b;">Los grados y grupos se cargan desde la base de datos. Use la búsqueda rápida para ignorar grado y grupo. Seleccione un alumno y luego imprima o registre en expediente.</p>
              <div class="fmt-modal-filters">
                <div>
                  <label for="filtro_grado">Grado</label>
                  <select id="filtro_grado" aria-label="Filtrar por grado">
                    <option value=""><?= h('Cualquiera (Grado)') ?></option>
                    <?php foreach ($fmt_grados_opts as $g_opt): ?>
                      <option value="<?= h((string)$g_opt) ?>"><?= h((string)$g_opt) ?>°</option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div>
                  <label for="filtro_grupo">Grupo</label>
                  <select id="filtro_grupo" aria-label="Filtrar por grupo">
                    <option value=""><?= h('Cualquiera (Grupo)') ?></option>
                    <?php foreach ($fmt_grupos_opts as $gp_opt): ?>
                      <option value="<?= h((string)$gp_opt) ?>"><?= h((string)$gp_opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
              <p class="fmt-hint"><strong>Búsqueda rápida</strong> — busca en toda la escuela (sin importar grado/grupo).</p>
              <input type="search" id="admin_formato_rapida" placeholder="Búsqueda rápida por nombre…" autocomplete="off">
              <p class="fmt-hint"><strong>Nombre del alumno</strong> — afinar dentro del salón seleccionado (respeta grado/grupo).</p>
              <input type="search" id="admin_formato_nombre" placeholder="Filtrar por nombre en el salón…" autocomplete="off">
              <ul id="contenedor_alumnos"></ul>
              <div class="fmt-formato-actions">
                <button type="button" class="btn secondary" id="fmt_btn_imprimir" disabled>Imprimir</button>
                <button type="button" class="btn btn-success" id="fmt_btn_guardar" disabled>Confirmar y Guardar en Expediente</button>
              </div>
              <p id="fmt_guardar_msg" class="mini" style="margin:4px 0 0;color:#64748b;min-height:1.2em;"></p>
              <div class="fmt-actions">
                <button type="button" class="btn secondary" id="admin_formato_cancelar">Cancelar</button>
              </div>
            </div>
          </div>
          <script>
          (function () {
            var base = <?= json_encode($sigae_app_file, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            var apiUrl = base + '?page=formatos_api';
            var overlay = document.getElementById('admin_formato_modal');
            var selGrado = document.getElementById('filtro_grado');
            var selGrupo = document.getElementById('filtro_grupo');
            var rapida = document.getElementById('admin_formato_rapida');
            var nombre = document.getElementById('admin_formato_nombre');
            var lista = document.getElementById('contenedor_alumnos');
            var cancel = document.getElementById('admin_formato_cancelar');
            var btnImprimir = document.getElementById('fmt_btn_imprimir');
            var btnGuardar = document.getElementById('fmt_btn_guardar');
            var guardarMsg = document.getElementById('fmt_guardar_msg');
            var formatoActual = '';
            var alumnosData = [];
            var selectedAlumnoId = 0;
            function debounce(fn, ms) {
              var t = null;
              return function () {
                var args = arguments;
                clearTimeout(t);
                t = setTimeout(function () { fn.apply(null, args); }, ms);
              };
            }
            function setButtonsState() {
              var ok = selectedAlumnoId > 0 && formatoActual !== '';
              if (btnImprimir) btnImprimir.disabled = !ok;
              if (btnGuardar) btnGuardar.disabled = !ok;
            }
            function actualizarLista() {
              if (!lista) return;
              lista.innerHTML = '';
              var liWait = document.createElement('li');
              var bWait = document.createElement('button');
              bWait.type = 'button';
              bWait.disabled = true;
              bWait.textContent = 'Cargando…';
              liWait.appendChild(bWait);
              lista.appendChild(liWait);
              var rapidT = rapida ? rapida.value.trim() : '';
              var u = apiUrl + '&action=alumnos';
              if (rapidT) {
                u += '&rapid=1&q=' + encodeURIComponent(rapidT);
              } else {
                u += '&grado=' + encodeURIComponent(selGrado ? (selGrado.value || '') : '');
                u += '&grupo=' + encodeURIComponent(selGrupo ? (selGrupo.value || '') : '');
                u += '&q=' + encodeURIComponent(nombre ? (nombre.value.trim() || '') : '');
              }
              fetch(u, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                  alumnosData = (j && j.ok && j.alumnos) ? j.alumnos : [];
                  selectedAlumnoId = 0;
                  if (guardarMsg) guardarMsg.textContent = '';
                  setButtonsState();
                  renderList(j && !j.ok ? (j.msg || 'Error al cargar') : null, rapidT);
                })
                .catch(function () {
                  alumnosData = [];
                  selectedAlumnoId = 0;
                  if (guardarMsg) guardarMsg.textContent = '';
                  setButtonsState();
                  renderList('Error de red', rapidT);
                });
            }
            var scheduleAlumnos = debounce(actualizarLista, 240);
            function renderList(errMsg, rapidT) {
              if (!lista) return;
              lista.innerHTML = '';
              if (errMsg) {
                var liE = document.createElement('li');
                var bE = document.createElement('button');
                bE.type = 'button';
                bE.disabled = true;
                bE.textContent = errMsg;
                liE.appendChild(bE);
                lista.appendChild(liE);
                return;
              }
              var shown = 0;
              for (var i = 0; i < alumnosData.length; i++) {
                var a = alumnosData[i];
                if (!a.id) continue;
                var li = document.createElement('li');
                var b = document.createElement('button');
                b.type = 'button';
                var gg = (a.grado && a.grupo) ? (a.grado + '° ' + a.grupo) : (a.grupo || '—');
                b.textContent = a.nombre + ' · ' + gg;
                b.addEventListener('click', function (id, row) {
                  return function () {
                    selectedAlumnoId = id;
                    if (guardarMsg) guardarMsg.textContent = '';
                    Array.prototype.forEach.call(lista.querySelectorAll('li.is-selected'), function (x) { x.classList.remove('is-selected'); });
                    row.classList.add('is-selected');
                    setButtonsState();
                  };
                }(a.id, li));
                li.appendChild(b);
                lista.appendChild(li);
                shown++;
                if (shown >= 80) break;
              }
              if (!shown) {
                var li0 = document.createElement('li');
                var b0 = document.createElement('button');
                b0.type = 'button';
                b0.disabled = true;
                b0.textContent = rapidT ? 'Sin coincidencias en la escuela' : 'Sin alumnos en este filtro';
                li0.appendChild(b0);
                lista.appendChild(li0);
              }
            }
            function openModal(fmt) {
              formatoActual = fmt;
              selectedAlumnoId = 0;
              if (guardarMsg) guardarMsg.textContent = '';
              if (selGrado) selGrado.value = '';
              if (selGrupo) selGrupo.value = '';
              if (rapida) rapida.value = '';
              if (nombre) nombre.value = '';
              setButtonsState();
              overlay.classList.add('is-open');
              overlay.setAttribute('aria-hidden', 'false');
              actualizarLista();
              if (rapida) rapida.focus();
            }
            function closeModal() {
              overlay.classList.remove('is-open');
              overlay.setAttribute('aria-hidden', 'true');
              formatoActual = '';
              selectedAlumnoId = 0;
              if (guardarMsg) guardarMsg.textContent = '';
              setButtonsState();
            }
            document.querySelectorAll('.admin-formato-card[data-formato]').forEach(function (el) {
              el.addEventListener('click', function () {
                openModal(el.getAttribute('data-formato') || '');
              });
            });
            if (selGrado) {
              selGrado.addEventListener('change', function () {
                actualizarLista();
              });
            }
            if (selGrupo) {
              selGrupo.addEventListener('change', function () {
                actualizarLista();
              });
            }
            if (rapida) {
              rapida.addEventListener('input', function () {
                if (rapida.value.trim() && nombre) nombre.value = '';
                scheduleAlumnos();
              });
            }
            if (nombre) {
              nombre.addEventListener('input', function () {
                if (nombre.value.trim() && rapida) rapida.value = '';
                scheduleAlumnos();
              });
            }
            if (btnImprimir) {
              btnImprimir.addEventListener('click', function () {
                if (selectedAlumnoId <= 0 || !formatoActual) return;
                var url = base + '?page=print_formato_pdf&formato=' + encodeURIComponent(formatoActual) + '&alumno_id=' + selectedAlumnoId;
                window.open(url, '_blank', 'noopener,noreferrer');
              });
            }
            if (btnGuardar) {
              btnGuardar.addEventListener('click', function () {
                if (selectedAlumnoId <= 0 || !formatoActual) return;
                if (guardarMsg) { guardarMsg.textContent = 'Guardando…'; guardarMsg.style.color = '#64748b'; }
                btnGuardar.disabled = true;
                fetch(apiUrl, {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  credentials: 'same-origin',
                  body: JSON.stringify({ action: 'guardar_registro', formato: formatoActual, alumno_id: selectedAlumnoId })
                })
                  .then(function (r) { return r.json(); })
                  .then(function (j) {
                    if (j && j.ok) {
                      if (guardarMsg) { guardarMsg.textContent = 'Registrado en expediente. Folio: ' + (j.folio || ''); guardarMsg.style.color = '#15803d'; }
                    } else if (guardarMsg) {
                      guardarMsg.textContent = (j && j.msg) ? j.msg : 'No se pudo guardar';
                      guardarMsg.style.color = '#b91c1c';
                    }
                  })
                  .catch(function () {
                    if (guardarMsg) { guardarMsg.textContent = 'Error de red'; guardarMsg.style.color = '#b91c1c'; }
                  })
                  .finally(function () { setButtonsState(); });
              });
            }
            cancel.addEventListener('click', closeModal);
            overlay.addEventListener('click', function (e) { if (e.target === overlay) closeModal(); });
            document.addEventListener('keydown', function (e) {
              if (e.key === 'Escape' && overlay.classList.contains('is-open')) closeModal();
            });
          })();
          </script>
        <?php endif; ?>
      <?php else: ?>
      <div class="grid">
        <a href="index.php?page=admin_escuelas" class="module"><div class="icon">🏫</div><h4>Escuelas</h4><p>Ver escuelas registradas en MySQL.</p></a>
        <a href="index.php?page=admin_grupos" class="module"><div class="icon">👥</div><h4>Grupos</h4><p>Ver y agregar grupos para la escuela activa.</p></a>
        <a href="index.php?page=admin_alumnos" class="module"><div class="icon">👤</div><h4>Alumnos</h4><p>Ver, agregar, editar y desactivar alumnos.</p></a>
        <a href="index.php?page=admin_importar_alumnos" class="module"><div class="icon">📄</div><h4>Importar CSV</h4><p>Importar alumnos por grupo desde archivo CSV.</p></a>
        <a href="index.php?page=admin_periodos" class="module"><div class="icon">📅</div><h4>Configurar periodos</h4><p>Defina fechas de inicio y fin, nombre y estado de cada periodo escolar (un periodo activo por escuela).</p></a>
        <a href="<?= h($sigae_app_file) ?>?page=admin_calendario_escolar" class="module"><div class="icon">🗓️</div><h4>Calendario escolar</h4><p>Ciclos y trimestres institucionales, eventos por fecha y día hábil (capa aparte de periodos por escuela; plantilla 2025-2026 preliminar).</p></a>
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(['page' => 'admin', 'admin_view' => 'estadisticas', 'trimestre' => $adm_tri])) ?>" class="module"><div class="icon">📈</div><h4>Estadísticas</h4><p>Panel de KPI: asistencia, incidencias, riesgo de rezago y desempeño por grupo (solo lectura).</p></a>
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query($admin_tab_q_formatos)) ?>" class="module"><div class="icon"><i class="fa-solid fa-folder-open fa-fw" aria-hidden="true"></i></div><h4>Formatos de gestión</h4><p>Actas, citatorios, canalización, incidentes y notificación de rezago en PDF.</p></a>
      </div>
      <?php endif; ?>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=menu">← Volver al menú principal</a>
      </div>

    <?php elseif ($page === 'admin_periodos'): ?>
      <?php
        require_login();
        $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $pdo_ep = sigae_pdo();
        $rows_ep = ($pdo_ep && $esc !== '') ? escuela_periodos_fetch_all($pdo_ep, $esc) : [];
        $msg_ep = (string)($_GET['msg'] ?? '');
        $edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
        $edit_row = ($pdo_ep && $esc !== '' && $edit_id > 0) ? escuela_periodos_get_one($pdo_ep, $edit_id, $esc) : null;
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Configurar periodos</h3>
        <p>Establezca el calendario de cada periodo (nombre, fechas y estado). Solo puede haber <strong>un periodo activo</strong> a la vez por escuela. Opcionalmente asigne <strong>trimestre SIGAE (1–3)</strong> para enlazar con la hoja de calificaciones; si lo deja en automático, se asigna por orden de fechas. Las fechas se usan en hoja de actividades, evaluación final, boleta y resumen de asistencias.</p>
        <?php if ($esc !== '' && isset($escuelas_sigae[$esc])): ?>
          <div class="header-actions" style="justify-content:center; margin-top:10px;">
            <span class="tag">Escuela activa: <?= h($escuelas_sigae[$esc]) ?></span>
          </div>
        <?php endif; ?>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg_ep ?: 'Operación realizada.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg_ep ?: 'No se pudo completar la operación.') ?></div><?php endif; ?>
      <?php if ($esc === ''): ?>
        <div class="notice" style="margin-top:16px;">Seleccione una escuela en la sesión para gestionar periodos.</div>
      <?php elseif (!$pdo_ep): ?>
        <div class="notice" style="margin-top:16px;">No hay conexión a MySQL. No se pueden guardar periodos.</div>
      <?php else: ?>
        <?php if ($edit_row): ?>
          <div class="form-card" style="margin-top:18px;">
            <h4 style="margin-top:0;">Editar periodo</h4>
            <form method="post">
              <input type="hidden" name="action" value="admin_periodo_actualizar">
              <input type="hidden" name="periodo_id" value="<?= (int)$edit_row['id'] ?>">
              <div class="form-grid">
                <div class="field" style="grid-column:1/-1;"><label>Periodo (nombre)</label><input name="nombre" value="<?= h((string)$edit_row['nombre']) ?>" required maxlength="255"></div>
                <div class="field"><label>Fecha inicio</label><input type="date" name="fecha_inicio" value="<?= h((string)$edit_row['fecha_inicio']) ?>" required></div>
                <div class="field"><label>Fecha fin</label><input type="date" name="fecha_fin" value="<?= h((string)$edit_row['fecha_fin']) ?>" required></div>
                <div class="field"><label>Estado</label>
                  <select name="estado">
                    <option value="activo"<?= ($edit_row['estado'] ?? '') === 'activo' ? ' selected' : '' ?>>Activo</option>
                    <option value="proximo"<?= ($edit_row['estado'] ?? '') === 'proximo' ? ' selected' : '' ?>>Próximo</option>
                    <option value="cerrado"<?= ($edit_row['estado'] ?? '') === 'cerrado' ? ' selected' : '' ?>>Cerrado</option>
                  </select>
                </div>
                <div class="field" style="grid-column:1/-1;">
                  <label>Trimestre SIGAE (1–3)</label>
                  <select name="numero_trimestre">
                    <option value=""<?= ($edit_row['numero_trimestre'] ?? null) === null || (string)($edit_row['numero_trimestre'] ?? '') === '' ? ' selected' : '' ?>>Automático (orden por fechas)</option>
                    <option value="1"<?= (int)($edit_row['numero_trimestre'] ?? 0) === 1 ? ' selected' : '' ?>>1 — Primera hoja / periodo numérico</option>
                    <option value="2"<?= (int)($edit_row['numero_trimestre'] ?? 0) === 2 ? ' selected' : '' ?>>2</option>
                    <option value="3"<?= (int)($edit_row['numero_trimestre'] ?? 0) === 3 ? ' selected' : '' ?>>3</option>
                  </select>
                  <p class="mini" style="margin:6px 0 0;color:var(--muted);">Mismo número que usa MySQL en <code>calif_periodos.periodo_num</code>. No repita el mismo 1–3 en dos periodos.</p>
                </div>
              </div>
              <div class="header-actions">
                <button class="btn" type="submit">Guardar cambios</button>
                <a class="btn secondary" href="index.php?page=admin_periodos">Cancelar</a>
              </div>
            </form>
          </div>
        <?php else: ?>
          <div class="form-card" style="margin-top:18px;">
            <h4 style="margin-top:0;">Registrar periodo</h4>
            <form method="post">
              <input type="hidden" name="action" value="admin_periodo_crear">
              <div class="form-grid">
                <div class="field" style="grid-column:1/-1;"><label>Periodo (nombre)</label><input name="nombre" placeholder="Ej. Primer trimestre 2025-2026" required maxlength="255"></div>
                <div class="field"><label>Fecha inicio</label><input type="date" name="fecha_inicio" required></div>
                <div class="field"><label>Fecha fin</label><input type="date" name="fecha_fin" required></div>
                <div class="field"><label>Estado</label>
                  <select name="estado">
                    <option value="proximo" selected>Próximo</option>
                    <option value="activo">Activo</option>
                    <option value="cerrado">Cerrado</option>
                  </select>
                </div>
                <div class="field" style="grid-column:1/-1;">
                  <label>Trimestre SIGAE (1–3)</label>
                  <select name="numero_trimestre">
                    <option value="" selected>Automático (orden por fechas)</option>
                    <option value="1">1 — Primera hoja / periodo numérico</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                  </select>
                </div>
              </div>
              <div class="header-actions">
                <button class="btn" type="submit">Agregar periodo</button>
              </div>
            </form>
          </div>
        <?php endif; ?>
        <div class="table-wrap" style="margin-top:22px;">
          <table>
            <thead>
              <tr>
                <th>Periodo</th>
                <th>Fecha inicio</th>
                <th>Fecha fin</th>
                <th>Estado</th>
                <th>Trim. 1–3</th>
                <th style="min-width:200px;">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$rows_ep): ?>
                <tr><td colspan="6" class="mini">No hay periodos registrados para esta escuela.</td></tr>
              <?php else: ?>
                <?php foreach ($rows_ep as $rp): ?>
                  <tr>
                    <td><strong><?= h((string)($rp['nombre'] ?? '')) ?></strong></td>
                    <td><?= h((string)($rp['fecha_inicio'] ?? '')) ?></td>
                    <td><?= h((string)($rp['fecha_fin'] ?? '')) ?></td>
                    <td><?= h(escuela_periodos_label_estado((string)($rp['estado'] ?? ''))) ?></td>
                    <td class="mini"><?php
                      $ntd = $rp['numero_trimestre'] ?? null;
                      echo ($ntd !== null && $ntd !== '') ? h((string)(int)$ntd) : '—';
                    ?></td>
                    <td class="quick">
                      <a class="a1" href="index.php?page=admin_periodos&amp;edit=<?= (int)($rp['id'] ?? 0) ?>">Editar</a>
                      ·
                      <form method="post" style="display:inline; margin:0;" onsubmit="return confirm('¿Eliminar este periodo?');">
                        <input type="hidden" name="action" value="admin_periodo_eliminar">
                        <input type="hidden" name="periodo_id" value="<?= (int)($rp['id'] ?? 0) ?>">
                        <button type="submit" class="a1" style="background:none; border:none; padding:0; cursor:pointer; color:inherit; text-decoration:underline; font:inherit;">Eliminar</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=admin">← Volver a Administración</a>
      </div>

    <?php elseif ($page === 'admin_calendario_escolar'): ?>
      <?php
        require_login();
        $pdo_cal = sigae_pdo();
        $msg_cal = (string)($_GET['msg'] ?? '');
        $ciclos_cal = ($pdo_cal) ? sigae_calendario_fetch_ciclos($pdo_cal) : [];
        $ciclo_activo = ($pdo_cal) ? sigae_ciclo_escolar_activo($pdo_cal) : null;
        $trim_hoy = ($pdo_cal) ? sigae_trimestre_actual($pdo_cal, date('Y-m-d')) : null;
        $hoy_habil = sigae_es_dia_habil(date('Y-m-d'), $pdo_cal);
        $sel_ciclo = isset($_GET['ciclo_id']) ? (int)$_GET['ciclo_id'] : 0;
        if ($sel_ciclo <= 0 && $ciclo_activo) {
            $sel_ciclo = (int)($ciclo_activo['id'] ?? 0);
        }
        if ($sel_ciclo <= 0 && $ciclos_cal) {
            $sel_ciclo = (int)($ciclos_cal[0]['id'] ?? 0);
        }
        $periodos_cal = ($pdo_cal && $sel_ciclo > 0) ? sigae_calendario_fetch_periodos_por_ciclo($pdo_cal, $sel_ciclo) : [];
        $eventos_cal = ($pdo_cal && $sel_ciclo > 0) ? sigae_calendario_fetch_eventos_por_ciclo($pdo_cal, $sel_ciclo) : [];
        $ciclo_id_prox = 0;
        if ($ciclo_activo && (int)($ciclo_activo['id'] ?? 0) > 0) {
            $ciclo_id_prox = (int)$ciclo_activo['id'];
        } elseif ($sel_ciclo > 0) {
            $ciclo_id_prox = $sel_ciclo;
        }
        $proximos_cal = ($pdo_cal && $ciclo_id_prox > 0)
            ? sigae_calendario_fetch_proximos_eventos($pdo_cal, $ciclo_id_prox, date('Y-m-d'), 12)
            : [];
        $tipos_ev_labels = sigae_calendario_tipos_evento_etiquetas();
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Calendario escolar institucional</h3>
        <p>Ciclos, trimestres (periodos institucionales) y eventos por fecha. El PDF del calendario oficial, si lo tiene en el proyecto, es <strong>solo referencia visual</strong> para capturar o corregir fechas; el sistema <strong>no</strong> lo lee ni usa OCR.</p>
        <p class="notice" style="margin-top:12px;padding:12px 14px;border-radius:8px;"><strong>Plantilla 2025-2026 en borrador:</strong> las fechas son <strong>preliminares</strong> hasta validación con el calendario de la autoridad. No es una plantilla oficial cerrada. Todo lo insertado es <strong>editable</strong> aquí.</p>
        <p class="mini" style="margin-top:8px;color:var(--muted);">Este módulo es <strong>independiente</strong> de «Configurar periodos» por escuela (evaluación, boleta, asistencias). No está enlazado aún a asistencia, rezago, documentos ni expediente. Clave anti-duplicados: <code>(ciclo_id, fecha)</code> por evento.</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg_cal ?: 'Operación realizada.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg_cal ?: 'No se pudo completar la operación.') ?></div><?php endif; ?>
      <?php if (!$pdo_cal): ?>
        <div class="notice" style="margin-top:16px;">No hay conexión a MySQL.</div>
      <?php else: ?>
        <div class="form-card" style="margin-top:18px;">
          <h4 style="margin-top:0;">Estado hoy y próximos eventos</h4>
          <ul class="mini" style="margin:0;padding-left:20px;line-height:1.6;">
            <li><strong>Ciclo activo (o por rango de fechas hoy):</strong> <?php
              if ($ciclo_activo) {
                  echo h((string)($ciclo_activo['nombre'] ?? '')) . ' · ' . h((string)($ciclo_activo['fecha_inicio'] ?? '')) . ' — ' . h((string)($ciclo_activo['fecha_fin'] ?? '')) . ' · estado: ' . h((string)($ciclo_activo['estado'] ?? ''));
              } else {
                  echo '— (defina un ciclo y márchelo como activo)';
              }
            ?></li>
            <li><strong>Trimestre actual</strong> (según ciclo activo y hoy): <?php
              if ($trim_hoy) {
                  echo h((string)($trim_hoy['nombre'] ?? '')) . ' (n.º ' . (int)($trim_hoy['numero_periodo'] ?? 0) . ') · ' . h((string)($trim_hoy['fecha_inicio'] ?? '')) . ' — ' . h((string)($trim_hoy['fecha_fin'] ?? ''));
              } else {
                  echo '— (registre periodos institucionales en el ciclo activo)';
              }
            ?></li>
            <li><strong>Hoy <?= h(date('Y-m-d')) ?> es día hábil:</strong> <?= $hoy_habil ? '<span style="color:#15803d;">Sí</span>' : '<span style="color:#b91c1c;">No</span>' ?> <span class="mini" style="color:var(--muted);">(ciclo activo, evento del día si existe, lun–vie / fin de semana).</span></li>
          </ul>
          <p class="mini" style="margin:14px 0 8px;color:var(--muted);">Próximos eventos (ciclo <?= $ciclo_id_prox > 0 ? (int)$ciclo_id_prox : '—' ?>; desde hoy):</p>
          <div class="table-wrap" style="margin-top:0;">
            <table>
              <thead>
                <tr><th>Fecha</th><th>Tipo</th><th>Descripción</th></tr>
              </thead>
              <tbody>
                <?php if (!$proximos_cal): ?>
                  <tr><td colspan="3" class="mini">Sin eventos futuros o sin ciclo para listar.</td></tr>
                <?php else: ?>
                  <?php foreach ($proximos_cal as $px): ?>
                    <tr>
                      <td><?= h((string)($px['fecha'] ?? '')) ?></td>
                      <td><?= h((string)($px['tipo'] ?? '')) ?></td>
                      <td><?= h((string)($px['descripcion'] ?? '')) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

        <div class="form-card" style="margin-top:18px;">
          <h4 style="margin-top:0;">Carga inicial 2025-2026 (plantilla preliminar)</h4>
          <p class="mini" style="margin:0 0 12px;color:var(--muted);">Ciclo <strong>2025-2026</strong> (1 sep 2025 – 15 jul 2026) y tres trimestres solo si faltan; eventos de ejemplo solo en fechas libres. Revise y corrija después. Puede ajustar también <code>sigae_calendario_plantilla_2025_2026_eventos_clave()</code> en código antes de cargar en otra base.</p>
          <div class="header-actions" style="flex-wrap:wrap;gap:10px;">
            <form method="post" style="margin:0;">
              <input type="hidden" name="action" value="admin_cal_plantilla_ciclo_trimestres_2026">
              <button type="submit" class="btn">Crear ciclo y 3 trimestres (2025-2026)</button>
            </form>
            <form method="post" style="margin:0;">
              <input type="hidden" name="action" value="admin_cal_cargar_base_2026">
              <button type="submit" class="btn secondary">Cargar base calendario 2025-2026</button>
            </form>
          </div>
          <p class="mini" style="margin:12px 0 0;color:var(--muted);">No sustituyen al calendario oficial hasta su validación manual.</p>
        </div>

        <div class="form-card" style="margin-top:18px;">
          <h4 style="margin-top:0;">Nuevo ciclo escolar</h4>
          <form method="post">
            <input type="hidden" name="action" value="admin_cal_ciclo_crear">
            <div class="form-grid">
              <div class="field" style="grid-column:1/-1;"><label>Nombre</label><input name="nombre" placeholder="Ej. 2025-2026" required maxlength="255"></div>
              <div class="field"><label>Inicio</label><input type="date" name="fecha_inicio" required></div>
              <div class="field"><label>Fin</label><input type="date" name="fecha_fin" required></div>
              <div class="field"><label>Estado</label>
                <select name="estado">
                  <option value="proximo" selected>Próximo</option>
                  <option value="activo">Activo</option>
                  <option value="cerrado">Cerrado</option>
                </select>
              </div>
            </div>
            <div class="header-actions"><button class="btn" type="submit">Registrar ciclo</button></div>
          </form>
        </div>

        <div class="table-wrap" style="margin-top:22px;">
          <h4 style="margin:0 0 10px;">Ciclos registrados</h4>
          <table>
            <thead>
              <tr><th>Nombre</th><th>Inicio</th><th>Fin</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody>
              <?php if (!$ciclos_cal): ?>
                <tr><td colspan="5" class="mini">Aún no hay ciclos.</td></tr>
              <?php else: ?>
                <?php foreach ($ciclos_cal as $cc): ?>
                  <tr>
                    <td><strong><?= h((string)($cc['nombre'] ?? '')) ?></strong></td>
                    <td><?= h((string)($cc['fecha_inicio'] ?? '')) ?></td>
                    <td><?= h((string)($cc['fecha_fin'] ?? '')) ?></td>
                    <td><?= h((string)($cc['estado'] ?? '')) ?></td>
                    <td class="quick">
                      <?php if ((string)($cc['estado'] ?? '') !== 'activo'): ?>
                        <form method="post" style="display:inline;margin:0;">
                          <input type="hidden" name="action" value="admin_cal_ciclo_activar">
                          <input type="hidden" name="ciclo_id" value="<?= (int)($cc['id'] ?? 0) ?>">
                          <button type="submit" class="btn secondary btn-auto a1" style="cursor:pointer;">Marcar activo</button>
                        </form>
                      <?php else: ?>
                        <span class="mini">Activo</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($ciclos_cal): ?>
        <div class="form-card" style="margin-top:22px;">
          <h4 style="margin-top:0;">Nuevo trimestre / periodo institucional</h4>
          <form method="post">
            <input type="hidden" name="action" value="admin_cal_periodo_crear">
            <div class="form-grid">
              <div class="field" style="grid-column:1/-1;">
                <label>Ciclo</label>
                <select name="ciclo_id" required>
                  <?php foreach ($ciclos_cal as $cc): ?>
                    <option value="<?= (int)($cc['id'] ?? 0) ?>"<?= $sel_ciclo === (int)($cc['id'] ?? 0) ? ' selected' : '' ?>><?= h((string)($cc['nombre'] ?? '')) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field" style="grid-column:1/-1;"><label>Nombre del periodo</label><input name="nombre" placeholder="Ej. Primer trimestre" required maxlength="255"></div>
              <div class="field"><label>N.º periodo (1–12)</label><input type="number" name="numero_periodo" min="1" max="12" value="1" required></div>
              <div class="field"><label>Inicio</label><input type="date" name="fecha_inicio" required></div>
              <div class="field"><label>Fin</label><input type="date" name="fecha_fin" required></div>
              <div class="field"><label>Estado</label>
                <select name="estado">
                  <option value="proximo" selected>Próximo</option>
                  <option value="activo">Activo</option>
                  <option value="cerrado">Cerrado</option>
                </select>
              </div>
            </div>
            <div class="header-actions"><button class="btn" type="submit">Registrar periodo</button></div>
          </form>
        </div>
        <?php else: ?>
        <div class="notice" style="margin-top:18px;">Registre al menos un ciclo para trimestres y eventos.</div>
        <?php endif; ?>

        <div class="table-wrap" style="margin-top:18px;">
          <h4 style="margin:0 0 10px;">Periodos del ciclo seleccionado</h4>
          <?php if ($ciclos_cal): ?>
          <p class="mini" style="margin:0 0 10px;">Ver ciclo:
            <?php
              $sep_cal = '';
              foreach ($ciclos_cal as $cc) {
                  echo $sep_cal;
                  $sep_cal = ' · ';
                  echo '<a href="' . h($sigae_app_file) . '?page=admin_calendario_escolar&amp;ciclo_id=' . (int)($cc['id'] ?? 0) . '">' . h((string)($cc['nombre'] ?? '')) . '</a>';
              }
            ?>
          </p>
          <?php endif; ?>
          <table>
            <thead>
              <tr><th>N.º</th><th>Nombre</th><th>Inicio</th><th>Fin</th><th>Estado</th></tr>
            </thead>
            <tbody>
              <?php if (!$periodos_cal): ?>
                <tr><td colspan="5" class="mini">No hay periodos para este ciclo.</td></tr>
              <?php else: ?>
                <?php foreach ($periodos_cal as $pp): ?>
                  <tr>
                    <td><?= (int)($pp['numero_periodo'] ?? 0) ?></td>
                    <td><?= h((string)($pp['nombre'] ?? '')) ?></td>
                    <td><?= h((string)($pp['fecha_inicio'] ?? '')) ?></td>
                    <td><?= h((string)($pp['fecha_fin'] ?? '')) ?></td>
                    <td><?= h((string)($pp['estado'] ?? '')) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if ($ciclos_cal): ?>
        <div class="form-card" style="margin-top:22px;">
          <h4 style="margin-top:0;">Evento en calendario</h4>
          <p class="mini" style="margin:0 0 12px;color:var(--muted);">Una fila por fecha y ciclo. Tipos mínimos: inicio/fin ciclo, vacaciones, suspensión, CTE, evaluación, hábil; también festivo, inhábil, día lectivo, otro.</p>
          <form method="post">
            <input type="hidden" name="action" value="admin_cal_evento_guardar">
            <div class="form-grid">
              <div class="field" style="grid-column:1/-1;">
                <label>Ciclo</label>
                <select name="ciclo_id" required>
                  <?php foreach ($ciclos_cal as $cc): ?>
                    <option value="<?= (int)($cc['id'] ?? 0) ?>"<?= $sel_ciclo === (int)($cc['id'] ?? 0) ? ' selected' : '' ?>><?= h((string)($cc['nombre'] ?? '')) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field"><label>Fecha</label><input type="date" name="fecha" required value="<?= h(date('Y-m-d')) ?>"></div>
              <div class="field"><label>Tipo</label>
                <select name="tipo">
                  <?php foreach (sigae_calendario_tipos_evento() as $tk): ?>
                    <option value="<?= h($tk) ?>"><?= h($tipos_ev_labels[$tk] ?? $tk) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field" style="grid-column:1/-1;"><label>Descripción (opcional)</label><input name="descripcion" maxlength="512" placeholder="Motivo o nota"></div>
            </div>
            <div class="header-actions"><button class="btn" type="submit">Guardar / actualizar evento</button></div>
          </form>
        </div>
        <?php endif; ?>

        <div class="table-wrap" style="margin-top:18px;">
          <h4 style="margin:0 0 10px;">Eventos del ciclo (<?= (int)$sel_ciclo ?>)</h4>
          <table>
            <thead>
              <tr><th>Fecha</th><th>Tipo</th><th>Descripción</th><th></th></tr>
            </thead>
            <tbody>
              <?php if (!$eventos_cal): ?>
                <tr><td colspan="4" class="mini">Sin eventos registrados.</td></tr>
              <?php else: ?>
                <?php foreach ($eventos_cal as $ev): ?>
                  <tr>
                    <td><?= h((string)($ev['fecha'] ?? '')) ?></td>
                    <td><?= h((string)($ev['tipo'] ?? '')) ?></td>
                    <td><?= h((string)($ev['descripcion'] ?? '')) ?></td>
                    <td class="quick">
                      <form method="post" style="display:inline;margin:0;" onsubmit="return confirm('¿Eliminar este evento?');">
                        <input type="hidden" name="action" value="admin_cal_evento_eliminar">
                        <input type="hidden" name="evento_id" value="<?= (int)($ev['id'] ?? 0) ?>">
                        <input type="hidden" name="ciclo_id_redirect" value="<?= (int)$sel_ciclo ?>">
                        <button type="submit" class="btn secondary btn-auto a2" style="cursor:pointer;color:#b91c1c;">Eliminar</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="<?= h($sigae_app_file) ?>?page=admin">← Volver a Administración</a>
      </div>

    <?php elseif ($page === 'admin_escuelas'): ?>
      <?php
        require_login();
        $rows = admin_fetch_escuelas();
        $msg_es = (string)($_GET['msg'] ?? '');
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Escuelas</h3>
        <p>Escuelas registradas. Use las acciones para trabajar con cada una.</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg_es ?: 'Operación realizada.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg_es ?: 'No se pudo completar la operación.') ?></div><?php endif; ?>
      <?php if (!$rows): ?>
        <div class="notice">No se pudieron listar escuelas. Verifique conexión a MySQL y estructura de la tabla.</div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Nombre corto</th>
                <th>Nombre completo</th>
                <th>CCT</th>
                <th>Clave</th>
                <th style="text-align:right;">Alumnos</th>
                <th>Acciones</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
                <?php
                  $eid = (int)($r['id'] ?? 0);
                  $ecode = (string)($r['code'] ?? '');
                  $nomCorto = trim((string)($r['nombre'] ?? ''));
                  $nomLargo = trim((string)($r['nombre_completo'] ?? ''));
                  $cctV = trim((string)($r['cct_plantel'] ?? ''));
                  $claveV = trim((string)($r['clave'] ?? $ecode));
                  $nAlu = (int)($r['total_alumnos'] ?? 0);
                ?>
                <tr>
                  <td><strong><?= h($nomCorto !== '' ? $nomCorto : '—') ?></strong></td>
                  <td style="max-width:280px;font-size:13px;color:var(--muted);"><?= h($nomLargo !== '' ? $nomLargo : '—') ?></td>
                  <td style="font-size:13px;white-space:nowrap;"><?= h($cctV !== '' ? $cctV : '—') ?></td>
                  <td><code style="font-size:13px;"><?= h($claveV !== '' ? $claveV : '—') ?></code></td>
                  <td style="text-align:right;font-variant-numeric:tabular-nums;"><?= (int)$nAlu ?></td>
                  <td class="quick">
                    <?php if ($ecode !== '' && isset($escuelas_sigae[$ecode])): ?>
                      <form method="post" style="display:inline-block;margin:0;">
                        <input type="hidden" name="action" value="select_escuela">
                        <input type="hidden" name="escuela" value="<?= h($ecode) ?>">
                        <input type="hidden" name="redirect_to" value="admin_escuelas">
                        <button class="a1" type="submit" style="cursor:pointer;">Seleccionar</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($eid > 0): ?>
                      <a class="a1" href="index.php?page=admin_escuela_editar&escuela_id=<?= (int)$eid ?>">Editar</a>
                      <form method="post" style="display:inline-block;margin:0;" onsubmit="return confirm('¿Eliminar esta escuela? Solo es posible si no tiene grupos.');">
                        <input type="hidden" name="action" value="admin_escuela_eliminar">
                        <input type="hidden" name="escuela_id" value="<?= (int)$eid ?>">
                        <button class="a2" type="submit" style="cursor:pointer;color:#b91c1c;">Eliminar</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=admin">← Volver a Administración</a>
      </div>

    <?php elseif ($page === 'admin_grupos'): ?>
      <?php
        require_login();
        $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        // ADMIN: SE LISTAN GRUPOS
        $rows = $esc !== '' ? admin_fetch_grupos($esc) : [];
        $msg = (string)($_GET['msg'] ?? '');
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Grupos</h3>
        <p>Grupos de la escuela activa. Puede dar de alta un grupo nuevo o gestionar los existentes desde la tabla.</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg ?: 'Operación realizada.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg ?: 'No se pudo completar la operación.') ?></div><?php endif; ?>
      <div class="header-actions" style="margin-top:16px; justify-content:center; flex-wrap:wrap;">
        <a class="btn" href="#sigae-admin-nuevo-grupo" style="width:auto; min-width:220px; text-decoration:none; display:inline-flex; align-items:center; justify-content:center;">+ Agregar grupo</a>
      </div>
      <div class="form-card" id="sigae-admin-nuevo-grupo" style="margin-top:18px; scroll-margin-top:24px;">
        <h4 style="margin-top:0;">Registrar nuevo grupo</h4>
        <p class="mini" style="margin:0 0 14px; color:var(--muted);">Complete grado y grupo (y turno si aplica). El grupo aparecerá en la tabla al guardar.</p>
        <?php // ADMIN: SE CREA GRUPO (formulario) ?>
        <form method="post">
          <input type="hidden" name="action" value="admin_grupo_crear">
          <div class="form-grid">
            <div class="field"><label>Grado</label><input name="grado" placeholder="Ej. 1" required></div>
            <div class="field"><label>Grupo</label><input name="grupo" placeholder="Ej. A" required></div>
          </div>
          <div class="field"><label>Turno (opcional)</label><input name="turno" placeholder="Matutino / Vespertino"></div>
          <div class="header-actions">
            <button class="btn" type="submit">Agregar grupo</button>
            <a class="btn secondary" href="index.php?page=admin">Volver a Administración</a>
          </div>
        </form>
      </div>
      <div class="table-wrap" style="margin-top:22px;">
        <table>
          <thead>
            <tr>
              <th>Grado</th>
              <th>Grupo</th>
              <th>Total de alumnos</th>
              <th style="min-width:200px;">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
                $gdel_id = (int)($r['id'] ?? 0);
                $gdel_n = $gdel_id > 0 && $esc !== '' ? admin_count_alumnos_in_grupo($gdel_id, $esc) : -1;
                $gdel_blocked = ($gdel_n > 0);
              ?>
              <tr>
                <td><?= h($r['grado'] ?? '') ?></td>
                <td><strong><?= h($r['grupo'] ?? '') ?></strong></td>
                <td><?= $gdel_n >= 0 ? (int)$gdel_n : '—' ?></td>
                <td class="quick" style="vertical-align:top;">
                  <?php if ($gdel_id <= 0): ?>
                    <span class="mini">—</span>
                  <?php else: ?>
                    <div style="display:flex; flex-direction:column; align-items:flex-start; gap:10px; max-width:280px;">
                      <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                        <a class="a1" href="index.php?page=admin_alumnos&grupo_id=<?= (int)$gdel_id ?>">Ver alumnos</a>
                        <a class="a1" href="index.php?page=admin_grupo_editar&grupo_id=<?= (int)$gdel_id ?>">Editar</a>
                      </div>
                      <?php if ($gdel_blocked): ?>
                        <button type="button" class="btn secondary" disabled style="opacity:.55; cursor:not-allowed; width:auto; padding:8px 14px; font-size:13px;" title="Este grupo tiene alumnos asignados">Eliminar</button>
                        <p class="mini" style="margin:0; color:#92400e; line-height:1.45;">
                          Vacía primero el grupo para poder eliminarlo<?= $gdel_n >= 0 ? ' (' . (int)$gdel_n . ' alumno' . ((int)$gdel_n !== 1 ? 's' : '') . ').' : '.' ?>
                        </p>
                      <?php else: ?>
                        <form method="post" style="margin:0;" onsubmit="return confirm('¿Eliminar permanentemente este grupo vacío? Esta acción no se puede deshacer.');">
                          <input type="hidden" name="action" value="admin_grupo_eliminar">
                          <input type="hidden" name="grupo_id" value="<?= h((string)$gdel_id) ?>">
                          <button class="btn secondary" type="submit" style="width:auto; padding:8px 14px; font-size:13px; color:#b91c1c; border-color:#fecaca; background:#fff5f5;">Eliminar</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=admin">← Volver a Administración</a>
      </div>

    <?php elseif ($page === 'admin_alumnos'): ?>
      <?php
        require_login();
        $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $grupos = $esc !== '' ? admin_fetch_grupos($esc) : [];
        $gid = isset($_GET['grupo_id']) && $_GET['grupo_id'] !== '' ? (int)$_GET['grupo_id'] : null;
        $q = trim((string)($_GET['q'] ?? ''));
        // ADMIN: SE LISTAN ALUMNOS
        $rows = $esc !== '' ? admin_fetch_alumnos($esc, $gid, $q) : [];
        $msg = (string)($_GET['msg'] ?? '');
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Alumnos</h3>
        <p>Alta de alumnos, fotografía en la lista, número de lista y nombre. Use las acciones de cada fila para editar, cambiar de grupo, dar de baja o eliminar.</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg ?: 'Operación realizada.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg ?: 'No se pudo completar la operación.') ?></div><?php endif; ?>

      <div class="form-card" style="margin-top:14px;">
        <h4 style="margin-top:0;">Agregar alumno</h4>
        <?php // ADMIN: SE CREA ALUMNO (formulario) ?>
        <form method="post">
          <input type="hidden" name="action" value="admin_alumno_crear">
          <div class="form-grid">
            <div class="field">
              <label>Grupo</label>
              <select name="grupo_id">
                <option value="">(Opcional) Sin grupo</option>
                <?php foreach ($grupos as $g): ?>
                  <option value="<?= h($g['id'] ?? '') ?>"><?= h(admin_grupo_label($g)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label>Número de lista (N.L.)</label><input name="numero_lista" placeholder="Ej. 12"></div>
          </div>
          <div class="field"><label>Nombre</label><input name="nombre" placeholder="APELLIDOS NOMBRE(S)" required></div>
          <div class="header-actions">
            <button class="btn" type="submit">Crear alumno</button>
            <a class="btn secondary" href="index.php?page=admin">Volver</a>
          </div>
        </form>
      </div>

      <div class="selector-box" style="max-width:none; margin-top:18px;">
        <form method="get">
          <input type="hidden" name="page" value="admin_alumnos">
          <div class="selector-grid" style="grid-template-columns:260px 1fr 220px; align-items:end;">
            <div class="field">
              <label>Filtrar por grupo</label>
              <select name="grupo_id">
                <option value="">Todos</option>
                <?php foreach ($grupos as $g): $opt = (string)($g['id'] ?? ''); ?>
                  <option value="<?= h($opt) ?>" <?= ($gid !== null && (string)$gid === $opt) ? 'selected' : '' ?>><?= h(admin_grupo_label($g)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field"><label>Búsqueda por nombre</label><input name="q" value="<?= h($q) ?>" placeholder="Escriba parte del nombre"></div>
            <div class="field"><button class="btn" type="submit">Aplicar filtro</button></div>
          </div>
        </form>
      </div>

      <?php if ($gid !== null): ?>
        <form id="sigae_bulk_alumnos_del" method="post" style="display:none" aria-hidden="true">
          <input type="hidden" name="action" value="admin_alumno_eliminar_varios">
          <input type="hidden" name="bulk_grupo_id" value="<?= (int)$gid ?>">
          <input type="hidden" name="ret_grupo_id" value="<?= (int)$gid ?>">
          <input type="hidden" name="ret_q" value="<?= h($q) ?>">
        </form>
        <div class="notice" style="margin-top:14px;">
          <strong>Acciones masivas en este grupo:</strong> marque alumnos con la casilla (la del encabezado <strong>Seleccionar todos</strong> marca o desmarca la lista completa) y use <strong>Eliminar seleccionados</strong> para vaciar el grupo más rápido. Luego podrá eliminar el grupo en Administración · Grupos si el total de alumnos queda en cero.
        </div>
        <div class="header-actions" style="margin-top:12px; flex-wrap:wrap; align-items:center;">
          <button type="submit" form="sigae_bulk_alumnos_del" class="btn secondary" style="color:#b91c1c; border-color:#fecaca; background:#fff5f5;" onclick="var c=document.querySelectorAll('.sigae-admin-alumno-chk:checked'); if(!c.length){alert('Seleccione al menos un alumno.');return false;} return confirm('¿Eliminar DEFINITIVAMENTE '+c.length+' alumno(s) de la base de datos? Esta acción no se puede deshacer.');">Eliminar seleccionados</button>
        </div>
      <?php endif; ?>

      <div class="table-wrap" style="margin-top:18px;">
        <table>
          <thead>
            <tr>
              <?php if ($gid !== null): ?>
                <th style="min-width:132px; text-align:left; vertical-align:middle;">
                  <label for="sigae_chk_all_alumnos" style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:700; font-size:12px; color:var(--text); margin:0;">
                    <input type="checkbox" id="sigae_chk_all_alumnos" title="Seleccionar todos" aria-label="Seleccionar todos" style="width:18px; height:18px; cursor:pointer; flex-shrink:0;">
                    <span>Seleccionar todos</span>
                  </label>
                </th>
              <?php endif; ?>
              <th>Foto</th>
              <th>N.L.</th>
              <th>Nombre</th>
              <th>Grupo</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
                $fotoRel = trim((string)($r['foto'] ?? ''));
                $fotoAbs = ($fotoRel !== '') ? admin_alumno_foto_abs_path($fotoRel) : null;
                $fotoOk = ($fotoAbs !== null && is_file($fotoAbs));
                $aidRow = (int)($r['id'] ?? 0);
                $gtxt = trim((string)($r['grado'] ?? '') . ' ' . ($r['grupo'] ?? ''));
                if ($gtxt === '') {
                    $gtxt = trim((string)($r['grupo_key'] ?? ''));
                }
                if ($gtxt === '') {
                    $gtxt = '—';
                }
              ?>
              <tr>
                <?php if ($gid !== null): ?>
                  <td style="text-align:center; vertical-align:middle;">
                    <?php if ($aidRow > 0): ?>
                      <input type="checkbox" class="sigae-admin-alumno-chk" name="alumno_ids[]" value="<?= (int)$aidRow ?>" form="sigae_bulk_alumnos_del" style="width:18px; height:18px; cursor:pointer;">
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
                <td style="min-width:130px;">
                  <?php if ($fotoOk): ?>
                    <img class="sigae-admin-foto-thumb" src="<?= h($fotoRel) ?>" alt="" width="48" height="48">
                  <?php else: ?>
                    <div class="avatar" style="width:44px;height:44px;font-size:13px;"><?= h(initials((string)($r['nombre'] ?? ''))) ?></div>
                  <?php endif; ?>
                  <?php if ($aidRow > 0): ?>
                    <div style="display:flex;flex-direction:column;gap:6px;margin-top:8px;align-items:stretch;">
                      <form method="post" enctype="multipart/form-data" style="margin:0;">
                        <input type="hidden" name="action" value="admin_alumno_foto">
                        <input type="hidden" name="alumno_id" value="<?= h((string)$aidRow) ?>">
                        <?php if ($gid !== null): ?><input type="hidden" name="ret_grupo_id" value="<?= h((string)$gid) ?>"><?php endif; ?>
                        <input type="hidden" name="ret_q" value="<?= h($q) ?>">
                        <input type="file" name="foto_archivo" id="sigae_foto_gal_<?= (int)$aidRow ?>" accept="image/jpeg,image/jpg,image/png,.jpg,.jpeg,.png" style="position:absolute;width:0.1px;height:0.1px;opacity:0;overflow:hidden;z-index:-1;" onchange="if(this.files.length)this.form.submit()">
                        <button type="button" class="a1" style="cursor:pointer;font-size:11px;padding:6px 8px;width:100%;box-sizing:border-box;" title="Elegir imagen desde la galería" onclick="document.getElementById('sigae_foto_gal_<?= (int)$aidRow ?>').click()">Galería</button>
                      </form>
                      <form method="post" enctype="multipart/form-data" style="margin:0;">
                        <input type="hidden" name="action" value="admin_alumno_foto">
                        <input type="hidden" name="alumno_id" value="<?= h((string)$aidRow) ?>">
                        <?php if ($gid !== null): ?><input type="hidden" name="ret_grupo_id" value="<?= h((string)$gid) ?>"><?php endif; ?>
                        <input type="hidden" name="ret_q" value="<?= h($q) ?>">
                        <input type="file" name="foto_archivo" id="sigae_foto_cam_<?= (int)$aidRow ?>" accept="image/*" capture="environment" style="position:absolute;width:0.1px;height:0.1px;opacity:0;overflow:hidden;z-index:-1;" onchange="if(this.files.length)this.form.submit()">
                        <button type="button" class="a1" style="cursor:pointer;font-size:11px;padding:6px 8px;width:100%;box-sizing:border-box;" title="Tomar foto con la cámara (si el dispositivo lo permite)" onclick="document.getElementById('sigae_foto_cam_<?= (int)$aidRow ?>').click()">Tomar foto</button>
                      </form>
                    </div>
                  <?php endif; ?>
                </td>
                <td><?= h($r['numero_lista'] ?? '') ?></td>
                <td><strong><?= h($r['nombre'] ?? '') ?></strong></td>
                <td><?= h($gtxt) ?></td>
                <td class="quick">
                  <a class="a1" href="index.php?page=admin_alumno_editar&alumno_id=<?= h($r['id'] ?? '') ?>">Editar</a>
                  <?php if ($aidRow > 0 && $grupos): ?>
                    <form method="post" style="display:inline-block;margin:0;vertical-align:middle;" onsubmit="return (function(s){if(!s||!s.value){alert('Elija un grupo.');return false;}return confirm('¿Asignar a este alumno el grupo seleccionado?');})(this.querySelector('select'));">
                      <input type="hidden" name="action" value="admin_alumno_asignar_grupo">
                      <input type="hidden" name="alumno_id" value="<?= (int)$aidRow ?>">
                      <?php if ($gid !== null): ?><input type="hidden" name="ret_grupo_id" value="<?= h((string)$gid) ?>"><?php endif; ?>
                      <input type="hidden" name="ret_q" value="<?= h($q) ?>">
                      <select name="grupo_id" style="max-width:140px;font-size:12px;">
                        <?php foreach ($grupos as $gop): $gopId = (int)($gop['id'] ?? 0); ?>
                          <option value="<?= h($gop['id'] ?? '') ?>" <?= ($gopId > 0 && $gopId === (int)($r['grupo_id'] ?? 0)) ? 'selected' : '' ?>><?= h(admin_grupo_label($gop)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button class="a1" type="submit" style="cursor:pointer;font-size:12px;">Agregar a grupo</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" style="display:inline-block; margin:0;">
                    <input type="hidden" name="action" value="admin_alumno_desactivar">
                    <input type="hidden" name="alumno_id" value="<?= h($r['id'] ?? '') ?>">
                    <?php if ($gid !== null): ?><input type="hidden" name="ret_grupo_id" value="<?= h((string)$gid) ?>"><?php endif; ?>
                    <input type="hidden" name="ret_q" value="<?= h($q) ?>">
                    <button class="a2" style="cursor:pointer;" type="submit" onclick="return confirm('¿Dar de baja a este alumno? Es una baja lógica (campo activo/estatus); no se borra el registro.');">Dar de baja</button>
                  </form>
                  <form method="post" style="display:inline-block; margin:0;">
                    <input type="hidden" name="action" value="admin_alumno_eliminar">
                    <input type="hidden" name="alumno_id" value="<?= h($r['id'] ?? '') ?>">
                    <?php if ($gid !== null): ?><input type="hidden" name="ret_grupo_id" value="<?= h((string)$gid) ?>"><?php endif; ?>
                    <input type="hidden" name="ret_q" value="<?= h($q) ?>">
                    <button class="a2" style="cursor:pointer;color:#b91c1c;" type="submit" onclick="return confirm('¿ELIMINAR PERMANENTEMENTE este alumno de la base de datos? Esta acción no se puede deshacer.');">Eliminar</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($gid !== null): ?>
        <script>
        (function () {
          var m = document.getElementById('sigae_chk_all_alumnos');
          if (!m) return;
          m.addEventListener('change', function () {
            var on = m.checked;
            document.querySelectorAll('.sigae-admin-alumno-chk').forEach(function (c) { c.checked = on; });
          });
        })();
        </script>
      <?php endif; ?>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=admin">← Volver a Administración</a>
      </div>

    <?php elseif ($page === 'admin_alumno_editar'): ?>
      <?php
        require_login();
        $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $aid = isset($_GET['alumno_id']) ? (int)$_GET['alumno_id'] : 0;
        $pdo = sigae_pdo();
        $row = null;
        if ($pdo && $aid > 0) {
            $cols = admin_db_cols('alumnos');
            $colId = admin_pick_col($cols, ['id','alumno_id']);
            $colNombre = admin_pick_col($cols, ['nombre', 'nombre_completo', 'apellidos_nombre', 'alumno']);
            $colNL = admin_pick_col($cols, ['numero_lista', 'nl', 'no_lista', 'num_lista', 'lista']);
            $colCurp = admin_pick_col($cols, ['curp']);
            $colMat = admin_pick_col($cols, ['matricula', 'codigo_alumno', 'codigo_alumno_app', 'matrícula']);
            if ($colId) {
                $sel = ["`{$colId}` AS id"];
                if ($colNombre) $sel[] = "`{$colNombre}` AS nombre";
                if ($colNL) $sel[] = "`{$colNL}` AS numero_lista";
                if ($colCurp) $sel[] = "`{$colCurp}` AS curp";
                if ($colMat) $sel[] = "`{$colMat}` AS matricula";
                $st = $pdo->prepare("SELECT " . implode(', ', $sel) . " FROM `alumnos` WHERE `{$colId}` = :id LIMIT 1");
                $st->execute([':id' => $aid]);
                $row = $st->fetch();
            }
        }
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Editar alumno</h3>
        <p>Actualice el <strong>nombre</strong> y el <strong>número de lista</strong>. La <strong>fotografía</strong> se sube desde la lista de <strong>Alumnos</strong>.</p>
      </div>
      <?php if (!$row): ?>
        <div class="notice">No se encontró el alumno.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="index.php?page=admin_alumnos">← Volver</a></div>
      <?php else: ?>
        <div class="form-card">
          <?php // ADMIN: SE EDITA ALUMNO (formulario) ?>
          <form method="post">
            <input type="hidden" name="action" value="admin_alumno_editar">
            <input type="hidden" name="alumno_id" value="<?= h($row['id'] ?? '') ?>">
            <div class="field"><label>Número de lista (N.L.)</label><input name="numero_lista" value="<?= h($row['numero_lista'] ?? '') ?>" placeholder="Ej. 12"></div>
            <div class="field"><label>Nombre</label><input name="nombre" value="<?= h($row['nombre'] ?? '') ?>" required></div>
            <div class="header-actions">
              <button class="btn" type="submit">Guardar cambios</button>
              <a class="btn secondary" href="index.php?page=admin_alumnos">Volver</a>
            </div>
          </form>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'admin_escuela_editar'): ?>
      <?php
        require_login();
        $eid_get = isset($_GET['escuela_id']) ? (int)$_GET['escuela_id'] : 0;
        $row_e = $eid_get > 0 ? admin_get_escuela_by_id($eid_get) : null;
        $msg_ee = (string)($_GET['msg'] ?? '');
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Editar escuela</h3>
        <p>Nombre corto, denominación completa y CCT SEP del plantel (para encabezados y PDF).</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg_ee ?: 'Cambios guardados.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg_ee ?: 'No se pudo guardar.') ?></div><?php endif; ?>
      <?php if (!$row_e): ?>
        <div class="notice">Escuela no encontrada.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="index.php?page=admin_escuelas">← Volver</a></div>
      <?php else: ?>
        <div class="form-card">
          <form method="post">
            <input type="hidden" name="action" value="admin_escuela_guardar">
            <input type="hidden" name="escuela_id" value="<?= (int)($row_e['id'] ?? 0) ?>">
            <div class="field"><label>Nombre</label><input name="nombre" value="<?= h($row_e['nombre'] ?? '') ?>" required></div>
            <div class="field"><label>Nombre completo del plantel</label><input name="nombre_completo" value="<?= h($row_e['nombre_completo'] ?? '') ?>" placeholder="Ej. Escuela Secundaria Federal…"></div>
            <div class="field"><label>CCT (SEP)</label><input name="cct_plantel" value="<?= h($row_e['cct_plantel'] ?? '') ?>" placeholder="Ej. 14DES0148L" maxlength="32" autocomplete="off"></div>
            <div class="header-actions">
              <button class="btn" type="submit">Guardar</button>
              <a class="btn secondary" href="index.php?page=admin_escuelas">Volver</a>
            </div>
          </form>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'admin_grupo_editar'): ?>
      <?php
        require_login();
        $esc_ge = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $gid_ge = isset($_GET['grupo_id']) ? (int)$_GET['grupo_id'] : 0;
        $row_g = null;
        if ($esc_ge !== '' && $gid_ge > 0) {
            foreach (admin_fetch_grupos($esc_ge) as $gg) {
                if ((int)($gg['id'] ?? 0) === $gid_ge) {
                    $row_g = $gg;
                    break;
                }
            }
        }
        $msg_ge = (string)($_GET['msg'] ?? '');
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Editar grupo</h3>
        <p>Ajuste grado, grupo y turno. Evite duplicar una combinación que ya exista.</p>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="success"><?= h($msg_ge ?: 'Cambios guardados.') ?></div><?php endif; ?>
      <?php if (isset($_GET['err'])): ?><div class="error"><?= h($msg_ge ?: 'No se pudo guardar.') ?></div><?php endif; ?>
      <?php if (!$row_g): ?>
        <div class="notice">Grupo no encontrado en la escuela activa.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="index.php?page=admin_grupos">← Volver</a></div>
      <?php else: ?>
        <div class="form-card">
          <form method="post">
            <input type="hidden" name="action" value="admin_grupo_actualizar">
            <input type="hidden" name="grupo_id" value="<?= (int)$gid_ge ?>">
            <div class="form-grid">
              <div class="field"><label>Grado</label><input name="grado" value="<?= h($row_g['grado'] ?? '') ?>" required></div>
              <div class="field"><label>Grupo</label><input name="grupo" value="<?= h($row_g['grupo'] ?? '') ?>" required></div>
            </div>
            <div class="field"><label>Turno (opcional)</label><input name="turno" value="<?= h($row_g['turno'] ?? '') ?>" placeholder="Matutino / Vespertino"></div>
            <div class="header-actions">
              <button class="btn" type="submit">Guardar</button>
              <a class="btn secondary" href="index.php?page=admin_grupos">Volver</a>
            </div>
          </form>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'admin_importar_alumnos'): ?>
      <?php
        require_login();
        $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $grupos = $esc !== '' ? admin_fetch_grupos($esc) : [];
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Administración · Importar alumnos (CSV)</h3>
        <p>Primero elija el <strong>grupo de destino</strong>. El archivo debe tener solo dos columnas con encabezados <strong>numero_lista</strong> y <strong>nombre</strong> (sin escuela, grado, matrícula ni CURP).</p>
      </div>
      <?php
        $err_imp = (string)($_GET['err'] ?? '');
        if ($err_imp !== ''): ?>
        <div class="error"><?php
          if ($err_imp === 'grupo') {
              echo 'Debe seleccionar un grupo de destino.';
          } elseif ($err_imp === 'cols') {
              echo 'El CSV debe tener solo dos columnas en la primera fila, con encabezados exactos numero_lista y nombre (sin columnas extra ni repetidas).';
          } else {
              echo 'No se pudo importar. Verifique archivo, formato y conexión.';
          }
        ?></div>
      <?php endif; ?>
      <div class="form-card">
        <?php // ADMIN: SE IMPORTA CSV (formulario) ?>
        <form method="post" enctype="multipart/form-data" id="sigae_form_importar_csv">
          <input type="hidden" name="action" value="admin_importar_csv">
          <div class="field">
            <label for="sigae_import_grupo_id"><strong>Grupo destino</strong> (obligatorio antes de importar)</label>
            <select name="grupo_id" id="sigae_import_grupo_id" required>
              <option value="">— Elija el grupo donde se cargará la lista —</option>
              <?php foreach ($grupos as $g): ?>
                <option value="<?= h($g['id'] ?? '') ?>"><?= h(admin_grupo_label($g)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field" style="margin-top:16px;">
            <span class="mini" style="display:block;margin-bottom:8px;color:var(--muted);">Plantilla con solo numero_lista y nombre (sin escuela, grado, grupo, CURP ni matrícula).</span>
            <a class="btn secondary" href="<?= h($sigae_app_file) ?>?page=admin_importar_alumnos&amp;download=plantilla" style="display:inline-flex;width:auto;padding:10px 16px;">Descargar formato CSV</a>
          </div>
          <div class="field" style="margin-top:20px;">
            <label for="sigae_csv_import_file"><strong>Archivo CSV</strong></label>
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:6px;">
              <input type="file" name="archivo" id="sigae_csv_import_file" accept=".csv,text/csv" required style="position:absolute;width:0.1px;height:0.1px;opacity:0;overflow:hidden;z-index:-1;">
              <label for="sigae_csv_import_file" class="btn secondary" style="cursor:pointer;margin:0;display:inline-flex;">Seleccionar archivo CSV</label>
              <span id="sigae_csv_filename" class="mini" style="color:var(--muted);">Ningún archivo seleccionado</span>
            </div>
          </div>
          <div class="header-actions" style="margin-top:20px;">
            <button class="btn" type="submit">Importar lista</button>
            <a class="btn secondary" href="<?= h($sigae_app_file) ?>?page=admin">Volver</a>
          </div>
        </form>
        <script>
        (function () {
          var f = document.getElementById('sigae_csv_import_file');
          var n = document.getElementById('sigae_csv_filename');
          if (f && n) {
            f.addEventListener('change', function () {
              n.textContent = (f.files && f.files.length) ? f.files[0].name : 'Ningún archivo seleccionado';
            });
          }
        })();
        </script>
      </div>

    <?php elseif ($page === 'selector'): ?>
      <?php
        require_login();
        $esc_sel = (string)($_SESSION['escuela_seleccionada'] ?? '');
        // SELECTOR: grupos = filas reales de MySQL (admin_fetch_grupos); grado+grupo enlazados vía un solo desplegable
        $rows_db = $esc_sel !== '' ? admin_fetch_grupos($esc_sel) : [];
        // Una fila por grado|grupo (escuela activa ya filtrada en admin_fetch_grupos); si hay duplicados en BD, se conserva el id de grupo menor.
        $rows_by_combo = [];
        foreach ($rows_db as $_gr) {
          $gd = trim((string)($_gr['grado'] ?? ''));
          $gp = trim((string)($_gr['grupo'] ?? ''));
          if ($gd === '' || $gp === '') {
            continue;
          }
          $key = $gd . '|' . $gp;
          $rid = isset($_gr['id']) ? (int)$_gr['id'] : 0;
          if (!isset($rows_by_combo[$key])) {
            $rows_by_combo[$key] = $_gr;
          } else {
            $exist = $rows_by_combo[$key];
            $eid = isset($exist['id']) ? (int)$exist['id'] : PHP_INT_MAX;
            if ($rid > 0 && ($eid === 0 || $rid < $eid)) {
              $rows_by_combo[$key] = $_gr;
            }
          }
        }
        $rows_ok = array_values($rows_by_combo);
        usort($rows_ok, function ($a, $b) {
          $ga = (int)preg_replace('/\D+/', '', (string)($a['grado'] ?? ''));
          $gb = (int)preg_replace('/\D+/', '', (string)($b['grado'] ?? ''));
          if ($ga !== $gb) {
            return $ga <=> $gb;
          }
          return strcmp((string)($a['grupo'] ?? ''), (string)($b['grupo'] ?? ''));
        });
        $ctx_grado = trim((string)$grado);
        $ctx_grupo = trim((string)$grupo);
        $combo_match = false;
        foreach ($rows_ok as $_gr) {
          if (trim((string)($_gr['grado'] ?? '')) === $ctx_grado && trim((string)($_gr['grupo'] ?? '')) === $ctx_grupo) {
            $combo_match = true;
            break;
          }
        }
        if (!$combo_match && $rows_ok) {
          $ctx_grado = trim((string)($rows_ok[0]['grado'] ?? ''));
          $ctx_grupo = trim((string)($rows_ok[0]['grupo'] ?? ''));
        }
        // Materias desde tabla materias (sin opción única fija)
        $materias_rows = $esc_sel !== '' ? selector_fetch_materias($esc_sel) : [];
        if (!$materias_rows) {
          $materias_rows = selector_fetch_materias('');
        }
        $materia_nombres = [];
        foreach ($materias_rows as $mr) {
          $nm = trim((string)($mr['nombre'] ?? ''));
          if ($nm !== '' && !in_array($nm, $materia_nombres, true)) {
            $materia_nombres[] = $nm;
          }
        }
        $ctx_materia = trim((string)$materia);
        if ($ctx_materia !== '' && !in_array($ctx_materia, $materia_nombres, true) && $materia_nombres) {
          $ctx_materia = $materia_nombres[0];
        }
      ?>
      <?php if ($module === 'planeacion'): ?>
        <?php
          $esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
          $drive_map = [
            '88' => 'https://drive.google.com/drive/folders/1IyMif_J1bwWdFCXy6edfYGhV28VNsBS3',
            '142' => 'https://drive.google.com/drive/folders/1xCU3sMlRnS2T1hzuu39n_vdAqzyLtc5_',
            '145' => 'https://drive.google.com/drive/folders/1qtvUJ4a65PnIiOODi6qSBJeSfx3h8i9C',
          ];
          $drive_url = $drive_map[$esc] ?? '';
          $ia_url = 'https://chatgpt.com/g/g-69ce139948008191b15e1042e9c1900e-planeador-escolar-en-word';
        ?>
        <div class="welcome-box" style="padding-bottom:0;">
          <h3>Planeación</h3>
          <p>Organiza planeaciones docentes, archivos y enlaces por grado, grupo y materia.</p>
        </div>

        <div class="grid">
          <?php if ($drive_url !== ''): ?>
            <a href="<?= h($drive_url) ?>" target="_blank" rel="noopener noreferrer" class="module">
              <div class="icon">📁</div>
              <h4>Abrir Drive de esta escuela</h4>
              <p>Accede a la carpeta de planeaciones correspondiente a la escuela activa.</p>
            </a>
          <?php else: ?>
            <div class="module" style="opacity:.6; cursor:not-allowed;">
              <div class="icon">📁</div>
              <h4>Abrir Drive de esta escuela</h4>
              <p>No hay enlace configurado para la escuela activa.</p>
            </div>
          <?php endif; ?>

          <a href="<?= h($ia_url) ?>" target="_blank" rel="noopener noreferrer" class="module">
            <div class="icon">🤖</div>
            <h4>Asistente de planeación IA</h4>
            <p>Abre el GPT especializado para ayudarte a diseñar planeaciones y materiales.</p>
          </a>
        </div>

        <div class="mini" style="margin-top:18px;">
          <a class="back-link" href="index.php?page=menu">← Volver al menú principal</a>
        </div>
      <?php else: ?>
        <div class="welcome-box" style="padding-bottom:0;">
          <h3>Selección de grupo y materia</h3>
        <p>Elija el grado, grupo y asignatura para abrir el módulo de <strong><?= h($module === 'asistencias' ? 'Asistencias' : ($module === 'bitacora' ? 'Bitácora y reportes' : ucfirst($module))) ?></strong>.</p>
        <?php if ($esc_sel === ''): ?>
          <div class="notice" style="margin-top:14px;">Seleccione una escuela en el menú para cargar los grupos desde la base de datos.</div>
        <?php elseif (!$rows_ok): ?>
          <div class="notice" style="margin-top:14px;">No hay grupos registrados en MySQL para esta escuela.</div>
        <?php endif; ?>
        <?php if ($esc_sel !== '' && !$materia_nombres): ?>
          <div class="notice" style="margin-top:14px;">No se pudieron cargar materias desde MySQL (tabla <code>materias</code>).</div>
        <?php endif; ?>
      </div>
      <div class="selector-box">
        <form method="get" id="form_ctx_selector">
          <input type="hidden" name="page" id="ctx_page_hid" value="selector">
          <input type="hidden" name="module" value="<?= h($module) ?>">
          <input type="hidden" name="grado" id="ctx_hid_grado" value="<?= h($ctx_grado) ?>">
          <input type="hidden" name="grupo" id="ctx_hid_grupo" value="<?= h($ctx_grupo) ?>">
          <div class="selector-grid">
            <div class="field">
              <label>Grado y grupo</label>
              <select id="ctx_combo_grupo" <?= $rows_ok ? '' : 'disabled' ?>>
                <?php if (!$rows_ok): ?>
                  <option value="">—</option>
                <?php else: ?>
                  <?php foreach ($rows_ok as $_gr): ?>
                    <?php
                      $g = trim((string)($_gr['grado'] ?? ''));
                      $p = trim((string)($_gr['grupo'] ?? ''));
                      $cv = $g . '|' . $p;
                    ?>
                    <option value="<?= h($cv) ?>" <?= ($ctx_grado === $g && $ctx_grupo === $p) ? 'selected' : '' ?>><?= h($g) ?>° <?= h($p) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
            </div>
            <div class="field">
              <label>Materia</label>
              <select name="materia" <?= $materia_nombres ? '' : 'disabled' ?>>
                <?php if (!$materia_nombres): ?>
                  <option value="">—</option>
                <?php else: ?>
                  <?php foreach ($materia_nombres as $mn): ?>
                    <option value="<?= h($mn) ?>" <?= $ctx_materia === $mn ? 'selected' : '' ?>><?= h($mn) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
            </div>
          </div>
          <button class="btn" type="button" <?= ($rows_ok && $materia_nombres) ? 'onclick="document.getElementById(\'ctx_page_hid\').value=\'list\'; document.getElementById(\'form_ctx_selector\').submit();"' : 'disabled' ?>>Aceptar</button>
        </form>
        <?php if ($rows_ok): ?>
          <script>
          (function () {
            var c = document.getElementById('ctx_combo_grupo');
            var hg = document.getElementById('ctx_hid_grado');
            var hu = document.getElementById('ctx_hid_grupo');
            if (!c || !hg || !hu) return;
            function sync() {
              var v = (c.value || '').split('|');
              hg.value = v[0] || '';
              hu.value = v[1] || '';
            }
            c.addEventListener('change', sync);
            sync();
          })();
          </script>
        <?php endif; ?>
        <div class="mini"><a class="back-link" href="index.php?page=menu">← Volver al menú principal</a></div>
      </div>
      <?php endif; ?>

    <?php elseif ($page === 'asistencias_hub'): ?>
      <?php require_login(); ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Asistencias</h3>
        <p>Elija una opción: captura diaria de lista o consulta de faltas y resúmenes por periodo.</p>
      </div>
      <div class="grid">
        <a href="index.php?page=selector&module=asistencias" class="module">
          <div class="icon">✅</div>
          <h4>Nombrar lista</h4>
          <p>Pase de lista por fecha: marque asistencia o falta y guarde en MySQL.</p>
        </a>
        <a href="index.php?page=asistencias_resumen" class="module">
          <div class="icon">📊</div>
          <h4>Consultar faltas y reportes</h4>
          <p>Consulte fechas con captura, totales por alumno, resumen por periodo e impresión desde el navegador.</p>
        </a>
      </div>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="index.php?page=menu">← Volver al menú principal</a>
      </div>

    <?php elseif ($page === 'asistencias_resumen'): ?>
      <?php
        require_login();
        $ar_self = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
        $esc_ar = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $rows_db_ar = $esc_ar !== '' ? admin_fetch_grupos($esc_ar) : [];
        $rows_by_combo_ar = [];
        foreach ($rows_db_ar as $_gr) {
            $gd = trim((string)($_gr['grado'] ?? ''));
            $gp = trim((string)($_gr['grupo'] ?? ''));
            if ($gd === '' || $gp === '') {
                continue;
            }
            $key = $gd . '|' . $gp;
            $rid = isset($_gr['id']) ? (int)$_gr['id'] : 0;
            if (!isset($rows_by_combo_ar[$key])) {
                $rows_by_combo_ar[$key] = $_gr;
            } else {
                $exist = $rows_by_combo_ar[$key];
                $eid = isset($exist['id']) ? (int)$exist['id'] : PHP_INT_MAX;
                if ($rid > 0 && ($eid === 0 || $rid < $eid)) {
                    $rows_by_combo_ar[$key] = $_gr;
                }
            }
        }
        $rows_ok_ar = array_values($rows_by_combo_ar);
        usort($rows_ok_ar, static function ($a, $b) {
            $ga = (int)preg_replace('/\D+/', '', (string)($a['grado'] ?? ''));
            $gb = (int)preg_replace('/\D+/', '', (string)($b['grado'] ?? ''));
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            return strcmp((string)($a['grupo'] ?? ''), (string)($b['grupo'] ?? ''));
        });
        $ctx_grado_ar = trim((string)($_GET['grado'] ?? ''));
        $ctx_grupo_ar = trim((string)($_GET['grupo'] ?? ''));
        $combo_match_ar = false;
        foreach ($rows_ok_ar as $_gr) {
            if (trim((string)($_gr['grado'] ?? '')) === $ctx_grado_ar && trim((string)($_gr['grupo'] ?? '')) === $ctx_grupo_ar) {
                $combo_match_ar = true;
                break;
            }
        }
        if (!$combo_match_ar && $rows_ok_ar) {
            $ctx_grado_ar = trim((string)($rows_ok_ar[0]['grado'] ?? ''));
            $ctx_grupo_ar = trim((string)($rows_ok_ar[0]['grupo'] ?? ''));
        }
        $materias_rows_ar = $esc_ar !== '' ? selector_fetch_materias($esc_ar) : [];
        if (!$materias_rows_ar) {
            $materias_rows_ar = selector_fetch_materias('');
        }
        $materia_nombres_ar = [];
        foreach ($materias_rows_ar as $mr) {
            $nm = trim((string)($mr['nombre'] ?? ''));
            if ($nm !== '' && !in_array($nm, $materia_nombres_ar, true)) {
                $materia_nombres_ar[] = $nm;
            }
        }
        $ctx_materia_ar = trim((string)($_GET['materia'] ?? ''));
        if ($ctx_materia_ar !== '' && !in_array($ctx_materia_ar, $materia_nombres_ar, true) && $materia_nombres_ar) {
            $ctx_materia_ar = $materia_nombres_ar[0];
        }
        if ($ctx_materia_ar === '' && $materia_nombres_ar) {
            $ctx_materia_ar = $materia_nombres_ar[0];
        }
        $ar_pdo_pe = sigae_pdo();
        $ar_periodo_rows = ($ar_pdo_pe && $esc_ar !== '') ? escuela_periodos_fetch_all($ar_pdo_pe, $esc_ar) : [];
        $ar_periodo_param_explicit = array_key_exists('periodo_id', $_GET);
        $ar_periodo_id_get = $ar_periodo_param_explicit ? (int)$_GET['periodo_id'] : -1;
        $fi_g = $_GET['fecha_inicio'] ?? null;
        $ff_g = $_GET['fecha_fin'] ?? null;
        $manual_f = (is_string($fi_g) && trim($fi_g) !== '') || (is_string($ff_g) && trim($ff_g) !== '');
        $ar_pick_pe = null;
        if ($ar_periodo_id_get > 0) {
            foreach ($ar_periodo_rows as $apr) {
                if ((int)($apr['id'] ?? 0) === $ar_periodo_id_get) {
                    $ar_pick_pe = $apr;
                    break;
                }
            }
        }
        if ($ar_pick_pe === null && $ar_periodo_rows && !$manual_f && !$ar_periodo_param_explicit) {
            foreach ($ar_periodo_rows as $apr) {
                if (($apr['estado'] ?? '') === 'activo') {
                    $ar_pick_pe = $apr;
                    break;
                }
            }
        }
        if ($manual_f) {
            [$f_ini_ar, $f_fin_ar] = asistencias_resumen_normalize_dates(is_string($fi_g) ? $fi_g : null, is_string($ff_g) ? $ff_g : null);
        } elseif ($ar_pick_pe) {
            $f_ini_ar = (string)($ar_pick_pe['fecha_inicio'] ?? '');
            $f_fin_ar = (string)($ar_pick_pe['fecha_fin'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_ini_ar) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_fin_ar)) {
                [$f_ini_ar, $f_fin_ar] = asistencias_resumen_normalize_dates(null, null);
            } elseif (strcmp($f_ini_ar, $f_fin_ar) > 0) {
                $tx = $f_ini_ar;
                $f_ini_ar = $f_fin_ar;
                $f_fin_ar = $tx;
            }
        } else {
            [$f_ini_ar, $f_fin_ar] = asistencias_resumen_normalize_dates(null, null);
        }
        $ar_selected_periodo_id = $ar_pick_pe ? (int)($ar_pick_pe['id'] ?? 0) : 0;
        if ($ar_selected_periodo_id <= 0 && $ar_periodo_id_get > 0) {
            $ar_selected_periodo_id = $ar_periodo_id_get;
        }
        if ($ar_periodo_param_explicit && $ar_periodo_id_get === 0) {
            $ar_selected_periodo_id = 0;
        }
        $gid_ar = ($esc_ar !== '') ? asistencias_resolve_grupo_id($esc_ar, $ctx_grado_ar, $ctx_grupo_ar) : null;
        $fechas_hist_ar = [];
        $totales_ar = [];
        $filas_alumnos_ar = [];
        if ($esc_ar !== '' && $gid_ar !== null && $ctx_materia_ar !== '') {
            $fechas_hist_ar = asistencias_resumen_fetch_fechas($esc_ar, $gid_ar, $ctx_materia_ar, $f_ini_ar, $f_fin_ar);
            $totales_ar = asistencias_resumen_fetch_totales_por_alumno($esc_ar, $gid_ar, $ctx_materia_ar, $f_ini_ar, $f_fin_ar);
            $filas_alumnos_ar = asistencias_student_rows_for_context($esc_ar, $ctx_grado_ar, $ctx_grupo_ar, $ctx_materia_ar);
            if ($filas_alumnos_ar) {
                usort($filas_alumnos_ar, static function ($a, $b): int {
                    $na = trim((string)($a['nl'] ?? ''));
                    $nb = trim((string)($b['nl'] ?? ''));
                    $hasA = ($na !== '');
                    $hasB = ($nb !== '');
                    if ($hasA && $hasB) {
                        $cmp = (int)$na <=> (int)$nb;
                        if ($cmp !== 0) {
                            return $cmp;
                        }
                        return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
                    }
                    if ($hasA && !$hasB) {
                        return -1;
                    }
                    if (!$hasA && $hasB) {
                        return 1;
                    }
                    return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
                });
            }
        }
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Resumen general de asistencias</h3>
        <p>Escuela activa en sesión, grupo, materia y rango de fechas. Puede elegir un <strong>periodo escolar</strong> configurado en Administración (por defecto el activo) o fijar fechas manualmente.</p>
        <?php if ($esc_ar === ''): ?>
          <div class="notice" style="margin-top:14px;">Seleccione una escuela en el menú para usar esta vista.</div>
        <?php elseif (!$rows_ok_ar): ?>
          <div class="notice" style="margin-top:14px;">No hay grupos registrados en MySQL para esta escuela.</div>
        <?php endif; ?>
        <?php if ($esc_ar !== '' && !$materia_nombres_ar): ?>
          <div class="notice" style="margin-top:14px;">No se pudieron cargar materias desde MySQL (tabla <code>materias</code>).</div>
        <?php endif; ?>
      </div>
      <div class="selector-box">
        <form method="get" action="<?= h($ar_self) ?>">
          <input type="hidden" name="page" value="asistencias_resumen">
          <div class="selector-grid" style="grid-template-columns:repeat(auto-fill,minmax(200px,1fr));">
            <div class="field">
              <label>Escuela (sesión)</label>
              <input type="text" readonly value="<?= $esc_ar !== '' && isset($escuelas_sigae[$esc_ar]) ? h($escuelas_sigae[$esc_ar]) : ($esc_ar !== '' ? h($esc_ar) : '—') ?>" style="background:#f1f5f9;">
            </div>
            <div class="field">
              <label>Grado y grupo</label>
              <select id="ar_combo_grupo" <?= $rows_ok_ar ? '' : 'disabled' ?>>
                <?php if (!$rows_ok_ar): ?>
                  <option value="">—</option>
                <?php else: ?>
                  <?php foreach ($rows_ok_ar as $_gr): ?>
                    <?php
                      $g = trim((string)($_gr['grado'] ?? ''));
                      $p = trim((string)($_gr['grupo'] ?? ''));
                      $cv = $g . '|' . $p;
                    ?>
                    <option value="<?= h($cv) ?>" <?= ($ctx_grado_ar === $g && $ctx_grupo_ar === $p) ? 'selected' : '' ?>><?= h($g) ?>° <?= h($p) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
              <input type="hidden" name="grado" id="ar_hid_grado" value="<?= h($ctx_grado_ar) ?>">
              <input type="hidden" name="grupo" id="ar_hid_grupo" value="<?= h($ctx_grupo_ar) ?>">
            </div>
            <div class="field">
              <label>Materia</label>
              <select name="materia" <?= $materia_nombres_ar ? '' : 'disabled' ?>>
                <?php if (!$materia_nombres_ar): ?>
                  <option value="">—</option>
                <?php else: ?>
                  <?php foreach ($materia_nombres_ar as $mn): ?>
                    <option value="<?= h($mn) ?>" <?= $ctx_materia_ar === $mn ? 'selected' : '' ?>><?= h($mn) ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
              </select>
            </div>
            <div class="field" style="grid-column:1/-1;">
              <label>Periodo escolar</label>
              <select name="periodo_id" <?= $ar_periodo_rows ? '' : 'disabled' ?>>
                <option value="0"<?= $ar_selected_periodo_id <= 0 ? ' selected' : '' ?>>— Usar solo fechas manuales (abajo) o mes actual si están vacías —</option>
                <?php foreach ($ar_periodo_rows as $apr): ?>
                  <?php
                    $apid = (int)($apr['id'] ?? 0);
                    $apnm = trim((string)($apr['nombre'] ?? ''));
                    $aplab = $apnm !== '' ? $apnm : ('Periodo #' . $apid);
                    if (($apr['estado'] ?? '') === 'activo') {
                        $aplab .= ' (Activo)';
                    }
                  ?>
                  <option value="<?= $apid ?>"<?= $ar_selected_periodo_id === $apid ? ' selected' : '' ?>><?= h($aplab) ?> · <?= h((string)($apr['fecha_inicio'] ?? '')) ?> – <?= h((string)($apr['fecha_fin'] ?? '')) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Fecha inicio</label>
              <input type="date" name="fecha_inicio" value="<?= h($f_ini_ar) ?>">
            </div>
            <div class="field">
              <label>Fecha fin</label>
              <input type="date" name="fecha_fin" value="<?= h($f_fin_ar) ?>">
            </div>
          </div>
          <div class="header-actions" style="margin-top:14px;">
            <button class="btn" type="submit" <?= ($rows_ok_ar && $materia_nombres_ar && $esc_ar !== '') ? '' : 'disabled' ?>>Consultar</button>
            <a class="btn secondary" href="index.php?page=menu">Volver al menú</a>
          </div>
        </form>
        <?php if ($rows_ok_ar && $esc_ar !== ''): ?>
          <script>
          (function () {
            var c = document.getElementById('ar_combo_grupo');
            var hg = document.getElementById('ar_hid_grado');
            var hu = document.getElementById('ar_hid_grupo');
            if (!c || !hg || !hu) return;
            function sync() {
              var v = (c.value || '').split('|');
              hg.value = v[0] || '';
              hu.value = v[1] || '';
            }
            c.addEventListener('change', sync);
            sync();
          })();
          </script>
        <?php endif; ?>
      </div>
      <?php if ($esc_ar !== '' && $gid_ar !== null && $ctx_materia_ar !== '' && $rows_ok_ar && $materia_nombres_ar): ?>
        <div class="selector-box" style="max-width:none; margin-top:20px;">
          <h4 style="margin-top:0;">A) Fechas con captura en el periodo</h4>
          <p class="mini" style="margin-bottom:10px;">Del <strong><?= h($f_ini_ar) ?></strong> al <strong><?= h($f_fin_ar) ?></strong> — <?= count($fechas_hist_ar) ?> día(es) con registro.</p>
          <?php if (!$fechas_hist_ar): ?>
            <div class="notice">No hay registros de asistencia en este rango para el grupo y materia elegidos.</div>
          <?php else: ?>
            <div class="table-wrap">
              <table>
                <thead><tr><th>#</th><th>Fecha</th></tr></thead>
                <tbody>
                  <?php foreach ($fechas_hist_ar as $i => $fd): ?>
                    <tr>
                      <td><?= (int)$i + 1 ?></td>
                      <td><?= h($fd) ?> <span class="mini">(<?= h(date('d/m/Y', strtotime($fd))) ?>)</span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
        <div class="selector-box" style="max-width:none; margin-top:20px;">
          <h4 style="margin-top:0;">B) Resumen por alumno</h4>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>N.L.</th>
                  <th>Nombre</th>
                  <th>Asistencias</th>
                  <th>Faltas</th>
                  <th>Retardos</th>
                  <th>Total pases</th>
                  <th>% presencia (A+R)</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($filas_alumnos_ar as $stu_ar): ?>
                  <?php
                    $tid = (string)($stu_ar['id'] ?? '');
                    $trow = $totales_ar[$tid] ?? ['asistencias' => 0, 'faltas' => 0, 'retardos' => 0, 'total_pases' => 0];
                    $tp = (int)$trow['total_pases'];
                    $tas = (int)$trow['asistencias'];
                    $tre = (int)($trow['retardos'] ?? 0);
                    $pct = $tp > 0 ? (string)round(100 * ($tas + $tre) / $tp, 1) . '%' : '—';
                  ?>
                  <tr>
                    <td><?= h((string)($stu_ar['nl'] ?? '')) ?></td>
                    <td><strong><?= h((string)($stu_ar['nombre'] ?? '')) ?></strong></td>
                    <td><?= (int)$trow['asistencias'] ?></td>
                    <td><?= (int)$trow['faltas'] ?></td>
                    <td><?= (int)$tre ?></td>
                    <td><?= (int)$trow['total_pases'] ?></td>
                    <td><?= h($pct) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'evaluacion_academica'): ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3>Evaluación Académica</h3>
        <p>Centro de captura, integración y salida de resultados del grupo.</p>
        <?php
        $esc_activa = $_SESSION['escuela_seleccionada'] ?? '';
        if ($esc_activa !== '' && isset($escuelas_sigae[$esc_activa])):
        ?>
        <div class="header-actions" style="justify-content:center; margin-top:10px;">
          <span class="tag">Escuela activa: <?= h($escuelas_sigae[$esc_activa]) ?></span>
        </div>
        <?php endif; ?>
      </div>
      <?php
        $menu_eval_q = ['grado' => $grado, 'grupo' => $grupo, 'materia' => $materia, 'trimestre' => $trimestre];
        $menu_eval_pdo = sigae_pdo();
        $menu_eval_esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        if ($menu_eval_pdo && $menu_eval_esc !== '') {
            $menu_eval_ctx = sigae_resolve_periodo_escolar($menu_eval_pdo, $menu_eval_esc, 0, (int)$trimestre);
            $menu_eval_q['trimestre'] = (int)($menu_eval_ctx['trimestre'] ?? $trimestre);
            if (!empty($menu_eval_ctx['periodo_id'])) {
                $menu_eval_q['periodo_id'] = (int)$menu_eval_ctx['periodo_id'];
            }
        }
      ?>
      <div class="grid">
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(['page' => 'calif_prueba'] + $menu_eval_q)) ?>" class="module"><div class="icon">📋</div><h4>Hoja de Actividades</h4><p>Registro de actividades y calificaciones parciales con promedio automático.</p></a>
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(['page' => 'hoja_evaluacion'] + $menu_eval_q)) ?>" class="module"><div class="icon">📑</div><h4>Evaluación Trimestral</h4><p>Integración de criterios, ponderaciones y cálculo de calificación final.</p></a>
        <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(['page' => 'boleta_evaluacion'] + $menu_eval_q)) ?>" class="module"><div class="icon">📄</div><h4>Boleta</h4><p>Formato imprimible de resultados: calificación final, conducta, faltas del trimestre, promedio del grupo e índice de reprobación.</p></a>
      </div>
      <div class="mini" style="margin-top:18px;">
        <a class="back-link" href="<?= h($sigae_app_file) ?>?page=menu">← Volver al menú principal</a>
      </div>

    <?php elseif ($page === 'calif_prueba'): ?>
      <?php
        require_login();
        $calif_esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $calif_grado = trim((string)$grado);
        $calif_grupo = trim((string)$grupo);
        $calif_materia = trim((string)$materia);
        $calif_trimestre = $trimestre;
        $calif_periodo_nombre = 'Trimestre ' . (int)$calif_trimestre;
        if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])) {
            $calif_periodo_nombre = (string)$sigae_periodo_ctx['nombre'];
        }
        $calif_actividades_demo = [
            ['nombre' => '', 'fecha' => '2026-04-01'],
            ['nombre' => '', 'fecha' => '2026-04-08'],
            ['nombre' => '', 'fecha' => '2026-04-15'],
        ];
        $calif_n_act = count($calif_actividades_demo);
        $calif_rows_db = $calif_esc !== '' ? admin_fetch_grupos($calif_esc) : [];
        $calif_rows_by_combo = [];
        foreach ($calif_rows_db as $_gr) {
            $gd = trim((string)($_gr['grado'] ?? ''));
            $gp = trim((string)($_gr['grupo'] ?? ''));
            if ($gd === '' || $gp === '') {
                continue;
            }
            $key = $gd . '|' . $gp;
            $rid = isset($_gr['id']) ? (int)$_gr['id'] : 0;
            if (!isset($calif_rows_by_combo[$key])) {
                $calif_rows_by_combo[$key] = $_gr;
            } else {
                $exist = $calif_rows_by_combo[$key];
                $eid = isset($exist['id']) ? (int)$exist['id'] : PHP_INT_MAX;
                if ($rid > 0 && ($eid === 0 || $rid < $eid)) {
                    $calif_rows_by_combo[$key] = $_gr;
                }
            }
        }
        $calif_rows_ok = array_values($calif_rows_by_combo);
        usort($calif_rows_ok, static function ($a, $b): int {
            $ga = (int)preg_replace('/\D+/', '', (string)($a['grado'] ?? ''));
            $gb = (int)preg_replace('/\D+/', '', (string)($b['grado'] ?? ''));
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            return strcmp((string)($a['grupo'] ?? ''), (string)($b['grupo'] ?? ''));
        });
        $calif_materias_rows = $calif_esc !== '' ? selector_fetch_materias($calif_esc) : [];
        if (!$calif_materias_rows) {
            $calif_materias_rows = selector_fetch_materias('');
        }
        $calif_materia_nombres = [];
        foreach ($calif_materias_rows as $mr) {
            $nm = trim((string)($mr['nombre'] ?? ''));
            if ($nm !== '' && !in_array($nm, $calif_materia_nombres, true)) {
                $calif_materia_nombres[] = $nm;
            }
        }
        if ($calif_materia !== '' && !in_array($calif_materia, $calif_materia_nombres, true) && $calif_materia_nombres) {
            $calif_materia = $calif_materia_nombres[0];
        }
        $calif_alumnos = [];
        $calif_gid = null;
        if ($calif_esc !== '') {
            foreach (admin_fetch_grupos($calif_esc) as $g_row) {
                $gg = trim((string)($g_row['grado'] ?? ''));
                $gl = trim((string)($g_row['grupo'] ?? ''));
                if ($gg !== $calif_grado || $gl !== $calif_grupo) {
                    continue;
                }
                $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
                if ($cid > 0 && ($calif_gid === null || $cid < $calif_gid)) {
                    $calif_gid = $cid;
                }
            }
            if ($calif_gid !== null && $calif_gid > 0) {
                foreach (admin_fetch_alumnos($calif_esc, $calif_gid, '') as $r) {
                    if (isset($r['activo']) && (int)$r['activo'] !== 1) {
                        continue;
                    }
                    $calif_alumnos[] = [
                        'id' => (string)($r['id'] ?? ''),
                        'nl' => $r['numero_lista'] ?? '',
                        'nombre' => (string)($r['nombre'] ?? ''),
                    ];
                }
            }
        }
        if ($calif_alumnos) {
            usort($calif_alumnos, static function ($a, $b): int {
                $na = trim((string)($a['nl'] ?? ''));
                $nb = trim((string)($b['nl'] ?? ''));
                if ($na !== '' && $nb !== '') {
                    $cmp = (int)$na <=> (int)$nb;
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                } elseif ($na !== '' && $nb === '') {
                    return -1;
                } elseif ($na === '' && $nb !== '') {
                    return 1;
                }
                return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
            });
        }
        $calif_escuela_label = '—';
        if ($calif_esc !== '') {
            $calif_escuela_label = isset($escuelas_sigae[$calif_esc]) ? $escuelas_sigae[$calif_esc] : $calif_esc;
        }
        $calif_grupo_key = $calif_grado . $calif_grupo;
        $calif_periodo_id = 0;
        $calif_actividades_render = [];
        $calif_notas_map = [];
        $calif_pdo = sigae_pdo();
        if (
            $calif_pdo
            && $calif_esc !== ''
            && $calif_gid !== null
            && $calif_gid > 0
            && $calif_materia !== ''
            && $calif_alumnos
        ) {
            try {
                $calif_periodo_id = calif_prueba_ensure_periodo(
                    $calif_pdo,
                    $calif_esc,
                    (int)$calif_gid,
                    $calif_grupo_key,
                    $calif_materia,
                    (int)$calif_trimestre
                );
                calif_prueba_seed_actividades($calif_pdo, $calif_periodo_id, $calif_actividades_demo);
                foreach (calif_prueba_fetch_actividades($calif_pdo, $calif_periodo_id) as $ar) {
                    $fid = (string)($ar['fecha_actividad'] ?? '');
                    $calif_actividades_render[] = [
                        'id' => (int)($ar['id'] ?? 0),
                        'nombre' => (string)($ar['nombre'] ?? ''),
                        'fecha' => ($fid !== '' && $fid !== '0000-00-00') ? $fid : '',
                    ];
                }
                $calif_notas_map = calif_prueba_fetch_notas_map($calif_pdo, $calif_periodo_id);
            } catch (Throwable $e) {
                $calif_periodo_id = 0;
                $calif_actividades_render = [];
                $calif_notas_map = [];
            }
        }
        if (!$calif_actividades_render) {
            foreach ($calif_actividades_demo as $d) {
                $calif_actividades_render[] = [
                    'id' => 0,
                    'nombre' => (string)($d['nombre'] ?? ''),
                    'fecha' => (string)($d['fecha'] ?? ''),
                ];
            }
        }
        $calif_n_act = count($calif_actividades_render);
      ?>
      <style>
        .calif-prueba-wrap { max-width: 100%; }
        .calif-contexto-banner {
          margin-top: 14px; padding: 12px 16px; background: linear-gradient(135deg, #eef4fb, #f8fafc);
          border: 1px solid var(--line, #c8d4e3); border-radius: 12px; border-left: 4px solid var(--primary2, #1d4e89);
        }
        .calif-trim-bar {
          margin-bottom: 14px; padding: 12px 16px; background: #fff; border: 1px solid var(--line, #c8d4e3); border-radius: 12px;
          display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px;
        }
        .calif-trim-bar label { font-weight: 800; font-size: 13px; color: var(--primary); margin: 0; }
        .calif-trim-bar select {
          padding: 8px 14px; border-radius: 8px; border: 1px solid #c8d4e3; font-weight: 700; color: var(--primary);
          min-width: 120px; cursor: pointer;
        }
        .calif-trim-active-tag {
          display: inline-block; padding: 6px 12px; background: linear-gradient(135deg, var(--primary2, #1d4e89), var(--primary, #0b2c5f));
          color: #fff; border-radius: 8px; font-size: 13px; font-weight: 800;
        }
        .calif-contexto-banner .calif-contexto-label { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--primary2); margin-bottom: 4px; }
        .calif-contexto-banner .calif-contexto-text { font-size: 15px; font-weight: 700; color: var(--primary); line-height: 1.4; }
        .calif-ctx-bar { margin-top: 14px; padding: 14px 16px; background: #fff; border: 1px solid var(--line, #c8d4e3); border-radius: 12px; }
        .calif-ctx-bar .calif-ctx-grid { display: flex; flex-wrap: wrap; gap: 12px 16px; align-items: flex-end; }
        .calif-ctx-bar .field { margin: 0; min-width: 160px; }
        .calif-ctx-bar label { display: block; font-weight: 700; font-size: 12px; color: var(--primary); margin-bottom: 6px; }
        .calif-ctx-bar select { width: 100%; max-width: 280px; padding: 8px 10px; border-radius: 8px; border: 1px solid #c8d4e3; }
        .calif-scroll-hint {
          margin: 0 0 8px 0; padding: 8px 12px; font-size: 13px; font-weight: 700; color: var(--primary2, #1d4e89);
          background: #e8eef6; border: 1px solid #c5d4e8; border-radius: 10px; border-left: 4px solid var(--primary, #0b2c5f);
        }
        .calif-scroll-dual { margin-top: 0; }
        .calif-prueba-scroll-top {
          overflow-x: auto; overflow-y: hidden; margin-bottom: 8px; border: 1px solid #b8c8dc; border-radius: 10px;
          background: #dce4f0; min-height: 22px; box-shadow: inset 0 1px 2px rgba(0,0,0,.06);
          scrollbar-width: auto;
          scrollbar-color: #1d4e89 #e8eef6;
        }
        .calif-prueba-scroll-top::-webkit-scrollbar { height: 14px; }
        .calif-prueba-scroll-top::-webkit-scrollbar-track {
          background: #e8eef6; border-radius: 8px; margin: 2px;
        }
        .calif-prueba-scroll-top::-webkit-scrollbar-thumb {
          background: linear-gradient(180deg, #1d4e89, #0b2c5f); border-radius: 8px;
          border: 2px solid #e8eef6; min-width: 40px;
        }
        .calif-prueba-scroll-top::-webkit-scrollbar-thumb:hover { background: #0b2c5f; }
        .calif-prueba-scroll-sync-inner { height: 1px; pointer-events: none; }
        .calif-prueba-scroll {
          overflow-x: auto; border: 1px solid var(--line, #c8d4e3); border-radius: 12px; background: #fff;
          scrollbar-width: auto;
          scrollbar-color: #1d4e89 #eef4fb;
        }
        .calif-prueba-scroll::-webkit-scrollbar { height: 14px; }
        .calif-prueba-scroll::-webkit-scrollbar-track {
          background: #eef4fb; border-radius: 8px; margin: 2px;
        }
        .calif-prueba-scroll::-webkit-scrollbar-thumb {
          background: linear-gradient(180deg, #1d4e89, #0b2c5f); border-radius: 8px;
          border: 2px solid #eef4fb; min-width: 40px;
        }
        .calif-prueba-scroll::-webkit-scrollbar-thumb:hover { background: #0b2c5f; }
        .calif-prueba-table { border-collapse: collapse; min-width: 720px; font-size: 14px; }
        .calif-prueba-table th, .calif-prueba-table td { border: 1px solid var(--line, #c8d4e3); padding: 8px 10px; vertical-align: middle; }
        .calif-prueba-table thead th { background: #eef4fb; color: var(--primary); font-weight: 800; text-align: center; }
        .calif-prueba-table .calif-sticky-nl {
          position: sticky; left: 0; z-index: 4; background: #eef4fb; font-weight: 700; text-align: center; min-width: 52px;
        }
        .calif-prueba-table .calif-sticky-nombre {
          position: sticky; left: 52px; z-index: 4; background: #eef4fb; min-width: 200px; max-width: 260px;
          box-shadow: 6px 0 12px -6px rgba(0,0,0,.12); text-align: left;
        }
        .calif-prueba-table tbody .calif-sticky-nl { z-index: 3; background: #fff; }
        .calif-prueba-table tbody .calif-sticky-nombre { z-index: 3; background: #fff; }
        .calif-prueba-table th.calif-prom-col, .calif-prueba-table td.calif-prom {
          position: sticky; right: 0; z-index: 5; min-width: 88px; text-align: center; font-weight: 800;
          box-shadow: -8px 0 14px -8px rgba(0,0,0,.15); background: #eef4fb;
        }
        .calif-prueba-table td.calif-prom { z-index: 4; background: #fff; }
        .calif-prueba-table td.calif-prom.calif-rango-rojo { background: #fde8e8 !important; }
        .calif-prueba-table td.calif-prom.calif-rango-amarillo { background: #fff8e1 !important; }
        .calif-prueba-table td.calif-prom.calif-rango-verde { background: #e8f5e9 !important; }
        .calif-prueba-table th.calif-activity-col { font-weight: 700; min-width: 150px; vertical-align: top; z-index: 1; }
        .calif-prueba-table th.calif-activity-col .calif-act-label {
          font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: .03em; color: var(--primary);
          margin-bottom: 8px; padding: 4px 6px; background: #fff; border-radius: 8px; border: 1px solid #c5d4e8;
        }
        .calif-prueba-table th.calif-activity-col .calif-act-nombre { width: 100%; max-width: 168px; box-sizing: border-box; padding: 6px 8px; border: 1px solid #b8c8dc; border-radius: 8px; font-size: 12px; font-weight: 600; color: var(--primary); margin-bottom: 6px; }
        .calif-prueba-table th.calif-activity-col .calif-act-fecha { width: 100%; max-width: 168px; box-sizing: border-box; padding: 5px 8px; border: 1px solid #b8c8dc; border-radius: 8px; font-size: 12px; }
        .calif-btn-add {
          font-size: 13px; padding: 6px 14px; background: #2e7d32; color: #fff; border: none; border-radius: 8px;
          cursor: pointer; font-weight: 700; box-shadow: 0 1px 3px rgba(0,0,0,.12);
        }
        .calif-btn-add:hover { background: #1b5e20; }
        .calif-btn-del {
          display: block; width: 100%; max-width: 168px; margin: 8px auto 0; font-size: 11px; padding: 5px 8px;
          background: #c62828; color: #fff; border: none; border-radius: 6px; cursor: pointer; font-weight: 700;
        }
        .calif-btn-del:hover { background: #b71c1c; }
        .calif-prueba-table input.calif-input {
          width: 56px; text-align: center; padding: 6px; border: 1px solid #c8d4e3; border-radius: 8px;
          -moz-appearance: textfield; appearance: textfield;
        }
        .calif-prueba-table input.calif-input::-webkit-outer-spin-button,
        .calif-prueba-table input.calif-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .calif-rango-rojo { background: #fde8e8 !important; color: #7f1d1d; }
        .calif-rango-amarillo { background: #fff8e1 !important; color: #6d4c00; }
        .calif-rango-verde { background: #e8f5e9 !important; color: #1b5e20; }
        .calif-input.calif-tint-rojo { background: #fff5f5; border-color: #e8a0a0; }
        .calif-input.calif-tint-amarillo { background: #fffdf0; border-color: #e6d06a; }
        .calif-input.calif-tint-verde { background: #f4fff6; border-color: #7bc98a; }
        .calif-toolbar-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-bottom: 12px; }
        .calif-btn-save {
          font-size: 14px; padding: 8px 18px; background: var(--primary2, #1d4e89); color: #fff; border: none; border-radius: 8px;
          cursor: pointer; font-weight: 700; box-shadow: 0 1px 3px rgba(0,0,0,.12);
        }
        .calif-btn-save:hover { background: var(--primary, #0b2c5f); }
        .calif-btn-save:disabled { opacity: .55; cursor: not-allowed; }
        .calif-btn-print {
          font-size: 13px; padding: 7px 14px; background: #fff; color: var(--primary); border: 1px solid #c8d4e3; border-radius: 8px;
          cursor: pointer; font-weight: 700;
        }
        .calif-btn-print:hover { background: #f1f5f9; }
        .calif-save-status {
          font-size: 13px; font-weight: 700; padding: 6px 12px; border-radius: 8px; background: #eef4fb; color: var(--primary2);
          min-height: 20px; line-height: 1.4;
        }
        .calif-save-status.calif-save-saving { background: #fff8e1; color: #6d4c00; }
        .calif-save-status.calif-save-saved { background: #e8f5e9; color: #1b5e20; }
        .calif-save-status.calif-save-error { background: #fde8e8; color: #7f1d1d; }
        .calif-print-header { display: none; }
        .calif-print-val { display: none; }
        .calif-print-head-block { display: none; }
        .calif-print-only-thead-row { display: none; }
        .calif-sem-stack { font-size: 10px; line-height: 1.25; text-align: left; font-weight: 600; max-width: 140px; }
        .calif-sem-stack .calif-sem-line { margin: 0 0 4px; }
        .calif-sem-stack .v-fecha, .calif-sem-stack .v-nombre { font-weight: 400; word-break: break-word; }
        @media print {
          @page { margin: 1.5cm; }
          body * { visibility: hidden; }
          .calif-prueba-print-root, .calif-prueba-print-root * { visibility: visible; }
          .calif-prueba-print-root { position: absolute; left: 0; top: 0; width: 100%; max-width: 100%; padding: 12px; box-sizing: border-box; }
          .calif-no-print, .calif-prueba-scroll-top, .calif-scroll-hint, .topbar, .page-wrap > .topbar { display: none !important; visibility: hidden !important; }
          .calif-prueba-print-root .calif-btn-print,
          .calif-prueba-print-root .calif-btn-del, .calif-prueba-print-root .calif-btn-add, .calif-prueba-print-root .calif-btn-save { display: none !important; }
          .calif-print-header.calif-main-header.main-header { display: block !important; page-break-after: avoid; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 2px solid #0b2c5f; }
          .calif-print-header h2 { margin: 0 0 6px; font-size: 18px; color: #0b2c5f; }
          .calif-print-header .calif-print-meta { font-size: 11px; line-height: 1.45; color: #333; }
          .calif-prueba-print-root .calif-print-grupo-destacado { display: block !important; margin: 10px 0 14px; padding: 10px 12px; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 12pt; line-height: 1.5; color: #0f172a; }
          .calif-print-grupo-destacado strong { color: #0b2c5f; }
          .calif-prueba-print-root .calif-prueba-scroll { overflow: visible !important; border: none !important; box-shadow: none !important; }
          .calif-prueba-print-root table.calif-prueba-table { width: 100% !important; min-width: 0 !important; border-collapse: collapse !important; font-size: 10pt !important; }
          .calif-prueba-print-root table.calif-prueba-table thead { display: table-header-group !important; }
          .calif-prueba-print-root table.calif-prueba-table thead tr { page-break-inside: avoid !important; }
          .calif-prueba-print-root table.calif-prueba-table tbody tr { page-break-inside: avoid !important; }
          .calif-prueba-print-root table.calif-prueba-table th,
          .calif-prueba-print-root table.calif-prueba-table td { border: 1px solid #ccc !important; padding: 4px 6px !important; vertical-align: top !important; }
          .calif-prueba-print-root .calif-print-only-thead-row { display: table-row !important; }
          .calif-prueba-print-root .calif-activity-semantic { max-width: 120px; }
          .calif-prueba-print-root .calif-sem-stack { max-width: 110px; font-size: 8pt; }
          .calif-prueba-print-root .calif-sticky-nl, .calif-prueba-print-root .calif-sticky-nombre, .calif-prueba-print-root .calif-prom-col, .calif-prueba-print-root td.calif-prom {
            position: static !important; box-shadow: none !important; background: #fff !important;
          }
          .calif-prueba-print-root input.calif-input, .calif-prueba-print-root .calif-act-nombre, .calif-prueba-print-root .calif-act-fecha { display: none !important; }
          .calif-prueba-print-root .calif-print-val { display: inline !important; font-weight: 600; }
          .calif-prueba-print-root .calif-print-head-block { display: block !important; font-size: 9px; font-weight: 600; margin-top: 6px; color: #111; text-align: center; word-break: break-word; }
        }
      </style>
      <form method="get" action="<?= h($sigae_app_file) ?>" class="calif-trim-bar calif-no-print" id="calif_form_trimestre">
        <input type="hidden" name="page" value="calif_prueba">
        <input type="hidden" name="grado" value="<?= h($calif_grado) ?>">
        <input type="hidden" name="grupo" value="<?= h($calif_grupo) ?>">
        <input type="hidden" name="materia" value="<?= h($calif_materia) ?>">
        <?php $calif_pe_rows = ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['rows'])) ? $sigae_periodo_ctx['rows'] : []; ?>
        <?php if ($calif_pe_rows): ?>
        <input type="hidden" name="trimestre" value="<?= (int)$calif_trimestre ?>">
        <label for="calif_sel_periodo">Periodo</label>
        <select name="periodo_id" id="calif_sel_periodo" onchange="this.form.submit()" aria-label="Seleccionar periodo escolar">
          <?php foreach ($calif_pe_rows as $epr):
              $peid = (int)($epr['id'] ?? 0);
              if ($peid <= 0) {
                  continue;
              }
            ?>
            <option value="<?= $peid ?>" <?= $periodo_escuela_id === $peid ? 'selected' : '' ?>><?= h((string)($epr['nombre'] ?? 'Periodo')) ?> (<?= h((string)($epr['fecha_inicio'] ?? '')) ?> – <?= h((string)($epr['fecha_fin'] ?? '')) ?>)<?= ($epr['estado'] ?? '') === 'activo' ? ' · Activo' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <span class="calif-trim-active-tag" aria-current="true"><?= h($calif_periodo_nombre) ?></span>
        <?php else: ?>
        <label for="calif_sel_trimestre">Trimestre</label>
        <select name="trimestre" id="calif_sel_trimestre" onchange="this.form.submit()" aria-label="Seleccionar trimestre">
          <option value="1" <?= $calif_trimestre === 1 ? 'selected' : '' ?>>1.er trimestre</option>
          <option value="2" <?= $calif_trimestre === 2 ? 'selected' : '' ?>>2.o trimestre</option>
          <option value="3" <?= $calif_trimestre === 3 ? 'selected' : '' ?>>3.er trimestre</option>
        </select>
        <span class="calif-trim-active-tag" aria-current="true">Trimestre: <?= (int)$calif_trimestre ?></span>
        <?php endif; ?>
      </form>
      <div class="welcome-box calif-prueba-wrap" style="padding-bottom:0;">
        <h3>Hoja de Actividades</h3>
        <p>
          Grupo <strong><?= h($calif_grado) ?>°<?= h($calif_grupo) ?></strong>
          · <?= h($calif_materia !== '' ? $calif_materia : '—') ?>
          · actividades editables · vacío = 5 · promedio entero (≥0.6 sube, &lt;0.6 baja).
          <?php if ($calif_periodo_id > 0): ?>Las calificaciones se guardan en MySQL al salir de cada celda o con <strong>Guardar cambios</strong>.<?php endif; ?>
        </p>
        <?php if ($calif_esc === ''): ?>
          <p class="notice">Seleccione una escuela para cargar alumnos.</p>
        <?php elseif (!$calif_rows_ok): ?>
          <p class="notice">No hay grupos en MySQL para esta escuela.</p>
        <?php elseif (!$calif_materia_nombres): ?>
          <p class="notice">No se pudieron cargar materias (tabla <code>materias</code>).</p>
        <?php elseif ($calif_gid === null || $calif_gid <= 0): ?>
          <p class="notice">El grado y grupo de la URL no coinciden con un grupo de la escuela. Elija abajo y pulse <strong>Cambiar grupo</strong>.</p>
        <?php elseif (!$calif_alumnos): ?>
          <p class="notice">No hay alumnos activos en este grupo.</p>
        <?php endif; ?>

        <?php if ($calif_esc !== '' && $calif_rows_ok && $calif_materia_nombres): ?>
        <div class="calif-ctx-bar">
          <form method="get" action="<?= h($sigae_app_file) ?>" id="calif_ctx_form" class="calif-ctx-grid">
            <input type="hidden" name="page" value="calif_prueba">
            <input type="hidden" name="trimestre" value="<?= (int)$calif_trimestre ?>">
            <input type="hidden" name="periodo_id" value="<?= (int)$periodo_escuela_id ?>">
            <input type="hidden" name="grado" id="calif_ctx_h_grado" value="<?= h($calif_grado) ?>">
            <input type="hidden" name="grupo" id="calif_ctx_h_grupo" value="<?= h($calif_grupo) ?>">
            <div class="field">
              <label for="calif_ctx_combo">Grado y grupo</label>
              <select id="calif_ctx_combo">
                <?php foreach ($calif_rows_ok as $_gr):
                    $g = trim((string)($_gr['grado'] ?? ''));
                    $p = trim((string)($_gr['grupo'] ?? ''));
                    $cv = $g . '|' . $p;
                    ?>
                  <option value="<?= h($cv) ?>" <?= ($calif_grado === $g && $calif_grupo === $p) ? 'selected' : '' ?>><?= h($g) ?>° <?= h($p) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="calif_ctx_materia">Materia</label>
              <select name="materia" id="calif_ctx_materia">
                <?php foreach ($calif_materia_nombres as $mn): ?>
                  <option value="<?= h($mn) ?>" <?= $calif_materia === $mn ? 'selected' : '' ?>><?= h($mn) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field" style="min-width:auto;">
              <label style="visibility:hidden">.</label>
              <button type="submit" class="btn">Cambiar grupo</button>
            </div>
          </form>
          <script>
          (function () {
            var c = document.getElementById('calif_ctx_combo');
            var hg = document.getElementById('calif_ctx_h_grado');
            var hu = document.getElementById('calif_ctx_h_grupo');
            if (!c || !hg || !hu) return;
            function sync() {
              var v = (c.value || '').split('|');
              hg.value = v[0] || '';
              hu.value = v[1] || '';
            }
            c.addEventListener('change', sync);
            sync();
          })();
          </script>
        </div>
        <?php endif; ?>

        <div class="calif-contexto-banner">
          <div class="calif-contexto-label">Grupo actual</div>
          <?php if ($calif_esc !== ''): ?>
            <div class="calif-contexto-text">Grupo actual: <?= h($calif_escuela_label) ?> · <?= h($calif_grado) ?>°<?= h($calif_grupo) ?> · <?= h($calif_materia !== '' ? $calif_materia : '—') ?> · <strong><?= h($calif_periodo_nombre) ?></strong><?php if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])): ?> · <?= h($sigae_periodo_ctx['f_ini']) ?> — <?= h($sigae_periodo_ctx['f_fin']) ?><?php endif; ?></div>
          <?php else: ?>
            <div class="calif-contexto-text" style="opacity:.75;font-weight:600">Sin escuela seleccionada</div>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($calif_esc !== '' && $calif_gid !== null && $calif_gid > 0 && $calif_alumnos): ?>
      <div class="card calif-prueba-wrap calif-prueba-print-root" id="calif_print_root">
        <header class="calif-print-header calif-main-header main-header">
          <h2>Hoja de Actividades</h2>
          <div class="calif-print-meta">
            <?= h($calif_escuela_label) ?> · Grupo <?= h($calif_grado) ?>°<?= h($calif_grupo) ?> · <?= h($calif_materia !== '' ? $calif_materia : '—') ?> · <?= h($calif_periodo_nombre) ?><?php if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])): ?> (<?= h($sigae_periodo_ctx['f_ini']) ?> — <?= h($sigae_periodo_ctx['f_fin']) ?>)<?php endif; ?>
          </div>
          <div class="calif-print-grupo-destacado" style="display:none;">
            <strong>Escuela:</strong> <?= h($calif_escuela_label) ?>
            &nbsp;·&nbsp; <strong>Grupo:</strong> <?= h($calif_grado) ?>°<?= h($calif_grupo) ?>
            &nbsp;·&nbsp; <strong>Materia:</strong> <?= h($calif_materia !== '' ? $calif_materia : '—') ?>
            &nbsp;·&nbsp; <strong>Periodo:</strong> <?= h($calif_periodo_nombre) ?><?php if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])): ?> (<?= h($sigae_periodo_ctx['f_ini']) ?> — <?= h($sigae_periodo_ctx['f_fin']) ?>)<?php endif; ?>
          </div>
        </header>
        <div class="calif-toolbar-row calif-no-print">
          <button type="button" class="calif-btn-add" id="calif_btn_add_act">+ Agregar actividad</button>
          <button type="button" class="calif-btn-save" id="calif_btn_save_all">Guardar cambios</button>
          <button type="button" class="calif-btn-print" id="calif_btn_print">Imprimir Hoja de Actividades</button>
          <span class="calif-save-status" id="calif_save_status" aria-live="polite"></span>
        </div>
        <p class="calif-scroll-hint calif-no-print" id="calif_scroll_hint">Desplaza horizontalmente para ver más actividades y la columna de promedio.</p>
        <div class="calif-scroll-dual">
          <div class="calif-prueba-scroll calif-prueba-scroll-top calif-no-print" id="calif_scroll_top" aria-label="Desplazamiento horizontal, sincronizado con la tabla">
            <div class="calif-prueba-scroll-sync-inner" id="calif_scroll_sync"></div>
          </div>
          <div class="calif-prueba-scroll" id="calif_scroll_main" aria-label="Tabla de la Hoja de Actividades">
            <table class="calif-prueba-table" id="calif-prueba-table">
              <thead>
                <tr id="calif_head_row">
                  <th class="calif-sticky-nl" rowspan="2" scope="col">N.º lista</th>
                  <th class="calif-sticky-nombre" rowspan="2" scope="col">Nombre del alumno</th>
                  <?php foreach ($calif_actividades_render as $ci => $act):
                      $calif_aid = (int)($act['id'] ?? 0);
                      ?>
                    <th class="calif-activity-col" data-actividad-id="<?= $calif_aid ?>" scope="col">
                      <div class="calif-act-label">Actividad <?= (int)($ci + 1) ?></div>
                      <input type="text" class="calif-act-nombre" value="<?= h($act['nombre']) ?>" placeholder="Nombre de la actividad" aria-label="Nombre personalizado, actividad <?= (int)($ci + 1) ?>">
                      <input type="date" class="calif-act-fecha" value="<?= h($act['fecha']) ?>" aria-label="Fecha, actividad <?= (int)($ci + 1) ?>">
                      <div class="calif-print-head-block"></div>
                      <button type="button" class="calif-btn-del calif-no-print" aria-label="Eliminar actividad <?= (int)($ci + 1) ?>">Eliminar</button>
                    </th>
                  <?php endforeach; ?>
                  <th class="calif-prom-col" rowspan="2" scope="col">Promedio</th>
                </tr>
                <tr id="calif_head_row_semantic" class="calif-print-only-thead-row">
                  <?php foreach ($calif_actividades_render as $ci => $act):
                      $calif_aid = (int)($act['id'] ?? 0);
                      $act_f = (string)($act['fecha'] ?? '');
                      $calif_fecha_txt = '—';
                      if ($act_f !== '' && $act_f !== '0000-00-00' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $act_f)) {
                          $calif_fecha_txt = date('d/m/Y', strtotime($act_f));
                      } elseif ($act_f !== '' && $act_f !== '0000-00-00') {
                          $calif_fecha_txt = $act_f;
                      }
                      $calif_nom_txt = trim((string)($act['nombre'] ?? ''));
                      if ($calif_nom_txt === '') {
                          $calif_nom_txt = '—';
                      }
                      ?>
                    <th class="calif-activity-semantic" data-actividad-id="<?= $calif_aid ?>" scope="col">
                      <div class="calif-sem-stack">
                        <div class="calif-sem-line"><strong>Fecha</strong><br><span class="v-fecha"><?= h($calif_fecha_txt) ?></span></div>
                        <div class="calif-sem-line"><strong>Actividad</strong><br><span class="v-nombre"><?= h($calif_nom_txt) ?></span></div>
                        <div class="calif-sem-line"><strong>Rasgo</strong><br><span class="v-rasgo">—</span></div>
                        <div class="calif-sem-line"><strong>Calificación</strong></div>
                      </div>
                    </th>
                  <?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($calif_alumnos as $idx => $al):
                    $calif_al_id = (int)($al['id'] ?? 0);
                    ?>
                  <tr class="calif-row" data-row="<?= (int)$idx ?>" data-alumno-id="<?= $calif_al_id ?>">
                    <td class="calif-sticky-nl"><?= h((string)($al['nl'] !== '' && $al['nl'] !== null ? $al['nl'] : (string)($idx + 1))) ?></td>
                    <td class="calif-sticky-nombre"><?= h($al['nombre']) ?></td>
                    <?php foreach ($calif_actividades_render as $c => $act):
                        $calif_col_aid = (int)($act['id'] ?? 0);
                        $calif_cell_val = '';
                        if ($calif_col_aid > 0 && $calif_al_id > 0 && isset($calif_notas_map[$calif_col_aid][$calif_al_id])) {
                            $v0 = $calif_notas_map[$calif_col_aid][$calif_al_id];
                            if ($v0 !== null && $v0 !== '') {
                                $calif_cell_val = (string)(int)$v0;
                            }
                        }
                        ?>
                      <td class="calif-act-cell">
                        <input class="calif-input" type="number" min="5" max="10" step="1" inputmode="numeric" placeholder="—" aria-label="Calificación columna <?= (int)($c + 1) ?>" value="<?= h($calif_cell_val) ?>" data-last-saved="<?= h($calif_cell_val) ?>">
                        <span class="calif-print-val"></span>
                      </td>
                    <?php endforeach; ?>
                    <td class="calif-prom">—</td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <p class="mini calif-no-print" style="margin-top:12px;">Las notas se guardan en MySQL cuando existen periodo y actividades en servidor. Use <strong>Cambiar grupo</strong> para otro grupo o materia (recarga la página).</p>
      </div>
      <template id="calif_tpl_act_head">
        <th class="calif-activity-col" data-actividad-id="0">
          <div class="calif-act-label">Actividad</div>
          <input type="text" class="calif-act-nombre" value="" placeholder="Nombre de la actividad" aria-label="Nombre personalizado">
          <input type="date" class="calif-act-fecha" value="" aria-label="Fecha de la actividad">
          <div class="calif-print-head-block"></div>
          <button type="button" class="calif-btn-del calif-no-print" aria-label="Eliminar esta actividad">Eliminar</button>
        </th>
      </template>
      <template id="calif_tpl_act_cell">
        <td class="calif-act-cell"><input class="calif-input" type="number" min="5" max="10" step="1" inputmode="numeric" placeholder="—" aria-label="Calificación" value="" data-last-saved=""><span class="calif-print-val"></span></td>
      </template>
      <template id="calif_tpl_act_head_sem">
        <th class="calif-activity-semantic" data-actividad-id="0" scope="col">
          <div class="calif-sem-stack">
            <div class="calif-sem-line"><strong>Fecha</strong><br><span class="v-fecha">—</span></div>
            <div class="calif-sem-line"><strong>Actividad</strong><br><span class="v-nombre">—</span></div>
            <div class="calif-sem-line"><strong>Rasgo</strong><br><span class="v-rasgo">—</span></div>
            <div class="calif-sem-line"><strong>Calificación</strong></div>
          </div>
        </th>
      </template>
      <script>
      (function () {
        function countActs(table) {
          return table.querySelectorAll('thead th.calif-activity-col').length;
        }
        function renumberActLabels(row) {
          if (!row) return;
          var ths = row.querySelectorAll('th.calif-activity-col');
          for (var i = 0; i < ths.length; i++) {
            var num = i + 1;
            var lab = ths[i].querySelector('.calif-act-label');
            if (lab) lab.textContent = 'Actividad ' + num;
            var nm = ths[i].querySelector('.calif-act-nombre');
            if (nm) nm.setAttribute('aria-label', 'Nombre personalizado, actividad ' + num);
            var fd = ths[i].querySelector('.calif-act-fecha');
            if (fd) fd.setAttribute('aria-label', 'Fecha, actividad ' + num);
            var db = ths[i].querySelector('.calif-btn-del');
            if (db) db.setAttribute('aria-label', 'Eliminar actividad ' + num);
          }
        }
        function effectiveVal(raw) {
          if (raw === '' || raw === null || raw === undefined) return 5;
          var v = parseInt(raw, 10);
          if (isNaN(v)) return 5;
          if (v < 5) v = 5;
          if (v > 10) v = 10;
          return v;
        }
        function promedioEntero(suma, n) {
          if (n <= 0) return 0;
          var pr = suma / n;
          var i = Math.floor(pr);
          var f = pr - i;
          if (f >= 0.6) return i + 1;
          return i;
        }
        function rangoClass(p) {
          if (p <= 6) return 'calif-rango-rojo';
          if (p <= 8) return 'calif-rango-amarillo';
          return 'calif-rango-verde';
        }
        function tintForEffective(ev) {
          if (ev <= 6) return 'calif-tint-rojo';
          if (ev <= 8) return 'calif-tint-amarillo';
          return 'calif-tint-verde';
        }
        function syncRow(tr, table) {
          var n = countActs(table);
          var inputs = tr.querySelectorAll('input.calif-input');
          var suma = 0;
          for (var i = 0; i < n && i < inputs.length; i++) {
            var ev = effectiveVal(inputs[i].value);
            suma += ev;
            inputs[i].classList.remove('calif-tint-rojo', 'calif-tint-amarillo', 'calif-tint-verde');
            if (String(inputs[i].value).trim() !== '') {
              inputs[i].classList.add(tintForEffective(ev));
            }
          }
          var tdProm = tr.querySelector('.calif-prom');
          if (!tdProm) return;
          var prom = promedioEntero(suma, n);
          tdProm.textContent = String(prom);
          tdProm.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
          tdProm.classList.add(rangoClass(prom));
        }
        function syncAll(table) {
          Array.prototype.forEach.call(table.querySelectorAll('tr.calif-row'), function (tr) {
            syncRow(tr, table);
          });
        }
        function actCellColIndex(td) {
          var row = td.parentElement;
          var cells = row.querySelectorAll('td.calif-act-cell');
          return Array.prototype.indexOf.call(cells, td);
        }
        function focusCalifAt(tr, colIdx) {
          if (!tr || !tr.classList.contains('calif-row')) return false;
          var cells = tr.querySelectorAll('td.calif-act-cell');
          var inp = cells[colIdx] && cells[colIdx].querySelector('input.calif-input');
          if (inp) {
            inp.focus();
            if (typeof inp.select === 'function') inp.select();
            return true;
          }
          return false;
        }
        function nextCalifRow(tr, dir) {
          var n = tr;
          while (n) {
            n = dir < 0 ? n.previousElementSibling : n.nextElementSibling;
            if (n && n.classList && n.classList.contains('calif-row')) return n;
          }
          return null;
        }
        var table = document.getElementById('calif-prueba-table');
        if (!table) return;
        var califPeriodoId = <?= (int)$calif_periodo_id ?>;
        var califApiUrl = <?= json_encode($sigae_app_file . '?page=calif_prueba_api', JSON_UNESCAPED_SLASHES) ?>;
        var statusEl = document.getElementById('calif_save_status');
        var btnSaveAll = document.getElementById('calif_btn_save_all');
        var btnPrint = document.getElementById('calif_btn_print');
        var savedTimer = null;
        function setSaveStatus(mode, msg) {
          if (savedTimer) {
            clearTimeout(savedTimer);
            savedTimer = null;
          }
          if (!statusEl) return;
          statusEl.className = 'calif-save-status';
          if (mode === 'saving') {
            statusEl.textContent = 'Guardando...';
            statusEl.classList.add('calif-save-saving');
          } else if (mode === 'saved') {
            statusEl.textContent = msg || 'Guardado';
            statusEl.classList.add('calif-save-saved');
            savedTimer = setTimeout(function () {
              statusEl.textContent = '';
              statusEl.className = 'calif-save-status';
            }, 2200);
          } else if (mode === 'error') {
            statusEl.textContent = msg || 'Error al guardar';
            statusEl.classList.add('calif-save-error');
          } else {
            statusEl.textContent = '';
          }
        }
        function postCalifJson(action, payload) {
          payload = payload || {};
          payload.action = action;
          return fetch(califApiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          }).then(function (r) { return r.json(); });
        }
        function actividadIdForInput(inp) {
          var td = inp.closest('td.calif-act-cell');
          if (!td) return 0;
          var tr = td.parentElement;
          var cells = tr.querySelectorAll('td.calif-act-cell');
          var idx = Array.prototype.indexOf.call(cells, td);
          var ths = table.querySelectorAll('thead th.calif-activity-col');
          var th = ths[idx];
          if (!th) return 0;
          return parseInt(th.getAttribute('data-actividad-id') || '0', 10) || 0;
        }
        function saveCalifCell(inp, force) {
          if (!califPeriodoId || !inp) return Promise.resolve({ ok: true });
          var aid = actividadIdForInput(inp);
          var tr = inp.closest('tr');
          var alumId = parseInt(tr.getAttribute('data-alumno-id') || '0', 10) || 0;
          if (!aid || !alumId) return Promise.resolve({ ok: true });
          var v = String(inp.value).trim();
          var last = inp.getAttribute('data-last-saved');
          if (last === null) last = '';
          if (!force && v === last) return Promise.resolve({ ok: true });
          setSaveStatus('saving');
          var payload = {
            periodo_id: califPeriodoId,
            actividad_id: aid,
            alumno_id: alumId,
            valor: v === '' ? null : parseInt(v, 10)
          };
          return postCalifJson('save_cell', payload).then(function (res) {
            if (res && res.ok) {
              inp.setAttribute('data-last-saved', v);
              setSaveStatus('saved');
            } else {
              setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            }
            return res;
          }).catch(function () {
            setSaveStatus('error');
            return { ok: false };
          });
        }
        function syncCalifMetaTh(th) {
          if (!califPeriodoId || !th) return Promise.resolve({ ok: true });
          var aid = parseInt(th.getAttribute('data-actividad-id') || '0', 10) || 0;
          if (!aid) return Promise.resolve({ ok: true });
          var n = th.querySelector('.calif-act-nombre');
          var f = th.querySelector('.calif-act-fecha');
          setSaveStatus('saving');
          return postCalifJson('sync_actividad_meta', {
            periodo_id: califPeriodoId,
            actividad_id: aid,
            nombre: n ? n.value : '',
            fecha: f ? f.value : ''
          }).then(function (res) {
            if (res && res.ok) setSaveStatus('saved');
            else setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            return res;
          }).catch(function () {
            setSaveStatus('error');
            return { ok: false };
          });
        }
        function formatFechaYmd(s) {
          s = String(s || '').trim();
          if (!s || s === '0000-00-00') return '—';
          var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s);
          if (!m) return s;
          return m[3] + '/' + m[2] + '/' + m[1];
        }
        function fillCalifPrintVals() {
          Array.prototype.forEach.call(table.querySelectorAll('td.calif-act-cell'), function (td) {
            var inp = td.querySelector('.calif-input');
            var sp = td.querySelector('.calif-print-val');
            if (inp && sp) sp.textContent = String(inp.value).trim() === '' ? '—' : String(inp.value).trim();
          });
          var semRow = document.getElementById('calif_head_row_semantic');
          var headActs = table.querySelectorAll('#calif_head_row th.calif-activity-col');
          var semActs = semRow ? semRow.querySelectorAll('th.calif-activity-semantic') : [];
          for (var si = 0; si < headActs.length; si++) {
            var th = headActs[si];
            var n = th.querySelector('.calif-act-nombre');
            var f = th.querySelector('.calif-act-fecha');
            var blk = th.querySelector('.calif-print-head-block');
            if (blk) {
              var nt = n && String(n.value).trim() !== '' ? String(n.value).trim() : '—';
              var ftRaw = f && f.value ? String(f.value).trim() : '';
              blk.textContent = nt + ' · ' + (ftRaw !== '' ? formatFechaYmd(ftRaw) : '—');
            }
            var sh = semActs[si];
            if (sh) {
              var vf = sh.querySelector('.v-fecha');
              var vn = sh.querySelector('.v-nombre');
              if (vf) {
                var fr = f && f.value ? String(f.value).trim() : '';
                vf.textContent = fr !== '' ? formatFechaYmd(fr) : '—';
              }
              if (vn) vn.textContent = n && String(n.value).trim() !== '' ? String(n.value).trim() : '—';
            }
          }
        }
        var scrollMain = document.getElementById('calif_scroll_main');
        var scrollTop = document.getElementById('calif_scroll_top');
        var scrollSync = document.getElementById('calif_scroll_sync');
        var tplH = document.getElementById('calif_tpl_act_head');
        var tplSem = document.getElementById('calif_tpl_act_head_sem');
        var tplC = document.getElementById('calif_tpl_act_cell');
        var headRow = document.getElementById('calif_head_row');
        var semRow = document.getElementById('calif_head_row_semantic');
        var btnAdd = document.getElementById('calif_btn_add_act');
        var syncing = false;
        function sizeTopScroll() {
          if (!scrollMain || !scrollSync) return;
          scrollSync.style.width = scrollMain.scrollWidth + 'px';
        }
        function bindScrollSync() {
          if (!scrollMain || !scrollTop) return;
          scrollTop.addEventListener('scroll', function () {
            if (syncing) return;
            syncing = true;
            scrollMain.scrollLeft = scrollTop.scrollLeft;
            syncing = false;
          });
          scrollMain.addEventListener('scroll', function () {
            if (syncing) return;
            syncing = true;
            scrollTop.scrollLeft = scrollMain.scrollLeft;
            syncing = false;
          });
        }
        bindScrollSync();
        window.addEventListener('resize', function () { sizeTopScroll(); });
        function defaultDateStr() {
          var d = new Date();
          var m = String(d.getMonth() + 1).padStart(2, '0');
          var day = String(d.getDate()).padStart(2, '0');
          return d.getFullYear() + '-' + m + '-' + day;
        }
        if (btnAdd && tplH && tplC && headRow) {
          btnAdd.addEventListener('click', function () {
            if (!califPeriodoId) {
              window.alert('No hay periodo de calificaciones en el servidor. Revise MySQL y las tablas calif_*.');
              return;
            }
            var promTh = headRow.querySelector('th.calif-prom-col');
            var d = defaultDateStr();
            setSaveStatus('saving');
            postCalifJson('create_actividad', { periodo_id: califPeriodoId, nombre: '', fecha: d }).then(function (res) {
              if (!res || !res.ok || !res.id) {
                setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
                return;
              }
              var fragH = tplH.content.cloneNode(true);
              var newTh = fragH.querySelector('th');
              if (!newTh) return;
              newTh.setAttribute('data-actividad-id', String(res.id));
              var fe = newTh.querySelector('.calif-act-fecha');
              if (fe) fe.value = d;
              headRow.insertBefore(fragH, promTh);
              if (semRow && tplSem) {
                var fragSem = tplSem.content.cloneNode(true);
                var semTh = fragSem.querySelector('th');
                if (semTh) {
                  semTh.setAttribute('data-actividad-id', String(res.id));
                  var vfe = semTh.querySelector('.v-fecha');
                  var vno = semTh.querySelector('.v-nombre');
                  if (vfe) vfe.textContent = formatFechaYmd(d);
                  if (vno) vno.textContent = '—';
                }
                semRow.appendChild(fragSem);
              }
              Array.prototype.forEach.call(table.querySelectorAll('tr.calif-row'), function (tr) {
                var promTd = tr.querySelector('.calif-prom');
                var fragC = tplC.content.cloneNode(true);
                tr.insertBefore(fragC, promTd);
              });
              renumberActLabels(headRow);
              syncAll(table);
              sizeTopScroll();
              setSaveStatus('saved');
            }).catch(function () { setSaveStatus('error'); });
          });
        }
        if (btnSaveAll) {
          btnSaveAll.addEventListener('click', function () {
            if (!califPeriodoId) return;
            var btn = this;
            btn.disabled = true;
            setSaveStatus('saving');
            var ths = table.querySelectorAll('thead th.calif-activity-col');
            var inps = table.querySelectorAll('input.calif-input');
            var chain = Promise.resolve(true);
            Array.prototype.forEach.call(ths, function (th) {
              chain = chain.then(function () { return syncCalifMetaTh(th); });
            });
            Array.prototype.forEach.call(inps, function (inp) {
              chain = chain.then(function () { return saveCalifCell(inp, true); });
            });
            chain.then(function () {
              setSaveStatus('saved');
              btn.disabled = false;
            }).catch(function () {
              setSaveStatus('error');
              btn.disabled = false;
            });
          });
        }
        if (btnPrint) {
          btnPrint.addEventListener('click', function () {
            fillCalifPrintVals();
            window.print();
          });
        }
        window.addEventListener('beforeprint', function () {
          if (table) fillCalifPrintVals();
        });
        table.addEventListener('blur', function (e) {
          var t = e.target;
          if (!t || !t.classList) return;
          if (t.classList.contains('calif-input')) {
            saveCalifCell(t, true);
          }
          if (t.classList.contains('calif-act-nombre') || t.classList.contains('calif-act-fecha')) {
            var th = t.closest('th.calif-activity-col');
            if (th) syncCalifMetaTh(th);
          }
        }, true);
        table.addEventListener('click', function (e) {
          var delBtn = e.target.closest('.calif-btn-del');
          if (!delBtn || !table.contains(delBtn)) return;
          if (countActs(table) <= 1) {
            window.alert('Debe quedar al menos una actividad.');
            return;
          }
          if (!window.confirm('¿Eliminar esta actividad? Se borrarán las calificaciones de esa columna en el servidor.')) return;
          var th = delBtn.closest('th.calif-activity-col');
          if (!th || !headRow.contains(th)) return;
          var idx = Array.prototype.indexOf.call(headRow.querySelectorAll('th.calif-activity-col'), th);
          var aid = parseInt(th.getAttribute('data-actividad-id') || '0', 10) || 0;
          function removeDom() {
            th.remove();
            if (semRow) {
              var semThs = semRow.querySelectorAll('th.calif-activity-semantic');
              if (semThs[idx]) semThs[idx].remove();
            }
            Array.prototype.forEach.call(table.querySelectorAll('tr.calif-row'), function (tr) {
              var cells = tr.querySelectorAll('td.calif-act-cell');
              if (cells[idx]) cells[idx].remove();
            });
            renumberActLabels(headRow);
            syncAll(table);
            sizeTopScroll();
          }
          if (califPeriodoId > 0 && aid > 0) {
            setSaveStatus('saving');
            postCalifJson('delete_actividad', { periodo_id: califPeriodoId, actividad_id: aid }).then(function (res) {
              if (res && res.ok) {
                removeDom();
                setSaveStatus('saved');
              } else {
                setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
              }
            }).catch(function () { setSaveStatus('error'); });
          } else {
            removeDom();
          }
        });
        table.addEventListener('keydown', function (e) {
          var t = e.target;
          if (!t || !t.classList || !t.classList.contains('calif-input')) return;
          var td = t.closest('td.calif-act-cell');
          if (!td) return;
          var tr = td.closest('tr');
          var colIdx = actCellColIndex(td);
          if (colIdx < 0) return;
          if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
            e.preventDefault();
            var ntr = nextCalifRow(tr, e.key === 'ArrowUp' ? -1 : 1);
            if (ntr) focusCalifAt(ntr, colIdx);
            return;
          }
          if (e.key === 'Enter') {
            e.preventDefault();
            var ntr2 = nextCalifRow(tr, 1);
            if (ntr2) focusCalifAt(ntr2, colIdx);
          }
        });
        table.addEventListener('input', function (e) {
          if (e.target && e.target.classList && e.target.classList.contains('calif-input')) {
            syncRow(e.target.closest('tr'), table);
          }
        });
        table.addEventListener('change', function (e) {
          if (e.target && e.target.classList && e.target.classList.contains('calif-input')) {
            var v = e.target.value;
            if (v !== '') {
              var n = parseInt(v, 10);
              if (!isNaN(n)) {
                if (n < 5) e.target.value = '5';
                if (n > 10) e.target.value = '10';
              }
            }
            syncRow(e.target.closest('tr'), table);
            saveCalifCell(e.target, true);
          }
        });
        renumberActLabels(headRow);
        syncAll(table);
        sizeTopScroll();
        setTimeout(sizeTopScroll, 50);
      })();
      </script>
      <?php endif; ?>

    <?php elseif ($page === 'hoja_evaluacion'): ?>
      <?php
        require_login();
        require_once __DIR__ . '/calif_ensure_schema.php';
        $eval_esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $eval_grado = trim((string)$grado);
        $eval_grupo = trim((string)$grupo);
        $eval_materia = trim((string)$materia);
        $eval_trimestre = $trimestre;
        $eval_periodo_nombre = 'Trimestre ' . (int)$eval_trimestre;
        if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])) {
            $eval_f_ini = (string)$sigae_periodo_ctx['f_ini'];
            $eval_f_fin = (string)$sigae_periodo_ctx['f_fin'];
            $eval_periodo_nombre = (string)$sigae_periodo_ctx['nombre'];
        } else {
            [$eval_f_ini, $eval_f_fin] = eval_trimestre_rango_fechas((int)$eval_trimestre);
        }
        $eval_rows_db = $eval_esc !== '' ? admin_fetch_grupos($eval_esc) : [];
        $eval_rows_by_combo = [];
        foreach ($eval_rows_db as $_gr) {
            $gd = trim((string)($_gr['grado'] ?? ''));
            $gp = trim((string)($_gr['grupo'] ?? ''));
            if ($gd === '' || $gp === '') {
                continue;
            }
            $key = $gd . '|' . $gp;
            $rid = isset($_gr['id']) ? (int)$_gr['id'] : 0;
            if (!isset($eval_rows_by_combo[$key])) {
                $eval_rows_by_combo[$key] = $_gr;
            } else {
                $exist = $eval_rows_by_combo[$key];
                $eid = isset($exist['id']) ? (int)$exist['id'] : PHP_INT_MAX;
                if ($rid > 0 && ($eid === 0 || $rid < $eid)) {
                    $eval_rows_by_combo[$key] = $_gr;
                }
            }
        }
        $eval_rows_ok = array_values($eval_rows_by_combo);
        usort($eval_rows_ok, static function ($a, $b): int {
            $ga = (int)preg_replace('/\D+/', '', (string)($a['grado'] ?? ''));
            $gb = (int)preg_replace('/\D+/', '', (string)($b['grado'] ?? ''));
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            return strcmp((string)($a['grupo'] ?? ''), (string)($b['grupo'] ?? ''));
        });
        $eval_materias_rows = $eval_esc !== '' ? selector_fetch_materias($eval_esc) : [];
        if (!$eval_materias_rows) {
            $eval_materias_rows = selector_fetch_materias('');
        }
        $eval_materia_nombres = [];
        foreach ($eval_materias_rows as $mr) {
            $nm = trim((string)($mr['nombre'] ?? ''));
            if ($nm !== '' && !in_array($nm, $eval_materia_nombres, true)) {
                $eval_materia_nombres[] = $nm;
            }
        }
        if ($eval_materia !== '' && !in_array($eval_materia, $eval_materia_nombres, true) && $eval_materia_nombres) {
            $eval_materia = $eval_materia_nombres[0];
        }
        $eval_alumnos = [];
        $eval_gid = null;
        if ($eval_esc !== '') {
            foreach (admin_fetch_grupos($eval_esc) as $g_row) {
                $gg = trim((string)($g_row['grado'] ?? ''));
                $gl = trim((string)($g_row['grupo'] ?? ''));
                if ($gg !== $eval_grado || $gl !== $eval_grupo) {
                    continue;
                }
                $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
                if ($cid > 0 && ($eval_gid === null || $cid < $eval_gid)) {
                    $eval_gid = $cid;
                }
            }
            if ($eval_gid !== null && $eval_gid > 0) {
                foreach (admin_fetch_alumnos($eval_esc, $eval_gid, '') as $r) {
                    if (isset($r['activo']) && (int)$r['activo'] !== 1) {
                        continue;
                    }
                    $eval_alumnos[] = [
                        'id' => (string)($r['id'] ?? ''),
                        'nl' => $r['numero_lista'] ?? '',
                        'nombre' => (string)($r['nombre'] ?? ''),
                    ];
                }
            }
        }
        if ($eval_alumnos) {
            usort($eval_alumnos, static function ($a, $b): int {
                $na = trim((string)($a['nl'] ?? ''));
                $nb = trim((string)($b['nl'] ?? ''));
                if ($na !== '' && $nb !== '') {
                    $cmp = (int)$na <=> (int)$nb;
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                } elseif ($na !== '' && $nb === '') {
                    return -1;
                } elseif ($na === '' && $nb !== '') {
                    return 1;
                }
                return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
            });
        }
        $eval_escuela_label = '—';
        if ($eval_esc !== '') {
            $eval_escuela_label = isset($escuelas_sigae[$eval_esc]) ? $escuelas_sigae[$eval_esc] : $eval_esc;
        }
        $eval_grupo_key = $eval_grado . $eval_grupo;
        $eval_calif_periodo_id = 0;
        $eval_calif_actividades = [];
        $eval_calif_notas_map = [];
        $eval_hoja_id = 0;
        $eval_columnas_render = [];
        $eval_valores_map = [];
        $eval_pct_prom_hoja = 0.0;
        $eval_faltas_por_alumno = [];
        $eval_pdo = sigae_pdo();
        if ($eval_pdo) {
            eval_ensure_schema($eval_pdo);
        }
        if (
            $eval_pdo
            && $eval_esc !== ''
            && $eval_gid !== null
            && $eval_gid > 0
            && $eval_materia !== ''
            && $eval_alumnos
        ) {
            try {
                calif_ensure_schema($eval_pdo);
                $eval_calif_periodo_id = calif_prueba_lookup_periodo_id($eval_pdo, (int)$eval_gid, $eval_materia, (int)$eval_trimestre);
                if ($eval_calif_periodo_id > 0) {
                    foreach (calif_prueba_fetch_actividades($eval_pdo, $eval_calif_periodo_id) as $ar) {
                        $fid = (string)($ar['fecha_actividad'] ?? '');
                        $eval_calif_actividades[] = [
                            'id' => (int)($ar['id'] ?? 0),
                            'nombre' => (string)($ar['nombre'] ?? ''),
                            'fecha' => ($fid !== '' && $fid !== '0000-00-00') ? $fid : '',
                        ];
                    }
                    $eval_calif_notas_map = calif_prueba_fetch_notas_map($eval_pdo, $eval_calif_periodo_id);
                }
                $eval_faltas_por_alumno = asistencias_resumen_fetch_totales_por_alumno(
                    $eval_esc,
                    (int)$eval_gid,
                    $eval_materia,
                    $eval_f_ini,
                    $eval_f_fin
                );
                $eval_hoja_id = eval_prueba_ensure_hoja(
                    $eval_pdo,
                    $eval_esc,
                    (int)$eval_gid,
                    $eval_grupo_key,
                    $eval_materia,
                    (int)$eval_trimestre,
                    $eval_calif_periodo_id > 0 ? $eval_calif_periodo_id : null
                );
                eval_seed_columnas($eval_pdo, $eval_hoja_id);
                $eval_columnas_render = eval_fetch_columnas($eval_pdo, $eval_hoja_id);
                $eval_valores_map = eval_fetch_valores_map($eval_pdo, $eval_hoja_id);
                $stPctPh = $eval_pdo->prepare('SELECT porcentaje_prom_hoja FROM eval_hojas WHERE id = :id LIMIT 1');
                $stPctPh->execute([':id' => $eval_hoja_id]);
                $rowPctPh = $stPctPh->fetch(PDO::FETCH_ASSOC);
                if ($rowPctPh) {
                    $eval_pct_prom_hoja = (float)($rowPctPh['porcentaje_prom_hoja'] ?? 0);
                }
            } catch (Throwable $e) {
                $eval_hoja_id = 0;
                $eval_columnas_render = [];
                $eval_valores_map = [];
                $eval_pct_prom_hoja = 0.0;
            }
        }
        $eval_pct_total = (float)$eval_pct_prom_hoja;
        foreach ($eval_columnas_render as $_ec) {
            $eval_pct_total += (float)($_ec['porcentaje'] ?? 0);
        }
      ?>
      <style>
        .eval-prueba-wrap { max-width: 100%; }
        .eval-prueba-table { border-collapse: collapse; min-width: 720px; font-size: 14px; }
        .eval-prueba-table th, .eval-prueba-table td { border: 1px solid var(--line, #c8d4e3); padding: 8px 10px; vertical-align: middle; }
        .eval-prueba-table thead th { background: #eef4fb; color: var(--primary); font-weight: 800; text-align: center; }
        .eval-prueba-table .eval-sticky-nl {
          position: sticky; left: 0; z-index: 4; background: #eef4fb; font-weight: 700; text-align: center; min-width: 52px;
        }
        .eval-prueba-table .eval-sticky-nombre {
          position: sticky; left: 52px; z-index: 4; background: #eef4fb; min-width: 200px; max-width: 260px;
          box-shadow: 6px 0 12px -6px rgba(0,0,0,.12); text-align: left;
        }
        .eval-prueba-table tbody .eval-sticky-nl { z-index: 3; background: #fff; }
        .eval-prueba-table tbody .eval-sticky-nombre { z-index: 3; background: #fff; }
        .eval-prueba-table th.eval-final-col, .eval-prueba-table td.eval-td-final {
          position: sticky; right: 0; z-index: 5; min-width: 88px; text-align: center; font-weight: 800;
          box-shadow: -8px 0 14px -8px rgba(0,0,0,.15); background: #eef4fb;
        }
        .eval-prueba-table td.eval-td-final { z-index: 4; background: #fff; }
        .eval-prueba-table td.eval-td-final.calif-rango-rojo { background: #fde8e8 !important; }
        .eval-prueba-table td.eval-td-final.calif-rango-amarillo { background: #fff8e1 !important; }
        .eval-prueba-table td.eval-td-final.calif-rango-verde { background: #e8f5e9 !important; }
        .eval-prueba-table th.eval-col-eval { font-weight: 700; min-width: 132px; vertical-align: top; z-index: 1; }
        .eval-prueba-table th.eval-th-prom-hoja {
          font-size: 11px; line-height: 1.3; font-weight: 800; max-width: 150px; hyphens: auto;
        }
        .eval-prueba-table th.eval-th-prom-hoja-pct { vertical-align: top; min-width: 112px; max-width: 140px; }
        .eval-prueba-table th.eval-th-prom-hoja-pct .eval-prom-hoja-label {
          font-size: 11px; font-weight: 800; color: var(--primary); margin-bottom: 6px; line-height: 1.2;
        }
        .eval-prueba-table th.eval-final-col { min-width: 118px; font-size: 12px; line-height: 1.25; }
        .eval-prueba-table .eval-col-nombre { width: 100%; max-width: 148px; box-sizing: border-box; padding: 5px 6px; border: 1px solid #b8c8dc; border-radius: 8px; font-size: 11px; font-weight: 600; margin-bottom: 4px; }
        .eval-prueba-table .eval-col-pct {
          width: 100%; max-width: 148px; box-sizing: border-box; padding: 4px 6px; border: 1px solid #b8c8dc; border-radius: 8px; font-size: 12px; text-align: center;
        }
        .eval-prueba-table .eval-prom-hoja-pct {
          width: 100%; max-width: 148px; box-sizing: border-box; padding: 4px 6px; border: 1px solid #b8c8dc; border-radius: 8px; font-size: 12px; text-align: center;
        }
        .eval-prueba-table td.eval-td-prom-hoja.calif-rango-rojo, .eval-prueba-table td.eval-td-prom-hoja.calif-rango-amarillo, .eval-prueba-table td.eval-td-prom-hoja.calif-rango-verde { font-weight: 800; }
        .eval-prueba-table tr.eval-avg-row td { background: #f1f5f9 !important; font-weight: 800; }
        .eval-prueba-table tr.eval-avg-row td.eval-sticky-nl, .eval-prueba-table tr.eval-avg-row td.eval-sticky-nombre { background: #e2e8f0 !important; }
        .eval-pct-warn { font-size: 13px; font-weight: 700; color: #92400e; margin-left: 8px; }
        .eval-print-header { display: none; }
        .eval-print-val { display: none; }
        .eval-print-head-block { display: none; }
        @media print {
          body * { visibility: hidden; }
          .eval-prueba-print-root, .eval-prueba-print-root * { visibility: visible; }
          .eval-prueba-print-root { position: absolute; left: 0; top: 0; width: 100%; max-width: 100%; padding: 12px; box-sizing: border-box; }
          .eval-no-print, .eval-prueba-scroll-top, .eval-scroll-hint, .topbar, .page-wrap > .topbar { display: none !important; visibility: hidden !important; }
          .eval-print-header { display: block !important; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 2px solid #0b2c5f; }
          .eval-print-header h2 { margin: 0 0 6px; font-size: 18px; color: #0b2c5f; }
          .eval-print-header .eval-print-meta { font-size: 12px; line-height: 1.5; color: #333; }
          .eval-prueba-print-root .eval-prueba-scroll { overflow: visible !important; border: none !important; box-shadow: none !important; }
          .eval-prueba-print-root table { min-width: 0 !important; font-size: 10px; }
          .eval-prueba-print-root th, .eval-prueba-print-root td { border: 1px solid #333 !important; padding: 5px !important; }
          .eval-prueba-print-root th.eval-th-prom-hoja { font-size: 8px !important; max-width: none !important; }
          .eval-prueba-print-root th.eval-final-col { font-size: 9px !important; min-width: 0 !important; }
          .eval-prueba-print-root .eval-sticky-nl, .eval-prueba-print-root .eval-sticky-nombre, .eval-prueba-print-root th.eval-final-col, .eval-prueba-print-root td.eval-td-final { position: static !important; box-shadow: none !important; background: #fff !important; }
          .eval-prueba-print-root input.eval-col-nombre, .eval-prueba-print-root input.eval-col-pct, .eval-prueba-print-root input.eval-prom-hoja-pct, .eval-prueba-print-root input.calif-input { display: none !important; }
          .eval-prueba-print-root .eval-print-val { display: inline !important; font-weight: 600; }
          .eval-prueba-print-root .eval-print-head-block { display: block !important; font-size: 9px; font-weight: 600; margin-top: 4px; color: #111; text-align: center; }
          .eval-prueba-print-root .eval-btn-del, .eval-prueba-print-root .eval-btn-add, .eval-prueba-print-root .eval-btn-save, .eval-prueba-print-root .eval-btn-print { display: none !important; }
        }
      </style>
      <form method="get" action="<?= h($sigae_app_file) ?>" class="calif-trim-bar eval-no-print" id="eval_form_trimestre">
        <input type="hidden" name="page" value="hoja_evaluacion">
        <input type="hidden" name="grado" value="<?= h($eval_grado) ?>">
        <input type="hidden" name="grupo" value="<?= h($eval_grupo) ?>">
        <input type="hidden" name="materia" value="<?= h($eval_materia) ?>">
        <?php $eval_pe_rows = ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['rows'])) ? $sigae_periodo_ctx['rows'] : []; ?>
        <?php if ($eval_pe_rows): ?>
        <input type="hidden" name="trimestre" value="<?= (int)$eval_trimestre ?>">
        <label for="eval_sel_periodo">Periodo</label>
        <select name="periodo_id" id="eval_sel_periodo" onchange="this.form.submit()" aria-label="Seleccionar periodo escolar">
          <?php foreach ($eval_pe_rows as $epr):
              $peid = (int)($epr['id'] ?? 0);
              if ($peid <= 0) {
                  continue;
              }
            ?>
            <option value="<?= $peid ?>" <?= $periodo_escuela_id === $peid ? 'selected' : '' ?>><?= h((string)($epr['nombre'] ?? 'Periodo')) ?> (<?= h((string)($epr['fecha_inicio'] ?? '')) ?> – <?= h((string)($epr['fecha_fin'] ?? '')) ?>)<?= ($epr['estado'] ?? '') === 'activo' ? ' · Activo' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <span class="calif-trim-active-tag" aria-current="true"><?= h($eval_periodo_nombre) ?></span>
        <?php else: ?>
        <label for="eval_sel_trimestre">Trimestre</label>
        <select name="trimestre" id="eval_sel_trimestre" onchange="this.form.submit()" aria-label="Seleccionar trimestre">
          <option value="1" <?= $eval_trimestre === 1 ? 'selected' : '' ?>>1.er trimestre</option>
          <option value="2" <?= $eval_trimestre === 2 ? 'selected' : '' ?>>2.o trimestre</option>
          <option value="3" <?= $eval_trimestre === 3 ? 'selected' : '' ?>>3.er trimestre</option>
        </select>
        <span class="calif-trim-active-tag" aria-current="true">Trimestre: <?= (int)$eval_trimestre ?></span>
        <?php endif; ?>
        <span class="eval-faltas-rango-hint" style="font-size:13px;font-weight:700;color:var(--primary2,#1d4e89);">Faltas (asistencias <?= h($eval_f_ini) ?> — <?= h($eval_f_fin) ?>)</span>
      </form>
      <div class="welcome-box eval-prueba-wrap" style="padding-bottom:0;">
        <h3>Hoja de evaluación</h3>
        <p>
          Grupo <strong><?= h($eval_grado) ?>°<?= h($eval_grupo) ?></strong>
          · <?= h($eval_materia !== '' ? $eval_materia : '—') ?>
          · periodo: <strong><?= h($eval_periodo_nombre) ?></strong>
          · faltas y promedio de calificaciones automáticos · porcentaje editable en Prom. hoja (entra en la ponderación) · calificación final automática (sin decimales, regla ≥0,6).
          <?php if ($eval_hoja_id > 0): ?>Los datos se guardan en MySQL al salir de cada celda o con <strong>Guardar cambios</strong>.<?php endif; ?>
        </p>
        <?php if ($eval_esc === ''): ?>
          <p class="notice">Seleccione una escuela para cargar alumnos.</p>
        <?php elseif (!$eval_rows_ok): ?>
          <p class="notice">No hay grupos en MySQL para esta escuela.</p>
        <?php elseif (!$eval_materia_nombres): ?>
          <p class="notice">No se pudieron cargar materias.</p>
        <?php elseif ($eval_gid === null || $eval_gid <= 0): ?>
          <p class="notice">El grado y grupo de la URL no coinciden con un grupo de la escuela.</p>
        <?php elseif (!$eval_alumnos): ?>
          <p class="notice">No hay alumnos activos en este grupo.</p>
        <?php endif; ?>

        <?php if ($eval_esc !== '' && $eval_rows_ok && $eval_materia_nombres): ?>
        <div class="calif-ctx-bar">
          <form method="get" action="<?= h($sigae_app_file) ?>" id="eval_ctx_form" class="calif-ctx-grid">
            <input type="hidden" name="page" value="hoja_evaluacion">
            <input type="hidden" name="trimestre" value="<?= (int)$eval_trimestre ?>">
            <input type="hidden" name="periodo_id" value="<?= (int)$periodo_escuela_id ?>">
            <input type="hidden" name="grado" id="eval_ctx_h_grado" value="<?= h($eval_grado) ?>">
            <input type="hidden" name="grupo" id="eval_ctx_h_grupo" value="<?= h($eval_grupo) ?>">
            <div class="field">
              <label for="eval_ctx_combo">Grado y grupo</label>
              <select id="eval_ctx_combo">
                <?php foreach ($eval_rows_ok as $_gr):
                    $g = trim((string)($_gr['grado'] ?? ''));
                    $p = trim((string)($_gr['grupo'] ?? ''));
                    $cv = $g . '|' . $p;
                    ?>
                  <option value="<?= h($cv) ?>" <?= ($eval_grado === $g && $eval_grupo === $p) ? 'selected' : '' ?>><?= h($g) ?>° <?= h($p) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="eval_ctx_materia">Materia</label>
              <select name="materia" id="eval_ctx_materia">
                <?php foreach ($eval_materia_nombres as $mn): ?>
                  <option value="<?= h($mn) ?>" <?= $eval_materia === $mn ? 'selected' : '' ?>><?= h($mn) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field" style="min-width:auto;">
              <label style="visibility:hidden">.</label>
              <button type="submit" class="btn">Cambiar grupo</button>
            </div>
          </form>
          <script>
          (function () {
            var c = document.getElementById('eval_ctx_combo');
            var hg = document.getElementById('eval_ctx_h_grado');
            var hu = document.getElementById('eval_ctx_h_grupo');
            if (!c || !hg || !hu) return;
            function sync() {
              var v = (c.value || '').split('|');
              hg.value = v[0] || '';
              hu.value = v[1] || '';
            }
            c.addEventListener('change', sync);
            sync();
          })();
          </script>
        </div>
        <?php endif; ?>

        <div class="calif-contexto-banner">
          <div class="calif-contexto-label">Grupo actual</div>
          <?php if ($eval_esc !== ''): ?>
            <div class="calif-contexto-text"><?= h($eval_escuela_label) ?> · <?= h($eval_grado) ?>°<?= h($eval_grupo) ?> · <?= h($eval_materia !== '' ? $eval_materia : '—') ?> · <strong><?= h($eval_periodo_nombre) ?></strong><?php if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])): ?> · <?= h($sigae_periodo_ctx['f_ini']) ?> — <?= h($sigae_periodo_ctx['f_fin']) ?><?php endif; ?></div>
          <?php else: ?>
            <div class="calif-contexto-text" style="opacity:.75;font-weight:600">Sin escuela seleccionada</div>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($eval_esc !== '' && $eval_gid !== null && $eval_gid > 0 && $eval_alumnos && $eval_columnas_render): ?>
      <div class="card eval-prueba-wrap eval-prueba-print-root" id="eval_print_root">
        <div class="eval-print-header">
          <h2>Hoja de evaluación</h2>
          <div class="eval-print-meta">
            <?= h($eval_escuela_label) ?> · Grupo <?= h($eval_grado) ?>°<?= h($eval_grupo) ?> · <?= h($eval_materia) ?> · <?= h($eval_periodo_nombre) ?><?php if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])): ?> (<?= h($sigae_periodo_ctx['f_ini']) ?> — <?= h($sigae_periodo_ctx['f_fin']) ?>)<?php endif; ?>
          </div>
        </div>
        <div class="calif-toolbar-row eval-no-print">
          <button type="button" class="calif-btn-save eval-btn-save" id="eval_btn_save_all">Guardar cambios</button>
          <button type="button" class="calif-btn-print eval-btn-print" id="eval_btn_print">Imprimir</button>
          <span class="eval-pct-warn" id="eval_pct_warn" aria-live="polite"><?= abs($eval_pct_total - 100.0) < 0.05 ? '' : 'Los porcentajes suman ' . h((string)round($eval_pct_total, 1)) . '% (ideal 100%).' ?></span>
          <span class="calif-save-status" id="eval_save_status" aria-live="polite"></span>
        </div>
        <p class="calif-scroll-hint eval-scroll-hint eval-no-print" id="eval_scroll_hint">Desplace horizontalmente para ver los criterios de evaluación y la columna de calificación final.</p>
        <div class="calif-scroll-dual">
          <div class="calif-prueba-scroll-top eval-prueba-scroll-top eval-no-print" id="eval_scroll_top" aria-hidden="true">
            <div class="calif-prueba-scroll-sync-inner" id="eval_scroll_sync"></div>
          </div>
          <div class="calif-prueba-scroll eval-prueba-scroll" id="eval_scroll_main" aria-label="Tabla de evaluación">
            <table class="eval-prueba-table" id="eval-hoja-table">
              <thead>
                <tr id="eval_head_row">
                  <th class="eval-sticky-nl" scope="col">N.L.</th>
                  <th class="eval-sticky-nombre" scope="col">Nombre</th>
                  <th scope="col">Faltas</th>
                  <th class="eval-th-prom-hoja eval-th-prom-hoja-pct" scope="col">
                    <div class="eval-prom-hoja-label">Prom. hoja</div>
                    <input type="number" class="eval-prom-hoja-pct" id="eval_prom_hoja_pct" min="0" max="100" step="0.01" value="<?= h((string)$eval_pct_prom_hoja) ?>" aria-label="Porcentaje Prom. hoja (calificación automática) (%)">
                    <div class="eval-print-head-block eval-print-prom-hoja"></div>
                  </th>
                  <?php foreach ($eval_columnas_render as $eci => $col):
                      $e_cid = (int)($col['id'] ?? 0);
                      $e_pct = (float)($col['porcentaje'] ?? 0);
                      $e_nom = (string)($col['nombre'] ?? '');
                      ?>
                    <th class="eval-col-eval" scope="col" data-columna-id="<?= $e_cid ?>">
                      <input type="text" class="eval-col-nombre" value="<?= h($e_nom) ?>" placeholder="Nombre del criterio" aria-label="Nombre del criterio <?= (int)($eci + 1) ?>">
                      <input type="number" class="eval-col-pct" min="0" max="100" step="0.01" value="<?= h((string)$e_pct) ?>" aria-label="Porcentaje del criterio <?= (int)($eci + 1) ?> (%)">
                      <div class="eval-print-head-block"></div>
                    </th>
                  <?php endforeach; ?>
                  <th class="eval-final-col" scope="col">Calificación final</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($eval_alumnos as $eidx => $eal):
                    $e_aid = (int)($eal['id'] ?? 0);
                    $e_prom_hoja = calif_promedio_alumno_desde_map($eval_calif_actividades, $eval_calif_notas_map, $e_aid);
                    $e_faltas = (int)($eval_faltas_por_alumno[(string)$e_aid]['faltas'] ?? 0);
                    $e_hay_prom_calif = $eval_calif_periodo_id > 0 && count($eval_calif_actividades) > 0;
                    $e_final = eval_final_ponderada(
                        $eval_columnas_render,
                        $eval_valores_map,
                        $e_aid,
                        $e_hay_prom_calif,
                        (int)$e_prom_hoja,
                        (float)$eval_pct_prom_hoja
                    );
                    ?>
                  <tr class="eval-row" data-row="<?= (int)$eidx ?>" data-alumno-id="<?= $e_aid ?>">
                    <td class="eval-sticky-nl"><?= h((string)($eal['nl'] !== '' && $eal['nl'] !== null ? $eal['nl'] : (string)($eidx + 1))) ?></td>
                    <td class="eval-sticky-nombre"><?= h($eal['nombre']) ?></td>
                    <td class="eval-td-faltas" data-faltas-fixed="<?= (int)$e_faltas ?>"><?= (int)$e_faltas ?></td>
                    <td class="eval-td-prom-hoja"<?php if ($e_hay_prom_calif): ?> data-prom-fixed="<?= (int)$e_prom_hoja ?>"<?php endif; ?>><?= $e_hay_prom_calif ? (int)$e_prom_hoja : '—' ?></td>
                    <?php foreach ($eval_columnas_render as $ec => $col):
                        $e_cid2 = (int)($col['id'] ?? 0);
                        $ev_raw = '';
                        if ($e_cid2 > 0 && $e_aid > 0 && isset($eval_valores_map[$e_cid2][$e_aid])) {
                            $vx = $eval_valores_map[$e_cid2][$e_aid];
                            if ($vx !== null && $vx !== '') {
                                $ev_raw = (string)(int)$vx;
                            }
                        }
                        ?>
                      <td class="eval-td-eval">
                        <input class="calif-input eval-input" type="number" min="5" max="10" step="1" inputmode="numeric" placeholder="—" aria-label="Calificación criterio <?= (int)($ec + 1) ?>" value="<?= h($ev_raw) ?>" data-last-saved="<?= h($ev_raw) ?>">
                        <span class="eval-print-val"></span>
                      </td>
                    <?php endforeach; ?>
                    <td class="eval-td-final" data-final-fixed="<?= (int)$e_final ?>"><?= (int)$e_final ?></td>
                  </tr>
                <?php endforeach; ?>
                <tr class="eval-avg-row" id="eval_avg_row">
                  <td class="eval-sticky-nl" colspan="2">Promedios grupo</td>
                  <td class="eval-avg-faltas" id="eval_avg_faltas">—</td>
                  <td class="eval-avg-prom-hoja" id="eval_avg_prom_hoja">—</td>
                  <?php foreach ($eval_columnas_render as $_): ?>
                    <td class="eval-avg-eval">—</td>
                  <?php endforeach; ?>
                  <td class="eval-td-final eval-avg-final" id="eval_avg_final">—</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
        <p class="mini eval-no-print" style="margin-top:12px;">Si no existe periodo en la hoja de calificaciones para este trimestre, «Prom. hoja» mostrará «—» (en la ponderación se usa 5 como valor base). Asigne un porcentaje a Prom. hoja si debe influir en la calificación final.</p>
      </div>
      <template id="eval_tpl_col_head">
        <th class="eval-col-eval" scope="col" data-columna-id="0">
          <input type="text" class="eval-col-nombre" value="" placeholder="Nombre del criterio" aria-label="Nombre del criterio">
          <input type="number" class="eval-col-pct" min="0" max="100" step="0.01" value="0" aria-label="Porcentaje (%)">
          <div class="eval-print-head-block"></div>
        </th>
      </template>
      <template id="eval_tpl_col_cell">
        <td class="eval-td-eval">
          <input class="calif-input eval-input" type="number" min="5" max="10" step="1" inputmode="numeric" placeholder="—" aria-label="Calificación" value="" data-last-saved="">
          <span class="eval-print-val"></span>
        </td>
      </template>
      <script>
      (function () {
        function countEvalCols(table) {
          return table.querySelectorAll('thead th.eval-col-eval').length;
        }
        function renumberEvalColLabels(row) {
          if (!row) return;
          var ths = row.querySelectorAll('th.eval-col-eval');
          for (var i = 0; i < ths.length; i++) {
            var num = i + 1;
            var lab = ths[i].querySelector('.eval-col-label');
            if (lab) lab.textContent = 'Criterio ' + num;
            var nm = ths[i].querySelector('.eval-col-nombre');
            if (nm) nm.setAttribute('aria-label', 'Nombre del criterio ' + num);
            var pc = ths[i].querySelector('.eval-col-pct');
            if (pc) pc.setAttribute('aria-label', 'Porcentaje del criterio ' + num + ' (%)');
          }
        }
        function effectiveVal(raw) {
          if (raw === '' || raw === null || raw === undefined) return 5;
          var v = parseInt(raw, 10);
          if (isNaN(v)) return 5;
          if (v < 5) v = 5;
          if (v > 10) v = 10;
          return v;
        }
        function redondeoCalific(x) {
          var pr = Number(x);
          if (isNaN(pr)) return 0;
          var i = Math.floor(pr);
          var f = pr - i;
          if (f >= 0.6) return i + 1;
          return i;
        }
        function promedioEntero(suma, n) {
          if (n <= 0) return 0;
          return redondeoCalific(suma / n);
        }
        function rangoClass(p) {
          if (p <= 6) return 'calif-rango-rojo';
          if (p <= 8) return 'calif-rango-amarillo';
          return 'calif-rango-verde';
        }
        function tintForEffective(ev) {
          if (ev <= 6) return 'calif-tint-rojo';
          if (ev <= 8) return 'calif-tint-amarillo';
          return 'calif-tint-verde';
        }
        function parsePct(el) {
          if (!el) return 0;
          var x = parseFloat(String(el.value).replace(',', '.'));
          if (isNaN(x)) return 0;
          if (x < 0) return 0;
          if (x > 100) return 100;
          return x;
        }
        function sumPorcentajes(table) {
          var sum = 0;
          Array.prototype.forEach.call(table.querySelectorAll('thead th.eval-col-eval .eval-col-pct'), function (inp) {
            sum += parsePct(inp);
          });
          var promInp = document.getElementById('eval_prom_hoja_pct');
          if (promInp) sum += parsePct(promInp);
          return sum;
        }
        function updatePctWarn(table) {
          var el = document.getElementById('eval_pct_warn');
          if (!el) return;
          var s = sumPorcentajes(table);
          if (Math.abs(s - 100) < 0.05) el.textContent = '';
          else el.textContent = 'Los porcentajes suman ' + (Math.round(s * 10) / 10) + '% (ideal 100%).';
        }
        function promHojaNotaEffective(tr) {
          var td = tr.querySelector('.eval-td-prom-hoja');
          if (!td) return 5;
          var fixed = td.getAttribute('data-prom-fixed');
          if (fixed === null || fixed === '' || String(td.textContent).trim() === '—') return 5;
          var p = parseInt(fixed, 10);
          if (isNaN(p)) return 5;
          if (p < 5) p = 5;
          if (p > 10) p = 10;
          return p;
        }
        function finalForRow(tr, table) {
          var promInp = document.getElementById('eval_prom_hoja_pct');
          var pctProm = parsePct(promInp);
          var raw = promHojaNotaEffective(tr) * (pctProm / 100);
          var pctSum = pctProm;
          var ths = table.querySelectorAll('thead th.eval-col-eval');
          var cells = tr.querySelectorAll('td.eval-td-eval input.eval-input');
          for (var i = 0; i < ths.length && i < cells.length; i++) {
            var pct = parsePct(ths[i].querySelector('.eval-col-pct'));
            var ev = effectiveVal(cells[i].value);
            raw += ev * (pct / 100);
            pctSum += pct;
          }
          if (pctSum <= 0.0001) {
            var suma = promHojaNotaEffective(tr);
            var n = 1;
            for (var j = 0; j < cells.length; j++) {
              suma += effectiveVal(cells[j].value);
              n++;
            }
            return n > 0 ? promedioEntero(suma, n) : 0;
          }
          return redondeoCalific(raw);
        }
        function syncRow(tr, table) {
          var n = countEvalCols(table);
          var inputs = tr.querySelectorAll('td.eval-td-eval input.eval-input');
          for (var i = 0; i < n && i < inputs.length; i++) {
            var ev = effectiveVal(inputs[i].value);
            inputs[i].classList.remove('calif-tint-rojo', 'calif-tint-amarillo', 'calif-tint-verde');
            if (String(inputs[i].value).trim() !== '') {
              inputs[i].classList.add(tintForEffective(ev));
            }
          }
          var tdF = tr.querySelector('.eval-td-final');
          if (tdF) {
            var fin = finalForRow(tr, table);
            tdF.textContent = String(fin);
            tdF.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
            tdF.classList.add(rangoClass(fin));
          }
        }
        function syncAll(table) {
          Array.prototype.forEach.call(table.querySelectorAll('tr.eval-row'), function (tr) {
            syncRow(tr, table);
          });
          paintPromHojaRowColors(table);
          syncFooter(table);
          updatePctWarn(table);
        }
        function paintPromHojaRowColors(table) {
          Array.prototype.forEach.call(table.querySelectorAll('tr.eval-row'), function (tr) {
            var td = tr.querySelector('.eval-td-prom-hoja');
            if (!td) return;
            var fixed = td.getAttribute('data-prom-fixed');
            if (fixed === null || fixed === '' || td.textContent.trim() === '—') {
              td.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
              return;
            }
            var p = parseInt(fixed, 10);
            if (isNaN(p)) return;
            td.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
            td.classList.add(rangoClass(p));
          });
        }
        function syncFooter(table) {
          var rows = table.querySelectorAll('tr.eval-row');
          var nr = rows.length;
          var sumPh = 0, nPh = 0, sumFa = 0, sumFi = 0, nFi = 0;
          for (var r = 0; r < nr; r++) {
            var tr = rows[r];
            var tdp = tr.querySelector('.eval-td-prom-hoja');
            var tdf = tr.querySelector('.eval-td-faltas');
            var tdfin = tr.querySelector('.eval-td-final');
            if (tdp && tdp.textContent.trim() !== '—') {
              var ph = parseInt(tdp.getAttribute('data-prom-fixed') || tdp.textContent, 10);
              if (!isNaN(ph)) { sumPh += ph; nPh++; }
            }
            if (tdf) {
              var fa = parseInt(tdf.getAttribute('data-faltas-fixed') || tdf.textContent, 10);
              if (!isNaN(fa)) sumFa += fa;
            }
            if (tdfin) {
              var fi = parseInt(tdfin.textContent, 10);
              if (!isNaN(fi)) { sumFi += fi; nFi++; }
            }
          }
          var elPh = document.getElementById('eval_avg_prom_hoja');
          if (elPh) {
            elPh.textContent = nPh > 0 ? String(promedioEntero(sumPh, nPh)) : '—';
            elPh.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
            if (nPh > 0) elPh.classList.add(rangoClass(parseInt(elPh.textContent, 10)));
          }
          var elFa = document.getElementById('eval_avg_faltas');
          if (elFa) {
            elFa.textContent = nr > 0 ? String(Math.round(sumFa / nr)) : '—';
            elFa.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
          }
          var ths = table.querySelectorAll('thead th.eval-col-eval');
          var avgRow = document.getElementById('eval_avg_row');
          if (!avgRow) return;
          var avgCells = avgRow.querySelectorAll('td.eval-avg-eval');
          for (var c = 0; c < ths.length && c < avgCells.length; c++) {
            var sum = 0, nn = 0;
            for (var r2 = 0; r2 < nr; r2++) {
              var inp = rows[r2].querySelectorAll('td.eval-td-eval input.eval-input')[c];
              if (inp && String(inp.value).trim() !== '') {
                sum += effectiveVal(inp.value);
                nn++;
              }
            }
            var cell = avgCells[c];
            if (nn > 0) {
              var pv = promedioEntero(sum, nn);
              cell.textContent = String(pv);
              cell.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
              cell.classList.add(rangoClass(pv));
            } else {
              cell.textContent = '—';
              cell.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
            }
          }
          var elFin = document.getElementById('eval_avg_final');
          if (elFin) {
            elFin.textContent = nFi > 0 ? String(promedioEntero(sumFi, nFi)) : '—';
            elFin.classList.remove('calif-rango-rojo', 'calif-rango-amarillo', 'calif-rango-verde');
            if (nFi > 0) elFin.classList.add(rangoClass(parseInt(elFin.textContent, 10)));
          }
        }
        function evalCellColIndex(td) {
          var row = td.parentElement;
          return Array.prototype.indexOf.call(row.querySelectorAll('td.eval-td-eval'), td);
        }
        function focusEvalAt(tr, colIdx) {
          if (!tr || !tr.classList.contains('eval-row')) return false;
          var cells = tr.querySelectorAll('td.eval-td-eval');
          var inp = cells[colIdx] && cells[colIdx].querySelector('input.eval-input');
          if (inp) { inp.focus(); if (typeof inp.select === 'function') inp.select(); return true; }
          return false;
        }
        function nextEvalRow(tr, dir) {
          var n = tr;
          while (n) {
            n = dir < 0 ? n.previousElementSibling : n.nextElementSibling;
            if (n && n.classList && n.classList.contains('eval-row')) return n;
          }
          return null;
        }
        var table = document.getElementById('eval-hoja-table');
        if (!table) return;
        var evalHojaId = <?= (int)$eval_hoja_id ?>;
        var evalApiUrl = <?= json_encode($sigae_app_file . '?page=hoja_evaluacion_api', JSON_UNESCAPED_SLASHES) ?>;
        var statusEl = document.getElementById('eval_save_status');
        var savedTimer = null;
        function setSaveStatus(mode, msg) {
          if (savedTimer) { clearTimeout(savedTimer); savedTimer = null; }
          if (!statusEl) return;
          statusEl.className = 'calif-save-status';
          if (mode === 'saving') {
            statusEl.textContent = 'Guardando...';
            statusEl.classList.add('calif-save-saving');
          } else if (mode === 'saved') {
            statusEl.textContent = msg || 'Guardado';
            statusEl.classList.add('calif-save-saved');
            savedTimer = setTimeout(function () {
              statusEl.textContent = '';
              statusEl.className = 'calif-save-status';
            }, 2200);
          } else if (mode === 'error') {
            statusEl.textContent = msg || 'Error al guardar';
            statusEl.classList.add('calif-save-error');
          } else {
            statusEl.textContent = '';
          }
        }
        function postEvalJson(action, payload) {
          payload = payload || {};
          payload.action = action;
          return fetch(evalApiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          }).then(function (r) { return r.json(); });
        }
        function columnaIdForInput(inp) {
          var td = inp.closest('td.eval-td-eval');
          if (!td) return 0;
          var idx = evalCellColIndex(td);
          var ths = table.querySelectorAll('thead th.eval-col-eval');
          var th = ths[idx];
          if (!th) return 0;
          return parseInt(th.getAttribute('data-columna-id') || '0', 10) || 0;
        }
        function saveEvalCell(inp, force) {
          if (!evalHojaId || !inp) return Promise.resolve({ ok: true });
          var cid = columnaIdForInput(inp);
          var tr = inp.closest('tr');
          var alumId = parseInt(tr.getAttribute('data-alumno-id') || '0', 10) || 0;
          if (!cid || !alumId) return Promise.resolve({ ok: true });
          var v = String(inp.value).trim();
          var last = inp.getAttribute('data-last-saved');
          if (last === null) last = '';
          if (!force && v === last) return Promise.resolve({ ok: true });
          setSaveStatus('saving');
          return postEvalJson('save_eval_cell', {
            hoja_id: evalHojaId,
            columna_id: cid,
            alumno_id: alumId,
            valor: v === '' ? null : parseInt(v, 10)
          }).then(function (res) {
            if (res && res.ok) {
              inp.setAttribute('data-last-saved', v);
              setSaveStatus('saved');
            } else {
              setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            }
            return res;
          }).catch(function () { setSaveStatus('error'); return { ok: false }; });
        }
        function syncEvalHojaPromPct() {
          if (!evalHojaId) return Promise.resolve({ ok: true });
          var inp = document.getElementById('eval_prom_hoja_pct');
          if (!inp) return Promise.resolve({ ok: true });
          setSaveStatus('saving');
          return postEvalJson('sync_eval_hoja_prom_pct', {
            hoja_id: evalHojaId,
            porcentaje_prom_hoja: parsePct(inp)
          }).then(function (res) {
            if (res && res.ok) { setSaveStatus('saved'); syncAll(table); }
            else setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            return res;
          }).catch(function () { setSaveStatus('error'); return { ok: false }; });
        }
        function syncEvalMetaTh(th) {
          if (!evalHojaId || !th) return Promise.resolve({ ok: true });
          var cid = parseInt(th.getAttribute('data-columna-id') || '0', 10) || 0;
          if (!cid) return Promise.resolve({ ok: true });
          var n = th.querySelector('.eval-col-nombre');
          var p = th.querySelector('.eval-col-pct');
          setSaveStatus('saving');
          return postEvalJson('sync_eval_columna_meta', {
            hoja_id: evalHojaId,
            columna_id: cid,
            nombre: n ? n.value : '',
            porcentaje: p ? parsePct(p) : 0
          }).then(function (res) {
            if (res && res.ok) { setSaveStatus('saved'); syncAll(table); }
            else setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            return res;
          }).catch(function () { setSaveStatus('error'); return { ok: false }; });
        }
        function fillEvalPrintVals() {
          Array.prototype.forEach.call(table.querySelectorAll('td.eval-td-eval'), function (td) {
            var inp = td.querySelector('.eval-input');
            var sp = td.querySelector('.eval-print-val');
            if (inp && sp) sp.textContent = String(inp.value).trim() === '' ? '—' : String(inp.value).trim();
          });
          var promBlk = table.querySelector('.eval-print-prom-hoja');
          var promInp = document.getElementById('eval_prom_hoja_pct');
          if (promBlk && promInp) {
            var pp = String(promInp.value).trim();
            promBlk.textContent = 'Prom. hoja · ' + (pp !== '' ? (pp + '%') : '—');
          }
          Array.prototype.forEach.call(table.querySelectorAll('th.eval-col-eval'), function (th) {
            var n = th.querySelector('.eval-col-nombre');
            var p = th.querySelector('.eval-col-pct');
            var blk = th.querySelector('.eval-print-head-block');
            if (blk) {
              var nt = n && n.value ? n.value : '—';
              var pt = p && p.value !== '' ? (p.value + '%') : '—';
              blk.textContent = nt + ' · ' + pt;
            }
          });
        }
        var scrollMain = document.getElementById('eval_scroll_main');
        var scrollTop = document.getElementById('eval_scroll_top');
        var scrollSync = document.getElementById('eval_scroll_sync');
        var tplH = document.getElementById('eval_tpl_col_head');
        var tplC = document.getElementById('eval_tpl_col_cell');
        var headRow = document.getElementById('eval_head_row');
        var btnAdd = document.getElementById('eval_btn_add_col');
        var btnSaveAll = document.getElementById('eval_btn_save_all');
        var btnPrint = document.getElementById('eval_btn_print');
        var syncing = false;
        function sizeTopScroll() {
          if (!scrollMain || !scrollSync) return;
          scrollSync.style.width = scrollMain.scrollWidth + 'px';
        }
        function bindScrollSync() {
          if (!scrollMain || !scrollTop) return;
          scrollTop.addEventListener('scroll', function () {
            if (syncing) return;
            syncing = true;
            scrollMain.scrollLeft = scrollTop.scrollLeft;
            syncing = false;
          });
          scrollMain.addEventListener('scroll', function () {
            if (syncing) return;
            syncing = true;
            scrollTop.scrollLeft = scrollMain.scrollLeft;
            syncing = false;
          });
        }
        bindScrollSync();
        window.addEventListener('resize', function () { sizeTopScroll(); });
        if (btnAdd && tplH && tplC && headRow) {
          btnAdd.addEventListener('click', function () {
            if (!evalHojaId) {
              window.alert('No hay hoja de evaluación en el servidor (MySQL).');
              return;
            }
            var finTh = headRow.querySelector('th.eval-final-col');
            setSaveStatus('saving');
            postEvalJson('create_eval_columna', { hoja_id: evalHojaId, nombre: 'Nuevo', porcentaje: 0 }).then(function (res) {
              if (!res || !res.ok || !res.id) {
                setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
                return;
              }
              var fragH = tplH.content.cloneNode(true);
              var newTh = fragH.querySelector('th');
              if (!newTh) return;
              newTh.setAttribute('data-columna-id', String(res.id));
              headRow.insertBefore(fragH, finTh);
              var avgRow = document.getElementById('eval_avg_row');
              var fragC = tplC.content.cloneNode(true);
              var newTd = fragC.querySelector('td');
              if (avgRow && newTd) {
                var finCell = avgRow.querySelector('.eval-avg-final');
                if (finCell) avgRow.insertBefore(newTd, finCell);
              }
              Array.prototype.forEach.call(table.querySelectorAll('tr.eval-row'), function (tr) {
                var finTd = tr.querySelector('.eval-td-final');
                var fc = tplC.content.cloneNode(true);
                var cell = fc.querySelector('td');
                if (finTd && cell) tr.insertBefore(cell, finTd);
              });
              renumberEvalColLabels(headRow);
              syncAll(table);
              sizeTopScroll();
              setSaveStatus('saved');
            }).catch(function () { setSaveStatus('error'); });
          });
        }
        if (btnSaveAll) {
          btnSaveAll.addEventListener('click', function () {
            if (!evalHojaId) return;
            var btn = this;
            btn.disabled = true;
            setSaveStatus('saving');
            var ths = table.querySelectorAll('thead th.eval-col-eval');
            var inps = table.querySelectorAll('input.eval-input');
            var chain = Promise.resolve(true).then(function () { return syncEvalHojaPromPct(); });
            Array.prototype.forEach.call(ths, function (th) {
              chain = chain.then(function () { return syncEvalMetaTh(th); });
            });
            Array.prototype.forEach.call(inps, function (inp) {
              chain = chain.then(function () { return saveEvalCell(inp, true); });
            });
            chain.then(function () { setSaveStatus('saved'); btn.disabled = false; })
              .catch(function () { setSaveStatus('error'); btn.disabled = false; });
          });
        }
        if (btnPrint) {
          btnPrint.addEventListener('click', function () {
            fillEvalPrintVals();
            window.print();
          });
        }
        window.addEventListener('beforeprint', function () { if (table) fillEvalPrintVals(); });
        table.addEventListener('blur', function (e) {
          var t = e.target;
          if (!t || !t.classList) return;
          if (t.classList.contains('eval-input')) saveEvalCell(t, true);
          if (t.classList.contains('eval-prom-hoja-pct')) {
            syncEvalHojaPromPct();
            return;
          }
          if (t.classList.contains('eval-col-nombre') || t.classList.contains('eval-col-pct')) {
            var th = t.closest('th.eval-col-eval');
            if (th) syncEvalMetaTh(th);
          }
        }, true);
        table.addEventListener('click', function (e) {
          var delBtn = e.target.closest('.eval-btn-del');
          if (!delBtn || !table.contains(delBtn)) return;
          if (countEvalCols(table) <= 1) {
            window.alert('Debe quedar al menos un criterio.');
            return;
          }
          if (!window.confirm('¿Eliminar este criterio y sus calificaciones?')) return;
          var th = delBtn.closest('th.eval-col-eval');
          if (!th || !headRow.contains(th)) return;
          var idx = Array.prototype.indexOf.call(headRow.querySelectorAll('th.eval-col-eval'), th);
          var cid = parseInt(th.getAttribute('data-columna-id') || '0', 10) || 0;
          function removeDom() {
            th.remove();
            var avgRow = document.getElementById('eval_avg_row');
            if (avgRow) {
              var ac = avgRow.querySelectorAll('td.eval-avg-eval');
              if (ac[idx]) ac[idx].remove();
            }
            Array.prototype.forEach.call(table.querySelectorAll('tr.eval-row'), function (tr) {
              var cells = tr.querySelectorAll('td.eval-td-eval');
              if (cells[idx]) cells[idx].remove();
            });
            renumberEvalColLabels(headRow);
            syncAll(table);
            sizeTopScroll();
          }
          if (evalHojaId > 0 && cid > 0) {
            setSaveStatus('saving');
            postEvalJson('delete_eval_columna', { hoja_id: evalHojaId, columna_id: cid }).then(function (res) {
              if (res && res.ok) { removeDom(); setSaveStatus('saved'); }
              else setSaveStatus('error', (res && res.msg) ? String(res.msg) : '');
            }).catch(function () { setSaveStatus('error'); });
          } else {
            removeDom();
          }
        });
        table.addEventListener('keydown', function (e) {
          var t = e.target;
          if (!t || !t.classList || !t.classList.contains('eval-input')) return;
          var td = t.closest('td.eval-td-eval');
          if (!td) return;
          var tr = td.closest('tr');
          var colIdx = evalCellColIndex(td);
          if (colIdx < 0) return;
          if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
            e.preventDefault();
            var ntr = nextEvalRow(tr, e.key === 'ArrowUp' ? -1 : 1);
            if (ntr) focusEvalAt(ntr, colIdx);
            return;
          }
          if (e.key === 'Enter') {
            e.preventDefault();
            var ntr2 = nextEvalRow(tr, 1);
            if (ntr2) focusEvalAt(ntr2, colIdx);
          }
        });
        table.addEventListener('input', function (e) {
          if (e.target && e.target.classList.contains('eval-input')) {
            syncRow(e.target.closest('tr'), table);
            syncFooter(table);
          }
          if (e.target && e.target.classList.contains('eval-col-pct')) {
            updatePctWarn(table);
            syncAll(table);
          }
          if (e.target && e.target.classList.contains('eval-prom-hoja-pct')) {
            updatePctWarn(table);
            syncAll(table);
          }
        });
        table.addEventListener('change', function (e) {
          if (e.target && e.target.classList.contains('eval-input')) {
            var v = e.target.value;
            if (v !== '') {
              var n = parseInt(v, 10);
              if (!isNaN(n)) {
                if (n < 5) e.target.value = '5';
                if (n > 10) e.target.value = '10';
              }
            }
            syncRow(e.target.closest('tr'), table);
            saveEvalCell(e.target, true);
          }
        });
        renumberEvalColLabels(headRow);
        syncAll(table);
        sizeTopScroll();
        setTimeout(sizeTopScroll, 50);
      })();
      </script>
      <?php elseif ($eval_esc !== '' && $eval_gid !== null && $eval_gid > 0 && $eval_alumnos && !$eval_columnas_render): ?>
      <p class="notice eval-no-print">No se pudieron cargar las columnas de evaluación. Revise MySQL y las tablas <code>eval_*</code>.</p>
      <?php endif; ?>

    <?php elseif ($page === 'boleta_evaluacion'): ?>
      <?php
        require_login();
        require_once __DIR__ . '/calif_ensure_schema.php';
        $bolt_esc = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $bolt_grado = trim((string)$grado);
        $bolt_grupo = trim((string)$grupo);
        $bolt_materia = trim((string)$materia);
        $bolt_trim = $trimestre;
        $bolt_periodo_nombre = 'Trimestre ' . (int)$bolt_trim;
        if ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['from_db'])) {
            $bolt_f_ini = (string)$sigae_periodo_ctx['f_ini'];
            $bolt_f_fin = (string)$sigae_periodo_ctx['f_fin'];
            $bolt_periodo_nombre = (string)$sigae_periodo_ctx['nombre'];
        } else {
            [$bolt_f_ini, $bolt_f_fin] = eval_trimestre_rango_fechas((int)$bolt_trim);
        }
        $bolt_rows_db = $bolt_esc !== '' ? admin_fetch_grupos($bolt_esc) : [];
        $bolt_by_combo = [];
        foreach ($bolt_rows_db as $_gr) {
            $gd = trim((string)($_gr['grado'] ?? ''));
            $gp = trim((string)($_gr['grupo'] ?? ''));
            if ($gd === '' || $gp === '') {
                continue;
            }
            $key = $gd . '|' . $gp;
            $rid = isset($_gr['id']) ? (int)$_gr['id'] : 0;
            if (!isset($bolt_by_combo[$key])) {
                $bolt_by_combo[$key] = $_gr;
            } else {
                $exist = $bolt_by_combo[$key];
                $eid = isset($exist['id']) ? (int)$exist['id'] : PHP_INT_MAX;
                if ($rid > 0 && ($eid === 0 || $rid < $eid)) {
                    $bolt_by_combo[$key] = $_gr;
                }
            }
        }
        $bolt_rows_ok = array_values($bolt_by_combo);
        usort($bolt_rows_ok, static function ($a, $b): int {
            $ga = (int)preg_replace('/\D+/', '', (string)($a['grado'] ?? ''));
            $gb = (int)preg_replace('/\D+/', '', (string)($b['grado'] ?? ''));
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            return strcmp((string)($a['grupo'] ?? ''), (string)($b['grupo'] ?? ''));
        });
        $bolt_mat_rows = $bolt_esc !== '' ? selector_fetch_materias($bolt_esc) : [];
        if (!$bolt_mat_rows) {
            $bolt_mat_rows = selector_fetch_materias('');
        }
        $bolt_mat_nombres = [];
        foreach ($bolt_mat_rows as $mr) {
            $nm = trim((string)($mr['nombre'] ?? ''));
            if ($nm !== '' && !in_array($nm, $bolt_mat_nombres, true)) {
                $bolt_mat_nombres[] = $nm;
            }
        }
        if ($bolt_materia !== '' && !in_array($bolt_materia, $bolt_mat_nombres, true) && $bolt_mat_nombres) {
            $bolt_materia = $bolt_mat_nombres[0];
        }
        $bolt_alumnos = [];
        $bolt_gid = null;
        if ($bolt_esc !== '') {
            foreach (admin_fetch_grupos($bolt_esc) as $g_row) {
                $gg = trim((string)($g_row['grado'] ?? ''));
                $gl = trim((string)($g_row['grupo'] ?? ''));
                if ($gg !== $bolt_grado || $gl !== $bolt_grupo) {
                    continue;
                }
                $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
                if ($cid > 0 && ($bolt_gid === null || $cid < $bolt_gid)) {
                    $bolt_gid = $cid;
                }
            }
            if ($bolt_gid !== null && $bolt_gid > 0) {
                foreach (admin_fetch_alumnos($bolt_esc, $bolt_gid, '') as $r) {
                    if (isset($r['activo']) && (int)$r['activo'] !== 1) {
                        continue;
                    }
                    $bolt_alumnos[] = [
                        'id' => (string)($r['id'] ?? ''),
                        'nl' => $r['numero_lista'] ?? '',
                        'nombre' => (string)($r['nombre'] ?? ''),
                    ];
                }
            }
        }
        if ($bolt_alumnos) {
            usort($bolt_alumnos, static function ($a, $b): int {
                $na = trim((string)($a['nl'] ?? ''));
                $nb = trim((string)($b['nl'] ?? ''));
                if ($na !== '' && $nb !== '') {
                    $cmp = (int)$na <=> (int)$nb;
                    if ($cmp !== 0) {
                        return $cmp;
                    }
                } elseif ($na !== '' && $nb === '') {
                    return -1;
                } elseif ($na === '' && $nb !== '') {
                    return 1;
                }
                return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
            });
        }
        $bolt_escuela_label = '—';
        if ($bolt_esc !== '') {
            $bolt_escuela_label = isset($escuelas_sigae[$bolt_esc]) ? $escuelas_sigae[$bolt_esc] : $bolt_esc;
        }
        $bolt_grupo_key = $bolt_grado . $bolt_grupo;
        $bolt_calif_pid = 0;
        $bolt_calif_act = [];
        $bolt_calif_notas = [];
        $bolt_hoja_id = 0;
        $bolt_columnas = [];
        $bolt_valores = [];
        $bolt_pct_prom = 0.0;
        $bolt_faltas = [];
        $bolt_pdo = sigae_pdo();
        if ($bolt_pdo) {
            eval_ensure_schema($bolt_pdo);
        }
        if (
            $bolt_pdo
            && $bolt_esc !== ''
            && $bolt_gid !== null
            && $bolt_gid > 0
            && $bolt_materia !== ''
            && $bolt_alumnos
        ) {
            try {
                calif_ensure_schema($bolt_pdo);
                $bolt_calif_pid = calif_prueba_lookup_periodo_id($bolt_pdo, (int)$bolt_gid, $bolt_materia, (int)$bolt_trim);
                if ($bolt_calif_pid > 0) {
                    foreach (calif_prueba_fetch_actividades($bolt_pdo, $bolt_calif_pid) as $ar) {
                        $bolt_calif_act[] = [
                            'id' => (int)($ar['id'] ?? 0),
                            'nombre' => (string)($ar['nombre'] ?? ''),
                        ];
                    }
                    $bolt_calif_notas = calif_prueba_fetch_notas_map($bolt_pdo, $bolt_calif_pid);
                }
                $bolt_faltas = asistencias_resumen_fetch_totales_por_alumno(
                    $bolt_esc,
                    (int)$bolt_gid,
                    $bolt_materia,
                    $bolt_f_ini,
                    $bolt_f_fin
                );
                $bolt_hoja_id = eval_prueba_ensure_hoja(
                    $bolt_pdo,
                    $bolt_esc,
                    (int)$bolt_gid,
                    $bolt_grupo_key,
                    $bolt_materia,
                    (int)$bolt_trim,
                    $bolt_calif_pid > 0 ? $bolt_calif_pid : null
                );
                eval_seed_columnas($bolt_pdo, $bolt_hoja_id);
                $bolt_columnas = eval_fetch_columnas($bolt_pdo, $bolt_hoja_id);
                $bolt_valores = eval_fetch_valores_map($bolt_pdo, $bolt_hoja_id);
                $stB = $bolt_pdo->prepare('SELECT porcentaje_prom_hoja FROM eval_hojas WHERE id = :id LIMIT 1');
                $stB->execute([':id' => $bolt_hoja_id]);
                $rwB = $stB->fetch(PDO::FETCH_ASSOC);
                if ($rwB) {
                    $bolt_pct_prom = (float)($rwB['porcentaje_prom_hoja'] ?? 0);
                }
            } catch (Throwable $e) {
                $bolt_hoja_id = 0;
                $bolt_columnas = [];
                $bolt_valores = [];
            }
        }
        $bolt_conducta_cid = eval_find_columna_conducta_id($bolt_columnas);
        $bolt_docente = trim((string)($_SESSION['docente_nombre'] ?? ''));
        $bolt_hay_prom = $bolt_calif_pid > 0 && count($bolt_calif_act) > 0;
        $bolt_sum_calif = 0;
        $bolt_n_calif = 0;
        $bolt_reprob = 0;
        $bolt_n_alu = count($bolt_alumnos);
        foreach ($bolt_alumnos as $bal) {
            $baid = (int)($bal['id'] ?? 0);
            if ($bolt_hoja_id <= 0 || !$bolt_columnas) {
                continue;
            }
            $bfinal = eval_final_ponderada(
                $bolt_columnas,
                $bolt_valores,
                $baid,
                $bolt_hay_prom,
                calif_promedio_alumno_desde_map($bolt_calif_act, $bolt_calif_notas, $baid),
                (float)$bolt_pct_prom
            );
            $bolt_sum_calif += $bfinal;
            $bolt_n_calif++;
            if ($bfinal < 6) {
                $bolt_reprob++;
            }
        }
        $bolt_prom_grupo = ($bolt_n_calif > 0) ? eval_redondeo_calific((float)$bolt_sum_calif / (float)$bolt_n_calif) : null;
        $bolt_idx_reprob = ($bolt_n_alu > 0) ? round(100.0 * (float)$bolt_reprob / (float)$bolt_n_alu, 1) : null;
      ?>
      <style>
        .boleta-eval-wrap { max-width: 920px; margin: 0 auto; }
        .boleta-print-root { background: #fff; padding: 16px 20px; border-radius: 12px; border: 1px solid var(--line, #c8d4e3); }
        .boleta-hd { text-align: center; margin-bottom: 18px; padding-bottom: 14px; border-bottom: 2px solid var(--primary, #0b2c5f); }
        .boleta-hd h2 { margin: 0 0 8px; font-size: 1.35rem; color: var(--primary, #0b2c5f); }
        .boleta-hd .boleta-meta { font-size: 14px; line-height: 1.55; color: #333; }
        .boleta-toolbar { margin-bottom: 14px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .boleta-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .boleta-table th, .boleta-table td { border: 1px solid #b8c8dc; padding: 8px 10px; vertical-align: middle; }
        .boleta-table thead th { background: #eef4fb; color: var(--primary); font-weight: 800; text-align: center; }
        .boleta-table tbody td:nth-child(1) { text-align: center; width: 48px; font-weight: 700; }
        .boleta-table tbody td:nth-child(3) { text-align: center; font-weight: 800; }
        .boleta-table tbody td:nth-child(4) { text-align: center; }
        .boleta-table tbody td:nth-child(5) { text-align: center; }
        .boleta-calif-fail { color: #b71c1c !important; font-weight: 800; }
        .boleta-conducta-input {
          width: 56px; padding: 6px 8px; border: 1px solid #b8c8dc; border-radius: 8px; text-align: center;
          font-weight: 700; font-size: 14px;
        }
        .boleta-conducta-input::-webkit-outer-spin-button, .boleta-conducta-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .boleta-conducta-input { -moz-appearance: textfield; appearance: textfield; }
        .boleta-foot { margin-top: 20px; padding-top: 16px; border-top: 1px solid #c8d4e3; font-size: 14px; }
        .boleta-foot-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 24px; margin-bottom: 28px; }
        .boleta-foot-grid strong { color: var(--primary); }
        .boleta-firma { margin-top: 36px; padding-top: 12px; border-top: 1px solid #333; max-width: 320px; text-align: center; font-size: 13px; color: #333; }
        .boleta-print-val { display: none; font-weight: 700; }
        @media print {
          body * { visibility: hidden; }
          .boleta-print-root, .boleta-print-root * { visibility: visible; }
          .boleta-print-root { position: absolute; left: 0; top: 0; width: 100%; max-width: 100%; border: none !important; box-shadow: none !important; padding: 12px !important; }
          .boleta-no-print { display: none !important; visibility: hidden !important; }
          .boleta-conducta-input { display: none !important; }
          .boleta-print-val { display: inline !important; }
          .boleta-table { font-size: 11px; }
          .boleta-table th, .boleta-table td { padding: 5px 6px !important; }
          .topbar, .page-wrap > .topbar { display: none !important; }
        }
      </style>
      <div class="welcome-box boleta-eval-wrap boleta-no-print" style="padding-bottom:0;">
        <h3>Boleta / Concentrado imprimible</h3>
        <p>Calificación final (hoja de evaluación), conducta (criterio homónimo), faltas del trimestre. Use <strong>Imprimir</strong> para generar el concentrado.</p>
        <?php if ($bolt_esc === ''): ?>
          <p class="notice">Seleccione una escuela.</p>
        <?php elseif (!$bolt_rows_ok): ?>
          <p class="notice">No hay grupos en MySQL para esta escuela.</p>
        <?php elseif (!$bolt_mat_nombres): ?>
          <p class="notice">No se pudieron cargar materias.</p>
        <?php elseif ($bolt_gid === null || $bolt_gid <= 0): ?>
          <p class="notice">El grado y grupo de la URL no coinciden con un grupo de la escuela.</p>
        <?php elseif (!$bolt_alumnos): ?>
          <p class="notice">No hay alumnos activos en este grupo.</p>
        <?php endif; ?>
        <?php if ($bolt_esc !== '' && $bolt_rows_ok && $bolt_mat_nombres): ?>
        <?php $bolt_pe_rows = ($sigae_periodo_ctx !== null && !empty($sigae_periodo_ctx['rows'])) ? $sigae_periodo_ctx['rows'] : []; ?>
        <form method="get" action="<?= h($sigae_app_file) ?>" class="calif-ctx-bar boleta-no-print" style="margin-top:12px;">
          <input type="hidden" name="page" value="boleta_evaluacion">
          <?php if ($bolt_pe_rows): ?>
          <input type="hidden" name="trimestre" value="<?= (int)$bolt_trim ?>">
          <?php endif; ?>
          <input type="hidden" name="grado" id="bolt_ctx_h_grado" value="<?= h($bolt_grado) ?>">
          <input type="hidden" name="grupo" id="bolt_ctx_h_grupo" value="<?= h($bolt_grupo) ?>">
          <div class="calif-ctx-grid" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;">
            <div class="field" style="margin:0;min-width:160px;">
              <label for="bolt_ctx_combo">Grado y grupo</label>
              <select id="bolt_ctx_combo" style="max-width:280px;padding:8px 10px;border-radius:8px;">
                <?php foreach ($bolt_rows_ok as $_gr):
                    $g = trim((string)($_gr['grado'] ?? ''));
                    $p = trim((string)($_gr['grupo'] ?? ''));
                    $cv = $g . '|' . $p;
                    ?>
                  <option value="<?= h($cv) ?>" <?= ($bolt_grado === $g && $bolt_grupo === $p) ? 'selected' : '' ?>><?= h($g) ?>° <?= h($p) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field" style="margin:0;min-width:160px;">
              <label for="bolt_ctx_materia">Materia</label>
              <select name="materia" id="bolt_ctx_materia" style="max-width:280px;padding:8px 10px;border-radius:8px;">
                <?php foreach ($bolt_mat_nombres as $mn): ?>
                  <option value="<?= h($mn) ?>" <?= $bolt_materia === $mn ? 'selected' : '' ?>><?= h($mn) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php if ($bolt_pe_rows): ?>
            <div class="field" style="margin:0;min-width:220px;">
              <label for="bolt_ctx_periodo">Periodo</label>
              <select name="periodo_id" id="bolt_ctx_periodo" style="padding:8px 10px;border-radius:8px;max-width:320px;">
                <?php foreach ($bolt_pe_rows as $epr):
                    $peid = (int)($epr['id'] ?? 0);
                    if ($peid <= 0) {
                        continue;
                    }
                  ?>
                  <option value="<?= $peid ?>" <?= $periodo_escuela_id === $peid ? 'selected' : '' ?>><?= h((string)($epr['nombre'] ?? 'Periodo')) ?> (<?= h((string)($epr['fecha_inicio'] ?? '')) ?> – <?= h((string)($epr['fecha_fin'] ?? '')) ?>)<?= ($epr['estado'] ?? '') === 'activo' ? ' · Activo' : '' ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php else: ?>
            <div class="field" style="margin:0;">
              <label for="bolt_ctx_trim">Trimestre</label>
              <select name="trimestre" id="bolt_ctx_trim" style="padding:8px 10px;border-radius:8px;">
                <option value="1" <?= $bolt_trim === 1 ? 'selected' : '' ?>>1.er</option>
                <option value="2" <?= $bolt_trim === 2 ? 'selected' : '' ?>>2.o</option>
                <option value="3" <?= $bolt_trim === 3 ? 'selected' : '' ?>>3.er</option>
              </select>
            </div>
            <?php endif; ?>
            <div class="field" style="margin:0;">
              <button type="submit" class="btn">Aplicar</button>
            </div>
          </div>
        </form>
        <script>
        (function () {
          var c = document.getElementById('bolt_ctx_combo');
          var hg = document.getElementById('bolt_ctx_h_grado');
          var hu = document.getElementById('bolt_ctx_h_grupo');
          if (!c || !hg || !hu) return;
          function s() { var v = (c.value || '').split('|'); hg.value = v[0] || ''; hu.value = v[1] || ''; }
          c.addEventListener('change', s);
          s();
        })();
        </script>
        <p class="mini boleta-no-print" style="margin-top:10px;">
          <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(array_filter(['page' => 'hoja_evaluacion', 'grado' => $bolt_grado, 'grupo' => $bolt_grupo, 'materia' => $bolt_materia, 'trimestre' => $bolt_trim, 'periodo_id' => $periodo_escuela_id > 0 ? $periodo_escuela_id : null]))) ?>">Abrir hoja de evaluación</a> para editar criterios y porcentajes.
          <?php if ($bolt_conducta_cid <= 0 && $bolt_hoja_id > 0): ?> · <span style="color:#92400e;font-weight:700">No hay columna «Conducta»; renombre un criterio o use la hoja de evaluación.</span><?php endif; ?>
        </p>
        <?php endif; ?>
      </div>
      <?php if ($bolt_esc !== '' && $bolt_gid !== null && $bolt_gid > 0 && $bolt_alumnos && $bolt_hoja_id > 0 && $bolt_columnas): ?>
      <div class="boleta-eval-wrap boleta-print-root" id="bolt_print_root">
        <div class="boleta-toolbar boleta-no-print">
          <button type="button" class="btn" id="bolt_btn_print">Imprimir</button>
          <span class="mini" id="bolt_save_status" style="font-weight:700;color:var(--primary2);"></span>
        </div>
        <header class="boleta-hd">
          <h2>Concentrado de evaluación</h2>
          <div class="boleta-meta">
            <div><strong><?= h($bolt_escuela_label) ?></strong></div>
            <div>Materia: <strong><?= h($bolt_materia) ?></strong> · Grupo <?= h($bolt_grado) ?>°<?= h($bolt_grupo) ?></div>
            <div>Docente: <?= $bolt_docente !== '' ? h($bolt_docente) : '—' ?></div>
            <div>Periodo: <strong><?= h($bolt_periodo_nombre) ?></strong> · Faltas (asistencias <?= h($bolt_f_ini) ?> — <?= h($bolt_f_fin) ?>)</div>
          </div>
        </header>
        <table class="boleta-table" id="bolt_table">
          <thead>
            <tr>
              <th>N.L.</th>
              <th>Nombre del alumno</th>
              <th>Calif.</th>
              <th>Conducta</th>
              <th>Faltas</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bolt_alumnos as $bidx => $bal):
                $baid = (int)($bal['id'] ?? 0);
                $bfin = eval_final_ponderada(
                    $bolt_columnas,
                    $bolt_valores,
                    $baid,
                    $bolt_hay_prom,
                    calif_promedio_alumno_desde_map($bolt_calif_act, $bolt_calif_notas, $baid),
                    (float)$bolt_pct_prom
                );
                $bcond = '';
                if ($bolt_conducta_cid > 0 && $baid > 0 && isset($bolt_valores[$bolt_conducta_cid][$baid])) {
                    $vx = $bolt_valores[$bolt_conducta_cid][$baid];
                    if ($vx !== null && $vx !== '') {
                        $bcond = (string)(int)$vx;
                    }
                }
                $bfa = (int)($bolt_faltas[(string)$baid]['faltas'] ?? 0);
                ?>
            <tr class="bolt-row" data-alumno-id="<?= $baid ?>">
              <td><?= h((string)($bal['nl'] !== '' && $bal['nl'] !== null ? $bal['nl'] : (string)($bidx + 1))) ?></td>
              <td><?= h($bal['nombre']) ?></td>
              <td class="boleta-td-calif<?= $bfin < 6 ? ' boleta-calif-fail' : '' ?>"><?= (int)$bfin ?></td>
              <td>
                <?php if ($bolt_conducta_cid > 0): ?>
                  <input type="number" class="boleta-conducta-input" min="5" max="10" step="1" inputmode="numeric"
                    value="<?= h($bcond) ?>" placeholder="—" aria-label="Conducta" data-last-saved="<?= h($bcond) ?>">
                  <span class="boleta-print-val bolt-print-cond"></span>
                <?php else: ?>
                  <span class="boleta-na">—</span>
                <?php endif; ?>
              </td>
              <td><?= (int)$bfa ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <footer class="boleta-foot">
          <div class="boleta-foot-grid">
            <div><strong>Promedio del grupo (Calif.)</strong><br><?php if ($bolt_prom_grupo !== null): ?><span class="<?= $bolt_prom_grupo < 6 ? 'boleta-calif-fail' : '' ?>"><?= (int)$bolt_prom_grupo ?></span><?php else: ?>—<?php endif; ?></div>
            <div><strong>Índice de reprobación</strong> (calif. &lt; 6)<br><?= $bolt_idx_reprob !== null ? h((string)$bolt_idx_reprob) . '%' : '—' ?></div>
          </div>
          <div class="boleta-firma">Firma del docente</div>
        </footer>
      </div>
      <script>
      (function () {
        var root = document.getElementById('bolt_print_root');
        var tbl = document.getElementById('bolt_table');
        var btn = document.getElementById('bolt_btn_print');
        var st = document.getElementById('bolt_save_status');
        var hid = <?= (int)$bolt_hoja_id ?>;
        var cid = <?= (int)$bolt_conducta_cid ?>;
        var api = <?= json_encode($sigae_app_file . '?page=hoja_evaluacion_api', JSON_UNESCAPED_SLASHES) ?>;
        function fillPrint() {
          if (!tbl) return;
          Array.prototype.forEach.call(tbl.querySelectorAll('input.boleta-conducta-input'), function (inp) {
            var sp = inp.parentElement && inp.parentElement.querySelector('.bolt-print-cond');
            if (sp) sp.textContent = String(inp.value).trim() === '' ? '—' : String(inp.value).trim();
          });
        }
        function postJson(payload) {
          return fetch(api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
          }).then(function (r) { return r.json(); });
        }
        function saveCond(inp) {
          if (!hid || !cid || !inp) return Promise.resolve({ ok: true });
          var tr = inp.closest('tr.bolt-row');
          var aid = tr ? parseInt(tr.getAttribute('data-alumno-id') || '0', 10) : 0;
          if (!aid) return Promise.resolve({ ok: true });
          var v = String(inp.value).trim();
          var last = inp.getAttribute('data-last-saved') || '';
          if (v === last) return Promise.resolve({ ok: true });
          if (st) { st.textContent = 'Guardando…'; st.style.color = '#1d4e89'; }
          return postJson({
            action: 'save_eval_cell',
            hoja_id: hid,
            columna_id: cid,
            alumno_id: aid,
            valor: v === '' ? null : parseInt(v, 10)
          }).then(function (res) {
            if (res && res.ok) {
              inp.setAttribute('data-last-saved', v);
              if (st) { st.textContent = 'Guardado'; st.style.color = '#2e7d32'; setTimeout(function () { st.textContent = ''; }, 2000); }
            } else {
              if (st) { st.textContent = (res && res.msg) ? String(res.msg) : 'Error'; st.style.color = '#c62828'; }
            }
            return res;
          }).catch(function () {
            if (st) { st.textContent = 'Error de red'; st.style.color = '#c62828'; }
            return { ok: false };
          });
        }
        if (tbl) {
          tbl.addEventListener('change', function (e) {
            var t = e.target;
            if (t && t.classList && t.classList.contains('boleta-conducta-input')) {
              var n = parseInt(t.value, 10);
              if (!isNaN(n)) { if (n < 5) t.value = '5'; if (n > 10) t.value = '10'; }
              saveCond(t);
            }
          });
          tbl.addEventListener('blur', function (e) {
            var t = e.target;
            if (t && t.classList && t.classList.contains('boleta-conducta-input')) saveCond(t);
          }, true);
        }
        if (btn) btn.addEventListener('click', function () { fillPrint(); window.print(); });
        window.addEventListener('beforeprint', function () { fillPrint(); });
      })();
      </script>
      <?php elseif ($bolt_esc !== '' && $bolt_gid !== null && $bolt_gid > 0 && $bolt_alumnos && ($bolt_hoja_id <= 0 || !$bolt_columnas)): ?>
      <p class="notice boleta-no-print">No se pudo cargar la hoja de evaluación. Revise MySQL / tablas <code>eval_*</code> o abra primero la <a href="<?= h($sigae_app_file) ?>?<?= h(http_build_query(array_filter(['page' => 'hoja_evaluacion', 'grado' => $bolt_grado, 'grupo' => $bolt_grupo, 'materia' => $bolt_materia, 'trimestre' => $bolt_trim, 'periodo_id' => $periodo_escuela_id > 0 ? $periodo_escuela_id : null]))) ?>">hoja de evaluación</a>.</p>
      <?php endif; ?>

    <?php elseif ($page === 'list'): ?>
      <?php
      // Lista (módulo distinto de asistencias y semáforo): misma fuente que Administración · Alumnos (admin_fetch_grupos + admin_fetch_alumnos).
      $lista_alumnos_mysql = [];
      $asistencia_alumnos_mysql = [];
      $sort_ctx_alumnos = static function (array &$rows): void {
          if (!$rows) {
              return;
          }
          usort($rows, static function ($a, $b): int {
              $na = trim((string)($a['nl'] ?? ''));
              $nb = trim((string)($b['nl'] ?? ''));
              $hasA = ($na !== '');
              $hasB = ($nb !== '');
              if ($hasA && $hasB) {
                  $cmp = (int)$na <=> (int)$nb;
                  if ($cmp !== 0) {
                      return $cmp;
                  }
                  return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
              }
              if ($hasA && !$hasB) {
                  return -1;
              }
              if (!$hasA && $hasB) {
                  return 1;
              }
              return strcmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
          });
      };
      if ($module !== 'asistencias' && $module !== 'semaforo') {
          $esc_code_lista = (string)($_SESSION['escuela_seleccionada'] ?? '');
          if ($esc_code_lista !== '') {
              $gd_lista = trim((string)$grado);
              $gp_lista = trim((string)$grupo);
              $gid_lista = null;
              foreach (admin_fetch_grupos($esc_code_lista) as $g_row) {
                  $gg = trim((string)($g_row['grado'] ?? ''));
                  $gl = trim((string)($g_row['grupo'] ?? ''));
                  if ($gg !== $gd_lista || $gl !== $gp_lista) {
                      continue;
                  }
                  $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
                  if ($cid > 0 && ($gid_lista === null || $cid < $gid_lista)) {
                      $gid_lista = $cid;
                  }
              }
              if ($gid_lista !== null && $gid_lista > 0) {
                  foreach (admin_fetch_alumnos($esc_code_lista, $gid_lista, '') as $r_lista) {
                      if (isset($r_lista['activo']) && (int)$r_lista['activo'] !== 1) {
                          continue;
                      }
                      $lista_alumnos_mysql[] = [
                          'id' => (string)($r_lista['id'] ?? ''),
                          'nl' => $r_lista['numero_lista'] ?? '',
                          'nombre' => (string)($r_lista['nombre'] ?? ''),
                          'foto' => (string)($r_lista['foto'] ?? ''),
                          'grado' => $gd_lista,
                          'grupo' => $gp_lista,
                          'materia' => (string)$materia,
                      ];
                  }
              }
          }
      }
      $sort_ctx_alumnos($lista_alumnos_mysql);
      // Pase de lista / nombrar asistencia: misma lógica MySQL por escuela + grupo (sin PDF aún).
      if ($module === 'asistencias') {
          $esc_code_asis = (string)($_SESSION['escuela_seleccionada'] ?? '');
          if ($esc_code_asis !== '') {
              $gd_asis = trim((string)$grado);
              $gp_asis = trim((string)$grupo);
              $gid_asis = null;
              foreach (admin_fetch_grupos($esc_code_asis) as $g_row) {
                  $gg = trim((string)($g_row['grado'] ?? ''));
                  $gl = trim((string)($g_row['grupo'] ?? ''));
                  if ($gg !== $gd_asis || $gl !== $gp_asis) {
                      continue;
                  }
                  $cid = isset($g_row['id']) ? (int)$g_row['id'] : 0;
                  if ($cid > 0 && ($gid_asis === null || $cid < $gid_asis)) {
                      $gid_asis = $cid;
                  }
              }
              if ($gid_asis !== null && $gid_asis > 0) {
                  foreach (admin_fetch_alumnos($esc_code_asis, $gid_asis, '') as $r_asis) {
                      if (isset($r_asis['activo']) && (int)$r_asis['activo'] !== 1) {
                          continue;
                      }
                      $asistencia_alumnos_mysql[] = [
                          'id' => (string)($r_asis['id'] ?? ''),
                          'nl' => $r_asis['numero_lista'] ?? '',
                          'nombre' => (string)($r_asis['nombre'] ?? ''),
                          'foto' => (string)($r_asis['foto'] ?? ''),
                          'grado' => $gd_asis,
                          'grupo' => $gp_asis,
                          'materia' => (string)$materia,
                      ];
                  }
              }
          }
      }
      $sort_ctx_alumnos($asistencia_alumnos_mysql);
      ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3><?= $module === 'asistencias' ? 'Pase de lista' : 'Listado de alumnos' ?></h3>
        <p>
          <?php if ($module === 'asistencias'): ?>
            Marque <strong class="sigae-att-a" style="padding:2px 6px;border-radius:6px;">A</strong> asistencia,
            <strong class="sigae-att-f" style="padding:2px 6px;border-radius:6px;">F</strong> falta o
            <strong class="sigae-att-r" style="padding:2px 6px;border-radius:6px;">R</strong> retardo (con minutos si aplica).
          <?php else: ?>
            Grupo seleccionado listo para trabajar dentro del módulo de <strong><?= h(ucfirst($module)) ?></strong>.
          <?php endif; ?>
        </p>
        <div class="header-actions">
          <span class="tag">Grado <?= h($grado) ?></span>
          <span class="tag">Grupo <?= h($grupo) ?></span>
          <?php if ($module !== 'asistencias'): ?>
          <span class="tag">Materia <?= h($materia) ?></span>
          <?php endif; ?>
          <span class="tag"><?= $module === 'asistencias' ? count($asistencia_alumnos_mysql) : ($module === 'semaforo' ? count($current_students) : count($lista_alumnos_mysql)) ?> alumnos</span>
          <?php if ($module === 'asistencias'): ?><span class="tag">Fecha <?= h($attendance_date) ?></span><?php endif; ?>
        </div>
      </div>
      <?php if (isset($_GET['saved'])): ?><div class="success"><?= $module === 'asistencias' ? 'Asistencia guardada correctamente.' : 'Registro guardado correctamente.' ?></div><?php endif; ?>
      <?php if (isset($_GET['error']) && $_GET['error'] === 'semaforo_db'): ?><div class="error" style="margin-bottom:14px;">No se pudo conectar a MySQL para guardar Semáforo.</div><?php endif; ?>
      <?php if ($module === 'asistencias' && isset($_GET['error'])): ?>
        <?php if ($_GET['error'] === 'asistencia_db'): ?><div class="error" style="margin-bottom:14px;">No se pudo guardar la asistencia en MySQL. Verifique la conexión.</div><?php endif; ?>
        <?php if ($_GET['error'] === 'asistencia_grupo'): ?><div class="error" style="margin-bottom:14px;">No se encontró el grupo en la escuela activa. Vuelva al selector de grupo.</div><?php endif; ?>
        <?php if ($_GET['error'] === 'asistencia_escuela'): ?><div class="error" style="margin-bottom:14px;">Seleccione una escuela en el menú antes de guardar asistencia.</div><?php endif; ?>
      <?php endif; ?>

      <?php if ($module === 'asistencias'): ?>
        <?php
        $asist_script_base = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
        ?>
        <style>
          .sigae-att-a { background:#dcfce7; color:#166534; font-weight:700; }
          .sigae-att-f { background:#fee2e2; color:#991b1b; font-weight:700; }
          .sigae-att-r { background:#ffedd5; color:#c2410c; font-weight:700; }
          .sigae-att-min-wrap { display:inline-block; margin-left:8px; vertical-align:middle; }
          .sigae-att-min-wrap select:disabled { opacity:0.45; cursor:not-allowed; }
          .sigae-att-capture-cell { white-space:nowrap; }
        </style>
        <div class="selector-box" style="max-width:none; margin-top:20px;">
          <div id="sigae_photo_modal" style="position:fixed;inset:0;background:rgba(2,6,23,.68);display:none;z-index:100000;align-items:center;justify-content:center;padding:18px;">
            <div style="background:#fff;border-radius:16px;max-width:960px;width:100%;padding:14px;position:relative;box-shadow:0 18px 50px rgba(0,0,0,.25);">
              <div style="display:flex;justify-content:flex-end;margin-bottom:10px;">
                <button type="button" id="sigae_photo_modal_close" class="btn secondary" style="border-radius:10px;">Cerrar</button>
              </div>
              <img id="sigae_photo_modal_img" src="" alt="" style="width:100%;max-height:78vh;object-fit:contain;border-radius:12px;display:block;margin:0 auto;background:#f8fafc;">
            </div>
          </div>
          <div class="selector-grid" style="grid-template-columns:220px auto; align-items:end; gap:12px; margin-bottom:18px;">
            <div class="field">
              <label>Fecha</label>
              <input type="date" id="sigae_attendance_date" value="<?= h($attendance_date) ?>" autocomplete="off">
            </div>
            <form method="get" id="sigae_form_load_att" style="margin:0;">
              <input type="hidden" name="page" value="list">
              <input type="hidden" name="module" value="asistencias">
              <input type="hidden" name="grado" value="<?= h($grado) ?>">
              <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
              <input type="hidden" name="materia" value="<?= h($materia) ?>">
              <input type="hidden" name="attendance_date" id="sigae_att_date_get" value="<?= h($attendance_date) ?>">
              <button class="btn secondary" type="submit">Cargar / Consultar esta fecha</button>
            </form>
          </div>
          <form method="post" id="sigae_form_save_att">
            <input type="hidden" name="action" value="save_attendance">
            <input type="hidden" name="grado" value="<?= h($grado) ?>">
            <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="materia" value="<?= h($materia) ?>">
            <input type="hidden" name="attendance_date" id="sigae_att_date_post" value="<?= h($attendance_date) ?>">
            <div class="table-wrap" style="margin-top:0;">
              <table>
                <thead>
                  <tr>
                    <th>Foto</th>
                    <th>N.L.</th>
                    <th>Apellidos y nombre(s)</th>
                    <th>Grupo</th>
                    <th>Captura</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($asistencia_alumnos_mysql as $stu):
                      $stu_id_attr = (string)($stu['id'] ?? '');
                      $saved_row = asistencias_normalizar_fila_mapa($current_attendance[$stu['id']] ?? 'Asistencia');
                      $saved_est = $saved_row['estado'];
                      $saved_min = $saved_row['minutos_retardo'];
                      $is_r = ($saved_est === 'Retardo');
                      $min_match = $is_r && $saved_min !== null && in_array((int)$saved_min, [5, 10, 15, 20, 21], true);
                      ?>
                    <tr class="sigae-att-row" data-alumno-id="<?= h($stu_id_attr) ?>">
                      <td>
                        <?php
                          $fotoRel = trim((string)($stu['foto'] ?? ''));
                          $fotoAbs = ($fotoRel !== '') ? admin_alumno_foto_abs_path($fotoRel) : null;
                          $fotoOk = ($fotoAbs !== null && is_file($fotoAbs));
                        ?>
                        <?php if ($fotoOk): ?>
                          <img
                            class="avatar sigae-photo-open"
                            style="display:block;object-fit:cover;cursor:pointer;"
                            src="<?= h($fotoRel) ?>"
                            alt="<?= h((string)($stu['nombre'] ?? '')) ?>"
                            data-photo-src="<?= h($fotoRel) ?>"
                            data-photo-alt="<?= h((string)($stu['nombre'] ?? '')) ?>"
                          >
                        <?php else: ?>
                          <div class="avatar"><?= h(initials($stu['nombre'])) ?></div>
                        <?php endif; ?>
                      </td>
                      <td><?= h($stu['nl']) ?></td>
                      <td><strong><?= h($stu['nombre']) ?></strong></td>
                      <td><?= h($stu['grado'] . '° ' . $stu['grupo']) ?></td>
                      <td class="sigae-att-capture-cell">
                        <div class="quick" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">
                          <label class="sigae-att-a" style="cursor:pointer;padding:6px 10px;border-radius:8px;display:inline-flex;align-items:center;gap:6px;">
                            <input type="radio" class="sigae-att-radio" name="attendance[<?= h($stu_id_attr) ?>]" value="Asistencia" <?= $saved_est === 'Asistencia' ? 'checked' : '' ?>> A
                          </label>
                          <label class="sigae-att-f" style="cursor:pointer;padding:6px 10px;border-radius:8px;display:inline-flex;align-items:center;gap:6px;">
                            <input type="radio" class="sigae-att-radio" name="attendance[<?= h($stu_id_attr) ?>]" value="Falta" <?= $saved_est === 'Falta' ? 'checked' : '' ?>> F
                          </label>
                          <label class="sigae-att-r" style="cursor:pointer;padding:6px 10px;border-radius:8px;display:inline-flex;align-items:center;gap:6px;">
                            <input type="radio" class="sigae-att-radio" name="attendance[<?= h($stu_id_attr) ?>]" value="Retardo" <?= $is_r ? 'checked' : '' ?>> R
                          </label>
                          <span class="sigae-att-min-wrap">
                            <label class="mini" style="margin-right:6px;">Min.</label>
                            <select name="attendance_min[<?= h($stu_id_attr) ?>]" class="sigae-att-min" data-aid="<?= h($stu_id_attr) ?>" <?= $is_r ? '' : 'disabled' ?>>
                              <?php
                                $opts = [
                                    5 => '5',
                                    10 => '10',
                                    15 => '15',
                                    20 => '20',
                                    21 => 'Más de 20',
                                ];
                                foreach ($opts as $vk => $lab) {
                                    $sel = '';
                                    if ($is_r) {
                                        if ($min_match && (int)$saved_min === (int)$vk) {
                                            $sel = ' selected';
                                        } elseif (!$min_match && $vk === 5) {
                                            $sel = ' selected';
                                        }
                                    }
                                    echo '<option value="' . (int)$vk . '"' . $sel . '>' . h($lab) . '</option>';
                                }
                              ?>
                            </select>
                          </span>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="header-actions" style="margin-top:18px;">
              <button class="btn" type="submit">Guardar asistencia</button>
              <a class="btn secondary" id="sigae_att_pdf_link" href="<?= h($asist_script_base) ?>?<?= h(http_build_query(['action' => 'download_attendance_pdf', 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia, 'attendance_date' => $attendance_date])) ?>">Descargar PDF</a>
              <a class="btn secondary" href="index.php?page=selector&module=asistencias">Cambiar grupo</a>
            </div>
          </form>
          <script>
          (function () {
            var d = document.getElementById('sigae_attendance_date');
            var hGet = document.getElementById('sigae_att_date_get');
            var hPost = document.getElementById('sigae_att_date_post');
            var pdf = document.getElementById('sigae_att_pdf_link');
            if (!d || !hGet || !hPost || !pdf) return;
            var selfBase = <?= json_encode($asist_script_base, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            var grado = <?= json_encode((string)$grado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            var grupo = <?= json_encode((string)$grupo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            var materia = <?= json_encode((string)$materia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            function syncHiddens() {
              var v = d.value || '';
              hGet.value = v;
              hPost.value = v;
            }
            function updatePdf() {
              var qs = new URLSearchParams();
              qs.set('action', 'download_attendance_pdf');
              qs.set('grado', grado);
              qs.set('grupo', grupo);
              qs.set('materia', materia);
              qs.set('attendance_date', d.value || '');
              pdf.href = selfBase + '?' + qs.toString();
            }
            d.addEventListener('change', function () { syncHiddens(); updatePdf(); });
            d.addEventListener('input', updatePdf);
            var loadForm = document.getElementById('sigae_form_load_att');
            if (loadForm) loadForm.addEventListener('submit', syncHiddens);
            var saveForm = document.getElementById('sigae_form_save_att');
            if (saveForm) saveForm.addEventListener('submit', syncHiddens);
            syncHiddens();
            updatePdf();
            document.querySelectorAll('tr.sigae-att-row').forEach(function (row) {
              var radios = row.querySelectorAll('.sigae-att-radio');
              var selMin = row.querySelector('.sigae-att-min');
              function syncRow() {
                var chk = row.querySelector('.sigae-att-radio:checked');
                var isR = chk && chk.value === 'Retardo';
                if (selMin) {
                  selMin.disabled = !isR;
                  if (!isR) {
                    selMin.selectedIndex = 0;
                  }
                }
              }
              radios.forEach(function (r) { r.addEventListener('change', syncRow); });
              syncRow();
            });
          })();
          </script>
          <script>
          (function () {
            var modal = document.getElementById('sigae_photo_modal');
            var img = document.getElementById('sigae_photo_modal_img');
            var closeBtn = document.getElementById('sigae_photo_modal_close');
            if (!modal || !img) return;
            var ignoreClickUntil = 0;

            function openBySrc(src, alt) {
              if (!src) return;
              img.src = src;
              img.alt = alt || '';
              modal.style.display = 'flex';
            }

            function closeModal() {
              modal.style.display = 'none';
              img.src = '';
            }

            modal.addEventListener('click', function (e) {
              if (e.target === modal) closeModal();
            });
            modal.addEventListener('touchstart', function (e) {
              if (e.target === modal) {
                e.preventDefault();
                closeModal();
              }
            }, { passive: false });

            if (closeBtn) closeBtn.addEventListener('click', closeModal);

            document.addEventListener('keydown', function (e) {
              if (e.key === 'Escape') closeModal();
            });

            var thumbs = document.querySelectorAll('.sigae-photo-open');
            thumbs.forEach(function (t) {
              var src = t.getAttribute('data-photo-src') || t.getAttribute('src');
              var alt = t.getAttribute('data-photo-alt') || '';

              t.addEventListener('touchstart', function (ev) {
                ev.preventDefault();
                ignoreClickUntil = Date.now() + 750;
                openBySrc(src, alt);
              }, { passive: false });

              t.addEventListener('click', function (ev) {
                if (Date.now() < ignoreClickUntil) return;
                ev.preventDefault();
                openBySrc(src, alt);
              });
            });
          })();
          </script>
        </div>
      <?php elseif ($module === 'semaforo'): ?>
        <?php
        $self = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
        $esc_code = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $ctx_group_key = (string)($grado . $grupo);
        $saved_map = [];
        $pdo = sigae_pdo();
        if ($pdo) {
            try {
                $st = $pdo->prepare("SELECT codigo_alumno_app, academico, conductual FROM semaforos WHERE escuela_code = :esc AND grupo_key = :gk AND materia = :mat");
                $st->execute([
                    ':esc' => $esc_code !== '' ? $esc_code : 'NA',
                    ':gk' => $ctx_group_key,
                    ':mat' => (string)$materia,
                ]);
                foreach ($st->fetchAll() as $r) {
                    $saved_map[(string)$r['codigo_alumno_app']] = [
                        'academico' => (string)($r['academico'] ?? ''),
                        'conductual' => (string)($r['conductual'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
                $saved_map = [];
            }
        }

        $sum = [
            'acad' => ['Verde' => 0, 'Amarillo' => 0, 'Rojo' => 0],
            'cond' => ['Verde' => 0, 'Amarillo' => 0, 'Rojo' => 0],
        ];
        foreach ($current_students as $stu) {
            $sid = (string)$stu['id'];
            $a = $saved_map[$sid]['academico'] ?? '';
            $c = $saved_map[$sid]['conductual'] ?? '';
            if (isset($sum['acad'][$a])) $sum['acad'][$a]++;
            if (isset($sum['cond'][$c])) $sum['cond'][$c]++;
        }
        $colors = ['Verde' => '#16a34a', 'Amarillo' => '#d97706', 'Rojo' => '#dc2626'];
        ?>
        <div class="selector-box" style="max-width:none; margin-top:20px;">
          <div class="welcome-meta" style="max-width:none; margin-top:0;">
            <div class="meta-card"><strong>Acad. verde</strong><?= (int)$sum['acad']['Verde'] ?></div>
            <div class="meta-card"><strong>Acad. amarillo</strong><?= (int)$sum['acad']['Amarillo'] ?></div>
            <div class="meta-card"><strong>Acad. rojo</strong><?= (int)$sum['acad']['Rojo'] ?></div>
            <div class="meta-card"><strong>Cond. verde</strong><?= (int)$sum['cond']['Verde'] ?></div>
            <div class="meta-card"><strong>Cond. amarillo</strong><?= (int)$sum['cond']['Amarillo'] ?></div>
            <div class="meta-card"><strong>Cond. rojo</strong><?= (int)$sum['cond']['Rojo'] ?></div>
          </div>

          <form method="post" style="margin-top:16px;">
            <input type="hidden" name="action" value="save_semaforo">
            <input type="hidden" name="grado" value="<?= h($grado) ?>">
            <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="materia" value="<?= h($materia) ?>">
            <div class="table-wrap" style="margin-top:0;">
              <table style="min-width:980px;">
                <thead>
                  <tr>
                    <th>N.L.</th>
                    <th>Apellidos y nombre(s)</th>
                    <th>Desempeño académico</th>
                    <th>Desempeño conductual</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($current_students as $stu):
                    $sid = (string)$stu['id'];
                    $svA = $saved_map[$sid]['academico'] ?? '';
                    $svC = $saved_map[$sid]['conductual'] ?? '';
                    ?>
                    <tr>
                      <td><?= h($stu['nl']) ?></td>
                      <td><strong><?= h($stu['nombre']) ?></strong></td>
                      <td>
                        <select name="semaforo[<?= h($sid) ?>][academico]" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid #c8d4e3; font-weight:700; color:#0f172a; background:#fff;">
                          <option value="" <?= $svA===''?'selected':'' ?>>—</option>
                          <?php foreach (['Verde','Amarillo','Rojo'] as $opt): ?>
                            <option value="<?= h($opt) ?>" <?= $svA===$opt?'selected':'' ?> style="font-weight:700;"><?= h($opt) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <?php if ($svA !== '' && isset($colors[$svA])): ?>
                          <div style="margin-top:6px; font-size:12px; font-weight:800; color:<?= h($colors[$svA]) ?>;"><?= h($svA) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <select name="semaforo[<?= h($sid) ?>][conductual]" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid #c8d4e3; font-weight:700; color:#0f172a; background:#fff;">
                          <option value="" <?= $svC===''?'selected':'' ?>>—</option>
                          <?php foreach (['Verde','Amarillo','Rojo'] as $opt): ?>
                            <option value="<?= h($opt) ?>" <?= $svC===$opt?'selected':'' ?> style="font-weight:700;"><?= h($opt) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <?php if ($svC !== '' && isset($colors[$svC])): ?>
                          <div style="margin-top:6px; font-size:12px; font-weight:800; color:<?= h($colors[$svC]) ?>;"><?= h($svC) ?></div>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="header-actions" style="margin-top:18px;">
              <button class="btn" type="submit">Guardar semáforo</button>
              <a class="btn secondary" href="index.php?page=selector&module=semaforo">Cambiar grupo</a>
              <a class="btn secondary" href="index.php?page=menu">Menú principal</a>
            </div>
          </form>
          <div class="mini" style="margin-top:10px;">Use “—” si todavía no desea asignar un color.</div>
        </div>
      <?php else: ?>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Foto</th>
                <th>N.L.</th>
                <th>Apellidos y nombre(s)</th>
                <th>Grado</th>
                <th>Materia</th>
                <th>Atajo rápido</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($lista_alumnos_mysql as $stu): ?>
                <tr>
                  <td>
                    <?php
                      $fotoRel = trim((string)($stu['foto'] ?? ''));
                      $fotoAbs = ($fotoRel !== '') ? admin_alumno_foto_abs_path($fotoRel) : null;
                      $fotoOk = ($fotoAbs !== null && is_file($fotoAbs));
                    ?>
                    <?php if ($fotoOk): ?>
                      <img
                        class="avatar sigae-photo-open"
                        style="display:block;object-fit:cover;cursor:pointer;"
                        src="<?= h($fotoRel) ?>"
                        alt="<?= h((string)($stu['nombre'] ?? '')) ?>"
                        data-photo-src="<?= h($fotoRel) ?>"
                        data-photo-alt="<?= h((string)($stu['nombre'] ?? '')) ?>"
                      >
                    <?php else: ?>
                      <div class="avatar"><?= h(initials($stu['nombre'])) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= h($stu['nl']) ?></td>
                  <td><strong><?= h($stu['nombre']) ?></strong></td>
                  <td><?= h($stu['grado'] . '° ' . $stu['grupo']) ?></td>
                  <td><?= h($stu['materia']) ?></td>
                  <td class="quick">
                    <a class="a1" href="index.php?page=form&module=reporte&grado=<?= h($grado) ?>&grupo=<?= h($grupo) ?>&materia=<?= h($materia) ?>&student=<?= h($stu['id']) ?>">Reporte académico</a>
                    <a class="a2" href="index.php?page=form&module=bitacora&grado=<?= h($grado) ?>&grupo=<?= h($grupo) ?>&materia=<?= h($materia) ?>&student=<?= h($stu['id']) ?>">Bitácora y reportes</a>
                    <a class="a2" href="index.php?<?= h(http_build_query([
                        'page' => 'seguimiento',
                        'student' => $stu['id'],
                        'grado' => $grado,
                        'grupo' => $grupo,
                        'materia' => $materia,
                        'module' => $module,
                        'trimestre' => (int)$trimestre,
                    ])) ?>" title="Seguimiento individual de rezago">🔍 Seguimiento</a>
                  <a class="a1" style="background:#eef7ff;border-color:#cfe3ff;color:#0b2c5f;" href="<?= h(basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'))) ?>?<?= h(http_build_query(array_filter([
                      'page' => 'expediente',
                      'grado' => $grado,
                      'grupo' => $grupo,
                      'materia' => $materia,
                      'module' => $module,
                      'student' => $stu['id'],
                      'trimestre' => (int)$trimestre,
                  ], function ($v) { return $v !== null && $v !== ''; }))) ?>">Ver expediente</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div id="sigae_photo_modal" style="position:fixed;inset:0;background:rgba(2,6,23,.68);display:none;z-index:100000;align-items:center;justify-content:center;padding:18px;">
          <div style="background:#fff;border-radius:16px;max-width:960px;width:100%;padding:14px;position:relative;box-shadow:0 18px 50px rgba(0,0,0,.25);">
            <div style="display:flex;justify-content:flex-end;margin-bottom:10px;">
              <button type="button" id="sigae_photo_modal_close" class="btn secondary" style="border-radius:10px;">Cerrar</button>
            </div>
            <img id="sigae_photo_modal_img" src="" alt="" style="width:100%;max-height:78vh;object-fit:contain;border-radius:12px;display:block;margin:0 auto;background:#f8fafc;">
          </div>
        </div>
        <script>
        (function () {
          var modal = document.getElementById('sigae_photo_modal');
          var img = document.getElementById('sigae_photo_modal_img');
          var closeBtn = document.getElementById('sigae_photo_modal_close');
          if (!modal || !img) return;
          var ignoreClickUntil = 0;

          function openBySrc(src, alt) {
            if (!src) return;
            img.src = src;
            img.alt = alt || '';
            modal.style.display = 'flex';
          }

          function closeModal() {
            modal.style.display = 'none';
            img.src = '';
          }

          modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
          });
          modal.addEventListener('touchstart', function (e) {
            if (e.target === modal) {
              e.preventDefault();
              closeModal();
            }
          }, { passive: false });

          if (closeBtn) closeBtn.addEventListener('click', closeModal);

          document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
          });

          var thumbs = document.querySelectorAll('.sigae-photo-open');
          thumbs.forEach(function (t) {
            var src = t.getAttribute('data-photo-src') || t.getAttribute('src');
            var alt = t.getAttribute('data-photo-alt') || '';

            t.addEventListener('touchstart', function (ev) {
              ev.preventDefault();
              ignoreClickUntil = Date.now() + 750;
              openBySrc(src, alt);
            }, { passive: false });

            t.addEventListener('click', function (ev) {
              if (Date.now() < ignoreClickUntil) return;
              ev.preventDefault();
              openBySrc(src, alt);
            });
          });
        })();
        </script>
        <div class="mini" style="margin-top:18px;">
          <a class="back-link" href="index.php?page=selector&module=<?= h($module) ?>">← Cambiar grupo</a>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'seguimiento'): ?>
      <?php
        $esc_seg = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $seg_self = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
        $pdo_seg = sigae_pdo();
        $rz_stu = is_array($selected_student) ? $selected_student : null;
        $rz_id = ($rz_stu && ctype_digit((string)($rz_stu['id'] ?? ''))) ? (int)$rz_stu['id'] : 0;
        $rz_hist = ($pdo_seg && $esc_seg !== '' && $rz_id > 0)
            ? seguimiento_rezago_fetch_ultimos($pdo_seg, $esc_seg, $rz_id, 5)
            : [];
        $rz_fecha_default = date('Y-m-d');
        $rz_trim_default = (isset($trimestre) && (int)$trimestre >= 1 && (int)$trimestre <= 3) ? (int)$trimestre : 1;
        if (isset($_GET['trimestre'])) {
            $rz_gt = (int)$_GET['trimestre'];
            if ($rz_gt >= 1 && $rz_gt <= 3) {
                $rz_trim_default = $rz_gt;
            }
        }
      ?>
      <?php if ($esc_seg === ''): ?>
        <div class="notice" style="margin-top:16px;">Seleccione una escuela activa.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="<?= h($seg_self) ?>?page=menu">← Menú</a></div>
      <?php elseif (!$rz_stu || $rz_id <= 0): ?>
        <div class="notice" style="margin-top:16px;">Indique un alumno válido en la URL (<code>student</code> numérico) desde el listado.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="<?= h($seg_self) ?>?<?= h(http_build_query(['page' => 'list', 'module' => $module, 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia])) ?>">← Volver al listado</a></div>
      <?php elseif ($pdo_seg && !expediente_alumno_id_valid_for_escuela($pdo_seg, $rz_id, $esc_seg)): ?>
        <div class="error" style="margin-top:16px;">El alumno no corresponde a la escuela activa o no existe.</div>
        <div class="mini" style="margin-top:18px;"><a class="back-link" href="<?= h($seg_self) ?>?<?= h(http_build_query(['page' => 'list', 'module' => $module, 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia])) ?>">← Volver al listado</a></div>
      <?php else: ?>
        <?php if (isset($_GET['rez_ok'])): ?><div class="success">Registro de seguimiento guardado.</div><?php endif; ?>
        <?php if (isset($_GET['rez_err'])): ?>
          <div class="error" style="margin-bottom:14px;"><?= ($_GET['rez_err'] ?? '') === 'db' ? 'No se pudo guardar en MySQL (tabla seguimiento_rezago).' : 'No se pudo validar o guardar el registro. Revise datos y escuela activa.' ?></div>
        <?php endif; ?>
        <div class="form-card card" style="margin-top:16px;padding:20px 22px;border-radius:14px;border:1px solid #c8d4e3;background:#fff;">
          <h3 style="margin:0 0 6px;font-size:1.55rem;line-height:1.2;"><?= h((string)($rz_stu['nombre'] ?? '')) ?></h3>
          <p style="margin:0 0 18px;color:#64748b;font-size:15px;"><?= h((string)($rz_stu['grado'] ?? '') . '° Grupo ' . (string)($rz_stu['grupo'] ?? '')) ?> · <?= h((string)$materia) ?></p>
          <form method="post" style="margin:0;">
            <input type="hidden" name="action" value="save_seguimiento_rezago">
            <input type="hidden" name="rz_alumno_id" value="<?= (int)$rz_id ?>">
            <input type="hidden" name="rz_grado" value="<?= h($grado) ?>">
            <input type="hidden" name="rz_grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="rz_materia" value="<?= h($materia) ?>">
            <input type="hidden" name="rz_module" value="<?= h($module) ?>">
            <div class="field" style="margin-bottom:14px;">
              <label>Fecha</label>
              <input type="date" name="rz_fecha" value="<?= h($rz_fecha_default) ?>" required style="max-width:220px;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;">
            </div>
            <div class="field" style="margin-bottom:16px;padding:16px 18px;border-radius:12px;border:2px solid #2563eb;background:linear-gradient(180deg,#eff6ff 0%,#f8fafc 100%);box-shadow:0 1px 3px rgba(37,99,235,.12);">
              <label for="rz_trimestre_sel" style="font-weight:700;font-size:15px;color:#1e3a8a;display:block;margin-bottom:8px;">Trimestre del seguimiento <span style="color:#b91c1c;">*</span></label>
              <p class="mini" style="margin:0 0 10px;color:#475569;font-size:13px;">Seleccione el trimestre académico al que corresponde este registro (alineado al SIGAE).</p>
              <select id="rz_trimestre_sel" name="rz_trimestre" required style="width:100%;max-width:420px;padding:12px 14px;border-radius:10px;border:2px solid #3b82f6;font-size:15px;font-weight:600;background:#fff;">
                <option value="1" <?= $rz_trim_default === 1 ? 'selected' : '' ?>>1er trimestre</option>
                <option value="2" <?= $rz_trim_default === 2 ? 'selected' : '' ?>>2do trimestre</option>
                <option value="3" <?= $rz_trim_default === 3 ? 'selected' : '' ?>>3er trimestre</option>
              </select>
            </div>
            <div class="selector-grid" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:14px;">
              <div class="field" style="margin:0;">
                <label>Trabajo en clase</label>
                <select name="rz_trabajo" style="width:100%;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;">
                  <option value="Si" selected>Sí</option>
                  <option value="No">No</option>
                </select>
              </div>
              <div class="field" style="margin:0;">
                <label>Trajo material</label>
                <select name="rz_material" style="width:100%;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;">
                  <option value="Si" selected>Sí</option>
                  <option value="No">No</option>
                  <option value="No aplica">No aplica</option>
                </select>
              </div>
              <div class="field" style="margin:0;">
                <label>Entrega de tarea</label>
                <select name="rz_tarea" style="width:100%;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;">
                  <option value="Si" selected>Sí</option>
                  <option value="No">No</option>
                  <option value="No aplica">No aplica</option>
                </select>
              </div>
            </div>
            <div class="field" style="margin-bottom:16px;">
              <label>Observaciones</label>
              <textarea name="rz_observaciones" rows="3" maxlength="4000" placeholder="Motivo o contexto si hubo incumplimiento." style="width:100%;padding:12px;border-radius:10px;border:1px solid #c8d4e3;font-size:14px;"></textarea>
            </div>
            <div class="header-actions" style="margin-top:0;">
              <button class="btn" type="submit">Guardar registro</button>
              <a class="btn secondary" href="<?= h($seg_self) ?>?<?= h(http_build_query(['page' => 'list', 'module' => $module, 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia])) ?>">Volver al listado</a>
              <a class="btn secondary" href="index.php?page=selector&module=<?= h($module) ?>">Cambiar grupo</a>
            </div>
          </form>
        </div>
        <div class="form-card" style="margin-top:22px;padding:18px;border-radius:14px;border:1px solid #e2e8f0;">
          <h4 style="margin:0 0 12px;">Historial reciente (últimos 5)</h4>
          <?php if (!$rz_hist): ?>
            <div class="notice" style="margin:0;">Aún no hay registros de seguimiento para este alumno.</div>
          <?php else: ?>
            <div class="table-wrap" style="margin:0;">
              <table style="font-size:13px;">
                <thead>
                  <tr>
                    <th>Fecha</th>
                    <th>Trim.</th>
                    <th>Trabajo</th>
                    <th>Material</th>
                    <th>Tarea</th>
                    <th>Observaciones</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($rz_hist as $hr): ?>
                    <tr>
                      <td><?= h((string)($hr['fecha'] ?? '')) ?></td>
                      <td><?= h((string)($hr['trimestre'] ?? '—')) ?></td>
                      <td><?= h(seguimiento_rezago_etiqueta_visual((string)($hr['trabajo'] ?? ''))) ?></td>
                      <td><?= h(seguimiento_rezago_etiqueta_visual((string)($hr['material'] ?? ''))) ?></td>
                      <td><?= h(seguimiento_rezago_etiqueta_visual((string)($hr['tarea'] ?? ''))) ?></td>
                      <td><?php
                        $ot = trim((string)($hr['observaciones'] ?? ''));
                        if (function_exists('mb_strlen') && $ot !== '' && mb_strlen($ot) > 80) {
                            $os = mb_substr($ot, 0, 77) . '…';
                        } else {
                            $os = strlen($ot) > 80 ? substr($ot, 0, 77) . '…' : $ot;
                        }
                        echo h($os);
                      ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    <?php elseif ($page === 'expediente' && $selected_student): ?>
      <?php
        $self = basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'));
        $esc_activa = (string)($_SESSION['escuela_seleccionada'] ?? '');
        $pdo_exp = sigae_pdo();
        // Expediente: trimestre y fechas SOLO desde la URL + escuela (no contexto global ni periodo_id pegado).
        $exp_req_trim = isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : 1;
        if ($exp_req_trim < 1 || $exp_req_trim > 3) {
            $exp_req_trim = 1;
        }
        $exp_ctx = null;
        if ($pdo_exp && $esc_activa !== '') {
            $exp_ctx = sigae_resolve_periodo_escolar($pdo_exp, $esc_activa, 0, $exp_req_trim);
        }
        if (!is_array($exp_ctx)) {
            $exp_ctx = ['trimestre' => $exp_req_trim, 'nombre' => 'Trimestre ' . $exp_req_trim, 'f_ini' => '', 'f_fin' => '', 'from_db' => false, 'periodo_id' => 0];
        }
        $exp_f_ini = (string)($exp_ctx['f_ini'] ?? '');
        $exp_f_fin = (string)($exp_ctx['f_fin'] ?? '');
        $exp_trim_num = (int)($exp_ctx['trimestre'] ?? $exp_req_trim);
        if ($exp_trim_num < 1 || $exp_trim_num > 3) {
            $exp_trim_num = $exp_req_trim;
        }
        $exp_trim_label = (string)($exp_ctx['nombre'] ?? ('Trimestre ' . $exp_trim_num));
        $exp_periodo_id_ui = (int)($exp_ctx['periodo_id'] ?? 0);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp_f_ini) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp_f_fin)) {
            $defR = eval_trimestre_rango_fechas($exp_trim_num >= 1 && $exp_trim_num <= 3 ? $exp_trim_num : 1);
            $exp_f_ini = $defR[0];
            $exp_f_fin = $defR[1];
        }
        $alumno_id_exp = (int)$selected_student['id'];
        $gid_exp = ($esc_activa !== '')
            ? asistencias_resolve_grupo_id($esc_activa, (string)$selected_student['grado'], (string)$selected_student['grupo'])
            : null;
        $exp_prom = null;
        $exp_asist_n = 0;
        $exp_dias_capturados = 0;
        $exp_pct_asistencia = null;
        if ($pdo_exp && $gid_exp !== null && $gid_exp > 0 && $alumno_id_exp > 0) {
            $exp_prom = expediente_promedio_calificaciones_trimestre(
                $pdo_exp,
                $gid_exp,
                (string)$materia,
                $exp_trim_num,
                $alumno_id_exp
            );
            $exp_dias_capturados = expediente_count_dias_asistencia_capturados(
                $pdo_exp,
                $esc_activa,
                $gid_exp,
                (string)$materia,
                $exp_f_ini,
                $exp_f_fin
            );
            $exp_asist_n = expediente_count_asistencias_trimestre(
                $pdo_exp,
                $esc_activa,
                $gid_exp,
                (string)$materia,
                $alumno_id_exp,
                $exp_f_ini,
                $exp_f_fin
            );
            if ($exp_dias_capturados > 0) {
                $exp_pct_asistencia = round(($exp_asist_n / $exp_dias_capturados) * 100, 1);
            }
        }
        $exp_pad = '';
        $exp_des = '';
        $exp_docs = [];
        $exp_bap = [];
        $exp_formatos_hist = [];
        if ($pdo_exp && $esc_activa !== '' && $alumno_id_exp > 0) {
            expediente_ensure_schema($pdo_exp);
            $exp_pad = expediente_fetch_padecimientos($pdo_exp, $alumno_id_exp, $esc_activa);
            $exp_des = expediente_fetch_desarrollo_alumno($pdo_exp, $alumno_id_exp, $esc_activa);
            $exp_docs = expediente_list_documentos($pdo_exp, $alumno_id_exp, $esc_activa);
            $exp_bap = bap_fetch_by_alumno($pdo_exp, $alumno_id_exp, $esc_activa);
            $exp_formatos_hist = sigae_formatos_log_fetch_for_alumno($pdo_exp, $alumno_id_exp, $esc_activa, 200);
        }
        $bap_catalogo = bap_catalogo_barreras();
        $exp_ident = sigae_escuela_identidad_por_code($esc_activa, $pdo_exp);
        $exp_nombre_plantel = (string)($exp_ident['nombre_completo'] ?? '');
        $exp_cct_plantel_ui = (string)($exp_ident['cct'] ?? '');
        $exp_logo = (string)($exp_ident['logo_src'] ?? '') !== '' ? (string)$exp_ident['logo_src'] : expediente_escuela_logo_src($esc_activa);
        $fotoRel = trim((string)($selected_student['foto'] ?? ''));
        $fotoAbs = ($fotoRel !== '') ? admin_alumno_foto_abs_path($fotoRel) : null;
        $fotoOk = ($fotoAbs !== null && is_file($fotoAbs));

        $exp_bit = [];
        $exp_rep = [];
        $exp_hist_sid = trim((string)$selected_student['id']);
        $exp_hist_aid = (ctype_digit($exp_hist_sid) && (int)$exp_hist_sid > 0) ? (int)$exp_hist_sid : null;
        try {
            $rows_b = db_fetch_history('bitacora', $exp_hist_sid, null, $exp_hist_aid);
        } catch (Throwable $e) {
            $rows_b = null;
        }
        try {
            $rows_r = db_fetch_history('reporte', $exp_hist_sid, null, $exp_hist_aid);
        } catch (Throwable $e) {
            $rows_r = null;
        }
        $push_hist = static function (array $r, string $tipo): array {
            $fr = (string)($r['fecha_registro'] ?? '');
            $obs = (string)($r['observaciones'] ?? '');
            $obsLine = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", "\n", "\t"], ' ', $obs)));
            $lim = 140;
            if (function_exists('mb_strlen') && $obsLine !== '') {
                $obsSnippet = mb_strlen($obsLine) > $lim ? mb_substr($obsLine, 0, $lim) . '…' : $obsLine;
            } else {
                $obsSnippet = strlen($obsLine) > $lim ? substr($obsLine, 0, $lim) . '…' : $obsLine;
            }
            return [
                'id' => $r['id'] ?? null,
                'fecha' => $fr !== '' ? date('d/m/Y H:i', strtotime($fr)) : '',
                'fecha_sort' => $fr,
                'categoria' => (string)($r['categoria'] ?? ''),
                'tipo' => (string)($r['tipo'] ?? ''),
                'gravedad' => (string)($r['gravedad'] ?? ''),
                'observaciones' => $obs,
                'obs_snippet' => $obsSnippet,
                'pasos' => (string)($r['pasos'] ?? ''),
                'estatus' => (string)($r['estatus'] ?? ''),
                'folio' => (string)($r['folio'] ?? ''),
                'estado_registro' => (string)($r['estado_registro'] ?? 'activo'),
                '_ts' => $fr !== '' ? strtotime($fr) : 0,
                '_tipo_hist' => $tipo,
            ];
        };
        if (is_array($rows_b)) {
            foreach ($rows_b as $r) {
                if (!expediente_registro_en_trimestre((string)($r['fecha_registro'] ?? ''), $exp_f_ini, $exp_f_fin)) {
                    continue;
                }
                $exp_bit[] = $push_hist($r, 'bit');
            }
        }
        if (is_array($rows_r)) {
            foreach ($rows_r as $r) {
                if (!expediente_registro_en_trimestre((string)($r['fecha_registro'] ?? ''), $exp_f_ini, $exp_f_fin)) {
                    continue;
                }
                $exp_rep[] = $push_hist($r, 'rep');
            }
        }
        $total_bit = count($exp_bit);
        $total_rep = count($exp_rep);
        $last_ts = 0;
        foreach ($exp_bit as $it) {
            if (($it['_ts'] ?? 0) > $last_ts) {
                $last_ts = (int)$it['_ts'];
            }
        }
        foreach ($exp_rep as $it) {
            if (($it['_ts'] ?? 0) > $last_ts) {
                $last_ts = (int)$it['_ts'];
            }
        }
        $last_label = $last_ts ? date('d/m/Y H:i', $last_ts) : '';
        // Sin periodo_id en query string: el trimestre manda y no se arrastra un periodo escolar ajeno.
        $exp_base_q = array_filter([
            'page' => 'expediente',
            'student' => (string)$selected_student['id'],
            'grado' => $grado,
            'grupo' => $grupo,
            'materia' => $materia,
            'module' => $module,
        ], static function ($v) {
            return $v !== null && $v !== '';
        });
        $exp_build_pdf_reg = function (string $tipoHist, $caseId) use ($self, $exp_base_q, $exp_trim_num): string {
            $q = array_merge($exp_base_q, [
                'page' => 'expediente_pdf_registro',
                'tipo' => $tipoHist,
                'case_id' => (int)$caseId,
                'trimestre' => (int)$exp_trim_num,
            ]);
            return $self . '?' . http_build_query($q);
        };
        $exp_href_pdf_completo = $self . '?' . http_build_query(array_merge($exp_base_q, [
            'page' => 'print_expediente_pdf',
            'trimestre' => (int)$exp_trim_num,
        ]));
      ?>
      <div id="expediente-root" class="expediente-root">
      <div class="welcome-box expediente-app-welcome expediente-no-print">
        <h3>Expediente del alumno</h3>
        <p>Vista por periodo: <strong>desempeño</strong>, <strong>asistencia</strong>, BAP e información complementaria.</p>
      </div>
      <?php if (isset($_GET['exp_ok'])): ?>
        <div class="success expediente-no-print" style="margin:12px 0;"><?php
          $exo = (string)($_GET['exp_ok'] ?? '');
          if ($exo === 'doc') {
              echo 'Documento guardado correctamente.';
          } elseif ($exo === 'bap') {
              echo 'Registro BAP guardado.';
          } elseif ($exo === 'des') {
              echo 'Desarrollo del alumno guardado.';
          } else {
              echo 'Información médica actualizada.';
          }
        ?></div>
      <?php endif; ?>
      <?php if (isset($_GET['exp_err'])): ?>
        <div class="error expediente-no-print" style="margin:12px 0;"><?= ($_GET['exp_err'] ?? '') === 'bap' ? 'No se pudo guardar el registro BAP. Revise categoría, barrera y datos del alumno.' : 'No se pudo completar la operación. Intente de nuevo o revise permisos de carpeta / tipo de archivo.' ?></div>
      <?php endif; ?>
      <div class="form-card expediente-print-sheet">
        <div class="expediente-print-header expediente-print-only">
          <?php if ($exp_logo !== ''): ?>
            <div class="expediente-print-logo-wrap">
              <img src="<?= h($exp_logo) ?>" alt="Logo escuela" class="expediente-print-logo">
            </div>
          <?php endif; ?>
          <h1 class="expediente-print-title">Expediente escolar — <?= h($exp_nombre_plantel !== '' ? $exp_nombre_plantel : ($esc_activa !== '' && isset($escuelas_sigae[$esc_activa]) ? $escuelas_sigae[$esc_activa] : ($esc_activa !== '' ? $esc_activa : 'SIGAE'))) ?></h1>
          <p class="expediente-print-sub"><?php
            $exp_sub = [];
            if ($exp_cct_plantel_ui !== '') {
                $exp_sub[] = 'CCT ' . $exp_cct_plantel_ui;
            }
            $exp_sub[] = $exp_trim_label;
            $exp_sub[] = date('d/m/Y');
            echo h(implode(' · ', $exp_sub));
          ?></p>
        </div>

        <div class="expediente-header-card">
          <div class="expediente-photo-block">
            <div class="expediente-photo-wrap">
              <?php if ($fotoOk): ?>
                <img class="expediente-photo" src="<?= h($fotoRel) ?>" alt="<?= h((string)$selected_student['nombre']) ?>">
              <?php else: ?>
                <div class="expediente-photo expediente-photo-placeholder"><?= h(initials((string)$selected_student['nombre'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <div class="expediente-header-text">
            <h2 class="expediente-alumno-nombre"><?= h($selected_student['nombre']) ?></h2>
            <p class="expediente-meta-line"><strong>Grupo:</strong> <?= h($selected_student['grado'] . '° ' . $selected_student['grupo']) ?> · <strong>Materia:</strong> <?= h($selected_student['materia']) ?></p>
            <p class="expediente-meta-line"><strong>Periodo:</strong> <?= h($exp_trim_label) ?> <span style="color:var(--muted);">(SIGAE T<?= (int)$exp_trim_num ?>)</span></p>
            <p class="expediente-meta-line"><strong>Escuela:</strong> <?php
              if ($esc_activa === '') {
                  echo 'No definida';
              } elseif ($exp_nombre_plantel !== '') {
                  echo h($exp_nombre_plantel . ($exp_cct_plantel_ui !== '' ? ' — CCT ' . $exp_cct_plantel_ui : ''));
              } else {
                  echo h($esc_activa);
              }
            ?></p>
            <div class="expediente-trim-row expediente-no-print">
              <span class="expediente-trim-label">Trimestre</span>
              <div class="expediente-trim-pills">
                <?php for ($t_pill = 1; $t_pill <= 3; $t_pill++):
                    $q_trim = array_merge($exp_base_q, ['trimestre' => $t_pill]);
                    $trim_active = ((int)$exp_trim_num === $t_pill);
                    ?>
                  <a class="expediente-trim-pill<?= $trim_active ? ' is-active' : '' ?>" href="<?= h($self) ?>?<?= h(http_build_query($q_trim)) ?>">T<?= $t_pill ?></a>
                <?php endfor; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="expediente-actions expediente-no-print" style="margin:12px 0; display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
          <a class="btn" href="<?= h($exp_href_pdf_completo) ?>" style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;">Descargar PDF del expediente</a>
        </div>

        <div class="expediente-stat-grid expediente-stats expediente-no-print" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
          <div class="meta-card expediente-stat-card">
            <strong>Desempeño (actividades)</strong>
            <?php if ($exp_prom !== null): ?>
              <div class="expediente-stat-val"><?= h((string)$exp_prom) ?></div>
              <p class="expediente-stat-hint">Promedio en hoja de actividades del periodo mostrado (NEM).</p>
            <?php else: ?>
              <div class="notice expediente-stat-hint" style="margin:8px 0 0;padding:8px;">Sin calificaciones en este periodo.</div>
            <?php endif; ?>
          </div>
          <div class="meta-card expediente-stat-card">
            <strong>Asistencia</strong>
            <?php if ($exp_pct_asistencia !== null): ?>
              <div class="expediente-stat-val" style="color:#047857;"><?= h((string)$exp_pct_asistencia) ?>%</div>
              <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:12px;">
                <span class="expediente-stat-hint" style="margin:0;"><?= (int)$exp_asist_n ?> / <?= (int)$exp_dias_capturados ?> días con lista</span>
                <span class="expediente-badge-asist"><?= h((string)$exp_pct_asistencia) ?>%</span>
              </div>
              <div class="expediente-bar-track" title="Sobre fechas en que hubo captura de asistencia (grupo/materia) en el periodo">
                <div class="expediente-bar-fill asist" style="width:<?= h((string)min(100, max(0, $exp_pct_asistencia))) ?>%;"></div>
              </div>
            <?php else: ?>
              <div class="notice expediente-stat-hint" style="margin:8px 0 0;padding:8px;">Sin datos o grupo no resuelto.</div>
            <?php endif; ?>
          </div>
        </div>

        <div class="history expediente-section expediente-no-print" style="margin-top:20px;padding:18px 20px;border-radius:14px;border:1px solid #c7d2fe;background:linear-gradient(180deg,#eef2ff 0%,#f8fafc 100%);">
          <h4 style="margin:0 0 8px;">Análisis integral 360° (Director / ATP)</h4>
          <p class="grade-hint" style="margin:0 0 14px;">La IA incorpora calificaciones, asistencia (todas las materias del grupo en el periodo), bitácora completa, seguimiento de rezago y alertas previas. Usa el servicio Google Gemini.</p>
          <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <button type="button" class="btn" id="exp_ia360_btn" style="width:auto;">🔍 Realizar Análisis Integral 360°</button>
            <button type="button" class="btn secondary" id="exp_ia360_save" style="width:auto;display:none;">📌 Guardar en Expediente</button>
            <span id="exp_ia360_status" style="font-size:13px;color:var(--muted);"></span>
          </div>
          <div id="exp_ia360_out" class="expediente-ia360-out" style="margin-top:16px;font-size:14px;line-height:1.55;color:#0f172a;"></div>
          <div id="exp_ia360_manual_wrap" class="expediente-no-print" style="display:none;margin-top:16px;padding:14px;border-radius:12px;border:1px solid #fecaca;background:#fff7f7;">
            <p id="exp_ia360_manual_msg" style="margin:0 0 10px;font-size:14px;color:#991b1b;line-height:1.45;"></p>
            <label for="exp_ia360_manual_ta" style="display:block;font-weight:600;margin-bottom:6px;font-size:13px;">Texto para copiar</label>
            <textarea id="exp_ia360_manual_ta" readonly rows="16" style="width:100%;box-sizing:border-box;padding:12px;border-radius:10px;border:1px solid #e2e8f0;font-size:13px;line-height:1.45;font-family:ui-monospace,Consolas,monospace;"></textarea>
          </div>
        </div>

        <div class="history expediente-section" style="margin:18px 0 0;">
          <h4>Desarrollo del alumno</h4>
          <p class="grade-hint expediente-no-print" style="margin-top:4px;">Resumen cualitativo del desempeño, participación y aprendizajes observados en el periodo (texto libre para directoría o familia).</p>
          <form class="expediente-no-print" method="post" style="margin:12px 0 0;">
            <input type="hidden" name="action" value="expediente_save_desarrollo">
            <input type="hidden" name="alumno_id" value="<?= (int)$alumno_id_exp ?>">
            <input type="hidden" name="grado" value="<?= h($grado) ?>">
            <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="materia" value="<?= h($materia) ?>">
            <input type="hidden" name="module" value="<?= h($module) ?>">
            <input type="hidden" name="trimestre" value="<?= (int)$exp_trim_num ?>">
            <input type="hidden" name="periodo_id" value="<?= (int)$exp_periodo_id_ui ?>">
            <label for="exp_desarrollo_alumno" class="expediente-no-print" style="display:block;font-weight:600;margin-bottom:6px;">Texto del resumen</label>
            <textarea id="exp_desarrollo_alumno" name="desarrollo_alumno" class="field" rows="5" maxlength="12000" placeholder="Fortalezas, áreas de oportunidad, participación, convivencia, etc." style="width:100%;padding:12px;border-radius:10px;border:1px solid #c8d4e3;"><?= h($exp_des) ?></textarea>
            <div style="margin-top:10px;">
              <button type="submit" class="btn secondary" style="width:auto;padding:10px 16px;">Guardar desarrollo</button>
            </div>
          </form>
          <div class="expediente-print-only" style="margin-top:10px;white-space:pre-wrap;border:1px solid #cbd5e1;border-radius:8px;padding:10px;min-height:48px;"><?= $exp_des !== '' ? nl2br(h($exp_des)) : '—' ?></div>
        </div>

        <div class="history expediente-section" style="margin-top:18px;">
          <h4>Barreras para el Aprendizaje y la Participación (BAP)</h4>
          <div class="expediente-bap-admin">
            <p class="grade-hint" style="margin-top:4px;">Atención a la diversidad: registro breve de barreras detectadas y ajuste razonable propuesto.</p>
            <button type="button" class="btn secondary" id="exp_bap_toggle" style="margin-top:8px;width:auto;padding:10px 16px;">＋ Registrar BAP</button>
            <div id="exp_bap_form_wrap" style="display:none;margin-top:14px;padding:16px;border:1px solid #c8d4e3;border-radius:12px;background:#f8fafc;">
              <form method="post" style="margin:0;">
                <input type="hidden" name="action" value="expediente_save_bap">
                <input type="hidden" name="alumno_id" value="<?= (int)$alumno_id_exp ?>">
                <input type="hidden" name="grado" value="<?= h($grado) ?>">
                <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
                <input type="hidden" name="materia" value="<?= h($materia) ?>">
                <input type="hidden" name="module" value="<?= h($module) ?>">
                <input type="hidden" name="trimestre" value="<?= (int)$exp_trim_num ?>">
                <input type="hidden" name="periodo_id" value="<?= (int)$exp_periodo_id_ui ?>">
                <div class="field" style="margin-bottom:12px;">
                  <label for="bap_categoria">Categoría</label>
                  <select id="bap_categoria" name="bap_categoria" required style="width:100%;max-width:360px;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;">
                    <?php foreach (array_keys($bap_catalogo) as $bcat): ?>
                      <option value="<?= h($bcat) ?>"><?= h($bcat) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field" style="margin-bottom:12px;">
                  <label for="bap_barrera">Barrera</label>
                  <select id="bap_barrera" name="bap_barrera" required style="width:100%;max-width:420px;padding:10px 12px;border-radius:10px;border:1px solid #c8d4e3;"></select>
                </div>
                <div class="field" style="margin-bottom:12px;">
                  <label for="bap_ajuste">Ajuste razonable</label>
                  <textarea id="bap_ajuste" name="bap_ajuste" rows="3" maxlength="4000" placeholder="Acción u orientación docente ante la barrera." style="width:100%;padding:12px;border-radius:10px;border:1px solid #c8d4e3;font-size:14px;"></textarea>
                </div>
                <div class="header-actions" style="margin:0;">
                  <button type="submit" class="btn" style="width:auto;">Guardar BAP</button>
                  <button type="button" class="btn secondary" id="exp_bap_cancel" style="width:auto;">Cancelar</button>
                </div>
              </form>
            </div>
          </div>
          <div class="exp-bap-print-list" style="margin-top:16px;display:grid;gap:12px;">
            <?php if (!$exp_bap): ?>
              <div class="notice" style="margin:0;">Aún no hay registros BAP para este alumno.</div>
            <?php else: ?>
              <?php foreach ($exp_bap as $br): ?>
                <div class="form-card" style="margin:0;padding:14px 16px;border-radius:12px;border-left:4px solid #0b2c5f;background:#fff;">
                  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;">
                    <strong style="font-size:15px;color:#0f172a;"><?= h((string)($br['barrera'] ?? '')) ?></strong>
                    <span class="tag" style="font-size:12px;"><?php
                      $bfts = strtotime((string)($br['fecha'] ?? ''));
                      echo $bfts ? h(date('d/m/Y H:i', $bfts)) : h((string)($br['fecha'] ?? ''));
                    ?></span>
                  </div>
                  <p style="margin:8px 0 0;font-size:13px;color:#64748b;"><strong>Categoría:</strong> <?= h((string)($br['categoria'] ?? '')) ?></p>
                  <?php if (trim((string)($br['ajuste'] ?? '')) !== ''): ?>
                    <p style="margin:10px 0 0;font-size:14px;white-space:pre-wrap;"><?= h((string)$br['ajuste']) ?></p>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
        <script>
        (function () {
          var catSel = document.getElementById('bap_categoria');
          var barSel = document.getElementById('bap_barrera');
          var catalog = <?= json_encode($bap_catalogo, JSON_UNESCAPED_UNICODE) ?>;
          function fillBarreras() {
            if (!catSel || !barSel || !catalog) return;
            var c = catSel.value;
            var opts = catalog[c] || [];
            barSel.innerHTML = '';
            opts.forEach(function (t) {
              var o = document.createElement('option');
              o.value = t;
              o.textContent = t;
              barSel.appendChild(o);
            });
          }
          if (catSel) { catSel.addEventListener('change', fillBarreras); fillBarreras(); }
          var tw = document.getElementById('exp_bap_form_wrap');
          var btn = document.getElementById('exp_bap_toggle');
          var ca = document.getElementById('exp_bap_cancel');
          if (btn && tw) btn.addEventListener('click', function () { tw.style.display = tw.style.display === 'none' ? 'block' : 'none'; });
          if (ca && tw) ca.addEventListener('click', function () { tw.style.display = 'none'; });
        })();
        </script>

        <div class="expediente-stats-print expediente-print-only" style="margin:14px 0; border:1px solid #cbd5e1; border-radius:10px; padding:12px;">
          <p><strong>Desempeño (promedio actividades):</strong> <?= $exp_prom !== null ? h((string)$exp_prom) : '—' ?></p>
          <p><strong>Asistencia (% sobre días con lista):</strong> <?= $exp_pct_asistencia !== null ? h((string)$exp_asist_n . ' días → ' . (string)$exp_pct_asistencia . '% (' . (string)$exp_dias_capturados . ' días capturados)') : '—' ?></p>
        </div>

        <div class="welcome-meta expediente-kpi-row expediente-no-print">
          <div class="meta-card"><strong>Bitácoras</strong><?= (int)$total_bit ?></div>
          <div class="meta-card"><strong>Reportes</strong><?= (int)$total_rep ?></div>
          <div class="meta-card"><strong>Último movimiento</strong><?= $last_label !== '' ? h($last_label) : '—' ?></div>
        </div>

        <div class="history expediente-section expediente-medical expediente-no-print">
          <h4>Información médica (padecimientos)</h4>
          <p class="grade-hint">Registro confidencial en la ficha. <strong>Guardar en ficha</strong> o <strong>Guardar (AJAX)</strong> sin recargar.</p>
          <form id="form_exp_pad" method="post" style="margin:0;">
            <input type="hidden" name="action" value="expediente_save_padecimientos">
            <input type="hidden" name="alumno_id" value="<?= (int)$alumno_id_exp ?>">
            <input type="hidden" name="grado" value="<?= h($grado) ?>">
            <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="materia" value="<?= h($materia) ?>">
            <input type="hidden" name="trimestre" value="<?= (int)$exp_trim_num ?>">
            <input type="hidden" name="periodo_id" value="<?= (int)$exp_periodo_id_ui ?>">
            <textarea id="exp_padecimientos" name="padecimientos" class="field" style="width:100%;padding:12px;border-radius:10px;border:1px solid #c8d4e3;"><?= h($exp_pad) ?></textarea>
            <div class="expediente-no-print" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
              <button type="submit" class="btn secondary" style="width:auto;padding:10px 16px;">Guardar en ficha</button>
              <button type="button" class="btn secondary" style="width:auto;padding:10px 16px;" id="exp_ajax_save_pad">Guardar (AJAX)</button>
              <span id="exp_ajax_pad_msg" style="font-size:13px;color:var(--muted);"></span>
            </div>
          </form>
        </div>

        <div class="history expediente-section expediente-print-medical">
          <h4 class="expediente-print-only">Enfermedades o padecimientos</h4>
          <div class="expediente-print-only" style="white-space:pre-wrap;border:1px solid #cbd5e1;border-radius:8px;padding:10px;min-height:48px;"><?= $exp_pad !== '' ? nl2br(h($exp_pad)) : '—' ?></div>
        </div>

        <div class="history expediente-section">
          <h4>Documentos del expediente</h4>
          <form class="expediente-no-print" method="post" enctype="multipart/form-data" style="margin:0 0 12px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
            <input type="hidden" name="action" value="expediente_upload_doc">
            <input type="hidden" name="alumno_id" value="<?= (int)$alumno_id_exp ?>">
            <input type="hidden" name="grado" value="<?= h($grado) ?>">
            <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
            <input type="hidden" name="materia" value="<?= h($materia) ?>">
            <input type="hidden" name="trimestre" value="<?= (int)$exp_trim_num ?>">
            <input type="hidden" name="periodo_id" value="<?= (int)$exp_periodo_id_ui ?>">
            <div class="field" style="margin:0;flex:1;min-width:200px;">
              <label>Subir documento (PDF o imagen)</label>
              <input type="file" name="expediente_archivo" accept=".pdf,image/*" required>
            </div>
            <button type="submit" class="btn secondary" style="width:auto;padding:10px 18px;">Subir documento</button>
          </form>
          <?php if (!$exp_docs): ?>
            <div class="notice">Aún no hay archivos adjuntos.</div>
          <?php else: ?>
            <ul class="expediente-doc-list" style="margin:0;padding-left:18px;">
              <?php foreach ($exp_docs as $doc): ?>
                <li style="margin:6px 0;">
                  <a href="<?= h((string)($doc['ruta'] ?? '')) ?>" target="_blank" rel="noopener"><?= h((string)($doc['nombre_original'] ?? 'documento')) ?></a>
                  <span style="color:var(--muted);font-size:12px;"> — <?= h((string)($doc['created_at'] ?? '')) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>

        <div class="history expediente-section" style="margin-top:16px;">
          <h4>Bitácora (periodo)</h4>
          <?php if (empty($exp_bit)): ?>
            <div class="notice">Sin registros en este periodo.</div>
          <?php else: ?>
            <div class="expediente-hist-grid">
              <?php foreach ($exp_bit as $item): ?>
                <div class="expediente-hist-card">
                  <div class="expediente-hist-top">
                    <span class="expediente-hist-date"><?= h($item['fecha']) ?></span>
                    <?php if (($item['folio'] ?? '') !== ''): ?><span class="expediente-hist-folio">Folio <?= h($item['folio']) ?></span><?php endif; ?>
                  </div>
                  <div class="expediente-hist-chips">
                    <?php if (trim($item['tipo']) !== ''): ?><span class="expediente-chip accent"><?= h($item['tipo']) ?></span><?php endif; ?>
                    <?php if (trim($item['categoria']) !== ''): ?><span class="expediente-chip"><?= h($item['categoria']) ?></span><?php endif; ?>
                    <?php if (trim($item['gravedad']) !== ''): ?><span class="expediente-chip"><?= h($item['gravedad']) ?></span><?php endif; ?>
                    <span class="expediente-chip"><?= h($item['estado_registro']) ?></span>
                  </div>
                  <p class="expediente-hist-snippet"><?= $item['obs_snippet'] !== '' ? h($item['obs_snippet']) : 'Sin resumen de observaciones.' ?></p>
                  <div class="expediente-hist-actions expediente-no-print">
                    <button type="button" class="btn secondary expediente-btn-ver">Ver</button>
                    <?php if (!empty($item['id'])): ?>
                      <a class="btn secondary" href="<?= h($exp_build_pdf_reg('bitacora', $item['id'])) ?>">Imprimir PDF</a>
                    <?php endif; ?>
                  </div>
                  <div class="expediente-hist-detail-src expediente-no-print">
                    <dl>
                      <dt>Bitácora — detalle</dt>
                      <dd style="margin-bottom:10px;"><?= h($item['fecha']) ?><?php if (($item['folio'] ?? '') !== ''): ?> · Folio <?= h($item['folio']) ?><?php endif; ?></dd>
                      <dt>Estado del registro</dt>
                      <dd><?= h($item['estado_registro']) ?></dd>
                      <dt>Tipo / categoría / gravedad</dt>
                      <dd><?= h($item['tipo']) ?> · <?= h($item['categoria']) ?> · <?= h($item['gravedad']) ?></dd>
                      <dt>Estatus</dt>
                      <dd><?= h($item['estatus']) ?></dd>
                      <dt>Observaciones</dt>
                      <dd><?= $item['observaciones'] !== '' ? nl2br(h($item['observaciones'])) : '—' ?></dd>
                      <dt>Pasos a seguir</dt>
                      <dd><?= $item['pasos'] !== '' ? nl2br(h($item['pasos'])) : '—' ?></dd>
                    </dl>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="history expediente-section">
          <h4>Reportes académicos (periodo)</h4>
          <?php if (empty($exp_rep)): ?>
            <div class="notice">Sin reportes en este periodo.</div>
          <?php else: ?>
            <div class="expediente-hist-grid">
              <?php foreach ($exp_rep as $item): ?>
                <div class="expediente-hist-card">
                  <div class="expediente-hist-top">
                    <span class="expediente-hist-date"><?= h($item['fecha']) ?></span>
                    <?php if (($item['folio'] ?? '') !== ''): ?><span class="expediente-hist-folio">Folio <?= h($item['folio']) ?></span><?php endif; ?>
                  </div>
                  <div class="expediente-hist-chips">
                    <?php if (trim($item['tipo']) !== ''): ?><span class="expediente-chip accent"><?= h($item['tipo']) ?></span><?php endif; ?>
                    <?php if (trim($item['categoria']) !== ''): ?><span class="expediente-chip"><?= h($item['categoria']) ?></span><?php endif; ?>
                    <?php if (trim($item['gravedad']) !== ''): ?><span class="expediente-chip"><?= h($item['gravedad']) ?></span><?php endif; ?>
                    <span class="expediente-chip"><?= h($item['estado_registro']) ?></span>
                  </div>
                  <p class="expediente-hist-snippet"><?= $item['obs_snippet'] !== '' ? h($item['obs_snippet']) : 'Sin resumen de observaciones.' ?></p>
                  <div class="expediente-hist-actions expediente-no-print">
                    <button type="button" class="btn secondary expediente-btn-ver">Ver</button>
                    <?php if (!empty($item['id'])): ?>
                      <a class="btn secondary" href="<?= h($exp_build_pdf_reg('reporte', $item['id'])) ?>">Imprimir PDF</a>
                    <?php endif; ?>
                  </div>
                  <div class="expediente-hist-detail-src expediente-no-print">
                    <dl>
                      <dt>Reporte académico — detalle</dt>
                      <dd style="margin-bottom:10px;"><?= h($item['fecha']) ?><?php if (($item['folio'] ?? '') !== ''): ?> · Folio <?= h($item['folio']) ?><?php endif; ?></dd>
                      <dt>Estado del registro</dt>
                      <dd><?= h($item['estado_registro']) ?></dd>
                      <dt>Tipo / categoría / gravedad</dt>
                      <dd><?= h($item['tipo']) ?> · <?= h($item['categoria']) ?> · <?= h($item['gravedad']) ?></dd>
                      <dt>Estatus</dt>
                      <dd><?= h($item['estatus']) ?></dd>
                      <dt>Observaciones</dt>
                      <dd><?= $item['observaciones'] !== '' ? nl2br(h($item['observaciones'])) : '—' ?></dd>
                      <dt>Pasos a seguir</dt>
                      <dd><?= $item['pasos'] !== '' ? nl2br(h($item['pasos'])) : '—' ?></dd>
                    </dl>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="history expediente-section" style="margin-top:22px;">
          <h4>Historial de documentos administrativos</h4>
          <p class="grade-hint expediente-no-print" style="margin-top:4px;">Registros de formatos oficiales emitidos desde <strong>Administración → Formatos de gestión</strong> (actas, citatorios, canalizaciones, etc.). Cada impresión queda asociada a este alumno.</p>
          <?php if (empty($exp_formatos_hist)): ?>
            <div class="notice">Aún no hay formatos registrados para este alumno.</div>
          <?php else: ?>
            <ul style="margin:0;padding-left:20px;line-height:1.6;">
              <?php foreach ($exp_formatos_hist as $fh): ?>
                <?php
                  $fh_ts = strtotime((string)($fh['fecha'] ?? ''));
                  $fh_fecha = $fh_ts ? date('d/m/Y', $fh_ts) : (string)($fh['fecha'] ?? '');
                  $fh_tipo = sigae_formatos_tipo_label((string)($fh['tipo_formato'] ?? ''));
                  $fh_folio_disp = str_pad((string)((int)($fh['id'] ?? 0) % 1000), 3, '0', STR_PAD_LEFT);
                  $fh_folio_full = (string)($fh['folio'] ?? '');
                ?>
                <li style="margin:8px 0;" title="<?= h($fh_folio_full !== '' ? 'Ref. ' . $fh_folio_full : '') ?>">
                  <?= h($fh_fecha) ?> — <?= h($fh_tipo) ?> <span style="color:var(--muted);">(Folio: <?= h($fh_folio_disp) ?>)</span>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>

        <div class="mini expediente-no-print" style="margin-top:18px;">
          <a class="back-link" href="<?= h($self) ?>?<?= h(http_build_query(array_filter([
              'page' => 'list',
              'module' => $module,
              'grado' => $grado,
              'grupo' => $grupo,
              'materia' => $materia,
              'trimestre' => isset($_GET['trimestre']) ? (int)$exp_trim_num : null,
          ], static function ($v) { return $v !== null && $v !== ''; }))) ?>">← Volver al listado</a>
        </div>
      </div>
      </div>

      <div id="expediente_hist_modal" class="expediente-modal-overlay expediente-no-print" role="dialog" aria-modal="true" aria-labelledby="expediente_hist_modal_title" aria-hidden="true">
        <div class="expediente-modal-box">
          <div class="expediente-modal-head">
            <h4 id="expediente_hist_modal_title">Detalle del registro</h4>
            <button type="button" class="expediente-modal-close" id="expediente_hist_modal_close" aria-label="Cerrar">×</button>
          </div>
          <div class="expediente-modal-body" id="expediente_hist_modal_body"></div>
        </div>
      </div>

      <script>
      (function () {
        window.addEventListener('beforeprint', function () {
          if (document.getElementById('expediente-root')) {
            document.body.classList.add('expediente-print-mode');
          }
        });
        window.addEventListener('afterprint', function () {
          document.body.classList.remove('expediente-print-mode');
        });
        var btn = document.getElementById('expediente_btn_print');
        if (btn) btn.addEventListener('click', function () {
          document.body.classList.add('expediente-print-mode');
          window.print();
          setTimeout(function () { document.body.classList.remove('expediente-print-mode'); }, 500);
        });
        var root = document.getElementById('expediente-root');
        var modal = document.getElementById('expediente_hist_modal');
        var modalBody = document.getElementById('expediente_hist_modal_body');
        var modalClose = document.getElementById('expediente_hist_modal_close');
        function expedienteCloseModal() {
          if (!modal) return;
          modal.classList.remove('is-open');
          modal.setAttribute('aria-hidden', 'true');
        }
        function expedienteOpenModal(html) {
          if (!modal || !modalBody) return;
          modalBody.innerHTML = html;
          modal.classList.add('is-open');
          modal.setAttribute('aria-hidden', 'false');
        }
        if (root && modal) {
          root.addEventListener('click', function (ev) {
            var ver = ev.target.closest('.expediente-btn-ver');
            if (!ver) return;
            ev.preventDefault();
            var card = ver.closest('.expediente-hist-card');
            if (!card) return;
            var src = card.querySelector('.expediente-hist-detail-src');
            expedienteOpenModal(src ? src.innerHTML : '<p>Sin contenido.</p>');
          });
        }
        if (modalClose) modalClose.addEventListener('click', expedienteCloseModal);
        if (modal) {
          modal.addEventListener('click', function (ev) {
            if (ev.target === modal) expedienteCloseModal();
          });
        }
        document.addEventListener('keydown', function (ev) {
          if (ev.key === 'Escape') expedienteCloseModal();
        });
        var ajaxBtn = document.getElementById('exp_ajax_save_pad');
        var ta = document.getElementById('exp_padecimientos');
        var msg = document.getElementById('exp_ajax_pad_msg');
        var selfFile = <?= json_encode($self, JSON_UNESCAPED_UNICODE) ?>;
        if (ajaxBtn && ta) {
          ajaxBtn.addEventListener('click', function () {
            msg.textContent = 'Guardando…';
            var fd = new FormData();
            fd.append('ajax_action', 'save_padecimientos');
            fd.append('alumno_id', <?= json_encode((string)$alumno_id_exp) ?>);
            fd.append('padecimientos', ta.value);
            fetch(selfFile + '?expediente_ajax=1', { method: 'POST', body: fd, credentials: 'same-origin' })
              .then(function (r) { return r.json(); })
              .then(function (j) {
                msg.textContent = j && j.ok ? (j.msg || 'Guardado.') : (j && j.msg ? j.msg : 'Error al guardar.');
                msg.style.color = j && j.ok ? '#166534' : '#a11f1f';
              })
              .catch(function () {
                msg.textContent = 'Error de red.';
                msg.style.color = '#a11f1f';
              });
          });
        }
        var iaBtn = document.getElementById('exp_ia360_btn');
        var iaSave = document.getElementById('exp_ia360_save');
        var iaStat = document.getElementById('exp_ia360_status');
        var iaOut = document.getElementById('exp_ia360_out');
        var iaManualWrap = document.getElementById('exp_ia360_manual_wrap');
        var iaManualMsg = document.getElementById('exp_ia360_manual_msg');
        var iaManualTa = document.getElementById('exp_ia360_manual_ta');
        var iaTextLast = '';
        function expEscapeHtml(s) {
          return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
        }
        function expFormatIa360Bold(s) {
          var parts = String(s).split(/\*\*/);
          var html = '';
          for (var i = 0; i < parts.length; i++) {
            var chunk = expEscapeHtml(parts[i]).replace(/\n/g, '<br>');
            if (i % 2 === 1) {
              html += '<strong>' + chunk + '</strong>';
            } else {
              html += chunk;
            }
          }
          return html;
        }
        if (iaBtn && iaOut) {
          iaBtn.addEventListener('click', function () {
            if (iaStat) {
              iaStat.textContent = 'Generando análisis…';
              iaStat.style.color = '#475569';
            }
            iaOut.innerHTML = '';
            iaTextLast = '';
            if (iaSave) iaSave.style.display = 'none';
            if (iaManualWrap) iaManualWrap.style.display = 'none';
            if (iaManualTa) iaManualTa.value = '';
            if (iaManualMsg) iaManualMsg.textContent = '';
            var fdIa = new FormData();
            fdIa.append('ajax_action', 'ia360_analizar');
            fdIa.append('alumno_id', <?= json_encode((string)$alumno_id_exp) ?>);
            fdIa.append('student_sid', <?= json_encode((string)$selected_student['id']) ?>);
            fdIa.append('nombre_alumno', <?= json_encode((string)$selected_student['nombre']) ?>);
            fdIa.append('grado', <?= json_encode((string)$selected_student['grado']) ?>);
            fdIa.append('grupo', <?= json_encode((string)$selected_student['grupo']) ?>);
            fdIa.append('materia', <?= json_encode((string)$materia) ?>);
            fdIa.append('trimestre', <?= json_encode((string)(int)$exp_trim_num) ?>);
            fetch(selfFile + '?expediente_ajax=1', { method: 'POST', body: fdIa, credentials: 'same-origin' })
              .then(function (r) {
                return r.text().then(function (txt) {
                  try {
                    return JSON.parse(txt);
                  } catch (e) {
                    return {
                      ok: false,
                      msg: 'Respuesta no válida (HTTP ' + r.status + '): ' + (txt ? String(txt).slice(0, 400) : '(vacío)')
                    };
                  }
                });
              })
              .then(function (j) {
                if (j && j.ok && j.text) {
                  if (iaStat) {
                    iaStat.textContent = '';
                    iaStat.style.color = '#166534';
                  }
                  iaOut.innerHTML = '';
                  iaTextLast = j.text;
                  iaOut.innerHTML = expFormatIa360Bold(j.text);
                  if (iaStat) {
                    iaStat.textContent = j.msg || 'Análisis generado correctamente.';
                    iaStat.style.color = '#166534';
                  }
                  if (iaSave) iaSave.style.display = 'inline-flex';
                  if (iaManualWrap) iaManualWrap.style.display = 'none';
                  if (iaManualTa) iaManualTa.value = '';
                  if (iaManualMsg) iaManualMsg.textContent = '';
                } else {
                  if (iaStat) {
                    iaStat.textContent = (j && j.msg) ? j.msg : 'No se pudo generar el análisis.';
                    iaStat.style.color = '#a11f1f';
                  }
                  if (j && j.manual_copy && iaManualWrap && iaManualMsg && iaManualTa) {
                    iaManualMsg.textContent = 'No se pudo conectar con la IA. Copia este texto y pégalo en el chat de Gemini o ChatGPT';
                    iaManualTa.value = j.manual_copy;
                    iaManualWrap.style.display = 'block';
                  } else {
                    if (iaManualWrap) iaManualWrap.style.display = 'none';
                    if (iaManualTa) iaManualTa.value = '';
                    if (iaManualMsg) iaManualMsg.textContent = '';
                  }
                }
              })
              .catch(function (err) {
                if (iaStat) {
                  iaStat.textContent = 'Error de red: ' + (err && err.message ? err.message : String(err));
                  iaStat.style.color = '#a11f1f';
                }
                if (iaManualWrap) iaManualWrap.style.display = 'none';
                if (iaManualTa) iaManualTa.value = '';
                if (iaManualMsg) iaManualMsg.textContent = '';
              });
          });
        }
        if (iaSave) {
          iaSave.addEventListener('click', function () {
            if (!iaTextLast) {
              if (iaStat) {
                iaStat.textContent = 'Primero ejecute el análisis.';
                iaStat.style.color = '#a11f1f';
              }
              return;
            }
            if (iaStat) {
              iaStat.textContent = 'Guardando en bitácora…';
              iaStat.style.color = '#475569';
            }
            var fdSv = new FormData();
            fdSv.append('ajax_action', 'ia360_guardar_bitacora');
            fdSv.append('alumno_id', <?= json_encode((string)$alumno_id_exp) ?>);
            fdSv.append('student_sid', <?= json_encode((string)$selected_student['id']) ?>);
            fdSv.append('grado', <?= json_encode((string)$selected_student['grado']) ?>);
            fdSv.append('grupo', <?= json_encode((string)$selected_student['grupo']) ?>);
            fdSv.append('materia', <?= json_encode((string)$materia) ?>);
            fdSv.append('texto_analisis', iaTextLast);
            fetch(selfFile + '?expediente_ajax=1', { method: 'POST', body: fdSv, credentials: 'same-origin' })
              .then(function (r) {
                return r.text().then(function (txt) {
                  try {
                    return JSON.parse(txt);
                  } catch (e) {
                    return {
                      ok: false,
                      msg: 'Respuesta no válida (HTTP ' + r.status + '): ' + (txt ? String(txt).slice(0, 400) : '(vacío)')
                    };
                  }
                });
              })
              .then(function (j) {
                if (iaStat) {
                  iaStat.textContent = j && j.msg ? j.msg : (j && j.ok ? 'Guardado.' : 'Error.');
                  iaStat.style.color = j && j.ok ? '#166534' : '#a11f1f';
                }
              })
              .catch(function (err) {
                if (iaStat) {
                  iaStat.textContent = 'Error de red al guardar: ' + (err && err.message ? err.message : String(err));
                  iaStat.style.color = '#a11f1f';
                }
              });
          });
        }
      })();
      </script>

    <?php elseif ($page === 'form' && $selected_student): ?>
      <?php $record_type = ($module === 'reporte') ? 'reporte' : 'bitacora'; ?>
      <div class="welcome-box" style="padding-bottom:0;">
        <h3><?= $record_type === 'reporte' ? 'Reporte académico' : 'Bitácora y reportes' ?></h3>
        <p>Registro individual para el alumno seleccionado.</p>
      </div>
      <div class="form-card">
        <?php if (isset($_GET['error']) && $_GET['error'] === 'record_save'): ?>
          <div class="error" style="margin-bottom:14px;">No se pudo guardar el registro en MySQL. Verifique la conexión y que existan las tablas <code>bitacoras</code> y <code>reportes</code>.</div>
        <?php endif; ?>
        <div class="welcome-meta" style="max-width:none;">
          <div class="meta-card"><strong>Alumno</strong><?= h($selected_student['nombre']) ?></div>
          <div class="meta-card"><strong>Grupo</strong><?= h($selected_student['grado'] . '° ' . $selected_student['grupo']) ?></div>
          <div class="meta-card"><strong>Materia</strong><?= h($selected_student['materia']) ?></div>
          <div class="meta-card"><strong>Fecha</strong><?= date('d/m/Y') ?></div>
        </div>

        <form method="post">
          <input type="hidden" name="action" value="save_record">
          <input type="hidden" name="record_type" value="<?= h($record_type) ?>">
          <input type="hidden" name="student_id" value="<?= h($selected_student['id']) ?>">
          <input type="hidden" name="group_key" value="<?= h($group_key) ?>">
          <input type="hidden" name="module" value="<?= h($module) ?>">
          <input type="hidden" name="grado" value="<?= h($grado) ?>">
          <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
          <input type="hidden" name="materia" value="<?= h($materia) ?>">

          <div class="form-grid">
            <div class="field">
              <label><?= $record_type === 'reporte' ? 'Tipo de falta predeterminado' : 'Categorizar la situación' ?></label>
              <select name="categoria" required>
                <option value="">Seleccione una opción</option>
                <?php foreach ($categorias as $cat): ?>
                  <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label>Estatus</label>
              <select name="estatus" required>
                <option>Abierto</option>
                <option>En seguimiento</option>
                <option>Cerrado</option>
              </select>
            </div>
          </div>

          <div class="field">
            <label>Observaciones</label>
            <textarea name="observaciones" placeholder="Describa la situación observada con redacción formal." required></textarea>
          </div>

          <div class="field">
            <label>Pasos a seguir</label>
            <select onchange="document.getElementById('pasos_text').value=this.value;">
              <option value="">Seleccione un paso sugerido</option>
              <?php foreach ($pasos_seguir as $paso): ?>
                <option value="<?= h($paso) ?>"><?= h($paso) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <textarea id="pasos_text" name="pasos" placeholder="Escriba aquí los pasos a seguir o el seguimiento acordado." required></textarea>
          </div>

          <div class="header-actions">
            <button class="btn" type="submit">Guardar registro</button>
            <?php if ($record_type === 'bitacora'): ?>
              <a class="btn secondary" href="<?= h(basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'))) ?>?<?= h(http_build_query(['page' => 'bitacora_print', 'student' => $selected_student['id'], 'grado' => $grado, 'grupo' => $grupo, 'materia' => $materia])) ?>">Vista imprimible</a>
            <?php endif; ?>
            <a class="btn secondary" href="index.php?page=list&module=<?= h($module === 'reporte' ? 'alumnos' : 'bitacora') ?>&grado=<?= h($grado) ?>&grupo=<?= h($grupo) ?>&materia=<?= h($materia) ?>">Volver al listado</a>
          </div>
        </form>

        <div class="history">
          <h4>Historial del alumno</h4>
          <?php
          // LEE BITÁCORA (MySQL) cuando $record_type === 'bitacora'
          // LEE REPORTES (MySQL) cuando $record_type === 'reporte'
          $history = [];
          try {
              $rows = db_fetch_history((string)$record_type, (string)$selected_student['id']);
          } catch (Throwable $e) {
              $rows = null;
          }
          if (is_array($rows)) {
              foreach ($rows as $r) {
                  $history[] = [
                      'fecha' => isset($r['fecha_registro']) ? date('d/m/Y H:i', strtotime((string)$r['fecha_registro'])) : '',
                      'categoria' => (string)($r['categoria'] ?? ''),
                      'observaciones' => (string)($r['observaciones'] ?? ''),
                      'pasos' => (string)($r['pasos'] ?? ''),
                      'estatus' => (string)($r['estatus'] ?? ''),
                      'estado_registro' => (string)($r['estado_registro'] ?? 'activo'),
                      'folio' => (string)($r['folio'] ?? ''),
                      'anulado_motivo' => (string)($r['anulado_motivo'] ?? ''),
                      'id' => $r['id'] ?? null,
                  ];
              }
          }
          ?>
          <?php if (empty($history)): ?>
            <div class="notice">Aún no hay registros guardados para este alumno en este módulo.</div>
          <?php else: ?>
            <?php foreach (array_reverse($history) as $item): ?>
              <div class="history-item">
                <?php if (!empty($item['folio'])): ?>
                  <div><strong>Folio:</strong> <?= h($item['folio']) ?></div>
                <?php endif; ?>
                <div><strong>Estado:</strong> <?= h($item['estado_registro'] ?? 'activo') ?></div>
                <div><strong>Fecha:</strong> <?= h($item['fecha']) ?></div>
                <div><strong>Categoría:</strong> <?= h($item['categoria']) ?></div>
                <div><strong>Observaciones:</strong> <?= nl2br(h($item['observaciones'])) ?></div>
                <div><strong>Pasos a seguir:</strong> <?= nl2br(h($item['pasos'])) ?></div>
                <div><strong>Estatus:</strong> <?= h($item['estatus']) ?></div>
                <?php if (($item['estado_registro'] ?? 'activo') === 'anulado' && !empty($item['anulado_motivo'])): ?>
                  <div><strong>Motivo de anulación:</strong> <?= nl2br(h($item['anulado_motivo'])) ?></div>
                <?php endif; ?>
                <?php if ($record_type === 'bitacora' && !empty($item['id'])): ?>
                  <div style="margin-top:10px;">
                    <a class="btn secondary" style="width:auto; padding:8px 12px; font-size:13px;" href="<?= h(basename((string)($_SERVER['PHP_SELF'] ?? 'index_mysql_prueba.php'))) ?>?<?= h(http_build_query(['page' => 'bitacora_print', 'case_id' => $item['id']])) ?>">Ver / Imprimir caso</a>
                  </div>
                <?php endif; ?>

                <?php if (!empty($item['id'])): ?>
                  <div class="header-actions" style="margin-top:12px;">
                    <?php if (($item['estado_registro'] ?? 'activo') === 'activo'): ?>
                      <form method="post" style="margin:0; display:inline-flex; gap:10px; flex-wrap:wrap; align-items:flex-start;">
                        <input type="hidden" name="action" value="br_update_estado">
                        <input type="hidden" name="op" value="validar">
                        <input type="hidden" name="record_type" value="<?= h($record_type) ?>">
                        <input type="hidden" name="record_id" value="<?= h((string)$item['id']) ?>">
                        <input type="hidden" name="student_id" value="<?= h($selected_student['id']) ?>">
                        <input type="hidden" name="module" value="<?= h($module) ?>">
                        <input type="hidden" name="grado" value="<?= h($grado) ?>">
                        <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
                        <input type="hidden" name="materia" value="<?= h($materia) ?>">
                        <button class="btn secondary" type="submit" style="width:auto; padding:8px 12px; font-size:13px;">Marcar como validado</button>
                      </form>

                      <details style="margin-top:10px;">
                        <summary style="cursor:pointer; font-weight:700; color:#0b2c5f;">Anular (requiere motivo)</summary>
                        <form method="post" style="margin-top:10px;">
                          <input type="hidden" name="action" value="br_update_estado">
                          <input type="hidden" name="op" value="anular">
                          <input type="hidden" name="record_type" value="<?= h($record_type) ?>">
                          <input type="hidden" name="record_id" value="<?= h((string)$item['id']) ?>">
                          <input type="hidden" name="student_id" value="<?= h($selected_student['id']) ?>">
                          <input type="hidden" name="module" value="<?= h($module) ?>">
                          <input type="hidden" name="grado" value="<?= h($grado) ?>">
                          <input type="hidden" name="grupo" value="<?= h($grupo) ?>">
                          <input type="hidden" name="materia" value="<?= h($materia) ?>">
                          <div class="field" style="margin:10px 0 0;">
                            <label>Motivo de anulación</label>
                            <textarea name="motivo" required placeholder="Escriba el motivo de anulación (obligatorio)."></textarea>
                          </div>
                          <button class="btn" type="submit" onclick="return confirm('¿Anular este registro? Esta acción no borra el registro; lo marca como anulado.');" style="width:auto;">Confirmar anulación</button>
                        </form>
                      </details>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="notice">
        <?php if ($page === 'expediente'): ?>
          No se encontró el alumno para este expediente. Compruebe el enlace o vuelva al listado y elija un alumno.
          <div class="header-actions" style="margin-top:12px;">
            <a class="btn secondary" href="index.php?page=list&module=alumnos&grado=<?= h($grado) ?>&grupo=<?= h($grupo) ?>&materia=<?= h($materia) ?>">Ir al listado</a>
            <a class="btn secondary" href="index.php?page=selector&module=alumnos">Cambiar grupo</a>
            <a class="btn secondary" href="index.php?page=menu">Menú principal</a>
          </div>
        <?php else: ?>
          No se encontró el alumno seleccionado. Vuelva al listado y seleccione un alumno para registrar Bitácora o Reporte.
          <div class="header-actions" style="margin-top:12px;">
            <a class="btn secondary" href="index.php?page=list&module=alumnos&grado=<?= h($grado) ?>&grupo=<?= h($grupo) ?>&materia=<?= h($materia) ?>">Ir al listado</a>
            <a class="btn secondary" href="index.php?page=selector&module=bitacora">Cambiar grupo / módulo</a>
            <a class="btn secondary" href="index.php?page=menu">Menú principal</a>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
</body>
</html>
