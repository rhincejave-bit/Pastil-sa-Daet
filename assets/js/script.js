const categoryFilters = document.querySelectorAll('input[name="menu-category"]');
const menuItems = document.querySelectorAll(".menu-item[data-category]");
const emptyState = document.querySelector("#menu-empty-state");

// Category filter
categoryFilters.forEach((filter) => {
    filter.addEventListener("change", () => {
        let visibleCount = 0;

        menuItems.forEach((item) => {
            const isVisible = filter.value === "all" || item.dataset.category === filter.value;
            item.classList.toggle("d-none", !isVisible);

            if (isVisible) {
                visibleCount += 1;
            }
        });

        emptyState.hidden = visibleCount > 0;
    });
});

// Back to top
const backToTop = document.querySelector(".back-to-top");

if (backToTop) {
    const navbarOffcanvas = document.querySelector("#offcanvasNavbar");
    const deliveryAppsLink = document.querySelector(".delivery-apps-link");
    let isOffcanvasOpen = false;

    const updateBackToTopVisibility = () => {
        let overlapsDeliveryLink = false;

        if (deliveryAppsLink) {
            const backToTopWasHidden = backToTop.classList.contains("d-none");
            backToTop.classList.remove("d-none");
            const backToTopBounds = backToTop.getBoundingClientRect();

            if (backToTopWasHidden) {
                backToTop.classList.add("d-none");
            }

            const deliveryLinkBounds = deliveryAppsLink.getBoundingClientRect();
            overlapsDeliveryLink =
                deliveryLinkBounds.left < backToTopBounds.right &&
                deliveryLinkBounds.right > backToTopBounds.left &&
                deliveryLinkBounds.top < backToTopBounds.bottom &&
                deliveryLinkBounds.bottom > backToTopBounds.top;
        }

        const shouldHide = window.scrollY < 200 || isOffcanvasOpen || overlapsDeliveryLink;
        backToTop.classList.toggle("d-none", shouldHide);
    };

    window.addEventListener("scroll", updateBackToTopVisibility, { passive: true });
    window.addEventListener("resize", updateBackToTopVisibility, { passive: true });

    if (navbarOffcanvas) {
        navbarOffcanvas.addEventListener("show.bs.offcanvas", () => {
            isOffcanvasOpen = true;
            updateBackToTopVisibility();
        });

        navbarOffcanvas.addEventListener("hidden.bs.offcanvas", () => {
            isOffcanvasOpen = false;
            updateBackToTopVisibility();
        });
    }

    updateBackToTopVisibility();
}

const passwordToggles = document.querySelectorAll(".signin-password-toggle[data-password-target]");

passwordToggles.forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    const targetId = toggle.dataset.passwordTarget;
    const passwordInput = targetId ? document.getElementById(targetId) : null;

    if (!(passwordInput instanceof HTMLInputElement)) {
        throw new Error("Password toggle target is missing or is not an input.");
    }

    toggle.addEventListener("click", () => {
        const shouldShowPassword = passwordInput.type === "password";
        passwordInput.type = shouldShowPassword ? "text" : "password";
        toggle.textContent = shouldShowPassword ? "Hide" : "Show";
        toggle.setAttribute("aria-label", shouldShowPassword ? "Hide password" : "Show password");
        toggle.setAttribute("aria-pressed", String(shouldShowPassword));
    });
});

// --- CSRF Protection ---

let csrfToken = null;
async function fetchCsrfToken() {
    try {
        const response = await fetch("../csrf-token.php", { cache: "no-store", credentials: "same-origin" });
        if (response.ok) {
            const data = await response.json();
            csrfToken = data.csrf_token || null;
            return csrfToken;
        }
    } catch (e) {}
    return null;
}

// Initialize CSRF token
fetchCsrfToken().then(token => {
    if (token) {
        window.csrfToken = token;
    }
});

// --- Customer accounts ---

const AUTH_URL = "../include/customer-auth.php";

