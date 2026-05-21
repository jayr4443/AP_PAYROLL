$(document).ready(function () {
    const appBasePath = window.APP_BASE_PATH || '/ap_payroll';

    // ── Password visibility toggle ───────────────────────────────────────────
    $('.form-password-toggle .input-group-text').on('click', function () {
        const $input = $(this).closest('.input-group').find('input');
        const $icon  = $(this).find('i');

        if ($input.attr('type') === 'password') {
            $input.attr('type', 'text');
            $icon.removeClass('bx-hide').addClass('bx-show');
        } else {
            $input.attr('type', 'password');
            $icon.removeClass('bx-show').addClass('bx-hide');
        }
    });

    const REMEMBER_TTL_MS = 86400000; // 24h — keep in sync with AP_PAYROLL_REMEMBER_ME_LIFETIME (PHP)

    const loginInfoRaw = localStorage.getItem('login_info');

    if (loginInfoRaw) {
        try {
            const loginInfo = JSON.parse(loginInfoRaw);
            const savedAt = typeof loginInfo.saved_at === 'number' ? loginInfo.saved_at : 0;
            if (loginInfo.remember && savedAt && (Date.now() - savedAt > REMEMBER_TTL_MS)) {
                localStorage.removeItem('login_info');
            } else {
                if (loginInfo?.saved_username) {
                    $('#username').val(loginInfo.saved_username);
                }
                if (loginInfo?.remember) {
                    $('#rememberMe').prop('checked', true);
                }
            }
        } catch (e) {
            localStorage.removeItem('login_info');
        }
    }

    $('#loginForm').on('submit', function (e) {
        e.preventDefault();

        const formData = {
            username: $('#username').val(),
            password: $('#password').val(),
            remember_me: $('#rememberMe').is(':checked') ? 1 : 0,
        };

        $.ajax({
            url: `${appBasePath}/index.php?controller=login&action=login`,
            method: 'POST',
            data: formData,
            success: function (response) {
                const res = typeof response === 'string' ? JSON.parse(response) : response;

                if (res.status === 'success') {
                    const raw = res.data || {};
                    const redirect = raw.redirect ? String(raw.redirect) : '';
                    const userPayload = Object.assign({}, raw);
                    delete userPayload.redirect;

                    const loginData = {
                        remember: $('#rememberMe').is(':checked'),
                        saved_username: $('#username').val(),
                        saved_at: Date.now(),
                        user_data: userPayload,
                    };

                    localStorage.setItem('login_info', JSON.stringify(loginData));
                    window.location.href = redirect && redirect.startsWith('http')
                        ? redirect
                        : `${appBasePath}/${(redirect || 'index.php?controller=payrollupload').replace(/^\//, '')}`;
                    return;
                }

                showToast('error', 'Login Failed: ' + (res.message || 'Unknown error'));
            },
            error: function (xhr) {
                let message = 'Unable to reach the login endpoint.';
                if (xhr.responseText) {
                    try {
                        const res = JSON.parse(xhr.responseText);
                        message = res.message || message;
                    } catch (e) {
                        message = xhr.responseText;
                    }
                }
                showToast('error', 'Login Failed: ' + message);
            }
        });
    });
});
