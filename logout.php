<?php
/**
 * Logout Handler
 * Destroys user session and redirects to login page
 */

session_start();

// Revoke the server-side session token (sessions table) so it cannot be reused
if (!empty($_SESSION['token'])) {
    try {
        require_once __DIR__ . '/api/config.php';
        $pdo = getDatabaseConnection();
        if ($pdo instanceof PDO) {
            $pdo->prepare('UPDATE sessions SET is_active = 0 WHERE session_token = ?')->execute([$_SESSION['token']]);
        }
    } catch (Throwable $e) {
        // logging out must never fail
    }
}

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie (same path/domain it was set with)
if (isset($_COOKIE[session_name()])) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'] ?: '/', $p['domain'] ?? '', (bool) ($p['secure'] ?? false), true);
}

// Destroy the session
session_destroy();

// Redirect to login page
header('Location: index.php');
exit();
