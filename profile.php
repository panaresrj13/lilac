<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}
$user = $_SESSION['user'];
$token = $_SESSION['token'];
$isAdmin = $user['role'] === 'admin';

require_once __DIR__ . '/api/config.php';

$profileData = [];
try {
    $pdo = getDatabaseConnection();
    if ($pdo instanceof FileBasedDatabase) {
        $profileData = $user;
    } else {
        // Ensure profile_picture column exists
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'profile_picture'");
            if ($stmt->rowCount() === 0) {
                $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) NULL DEFAULT NULL AFTER full_name");
            }
        } catch (Exception $e) {
            // Column might already exist, continue
        }
        
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $profileData = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($profileData) {
            $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM awards WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            $profileData['awards_count'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

            $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM events WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            $profileData['events_count'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

            $stmt = $pdo->prepare('SELECT COUNT(*) as count FROM documents WHERE user_id = ?');
            $stmt->execute([$user['id']]);
            $profileData['documents_count'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
        }
    }
} catch (Exception $e) {
    error_log('Profile load error: ' . $e->getMessage());
}
if (empty($profileData) || !is_array($profileData)) {
    $profileData = is_array($user) ? $user : [];
}
// Never ship credential columns (password hash, reset tokens...) to the browser.
foreach (array_keys($profileData) as $profileKey) {
    if (preg_match('/pass|token|secret|otp|verification/i', (string)$profileKey)) {
        unset($profileData[$profileKey]);
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="utf-8"/>
<title>User Profile · LILAC</title>
<?php include __DIR__ . '/includes/app-head.php'; ?>
<style>
        .profile-switch-track {
            position: relative;
            display: inline-block;
            width: 3.5rem;
            height: 1.75rem;
            border-radius: 9999px;
            background: #d1d5db;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.15);
            transition: background-color 0.2s ease;
        }
        .dark .profile-switch-track { background: #4b5563; }
        .profile-switch-track.is-on { background: #16a34a; }
        .profile-switch-knob {
            position: absolute;
            top: 50%;
            left: 0.125rem;
            width: 1.5rem;
            height: 1.5rem;
            border-radius: 9999px;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
            transform: translateY(-50%);
            transition: transform 0.2s ease;
        }
        .profile-switch-track.is-on .profile-switch-knob { transform: translateX(1.75rem) translateY(-50%); }
        input:focus-visible + .profile-switch-track { outline: 2px solid #7c3aed; outline-offset: 2px; }
        .profile-input {
            width: 100%;
            height: 2.5rem;
            padding: 0 0.75rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }
        .profile-input:focus { outline: none; box-shadow: 0 0 0 2px rgba(124, 58, 237, 0.55); }
    </style>
</head>
<body class="lilac-app">
<?php
$pageTitle = 'User Profile';
$pageSubtitle = 'Manage your account information and preferences';
$pageIcon = 'person';
$pageIconBg = 'linear-gradient(135deg, #0ea5e9, #6366f1)';
include __DIR__ . '/includes/app-shell-start.php';

$profileRoleLabel = ($profileData['role'] ?? '') === 'admin' ? 'System Administrator' : ucfirst((string)($profileData['role'] ?? 'User'));
$profileIconTile = 'w-10 h-10 flex-shrink-0 bg-violet-100 dark:bg-violet-900/30 rounded-lg flex items-center justify-center';
$profileIcon = 'material-symbols-outlined text-violet-600 dark:text-violet-400';
$profileSecondaryBtn = 'inline-flex items-center justify-center gap-2 text-sm font-semibold px-4 py-2 rounded-lg border border-border-light dark:border-border-dark text-text-light dark:text-text-dark hover:bg-gray-50 dark:hover:bg-slate-700 transition-colors disabled:opacity-60';
$profileField = 'profile-input border border-border-light dark:border-border-dark bg-white dark:bg-background-dark text-text-light dark:text-text-dark';
?>
<div class="p-6 lg:p-8">
<div class="max-w-4xl mx-auto">
<div class="bg-card-light dark:bg-card-dark p-6 sm:p-8 rounded-xl shadow-sm border border-border-light dark:border-border-dark">
<div class="flex flex-col sm:flex-row items-center gap-6 sm:gap-8">
<div class="relative flex-shrink-0">
<img id="profileAvatar" alt="Profile picture" class="w-32 h-32 rounded-full object-cover border-4 border-violet-400" src="<?php echo htmlspecialchars($currentUserAvatar); ?>"/>
<button type="button" id="btnChangeAvatar" class="absolute bottom-1 right-1 bg-violet-600 text-white p-1.5 rounded-full hover:bg-violet-700 transition-colors disabled:opacity-60" title="Change profile picture" aria-label="Change profile picture">
<span class="material-symbols-outlined text-base" aria-hidden="true">photo_camera</span>
</button>
<input id="avatarInput" type="file" accept="image/*" class="hidden"/>
</div>
<div class="text-center sm:text-left min-w-0">
<h2 id="profileName" class="text-2xl font-bold text-text-light dark:text-text-dark break-words"><?php echo htmlspecialchars($profileData['username'] ?? 'User'); ?></h2>
<p id="profileRole" class="text-text-muted-light dark:text-text-muted-dark mt-1"><?php echo htmlspecialchars($profileRoleLabel); ?></p>
<p class="text-xs text-text-muted-light dark:text-text-muted-dark mt-1">Member since <?php echo !empty($profileData['created_at']) ? htmlspecialchars(date('F Y', strtotime($profileData['created_at']))) : 'N/A'; ?></p>
</div>
<div class="sm:ml-auto flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
<button type="button" id="btnEditProfile" class="flex items-center justify-center gap-2 w-full sm:w-auto bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold px-4 py-2 rounded-lg transition-colors">
<span class="material-symbols-outlined" aria-hidden="true">edit</span>
<span>Edit Profile</span>
</button>
</div>
</div>
<div class="border-t border-border-light dark:border-border-dark my-8"></div>
<div>
<h3 class="text-lg font-bold text-text-light dark:text-text-dark mb-4">Contact Information</h3>
<div class="grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4">
<?php foreach ([
    ['email', 'Email', 'profileEmail', $profileData['email'] ?? 'N/A'],
    ['badge', 'Username', 'profileUsername', $profileData['username'] ?? 'N/A'],
    ['work', 'Department', 'profileDepartment', ($profileData['department'] ?? '') !== '' ? $profileData['department'] : 'Not specified'],
    ['phone', 'Phone', 'profilePhone', ($profileData['phone'] ?? '') !== '' ? $profileData['phone'] : 'Not specified'],
] as [$fieldIcon, $fieldLabel, $fieldId, $fieldValue]): ?>
<div class="flex items-center gap-3 min-w-0">
<div class="<?php echo $profileIconTile; ?>">
<span class="<?php echo $profileIcon; ?>" aria-hidden="true"><?php echo $fieldIcon; ?></span>
</div>
<div class="min-w-0">
<p class="text-sm text-text-muted-light dark:text-text-muted-dark"><?php echo $fieldLabel; ?></p>
<p id="<?php echo $fieldId; ?>" class="font-medium text-text-light dark:text-text-dark break-words"><?php echo htmlspecialchars((string)$fieldValue); ?></p>
</div>
</div>
<?php endforeach; ?>
</div>
</div>
<div class="border-t border-border-light dark:border-border-dark my-8"></div>
<div>
<h3 class="text-lg font-bold text-text-light dark:text-text-dark mb-4">Notification Preferences</h3>
<div class="p-4 sm:p-5 bg-gray-50 dark:bg-background-dark/50 rounded-xl border border-border-light dark:border-border-dark">
<div>
<p class="font-semibold text-text-light dark:text-text-dark mb-1">MOU/MOA Expiration Notifications</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-4">Set how many days before expiration you want to be notified. Default is 6 months (180 days).</p>
<div class="flex items-center gap-3 flex-wrap">
<label for="mouNotificationPeriod" class="text-sm text-text-muted-light dark:text-text-muted-dark">Notification period</label>
<select id="mouNotificationPeriod" class="<?php echo $profileField; ?>" style="width:auto">
<option value="180" selected>6 months (180 days) - Default</option>
<option value="210">7 months (210 days)</option>
<option value="240">8 months (240 days)</option>
<option value="270">9 months (270 days)</option>
<option value="300">10 months (300 days)</option>
<option value="330">11 months (330 days)</option>
<option value="365">12 months (365 days)</option>
<option value="custom">Custom (enter days)</option>
</select>
<input type="number" id="mouNotificationCustomDays" min="1" max="3650" placeholder="Enter days" aria-label="Custom number of days" class="hidden <?php echo $profileField; ?>" style="width:8rem" />
<button type="button" id="btnSaveNotificationPreference" class="<?php echo $profileSecondaryBtn; ?>">
<span class="material-symbols-outlined text-base" aria-hidden="true">save</span>
<span>Save</span>
</button>
</div>
<p id="notificationPreferenceStatus" class="text-sm mt-2 hidden" role="status"></p>
</div>
<div class="mt-6 pt-6 border-t border-border-light dark:border-border-dark">
<p class="font-semibold text-text-light dark:text-text-dark mb-1">Days Before Expiry Date</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-4">Set the number of days before expiry date to receive notifications.</p>
<div class="flex items-center gap-3 flex-wrap">
<label for="daysBeforeExpiry" class="text-sm text-text-muted-light dark:text-text-muted-dark">Days before expiry</label>
<input type="number" id="daysBeforeExpiry" min="1" max="3650" placeholder="Enter days" class="<?php echo $profileField; ?>" style="width:8rem" />
<button type="button" id="btnSaveDaysBeforeExpiry" class="<?php echo $profileSecondaryBtn; ?>">
<span class="material-symbols-outlined text-base" aria-hidden="true">save</span>
<span>Save</span>
</button>
</div>
<p id="daysBeforeExpiryStatus" class="text-sm mt-2 hidden" role="status"></p>
</div>
<div class="mt-6 pt-6 border-t border-border-light dark:border-border-dark">
<p class="font-semibold text-text-light dark:text-text-dark mb-1">All Pages Notifications</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-4">Enable or disable notifications across all pages in the application.</p>
<div class="flex items-center justify-between gap-4">
<div class="flex items-center gap-3 min-w-0">
<div class="<?php echo $profileIconTile; ?>">
<span class="<?php echo $profileIcon; ?>" aria-hidden="true">notifications</span>
</div>
<div class="min-w-0">
<p class="font-medium text-text-light dark:text-text-dark">Enable Notifications</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark">Show notification badges and alerts on all pages</p>
</div>
</div>
<label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
<input type="checkbox" id="notificationsEnabledToggle" class="sr-only" role="switch" aria-label="Enable notifications">
<span id="toggleContainer" class="profile-switch-track"><span id="toggleKnob" class="profile-switch-knob"></span></span>
</label>
</div>
<p id="notificationsToggleStatus" class="text-sm mt-3 hidden" role="status"></p>
</div>
<div class="mt-6 pt-6 border-t border-border-light dark:border-border-dark">
<p class="font-semibold text-text-light dark:text-text-dark mb-1">Notification Sounds</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-4">Enable or disable sound effects for notification alerts.</p>
<div class="flex items-center justify-between gap-4">
<div class="flex items-center gap-3 min-w-0">
<div class="<?php echo $profileIconTile; ?>">
<span class="<?php echo $profileIcon; ?>" aria-hidden="true">volume_up</span>
</div>
<div class="min-w-0">
<p class="font-medium text-text-light dark:text-text-dark">Enable Notification Sounds</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark">Play sound effects when notifications appear</p>
</div>
</div>
<label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
<input type="checkbox" id="notificationSoundToggle" class="sr-only" role="switch" aria-label="Enable notification sounds">
<span id="soundToggleContainer" class="profile-switch-track"><span id="soundToggleKnob" class="profile-switch-knob"></span></span>
</label>
</div>
<p id="notificationSoundStatus" class="text-sm mt-3 hidden" role="status"></p>
<div class="mt-6 pt-6 border-t border-border-light dark:border-border-dark">
<p class="font-semibold text-text-light dark:text-text-dark mb-1">Sound Selection</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark mb-4">Choose which sound to play for notifications.</p>
<div class="flex items-center gap-3 flex-wrap">
<label for="notificationSoundSelect" class="text-sm text-text-muted-light dark:text-text-muted-dark">Notification sound</label>
<select id="notificationSoundSelect" class="<?php echo $profileField; ?> cursor-pointer" style="width:auto;min-width:180px">
<option value="">Loading sounds...</option>
</select>
<button type="button" id="btnTestSound" class="<?php echo $profileSecondaryBtn; ?>">
<span class="material-symbols-outlined text-base" aria-hidden="true">play_arrow</span>
<span>Test Sound</span>
</button>
</div>
<p id="soundSelectStatus" class="text-sm mt-2 hidden" role="status"></p>
</div>
</div>
</div>
</div>
<div class="border-t border-border-light dark:border-border-dark my-8"></div>
<div>
<h3 class="text-lg font-bold text-text-light dark:text-text-dark mb-4">Security</h3>
<div class="flex flex-wrap items-center justify-between gap-3 p-4 sm:p-5 bg-gray-50 dark:bg-background-dark/50 rounded-xl border border-border-light dark:border-border-dark">
<div>
<p class="font-semibold text-text-light dark:text-text-dark">Password</p>
<p class="text-sm text-text-muted-light dark:text-text-muted-dark">Use a strong password you don't use anywhere else.</p>
</div>
<button type="button" id="btnChangePassword" class="<?php echo $profileSecondaryBtn; ?>">
<span class="material-symbols-outlined text-base" aria-hidden="true">lock_reset</span>
<span>Change Password</span>
</button>
</div>
</div>
</div>
</div>
</div>
<?php include __DIR__ . '/includes/app-shell-end.php'; ?>

<!-- Edit Profile Modal -->
<div id="editProfileModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="editProfileTitle">
    <div class="w-full max-w-lg max-h-[90vh] flex flex-col rounded-xl bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark shadow-2xl">
        <div class="flex-shrink-0 px-5 py-4 border-b border-border-light dark:border-border-dark flex items-center justify-between">
            <h3 id="editProfileTitle" class="text-lg font-semibold text-text-light dark:text-text-dark">Edit Profile</h3>
            <button type="button" id="closeEditProfile" class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-white/10 text-text-muted-light dark:text-text-muted-dark" aria-label="Close"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
        </div>
        <form id="editProfileForm" class="flex-1 min-h-0 flex flex-col">
            <div class="flex-1 min-h-0 overflow-y-auto p-5 space-y-4">
                <div>
                    <label for="inputUsername" class="block text-sm font-medium text-text-muted-light dark:text-text-muted-dark mb-1">Username</label>
                    <input id="inputUsername" type="text" class="<?php echo $profileField; ?>" required autocomplete="username" />
                </div>
                <div>
                    <label for="inputEmail" class="block text-sm font-medium text-text-muted-light dark:text-text-muted-dark mb-1">Email</label>
                    <input id="inputEmail" type="email" class="<?php echo $profileField; ?>" required autocomplete="email" />
                </div>
                <div>
                    <label for="inputDepartment" class="block text-sm font-medium text-text-muted-light dark:text-text-muted-dark mb-1">Department</label>
                    <input id="inputDepartment" type="text" class="<?php echo $profileField; ?>" placeholder="e.g., International Affairs Office" />
                </div>
                <div>
                    <label for="inputPhone" class="block text-sm font-medium text-text-muted-light dark:text-text-muted-dark mb-1">Phone</label>
                    <input id="inputPhone" type="tel" class="<?php echo $profileField; ?>" placeholder="+63 XXX XXX XXXX" autocomplete="tel" />
                </div>
            </div>
            <div class="flex-shrink-0 flex justify-end gap-2 px-5 py-4 border-t border-border-light dark:border-border-dark">
                <button type="button" id="cancelEditProfile" class="px-4 py-2 text-sm font-semibold rounded-lg border border-border-light dark:border-border-dark text-text-light dark:text-text-dark hover:bg-gray-50 dark:hover:bg-slate-700">Cancel</button>
                <button type="submit" id="submitEditProfile" class="px-4 py-2 text-sm font-semibold rounded-lg bg-violet-600 hover:bg-violet-700 text-white disabled:opacity-60">
                    <span class="flex items-center gap-2">
                        <span class="submit-text">Save Changes</span>
                        <span class="material-symbols-outlined text-sm hidden loading-icon animate-spin" aria-hidden="true">progress_activity</span>
                    </span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Change Password Modal -->
<div id="changePasswordModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm p-4" role="dialog" aria-modal="true" aria-labelledby="changePasswordTitle">
    <div class="w-full max-w-md max-h-[90vh] flex flex-col rounded-xl bg-card-light dark:bg-card-dark border border-border-light dark:border-border-dark shadow-2xl">
        <div class="flex-shrink-0 px-5 py-4 border-b border-border-light dark:border-border-dark flex items-center justify-between">
            <h3 id="changePasswordTitle" class="text-lg font-semibold text-text-light dark:text-text-dark">Change Password</h3>
            <button type="button" id="closeChangePassword" class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-white/10 text-text-muted-light dark:text-text-muted-dark" aria-label="Close"><span class="material-symbols-outlined" aria-hidden="true">close</span></button>
        </div>
        <form id="changePasswordForm" class="flex-1 min-h-0 flex flex-col">
            <div class="flex-1 min-h-0 overflow-y-auto p-5 space-y-4">
                <?php foreach ([
                    ['currentPassword', 'toggleCurrentPwd', 'Current Password', 'current-password', ''],
                    ['newPassword', 'toggleNewPwd', 'New Password', 'new-password', ' minlength="8"'],
                    ['confirmPassword', 'toggleConfirmPwd', 'Confirm Password', 'new-password', ' minlength="8"'],
                ] as [$pwdId, $pwdToggleId, $pwdLabel, $pwdAuto, $pwdExtra]): ?>
                <div>
                    <label for="<?php echo $pwdId; ?>" class="block text-sm font-medium text-text-muted-light dark:text-text-muted-dark mb-1"><?php echo $pwdLabel; ?></label>
                    <div class="relative">
                        <input id="<?php echo $pwdId; ?>" type="password" autocomplete="<?php echo $pwdAuto; ?>"<?php echo $pwdExtra; ?> class="<?php echo $profileField; ?>" style="padding-right:2.75rem" required />
                        <button type="button" id="<?php echo $pwdToggleId; ?>" class="absolute right-2 top-1/2 -translate-y-1/2 p-1 rounded hover:bg-gray-100 dark:hover:bg-white/10 text-text-muted-light dark:text-text-muted-dark" aria-label="Show password">
                            <span class="material-symbols-outlined text-base" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
                <p class="text-xs text-text-muted-light dark:text-text-muted-dark">Passwords must be at least 8 characters.</p>
                <p id="pwdError" class="text-sm text-red-600 dark:text-red-400 hidden" role="alert">Passwords do not match.</p>
            </div>
            <div class="flex-shrink-0 flex justify-end gap-2 px-5 py-4 border-t border-border-light dark:border-border-dark">
                <button type="button" id="cancelChangePassword" class="px-4 py-2 text-sm font-semibold rounded-lg border border-border-light dark:border-border-dark text-text-light dark:text-text-dark hover:bg-gray-50 dark:hover:bg-slate-700">Cancel</button>
                <button type="submit" id="submitChangePassword" class="px-4 py-2 text-sm font-semibold rounded-lg bg-violet-600 hover:bg-violet-700 text-white disabled:opacity-60">Update Password</button>
            </div>
        </form>
    </div>
</div>

<script>
        document.addEventListener('DOMContentLoaded', () => {
            const toast = (msg, type) => { if (typeof window.showToast === 'function') window.showToast(msg, type || 'info'); };
            // Profile data from PHP/Database
            const profileData = <?php echo json_encode($profileData ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

            const updateUI = (data) => {
                if (data.username) document.getElementById('profileName').textContent = data.username;
                if (data.email) document.getElementById('profileEmail').textContent = data.email;
                if (data.username) document.getElementById('profileUsername').textContent = data.username;
                document.getElementById('profileDepartment').textContent = data.department || 'Not specified';
                document.getElementById('profilePhone').textContent = data.phone || 'Not specified';

                // Update role display
                const roleDisplay = data.role === 'admin' ? 'System Administrator' : (data.role ? data.role.charAt(0).toUpperCase() + data.role.slice(1) : 'User');
                document.getElementById('profileRole').textContent = roleDisplay;
            };

            // Initialize with server data
            if (profileData) {
                updateUI(profileData);
            }

            // Edit Profile modal logic
            const editModal = document.getElementById('editProfileModal');
            const btnEdit = document.getElementById('btnEditProfile');
            const closeEdit = document.getElementById('closeEditProfile');
            const cancelEdit = document.getElementById('cancelEditProfile');
            const formEdit = document.getElementById('editProfileForm');
            const submitBtn = document.getElementById('submitEditProfile');

            const openEdit = () => {
                // Load current data into form
                document.getElementById('inputUsername').value = profileData.username || '';
                document.getElementById('inputEmail').value = profileData.email || '';
                document.getElementById('inputDepartment').value = profileData.department || '';
                document.getElementById('inputPhone').value = profileData.phone || '';
                editModal.classList.remove('hidden');
                editModal.classList.add('flex');
                document.getElementById('inputUsername').focus();
            };

            const closeEditFn = () => {
                editModal.classList.add('hidden');
                editModal.classList.remove('flex');
            };

            btnEdit.addEventListener('click', openEdit);
            closeEdit.addEventListener('click', closeEditFn);
            cancelEdit.addEventListener('click', closeEditFn);
            editModal.addEventListener('click', (e) => { if (e.target === editModal) closeEditFn(); });

            formEdit.addEventListener('submit', async (e) => {
                e.preventDefault();

                // Disable button and show loading
                submitBtn.disabled = true;
                submitBtn.querySelector('.submit-text').textContent = 'Saving...';
                submitBtn.querySelector('.loading-icon').classList.remove('hidden');

                const updatedData = {
                    username: document.getElementById('inputUsername').value.trim(),
                    email: document.getElementById('inputEmail').value.trim(),
                    department: document.getElementById('inputDepartment').value.trim(),
                    phone: document.getElementById('inputPhone').value.trim()
                };

                try {
                    const response = await fetch('api/profile.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            action: 'update',
                            ...updatedData
                        })
                    });

                    const result = await response.json();

                    if (result.success) {
                        // Update local data
                        Object.assign(profileData, updatedData);
                        updateUI(profileData);
                        // Keep the shared header's user menu in sync
                        document.querySelectorAll('.lilac-user-email, .lilac-user-panel-head span').forEach(el => { el.textContent = updatedData.email; });
                        closeEditFn();
                        toast('Profile updated', 'success');
                    } else {
                        toast(result.error || 'Failed to update profile', 'error');
                    }
                } catch (error) {
                    toast('Could not update profile: ' + error.message, 'error');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.querySelector('.submit-text').textContent = 'Save Changes';
                    submitBtn.querySelector('.loading-icon').classList.add('hidden');
                }
            });

            // Avatar change functionality
            const avatarBtn = document.getElementById('btnChangeAvatar');
            const avatarInput = document.getElementById('avatarInput');
            const profileAvatar = document.getElementById('profileAvatar');
            
            if (avatarBtn && avatarInput) {
                avatarBtn.addEventListener('click', () => {
                    avatarInput.click();
                });
                
                avatarInput.addEventListener('change', async (e) => {
                    const file = e.target.files[0];
                    if (!file) return;
                    
                    // Validate file type
                    if (!file.type.match('image.*')) {
                        toast('Please select an image file', 'error');
                        avatarInput.value = '';
                        return;
                    }
                    
                    // Validate file size (max 5MB)
                    if (file.size > 5 * 1024 * 1024) {
                        toast('File size must be less than 5MB', 'error');
                        avatarInput.value = '';
                        return;
                    }
                    
                    // Show loading state
                    avatarBtn.disabled = true;
                    avatarBtn.querySelector('span').textContent = 'hourglass_empty';
                    
                    // Create FormData
                    const formData = new FormData();
                    formData.append('profile_picture', file);
                    
                    try {
                        const response = await fetch('api/upload-profile-picture.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        // Check if response is OK
                        if (!response.ok) {
                            throw new Error(`HTTP error! status: ${response.status}`);
                        }
                        
                        const result = await response.json();
                        
                        if (result.success && result.profile_picture_url) {
                            // Cache-bust so the new picture shows immediately everywhere on the page
                            const imageUrl = result.profile_picture_url + (result.profile_picture_url.includes('?') ? '&' : '?') + 't=' + Date.now();
                            document.querySelectorAll('#profileAvatar, .lilac-user-avatar, .sidebar-profile-picture').forEach(img => {
                                img.onerror = () => { img.onerror = null; img.src = result.profile_picture_url; };
                                img.src = imageUrl;
                            });
                            profileData.profile_picture = result.profile_picture_url;
                            toast('Profile picture updated', 'success');
                        } else {
                            toast(result.error || 'Failed to upload profile picture', 'error');
                        }
                    } catch (error) {
                        console.error('Profile picture upload error:', error);
                        toast('Error uploading profile picture: ' + error.message, 'error');
                    } finally {
                        avatarBtn.disabled = false;
                        avatarBtn.querySelector('span').textContent = 'photo_camera';
                        avatarInput.value = ''; // Reset input
                    }
                });
            }

            // Change password modal
            const pwdModal = document.getElementById('changePasswordModal');
            const btnPwd = document.getElementById('btnChangePassword');
            const closePwd = document.getElementById('closeChangePassword');
            const cancelPwd = document.getElementById('cancelChangePassword');
            const formPwd = document.getElementById('changePasswordForm');
            const pwdError = document.getElementById('pwdError');
            const openPwd = () => {
                formPwd.reset();
                pwdError.classList.add('hidden');
                pwdModal.classList.remove('hidden');
                pwdModal.classList.add('flex');
                document.getElementById('currentPassword').focus();
            };
            const closePwdFn = () => { pwdModal.classList.add('hidden'); pwdModal.classList.remove('flex'); formPwd.reset(); };
            btnPwd.addEventListener('click', openPwd);
            closePwd.addEventListener('click', closePwdFn);
            cancelPwd.addEventListener('click', closePwdFn);
            pwdModal.addEventListener('click', (e) => { if (e.target === pwdModal) closePwdFn(); });

            // Escape closes whichever profile modal is open
            document.addEventListener('keydown', (e) => {
                if (e.key !== 'Escape') return;
                if (!pwdModal.classList.contains('hidden')) closePwdFn();
                if (!editModal.classList.contains('hidden')) closeEditFn();
            });
            const clearPwdInputs = (focusCurrent = true) => {
                document.getElementById('currentPassword').value = '';
                document.getElementById('newPassword').value = '';
                document.getElementById('confirmPassword').value = '';
                if (focusCurrent) document.getElementById('currentPassword').focus();
            };

            // toggle visibility helpers
            const bindToggle = (btnId, inputId) => {
                const btn = document.getElementById(btnId);
                const input = document.getElementById(inputId);
                btn.addEventListener('click', () => {
                    const isPwd = input.type === 'password';
                    input.type = isPwd ? 'text' : 'password';
                    btn.querySelector('span').textContent = isPwd ? 'visibility_off' : 'visibility';
                    btn.setAttribute('aria-label', isPwd ? 'Hide password' : 'Show password');
                });
            };
            bindToggle('toggleCurrentPwd', 'currentPassword');
            bindToggle('toggleNewPwd', 'newPassword');
            bindToggle('toggleConfirmPwd', 'confirmPassword');

            formPwd.addEventListener('submit', async (e) => {
                e.preventDefault();
                pwdError.classList.add('hidden');

                const current = document.getElementById('currentPassword').value;
                const next = document.getElementById('newPassword').value;
                const confirmValue = document.getElementById('confirmPassword').value;

                if (next !== confirmValue) {
                    pwdError.textContent = 'Passwords do not match.';
                    pwdError.classList.remove('hidden');
                    clearPwdInputs(false);
                    return;
                }

                if (next.length < 8) {
                    pwdError.textContent = 'Password must be at least 8 characters.';
                    pwdError.classList.remove('hidden');
                    return;
                }

                const submitPwdBtn = document.getElementById('submitChangePassword');
                if (submitPwdBtn) submitPwdBtn.disabled = true;
                try {
                    const response = await fetch('api/profile.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            action: 'change_password',
                            current_password: current,
                            new_password: next
                        })
                    });

                    const result = await response.json();

                    if (result.success) {
                        closePwdFn();
                        toast('Password changed', 'success');
                    } else {
                        pwdError.textContent = result.error || 'Failed to change password';
                        pwdError.classList.remove('hidden');
                        clearPwdInputs(true);
                    }
                } catch (error) {
                    pwdError.textContent = 'Error: ' + error.message;
                    pwdError.classList.remove('hidden');
                } finally {
                    if (submitPwdBtn) submitPwdBtn.disabled = false;
                }
            });

            // MOU/MOA Notification Preference
            const mouNotificationPeriod = document.getElementById('mouNotificationPeriod');
            const mouNotificationCustomDays = document.getElementById('mouNotificationCustomDays');
            const btnSaveNotificationPreference = document.getElementById('btnSaveNotificationPreference');
            const notificationPreferenceStatus = document.getElementById('notificationPreferenceStatus');

            // Load current notification preference
            async function loadNotificationPreference() {
                try {
                    const response = await fetch('api/user-preferences.php?key=mou_notification_period_days');
                    const data = await response.json();
                    
                    if (data.success && data.value) {
                        const days = parseInt(data.value);
                        if (days > 0) {
                            // Check if it matches a preset option
                            const option = Array.from(mouNotificationPeriod.options).find(opt => parseInt(opt.value) === days);
                            if (option) {
                                mouNotificationPeriod.value = days;
                            } else {
                                mouNotificationPeriod.value = 'custom';
                                mouNotificationCustomDays.value = days;
                                mouNotificationCustomDays.classList.remove('hidden');
                            }
                        }
                    }
                } catch (error) {
                    console.error('Error loading notification preference:', error);
                }
            }

            // Handle custom option selection
            if (mouNotificationPeriod) {
                mouNotificationPeriod.addEventListener('change', (e) => {
                    if (e.target.value === 'custom') {
                        mouNotificationCustomDays.classList.remove('hidden');
                        mouNotificationCustomDays.focus();
                    } else {
                        mouNotificationCustomDays.classList.add('hidden');
                        mouNotificationCustomDays.value = '';
                    }
                });
            }

            // Save notification preference
            if (btnSaveNotificationPreference) {
                btnSaveNotificationPreference.addEventListener('click', async () => {
                    let days;
                    
                    if (mouNotificationPeriod.value === 'custom') {
                        days = parseInt(mouNotificationCustomDays.value);
                        if (!days || days < 1 || days > 3650) {
                            notificationPreferenceStatus.textContent = 'Please enter a valid number of days (1-3650)';
                            notificationPreferenceStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            notificationPreferenceStatus.classList.remove('hidden');
                            return;
                        }
                    } else {
                        days = parseInt(mouNotificationPeriod.value);
                    }

                    btnSaveNotificationPreference.disabled = true;
                    btnSaveNotificationPreference.querySelector('span').textContent = 'hourglass_empty';

                    try {
                        const response = await fetch('api/user-preferences.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                key: 'mou_notification_period_days',
                                value: days.toString()
                            })
                        });

                        const result = await response.json();

                        if (result.success) {
                            notificationPreferenceStatus.textContent = '✓ Notification preference saved successfully!';
                            notificationPreferenceStatus.className = 'text-sm mt-2 text-green-600 dark:text-green-400';
                            notificationPreferenceStatus.classList.remove('hidden');
                            
                            // Hide status after 3 seconds
                            setTimeout(() => {
                                notificationPreferenceStatus.classList.add('hidden');
                            }, 3000);
                        } else {
                            notificationPreferenceStatus.textContent = '✗ Error: ' + (result.error || 'Failed to save preference');
                            notificationPreferenceStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            notificationPreferenceStatus.classList.remove('hidden');
                        }
                    } catch (error) {
                        notificationPreferenceStatus.textContent = '✗ Error: ' + error.message;
                        notificationPreferenceStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                        notificationPreferenceStatus.classList.remove('hidden');
                    } finally {
                        btnSaveNotificationPreference.disabled = false;
                        btnSaveNotificationPreference.querySelector('span').textContent = 'save';
                    }
                });
            }

            // Load notification preference on page load
            loadNotificationPreference();

            // Days Before Expiry Date
            const daysBeforeExpiry = document.getElementById('daysBeforeExpiry');
            const btnSaveDaysBeforeExpiry = document.getElementById('btnSaveDaysBeforeExpiry');
            const daysBeforeExpiryStatus = document.getElementById('daysBeforeExpiryStatus');

            // Load days before expiry preference
            async function loadDaysBeforeExpiryPreference() {
                try {
                    const response = await fetch('api/user-preferences.php?key=days_before_expiry');
                    const data = await response.json();
                    
                    if (data.success && data.value) {
                        const days = parseInt(data.value);
                        if (days > 0) {
                            daysBeforeExpiry.value = days;
                        }
                    }
                } catch (error) {
                    console.error('Error loading days before expiry preference:', error);
                }
            }

            // Save days before expiry preference
            if (btnSaveDaysBeforeExpiry && daysBeforeExpiry) {
                const saveDaysBeforeExpiry = async () => {
                    const days = parseInt(daysBeforeExpiry.value);
                    
                    if (!days || days < 1 || days > 3650) {
                        daysBeforeExpiryStatus.textContent = 'Please enter a valid number of days (1-3650)';
                        daysBeforeExpiryStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                        daysBeforeExpiryStatus.classList.remove('hidden');
                        return;
                    }

                    btnSaveDaysBeforeExpiry.disabled = true;
                    btnSaveDaysBeforeExpiry.querySelector('span').textContent = 'hourglass_empty';

                    try {
                        const response = await fetch('api/user-preferences.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                key: 'days_before_expiry',
                                value: days.toString()
                            })
                        });

                        const result = await response.json();

                        if (result.success) {
                            daysBeforeExpiryStatus.textContent = '✓ Days before expiry preference saved successfully!';
                            daysBeforeExpiryStatus.className = 'text-sm mt-2 text-green-600 dark:text-green-400';
                            daysBeforeExpiryStatus.classList.remove('hidden');
                            
                            // Hide status after 3 seconds
                            setTimeout(() => {
                                daysBeforeExpiryStatus.classList.add('hidden');
                            }, 3000);
                        } else {
                            daysBeforeExpiryStatus.textContent = '✗ Error: ' + (result.error || 'Failed to save preference');
                            daysBeforeExpiryStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            daysBeforeExpiryStatus.classList.remove('hidden');
                        }
                    } catch (error) {
                        daysBeforeExpiryStatus.textContent = '✗ Error: ' + error.message;
                        daysBeforeExpiryStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                        daysBeforeExpiryStatus.classList.remove('hidden');
                    } finally {
                        btnSaveDaysBeforeExpiry.disabled = false;
                        btnSaveDaysBeforeExpiry.querySelector('span').textContent = 'save';
                    }
                };

                btnSaveDaysBeforeExpiry.addEventListener('click', saveDaysBeforeExpiry);
                
                // Allow saving with Enter key
                daysBeforeExpiry.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        saveDaysBeforeExpiry();
                    }
                });
            }

            // Load days before expiry preference on page load
            loadDaysBeforeExpiryPreference();

            // All Pages Notifications Toggle
            const notificationsEnabledToggle = document.getElementById('notificationsEnabledToggle');
            const notificationsToggleStatus = document.getElementById('notificationsToggleStatus');

            // Load notifications enabled preference
            async function loadNotificationsEnabledPreference() {
                try {
                    const response = await fetch('api/user-preferences.php?key=notifications_enabled');
                    const data = await response.json();
                    
                    if (data.success && data.value !== null) {
                        const isEnabled = data.value === '1' || data.value === 'true';
                        notificationsEnabledToggle.checked = isEnabled;
                        updateToggleVisualState(notificationsEnabledToggle, isEnabled);
                    } else {
                        // Default to enabled if no preference is set
                        notificationsEnabledToggle.checked = true;
                        updateToggleVisualState(notificationsEnabledToggle, true);
                    }
                } catch (error) {
                    console.error('Error loading notifications enabled preference:', error);
                    // Default to enabled on error
                    notificationsEnabledToggle.checked = true;
                    updateToggleVisualState(notificationsEnabledToggle, true);
                }
            }

            // Update toggle visual state
            function updateToggleVisualState(toggle, isEnabled) {
                document.getElementById('toggleContainer')?.classList.toggle('is-on', !!isEnabled);
            }

            // Save notifications enabled preference
            if (notificationsEnabledToggle) {
                // Update visual state on load
                updateToggleVisualState(notificationsEnabledToggle, notificationsEnabledToggle.checked);
                
                notificationsEnabledToggle.addEventListener('change', async (e) => {
                    const isEnabled = e.target.checked;
                    
                    // Update visual state immediately
                    updateToggleVisualState(e.target, isEnabled);
                    
                    try {
                        const response = await fetch('api/user-preferences.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                key: 'notifications_enabled',
                                value: isEnabled ? '1' : '0'
                            })
                        });

                        const result = await response.json();

                        if (result.success) {
                            notificationsToggleStatus.textContent = isEnabled 
                                ? '✓ Notifications enabled successfully!' 
                                : '✓ Notifications disabled successfully!';
                            notificationsToggleStatus.className = 'text-sm mt-3 text-green-600 dark:text-green-400';
                            notificationsToggleStatus.classList.remove('hidden');
                            
                            // Hide status after 3 seconds
                            setTimeout(() => {
                                notificationsToggleStatus.classList.add('hidden');
                            }, 3000);

                            // Refresh the shared bell so it reflects the new setting right away
                            if (window.areNotificationsEnabled && window.areNotificationsEnabled.reset) window.areNotificationsEnabled.reset();
                            if (typeof window.loadNotifications === 'function') window.loadNotifications();
                        } else {
                            notificationsToggleStatus.textContent = '✗ Error: ' + (result.error || 'Failed to save preference');
                            notificationsToggleStatus.className = 'text-sm mt-3 text-red-600 dark:text-red-400';
                            notificationsToggleStatus.classList.remove('hidden');
                            // Revert toggle on error
                            e.target.checked = !isEnabled;
                            updateToggleVisualState(e.target, !isEnabled);
                        }
                    } catch (error) {
                        notificationsToggleStatus.textContent = '✗ Error: ' + error.message;
                        notificationsToggleStatus.className = 'text-sm mt-3 text-red-600 dark:text-red-400';
                        notificationsToggleStatus.classList.remove('hidden');
                        // Revert toggle on error
                        e.target.checked = !isEnabled;
                        updateToggleVisualState(e.target, !isEnabled);
                    }
                });
            }

            // Load notifications enabled preference on page load
            loadNotificationsEnabledPreference();

            // Notification Sound Toggle
            const notificationSoundToggle = document.getElementById('notificationSoundToggle');
            const notificationSoundStatus = document.getElementById('notificationSoundStatus');
            const soundToggleContainer = document.getElementById('soundToggleContainer');
            const soundToggleKnob = document.getElementById('soundToggleKnob');

            // Update sound toggle visual state
            function updateSoundToggleVisualState(toggle, isEnabled) {
                soundToggleContainer?.classList.toggle('is-on', !!isEnabled);
            }

            // Load notification sound preference on page load
            function loadNotificationSoundPreference() {
                try {
                    // Check if NotificationSound API is available
                    if (window.NotificationSound && typeof window.NotificationSound.isEnabled === 'function') {
                        const isEnabled = window.NotificationSound.isEnabled();
                        if (notificationSoundToggle) {
                            notificationSoundToggle.checked = isEnabled;
                            updateSoundToggleVisualState(notificationSoundToggle, isEnabled);
                        }
                    } else {
                        // Fallback: check localStorage directly
                        const soundEnabled = localStorage.getItem('notification_sound_enabled') !== 'false';
                        if (notificationSoundToggle) {
                            notificationSoundToggle.checked = soundEnabled;
                            updateSoundToggleVisualState(notificationSoundToggle, soundEnabled);
                        }
                    }
                } catch (error) {
                    console.error('Error loading notification sound preference:', error);
                    // Default to enabled on error
                    if (notificationSoundToggle) {
                        notificationSoundToggle.checked = true;
                        updateSoundToggleVisualState(notificationSoundToggle, true);
                    }
                }
            }

            // Save notification sound preference
            if (notificationSoundToggle) {
                // Update visual state on load
                updateSoundToggleVisualState(notificationSoundToggle, notificationSoundToggle.checked);
                
                notificationSoundToggle.addEventListener('change', (e) => {
                    const isEnabled = e.target.checked;
                    
                    // Update visual state immediately
                    updateSoundToggleVisualState(e.target, isEnabled);
                    
                    try {
                        // Use NotificationSound API if available
                        if (window.NotificationSound && typeof window.NotificationSound.setEnabled === 'function') {
                            window.NotificationSound.setEnabled(isEnabled);
                        } else {
                            // Fallback: use localStorage directly
                            localStorage.setItem('notification_sound_enabled', isEnabled ? 'true' : 'false');
                        }

                        // Show success message
                        if (notificationSoundStatus) {
                            notificationSoundStatus.textContent = isEnabled 
                                ? '✓ Notification sounds enabled successfully!' 
                                : '✓ Notification sounds disabled successfully!';
                            notificationSoundStatus.className = 'text-sm mt-3 text-green-600 dark:text-green-400';
                            notificationSoundStatus.classList.remove('hidden');
                            
                            // Hide status after 3 seconds
                            setTimeout(() => {
                                notificationSoundStatus.classList.add('hidden');
                            }, 3000);
                        }
                    } catch (error) {
                        console.error('Error saving notification sound preference:', error);
                        if (notificationSoundStatus) {
                            notificationSoundStatus.textContent = '✗ Error: ' + error.message;
                            notificationSoundStatus.className = 'text-sm mt-3 text-red-600 dark:text-red-400';
                            notificationSoundStatus.classList.remove('hidden');
                        }
                        // Revert toggle on error
                        e.target.checked = !isEnabled;
                        updateSoundToggleVisualState(e.target, !isEnabled);
                    }
                });
            }

            // Load notification sound preference on page load
            loadNotificationSoundPreference();

            // Sound Selection Dropdown
            const notificationSoundSelect = document.getElementById('notificationSoundSelect');
            const btnTestSound = document.getElementById('btnTestSound');
            const soundSelectStatus = document.getElementById('soundSelectStatus');

            // Load audio files from API and populate dropdown
            async function loadAudioFiles() {
                try {
                    const response = await fetch('api/list-audio-files.php');
                    const data = await response.json();
                    
                    if (data.success && data.files && data.files.length > 0) {
                        // Clear existing options
                        if (notificationSoundSelect) {
                            notificationSoundSelect.innerHTML = '';
                            
                            // Add options for each audio file
                            data.files.forEach((file, index) => {
                                const option = document.createElement('option');
                                option.value = file.path;
                                option.textContent = `Sound ${index + 1}`;
                                notificationSoundSelect.appendChild(option);
                            });
                            
                            // After populating, load the saved preference
                            loadSoundSelectionPreference();
                        }
                    } else {
                        // No audio files found
                        if (notificationSoundSelect) {
                            notificationSoundSelect.innerHTML = '<option value="">No audio files found</option>';
                        }
                    }
                } catch (error) {
                    console.error('Error loading audio files:', error);
                    if (notificationSoundSelect) {
                        notificationSoundSelect.innerHTML = '<option value="">Error loading sounds</option>';
                    }
                }
            }

            // Load selected sound preference
            function loadSoundSelectionPreference() {
                try {
                    const savedSound = localStorage.getItem('notification_sound_file');
                    if (notificationSoundSelect && notificationSoundSelect.options.length > 0) {
                        if (savedSound) {
                            // Check if the saved sound exists in the options
                            const optionExists = Array.from(notificationSoundSelect.options).some(opt => opt.value === savedSound);
                            if (optionExists) {
                                notificationSoundSelect.value = savedSound;
                            } else {
                                // If saved sound doesn't exist in options, use first available sound
                                if (notificationSoundSelect.options.length > 0 && notificationSoundSelect.options[0].value) {
                                    const firstSound = notificationSoundSelect.options[0].value;
                                    notificationSoundSelect.value = firstSound;
                                    localStorage.setItem('notification_sound_file', firstSound);
                                }
                            }
                        } else {
                            // No preference saved, use first available sound
                            if (notificationSoundSelect.options.length > 0 && notificationSoundSelect.options[0].value) {
                                const firstSound = notificationSoundSelect.options[0].value;
                                notificationSoundSelect.value = firstSound;
                                localStorage.setItem('notification_sound_file', firstSound);
                            }
                        }
                    }
                } catch (error) {
                    console.error('Error loading sound selection preference:', error);
                }
            }

            // Save sound selection preference
            if (notificationSoundSelect) {
                notificationSoundSelect.addEventListener('change', (e) => {
                    const selectedSound = e.target.value;
                    
                    try {
                        // Save to localStorage
                        localStorage.setItem('notification_sound_file', selectedSound);
                        
                        // Update NotificationSound system if available
                        if (window.NotificationSound && typeof window.NotificationSound.setSoundFile === 'function') {
                            window.NotificationSound.setSoundFile(selectedSound);
                        }

                        // Show success message
                        if (soundSelectStatus) {
                            soundSelectStatus.textContent = '✓ Sound selection saved successfully!';
                            soundSelectStatus.className = 'text-sm mt-2 text-green-600 dark:text-green-400';
                            soundSelectStatus.classList.remove('hidden');
                            
                            // Hide status after 3 seconds
                            setTimeout(() => {
                                soundSelectStatus.classList.add('hidden');
                            }, 3000);
                        }
                    } catch (error) {
                        console.error('Error saving sound selection:', error);
                        if (soundSelectStatus) {
                            soundSelectStatus.textContent = '✗ Error: ' + error.message;
                            soundSelectStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            soundSelectStatus.classList.remove('hidden');
                        }
                    }
                });
            }

            // Test sound button
            if (btnTestSound) {
                btnTestSound.addEventListener('click', async () => {
                    const selectedSound = notificationSoundSelect && notificationSoundSelect.value 
                        ? notificationSoundSelect.value 
                        : (notificationSoundSelect && notificationSoundSelect.options.length > 0 && notificationSoundSelect.options[0].value
                            ? notificationSoundSelect.options[0].value
                            : '');
                    
                    if (!selectedSound) {
                        if (soundSelectStatus) {
                            soundSelectStatus.textContent = '✗ Error: No sound file selected or available';
                            soundSelectStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            soundSelectStatus.classList.remove('hidden');
                            setTimeout(() => {
                                soundSelectStatus.classList.add('hidden');
                            }, 3000);
                        }
                        return;
                    }
                    
                    try {
                        // Try to unlock audio first if NotificationSound API is available
                        if (window.NotificationSound && typeof window.NotificationSound.unlock === 'function') {
                            try {
                                await window.NotificationSound.unlock();
                            } catch (unlockError) {
                                /* audio unlock is best-effort */
                            }
                        }
                        
                        // Create a temporary audio element to test the sound
                        const testAudio = new Audio(selectedSound);
                        testAudio.volume = 0.5;
                        
                        testAudio.addEventListener('error', (e) => {
                            if (soundSelectStatus) {
                                soundSelectStatus.textContent = '✗ Error: Sound file not found or cannot be played. Please check if the file exists at: ' + selectedSound;
                                soundSelectStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                                soundSelectStatus.classList.remove('hidden');
                                setTimeout(() => {
                                    soundSelectStatus.classList.add('hidden');
                                }, 5000);
                            }
                        });
                        
                        testAudio.addEventListener('ended', () => {
                            if (soundSelectStatus) {
                                soundSelectStatus.textContent = '✓ Sound played successfully!';
                                soundSelectStatus.className = 'text-sm mt-2 text-green-600 dark:text-green-400';
                                soundSelectStatus.classList.remove('hidden');
                                setTimeout(() => {
                                    soundSelectStatus.classList.add('hidden');
                                }, 2000);
                            }
                        });
                        
                        // Play the sound
                        testAudio.play().catch(error => {
                            console.error('Error playing test sound:', error);
                            let errorMessage = '✗ Error: Could not play sound. ';
                            
                            if (error.name === 'NotAllowedError') {
                                errorMessage += 'Browser blocked audio playback. ';
                                errorMessage += 'To fix: Click the lock/info icon (🔒) in your browser\'s address bar → Set "Sound" or "Autoplay" to "Allow" → Refresh page.';
                            } else if (error.name === 'NotSupportedError') {
                                errorMessage += 'Sound file format not supported or file not found.';
                            } else {
                                errorMessage += 'Please check browser audio permissions and ensure the sound file exists.';
                            }
                            
                            if (soundSelectStatus) {
                                soundSelectStatus.textContent = errorMessage;
                                soundSelectStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                                soundSelectStatus.classList.remove('hidden');
                                setTimeout(() => {
                                    soundSelectStatus.classList.add('hidden');
                                }, 8000); // Show longer for permission errors with instructions
                            }
                        });
                    } catch (error) {
                        console.error('Error testing sound:', error);
                        if (soundSelectStatus) {
                            soundSelectStatus.textContent = '✗ Error: ' + error.message;
                            soundSelectStatus.className = 'text-sm mt-2 text-red-600 dark:text-red-400';
                            soundSelectStatus.classList.remove('hidden');
                        }
                    }
                });
            }

            // Load audio files and sound selection preference on page load
            loadAudioFiles();
        });
    </script>
</body>
</html>
