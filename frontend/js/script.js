document.addEventListener("DOMContentLoaded", function () {

    const API_URL = "../api/events.php?scope=all";
    const searchInput = document.querySelector(".filter-section input");
    const filterSelects = document.querySelectorAll(".filter-section select");
    const eventGrid = document.querySelector(".event-grid");


    function escapeHTML(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }


    function formatDate(dateValue) {
        const date = new Date(dateValue.replace(" ", "T"));

        if (Number.isNaN(date.getTime())) {
            return dateValue;
        }

        return date.toLocaleDateString("en-MY", {
            day: "numeric",
            month: "short",
            year: "numeric"
        });
    }


    function formatTime(dateValue) {
        const date = new Date(dateValue.replace(" ", "T"));

        if (Number.isNaN(date.getTime())) {
            return "";
        }

        return date.toLocaleTimeString("en-MY", {
            hour: "numeric",
            minute: "2-digit"
        });
    }


    function displayEvents(events) {
        if (!eventGrid) {
            return;
        }

        if (events.length === 0) {
            eventGrid.innerHTML = `
                <p class="no-events">
                    No events are available at the moment.
                </p>
            `;
            return;
        }

        eventGrid.innerHTML = events.map(function (event) {
            const image = event.banner_img
                ? `<img src="${escapeHTML(event.banner_img)}"
                         alt="${escapeHTML(event.title)}">`
                : "";

            return `
                <article class="event-card">
                    <div class="event-image">
                        ${image}
                        <span>${escapeHTML(event.category_name)}</span>
                    </div>

                    <div class="event-content">
                        <h3>${escapeHTML(event.title)}</h3>
                        <p>
                            ${escapeHTML(formatDate(event.event_date))}
                            ·
                            ${escapeHTML(formatTime(event.event_date))}
                        </p>
                        <p>${escapeHTML(event.venue)}</p>

                        <div class="event-status">
                            <span>
                                ${escapeHTML(event.participant_count)}
                                /
                                ${escapeHTML(event.max_slots)} spots
                            </span>

                            <span>
                                ${escapeHTML(event.available_slots)} left
                            </span>
                        </div>

                        <a
                            href="event-details.html?id=${escapeHTML(event.event_id)}"
                            class="btn primary-btn card-button"
                        >
                            View Details
                        </a>
                    </div>
                </article>
            `;
        }).join("");
    }


    async function loadEvents() {
        if (!eventGrid) {
            return;
        }

        try {
            const response = await fetch(API_URL);

            if (!response.ok) {
                throw new Error("Unable to load events.");
            }

            const events = await response.json();

            if (!Array.isArray(events)) {
                throw new Error("Invalid event data.");
            }

            displayEvents(events);

        } catch (error) {
            console.error(error);

            eventGrid.innerHTML = `
                <p class="no-events">
                    Events could not be loaded from the server.
                </p>
            `;
        }
    }


    function filterEvents() {
        const searchText = searchInput
            ? searchInput.value.toLowerCase()
            : "";

        const selectedCategory = filterSelects[0]
            ? filterSelects[0].value.toLowerCase()
            : "all categories";

        const eventCards = document.querySelectorAll(
            ".event-grid .event-card"
        );

        eventCards.forEach(function (card) {
            const cardText = card.textContent.toLowerCase();

            const matchesSearch = cardText.includes(searchText);

            const matchesCategory =
                selectedCategory === "all categories" ||
                cardText.includes(selectedCategory);

            card.style.display =
                matchesSearch && matchesCategory
                    ? "block"
                    : "none";
        });
    }


    if (searchInput) {
        searchInput.addEventListener("input", filterEvents);
    }

    filterSelects.forEach(function (select) {
        select.addEventListener("change", filterEvents);
    });

    // Login API connection
const loginForm = document.querySelector(".login-form form");

if (loginForm) {
    loginForm.addEventListener("submit", async function (event) {
        event.preventDefault();

        const email =
            document.querySelector("#login-email").value.trim();

        const password =
            document.querySelector("#login-password").value;

        if (email === "" || password === "") {
            alert("Please enter your email and password.");
            return;
        }

        try {
            const response = await fetch("../api/login.php", {
                method: "POST",
                credentials: "include",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    email: email,
                    password: password
                })
            });

            const result = await response.json();

            if (!response.ok) {
                alert(result.error || "Login failed.");
                return;
            }

            alert("Login successful. Welcome, " + result.user.full_name + "!");

            window.location.href = "index.html";

        } catch (error) {
            console.error(error);
            alert("Unable to connect to the login server.");
        }
    });
}

    // Registration API
    const registerForm = document.querySelector(".register-form form");

    if (registerForm) {
        registerForm.addEventListener("submit", async function (event) {
            event.preventDefault();

            const fullName =
                document.querySelector("#full-name").value.trim();

            const matricNo =
                document.querySelector("#matric-number").value.trim();

            const email =
                document.querySelector("#register-email").value.trim();

            const password =
                document.querySelector("#register-password").value;

            const confirmPassword =
                document.querySelector("#confirm-password").value;

            if (
                fullName === "" ||
                matricNo === "" ||
                email === "" ||
                password === "" ||
                confirmPassword === ""
            ) {
                alert("Please complete all registration fields.");
                return;
            }

            if (password.length < 12) {
                alert("Password must contain at least 12 characters.");
                return;
            }

            if (password !== confirmPassword) {
                alert("Passwords do not match.");
                return;
            }

            try {
                const response = await fetch("../api/register.php", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json"
                    },
                    body: JSON.stringify({
                        full_name: fullName,
                        matric_no: matricNo,
                        email: email,
                        password: password
                    })
                });

                const result = await response.json();

                if (!response.ok) {
                    alert(result.error || "Registration failed.");
                    return;
                }

                alert("Registration successful. You can now log in.");
                registerForm.reset();

            } catch (error) {
                console.error(error);
                alert("Unable to connect to the registration server.");
            }
        });
    }


    // Host event form
    // Host event API connection
