/**
 * LILAC UI kit — toasts, confirm/prompt dialogs and a few shared helpers.
 * Loaded on every page by includes/app-head.php (safe to load twice).
 *
 * Public API (unchanged names, so existing page code keeps working):
 *   showToast(message, type = 'info', duration = 4000)   type: success | error | warning | info
 *   showSuccess / showError / showWarning / showInfo(message, duration)
 *   await showConfirm(message, title, confirmText, cancelText, { danger })  -> boolean
 *   await showPrompt(message, title, defaultValue, placeholder)           -> string | null
 *   escapeHtml(text)
 *   await areNotificationsEnabled()                                       (cached per page load)
 *   openMouRenewalFlow(notificationId, entryId)
 *
 * window.alert() becomes a non-blocking toast. window.confirm() and
 * window.prompt() stay NATIVE on purpose: replacing them with Promise-returning
 * functions made every `if (confirm(...))` truthy and silently skipped
 * delete confirmations.
 */
(function () {
    if (window.LilacUI) return;

    function lilacUrl(path) { return (document.documentElement.getAttribute('data-lilac-base') || '') + path; }

    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /* ---------------- Toasts ---------------- */
    var TOAST_STYLE = {
        success: { icon: 'check_circle', color: '#16a34a' },
        error:   { icon: 'error',        color: '#dc2626' },
        warning: { icon: 'warning',      color: '#d97706' },
        info:    { icon: 'info',         color: '#2563eb' }
    };

    function toastHost() {
        var host = document.getElementById('lilac-toasts');
        if (!host) {
            host = document.createElement('div');
            host.id = 'lilac-toasts';
            host.setAttribute('aria-live', 'polite');
            host.style.cssText = 'position:fixed;top:1rem;right:1rem;z-index:10060;display:flex;flex-direction:column;gap:.5rem;width:min(24rem,calc(100vw - 2rem));pointer-events:none;';
            (document.body || document.documentElement).appendChild(host);
        }
        return host;
    }

    function showToast(message, type, duration) {
        type = TOAST_STYLE[type] ? type : 'info';
        duration = typeof duration === 'number' ? duration : (type === 'error' ? 6000 : 4000);
        var style = TOAST_STYLE[type];
        var el = document.createElement('div');
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.style.cssText = 'pointer-events:auto;display:flex;align-items:flex-start;gap:.625rem;padding:.75rem .875rem;border-radius:.875rem;'
            + 'background:var(--lilac-surface,#fff);color:var(--lilac-text,#1e293b);border:1px solid var(--lilac-border,#e2e8f0);'
            + 'border-left:4px solid ' + style.color + ';box-shadow:0 12px 32px -8px rgba(15,23,42,.25);font-size:.875rem;line-height:1.4;'
            + 'opacity:0;transform:translateY(-6px);transition:opacity .18s ease,transform .18s ease;';
        el.innerHTML = '<span class="material-symbols-outlined" style="color:' + style.color + ';font-size:1.25rem;flex-shrink:0">' + style.icon + '</span>'
            + '<div style="flex:1;min-width:0;overflow-wrap:anywhere;font-weight:500">' + escapeHtml(message) + '</div>'
            + '<button type="button" aria-label="Dismiss" style="border:0;background:none;color:inherit;opacity:.55;cursor:pointer;padding:0;line-height:0">'
            + '<span class="material-symbols-outlined" style="font-size:1.125rem">close</span></button>';
        var remove = function () {
            el.style.opacity = '0'; el.style.transform = 'translateY(-6px)';
            setTimeout(function () { el.remove(); }, 200);
        };
        el.querySelector('button').addEventListener('click', remove);
        toastHost().appendChild(el);
        requestAnimationFrame(function () { el.style.opacity = '1'; el.style.transform = 'none'; });
        if (duration > 0) setTimeout(remove, duration);
        return el;
    }

    /* ---------------- Dialogs ---------------- */
    function openDialog(opts) {
        return new Promise(function (resolve) {
            var previousFocus = document.activeElement;
            var backdrop = document.createElement('div');
            backdrop.className = 'lilac-dialog-backdrop';
            backdrop.style.zIndex = '10070';
            var danger = !!opts.danger;
            backdrop.innerHTML =
                '<div class="lilac-dialog" role="alertdialog" aria-modal="true" style="max-width:28rem">' +
                    '<div style="padding:1.25rem 1.25rem .5rem">' +
                        '<h2 style="margin:0 0 .5rem;font-size:1.0625rem;font-weight:700;color:var(--lilac-text)">' + escapeHtml(opts.title) + '</h2>' +
                        '<p style="margin:0;font-size:.875rem;color:var(--lilac-muted);white-space:pre-line">' + escapeHtml(opts.message) + '</p>' +
                        (opts.input ? '<input type="text" class="lilac-dialog-input" style="margin-top:1rem;width:100%;box-sizing:border-box;padding:.625rem .75rem;border-radius:.625rem;border:1px solid var(--lilac-border);background:var(--lilac-page);color:var(--lilac-text);font:inherit;font-size:.875rem">' : '') +
                    '</div>' +
                    '<div style="display:flex;justify-content:flex-end;gap:.5rem;padding:1rem 1.25rem 1.25rem">' +
                        (opts.cancelText !== null ? '<button type="button" class="lilac-btn" data-act="cancel">' + escapeHtml(opts.cancelText || 'Cancel') + '</button>' : '') +
                        '<button type="button" class="lilac-btn" data-act="ok" style="border-color:transparent;color:#fff;background:' + (danger ? '#dc2626' : '#7c3aed') + '">' + escapeHtml(opts.confirmText || 'OK') + '</button>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(backdrop);
            var input = backdrop.querySelector('.lilac-dialog-input');
            if (input) { input.value = opts.defaultValue || ''; input.placeholder = opts.placeholder || ''; }

            function close(result) {
                document.removeEventListener('keydown', onKey, true);
                backdrop.classList.remove('is-open');
                setTimeout(function () { backdrop.remove(); }, 200);
                if (previousFocus && previousFocus.focus) { try { previousFocus.focus(); } catch (_) {} }
                resolve(result);
            }
            function onKey(e) {
                if (e.key === 'Escape') { e.stopPropagation(); close(opts.input ? null : false); }
                else if (e.key === 'Enter' && (input ? document.activeElement === input : true)) { e.preventDefault(); close(opts.input ? input.value : true); }
            }
            backdrop.addEventListener('click', function (e) {
                var act = e.target.closest('[data-act]');
                if (e.target === backdrop || (act && act.dataset.act === 'cancel')) close(opts.input ? null : false);
                else if (act && act.dataset.act === 'ok') close(opts.input ? input.value : true);
            });
            document.addEventListener('keydown', onKey, true);
            requestAnimationFrame(function () {
                backdrop.classList.add('is-open');
                (input || backdrop.querySelector('[data-act="ok"]')).focus();
            });
        });
    }

    function showConfirm(message, title, confirmText, cancelText, options) {
        var danger = options && options.danger;
        if (danger === undefined) danger = /delete|remove|permanent|discard/i.test((confirmText || '') + ' ' + (title || ''));
        return openDialog({ message: message, title: title || 'Please confirm', confirmText: confirmText || 'Confirm', cancelText: cancelText || 'Cancel', danger: danger });
    }

    function showPrompt(message, title, defaultValue, placeholder) {
        return openDialog({ message: message, title: title || 'Input', confirmText: 'OK', cancelText: 'Cancel', input: true, defaultValue: defaultValue, placeholder: placeholder });
    }

    /* ---------------- Preferences ---------------- */
    var notifEnabledPromise = null;
    function areNotificationsEnabled() {
        if (!notifEnabledPromise) {
            notifEnabledPromise = fetch(lilacUrl('api/user-preferences.php?key=notifications_enabled'), { credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (data && data.success && data.value !== null && data.value !== undefined) {
                        return data.value === '1' || data.value === 'true' || data.value === true;
                    }
                    return true;
                })
                .catch(function () { return true; });
        }
        return notifEnabledPromise;
    }
    // Call after the preference changes (profile page) so the next check refetches.
    areNotificationsEnabled.reset = function () { notifEnabledPromise = null; };

    /* ---------------- MOU renewal hand-off ---------------- */
    async function openMouRenewalFlow(notificationId, entryId) {
        if (!entryId) { showToast('Missing MOU/MOA entry id for renewal.', 'error'); return; }
        try {
            sessionStorage.setItem('mouRenewal:entryId', String(entryId));
            if (notificationId != null) sessionStorage.setItem('mouRenewal:notificationId', String(notificationId));
            else sessionStorage.removeItem('mouRenewal:notificationId');
            sessionStorage.setItem('mouRenewal:open', '1');
        } catch (_) { /* storage unavailable */ }

        var onMouMoaPage = /(^|\/)mou-moa\.php$/i.test(window.location.pathname);
        if (onMouMoaPage && typeof window.showMouDetails === 'function' && typeof window.openRenewModal === 'function') {
            try {
                var response = await fetch(lilacUrl('api/mou-moa.php?action=get&id=' + encodeURIComponent(entryId)), { credentials: 'same-origin' });
                var result = await response.json();
                if (result && result.success && result.data) {
                    window.showMouDetails(result.data);
                    var detailsModal = document.getElementById('mouDetailsModal');
                    if (detailsModal) { detailsModal.classList.remove('hidden'); detailsModal.style.display = 'flex'; }
                    window.openRenewModal(result.data);
                    return;
                }
            } catch (e) { /* fall through to navigation */ }
        }
        var notifParam = notificationId != null ? '&notif=' + encodeURIComponent(notificationId) : '';
        window.location.href = lilacUrl('mou-moa.php?entry=' + encodeURIComponent(entryId) + '&renew=1' + notifParam);
    }

    /* ---------------- Exports ---------------- */
    window.LilacUI = { showToast: showToast, showConfirm: showConfirm, showPrompt: showPrompt, escapeHtml: escapeHtml };
    window.showToast = showToast;
    window.showSuccess = function (m, d) { return showToast(m, 'success', d); };
    window.showError = function (m, d) { return showToast(m, 'error', d); };
    window.showWarning = function (m, d) { return showToast(m, 'warning', d); };
    window.showInfo = function (m, d) { return showToast(m, 'info', d); };
    window.showConfirm = showConfirm;
    window.showPrompt = showPrompt;
    if (typeof window.escapeHtml !== 'function') window.escapeHtml = escapeHtml;
    window.areNotificationsEnabled = areNotificationsEnabled;
    window.openMouRenewalFlow = openMouRenewalFlow;

    window.originalAlert = window.originalAlert || window.alert;
    window.alert = function (message) { showToast(message, 'info', 5000); };
})();
