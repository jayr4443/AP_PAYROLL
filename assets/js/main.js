// main.js
window.APP_BASE_PATH = window.APP_BASE_PATH || '/ap_payroll';

window.appUrl = function (path) {
    const base = (window.APP_BASE_PATH || '/ap_payroll').replace(/\/$/, '');
    const cleanPath = String(path || '').replace(/^\//, '');
    return `${base}/${cleanPath}`;
};

window.normalizeLegacyUrl = function (url) {
    if (typeof url !== 'string' || url === '') return url;

    if (/^(\.\.\/){2}index\.php/i.test(url)) {
        return url.replace(/^(\.\.\/){2}index\.php/i, window.appUrl('index.php'));
    }

    if (/^(\.\.\/){2}views\/login\/index\.php/i.test(url)) {
        return url.replace(/^(\.\.\/){2}views\/login\/index\.php/i, window.appUrl('views/login/index.php'));
    }

    if (/^\/apas\//i.test(url)) {
        return url.replace(/^\/apas\//i, window.appUrl(''));
    }

    return url;
};

$.ajaxPrefilter(function (options) {
    options.url = window.normalizeLegacyUrl(options.url);
});

window.shouldEnableSelect2 = function ($select) {
    if (!$select || !$select.length) return false;
    if (typeof $.fn.select2 !== 'function') return false;
    if ($select.hasClass('select2-hidden-accessible')) return false;
    if ($select.data('select2') || $select.data('select2Disabled')) return false;
    if ($select.is('[data-select2="off"]')) return false;
    if ($select.closest('.dataTables_length, .dt-length, .dt-search, .select2-container').length) return false;
    return true;
};

window.initSelect2Dropdowns = function (context) {
    if (typeof $.fn.select2 !== 'function') return;

    const $context = context ? $(context) : $(document);
    const $selects = $context.is('select')
        ? $context
        : $context.find('select');

    $selects.each(function () {
        const $select = $(this);
        if (!window.shouldEnableSelect2($select)) return;

        const $modal = $select.closest('.modal');
        const placeholderAttr = $select.attr('placeholder') || $select.data('placeholder');
        const isMultiple = $select.prop('multiple');

        $select.select2({
            theme: 'bootstrap-5',
            width: 'resolve',
            dropdownAutoWidth: true,
            dropdownParent: $modal.length ? $modal : $(document.body),
            placeholder: placeholderAttr || (isMultiple ? 'Select option(s)' : 'Search or select...'),
            allowClear: !$select.prop('required') && $select.find('option[value=""]').length > 0,
            minimumResultsForSearch: 0
        });
    });
};

/** Keep native <select> and Select2 UI in sync (call after modal shown / Select2 init). */
window.syncSelectValue = function ($select, value) {
    if (!$select || !$select.length) return;
    const v = value === undefined || value === null ? '' : String(value);
    $select.val(v);
    if ($select.hasClass('select2-hidden-accessible')) {
        $select.trigger('change.select2');
    } else {
        $select.trigger('change');
    }
};

$(document).on('click', '#logoutLink', function () {
    localStorage.removeItem('login_info');
});

$(document).on('shown.bs.modal', '.modal', function () {
    window.initSelect2Dropdowns(this);
});

$(document).ready(function () {
window.RedirectedPage = function () {
    let loginInfoRaw = localStorage.getItem("login_info");
    let loginInfo = loginInfoRaw ? JSON.parse(loginInfoRaw) : null;

    let fullPath = window.location.href.toLowerCase();
    let appBase = (window.APP_BASE_PATH || '/ap_payroll').toLowerCase();
    let baseIndex = fullPath.indexOf(appBase + "/");
    let relativePath = baseIndex !== -1 ? fullPath.substring(baseIndex) : fullPath;

    let isLoginPage = relativePath.includes("/views/login/index.php")
        || relativePath.includes("/index.php?controller=login");

    let protectedPages = [
        "/index.php?controller=companycode",
        "/index.php?controller=costcenter",
        "/index.php?controller=counter",
        "/index.php?controller=profitcenter",
        "/index.php?controller=glaccounts",
        "/index.php?controller=employeecode",
        "/index.php?controller=category",
    ];

    if (loginInfo && loginInfo.user_data) {
        if (isLoginPage && loginInfo.remember === true) {
            window.location.href = window.appUrl("index.php");
            return ;
        }
    }

    if (!loginInfo || !loginInfo.user_data) {

        if (isLoginPage) {
            $("#username").focus();
            if (loginInfo && loginInfo.remember === true) {
                $("#username").val(loginInfo.saved_username);
                $("#rememberMe").prop("checked", true);
            }
        } 
        else if (protectedPages.some(p => relativePath.includes(p))) {
            window.location.href = window.appUrl("index.php?controller=login");
        }
    }
};

// $(document).ready(function () {
//     window.RedirectedPage();

// });

    window.initSelect2Dropdowns(document);

    if ('MutationObserver' in window && document.body) {
        const selectObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (!(node instanceof HTMLElement)) return;
                    if (node.matches('select')) {
                        window.initSelect2Dropdowns(node);
                        return;
                    }
                    if (node.querySelectorAll) {
                        window.initSelect2Dropdowns(node);
                    }
                });
            });
        });

        selectObserver.observe(document.body, { childList: true, subtree: true });
    }
});

