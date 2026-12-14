<?php
/**
 * Works out how the signed-in user is shown in the shared sidebar and header.
 * Sets $currentUserName, $currentUserFirstName, $currentUserEmail, $currentUserAvatar.
 * Prefers $profileData (profile.php's fresh DB row), then $user, then the session.
 */

if (!isset($currentUserName)) {
    $displayUser = [];
    if (!empty($profileData) && is_array($profileData)) {
        $displayUser = $profileData;
    } elseif (!empty($user) && is_array($user)) {
        $displayUser = $user;
    } elseif (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
        $displayUser = $_SESSION['user'];
    }

    $currentUserName = trim((string)($displayUser['full_name'] ?? ''));
    if ($currentUserName === '') {
        $currentUserName = trim((string)($displayUser['username'] ?? ($_SESSION['username'] ?? '')));
    }
    if ($currentUserName === '') {
        $currentUserName = 'User';
    }
    $currentUserFirstName = explode(' ', $currentUserName)[0];
    $currentUserEmail = (string)($displayUser['email'] ?? '');
    $currentUserRole = (string)($displayUser['role'] ?? ($_SESSION['user']['role'] ?? 'user'));

    // Only trust local upload paths or http(s) URLs for the avatar; otherwise draw initials.
    $pic = trim((string)($displayUser['profile_picture'] ?? ''));
    if ($pic !== '' && (preg_match('#^https?://#i', $pic) || preg_match('#^[A-Za-z0-9_./-]+$#', $pic)) && strpos($pic, '..') === false) {
        $currentUserAvatar = $pic;
    } else {
        $initials = '';
        foreach (array_slice(preg_split('/\s+/', $currentUserName), 0, 2) as $part) {
            $initials .= function_exists('mb_substr') ? mb_strtoupper(mb_substr($part, 0, 1)) : strtoupper(substr($part, 0, 1));
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#7c3aed"/>'
             . '<text x="50%" y="50%" dy=".35em" text-anchor="middle" font-family="Inter,Arial,sans-serif" font-size="26" font-weight="600" fill="#fff">'
             . htmlspecialchars($initials, ENT_QUOTES | ENT_XML1) . '</text></svg>';
        $currentUserAvatar = 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}
