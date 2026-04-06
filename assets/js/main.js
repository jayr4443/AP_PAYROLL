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

// Toast notification function
function showToast(type, message) {
  const toastContainer = document.getElementById('toast-container');
  const createdAt = Date.now(); // dynamic timestamp reference

  // Theme decision (controller-like, not view hardcoded)
  const theme = {
    success: { bg: 'bg-success', icon: 'bx-check-circle', title: 'Success' },
    error:   { bg: 'bg-danger',  icon: 'bx-error-circle',  title: 'Error'   },
    warning: { bg: 'bg-warning', icon: 'bx-info-circle',   title: 'Warning' }
  };

  const { bg, icon, title } = theme[type] || { bg: 'bg-secondary', icon: 'bx-bell', title: 'Notice' };

  const toastId = `toast-${createdAt}`;

  const toastHTML = `
    <div id="${toastId}" class="bs-toast toast fade show ${bg}" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="toast-header">
        <i class="bx ${icon} me-2"></i>
        <div class="me-auto fw-semibold">${title}</div>
        <small class="time-label">${getTimeLabel(createdAt)}</small>
      </div>
      <div class="toast-body text-white">
        ${message}
      </div>
    </div>
  `;

  toastContainer.insertAdjacentHTML('beforeend', toastHTML);

  const toastElement = document.getElementById(toastId);
  const bsToast = new bootstrap.Toast(toastElement, { autohide: true, delay: 5000 });
  bsToast.show();

  // Update time label while toast is visible (optional but very MVC-clean)
  const timeLabelEl = toastElement.querySelector('.time-label');
  const interval = setInterval(() => {
    if (timeLabelEl) timeLabelEl.textContent = getTimeLabel(createdAt);
  }, 1000);

  toastElement.addEventListener('hidden.bs.toast', () => {
    clearInterval(interval);
    toastElement.remove();
  });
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
