<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}
$user = $_SESSION['user'];
$token = $_SESSION['token'];
$userId = $_SESSION['user_id'];

require_once __DIR__ . '/api/config.php';

// Refresh user data from database to ensure profile picture is up to date
try {
    $pdo = getDatabaseConnection();
    if (!($pdo instanceof FileBasedDatabase)) {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL AFTER full_name");
            }
        } catch (Exception $e) {}
        $stmt = $pdo->prepare('SELECT id, username, email, full_name, role, department, phone, profile_picture, created_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dbUser) {
            $_SESSION['user'] = array_merge($user, $dbUser);
            $user = $_SESSION['user'];
        }
    }
} catch (Exception $e) {
    error_log('Failed to refresh user data: ' . $e->getMessage());
}

$isAdmin = false;
try {
    $pdo = getDatabaseConnection();
    if (!($pdo instanceof FileBasedDatabase)) {
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dbUser) {
            $isAdmin = ($dbUser['role'] === 'admin');
        }
    } else {
        $isAdmin = isset($user['role']) && $user['role'] === 'admin';
    }
} catch (Exception $e) {
    $isAdmin = isset($user['role']) && $user['role'] === 'admin';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <title>Forms · LILAC</title>
    <?php include __DIR__ . '/includes/app-head.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js" defer></script>
    <style>
        .view-toggle[aria-pressed="true"] { background: rgba(124, 58, 237, 0.1); color: #7c3aed; }
        .dark .view-toggle[aria-pressed="true"] { background: rgba(167, 139, 250, 0.15); color: #c4b5fd; }
        /* One container, two layouts: grid (cards) or list (table) */
        #forms-container.view-grid { padding: 1.25rem; }
        #forms-container .forms-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 1.25rem; align-content: start; }
        #forms-container .forms-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        #forms-container .forms-table { width: 100%; min-width: 560px; border-collapse: collapse; }
        #forms-container.view-grid .forms-table-wrap { display: none; }
        #forms-container.view-list .forms-grid { display: none; }
        #forms-container .forms-table thead th { text-align: left; padding: 0.75rem 1rem; font-weight: 600; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; color: rgb(107 114 128); border-bottom: 1px solid rgba(0,0,0,0.08); }
        .dark #forms-container .forms-table thead th { color: rgb(156 163 175); border-color: rgba(255,255,255,0.1); }
        #forms-container .forms-table thead th:last-child, #forms-container .forms-table td:last-child { text-align: right; }
        #forms-container .forms-table tbody tr { border-bottom: 1px solid rgba(0,0,0,0.06); }
        #forms-container .forms-table tbody tr:last-child { border-bottom: 0; }
        .dark #forms-container .forms-table tbody tr { border-color: rgba(255,255,255,0.06); }
        #forms-container .forms-table tbody tr:hover { background: rgba(0,0,0,0.02); }
        .dark #forms-container .forms-table tbody tr:hover { background: rgba(255,255,255,0.04); }
        #forms-container .forms-table td { padding: 0.75rem 1rem; vertical-align: middle; }
        #forms-container .form-item-name { display: flex; align-items: center; gap: 0.75rem; min-width: 0; }
        #forms-container .forms-table .form-item-icon { width: 36px; height: 36px; border-radius: 0.5rem; background: rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .dark #forms-container .forms-table .form-item-icon { background: rgba(255,255,255,0.08); }
        #forms-container .form-item-muted { font-size: 0.875rem; color: rgb(107 114 128); white-space: nowrap; }
        .dark #forms-container .form-item-muted { color: rgb(156 163 175); }
        #forms-container .form-item-actions { display: flex; gap: 0.25rem; justify-content: flex-end; align-items: center; flex-shrink: 0; }
        #forms-container .form-item { display: flex; flex-direction: column; min-width: 0; border: 1px solid rgba(0,0,0,0.08); border-radius: 0.75rem; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.04); transition: box-shadow .15s, border-color .15s; }
        #forms-container .form-item:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.08); border-color: rgba(124,58,237,0.35); }
        .dark #forms-container .form-item { border-color: rgba(255,255,255,0.08); box-shadow: 0 1px 3px rgba(0,0,0,0.2); }
        .dark #forms-container .form-item:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.3); border-color: rgba(167,139,250,0.35); }
        #forms-container .form-item-footer { padding: 0.75rem 1rem; display: flex; gap: 0.75rem; align-items: center; background: rgba(0,0,0,0.02); }
        .dark #forms-container .form-item-footer { background: rgba(255,255,255,0.03); }
        #forms-container .form-item-info { flex: 1; min-width: 0; display: flex; flex-direction: column; }
        #forms-container .form-item-preview { aspect-ratio: 4/3; background: rgba(0,0,0,0.04); overflow: hidden; display: flex; align-items: center; justify-content: center; }
        .dark #forms-container .form-item-preview { background: rgba(255,255,255,0.04); }
        #forms-container .form-item-preview img.preview-thumb { width: 100%; height: 100%; object-fit: cover; display: block; }
        #forms-container .form-item-preview .preview-icon { font-size: 3rem; color: rgb(156 163 175); }
        .dark #forms-container .form-item-preview .preview-icon { color: rgb(107 114 128); }
        #forms-container .form-pdf-preview { display: flex; align-items: center; justify-content: center; }
        #forms-container .form-item-preview canvas { width: 100%; height: 100%; object-fit: cover; }
        .forms-btn-icon { width: 2.25rem; height: 2.25rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 0.5rem; }
        .forms-focus:focus-visible { outline: 2px solid #8b5cf6; outline-offset: 2px; }
    </style>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Forms';
$pageSubtitle = 'Access and manage office forms';
$pageIcon = 'edit_note';
$pageIconBg = 'linear-gradient(135deg, #f59e0b, #f97316)';
include __DIR__ . '/includes/app-shell-start.php';
?>
<div class="p-6 lg:p-8">
    <!-- Toolbar: count + view toggle (left), primary action (right) -->
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div class="flex items-center gap-3">
            <div class="inline-flex items-center gap-1 p-1 rounded-lg border border-border-light dark:border-border-dark bg-card-light dark:bg-card-dark" role="group" aria-label="Layout">
                <button type="button" class="view-toggle forms-btn-icon forms-focus text-text-muted-light dark:text-text-muted-dark hover:bg-gray-100 dark:hover:bg-white/10 transition-colors" data-view="card" aria-pressed="true" title="Grid view" aria-label="Grid view">
                    <span class="material-symbols-outlined text-xl">grid_view</span>
                </button>
                <button type="button" class="view-toggle forms-btn-icon forms-focus text-text-muted-light dark:text-text-muted-dark hover:bg-gray-100 dark:hover:bg-white/10 transition-colors" data-view="list" aria-pressed="false" title="List view" aria-label="List view">
                    <span class="material-symbols-outlined text-xl">view_list</span>
                </button>
            </div>
            <span id="forms-count" class="text-sm text-text-muted-light dark:text-text-muted-dark" aria-live="polite"></span>
        </div>
        <button type="button" class="forms-focus inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold shadow-sm transition-colors" id="btn-upload">
            <span class="material-symbols-outlined text-lg">upload_file</span>
            <span>Upload Forms</span>
        </button>
    </div>

    <!-- Loading state -->
    <div id="forms-loading" class="bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-sm p-12 text-center">
        <span class="material-symbols-outlined text-4xl text-text-muted-light dark:text-text-muted-dark animate-pulse">hourglass_empty</span>
        <p class="mt-2 text-sm text-text-muted-light dark:text-text-muted-dark">Loading forms…</p>
    </div>

    <!-- Empty state -->
    <div id="forms-empty-state" class="hidden bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-sm p-8 sm:p-12 text-center flex-col items-center justify-center">
        <span class="material-symbols-outlined text-6xl text-text-muted-light dark:text-text-muted-dark mb-3">edit_note</span>
        <h2 class="text-lg font-semibold text-text-light dark:text-text-dark mb-1">No forms yet</h2>
        <p class="text-sm text-text-muted-light dark:text-text-muted-dark max-w-md mx-auto mb-5">Upload PDF, Word, Excel or image forms so everyone can find them here.</p>
        <button type="button" id="btn-upload-empty" class="forms-focus inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold transition-colors">
            <span class="material-symbols-outlined text-lg">upload_file</span> Upload Forms
        </button>
    </div>

    <!-- Single forms container (grid or list layout via CSS) -->
    <div id="forms-container" class="hidden view-grid min-w-0 bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-sm">
        <div class="forms-table-wrap">
            <table class="forms-table">
                <thead>
                    <tr>
                        <th scope="col">Name</th>
                        <th scope="col">Type</th>
                        <th scope="col">Added</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody id="forms-tbody"></tbody>
            </table>
        </div>
        <div id="forms-grid" class="forms-grid"></div>
    </div>
</div>
<?php include __DIR__ . '/includes/app-shell-end.php'; ?>

<!-- Upload Forms Modal -->
<div id="upload-forms-modal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="upload-forms-title">
    <div class="bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-xl max-w-md w-full max-h-[90vh] flex flex-col">
        <div class="p-5 border-b border-border-light dark:border-border-dark flex items-start justify-between gap-3 flex-shrink-0">
            <div>
                <h2 id="upload-forms-title" class="text-lg font-bold text-text-light dark:text-text-dark">Upload Forms</h2>
                <p class="text-sm text-text-muted-light dark:text-text-muted-dark mt-1">PDF, Word, Excel, image or text files (max 10 MB)</p>
            </div>
            <button type="button" class="upload-modal-close forms-btn-icon forms-focus text-text-muted-light dark:text-text-muted-dark hover:bg-gray-100 dark:hover:bg-white/10" aria-label="Close">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form id="upload-forms-form" class="p-5 space-y-4 flex-1 min-h-0 overflow-y-auto">
            <div>
                <label for="form-title" class="block text-sm font-medium text-text-light dark:text-text-dark mb-1">Form title</label>
                <input type="text" id="form-title" name="title" maxlength="255" class="w-full h-10 px-3 rounded-lg border border-border-light dark:border-border-dark bg-background-light dark:bg-background-dark text-text-light dark:text-text-dark text-sm focus:outline-none focus:ring-2 focus:ring-violet-500 focus:border-transparent" placeholder="e.g. Leave Request Form (defaults to the file name)"/>
            </div>
            <div>
                <span class="block text-sm font-medium text-text-light dark:text-text-dark mb-1">File</span>
                <div id="form-drop-zone" role="button" tabindex="0" aria-label="Select a file to upload" class="forms-focus border-2 border-dashed border-border-light dark:border-border-dark rounded-lg p-6 text-center cursor-pointer hover:border-violet-500 transition-colors">
                    <input type="file" id="form-file-input" name="file" class="hidden" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt" required/>
                    <span class="material-symbols-outlined text-4xl text-text-muted-light dark:text-text-muted-dark mb-2 block">cloud_upload</span>
                    <span class="text-text-muted-light dark:text-text-muted-dark text-sm">Click to select or drag and drop</span>
                    <p id="form-file-name" class="text-sm font-medium text-violet-600 dark:text-violet-400 mt-2 break-all hidden"></p>
                </div>
            </div>
        </form>
        <div class="p-5 border-t border-border-light dark:border-border-dark flex justify-end gap-2 flex-shrink-0">
            <button type="button" class="upload-modal-close forms-focus px-4 py-2 rounded-lg border border-border-light dark:border-border-dark text-sm font-medium text-text-light dark:text-text-dark hover:bg-gray-100 dark:hover:bg-white/5 transition-colors">Cancel</button>
            <button type="submit" form="upload-forms-form" id="upload-form-submit" class="forms-focus px-4 py-2 rounded-lg bg-violet-600 hover:bg-violet-700 disabled:opacity-60 text-white text-sm font-semibold transition-colors inline-flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">upload_file</span>
                Upload
            </button>
        </div>
    </div>
</div>

<!-- File Viewer Modal -->
<div id="form-file-viewer-modal" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 backdrop-blur-sm p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="form-file-viewer-title">
    <div class="w-full max-w-4xl bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="p-4 sm:p-5 border-b border-border-light dark:border-border-dark flex-shrink-0 flex items-center justify-between gap-3">
            <div class="min-w-0 flex-1">
                <h3 class="text-lg font-semibold text-text-light dark:text-text-dark truncate" id="form-file-viewer-title">View File</h3>
                <p class="text-sm text-text-muted-light dark:text-text-muted-dark truncate" id="form-file-viewer-subtitle"></p>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <a id="form-file-viewer-download" href="#" target="_blank" rel="noopener" class="forms-focus inline-flex items-center gap-2 px-3 py-2 text-sm font-semibold text-violet-700 dark:text-violet-300 bg-violet-50 dark:bg-violet-500/10 hover:bg-violet-100 dark:hover:bg-violet-500/20 rounded-lg">
                    <span class="material-symbols-outlined text-base">download</span> <span class="hidden sm:inline">Download</span>
                </a>
                <button type="button" id="form-file-viewer-close" class="forms-btn-icon forms-focus hover:bg-gray-100 dark:hover:bg-white/10 text-text-muted-light dark:text-text-muted-dark" aria-label="Close">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
        </div>
        <div class="p-4 sm:p-5 flex-1 min-h-0 overflow-auto">
            <div id="form-file-viewer-content" class="w-full min-h-[300px] sm:min-h-[400px] bg-gray-50 dark:bg-gray-900 rounded-lg"></div>
        </div>
    </div>
</div>

<!-- Move to Trash Modal -->
<div id="trash-form-modal" class="fixed inset-0 bg-black/50 backdrop-blur-sm flex items-center justify-center z-50 p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="trash-form-title">
    <div class="bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-xl max-w-md w-full">
        <div class="p-6">
            <div class="flex items-start gap-4">
                <div class="w-12 h-12 bg-red-100 dark:bg-red-900/20 rounded-full flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined text-red-600 dark:text-red-400 text-xl">delete</span>
                </div>
                <div class="min-w-0">
                    <h3 id="trash-form-title" class="text-lg font-semibold text-text-light dark:text-text-dark">Move to Trash</h3>
                    <p class="text-sm text-text-muted-light dark:text-text-muted-dark mt-1">Move <strong id="trash-form-name" class="text-text-light dark:text-text-dark break-words"></strong> to trash? You can restore it later from the Trash page.</p>
                </div>
            </div>
        </div>
        <div class="p-6 pt-0 flex justify-end gap-3">
            <button type="button" id="trash-modal-cancel" class="forms-focus px-4 py-2 text-sm font-medium text-text-light dark:text-text-dark border border-border-light dark:border-border-dark rounded-lg hover:bg-gray-100 dark:hover:bg-white/5 transition-colors">Cancel</button>
            <button type="button" id="trash-modal-confirm" class="forms-focus px-4 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 disabled:opacity-60 rounded-lg transition-colors inline-flex items-center gap-2">
                <span class="material-symbols-outlined text-lg">delete</span>
                Move to Trash
            </button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof pdfjsLib !== 'undefined') {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    const FORMS_API = 'api/forms.php';
    const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];
    const esc = (s) => (s === null || s === undefined) ? '' : String(s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    const toast = (msg, type) => (typeof showToast === 'function' ? showToast(msg, type) : console.warn(msg));
    // Only allow same-origin relative paths / http(s) URLs as file links (blocks javascript: etc.)
    const safeUrl = (u) => {
        if (!u) return '';
        try {
            const url = new URL(String(u), window.location.href);
            return (url.protocol === 'http:' || url.protocol === 'https:') ? url.href : '';
        } catch (e) { return ''; }
    };
    const extOf = (name) => ((name || '').split('.').pop() || '').toLowerCase();

    let allForms = [];
    const formsContainer = document.getElementById('forms-container');

    async function loadForms() {
        try {
            const res = await fetch(FORMS_API);
            const data = await res.json();
            allForms = data.success ? (data.data || []) : [];
            if (!data.success) toast(data.error || 'Could not load forms', 'error');
        } catch (e) {
            allForms = [];
            toast('Could not load forms. Check your connection and try again.', 'error');
        }
        renderForms();
    }

    function getFileTypeLabel(fileName) {
        if (!fileName) return '—';
        const ext = extOf(fileName);
        const types = { pdf: 'PDF', doc: 'Word', docx: 'Word', xls: 'Excel', xlsx: 'Excel', jpg: 'Image', jpeg: 'Image', png: 'Image', webp: 'Image', txt: 'Text' };
        return types[ext] || ext.toUpperCase();
    }

    function fileIcon(fileName) {
        const ext = extOf(fileName);
        if (ext === 'pdf') return 'picture_as_pdf';
        if (IMAGE_EXTS.includes(ext)) return 'image';
        if (ext === 'xls' || ext === 'xlsx') return 'table_chart';
        return 'description';
    }

    function renderForms() {
        const emptyState = document.getElementById('forms-empty-state');
        const tbody = document.getElementById('forms-tbody');
        const grid = document.getElementById('forms-grid');
        const count = document.getElementById('forms-count');
        document.getElementById('forms-loading')?.classList.add('hidden');

        count.textContent = allForms.length ? `${allForms.length} form${allForms.length === 1 ? '' : 's'}` : '';
        if (allForms.length === 0) {
            emptyState.classList.remove('hidden');
            emptyState.classList.add('flex');
            formsContainer.classList.add('hidden');
            tbody.innerHTML = '';
            grid.innerHTML = '';
            return;
        }
        emptyState.classList.add('hidden');
        emptyState.classList.remove('flex');
        formsContainer.classList.remove('hidden');

        const dataAttrs = (f) => `data-id="${esc(f.id)}"`;
        const removeBtn = (f) => `
            <button type="button" class="form-remove-btn forms-btn-icon forms-focus text-text-muted-light dark:text-text-muted-dark hover:bg-red-50 dark:hover:bg-red-900/20 hover:text-red-600 dark:hover:text-red-400 transition-colors" ${dataAttrs(f)} title="Move to Trash" aria-label="Move ${esc(f.title)} to trash">
                <span class="material-symbols-outlined text-lg">delete</span>
            </button>`;

        tbody.innerHTML = allForms.map(f => {
            const date = f.created_at ? new Date(f.created_at).toLocaleDateString() : '—';
            return `
                <tr>
                    <td>
                        <div class="form-item-name">
                            <div class="form-item-icon"><span class="material-symbols-outlined text-lg text-text-muted-light dark:text-text-muted-dark">${fileIcon(f.file_name)}</span></div>
                            <button type="button" class="form-view-file forms-focus truncate font-medium text-text-light dark:text-text-dark hover:text-violet-600 dark:hover:text-violet-400 hover:underline text-left min-w-0" ${dataAttrs(f)}>${esc(f.title)}</button>
                        </div>
                    </td>
                    <td class="form-item-muted">${esc(getFileTypeLabel(f.file_name))}</td>
                    <td class="form-item-muted">${esc(date)}</td>
                    <td><div class="form-item-actions">${removeBtn(f)}</div></td>
                </tr>`;
        }).join('');

        grid.innerHTML = allForms.map(f => {
            const ext = extOf(f.file_name);
            const url = safeUrl(f.file_path);
            let previewHtml;
            if (IMAGE_EXTS.includes(ext) && url) {
                previewHtml = `<img class="preview-thumb" src="${esc(url)}" alt="" loading="lazy">`;
            } else if (ext === 'pdf' && url) {
                previewHtml = `<div class="form-pdf-preview w-full h-full" data-pdf-url="${esc(url)}"><span class="material-symbols-outlined preview-icon">picture_as_pdf</span></div>`;
            } else {
                previewHtml = `<span class="material-symbols-outlined preview-icon">${fileIcon(f.file_name)}</span>`;
            }
            const date = f.created_at ? new Date(f.created_at).toLocaleDateString() : '';
            return `
                <div class="form-item bg-card-light dark:bg-card-dark">
                    <button type="button" class="form-item-preview form-view-file forms-focus relative w-full p-0" ${dataAttrs(f)} aria-label="View ${esc(f.title)}">${previewHtml}</button>
                    <div class="form-item-footer">
                        <div class="form-item-info">
                            <button type="button" class="form-view-file forms-focus text-sm text-text-light dark:text-text-dark truncate font-medium hover:text-violet-600 dark:hover:text-violet-400 hover:underline text-left" ${dataAttrs(f)} title="${esc(f.title)}">${esc(f.title)}</button>
                            <span class="text-xs text-text-muted-light dark:text-text-muted-dark truncate">${esc(getFileTypeLabel(f.file_name))}${date ? ' · ' + esc(date) : ''}</span>
                        </div>
                        <div class="form-item-actions">${removeBtn(f)}</div>
                    </div>
                </div>`;
        }).join('');

        // Broken image thumbnails fall back to an icon (no inline onerror handlers)
        grid.querySelectorAll('img.preview-thumb').forEach(img => {
            img.addEventListener('error', () => {
                img.replaceWith(Object.assign(document.createElement('span'), { className: 'material-symbols-outlined preview-icon', textContent: 'image' }));
            }, { once: true });
        });
        renderPDFThumbnails();
    }

    async function renderPDFThumbnails() {
        if (typeof pdfjsLib === 'undefined') return;
        for (const el of document.querySelectorAll('.form-pdf-preview[data-pdf-url]')) {
            const url = el.dataset.pdfUrl;
            el.removeAttribute('data-pdf-url');
            try {
                const pdf = await pdfjsLib.getDocument(url).promise;
                const page = await pdf.getPage(1);
                const viewport = page.getViewport({ scale: 0.3 });
                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                el.replaceChildren(canvas);
            } catch (err) { /* keep the PDF icon */ }
        }
    }

    const findForm = (id) => allForms.find(f => String(f.id) === String(id));

    /* ---------- Modals ---------- */
    const uploadModal = document.getElementById('upload-forms-modal');
    const trashModal = document.getElementById('trash-form-modal');
    const viewerModal = document.getElementById('form-file-viewer-modal');
    let lastFocus = null;
    const openModal = (m, focusEl) => { lastFocus = document.activeElement; m.classList.remove('hidden'); (focusEl || m.querySelector('button, input'))?.focus(); };
    const closeModal = (m) => { m.classList.add('hidden'); lastFocus?.focus?.(); };

    function openUploadModal() {
        document.getElementById('upload-forms-form').reset();
        document.getElementById('form-file-name').classList.add('hidden');
        openModal(uploadModal, document.getElementById('form-title'));
    }
    document.getElementById('btn-upload')?.addEventListener('click', openUploadModal);
    document.getElementById('btn-upload-empty')?.addEventListener('click', openUploadModal);
    uploadModal.querySelectorAll('.upload-modal-close').forEach(b => b.addEventListener('click', () => closeModal(uploadModal)));

    let pendingTrashFormId = null;
    function showTrashModal(id) {
        const f = findForm(id);
        pendingTrashFormId = id;
        document.getElementById('trash-form-name').textContent = f ? f.title : 'this form';
        openModal(trashModal, document.getElementById('trash-modal-cancel'));
    }
    function hideTrashModal() {
        pendingTrashFormId = null;
        closeModal(trashModal);
    }
    document.getElementById('trash-modal-cancel').addEventListener('click', hideTrashModal);
    document.getElementById('trash-modal-confirm').addEventListener('click', async () => {
        if (!pendingTrashFormId) return;
        const id = pendingTrashFormId;
        const btn = document.getElementById('trash-modal-confirm');
        const original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="animate-spin rounded-full h-4 w-4 border-2 border-white border-t-transparent inline-block"></span> Moving…';
        try {
            const res = await fetch(FORMS_API + '?id=' + encodeURIComponent(id), { method: 'DELETE' });
            const data = await res.json();
            if (data.success) {
                hideTrashModal();
                allForms = allForms.filter(f => String(f.id) !== String(id));
                renderForms();
                toast('Form moved to trash', 'success');
            } else {
                toast(data.error || 'Failed to move to trash', 'error');
            }
        } catch (err) {
            toast('Failed to move to trash: ' + (err.message || 'Network error'), 'error');
        }
        btn.disabled = false;
        btn.innerHTML = original;
    });

    const emptyPreview = (msg) => `<div class="flex flex-col items-center justify-center min-h-[300px] sm:min-h-[400px] p-8 text-center"><span class="material-symbols-outlined text-4xl text-gray-400 mb-3">description</span><p class="text-sm text-gray-500 dark:text-gray-400">${esc(msg)}</p></div>`;

    function openFormFileViewer(form) {
        const contentEl = document.getElementById('form-file-viewer-content');
        const downloadLink = document.getElementById('form-file-viewer-download');
        const fileName = form.file_name || '';
        const url = safeUrl(form.file_path);
        const ext = extOf(fileName);
        document.getElementById('form-file-viewer-title').textContent = form.title || fileName || 'File';
        document.getElementById('form-file-viewer-subtitle').textContent = fileName;
        downloadLink.href = url || '#';
        downloadLink.download = fileName || 'file';
        downloadLink.classList.toggle('hidden', !url);
        downloadLink.classList.toggle('inline-flex', !!url);
        contentEl.innerHTML = '<div class="flex items-center justify-center min-h-[300px] sm:min-h-[400px]"><span class="material-symbols-outlined text-6xl text-gray-400 animate-pulse">hourglass_empty</span></div>';
        openModal(viewerModal, document.getElementById('form-file-viewer-close'));

        if (!url) {
            contentEl.innerHTML = emptyPreview('This file is not available.');
        } else if (IMAGE_EXTS.includes(ext)) {
            contentEl.innerHTML = `<div class="flex items-center justify-center p-4 min-h-[300px] sm:min-h-[400px]"><img src="${esc(url)}" alt="${esc(form.title)}" class="max-w-full max-h-[70vh] object-contain rounded-lg shadow-lg"></div>`;
            contentEl.querySelector('img').addEventListener('error', () => { contentEl.innerHTML = emptyPreview('Failed to load image.'); }, { once: true });
        } else if (ext === 'pdf') {
            contentEl.innerHTML = `<iframe src="${esc(url)}" title="${esc(form.title)}" class="w-full h-[70vh] rounded-lg border-0"></iframe>`;
        } else if (ext === 'txt') {
            fetch(url).then(r => r.text()).then(text => {
                contentEl.innerHTML = `<pre class="p-4 text-sm text-gray-800 dark:text-gray-200 whitespace-pre-wrap font-sans">${esc(text)}</pre>`;
            }).catch(() => { contentEl.innerHTML = emptyPreview('Preview not available. Use Download to open the file.'); });
        } else {
            contentEl.innerHTML = emptyPreview('Preview not available for this file type. Use Download to open the file.');
        }
    }
    function closeFormFileViewer() {
        closeModal(viewerModal);
        document.getElementById('form-file-viewer-content').innerHTML = '';
    }
    document.getElementById('form-file-viewer-close').addEventListener('click', closeFormFileViewer);

    formsContainer.addEventListener('click', (e) => {
        const removeBtn = e.target.closest('.form-remove-btn');
        if (removeBtn) { showTrashModal(removeBtn.dataset.id); return; }
        const viewBtn = e.target.closest('.form-view-file');
        if (viewBtn) {
            const f = findForm(viewBtn.dataset.id);
            if (f) openFormFileViewer(f);
        }
    });

    // Backdrop click + Escape close the top-most open modal
    uploadModal.addEventListener('click', (e) => { if (e.target === uploadModal) closeModal(uploadModal); });
    trashModal.addEventListener('click', (e) => { if (e.target === trashModal) hideTrashModal(); });
    viewerModal.addEventListener('click', (e) => { if (e.target === viewerModal) closeFormFileViewer(); });
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (!viewerModal.classList.contains('hidden')) closeFormFileViewer();
        else if (!trashModal.classList.contains('hidden')) hideTrashModal();
        else if (!uploadModal.classList.contains('hidden')) closeModal(uploadModal);
    });

    /* ---------- Upload ---------- */
    const dropZone = document.getElementById('form-drop-zone');
    const fileInput = document.getElementById('form-file-input');
    const fileNameEl = document.getElementById('form-file-name');
    const titleInput = document.getElementById('form-title');
    function onFileChosen(f) {
        if (!f) { fileNameEl.classList.add('hidden'); return; }
        fileNameEl.textContent = f.name;
        fileNameEl.classList.remove('hidden');
        if (!titleInput.value.trim()) titleInput.value = f.name.replace(/\.[^/.]+$/, '');
    }
    dropZone.addEventListener('click', () => fileInput.click());
    dropZone.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); } });
    fileInput.addEventListener('change', () => onFileChosen(fileInput.files[0]));
    const dragOn = ['border-violet-500', 'bg-violet-50', 'dark:bg-violet-500/10'];
    dropZone.addEventListener('dragover', (e) => { e.preventDefault(); dropZone.classList.add(...dragOn); });
    dropZone.addEventListener('dragleave', () => dropZone.classList.remove(...dragOn));
    dropZone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropZone.classList.remove(...dragOn);
        const f = e.dataTransfer?.files[0];
        if (f) {
            const dt = new DataTransfer();
            dt.items.add(f);
            fileInput.files = dt.files;
            onFileChosen(f);
        }
    });

    document.getElementById('upload-forms-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!fileInput.files.length) { toast('Choose a file to upload', 'error'); return; }
        if (fileInput.files[0].size > 10 * 1024 * 1024) { toast('File is larger than 10 MB', 'error'); return; }
        const fd = new FormData(e.target);
        const btn = document.getElementById('upload-form-submit');
        const origText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="animate-spin rounded-full h-4 w-4 border-2 border-white border-t-transparent inline-block"></span> Uploading…';
        try {
            const res = await fetch(FORMS_API, { method: 'POST', body: fd });
            const data = await res.json();
            if (data.success) {
                closeModal(uploadModal);
                toast('Form uploaded', 'success');
                await loadForms();
            } else {
                toast(data.error || 'Upload failed', 'error');
            }
        } catch (err) {
            toast('Upload failed: ' + (err.message || 'Network error'), 'error');
        }
        btn.disabled = false;
        btn.innerHTML = origText;
    });

    /* ---------- View toggle (grid / list) ---------- */
    const viewToggles = document.querySelectorAll('.view-toggle[data-view]');
    function setView(view) {
        viewToggles.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.view === view)));
        formsContainer.classList.toggle('view-grid', view === 'card');
        formsContainer.classList.toggle('view-list', view === 'list');
        try { localStorage.setItem('formsView', view); } catch (e) {}
    }
    viewToggles.forEach(btn => btn.addEventListener('click', () => setView(btn.dataset.view)));
    let savedView = null;
    try { savedView = localStorage.getItem('formsView'); } catch (e) {}
    setView(savedView === 'list' ? 'list' : 'card');

    loadForms();
});
</script>
</body>
</html>
