$(document).ready(function () {
    const appBasePath = window.APP_BASE_PATH || '/ap_payroll';
    const loginInfoRaw = localStorage.getItem('login_info');

    if (loginInfoRaw) {
        try {
            const loginInfo = JSON.parse(loginInfoRaw);
            if (loginInfo?.saved_username) {
                $('#username').val(loginInfo.saved_username);
            }
            if (loginInfo?.remember) {
                $('#rememberMe').prop('checked', true);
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
        };

        $.ajax({
            url: `${appBasePath}/index.php?controller=login&action=login`,
            method: 'POST',
            data: formData,
            success: function (response) {
                const res = typeof response === 'string' ? JSON.parse(response) : response;

                if (res.status === 'success') {
                    const loginData = {
                        remember: $('#rememberMe').is(':checked'),
                        saved_username: $('#username').val(),
                        user_data: res.data,
                    };

                    localStorage.setItem('login_info', JSON.stringify(loginData));
                    window.location.href = `${appBasePath}/index.php`;
                    return;
                }

                alert('Login Failed: ' + (res.message || 'Unknown error'));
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
                alert('Login Failed: ' + message);
            }
        });
    });
});