// Time label generator
function getTimeLabel(timestamp) {
  const seconds = Math.floor((Date.now() - timestamp) / 1000);
  if (seconds < 5)  return 'Just now';
  if (seconds < 60) return `${seconds}s ago`;
  const minutes = Math.floor(seconds / 60);
  if (minutes < 60) return `${minutes}m ago`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `${hours}h ago`;
  const days = Math.floor(hours / 24);
  return `${days}d ago`;
}

// Toast notification
function showToast(type, message) {
  const container = document.getElementById('toast-container');
  if (!container) return;

  const cfg = {
    success: { icon: 'bx-check-circle',  cls: 'text-success', bar: '#198754' },
    error:   { icon: 'bx-x-circle',      cls: 'text-danger',  bar: '#dc3545' },
    warning: { icon: 'bx-error-circle',  cls: 'text-warning', bar: '#ffc107' },
    info:    { icon: 'bx-info-circle',   cls: 'text-info',    bar: '#0dcaf0' },
  }[type] || { icon: 'bx-bell', cls: 'text-secondary', bar: '#6c757d' };

  const delay = 4500;
  const id = 'toast-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6);

  container.insertAdjacentHTML('beforeend', `
    <div id="${id}" class="toast mt-2"
         role="alert" aria-live="assertive" aria-atomic="true"
         style="min-width:300px;max-width:380px;
                border:1px solid rgba(0,0,0,.10);
                box-shadow:0 4px 18px rgba(0,0,0,.18);
                border-radius:.5rem;
                background:#fff;
                overflow:hidden;">
      <div class="d-flex align-items-center">
        <div class="toast-body d-flex align-items-start gap-2 flex-grow-1 py-3 ps-3"
             style="font-size:.875rem;line-height:1.4;">
          <i class="bx ${cfg.icon} ${cfg.cls} flex-shrink-0 mt-1" style="font-size:1.2rem;"></i>
          <span class="text-body">${message}</span>
        </div>
        <button type="button" class="btn-close me-3 flex-shrink-0"
                data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
      <!-- Progress bar -->
      <div style="height:3px; background:rgba(0,0,0,.06);">
        <div id="${id}-bar"
             style="height:100%;
                    width:100%;
                    background:${cfg.bar};
                    transition:width ${delay}ms linear;"></div>
      </div>
    </div>
  `);

  const el = document.getElementById(id);
  const bar = document.getElementById(`${id}-bar`);
  if (!el) return;

  new bootstrap.Toast(el, { autohide: true, delay }).show();

  // Trigger shrink on next frame so the transition fires
  requestAnimationFrame(() => requestAnimationFrame(() => {
    bar.style.width = '0%';
  }));

  el.addEventListener('hidden.bs.toast', () => el.remove());
}