async function sendAuth(data) {
    if (!csrfToken) {
        await fetchCsrfToken();
    }
    const post = (token) => fetch(AUTH_URL, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({ ...data, csrf_token: token })
    });
    let response = await post(csrfToken);
    if (response.status === 403) {
        // Stale/missing token (e.g. cached old page, session rotated): fetch a
        // fresh token for this session and resend once before giving up.
        const fresh = await fetchCsrfToken();
        if (fresh) {
            response = await post(fresh);
        }
    }
    return response.json();
}

// Sign-in form
function connectAuthForm(form, action, nextPage, extra = {}) {
    if (!(form instanceof HTMLFormElement)) return;
    const status = form.querySelector(".signin-status");
    const button = form.querySelector(".signin-submit");

    form.addEventListener("submit", async (event) => {
        event.preventDefault();
        button.disabled = true;
        status.hidden = true;
        try {
            const result = await sendAuth({ ...Object.fromEntries(new FormData(form)), ...extra, action });
            if (result.success) {
                // Registration: carry the address to the verification page so
                // Resend can identify the account (the session is NOT signed in
                // until the email is verified).
                if (action === "register") {
                    const email = (new FormData(form)).get("email") || "";
                    window.location.href = "verify-email-required.html?email=" + encodeURIComponent(String(email));
                    return;
                }
                window.location.href = nextPage;
                return;
            }
            // Registration with a created account but failed mail delivery:
            // the account exists, so still route to the verification page.
            if (action === "register" && result.email_sent === false && result.user_id) {
                const email = (new FormData(form)).get("email") || "";
                window.location.href = "verify-email-required.html?email=" + encodeURIComponent(String(email)) + "&sent=0";
                return;
            }
            status.textContent = result.message;
        } catch (error) {
            status.textContent = "Could not connect. Check that Apache and MySQL are running.";
        }
        status.hidden = false;
        button.disabled = false;
    });
}

connectAuthForm(document.querySelector("#signin-form"), "login", "menu.php");
connectAuthForm(document.querySelector("#forgot-form"), "forgot", "reset-link-sent.html");

const createAccountForm = document.querySelector("#create-account-form");

if (createAccountForm instanceof HTMLFormElement) {
    const accountPassword = createAccountForm.querySelector("#create-account-password");
    const confirmPassword = createAccountForm.querySelector("#create-account-confirm-password");

    const validatePasswordMatch = () => {
        const passwordsMatch =
            !confirmPassword.value || confirmPassword.value === accountPassword.value;
        confirmPassword.setCustomValidity(passwordsMatch ? "" : "Passwords do not match.");
    };

    accountPassword.addEventListener("input", validatePasswordMatch);
    confirmPassword.addEventListener("input", validatePasswordMatch);
    connectAuthForm(createAccountForm, "register", "account-created.html");
}

const resetForm = document.querySelector("#reset-form");

if (resetForm instanceof HTMLFormElement) {
    const token = new URLSearchParams(window.location.search).get("token") || "";
    const newPassword = resetForm.querySelector("#reset-password");
    const repeatPassword = resetForm.querySelector("#reset-confirm-password");
    const checkMatch = () => {
        const matches = !repeatPassword.value || repeatPassword.value === newPassword.value;
        repeatPassword.setCustomValidity(matches ? "" : "Passwords do not match.");
    };
    newPassword.addEventListener("input", checkMatch);
    repeatPassword.addEventListener("input", checkMatch);
    connectAuthForm(resetForm, "reset", "sign-in.php?reset=1", { token });
}

// Password changed message
const signinNotice = document.querySelector("#signin-status");

if (signinNotice && new URLSearchParams(window.location.search).has("reset")) {
    signinNotice.textContent = "Password changed. You can sign in now.";
    signinNotice.hidden = false;
}

// Sign-in and sign-out link
const signInLinks = document.querySelectorAll("a.sign-in-btn");

if (signInLinks.length) {
    fetch(AUTH_URL, { cache: "no-store" })
        .then((response) => response.json())
        .then(({ name }) => {
            if (!name) return;
            signInLinks.forEach((link) => {
                link.textContent = "Sign out";
                link.title = "Signed in as " + name;
                link.addEventListener("click", async (event) => {
                    event.preventDefault();
                    await sendAuth({ action: "logout" });
                    window.location.href = "index.php";
                });
            });
        })
        .catch(() => {});
}

