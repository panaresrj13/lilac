<?php
/**
 * Shared sidebar — the single source for the left navigation on every app page.
 * Rendered by includes/app-shell-start.php; styles in css/app-shell.css,
 * behaviour (collapse, mobile drawer, rail tooltips) in js/app-shell.js.
 *
 * The active link comes from the current script name; a page may set
 * $activePage to one of the item keys before the shell is included.
 */

require_once __DIR__ . '/user-display.php';
$lilacBase = $lilacBase ?? '';

$sidebarSections = [
    'Overview' => [
        'dashboard'         => ['href' => 'dashboard.php',         'icon' => 'space_dashboard', 'label' => 'Dashboard'],
    ],
    'Awards' => [
        'awards-hub'        => ['href' => 'awards-hub.php',        'icon' => 'military_tech',   'label' => 'ICONS 2025'],
        'awards'            => ['href' => 'user-awards.php',       'icon' => 'emoji_events',    'label' => 'Awards Progress'],
    ],
    'Internationalization' => [
        'mobility-programs' => ['href' => 'mobility-programs.php', 'icon' => 'travel_explore',  'label' => 'Mobility Programs'],
        'mou-moa'           => ['href' => 'mou-moa.php',           'icon' => 'handshake',       'label' => 'MOUs & MOAs'],
        'events-activities' => ['href' => 'events-activities.php', 'icon' => 'event',           'label' => 'Events & Activities'],
        'scheduler'         => ['href' => 'scheduler.php',         'icon' => 'calendar_month',  'label' => 'Scheduler'],
    ],
    'Records' => [
        'documents'         => ['href' => 'documents.php',         'icon' => 'folder_open',     'label' => 'Documents'],
        'forms'             => ['href' => 'forms.php',             'icon' => 'edit_note',       'label' => 'Forms'],
        'trash'             => ['href' => 'trash.php',             'icon' => 'delete',          'label' => 'Trash'],
    ],
];

if (!isset($activePage)) {
    $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
    $activePage = in_array($currentScript, ['awards', 'user-awards', 'user-award-detail', 'award-applicants'], true)
        ? 'awards'
        : $currentScript;
}
?>
<aside class="sidebar" id="app-sidebar" aria-label="Main navigation">
    <a class="sidebar-brand" href="<?= $lilacBase ?>dashboard.php" title="LILAC home">
        <img alt="" src="<?= $lilacBase ?>api/get-logo.php?v=1" width="44" height="44" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"/>
        <span class="sidebar-brand-fallback" aria-hidden="true">CPU</span>
        <span class="sidebar-logo-text">LILAC</span>
    </a>
    <nav class="sidebar-nav">
        <?php foreach ($sidebarSections as $sectionLabel => $items): ?>
        <div class="sidebar-section-label"><?= htmlspecialchars($sectionLabel) ?></div>
        <?php foreach ($items as $key => $item): $isActive = ($key === $activePage); ?>
        <a class="sidebar-nav-link<?= $isActive ? ' is-active' : '' ?>" href="<?= $lilacBase . $item['href'] ?>" data-label="<?= htmlspecialchars($item['label']) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
            <span class="material-symbols-outlined<?= $isActive ? ' filled' : '' ?>" aria-hidden="true"><?= $item['icon'] ?></span>
            <span class="sidebar-text"><?= htmlspecialchars($item['label']) ?></span>
        </a>
        <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <div class="profile-container">
            <a class="sidebar-profile" href="<?= $lilacBase ?>profile.php" title="My profile">
                <img class="sidebar-profile-picture" alt="" src="<?= htmlspecialchars($currentUserAvatar) ?>"/>
                <span class="sidebar-profile-info">
                    <span class="sidebar-profile-name" style="display:block"><?= htmlspecialchars($currentUserName) ?></span>
                    <span class="sidebar-profile-role" style="display:block"><?= htmlspecialchars($currentUserRole) ?></span>
                </span>
            </a>
            <button class="sidebar-icon-btn" id="sidebar-toggle" type="button" aria-controls="app-sidebar" aria-label="Collapse sidebar" title="Collapse sidebar">
                <span class="material-symbols-outlined sidebar-toggle-icon-open" aria-hidden="true">left_panel_close</span>
                <span class="material-symbols-outlined sidebar-toggle-icon-closed" aria-hidden="true">left_panel_open</span>
            </button>
        </div>
    </div>
</aside>
<div class="lilac-scrim" data-lilac-close-nav></div>
