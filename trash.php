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
        // Ensure profile_picture column exists
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL AFTER full_name");
            }
        } catch (Exception $e) {
            // Column might already exist, continue
        }
        
        // Get fresh user data from database
        $stmt = $pdo->prepare('SELECT id, username, email, full_name, role, department, phone, profile_picture, created_at FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($dbUser) {
            // Update session with fresh data from database
            $_SESSION['user'] = array_merge($user, $dbUser);
            $user = $_SESSION['user'];
        }
    }
} catch (Exception $e) {
    // If database refresh fails, continue with session data
    error_log('Failed to refresh user data from database: ' . $e->getMessage());
}

// Get user role from database to ensure accuracy
$isAdmin = false;
try {
    $pdo = getDatabaseConnection();
    if (!($pdo instanceof FileBasedDatabase)) {
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $dbUser = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($dbUser) {
            $isAdmin = ($dbUser['role'] === 'admin');
            // Update session if role changed
            if (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] !== $dbUser['role']) {
                $_SESSION['user']['role'] = $dbUser['role'];
            }
        }
    } else {
        // Fallback to session role for file-based system
        $isAdmin = isset($user['role']) && $user['role'] === 'admin';
    }
} catch (Exception $e) {
    // Fallback to session role on error
    $isAdmin = isset($user['role']) && $user['role'] === 'admin';
}