// Menu photo preview
document.addEventListener("click", (event) => {
    const photo = event.target.closest("img.card-img-top.menu");
    if (!photo) return;

    const viewer = document.createElement("dialog");
    viewer.className = "photo-viewer";

    const full = document.createElement("img");
    full.src = photo.src;
    full.alt = photo.alt;
    viewer.append(full);

    viewer.addEventListener("click", () => viewer.close());
    viewer.addEventListener("close", () => viewer.remove());

    document.body.append(viewer);
    viewer.showModal();
});

// --- Add to Order ---

let cart = [];

document.getElementById("menu-items")?.addEventListener("click", (e) => {
    if (!e.target.closest(".add")) return;

    const card = e.target.closest(".menu-item");
    const id = card.querySelector("[data-id]").dataset.id;
    const name = card.querySelector(".card-title").textContent.trim();
    const priceText = card.querySelector(".pricerow p").textContent.trim();
    const price = parseFloat(priceText.replace("₱", "").replace(/,/g, ""));

    const existing = cart.find(item => item.id === id);
    if (existing) {
        existing.qty++;
    } else {
        cart.push({ id, name, price, qty: 1 });
    }

    renderOrder();
});

function escapeHtml(text) {
    const box = document.createElement("div");
    box.textContent = text;
    return box.innerHTML;
}

function renderOrder() {
    const summary = document.querySelector(".order-summary");
    const totalEl = document.querySelector(".order-total span:last-child");

    if (cart.length === 0) {
        summary.innerHTML = '<p class="text-grey mb-0">No items yet.</p>';
        totalEl.textContent = "₱0.00";
        updateOrderBar();
        return;
    }

    summary.innerHTML = cart.map(item => `
        <div class="order-item d-flex justify-content-between">
        <span>${escapeHtml(item.name)} × ${item.qty}</span>
        <span>₱${(item.price * item.qty).toFixed(2)}</span>
        </div>
    `).join("");

    const total = cart.reduce((sum, item) => sum + item.price * item.qty, 0);
    totalEl.textContent = `₱${total.toFixed(2)}`;
    updateOrderBar();
}

// Order bar
const orderBar = document.querySelector(".order-bar");
const orderPanel = document.querySelector(".order-panel");
let orderPanelVisible = false;

function updateOrderBar() {
    if (!orderBar) return;
    const count = cart.reduce((sum, item) => sum + item.qty, 0);
    const total = cart.reduce((sum, item) => sum + item.price * item.qty, 0);
    orderBar.querySelector(".order-bar-count").textContent = count + (count === 1 ? " item" : " items");
    orderBar.querySelector(".order-bar-total").textContent = `₱${total.toFixed(2)}`;
    orderBar.hidden = count === 0 || orderPanelVisible;
}

if (orderBar && orderPanel && "IntersectionObserver" in window) {
    new IntersectionObserver(entries => {
        orderPanelVisible = entries[0].isIntersecting;
        updateOrderBar();
    }).observe(orderPanel);
}

// Order again
const orderConfigEl = document.querySelector("#order-config");
const orderConfig = orderConfigEl ? JSON.parse(orderConfigEl.textContent) : {};
const reorderData = document.querySelector("#reorder-data");

if (reorderData) {
    const { items, skipped, note: skippedNote } = JSON.parse(reorderData.textContent);
    cart = items;
    renderOrder();
    if (skipped) {
        const note = document.createElement("p");
        note.className = "small text-danger";
        note.setAttribute("role", "status");
        note.textContent = skippedNote || "Some items from that order are not available now, so they were not added.";
        document.querySelector(".order-summary").after(note);
    }
    history.replaceState(null, "", "menu.php");
}

// --- Service type ---

const timeLabel = document.getElementById("time-label");
const guestsField = document.getElementById("guests-field");

function updateService() {
    const checked = document.querySelector('input[name="service"]:checked');
    if (!checked || !timeLabel || !guestsField) return;
    const dineIn = checked.value === "dine-in";
    timeLabel.textContent = dineIn ? "Arrival time" : "Pick-up time";
    guestsField.hidden = !dineIn;
}

