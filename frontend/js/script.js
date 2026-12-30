document.addEventListener("DOMContentLoaded", function () {

    const isHomePage =
        document.getElementById("homeEventGrid") !== null;

    const API_URL = isHomePage
        ? "../api/events.php?scope=next48h"
        : "../api/events.php?scope=all";

    const searchInput = document.querySelector(".filter-section input");
    const filterSelects = document.querySelectorAll(".filter-section select");
    const eventGrid = document.querySelector(".event-grid");
    // Automatically select the category from the Home page
const selectedFromHome = new URLSearchParams(
    window.location.search
).get("category");

if (selectedFromHome && filterSelects[0]) {

    const matchingOption = Array.from(
        filterSelects[0].options
    ).find(function (option) {
        return option.textContent.trim().toLowerCase() ===
            selectedFromHome.toLowerCase();
    });

    if (matchingOption) {
        filterSelects[0].value = matchingOption.value;
    }
}
    if (isHomePage && eventGrid) {
    eventGrid.addEventListener("click", function (event) {
        const card = event.target.closest(".event-card");

        if (!card || event.target.closest("a")) {
            return;
        }

        const detailsLink = card.querySelector(
            'a[href^="event-details.html?id="]'
        );

        if (detailsLink) {
            window.location.href = detailsLink.href;
        }
    });
}

    function escapeHTML(value) {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function formatDate(dateValue) {
        const date = new Date(String(dateValue).replace(" ", "T"));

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
        const date = new Date(String(dateValue).replace(" ", "T"));

        if (Number.isNaN(date.getTime())) {
            return "";
        }

        return date.toLocaleTimeString("en-MY", {
            hour: "numeric",
            minute: "2-digit"
        });
    }

    // Uploaded banners are stored relative to the project root.
    function bannerURL(value) {
        const path = String(value || "")
            .trim()
            .replace(/\\/g, "/");

        if (!path) {
            return "";
        }

        const projectRoot = new URL("../", window.location.href);

        const url = path.startsWith("uploads/")
            ? new URL(path, projectRoot)
            : new URL(path, window.location.href);

        return ["http:", "https:"].includes(url.protocol)
            ? url.href
            : "";
    }

    function updateEventCount(count) {
        const heading = document.querySelector(".section-heading h2");

        if (heading && /SideQuests? found/i.test(heading.textContent)) {
            heading.textContent = `${count} SideQuests found`;
        }
    }

    function displayEvents(events) {
        if (!eventGrid) {
            return;
        }

        if (events.length === 0) {
            updateEventCount(0);

            eventGrid.innerHTML = `
                <p class="no-events">
                    No events are available at the moment.
                </p>
            `;

            return;
        }

        eventGrid.innerHTML = events.map(function (event) {
            const imageURL = bannerURL(event.banner_img);

            const image = imageURL
                ? `
                    <img
                        src="${escapeHTML(imageURL)}"
                        alt="${escapeHTML(event.title)}"
                    >
                  `
                : "";

            return `
                <article class="event-card">
                    <div
                        class="event-image"
                        style="background-color: #e9f1eb;"
                    >
                        ${image}

                        <span>
                            ${escapeHTML(event.category_name)}
                        </span>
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

        eventGrid.querySelectorAll("img").forEach(function (image) {
            image.addEventListener("error", function () {
                image.remove();
            }, { once: true });
        });

        filterEvents();
    }

    async function loadEvents() {
        if (!eventGrid) {
            return;
        }

        try {
            const response = await fetch(API_URL, {
                cache: "no-store"
            });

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
            ? searchInput.value.toLowerCase().trim()
            : "";

        const selectedCategory = filterSelects[0]
            ? filterSelects[0].value.toLowerCase()
            : "all categories";

        const eventCards = document.querySelectorAll(
            ".event-grid .event-card"
        );

        let visibleCount = 0;

        eventCards.forEach(function (card) {
            const cardText = card.textContent.toLowerCase();

            const matchesSearch = cardText.includes(searchText);

            const matchesCategory =
                selectedCategory === "" ||
                selectedCategory === "all" ||
                selectedCategory === "all categories" ||
               card.querySelector(".event-image span")
    ?.textContent.trim().toLowerCase() === selectedCategory;

            const visible = matchesSearch && matchesCategory;

            card.style.display = visible ? "block" : "none";

            if (visible) {
                visibleCount += 1;
            }
        });

        updateEventCount(visibleCount);
    }

    if (searchInput) {
        searchInput.addEventListener("input", filterEvents);
    }

    filterSelects.forEach(function (select) {
        select.addEventListener("change", filterEvents);
    });

    // Login
    const loginForm = document.querySelector(".login-form form");

    if (loginForm) {
        loginForm.addEventListener("submit", async function (event) {
            event.preventDefault();

            const email = document
                .querySelector("#login-email")
                .value.trim();

            const password = document
                .querySelector("#login-password")
                .value;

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

                alert(
                    "Login successful. Welcome, " +
                    result.user.full_name +
                    "!"
                );

                window.location.href = "index.html";
            } catch (error) {
                console.error(error);
                alert("Unable to connect to the login server.");
            }
        });
    }

    // Registration
    const registerForm = document.querySelector(".register-form form");

    if (registerForm) {
        registerForm.addEventListener("submit", async function (event) {
            event.preventDefault();

            const fullName = document
                .querySelector("#full-name")
                .value.trim();

            const matricNo = document
                .querySelector("#matric-number")
                .value.trim();

            const email = document
                .querySelector("#register-email")
                .value.trim();

            const password = document
                .querySelector("#register-password")
                .value;

            const confirmPassword = document
                .querySelector("#confirm-password")
                .value;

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

    // Host Event and banner upload
    const eventForm = document.querySelector(".event-form");

    if (eventForm) {
        let submitting = false;
        let pendingEventId = null;

        async function readEventResponse(response) {
            const text = await response.text();
            let result;

            try {
                result = JSON.parse(text);
            } catch (error) {
                throw new Error(
                    `Server returned an invalid response (HTTP ${response.status}). ` +
                    "Check Apache, PHP and the API file."
                );
            }

            if (!response.ok) {
                throw new Error(
                    result.error ||
                    `Request failed (HTTP ${response.status}).`
                );
            }

            return result;
        }

        eventForm.addEventListener("submit", async function (event) {
            event.preventDefault();

            if (submitting) {
                return;
            }

            const title = document
                .querySelector("#event-title")
                .value.trim();

            const categoryText = document
                .querySelector("#category")
                .value;

            const slots = Number(
                document.querySelector("#slots").value
            );

            const date = document.querySelector("#date").value;
            const time = document.querySelector("#time").value;

            const venue = document
                .querySelector("#venue")
                .value.trim();

            const description = document
                .querySelector("#description")
                .value.trim();

            const bannerInput = eventForm.querySelector(
                'input[type="file"]'
            );

            const banner = bannerInput?.files?.[0] || null;

            const submitButton = eventForm.querySelector(
                '[type="submit"]'
            );

            const categoryIds = {
                Sports: 1,
                Gaming: 2,
                Study: 3,
                Creative: 4
            };

            if (
                title === "" ||
                categoryText === "" ||
                !Number.isInteger(slots) ||
                slots < 1 ||
                !categoryIds[categoryText] ||
                date === "" ||
                time === "" ||
                venue === "" ||
                description === ""
            ) {
                alert("Please complete all event fields.");
                return;
            }

            if (description.length > 600) {
                alert("Description must be 600 characters or fewer.");
                return;
            }

            if (banner) {
                if (!/\.(jpe?g|png)$/i.test(banner.name)) {
                    alert("Please select a JPG or PNG banner.");
                    return;
                }

                if (banner.size > 5 * 1024 * 1024) {
                    alert("Banner must be 5 MB or smaller.");
                    return;
                }
            }

            const formattedTime = time.length === 5
                ? time + ":00"
                : time;

            const eventDate = `${date} ${formattedTime}`;

            submitting = true;

            const originalButtonText = submitButton?.textContent;

            if (submitButton) {
                submitButton.disabled = true;

                submitButton.textContent = pendingEventId
                    ? "Retrying banner..."
                    : "Publishing...";
            }

            try {
                // Create the event only once.
                if (pendingEventId === null) {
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

                    const result = await readEventResponse(response);
                    const newId = Number(result.event_id);

                    if (!Number.isSafeInteger(newId) || newId < 1) {
                        alert(
                            "The event was created, but the API did not " +
                            "return event_id. Check Manage Events before " +
                            "publishing again."
                        );

                        window.location.href = "manage-events.html";
                        return;
                    }

                    pendingEventId = newId;
                }

                // Upload the selected banner for the saved event.
                if (banner) {
                    if (submitButton) {
                        submitButton.textContent = "Uploading banner...";
                    }

                    const formData = new FormData();

                    formData.append(
                        "event_id",
                        String(pendingEventId)
                    );

                    formData.append("banner", banner);

                    const uploadResponse = await fetch(
                        "../api/upload_banner.php",
                        {
                            method: "POST",
                            credentials: "include",
                            body: formData
                        }
                    );

                    // The browser sets multipart/form-data automatically.
                    await readEventResponse(uploadResponse);
                }

                alert(
                    banner
                        ? "Event and banner published successfully."
                        : "Event created successfully."
                );

                window.location.href = "explore.html";
            } catch (error) {
                console.error(error);

                if (pendingEventId !== null) {
                    alert(
                        "Your event is saved, but the banner upload failed. " +
                        error.message +
                        " Keep this page open, select the banner and " +
                        "press Publish again to retry. " +
                        "The event will not be created again."
                    );
                } else {
                    alert(
                        error.message ||
                        "Unable to connect to the event server."
                    );
                }
            } finally {
                submitting = false;

                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.textContent = originalButtonText;
                }
            }
        });
    }

    // RSVP is handled by the Event Details page's existing script.

    if (eventGrid) {
        loadEvents();
    }
});

// Login and logout navigation
document.addEventListener("DOMContentLoaded", async function () {
    // Avoid duplicate logout handlers on pages already using logout.js.
    const hasLogoutScript = Array.from(document.scripts).some(
        function (script) {
            return /\/logout\.js(?:[?#]|$)/.test(script.src);
        }
    );

    if (hasLogoutScript) {
        return;
    }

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

                let loggingOut = false;

                link.addEventListener("click", async function (event) {
                    event.preventDefault();

                    if (loggingOut) {
                        return;
                    }

                    loggingOut = true;

                    try {
                        const logoutResponse = await fetch(
                            "../api/logout.php",
                            {
                                method: "POST",
                                credentials: "include",
                                headers: {
                                    "Content-Type": "application/json"
                                },
                                body: JSON.stringify({})
                            }
                        );

                        const logoutResult = await logoutResponse.json();

                        if (!logoutResponse.ok) {
                            alert(
                                logoutResult.error ||
                                "Unable to log out."
                            );

                            return;
                        }

                        alert("Logout successful.");
                        window.location.href = "login-register.html";
                    } catch (error) {
                        console.error(error);
                        alert("Unable to connect to the logout server.");
                    } finally {
                        loggingOut = false;
                    }
                });
            });
        }
    } catch (error) {
        console.error("Session check failed:", error);
    }
});