/**
 * LILAC app shell behaviour — loaded on every signed-in page by includes/app-head.php.
 *
 *  - Sidebar collapse (desktop rail) + off-canvas drawer (< 1024px), state in localStorage
 *  - Theme toggle (localStorage 'theme'); fires a 'lilac:themechange' event
 *  - Header popovers (notifications, user menu): one open at a time, Esc / outside click closes
 *  - Notification center: bell badge, dropdown, "View all" dialog, MOU renewal actions
 *
 * Globals kept for existing page code: loadNotifications, updateNotificationBadge,
 * markNotificationAsRead, confirmMouRenewal, showAllNotificationsModal.
 */
(function () {
    'use strict';
    if (window.LilacShell) return;

    var root = document.documentElement;
    var COLLAPSE_KEY = 'sidebarCollapsed';
    var mqDrawer = window.matchMedia('(max-width: 1023px)');

    function $(id) { return document.getElementById(id); }
    function lilacUrl(path) { return (document.documentElement.getAttribute('data-lilac-base') || '') + path; }
    function esc(text) { return window.LilacUI ? window.LilacUI.escapeHtml(text) : String(text == null ? '' : text); }
    function toast(msg, type) { if (window.showToast) window.showToast(msg, type); }

    /* ============================================================ Sidebar */
    function setCollapsed(collapsed, persist) {
        root.classList.toggle('lilac-collapsed', collapsed);
        var app = $('app-container');
        if (app) app.classList.toggle('sidebar-collapsed', collapsed); // legacy hook for page CSS
        var btn = $('sidebar-toggle');
        if (btn) {
            var label = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
            btn.setAttribute('aria-label', label);
            btn.title = label;
            btn.setAttribute('aria-expanded', String(!collapsed));
        }
        if (persist) { try { localStorage.setItem(COLLAPSE_KEY, collapsed ? 'true' : 'false'); } catch (_) {} }
        // Charts and grids that size themselves on resize need a nudge after the width animation.
        setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 280);
    }

    function setDrawer(open) {
        root.classList.toggle('lilac-nav-open', open);
        var openBtn = document.querySelector('[data-lilac-open-nav]');
        if (openBtn) openBtn.setAttribute('aria-expanded', String(open));
        if (open) {
            var first = document.querySelector('#app-sidebar .sidebar-nav-link');
            if (first) first.focus();
        }
    }

    function initSidebar() {
        setCollapsed(root.classList.contains('lilac-collapsed'), false);
        var toggle = $('sidebar-toggle');
        if (toggle) toggle.addEventListener('click', function () {
            setCollapsed(!root.classList.contains('lilac-collapsed'), true);
        });
        document.addEventListener('click', function (e) {
            if (e.target.closest('[data-lilac-open-nav]')) { setDrawer(true); return; }
            if (e.target.closest('[data-lilac-close-nav]')) { setDrawer(false); return; }
            if (mqDrawer.matches && e.target.closest('#app-sidebar a')) setDrawer(false);
        });
        mqDrawer.addEventListener('change', function () { setDrawer(false); });

        // Tooltip labels on the collapsed rail
        var tip = null;
        function hideTip() { if (tip) tip.classList.remove('is-visible'); }
        document.addEventListener('mouseover', function (e) {
            var link = e.target.closest('#app-sidebar .sidebar-nav-link, #app-sidebar #sidebar-toggle');
            if (!link || !root.classList.contains('lilac-collapsed') || mqDrawer.matches) { hideTip(); return; }
            if (!tip) { tip = document.createElement('div'); tip.className = 'lilac-rail-tip'; tip.setAttribute('role', 'tooltip'); document.body.appendChild(tip); }
            var r = link.getBoundingClientRect();
            tip.textContent = link.dataset.label || link.getAttribute('aria-label') || '';
            tip.style.left = (r.right + 10) + 'px';
            tip.style.top = (r.top + r.height / 2 - 15) + 'px';
            tip.classList.add('is-visible');
        });
        document.addEventListener('scroll', hideTip, true);
    }

    /* ============================================================ Theme */
    function applyTheme(dark, persist) {
        root.classList.toggle('dark', dark);
        root.classList.toggle('light', !dark);
        if (persist) { try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (_) {} }
        window.dispatchEvent(new CustomEvent('lilac:themechange', { detail: { dark: dark } }));
    }

    function initTheme() {
        var btn = $('theme-toggle');
        if (!btn || btn.dataset.lilacBound) return;
        btn.dataset.lilacBound = '1';
        btn.addEventListener('click', function () {
            // Kill transitions for one frame so every surface switches colour together.
            root.classList.add('lilac-no-transitions');
            applyTheme(!root.classList.contains('dark'), true);
            requestAnimationFrame(function () { requestAnimationFrame(function () { root.classList.remove('lilac-no-transitions'); }); });
        });
        // Follow the OS only when the user never picked a theme.
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
            var saved = null; try { saved = localStorage.getItem('theme'); } catch (_) {}
            if (!saved) applyTheme(e.matches, false);
        });
    }

    /* ============================================================ Popovers */
    var openPopover = null;
    function closePopover() {
        if (!openPopover) return;
        openPopover.panel.classList.remove('is-open');
        openPopover.btn.setAttribute('aria-expanded', 'false');
        openPopover = null;
    }
    function togglePopover(btn, panel, onOpen) {
        if (openPopover && openPopover.panel === panel) { closePopover(); return; }
        closePopover();
        panel.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
        openPopover = { btn: btn, panel: panel };
        if (onOpen) onOpen();
    }
    function bindPopover(btnId, panelId, onOpen) {
        var btn = $(btnId), panel = $(panelId);
        if (!btn || !panel) return;
        btn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); togglePopover(btn, panel, onOpen); });
    }
    function initPopovers() {
        bindPopover('userMenuBtn', 'userMenu');
        document.addEventListener('click', function (e) {
            if (openPopover && !openPopover.panel.contains(e.target) && !openPopover.btn.contains(e.target)) closePopover();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (openPopover) { var b = openPopover.btn; closePopover(); b.focus(); return; }
            if (root.classList.contains('lilac-nav-open')) setDrawer(false);
        });
    }

    /* ============================================================ Notifications */
    var Notif = (function () {
        var items = [];
        var allItems = [];
        var filter = 'all';
        var loading = null;

        var ICONS = {
            mou_expiring: ['schedule', '#d97706'], mou_expiring_soon: ['schedule', '#d97706'],
            mou_expired: ['warning', '#dc2626'],
            event_upcoming: ['event', '#2563eb'], event_today: ['today', '#16a34a'],
            schedule_upcoming: ['calendar_month', '#2563eb'], schedule_today: ['today', '#16a34a'],
            award: ['emoji_events', '#7c3aed'], system: ['info', '#64748b']
        };

        function timeAgo(dateString) {
            var date = new Date(String(dateString).replace(' ', 'T'));
            if (isNaN(date)) return '';
            var s = Math.floor((Date.now() - date.getTime()) / 1000);
            if (s < 60) return 'Just now';
            if (s < 3600) return Math.floor(s / 60) + 'm ago';
            if (s < 86400) return Math.floor(s / 3600) + 'h ago';
            if (s < 604800) return Math.floor(s / 86400) + 'd ago';
            return date.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        }

        function urlFor(n) {
            if (!n || !n.related_type || !n.related_id) return '';
            var id = encodeURIComponent(n.related_id);
            if (n.related_type === 'mou_moa') return lilacUrl('mou-moa.php?entry=' + id);
            if (n.related_type === 'event') return lilacUrl('events-activities.php?event=' + id);
            if (n.related_type === 'schedule') return lilacUrl('scheduler.php');
            return '';
        }

        function isRead(n) { return n.is_read === true || n.is_read === 1 || n.is_read === '1'; }
        function isConfirmed(n) { return n.is_confirmed === true || n.is_confirmed === 1 || n.is_confirmed === '1'; }

        function render(n) {
            var icon = ICONS[n.type] || ['notifications', '#64748b'];
            var url = urlFor(n);
            var isMou = n.related_type === 'mou_moa';
            var pending = isMou && !isConfirmed(n);
            var extra = '';
            if (pending) {
                extra = '<div class="lilac-notif-actions">'
                    + '<button type="button" class="lilac-chip-btn lilac-chip-btn--ok" data-renew="renewed" data-id="' + Number(n.id) + '" data-entry="' + Number(n.related_id) + '"><span class="material-symbols-outlined">check_circle</span>Renewed</button>'
                    + '<button type="button" class="lilac-chip-btn lilac-chip-btn--no" data-renew="not_renewed" data-id="' + Number(n.id) + '" data-entry="' + Number(n.related_id) + '"><span class="material-symbols-outlined">cancel</span>Not renewed</button>'
                    + '</div>';
            } else if (isMou && isConfirmed(n)) {
                var renewed = n.mou_renewal_status === 'renewed';
                extra = '<span class="lilac-notif-status" style="color:' + (renewed ? '#16a34a' : '#dc2626') + '"><span class="material-symbols-outlined" style="font-size:1rem">' + (renewed ? 'check_circle' : 'cancel') + '</span>' + (renewed ? 'Renewed' : 'Not renewed') + '</span>';
            }
            var linkAttrs = (!pending) ? ' role="button" tabindex="0" data-open="' + esc(url) + '"' : '';
            return '<div class="lilac-notif-item' + (!pending ? ' is-link' : '') + (isRead(n) ? ' is-read' : '') + '" data-notification-id="' + Number(n.id) + '"' + linkAttrs + '>'
                + '<div class="lilac-notif-icon" style="background:' + icon[1] + '"><span class="material-symbols-outlined">' + icon[0] + '</span></div>'
                + '<div class="lilac-notif-body">'
                +   '<p class="lilac-notif-title">' + esc(n.title) + '</p>'
                +   '<p class="lilac-notif-msg">' + esc(n.message) + '</p>'
                +   '<p class="lilac-notif-time">' + esc(timeAgo(n.created_at)) + '</p>'
                +   extra
                + '</div>'
                + (!isRead(n) ? '<span class="lilac-notif-dot" aria-label="Unread"></span>' : '')
                + '</div>';
        }

        function sortNewest(list) {
            return list.slice().sort(function (a, b) { return new Date(String(b.created_at).replace(' ', 'T')) - new Date(String(a.created_at).replace(' ', 'T')); });
        }

        function setBadge(count) {
            var badge = $('notificationBadge');
            if (!badge) return;
            if (count > 0) { badge.textContent = count > 99 ? '99+' : String(count); badge.hidden = false; badge.classList.remove('hidden'); }
            else { badge.hidden = true; }
            var btn = $('notificationBtn');
            if (btn) btn.setAttribute('aria-label', count > 0 ? 'Notifications (' + count + ' unread)' : 'Notifications');
        }

        function paintDropdown() {
            var list = $('notificationList'), empty = $('noNotifications'), markAll = $('markAllReadBtn');
            if (!list) return;
            var unread = items.filter(function (n) { return !isRead(n); }).length;
            if (markAll) markAll.disabled = unread === 0;
            if (!items.length) { list.innerHTML = ''; if (empty) empty.hidden = false; return; }
            if (empty) empty.hidden = true;
            list.innerHTML = items.slice(0, 20).map(render).join('');
        }

        async function fetchJson(url, opts) {
            var r = await fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, opts || {}));
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }

        async function load() {
            if (loading) return loading;
            loading = (async function () {
                try {
                    var enabled = await window.areNotificationsEnabled();
                    if (!enabled) { items = []; setBadge(0); paintDropdown(); return; }
                    var previous = items;
                    var data = await fetchJson(lilacUrl('api/notifications.php'));
                    items = sortNewest(Array.isArray(data.notifications) ? data.notifications : []);
                    setBadge(items.filter(function (n) { return !isRead(n); }).length);
                    paintDropdown();
                    if (window.processNotificationsForBars) window.processNotificationsForBars(items, previous);
                    var fresh = previous.length ? items.filter(function (n) { return !previous.some(function (p) { return p.id === n.id; }); }) : items;
                    if (window.NotificationSound && window.NotificationSound.checkAndPlay) window.NotificationSound.checkAndPlay(fresh);
                } catch (e) {
                    console.warn('Notifications unavailable:', e.message);
                } finally {
                    loading = null;
                }
            })();
            return loading;
        }

        async function markRead(id) {
            id = Number(id);
            try {
                var data = await fetchJson(lilacUrl('api/notifications.php?id=') + id, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'mark_read' }) });
                if (!data.success) return false;
                [items, allItems].forEach(function (list) { list.forEach(function (n) { if (Number(n.id) === id) n.is_read = 1; }); });
                setBadge(items.filter(function (n) { return !isRead(n); }).length);
                paintDropdown();
                paintDialog();
                return true;
            } catch (e) { return false; }
        }

        async function markAllRead() {
            try {
                var data = await fetchJson(lilacUrl('api/notifications.php'), { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'mark_all_read' }) });
                if (!data.success) throw new Error('failed');
                [items, allItems].forEach(function (list) { list.forEach(function (n) { n.is_read = 1; }); });
                setBadge(0); paintDropdown(); paintDialog();
            } catch (e) { toast('Could not mark notifications as read.', 'error'); }
        }

        async function confirmRenewal(notificationId, status, entryId) {
            if (status === 'renewed') { window.openMouRenewalFlow(notificationId, entryId); return; }
            try {
                var data = await fetchJson(lilacUrl('api/notifications.php'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'confirm_mou_renewal', notification_id: Number(notificationId), renewal_status: status }) });
                if (!data.success) throw new Error(data.error || 'failed');
                toast('Marked as not renewed.', 'success');
                await load();
                if (dialogOpen()) await loadDialog();
            } catch (e) { toast('Could not update the renewal status. Please try again.', 'error'); }
        }

        // ---- "View all" dialog
        function dialog() { return $('allNotificationsModal'); }
        function dialogOpen() { var d = dialog(); return d && d.classList.contains('is-open'); }
        function ensureDialog() {
            if (dialog()) return dialog();
            var wrap = document.createElement('div');
            wrap.id = 'allNotificationsModal';
            wrap.className = 'lilac-dialog-backdrop';
            wrap.innerHTML =
                '<div class="lilac-dialog" role="dialog" aria-modal="true" aria-labelledby="allNotifTitle">'
                + '<div class="lilac-dialog-head"><div><h2 id="allNotifTitle">All notifications</h2><p>MOU/MOA expiries, events and schedules</p></div>'
                + '<button type="button" class="lilac-icon-btn" data-close aria-label="Close"><span class="material-symbols-outlined">close</span></button></div>'
                + '<div class="lilac-tabs" role="tablist">'
                +   '<button type="button" class="lilac-tab" role="tab" data-filter="all" aria-selected="true">All</button>'
                +   '<button type="button" class="lilac-tab" role="tab" data-filter="unread" aria-selected="false">Unread</button>'
                +   '<button type="button" class="lilac-tab" role="tab" data-filter="critical" aria-selected="false">Critical</button>'
                + '</div>'
                + '<div class="lilac-dialog-body" id="allNotificationsList"></div>'
                + '<div class="lilac-dialog-foot"><span><span id="notificationsCount">0</span> notifications</span>'
                + '<div style="display:flex;gap:.5rem"><button type="button" class="lilac-btn" data-markall>Mark all read</button><button type="button" class="lilac-btn" data-close>Close</button></div></div>'
                + '</div>';
            document.body.appendChild(wrap);
            wrap.addEventListener('click', function (e) {
                if (e.target === wrap || e.target.closest('[data-close]')) { closeDialog(); return; }
                var tab = e.target.closest('[data-filter]');
                if (tab) {
                    filter = tab.dataset.filter;
                    wrap.querySelectorAll('[data-filter]').forEach(function (t) { t.setAttribute('aria-selected', String(t === tab)); });
                    paintDialog();
                    return;
                }
                if (e.target.closest('[data-markall]')) markAllRead();
            });
            wrap.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); closeDialog(); } });
            bindListActions(wrap);
            return wrap;
        }
        function paintDialog() {
            var list = $('allNotificationsList');
            if (!list) return;
            var shown = allItems.filter(function (n) {
                if (filter === 'unread') return !isRead(n);
                if (filter === 'critical') return n.type === 'mou_expired' || ((n.type === 'mou_expiring_soon' || n.type === 'mou_expiring') && n.mou_days_until_expiry !== undefined && Number(n.mou_days_until_expiry) <= 3);
                return true;
            });
            var count = $('notificationsCount');
            if (count) count.textContent = String(shown.length);
            list.innerHTML = shown.length ? shown.map(render).join('')
                : '<div class="lilac-empty"><span class="material-symbols-outlined">notifications_off</span>' + (filter === 'all' ? 'No notifications yet' : 'Nothing here') + '</div>';
        }
        async function loadDialog() {
            var list = $('allNotificationsList');
            if (list && !allItems.length) list.innerHTML = '<div class="lilac-empty">Loading…</div>';
            try {
                var data = await fetchJson(lilacUrl('api/notifications.php'));
                allItems = sortNewest(Array.isArray(data.notifications) ? data.notifications : []);
                paintDialog();
            } catch (e) {
                if (list) list.innerHTML = '<div class="lilac-empty"><span class="material-symbols-outlined">error</span>Couldn’t load notifications.</div>';
            }
        }
        function openDialog() {
            closePopover();
            var d = ensureDialog();
            d.classList.add('is-open');
            var close = d.querySelector('[data-close]');
            if (close) close.focus();
            loadDialog();
        }
        function closeDialog() {
            var d = dialog();
            if (d) d.classList.remove('is-open');
            var bell = $('notificationBtn');
            if (bell) bell.focus();
        }

        // ---- Shared click handling for both lists
        function bindListActions(container) {
            container.addEventListener('click', async function (e) {
                var renew = e.target.closest('[data-renew]');
                if (renew) { e.stopPropagation(); confirmRenewal(renew.dataset.id, renew.dataset.renew, renew.dataset.entry); return; }
                var item = e.target.closest('.lilac-notif-item.is-link');
                if (!item) return;
                await markRead(item.dataset.notificationId);
                var url = item.dataset.open;
                if (url) window.location.href = url;
            });
            container.addEventListener('keydown', function (e) {
                if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('is-link')) { e.preventDefault(); e.target.click(); }
            });
        }

        function init() {
            var btn = $('notificationBtn'), panel = $('notificationDropdown');
            if (!btn || !panel || btn.dataset.lilacBound) return;
            btn.dataset.lilacBound = '1';
            btn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); togglePopover(btn, panel, load); });
            var list = $('notificationList');
            if (list) bindListActions(list);
            var markAll = $('markAllReadBtn');
            if (markAll) markAll.addEventListener('click', function (e) { e.preventDefault(); markAllRead(); });
            var viewAll = $('viewAllNotifications');
            if (viewAll) viewAll.addEventListener('click', function (e) { e.preventDefault(); openDialog(); });

            // Server-side generation of due notifications, then load. Poll only while the tab is visible.
            fetch(lilacUrl('api/notifications.php?action=check'), { credentials: 'same-origin' }).catch(function () {}).then(load);
            var last = Date.now();
            setInterval(function () { if (!document.hidden) { last = Date.now(); load(); } }, 60000);
            document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - last > 30000) { last = Date.now(); load(); } });
        }

        return { init: init, load: load, markRead: markRead, markAllRead: markAllRead, confirmRenewal: confirmRenewal, openDialog: openDialog };
    })();

    /* ============================================================ Boot */
    function boot() {
        initSidebar();
        initTheme();
        initPopovers();
        Notif.init();
        // Re-enable transitions after first paint (avoids animating the restored state).
        requestAnimationFrame(function () { root.classList.remove('lilac-no-transitions'); });
    }

    window.LilacShell = { setCollapsed: setCollapsed, applyTheme: applyTheme, notifications: Notif };
    window.loadNotifications = Notif.load;
    window.updateNotificationBadge = Notif.load;
    window.markNotificationAsRead = Notif.markRead;
    window.confirmMouRenewal = Notif.confirmRenewal;
    window.showAllNotificationsModal = Notif.openDialog;

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
