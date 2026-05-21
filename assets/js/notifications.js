$(function () {
    'use strict';

    if (!$('#notifList').length) {
        window.refreshNotifications = function () {};
        return;
    }

    const BASE = window.APP_BASE_PATH || '';
    const API  = BASE + '/index.php?controller=notification';

    let lastData = null; // cache for live time refresh

    // ── Helpers ──────────────────────────────────────────────────────────────

    function timeAgo(dateStr) {
        // Parse as local time (MySQL stores in server local time — no UTC suffix!)
        const d    = new Date(dateStr.replace(' ', 'T'));
        const secs = Math.floor((Date.now() - d.getTime()) / 1000);
        if (secs < 10)    return 'just now';
        if (secs < 60)    return secs + ' secs ago';
        const mins = Math.floor(secs / 60);
        if (mins < 60)    return mins + (mins === 1 ? ' min ago' : ' mins ago');
        const hrs  = Math.floor(mins / 60);
        if (hrs  < 24)    return hrs  + (hrs  === 1 ? ' hr ago'  : ' hrs ago');
        const days = Math.floor(hrs  / 24);
        return days + (days === 1 ? ' day ago' : ' days ago');
    }

    function iconFor(type) {
        const icons = {
            upload_submitted: { bg: 'bg-label-primary', icon: 'bx-upload',      color: 'text-primary'   },
            payroll_staged:   { bg: 'bg-label-primary', icon: 'bx-upload',      color: 'text-primary'   },
            payroll_submitted:{ bg: 'bg-label-success', icon: 'bx-check-circle', color: 'text-success'  },
            record_added:     { bg: 'bg-label-success', icon: 'bx-plus-circle',  color: 'text-success'   },
            record_updated:   { bg: 'bg-label-warning', icon: 'bx-edit',         color: 'text-warning'   },
            access_updated:   { bg: 'bg-label-info',    icon: 'bx-user-check',   color: 'text-info'      },
        };
        const cfg = icons[type] || { bg: 'bg-label-secondary', icon: 'bx-bell', color: 'text-secondary' };
        return `<span class="flex-shrink-0 d-inline-flex align-items-center justify-content-center
                             rounded-circle ${cfg.bg} me-3"
                      style="width:38px;height:38px;">
                    <i class="bx ${cfg.icon} fs-5 ${cfg.color}"></i>
                </span>`;
    }

    function esc(str) {
        return $('<div>').text(str).html();
    }

    // ── Render ───────────────────────────────────────────────────────────────

    function render(data) {
        lastData = data; // cache for live time ticking

        const $list  = $('#notifList');
        const $badge = $('#notifBadge');
        const count  = parseInt(data.badge_total, 10);
        const badgeN = Number.isFinite(count)
            ? count
            : (parseInt(data.unread_count, 10) || 0) + (parseInt(data.staged_payroll_files, 10) || 0);

        if (badgeN > 0) {
            $badge.show().attr({ 'aria-hidden': 'false', 'aria-label': 'Unread notifications' });
        } else {
            $badge.hide().attr({ 'aria-hidden': 'true', 'aria-label': '' });
        }

        const items = data.notifications || [];
        if (items.length === 0) {
            $list.html(
                '<li class="list-group-item text-center py-5 text-muted border-0">' +
                '<i class="bx bx-bell-off fs-3 d-block mb-2 opacity-50"></i>No notifications yet</li>'
            );
            return;
        }

        const html = items.map(function (n) {
            const unread = parseInt(n.is_read, 10) === 0;
            const bg     = unread ? 'style="background:rgba(105,108,255,.05);"' : '';
            const dot    = unread
                ? '<span class="flex-shrink-0 ms-2 align-self-start mt-1">' +
                  '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#696cff;"></span>' +
                  '</span>'
                : '';

            const synthetic = !!n._synthetic;
            const nid         = parseInt(n.notification_id, 10);
            const showDelete  = !synthetic && nid > 0;
            const deleteBtn   = showDelete
                ? `<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1 notif-delete-btn flex-shrink-0"
                        data-id="${nid}" title="Delete" aria-label="Delete notification">
                        <i class="bx bx-trash" style="font-size:1.1rem;"></i>
                   </button>`
                : '';

            const base   = (BASE || '').replace(/\/$/, '');
            const action = (n.action_url || '').trim();
            const href   = action ? (base + '/' + action.replace(/^\//, '')) : '';
            const msgBody = action
                ? esc(n.message) + ' <a href="' + esc(href) + '" class="notif-action-link text-primary fw-semibold text-decoration-underline">Click here to view</a>'
                : esc(n.message);

            return `<li class="list-group-item list-group-item-action border-0 border-bottom px-4 py-3 notif-item"
                        data-id="${n.notification_id}" data-read="${n.is_read}"
                        data-synthetic="${synthetic ? '1' : '0'}"
                        role="button" ${bg}>
                        <div class="d-flex align-items-start">
                            ${iconFor(n.type)}
                            <div class="flex-grow-1 overflow-hidden">
                                <p class="mb-0 ${unread ? 'fw-semibold' : ''}" style="font-size:13px;line-height:1.4;">
                                    ${esc(n.title)}
                                </p>
                                <p class="mb-1 text-muted" style="font-size:12px;" title="${esc(n.message)}">
                                    ${msgBody}
                                </p>
                                <small class="text-muted notif-time" data-created="${esc(n.created_at)}" style="font-size:11px;">
                                    ${timeAgo(n.created_at)}
                                </small>
                            </div>
                            ${deleteBtn}
                            ${dot}
                        </div>
                    </li>`;
        }).join('');

        $list.html(html);
    }

    // ── Fetch ────────────────────────────────────────────────────────────────

    function fetchNotifications() {
        $.ajax({
            url:               API + '&action=getRecent',
            method:            'GET',
            dataType:          'json',
            apSkipTopLoader:   true,
            success:           function (data) {
                if (data && data.status === 'success') {
                    render(data);
                }
            }
        });
    }

    // Live-tick the displayed times every 60 s without an extra AJAX call
    function refreshTimes() {
        $('.notif-time').each(function () {
            const created = $(this).data('created');
            if (created) $(this).text(timeAgo(created));
        });
    }

    // ── Events ───────────────────────────────────────────────────────────────

    // Open dropdown → always fetch fresh data
    $('#notifDropdown').on('show.bs.dropdown', function () {
        fetchNotifications();
    });

    function navigateAfterMarkRead($item, href) {
        const id   = parseInt($item.data('id'), 10);
        const read = parseInt($item.data('read'), 10);
        const syn  = String($item.data('synthetic')) === '1';

        function go() {
            window.location.href = href;
        }

        if (syn || id < 0) {
            go();
            return;
        }
        if (read === 1 || !id) {
            go();
            return;
        }
        $.ajax({
            url:               API + '&action=markRead',
            method:            'POST',
            data:              { notification_id: id },
            apSkipTopLoader:   true,
            complete:          function () { go(); }
        });
    }

    $(document).on('click', '.notif-delete-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();
        const id = parseInt($(this).data('id'), 10);
        if (!id) return;
        $.ajax({
            url:               API + '&action=delete',
            method:            'POST',
            data:              { notification_id: id },
            dataType:          'json',
            apSkipTopLoader:   true,
            success:           function (res) {
                if (res && res.status === 'success') {
                    fetchNotifications();
                } else if (typeof showToast === 'function') {
                    showToast('error', (res && res.message) ? res.message : 'Could not delete.');
                }
            },
            error: function () {
                if (typeof showToast === 'function') {
                    showToast('error', 'Could not delete notification.');
                }
            }
        });
    });

    $(document).on('click', '.notif-action-link', function (e) {
        e.preventDefault();
        e.stopPropagation();
        const href = $(this).attr('href');
        if (!href) return;
        navigateAfterMarkRead($(this).closest('.notif-item'), href);
    });

    // Click individual item → mark read (rows without action link only)
    $(document).on('click', '.notif-item', function (e) {
        if ($(e.target).closest('.notif-action-link').length) return;

        const $el  = $(this);
        const id   = parseInt($el.data('id'), 10);
        const read = parseInt($el.data('read'), 10);
        const syn  = String($el.data('synthetic')) === '1';

        if (syn || id < 0) {
            const base = (BASE || '').replace(/\/$/, '');
            window.location.href = base + '/index.php?controller=payrollupload';
            return;
        }

        if ($el.find('.notif-action-link').length) {
            return;
        }

        if (read === 1 || !id) return;
        $.ajax({
            url:               API + '&action=markRead',
            method:            'POST',
            data:              { notification_id: id },
            apSkipTopLoader:   true,
            success:           function () { fetchNotifications(); }
        });
    });

    // Mark-all-read button
    $('#notifMarkAllRead').on('click', function (e) {
        e.stopPropagation();
        $.ajax({
            url:               API + '&action=markAllRead',
            method:            'POST',
            data:              {},
            apSkipTopLoader:   true,
            success:           function () { fetchNotifications(); }
        });
    });

    // ── Auto-refresh badge after any mutating AJAX call ──────────────────────
    // This fires whenever a POST succeeds for a non-read-only, non-notification action,
    // so the bell badge updates immediately after every save/add/update/submit.
    let _refreshPending = false;
    $(document).ajaxSuccess(function (event, xhr, settings) {
        const url    = settings.url || '';
        const method = (settings.type || '').toUpperCase();
        if (method !== 'POST') return;
        if (url.includes('controller=notification')) return;
        const actionMatch = url.match(/[?&]action=([^&]*)/i);
        const action = actionMatch ? actionMatch[1].toLowerCase() : '';
        // Skip read-only actions
        if (!action || /^(get|search|lookup|preview|export|markread|markallread|getall|getstores|getdepts)/.test(action)) return;
        // Debounce: at most one refresh per 2 s burst of saves
        if (_refreshPending) return;
        _refreshPending = true;
        setTimeout(function () {
            _refreshPending = false;
            fetchNotifications();
        }, 800);
    });

    // ── Init + polling (back off when tab hidden — less load, better scale) ─
    let pollTimer = null;

    function armPolling() {
        clearTimeout(pollTimer);
        var ms = document.hidden ? 120000 : 30000;
        pollTimer = setTimeout(function () {
            fetchNotifications();
            armPolling();
        }, ms);
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            fetchNotifications();
        }
        armPolling();
    });

    fetchNotifications();
    armPolling();

    setInterval(refreshTimes, 60000); // relative times in open dropdown

    // Expose globally so any page can call window.refreshNotifications()
    window.refreshNotifications = fetchNotifications;
});
