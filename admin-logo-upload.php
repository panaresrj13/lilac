<?php
/**
 * Admin Logo Upload Page
 * Simple interface for admins to upload/update the CPU logo
 */
session_start();

require_once __DIR__ . '/api/config.php';

// Check authentication and admin role (role re-read from the DB, so a demoted user loses access)
if (!isset($_SESSION['user_id']) || !lilac_is_admin()) {
    header('Location: index.php');
    exit;
}

$message = '';
$messageType = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['logo'])) {
    try {
        $pdo = getDatabaseConnection();
        
        if ($pdo instanceof FileBasedDatabase) {
            $message = 'Database not available. Please configure database connection.';
            $messageType = 'error';
        } else {
            // Validate file
            $file = $_FILES['logo'];
            
            if ($file['error'] === UPLOAD_ERR_OK) {
                $allowedTypes = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/svg+xml'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                
                if (in_array($mimeType, $allowedTypes) && $file['size'] <= 5 * 1024 * 1024) {
                    $fileContent = file_get_contents($file['tmp_name']);
                    $fileName = $file['name'];
                    
                    // Check if logo exists
                    $stmt = $pdo->prepare('SELECT id FROM site_settings WHERE setting_key = ?');
                    $stmt->execute(['cpu_logo']);
                    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($existing) {
                        $stmt = $pdo->prepare('UPDATE site_settings SET setting_value = ?, mime_type = ?, file_name = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_key = ?');
                        $stmt->execute([$fileContent, $mimeType, $fileName, 'cpu_logo']);
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value, mime_type, file_name, description) VALUES (?, ?, ?, ?, ?)');
                        $stmt->execute(['cpu_logo', $fileContent, $mimeType, $fileName, 'CPU LILAC Logo']);
                    }
                    
                    logActivity('Logo ' . ($existing ? 'updated' : 'uploaded') . ' by admin', 'INFO');
                    $message = 'Logo uploaded successfully!';
                    $messageType = 'success';
                } else {
                    $message = 'Invalid file type or file too large. Only images (PNG, JPEG, GIF, SVG) up to 5MB are allowed.';
                    $messageType = 'error';
                }
            } else {
                $message = 'File upload error occurred.';
                $messageType = 'error';
            }
        }
    } catch (Exception $e) {
        error_log('Error uploading logo: ' . $e->getMessage());
        $message = 'Failed to upload logo.';
        $messageType = 'error';
    }
}

// Get current logo info
$currentLogo = null;
try {
    $pdo = getDatabaseConnection();
    if (!($pdo instanceof FileBasedDatabase)) {
        $stmt = $pdo->prepare('SELECT file_name, mime_type, updated_at FROM site_settings WHERE setting_key = ?');
        $stmt->execute(['cpu_logo']);
        $currentLogo = $stmt->fetch(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    // Ignore errors
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Site Logo · LILAC</title>
    <?php include __DIR__ . '/includes/app-head.php'; ?>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Site Logo';
$pageSubtitle = 'Upload the logo shown across LILAC';
$pageIcon = 'image';
$pageIconBg = 'linear-gradient(135deg, #8b5cf6, #4f46e5)';
$pageBackLink = ['href' => 'dashboard.php', 'label' => 'Dashboard'];
include __DIR__ . '/includes/app-shell-start.php';
?>
<div class="p-6 lg:p-8">
    <div class="max-w-2xl mx-auto space-y-6">
        <?php if ($message): ?>
        <div role="status" class="flex items-start gap-3 p-4 rounded-xl border <?php echo $messageType === 'success' ? 'bg-green-50 border-green-200 text-green-800 dark:bg-green-900/20 dark:border-green-800 dark:text-green-300' : 'bg-red-50 border-red-200 text-red-800 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300'; ?>">
            <span class="material-symbols-outlined"><?php echo $messageType === 'success' ? 'check_circle' : 'error'; ?></span>
            <span><?php echo htmlspecialchars($message); ?></span>
        </div>
        <?php endif; ?>

        <section class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6">
            <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100 mb-4">Current logo</h2>
            <?php if ($currentLogo): ?>
            <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                <div class="flex items-center justify-center w-32 h-32 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 p-3">
                    <img src="api/get-logo.php?v=<?php echo urlencode((string) strtotime($currentLogo['updated_at'])); ?>" alt="Current logo" class="max-w-full max-h-full object-contain">
                </div>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-900 dark:text-slate-100 break-all"><?php echo htmlspecialchars($currentLogo['file_name']); ?></p>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Updated <?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($currentLogo['updated_at']))); ?></p>
                </div>
            </div>
            <?php else: ?>
            <p class="text-sm text-slate-500 dark:text-slate-400">No logo uploaded yet. The default CPU logo file is used.</p>
            <?php endif; ?>
        </section>

        <form method="POST" enctype="multipart/form-data" class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200 dark:border-slate-700 p-6 space-y-5">
            <div>
                <label for="logo" class="block text-sm font-semibold text-slate-900 dark:text-slate-100 mb-2">Upload a new logo</label>
                <input type="file" id="logo" name="logo" required
                       accept="image/png,image/jpeg,image/gif,image/svg+xml"
                       class="block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-violet-100 file:text-violet-700 hover:file:bg-violet-200 dark:file:bg-violet-900/30 dark:file:text-violet-300">
                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">PNG, JPEG, GIF or SVG, up to 5 MB. A PNG with a transparent background looks best.</p>
            </div>
            <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3">
                <a href="dashboard.php" class="inline-flex justify-center px-4 py-2 rounded-lg border border-slate-300 dark:border-slate-600 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700">Cancel</a>
                <button type="submit" class="inline-flex justify-center items-center gap-2 px-4 py-2 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500">
                    <span class="material-symbols-outlined text-lg">upload</span>Upload logo
                </button>
            </div>
        </form>
    </div>
</div>
<?php include __DIR__ . '/includes/app-shell-end.php'; ?>
</body>
</html>
