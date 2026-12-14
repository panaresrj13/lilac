<?php
/**
 * Shared <head> assets for every signed-in page. Include it inside <head>:
 *     <?php include __DIR__ . '/includes/app-head.php'; ?>
 * Then wrap the page body with includes/app-shell-start.php / app-shell-end.php
 * and give <body> the class "lilac-app".
 *
 * Asset URLs carry the file's mtime so browsers cache them until they change.
 */
$lilacBase = $lilacBase ?? ''; // '../' for pages in a subfolder (awards/*.php)
if (!function_exists('lilac_asset')) {
    function lilac_asset(string $path): string
    {
        global $lilacBase;
        $file = dirname(__DIR__) . '/' . $path;
        return ($lilacBase ?? '') . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
    }
}
?>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<meta name="color-scheme" content="light dark"/>
<link rel="icon" href="<?= htmlspecialchars($lilacBase) ?>assets/images/cpu-logo.png"/>
<script>
    /* Before first paint: theme + sidebar state, so nothing flashes. */
    (function () {
        var d = document.documentElement, s = null, c = null;
        d.setAttribute('data-lilac-base', <?= json_encode($lilacBase) ?>);
        try { s = localStorage.getItem('theme'); c = localStorage.getItem('sidebarCollapsed'); } catch (e) {}
        var dark = s === 'dark' || (!s && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
        d.classList.toggle('dark', dark);
        d.classList.toggle('light', !dark);
        if (c !== 'false') d.classList.add('lilac-collapsed');
        d.classList.add('lilac-no-transitions');
    })();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"/>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=block"/>
<link rel="stylesheet" href="<?= lilac_asset('assets/css/tailwind.css') ?>"/>
<link rel="stylesheet" href="<?= lilac_asset('css/app-shell.css') ?>"/>
<script src="<?= lilac_asset('js/notifications.js') ?>"></script>
<script src="<?= lilac_asset('js/notification-sound.js') ?>" defer></script>
<script src="<?= lilac_asset('js/notification-bar.js') ?>" defer></script>
<script src="<?= lilac_asset('js/app-shell.js') ?>" defer></script>