function normalizeAjaxResponse(response) {
  return typeof response === 'string' ? JSON.parse(response) : response;
}


    window.loadCompanyCodes = function(selectedId = null) {
    return new Promise((resolve, reject) => {
        $.ajax({
            url: "../../index.php?controller=global&action=getAllCompanyCodes",
            type: "POST",
            success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (!res.status || !res.data) {
                        console.error("Failed to load company codes:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    // Return both data and selectedId
                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

    window.loadGlAccounts = function(selectedId = null) {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: "../../index.php?controller=global&action=getAllGlAccounts",
                type: "POST",
                success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (!res.status || !res.data) {
                        console.error("Failed to load GL accounts:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    // Return both data and selectedId
                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

window.loadAssignments = function(selectedId = null) {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: "../../index.php?controller=global&action=getAllAssignments",
                type: "POST",
                success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (!res.status || !res.data) {
                        console.error("Failed to load Assignments:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    // Return both data and selectedId
                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

window.loadCategory = function(selectedId = null) {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: "../../index.php?controller=global&action=getAllCategory",
                type: "POST",
                success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (!res.status || !res.data) {
                        console.error("Failed to load Categories:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    // Return both data and selectedId
                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

window.loadDepartments = function(selectedId = null) {
    return new Promise((resolve, reject) => {
        $.ajax({
            url: "../../index.php?controller=global&action=getAllDepartments",
            type: "POST",
            success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (res.status !== 'success' || !res.data) {
                        console.error("Failed to load departments:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

window.loadStores = function(selectedId = null) {
    return new Promise((resolve, reject) => {
        $.ajax({
            url: "../../index.php?controller=global&action=getAllStores",
            type: "POST",
            success: function(response) {
                try {
                    let res = normalizeAjaxResponse(response);

                    if (res.status !== 'success' || !res.data) {
                        console.error("Failed to load stores:", res.message);
                        reject(res.message || "No data returned");
                        return;
                    }

                    resolve({ data: res.data, selectedId: selectedId });

                } catch (err) {
                    console.error("JSON parse error:", err);
                    reject(err);
                }
            },
            error: function(xhr, status, error) {
                console.error("AJAX error:", error);
                reject(error);
            }
        });
    });
};

/**
 * Show a compact confirmation modal after the caller's modal has already closed.
 * Flow: Save clicked → main modal hides → this confirmation pops up → confirm → AJAX.
 */
window.showConfirm = function ({
    title        = 'Confirm Action',
    message      = 'Are you sure you want to proceed?',
    subMessage   = '',
    confirmText  = 'Yes, Proceed',
    confirmClass = 'btn-primary',
    onConfirm,
    onCancel
} = {}) {
    const $modal = $('#globalConfirmModal');

    $modal.find('#globalConfirmTitle').text(title);
    // Support HTML in message and subMessage
    $modal.find('#globalConfirmMessage').html(message);
    $modal.find('#globalConfirmSubMessage').html(subMessage).toggle(subMessage !== '');

    const $btn = $modal.find('#globalConfirmBtn');
    $btn.text(confirmText).attr('class', 'btn btn-sm ' + confirmClass);

    let confirmed = false;

    $btn.off('click.confirm').on('click.confirm', function () {
        confirmed = true;
        $modal.modal('hide');
        if (typeof onConfirm === 'function') onConfirm();
    });

    $modal.off('hidden.bs.modal.confirmCleanup').on('hidden.bs.modal.confirmCleanup', function () {
        $btn.off('click.confirm');
        $modal.off('hidden.bs.modal.confirmCleanup');
        if (!confirmed && typeof onCancel === 'function') onCancel();
    });

    $modal.modal('show');
};
