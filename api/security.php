<?php
/**
 * Shared security helpers for LILAC API endpoints.
 *
 * - lilac_session_start():   start the session with hardened cookie flags
 * - lilac_require_login():   401 JSON unless a user is logged in; returns user id
 * - lilac_is_admin():        role check that re-reads the role from the DB (session role can be stale)
 * - lilac_require_admin():   403 JSON unless the current user is an admin
 * - lilac_enforce_same_origin(): basic CSRF defence for state-changing requests
 * - lilac_safe_path():       resolve a user-supplied relative path and make sure it stays inside a base dir
 *
 * Safe to include multiple times.
 */

if (!function_exists('lilac_session_start')) {

    function lilac_session_start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (!headers_sent()) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $https,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
        }
        @session_start();
    }

    function lilac_json_fail(int $code, string $message): void
    {
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json');
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        echo json_encode(['success' => false, 'error' => $message, 'message' => $message]);
        exit();
    }

    function lilac_require_login(): int
    {
        lilac_session_start();
        if (empty($_SESSION['user_id'])) {
            lilac_json_fail(401, 'Unauthorized');
        }
        // Deleted / deactivated accounts lose access immediately, even with a live session
        if (in_array(lilac_current_role(), ['none', 'inactive'], true)) {
            lilac_json_fail(401, 'Unauthorized');
        }
        return (int) $_SESSION['user_id'];
    }

    /**
     * Current user's role. Prefers the DB value so demoted/suspended users lose rights immediately.
     */
    function lilac_current_role(): string
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $role = (string) (($_SESSION['user'] ?? [])['role'] ?? 'user');
        if (!empty($_SESSION['user_id']) && function_exists('getDatabaseConnection')) {
            try {
                $pdo = getDatabaseConnection();
                if ($pdo instanceof PDO) {
                    $st = $pdo->prepare('SELECT role, status FROM users WHERE id = ?');
                    $st->execute([(int) $_SESSION['user_id']]);
                    $row = $st->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $role = (string) $row['role'];
                        if (isset($row['status']) && $row['status'] !== 'active') {
                            $role = 'inactive';
                        }
                        if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
                            $_SESSION['user']['role'] = $row['role'];
                        }
                    } else {
                        $role = 'none';
                    }
                }
            } catch (Throwable $e) {
                // fall back to the session value
            }
        }
        $cached = $role;
        return $role;
    }

    function lilac_is_admin(): bool
    {
        return lilac_current_role() === 'admin';
    }

    function lilac_require_admin(): int
    {
        $uid = lilac_require_login();
        if (!lilac_is_admin()) {
            lilac_json_fail(403, 'Admin access required');
        }
        return $uid;
    }

    /**
     * Reject cross-site state-changing requests (CSRF). Backward compatible: same-origin
     * fetch()/form posts always send a matching Origin or Referer, so the frontend does not
     * need to send a token. Requests with neither header (curl, server-to-server) are allowed
     * because they cannot ride on a victim's browser cookies.
     */
    function lilac_enforce_same_origin(): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) || PHP_SAPI === 'cli') {
            return;
        }
        $source = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($source === '') {
            $source = $_SERVER['HTTP_REFERER'] ?? '';
        }
        if ($source === '') {
            return;
        }
        $srcHost = strtolower((string) parse_url($source, PHP_URL_HOST));
        $srcPort = parse_url($source, PHP_URL_PORT);
        if ($srcHost === '') {
            lilac_json_fail(403, 'Cross-origin request blocked');
        }
        $allowed = [];
        foreach ([$_SERVER['HTTP_HOST'] ?? '', $_SERVER['HTTP_X_FORWARDED_HOST'] ?? '', $_SERVER['SERVER_NAME'] ?? ''] as $h) {
            $h = strtolower(trim(explode(',', $h)[0]));
            if ($h !== '') {
                $allowed[] = $h;
            }
        }
        $srcWithPort = $srcHost . ($srcPort ? ':' . $srcPort : '');
        foreach ($allowed as $h) {
            if ($h === $srcWithPort || $h === $srcHost || preg_replace('/:\d+$/', '', $h) === $srcHost && $srcPort === null) {
                return;
            }
        }
        lilac_json_fail(403, 'Cross-origin request blocked');
    }

    /**
     * Return the lower-cased extension of an uploaded file name if it is on the allow-list, else throw.
     * Uploads are stored under the web root, so the extension (not the sniffed MIME type) decides whether
     * Apache would execute the file; an image with PHP appended passes MIME checks but must not keep ".php".
     */
    function lilac_upload_extension(string $originalName, ?array $allowed = null): string
    {
        $allowed = $allowed ?? [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt',
            'jpg', 'jpeg', 'png', 'gif', 'webp',
            'mp3', 'wav', 'ogg', 'webm', 'm4a', 'aac', 'flac', 'mp4',
        ];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, $allowed, true)) {
            throw new Exception('File extension not allowed');
        }
        return $ext;
    }

    /**
     * Resolve $relative (e.g. "uploads/awards/x.pdf") against $root and return the real path only if it
     * exists and lies inside one of $allowedDirs (absolute paths). Returns null otherwise.
     */
    function lilac_safe_path(string $relative, array $allowedDirs, ?string $root = null): ?string
    {
        if ($relative === '' || strpos($relative, "\0") !== false) {
            return null;
        }
        $root = $root ?? dirname(__DIR__);
        $candidate = preg_match('#^([A-Za-z]:)?[\\\\/]#', $relative) ? $relative : $root . '/' . ltrim($relative, '/\\');
        $real = realpath($candidate);
        if ($real === false) {
            return null;
        }
        foreach ($allowedDirs as $dir) {
            $realDir = realpath($dir);
            if ($realDir !== false && strpos($real, rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0) {
                return $real;
            }
        }
        return null;
    }
}
