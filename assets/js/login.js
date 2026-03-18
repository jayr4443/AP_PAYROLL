$(document).ready(function () {
// Call it on document ready
$(document).ready(function() {
    window.RedirectPage();
});
$("#loginForm").on("submit", function (e) {
        e.preventDefault();

        let formData = {
            username: $("#username").val(),
            password: $("#password").val(),
            action: "login"
        };

        $.ajax({
            url: "../../controllers/UserController.php",
            method: "POST",
            data: formData,
            success: function (response) {
                let res = JSON.parse(response);

                if (res.status === "success") {

                    let loginData = {
                        remember: $("#rememberMe").is(":checked"),
                        saved_username: $("#username").val(),
                        user_data: res.data
                    };

                    localStorage.setItem("login_info", JSON.stringify(loginData));

                    // After login redirect
                    window.location.href = "/ap_payroll/index.php?controller=CompanyCode";


                } else {
                    alert("Login Failed: " + res.message);
                }
            }
        });
    });

});