// Load all deleted items from all tables (each source queried separately so one missing table does not empty the whole trash)
$deletedItems = [];
$trashUsesFileBasedDb = false;
try {
    $pdo = getDatabaseConnection();
    if ($pdo instanceof FileBasedDatabase) {
        $trashUsesFileBasedDb = true;
    } else {
        // Ensure deleted_at columns exist
        foreach (['mou_moa', 'other_documents', 'awards', 'events', 'forms', 'institutional_memberships'] as $tbl) {
            try {
                $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL");
            } catch (PDOException $e) {
                // Column might already exist, ignore
            }
        }

        $trashFetch = function (PDO $pdo, string $sql) {
            try {
                return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                error_log('Trash: skipped segment — ' . $e->getMessage());
                return [];
            }
        };

        $merged = [];
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                m.id,
                m.user_id,
                m.institution as title,
                CONCAT('Institution: ', IFNULL(m.institution,''), ' | Contact: ', IFNULL(m.contact_email,'')) as description,
                m.file_name,
                m.file_path,
                'MOUs & MOAs' as source_page,
                m.created_at,
                m.deleted_at,
                u.username as uploaded_by,
                'mou_moa' as source_table
            FROM mou_moa m
            LEFT JOIN users u ON m.user_id = u.id
            WHERE m.deleted_at IS NOT NULL

        "));
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                od.id,
                od.user_id,
                od.title,
                od.description,
                od.file_name,
                od.file_path,
                'Documents' as source_page,
                od.created_at,
                od.deleted_at,
                u.username as uploaded_by,
                'other_documents' as source_table
            FROM other_documents od
            LEFT JOIN users u ON od.user_id = u.id
            WHERE od.deleted_at IS NOT NULL

        "));
        // Awards: simplified (no award_analysis join — it was unused in SELECT and could break if that table differs)
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                a.id,
                a.user_id,
                a.title,
                a.description,
                a.file_name,
                a.file_path,
                'Awards' as source_page,
                a.created_at,
                a.deleted_at,
                u.username as uploaded_by,
                'awards' as source_table
            FROM awards a
            LEFT JOIN users u ON a.user_id = u.id
            WHERE a.deleted_at IS NOT NULL

        "));
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                e.id,
                e.user_id,
                e.title,
                e.description,
                NULL as file_name,
                NULL as file_path,
                'Events & Activities' as source_page,
                e.created_at,
                e.deleted_at,
                u.username as uploaded_by,
                'events' as source_table
            FROM events e
            LEFT JOIN users u ON e.user_id = u.id
            WHERE e.deleted_at IS NOT NULL

        "));
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                f.id,
                f.created_by as user_id,
                f.title,
                '' as description,
                f.file_name,
                f.file_path,
                'Forms' as source_page,
                f.created_at,
                f.deleted_at,
                u.username as uploaded_by,
                'forms' as source_table
            FROM forms f
            LEFT JOIN users u ON f.created_by = u.id
            WHERE f.deleted_at IS NOT NULL

        "));
        $merged = array_merge($merged, $trashFetch($pdo, "
            SELECT
                im.id,
                im.user_id,
                im.org_name as title,
                CONCAT(
                    'Type: ', IFNULL(im.membership_type,''), ' | Status: ', IFNULL(im.membership_status,''), ' | Year: ',
                    IF(
                        im.membership_year_end IS NULL OR im.membership_year_end = 0,
                        IFNULL(im.membership_year,''),
                        CONCAT(IFNULL(im.membership_year,''), ' - ', im.membership_year_end)
                    )
                ) as description,
                NULL as file_name,
                NULL as file_path,
                'Mobility Programs' as source_page,
                im.created_at,
                im.deleted_at,
                u.username as uploaded_by,
                'institutional_memberships' as source_table
            FROM institutional_memberships im
            LEFT JOIN users u ON im.user_id = u.id
            WHERE im.deleted_at IS NOT NULL

        "));

        usort($merged, function ($a, $b) {
            $ta = strtotime($a['deleted_at'] ?? '1970-01-01');
            $tb = strtotime($b['deleted_at'] ?? '1970-01-01');
            return $tb <=> $ta;
        });
        $deletedItems = $merged;
    }
} catch (Exception $e) {
    error_log('Trash load error: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"/>
<title>Trash · LILAC</title>
<?php include __DIR__ . '/includes/app-head.php'; ?>
<style>
        #trash-table-body tr.trash-row:hover {
            background-color: rgba(124, 58, 237, 0.05);
        }
        .dark #trash-table-body tr.trash-row:hover {
            background-color: rgba(139, 92, 246, 0.1);
        }
        .trash-menu {
            max-width: calc(100vw - 2rem);
        }
        @media (max-width: 639px) {
            /* On phones the toolbar wraps to the left edge, so open menus rightwards */
            .trash-menu { left: 0; right: auto; }
        }
        .trash-menu-item {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            text-align: left;
            color: inherit;
        }
        .trash-menu-item:hover,
        .trash-menu-item:focus-visible {
            background: rgba(124, 58, 237, 0.08);
            outline: none;
        }
        .trash-menu-label {
            padding: 0.5rem 1rem;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            opacity: 0.65;
        }
    </style>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'Trash';
$pageSubtitle = 'Review, restore, or permanently delete removed items';
$pageIcon = 'delete';
$pageIconBg = 'linear-gradient(135deg, #f43f5e, #dc2626)';
include __DIR__ . '/includes/app-shell-start.php';

$trashPages = ['MOUs & MOAs', 'Documents', 'Awards', 'Events & Activities', 'Forms', 'Mobility Programs'];
$trashSortOptions = [
    ['name', 'asc', 'Name/Title (A-Z)'],
    ['name', 'desc', 'Name/Title (Z-A)'],
    ['deleted', 'desc', 'Deleted Date (Newest)'],
    ['deleted', 'asc', 'Deleted Date (Oldest)'],
    ['page', 'asc', 'Page (A-Z)'],
];
$trashCount = count($deletedItems);
$trashBtnClass = 'inline-flex items-center gap-2 px-4 py-2 text-sm font-medium rounded-lg border border-border-light dark:border-border-dark bg-card-light dark:bg-card-dark text-text-light dark:text-text-dark hover:bg-gray-50 dark:hover:bg-slate-700 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-500';
$trashInputClass = 'w-full px-3 py-2 text-sm rounded-lg border border-border-light dark:border-border-dark bg-white dark:bg-background-dark text-text-light dark:text-text-dark focus:outline-none focus:ring-2 focus:ring-violet-500';
?>
<div class="p-6 lg:p-8 space-y-4">

<!-- Toolbar: filter / sort / empty trash -->
<div class="flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-text-muted-light dark:text-text-muted-dark">
        <span id="trash-total-count"><?php echo (int)$trashCount; ?></span> item<?php echo $trashCount === 1 ? '' : 's'; ?> in trash
    </p>
    <div class="flex flex-wrap items-center gap-2">
        <div class="relative">
            <button type="button" id="trashFilterBtn" class="<?php echo $trashBtnClass; ?>" aria-haspopup="true" aria-expanded="false" aria-controls="trashFilterDropdown">
                <span class="material-symbols-outlined text-base" aria-hidden="true">filter_list</span>
                <span id="trashFilterText">Filter</span>
            </button>
            <div id="trashFilterDropdown" class="trash-menu absolute right-0 mt-2 w-80 bg-card-light dark:bg-card-dark text-text-light dark:text-text-dark rounded-xl shadow-lg border border-border-light dark:border-border-dark z-30 hidden max-h-96 overflow-y-auto">
                <div class="py-2">
                    <div class="trash-menu-label">Filter by page</div>
                    <button type="button" class="trash-filter-option trash-menu-item" data-filter="page" data-value="all">
                        <span>All Pages</span>
                        <span class="trash-filter-indicator material-symbols-outlined text-base text-violet-600 hidden" aria-hidden="true">check</span>
                    </button>
                    <?php foreach ($trashPages as $trashPage): ?>
                    <button type="button" class="trash-filter-option trash-menu-item" data-filter="page" data-value="<?php echo htmlspecialchars($trashPage); ?>">
                        <span><?php echo htmlspecialchars($trashPage); ?></span>
                        <span class="trash-filter-indicator material-symbols-outlined text-base text-violet-600 hidden" aria-hidden="true">check</span>
                    </button>
                    <?php endforeach; ?>

                    <div class="border-t border-border-light dark:border-border-dark my-1"></div>
                    <div class="trash-menu-label">Filter by name</div>
                    <div class="px-4 py-2">
                        <label class="sr-only" for="trashSearchFilter">Search name/title</label>
                        <input type="text" id="trashSearchFilter" placeholder="Search name or title..." class="<?php echo $trashInputClass; ?>">
                    </div>

                    <div class="border-t border-border-light dark:border-border-dark my-1"></div>
                    <div class="trash-menu-label">Filter by deleted date</div>
                    <div class="px-4 py-2 space-y-2">
                        <div>
                            <label class="block text-xs text-text-muted-light dark:text-text-muted-dark mb-1" for="trashDateFromFilter">From</label>
                            <input type="date" id="trashDateFromFilter" class="<?php echo $trashInputClass; ?>">
                        </div>
                        <div>
                            <label class="block text-xs text-text-muted-light dark:text-text-muted-dark mb-1" for="trashDateToFilter">To</label>
                            <input type="date" id="trashDateToFilter" class="<?php echo $trashInputClass; ?>">
                        </div>
                    </div>

                    <div class="border-t border-border-light dark:border-border-dark my-1"></div>
                    <button type="button" id="trashClearFilter" class="trash-menu-item text-text-muted-light dark:text-text-muted-dark">Clear all filters</button>
                </div>
            </div>
        </div>

        <div class="relative">
            <button type="button" id="trashSortBtn" class="<?php echo $trashBtnClass; ?>" aria-haspopup="true" aria-expanded="false" aria-controls="trashSortDropdown">
                <span class="material-symbols-outlined text-base" aria-hidden="true">swap_vert</span>
                <span id="trashSortText">Sort</span>
            </button>
            <div id="trashSortDropdown" class="trash-menu absolute right-0 mt-2 w-56 bg-card-light dark:bg-card-dark text-text-light dark:text-text-dark rounded-xl shadow-lg border border-border-light dark:border-border-dark z-30 hidden">
                <div class="py-2">
                    <div class="trash-menu-label">Sort by</div>
                    <?php foreach ($trashSortOptions as [$sortField, $sortDir, $sortLabel]): ?>
                    <button type="button" class="trash-sort-option trash-menu-item" data-sort="<?php echo $sortField; ?>" data-direction="<?php echo $sortDir; ?>">
                        <span><?php echo htmlspecialchars($sortLabel); ?></span>
                        <span class="trash-sort-indicator material-symbols-outlined text-base text-violet-600 hidden" aria-hidden="true">check</span>
                    </button>
                    <?php endforeach; ?>
                    <div class="border-t border-border-light dark:border-border-dark my-1"></div>
                    <button type="button" id="trashClearSort" class="trash-menu-item text-text-muted-light dark:text-text-muted-dark">Reset sort</button>
                </div>
            </div>
        </div>

        <?php if ($trashCount > 0): ?>
        <button type="button" id="emptyTrashBtn" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-lg text-white bg-red-600 hover:bg-red-700 transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
            <span class="material-symbols-outlined text-base" aria-hidden="true">delete_forever</span>
            Empty trash
        </button>
        <?php endif; ?>
    </div>
</div>

<div class="bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark rounded-xl shadow-sm">
<!-- Bulk Actions Bar -->
<div id="bulk-actions-bar" class="hidden px-4 py-3 border-b border-border-light dark:border-border-dark flex flex-wrap items-center justify-between gap-3">
    <span class="text-sm font-medium text-text-light dark:text-text-dark">
        <span id="selected-count">0</span> selected
    </span>
    <div class="flex items-center gap-2">
        <button type="button" id="bulk-restore-btn" class="px-4 py-2 text-sm font-semibold text-white bg-green-600 hover:bg-green-700 rounded-lg transition-colors flex items-center gap-2">
            <span class="material-symbols-outlined text-base" aria-hidden="true">restore</span>
            Restore selected
        </button>
        <button type="button" id="bulk-delete-btn" class="px-4 py-2 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg transition-colors flex items-center gap-2">
            <span class="material-symbols-outlined text-base" aria-hidden="true">delete_forever</span>
            Delete selected
        </button>
    </div>
</div>

<div class="overflow-x-auto">
<table class="w-full min-w-[800px] text-sm text-left">
<thead class="text-xs text-text-muted-light dark:text-text-muted-dark uppercase border-b border-border-light dark:border-border-dark">
<tr>
<th class="py-3 px-4 font-medium text-left" scope="col" style="width: 40px;">
    <input type="checkbox" id="select-all-header" class="w-4 h-4 rounded border-gray-300 text-violet-600 focus:ring-violet-500" title="Select all visible" aria-label="Select all visible items">
</th>
<th class="py-3 px-4 font-medium text-left" scope="col">Name/Title</th>
<th class="py-3 px-4 font-medium text-center" scope="col">Page</th>
<th class="py-3 px-4 font-medium text-center" scope="col">Deleted Date</th>
<th class="py-3 px-4 font-medium text-center" scope="col">Actions</th>
</tr>
</thead>
<tbody id="trash-table-body">
<?php if (empty($deletedItems)): ?>
<tr>
<td class="py-12 px-4 text-center text-text-muted-light dark:text-text-muted-dark" colspan="5">
<div class="flex flex-col items-center justify-center">
<span class="material-symbols-outlined text-6xl text-gray-400 dark:text-gray-500 mb-4" aria-hidden="true">delete</span>
<?php if (!empty($trashUsesFileBasedDb)): ?>
<p class="text-lg font-medium mb-2">Trash is not available</p>
<p class="text-sm max-w-md">Trash requires a database connection. Use MySQL (or your configured SQL backend) to soft-delete and restore items.</p>
<?php else: ?>
<p class="text-lg font-medium mb-2">Trash is empty</p>
<p class="text-sm">Deleted items will appear here</p>
<?php endif; ?>
</div>
</td>
</tr>
<?php else: ?>
<?php foreach ($deletedItems as $item):
    $deletedTs = !empty($item['deleted_at']) ? strtotime($item['deleted_at']) : false;
?>
<tr class="trash-row border-b border-border-light dark:border-border-dark" data-deleted-ts="<?php echo $deletedTs ? (int)$deletedTs * 1000 : ''; ?>">
<td class="py-4 px-4">
    <input type="checkbox" class="trash-item-checkbox w-4 h-4 rounded border-gray-300 text-violet-600 focus:ring-violet-500" aria-label="Select item" data-id="<?php echo htmlspecialchars($item['id']); ?>" data-source="<?php echo htmlspecialchars($item['source_table']); ?>">
</td>
<td class="py-4 px-4 font-medium text-text-light dark:text-text-dark break-words"><?php echo htmlspecialchars($item['title'] ?? 'Untitled'); ?></td>
<td class="py-4 px-4 text-text-muted-light dark:text-text-muted-dark text-center"><?php echo htmlspecialchars($item['source_page'] ?? 'N/A'); ?></td>
<td class="py-4 px-4 text-text-muted-light dark:text-text-muted-dark text-center whitespace-nowrap"><?php echo $deletedTs ? date('M d, Y H:i', $deletedTs) : 'N/A'; ?></td>
<td class="py-4 px-4">
<div class="flex items-center justify-center gap-2">
<button type="button" class="p-2 rounded-md hover:bg-gray-100 dark:hover:bg-slate-700 text-green-600 dark:text-green-400 transition-colors" aria-label="Restore" data-action="restore" data-id="<?php echo htmlspecialchars($item['id']); ?>" data-source="<?php echo htmlspecialchars($item['source_table']); ?>" title="Restore">
<span class="material-symbols-outlined text-base" aria-hidden="true">restore</span>
</button>
<button type="button" class="p-2 rounded-md hover:bg-gray-100 dark:hover:bg-slate-700 text-red-600 dark:text-red-400 transition-colors" aria-label="Delete permanently" data-action="delete" data-id="<?php echo htmlspecialchars($item['id']); ?>" data-source="<?php echo htmlspecialchars($item['source_table']); ?>" title="Delete permanently">
<span class="material-symbols-outlined text-base" aria-hidden="true">delete_forever</span>
</button>
</div>
</td>
</tr>
<?php endforeach; ?>
<tr id="trash-no-results" class="hidden">
<td class="py-12 px-4 text-center text-text-muted-light dark:text-text-muted-dark" colspan="5">
<div class="flex flex-col items-center justify-center gap-3">
<span class="material-symbols-outlined text-5xl text-gray-400 dark:text-gray-500" aria-hidden="true">search_off</span>
<p class="text-sm">No items match the current filters.</p>
<button type="button" id="trashNoResultsClear" class="px-4 py-2 text-sm font-semibold rounded-lg border border-border-light dark:border-border-dark hover:bg-gray-50 dark:hover:bg-slate-700">Clear filters</button>
</div>
</td>
</tr>
<?php endif; ?>
</tbody>
</table>
</div>
</div>
</div>
<?php include __DIR__ . '/includes/app-shell-end.php'; ?>

<script>
    const AUTH_TOKEN = <?php echo json_encode((string)($_SESSION['token'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const selectedTrashItems = new Set();

    const RESTORE_ENDPOINTS = {
        mou_moa: 'api/mou-moa.php',
        other_documents: 'api/other-documents.php',
        awards: 'api/awards.php',
        events: 'api/events.php',
        forms: 'api/forms.php',
        institutional_memberships: 'api/mobility-memberships.php'
    };
    const DELETE_ENDPOINTS = Object.assign({}, RESTORE_ENDPOINTS, { awards: 'api/delete-award.php' });

    function trashToast(message, type) {
        if (typeof window.showToast === 'function') window.showToast(message, type || 'info');
    }

    async function restoreOne({ id, source }) {
        const base = RESTORE_ENDPOINTS[source] || RESTORE_ENDPOINTS.other_documents;
        const response = await fetch(`${base}?action=restore&id=${encodeURIComponent(id)}`, {
            method: 'GET',
            headers: { 'Authorization': 'Bearer ' + AUTH_TOKEN }
        });
        const result = await response.json().catch(() => ({}));
        return !!(response.ok && result.success);
    }

    async function deleteOne({ id, source }) {
        const base = DELETE_ENDPOINTS[source] || DELETE_ENDPOINTS.other_documents;
        const response = await fetch(`${base}?id=${encodeURIComponent(id)}&permanent=true`, {
            method: 'DELETE',
            headers: { 'Authorization': 'Bearer ' + AUTH_TOKEN }
        });
        if (!response.ok) return false;
        const result = await response.json().catch(() => null);
        // A non-JSON body with an OK status is treated as success (legacy endpoints).
        return result === null ? true : !!result.success;
    }

    let trashBusy = false;
    async function runTrashAction(kind, items) {
        if (trashBusy || !items.length) return;
        const isDelete = kind === 'delete';
        const n = items.length;
        const noun = n === 1 ? 'this item' : `${n} items`;
        const ok = await showConfirm(
            isDelete
                ? `Permanently delete ${noun}? The file and all associated data will be removed. This cannot be undone.`
                : `Restore ${noun}? ${n === 1 ? 'It' : 'They'} will be moved back to ${n === 1 ? 'its' : 'their'} original location.`,
            isDelete ? 'Delete permanently' : 'Restore from trash',
            isDelete ? 'Delete permanently' : 'Restore',
            'Cancel',
            { danger: isDelete }
        );
        if (!ok) return;

        trashBusy = true;
        document.body.style.cursor = 'progress';
        let successCount = 0;
        let failCount = 0;
        for (const item of items) {
            try {
                if (await (isDelete ? deleteOne(item) : restoreOne(item))) successCount++;
                else failCount++;
            } catch (error) {
                console.error(`Trash ${kind} failed`, item, error);
                failCount++;
            }
        }
        document.body.style.cursor = '';
        trashBusy = false;

        if (successCount > 0) {
            if (failCount > 0) {
                trashToast(`${isDelete ? 'Deleted' : 'Restored'} ${successCount} item(s); ${failCount} failed.`, 'warning');
                setTimeout(() => location.reload(), 1500);
            } else {
                location.reload();
            }
        } else {
            trashToast(`Failed to ${isDelete ? 'delete' : 'restore'} ${n === 1 ? 'the item' : 'the items'}. Please try again.`, 'error');
        }
    }

    function keyToItem(key) {
        // Key format: "<id>_<source_table>" (split on the first underscore only)
        const i = key.indexOf('_');
        return i === -1 ? null : { id: key.substring(0, i), source: key.substring(i + 1) };
    }

    function updateBulkActionsBar() {
        const bar = document.getElementById('bulk-actions-bar');
        const countEl = document.getElementById('selected-count');
        if (bar) bar.classList.toggle('hidden', selectedTrashItems.size === 0);
        if (countEl) countEl.textContent = selectedTrashItems.size;

        const header = document.getElementById('select-all-header');
        const visible = visibleCheckboxes();
        const checked = visible.filter(cb => cb.checked).length;
        if (header) {
            header.checked = visible.length > 0 && checked === visible.length;
            header.indeterminate = checked > 0 && checked < visible.length;
        }
    }

    function visibleCheckboxes() {
        return Array.from(document.querySelectorAll('.trash-item-checkbox'))
            .filter(cb => cb.closest('tr').style.display !== 'none');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const tableBody = document.getElementById('trash-table-body');

        // Row action buttons
        tableBody?.addEventListener('click', (e) => {
            const button = e.target.closest('button[data-action]');
            if (!button) return;
            const item = { id: button.dataset.id, source: button.dataset.source };
            if (button.dataset.action === 'restore') runTrashAction('restore', [item]);
            else if (button.dataset.action === 'delete') runTrashAction('delete', [item]);
        });

        // Individual checkboxes
        tableBody?.addEventListener('change', (e) => {
            const cb = e.target;
            if (!cb.classList.contains('trash-item-checkbox')) return;
            const key = `${cb.dataset.id}_${cb.dataset.source}`;
            if (cb.checked) selectedTrashItems.add(key); else selectedTrashItems.delete(key);
            updateBulkActionsBar();
        });

        // Select all visible
        const selectAll = document.getElementById('select-all-header');
        selectAll?.addEventListener('change', () => {
            visibleCheckboxes().forEach(cb => {
                cb.checked = selectAll.checked;
                const key = `${cb.dataset.id}_${cb.dataset.source}`;
                if (selectAll.checked) selectedTrashItems.add(key); else selectedTrashItems.delete(key);
            });
            updateBulkActionsBar();
        });

        document.getElementById('bulk-restore-btn')?.addEventListener('click', () => {
            const items = Array.from(selectedTrashItems).map(keyToItem).filter(Boolean);
            if (!items.length) { trashToast('Select at least one item to restore', 'info'); return; }
            runTrashAction('restore', items);
        });

        document.getElementById('bulk-delete-btn')?.addEventListener('click', () => {
            const items = Array.from(selectedTrashItems).map(keyToItem).filter(Boolean);
            if (!items.length) { trashToast('Select at least one item to delete', 'info'); return; }
            runTrashAction('delete', items);
        });

        document.getElementById('emptyTrashBtn')?.addEventListener('click', () => {
            const items = Array.from(document.querySelectorAll('.trash-item-checkbox'))
                .map(cb => ({ id: cb.dataset.id, source: cb.dataset.source }));
            if (!items.length) { trashToast('Trash is already empty', 'info'); return; }
            runTrashAction('delete', items);
        });

        initTrashFilterSort();
    });

    // Filter and sort (client-side, over the rendered rows)
    function initTrashFilterSort() {
        const filterBtn = document.getElementById('trashFilterBtn');
        const filterDropdown = document.getElementById('trashFilterDropdown');
        const sortBtn = document.getElementById('trashSortBtn');
        const sortDropdown = document.getElementById('trashSortDropdown');
        const tableBody = document.getElementById('trash-table-body');
        if (!filterBtn || !filterDropdown || !sortBtn || !sortDropdown || !tableBody) return;

        const DEFAULT_FILTER = { page: 'all', search: '', dateFrom: '', dateTo: '' };
        const DEFAULT_SORT = { field: 'deleted', direction: 'desc' };
        let trashCurrentFilter = { ...DEFAULT_FILTER };
        let trashCurrentSort = { ...DEFAULT_SORT };

        function setOpen(btn, menu, open) {
            menu.classList.toggle('hidden', !open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        function closeMenus() {
            setOpen(filterBtn, filterDropdown, false);
            setOpen(sortBtn, sortDropdown, false);
        }

        filterBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = filterDropdown.classList.contains('hidden');
            closeMenus();
            setOpen(filterBtn, filterDropdown, open);
        });
        sortBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const open = sortDropdown.classList.contains('hidden');
            closeMenus();
            setOpen(sortBtn, sortDropdown, open);
        });
        document.addEventListener('click', (e) => {
            if (!filterBtn.contains(e.target) && !filterDropdown.contains(e.target)) setOpen(filterBtn, filterDropdown, false);
            if (!sortBtn.contains(e.target) && !sortDropdown.contains(e.target)) setOpen(sortBtn, sortDropdown, false);
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeMenus();
        });

        function applyTrashFilters() {
            const rows = Array.from(tableBody.querySelectorAll('tr.trash-row'));
            const visibleRows = [];
            const fromTs = trashCurrentFilter.dateFrom ? new Date(trashCurrentFilter.dateFrom + 'T00:00:00').getTime() : null;
            const toTs = trashCurrentFilter.dateTo ? new Date(trashCurrentFilter.dateTo + 'T23:59:59.999').getTime() : null;
            const search = trashCurrentFilter.search.toLowerCase();

            rows.forEach(row => {
                const cells = row.querySelectorAll('td');
                const nameText = (cells[1]?.textContent || '').trim().toLowerCase();
                const pageText = (cells[2]?.textContent || '').trim();
                const ts = row.dataset.deletedTs ? Number(row.dataset.deletedTs) : null;

                let show = true;
                if (trashCurrentFilter.page !== 'all' && pageText !== trashCurrentFilter.page) show = false;
                if (search && !nameText.includes(search)) show = false;
                if (fromTs !== null && ts !== null && ts < fromTs) show = false;
                if (toTs !== null && ts !== null && ts > toTs) show = false;

                row.style.display = show ? '' : 'none';
                if (show) visibleRows.push({ row, nameText, pageText, ts });
            });

            const dir = trashCurrentSort.direction === 'asc' ? 1 : -1;
            visibleRows.sort((a, b) => {
                switch (trashCurrentSort.field) {
                    case 'name': return dir * a.nameText.localeCompare(b.nameText);
                    case 'page': return dir * a.pageText.toLowerCase().localeCompare(b.pageText.toLowerCase());
                    case 'deleted':
                        if (a.ts === null) return 1;
                        if (b.ts === null) return -1;
                        return dir * (a.ts - b.ts);
                    default: return 0;
                }
            });

            const noResults = document.getElementById('trash-no-results');
            visibleRows.forEach(({ row }) => tableBody.insertBefore(row, noResults || null));
            if (noResults) noResults.classList.toggle('hidden', visibleRows.length > 0 || rows.length === 0);

            // Drop selections that are now hidden so bulk actions only touch what the user sees
            rows.forEach(row => {
                if (row.style.display !== 'none') return;
                const cb = row.querySelector('.trash-item-checkbox');
                if (cb && cb.checked) {
                    cb.checked = false;
                    selectedTrashItems.delete(`${cb.dataset.id}_${cb.dataset.source}`);
                }
            });
            updateBulkActionsBar();
        }

        function updateTrashFilterUI() {
            document.querySelectorAll('.trash-filter-option').forEach(opt => {
                opt.querySelector('.trash-filter-indicator')?.classList.toggle('hidden', opt.dataset.value !== trashCurrentFilter.page);
            });
            const active = (trashCurrentFilter.page !== 'all' ? 1 : 0) + (trashCurrentFilter.search ? 1 : 0)
                + ((trashCurrentFilter.dateFrom || trashCurrentFilter.dateTo) ? 1 : 0);
            const filterText = document.getElementById('trashFilterText');
            if (filterText) filterText.textContent = active > 0 ? `Filter (${active})` : 'Filter';
        }

        function updateTrashSortUI() {
            document.querySelectorAll('.trash-sort-option').forEach(opt => {
                const on = opt.dataset.sort === trashCurrentSort.field && opt.dataset.direction === trashCurrentSort.direction;
                opt.querySelector('.trash-sort-indicator')?.classList.toggle('hidden', !on);
            });
        }

        document.querySelectorAll('.trash-filter-option').forEach(option => {
            option.addEventListener('click', () => {
                trashCurrentFilter.page = option.dataset.value;
                updateTrashFilterUI();
                applyTrashFilters();
                setOpen(filterBtn, filterDropdown, false);
            });
        });

        document.querySelectorAll('.trash-sort-option').forEach(option => {
            option.addEventListener('click', () => {
                trashCurrentSort = { field: option.dataset.sort, direction: option.dataset.direction };
                updateTrashSortUI();
                applyTrashFilters();
                setOpen(sortBtn, sortDropdown, false);
            });
        });

        const searchFilter = document.getElementById('trashSearchFilter');
        const dateFromFilter = document.getElementById('trashDateFromFilter');
        const dateToFilter = document.getElementById('trashDateToFilter');

        searchFilter?.addEventListener('input', () => {
            trashCurrentFilter.search = searchFilter.value.trim();
            updateTrashFilterUI();
            applyTrashFilters();
        });
        dateFromFilter?.addEventListener('change', () => {
            trashCurrentFilter.dateFrom = dateFromFilter.value;
            updateTrashFilterUI();
            applyTrashFilters();
        });
        dateToFilter?.addEventListener('change', () => {
            trashCurrentFilter.dateTo = dateToFilter.value;
            updateTrashFilterUI();
            applyTrashFilters();
        });

        function clearFilters() {
            trashCurrentFilter = { ...DEFAULT_FILTER };
            if (searchFilter) searchFilter.value = '';
            if (dateFromFilter) dateFromFilter.value = '';
            if (dateToFilter) dateToFilter.value = '';
            updateTrashFilterUI();
            applyTrashFilters();
            setOpen(filterBtn, filterDropdown, false);
        }
        document.getElementById('trashClearFilter')?.addEventListener('click', clearFilters);
        document.getElementById('trashNoResultsClear')?.addEventListener('click', clearFilters);

        document.getElementById('trashClearSort')?.addEventListener('click', () => {
            trashCurrentSort = { ...DEFAULT_SORT };
            updateTrashSortUI();
            applyTrashFilters();
            setOpen(sortBtn, sortDropdown, false);
        });

        updateTrashFilterUI();
        updateTrashSortUI();
    }
</script>
</body>
</html>
