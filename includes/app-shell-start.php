<?php
/**
 * Opens the app shell right after <body class="lilac-app">:
 * sidebar + scrolling main column + shared page header.
 * Close it with includes/app-shell-end.php after the page content.
 * See includes/page-header.php for the $page* variables.
 */
?>
<div id="app-container">
<?php include __DIR__ . '/sidebar.php'; ?>
<main id="main-content">
<?php include __DIR__ . '/page-header.php'; ?>
