document.addEventListener("DOMContentLoaded", async function () {
    const loginLinks = document.querySelectorAll(
        'a[href="login-register.html"]'
    );

    try {
        const response = await fetch("../api/session.php", {
            method: "GET",
            credentials: "include",
            cache: "no-store"
        });

        const result = await response.json();

        if (response.ok && result.authenticated === true) {
            loginLinks.forEach(function (link) {
                link.textContent = "Logout";
                link.href = "#";

                link.addEventListener("click", async function (event) {
                    event.preventDefault();

                    const logoutResponse = await fetch("../api/logout.php", {
                        method: "POST",
                        credentials: "include",
                        headers: {
                            "Content-Type": "application/json"
                        },
                        body: JSON.stringify({})
                    });

                    const logoutResult = await logoutResponse.json();

                    if (logoutResponse.ok) {
                        alert("Logout successful.");
                        window.location.href = "login-register.html";
                    } else {
                        alert(
                            logoutResult.error || "Unable to log out."
                        );
                    }
                });
            });
        }

    } catch (error) {
        console.error("Session check failed:", error);
    }
});