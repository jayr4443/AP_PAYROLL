// main.js
$(document).ready(function () {
window.RedirectedPage = function () {
    let loginInfoRaw = localStorage.getItem("login_info");
    let loginInfo = loginInfoRaw ? JSON.parse(loginInfoRaw) : null;

    let fullPath = window.location.href.toLowerCase();
    let baseIndex = fullPath.indexOf("/apas/");
    let relativePath = baseIndex !== -1 ? fullPath.substring(baseIndex) : fullPath;

    let isLoginPage = relativePath.includes("/views/login/index.php");

    let protectedPages = [
        "/index.php?controller=uploadpayrollreport",
        "/index.php?controller=companycode",
        "/index.php?controller=profitcenter",
        "/index.php?controller=costcenter",
    ];

    if (loginInfo && loginInfoRaw.user.data) {
        if (isLoginPage && loginInfo.remember === true) {
            window.location.href = "/apas/index.php?controller=uploadpayrollreport";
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
            window.location.href = "/apas/views/login/index.php";
        }
    }
};

// $(document).ready(function () {
//     window.RedirectedPage();

// });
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