const eventForm = document.querySelector(".event-form");

if (eventForm) {
    eventForm.addEventListener("submit", async function (event) {
        event.preventDefault();

        const title = document.querySelector("#event-title").value.trim();
        const categoryText = document.querySelector("#category").value;
        const slots = Number(document.querySelector("#slots").value);
        const date = document.querySelector("#date").value;
        const time = document.querySelector("#time").value;
        const venue = document.querySelector("#venue").value.trim();
        const description =
            document.querySelector("#description").value.trim();

        const categoryIds = {
            Sports: 1,
            Gaming: 2,
            Study: 3,
            Creative: 4
        };

        if (
            title === "" ||
            categoryText === "" ||
            !slots ||
            date === "" ||
            time === "" ||
            venue === "" ||
            description === ""
        ) {
            alert("Please complete all event fields.");
            return;
        }

        const eventDate = `${date} ${time}:00`;

        try {
            const response = await fetch("../api/events.php", {
                method: "POST",
                credentials: "include",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    category_id: categoryIds[categoryText],
                    title: title,
                    description: description,
                    venue: venue,
                    event_date: eventDate,
                    max_slots: slots,
                    banner_img: null,
                    recap_video_url: null
                })
            });

            const result = await response.json();

            if (!response.ok) {
                alert(result.error || "Unable to create the event.");
                return;
            }

            alert("Event created successfully.");
            window.location.href = "explore.html";

        } catch (error) {
            console.error(error);
            alert("Unable to connect to the event server.");
        }
    });
}


    // RSVP button
    const rsvpButton = document.querySelector(
        ".details-card .full-button"
    );

    if (rsvpButton) {
        rsvpButton.addEventListener("click", function (event) {
            event.preventDefault();
            alert("The RSVP API is not connected yet.");
        });
    }


    if (eventGrid) {
        loadEvents();
    }

});

// Login and logout navigation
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