<?php
/** No database or session is opened by these installation checks. */
function panel_requirements(): array {
    $checks = ['PHP 7.4 ou superior' => PHP_VERSION_ID >= 70400];
    foreach (['pdo','pdo_sqlite','mbstring','fileinfo','json','session','zlib','curl','openssl'] as $name) {
        $checks['Extensão '.$name] = extension_loaded($name);
    }
    if (!empty($checks['Extensão pdo_sqlite'])) {
        try {
            $probe = new PDO('sqlite::memory:');
            $checks['SQLite 3.24 ou superior'] = version_compare($probe->query('SELECT sqlite_version()')->fetchColumn(), '3.24.0', '>=');
        } catch (Throwable $e) { $checks['SQLite disponível'] = false; }
    }
    return $checks;
}
function panel_require_environment(): void {
    $missing = array_keys(array_filter(panel_requirements(), function ($ok) { return !$ok; }));
    if (!$missing) return;
    http_response_code(503);
    $message = 'Requisitos ausentes: '.implode(', ', $missing).'. Habilite-os na versão PHP deste site.';
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success'=>false,'error'=>$message], JSON_UNESCAPED_UNICODE);
    } else { header('Content-Type: text/plain; charset=utf-8'); echo $message; }
    exit;
}

/**
 * Prepare a directory used by the panel and fail with a useful message when
 * the PHP worker cannot write there. This avoids permission warnings being
 * hidden by display_errors=0 on shared hosting and aaPanel.
 */
class PanelStorageException extends RuntimeException {}
function panel_storage_dir(string $path, string $label, int $mode = 0755): string {
    if (!is_dir($path) && !@mkdir($path, $mode, true) && !is_dir($path)) {
        throw new PanelStorageException('Não foi possível criar a pasta '.$label.'. Dê permissão de escrita ao usuário do PHP-FPM nessa pasta.');
    }
    if (!is_writable($path)) {
        throw new PanelStorageException('A pasta '.$label.' não permite gravação pelo PHP. Ajuste o proprietário/grupo do PHP-FPM ou a permissão da pasta.');
    }
    return $path;
}

function panel_private_dir(): string {
    return panel_storage_dir(ROOT.'/private', 'private', 0700);
}

function panel_sessions_dir(): string {
    return panel_storage_dir(panel_private_dir().'/sessions', 'private/sessions', 0700);
}

function panel_ini_bytes(string $value): int {
    $value = trim($value);
    $number = (float)$value;
    switch (strtolower(substr($value, -1))) {
        case 'g': $number *= 1024;
        case 'm': $number *= 1024;
        case 'k': $number *= 1024;
    }
    return (int)$number;
}
function panel_check_post_size(): void {
    $limit = panel_ini_bytes((string)ini_get('post_max_size'));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $limit > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
        http_response_code(413);
        header('Content-Type: text/plain; charset=utf-8');
        exit('O envio ultrapassou post_max_size do PHP. Configure upload_max_filesize=5M e post_max_size=6M ou maior. O vídeo continua limitado a 5 MB.');
    }
}