document.querySelectorAll('input[name="service"]').forEach(radio => radio.addEventListener("change", updateService));
updateService();

// --- Place Order ---

document.querySelector(".place-order-btn")?.addEventListener("click", async (event) => {
    const orderButton = event.currentTarget;
    if (cart.length === 0) {
        alert("Your order is empty.");
        return;
    }

    const name = document.getElementById("name").value.trim();
    const mobile = document.getElementById("mobile-num").value.trim();
    const pickupTime = document.getElementById("pick-up-time").value;
    const service = document.querySelector('input[name="service"]:checked').value;

    const guests = parseInt(document.getElementById("guests")?.value, 10);

    if (!name || !mobile || !pickupTime) {
        alert("Please fill in all fields.");
        return;
    }

    if (service === "dine-in" && !(guests >= 1 && guests <= 20)) {
        alert("Enter the number of guests (1 to 20).");
        return;
    }

    orderButton.disabled = true;

    if (!csrfToken) {
        await fetchCsrfToken();
    }

    const placeOrder = async () => {
        const formData = {
            items: cart,
            name,
            mobile,
            pickupTime: pickupTime,
            service,
            guests,
            csrf_token: csrfToken,
            submission_token: orderConfig.submission_token || ''
        };

        let res = await fetch("../include/place_order.php", {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(formData)
        });

        // Refresh CSRF token on 403 and retry once (fresh token this time)
        if (res.status === 403) {
            formData.csrf_token = await fetchCsrfToken();
            res = await fetch("../include/place_order.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify(formData)
            });
        }

        const data = await res.json();

        if (data.success) {
            cart = [];
            renderOrder();
            window.lastOrderId = data.order_number || data.id || data.redirect || null;
            window.location.href = data.redirect || "order-placed.php";
        } else {
            alert(data.message || "Something went wrong.");
        }
    };

    // Poll order status after placement
    const orderStatusPoll = setInterval(async () => {
        if (!window.lastOrderId) return;
        try {
            const res = await fetch(`../include/order-status.php?order_id=${window.lastOrderId}`, {
                cache: "no-store"
            });
            const data = await res.json();
            if (data.status) {
                const statusEl = document.querySelector(`[data-order-id="${window.lastOrderId}"] .order-status`);
                if (statusEl) statusEl.textContent = data.status;

                // Terminal statuses stop the poll (DB enum values)
                const terminal = ['completed', 'customer_cancelled', 'expired', 'no_show'];
                if (terminal.includes(data.status)) {
                    clearInterval(orderStatusPoll);
                }
            }
        } catch (e) {}
    }, 3000);

    setTimeout(() => clearInterval(orderStatusPoll), 300000); // stop after 5 min

    placeOrder();
});

// --- Admin: Update order status ---

// Admin order status update function
window.updateOrderStatus = async function(orderId, newStatus) {
    if (!confirm(`Update order ${orderId} status to "${newStatus}"?`)) return;

    if (!csrfToken) {
        await fetchCsrfToken();
    }

    const postStatus = (token) => fetch("../include/admin-order-status.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({
            order_id: orderId,
            status: newStatus,
            csrf_token: token || ''
        })
    });

    let response = await postStatus(csrfToken);
    if (response.status === 403) {
        response = await postStatus(await fetchCsrfToken());
    }
    return response.json()
    .then(data => {
        if (data.success) {
            alert(`Order ${orderId} status updated to ${newStatus}.`);
        } else {
            alert(data.message || "Failed to update status.");
        }
    })
    .catch(() => alert("Network error. Try again."));
};

// --- My Orders status filter ---

const orderFilters = document.querySelectorAll('input[name="order-status"]');

orderFilters.forEach((filter) => {
    filter.addEventListener("change", () => {
        let visibleCount = 0;
        document.querySelectorAll(".order-record").forEach((order) => {
            const isVisible = filter.value === "all" || order.dataset.orderStatus === filter.value;
            order.classList.toggle("d-none", !isVisible);
            if (isVisible) visibleCount += 1;
        });
        document.querySelector("#orders-empty-state").hidden = visibleCount > 0;
    });
});
