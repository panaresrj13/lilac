<?php
/**
 * Shared page header — rendered by includes/app-shell-start.php.
 *
 * Page variables (set before including the shell):
 *   $pageTitle          string  required
 *   $pageSubtitle       string  optional
 *   $pageIcon           string  Material Symbols name, default 'dashboard'
 *   $pageIconBg         string  CSS background for the icon tile
 *   $pageBackLink       array   optional ['href' => ..., 'label' => ...]
 *   $pageHeaderActions  string  optional raw HTML placed before the bell (page-specific buttons)
 *
 * The bell, theme toggle and user menu are wired by js/app-shell.js.
 * Element ids (#notificationBtn, #theme-toggle, ...) are kept stable on purpose.
 */

require_once __DIR__ . '/user-display.php';
$lilacBase = $lilacBase ?? '';

$pageTitle    = $pageTitle ?? 'LILAC';
$pageSubtitle = $pageSubtitle ?? '';
$pageIcon     = $pageIcon ?? 'dashboard';
$pageIconBg   = $pageIconBg ?? 'linear-gradient(135deg, #8b5cf6, #4f46e5)';
?>
<header class="lilac-page-header" id="page-header">
    <div class="lilac-page-title">
        <button class="lilac-icon-btn lilac-mobile-nav-btn" type="button" data-lilac-open-nav aria-label="Open navigation" aria-controls="app-sidebar">
            <span class="material-symbols-outlined" aria-hidden="true">menu</span>
        </button>
        <div class="lilac-page-icon" style="background: <?= htmlspecialchars($pageIconBg) ?>;" aria-hidden="true">
            <span class="material-symbols-outlined"><?= htmlspecialchars($pageIcon) ?></span>
        </div>
        <div style="min-width:0">
            <?php if (!empty($pageBackLink['href'])): ?>
            <a class="lilac-back-link" href="<?= htmlspecialchars($pageBackLink['href']) ?>">
                <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span><?= htmlspecialchars($pageBackLink['label'] ?? 'Back') ?>
            </a>
            <?php endif; ?>
            <h1><?= htmlspecialchars($pageTitle) ?></h1>
            <?php if ($pageSubtitle !== ''): ?><p><?= htmlspecialchars($pageSubtitle) ?></p><?php endif; ?>
        </div>
    </div>

    <div class="lilac-header-actions">
        <?php if (!empty($pageHeaderActions)): ?>
        <div class="lilac-header-extra"><?= $pageHeaderActions ?></div>
        <?php endif; ?>

        <div class="lilac-popover-wrap">
            <button class="lilac-icon-btn" id="notificationBtn" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="notificationDropdown" aria-label="Notifications" title="Notifications">
                <span class="material-symbols-outlined" aria-hidden="true">notifications</span>
                <span class="lilac-notif-badge" id="notificationBadge" hidden>0</span>
            </button>
            <div class="lilac-popover lilac-notif-panel" id="notificationDropdown" role="dialog" aria-label="Notifications">
                <div class="lilac-notif-head">
                    <h3>Notifications</h3>
                    <button class="lilac-link-btn" id="markAllReadBtn" type="button">Mark all read</button>
                </div>
                <div class="lilac-notif-list" id="notificationList" aria-live="polite"></div>
                <div class="lilac-empty" id="noNotifications">
                    <span class="material-symbols-outlined" aria-hidden="true">notifications_off</span>
                    You're all caught up
                </div>
                <div class="lilac-notif-foot">
                    <button class="lilac-link-btn" id="viewAllNotifications" type="button">View all notifications</button>
                </div>
            </div>
        </div>

        <button class="lilac-icon-btn" id="theme-toggle" type="button" aria-label="Toggle dark mode" title="Toggle dark mode">
            <span class="material-symbols-outlined lilac-theme-icon-light" aria-hidden="true">dark_mode</span>
            <span class="material-symbols-outlined lilac-theme-icon-dark" aria-hidden="true">light_mode</span>
        </button>

        <div class="lilac-popover-wrap">
            <button class="lilac-user-trigger" id="userMenuBtn" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="userMenu" title="<?= htmlspecialchars($currentUserName) ?>">
                <img class="lilac-user-avatar" alt="" src="<?= htmlspecialchars($currentUserAvatar) ?>"/>
                <span class="lilac-user-text">
                    <span class="lilac-user-name"><?= htmlspecialchars($currentUserFirstName) ?></span>
                    <span class="lilac-user-email"><?= htmlspecialchars($currentUserEmail !== '' ? $currentUserEmail : ucfirst($currentUserRole)) ?></span>
                </span>
                <span class="material-symbols-outlined lilac-user-chevron" aria-hidden="true">expand_more</span>
            </button>
            <div class="lilac-popover lilac-user-panel" id="userMenu" role="menu">
                <div class="lilac-user-panel-head">
                    <strong><?= htmlspecialchars($currentUserName) ?></strong>
                    <span><?= htmlspecialchars($currentUserEmail) ?></span>
                </div>
                <a class="lilac-menu-item" role="menuitem" href="<?= $lilacBase ?>profile.php"><span class="material-symbols-outlined" aria-hidden="true">person</span>My profile</a>
                <?php if ($currentUserRole === 'admin'): ?>
                <a class="lilac-menu-item" role="menuitem" href="<?= $lilacBase ?>admin-logo-upload.php"><span class="material-symbols-outlined" aria-hidden="true">image</span>Site logo</a>
                <?php endif; ?>
                <div class="lilac-menu-sep"></div>
                <a class="lilac-menu-item lilac-menu-item--danger" role="menuitem" href="<?= $lilacBase ?>logout.php"><span class="material-symbols-outlined" aria-hidden="true">logout</span>Log out</a>
            </div>
        </div>
    </div>
</header>
