/**
 * library-sys.js — LibrarySys main application
 *
 * Boot sequence:
 *   1. module-bridge.js dispatches "module:ready" after SSO resolves
 *   2. This file injects the full HTML shell, loads data, renders, wires events
 *   3. Loader hidden only after data loads successfully
 */

window.__LIBRARY_SYS_LOADED__ = window.__LIBRARY_SYS_LOADED__ || false;

(function () {
    if (window.__LIBRARY_SYS_LOADED__) {
        console.warn("[library-sys] Already loaded — skipping.");
        return;
    }
    window.__LIBRARY_SYS_LOADED__ = true;
    console.log("[library-sys] Script loaded.");

    // ── Helpers ───────────────────────────────────────────────────────────────
    function showInitError(msg) {
        console.error("[library-sys] Init error:", msg);
        const el = document.getElementById("library-sys-loader-error");
        if (el) { el.style.display = "block"; el.textContent = msg; }
    }

    function esc(s) {
        return String(s ?? "")
            .replace(/&/g,"&amp;").replace(/</g,"&lt;")
            .replace(/>/g,"&gt;").replace(/"/g,"&quot;");
    }

    function fmtDate(d) {
        if (!d) return "—";
        return new Date(d).toLocaleDateString("en-PH",{year:"numeric",month:"short",day:"numeric"});
    }

    function fmtTime(d) {
        if (!d) return "—";
        return new Date(d).toLocaleTimeString("en-PH",{hour:"2-digit",minute:"2-digit"});
    }

    function initials(name) {
        return (name || "?").split(" ").map(w => w[0]).join("").toUpperCase().slice(0,2);
    }

    function logColor(type) {
        return {green:"#16a34a",blue:"#2563eb",red:"#dc2626",amber:"#d97706",purple:"#7c3aed",gray:"#9ca3af"}[type] || "#9ca3af";
    }

    function timeAgo(iso) {
        if (!iso) return "";
        const diff = Math.floor((Date.now() - new Date(iso)) / 1000);
        if (diff < 60)   return "just now";
        if (diff < 3600) return Math.floor(diff/60) + "m ago";
        if (diff < 86400)return Math.floor(diff/3600) + "h ago";
        return fmtDate(iso);
    }

    // ── SSO events ────────────────────────────────────────────────────────────
    window.addEventListener("module:error", function (e) {
        showInitError("Authentication failed: " + (e.detail.error || e.detail.reason || "unknown"));
    });

    window.addEventListener("module:ready", async function (e) {
        console.log("[library-sys] module:ready received. Booting.");
        try {
            await bootApp(e.detail.user, e.detail.embedded);
        } catch (err) {
            showInitError(err?.message || "Failed to load. Check the console.");
        }
    });

    // ── Boot ──────────────────────────────────────────────────────────────────
    async function bootApp(user, embedded) {
        const API_BASE  = window.LIBRARY_SYS_API_BASE || "";
        let csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
        const portalUser = user || window.PORTAL_USER || null;
        const ssoToken = (window.__DEORIS_MODULE_READY_DETAIL__ && window.__DEORIS_MODULE_READY_DETAIL__.token) || window.SSO_TOKEN || null;

        // In module mode the bridge fires module:ready with user=null and
        // token set. We need the token to exchange first; skip the identity
        // guard until after syncPortalSession() hydrates the session.
        if (!ssoToken && !portalUser?.id) {
            throw new Error("DEORIS portal identity is required.");
        }

        const state = {
            page:              "dashboard",
            role:              portalUser?.role || "student",
            userEmail:         (portalUser?.email || "").toLowerCase(),
            userName:          portalUser?.name || "Guest",
            deorisUserId:      portalUser?.id || null,
            books:             [],
            borrowerDirectory: [],
            visits:            [],
            transactions:      [],
            penalties:         [],
            notifications:     [],
            unreadCount:       0,
            stats:             {},
            activityLog:       [],
        };

        // ── API ───────────────────────────────────────────────────────────────
        async function api(url, opts = {}) {
            const res = await fetch(url, {
                credentials: "include",
                headers: {
                    "Content-Type":     "application/json",
                    "X-CSRF-TOKEN":     csrfToken,
                    "X-Requested-With": "XMLHttpRequest",
                    ...(opts.headers || {}),
                },
                ...opts,
            });
            if (res.status === 204) return null;
            const text = await res.text();
            if (!res.ok) {
                let msg = text || "Request failed";
                try { msg = JSON.parse(text).message || msg; } catch (_) {}
                throw new Error(msg);
            }
            return text ? JSON.parse(text) : null;
        }

        async function syncPortalSession() {
            let response;
            if (portalUser?.id) {
                response = await api(`${API_BASE}/library-sys/api/sso/session`, {
                    method: "POST",
                    body: JSON.stringify({
                        id:    portalUser.id,
                        name:  portalUser.name,
                        email: portalUser.email,
                        role:  portalUser.role || "student",
                    }),
                });
            } else if (ssoToken) {
                response = await api(`${API_BASE}/library-sys/api/sso/exchange`, {
                    method: "POST",
                    body: JSON.stringify({
                        token: ssoToken,
                        embedded: !!embedded,
                    }),
                });
            } else {
                throw new Error("DEORIS portal identity is required.");
            }

            if (response?.csrfToken) {
                csrfToken = response.csrfToken;
                const meta = document.querySelector('meta[name="csrf-token"]');
                if (meta) meta.setAttribute("content", csrfToken);
            }
        }

        async function loadData() {
            const p = await api(`${API_BASE}/library-sys/api/bootstrap`);
            state.role              = p.role || state.role;
            state.books             = p.books || [];
            state.borrowerDirectory = p.borrowerDirectory || [];
            state.visits            = p.visits || [];
            state.transactions      = p.transactions || [];
            state.penalties         = p.penalties || [];
            state.notifications     = p.notifications || [];
            state.unreadCount       = p.unreadCount || 0;
            state.stats             = p.stats || {};
            state.activityLog       = p.activityLog || [];
            state.deorisUserId      = p.deorisUserId || state.deorisUserId;
            if (p.currentUser?.name)  state.userName  = p.currentUser.name;
            if (p.currentUser?.email) state.userEmail = p.currentUser.email;
        }

        function borrowerPickOptions() {
            return (state.borrowerDirectory || []).map(b => `
                <option value="${b.deoris_user_id}"
                    data-name="${esc(b.user_name)}"
                    data-email="${esc(b.user_email)}">
                    ${esc(b.user_name)} (${esc(b.user_email)})
                </option>`).join("");
        }

        function readBorrowerFromForm(form) {
            const pick = form.querySelector("[name=borrower_pick]");
            if (pick && pick.value) {
                const opt = pick.selectedOptions[0];
                return {
                    deoris_user_id: parseInt(pick.value, 10),
                    user_name:      opt.dataset.name,
                    user_email:     opt.dataset.email,
                };
            }
            return {
                deoris_user_id: parseInt(form.querySelector("[name=deoris_user_id]").value, 10),
                user_name:      form.querySelector("[name=user_name]").value.trim(),
                user_email:     form.querySelector("[name=user_email]").value.trim().toLowerCase(),
            };
        }

        function borrowerFieldsHtml() {
            if (state.role === "student") {
                return `
                <div class="identity-card">
                    <div class="identity-avatar">${esc(initials(state.userName))}</div>
                    <div>
                        <strong>${esc(state.userName)}</strong>
                        <span>${esc(state.userEmail)}</span>
                        <small>Borrowing under your DEORIS account</small>
                    </div>
                </div>
                <input type="hidden" name="deoris_user_id" value="${state.deorisUserId}">
                <input type="hidden" name="user_name" value="${esc(state.userName)}">
                <input type="hidden" name="user_email" value="${esc(state.userEmail)}">`;
            }

            return `
                <div class="form-group">
                    <label>Quick select (optional)</label>
                    <select class="field select-field" name="borrower_pick">
                        <option value="">— Enter DEORIS user manually —</option>
                        ${borrowerPickOptions()}
                    </select>
                </div>
                <div class="grid-2">
                    <div class="form-group">
                        <label>DEORIS User ID <span style="color:#dc2626">*</span></label>
                        <input class="field" name="deoris_user_id" type="number" min="1"
                            value="${state.role === "student" ? state.deorisUserId : ""}">
                    </div>
                    <div class="form-group">
                        <label>Full name <span style="color:#dc2626">*</span></label>
                        <input class="field" name="user_name"
                            value="${state.role === "student" ? esc(state.userName) : ""}">
                    </div>
                </div>
                <div class="form-group">
                    <label>Email <span style="color:#dc2626">*</span></label>
                    <input class="field" name="user_email" type="email"
                        value="${state.role === "student" ? esc(state.userEmail) : ""}">
                </div>`;
        }

        // ── Inject shell ──────────────────────────────────────────────────────
        const root = document.getElementById("library-sys-root");
        root.style.cssText = "min-height:100vh;display:block;background:#F4F6F9;";
        root.innerHTML = buildShell();

        await syncPortalSession();
        await loadData();
        renderAll();
        wireGlobal();

        // Hide loader
        const loader = document.getElementById("library-sys-loader");
        if (loader) loader.style.display = "none";
        console.log("[library-sys] Boot complete.");

        // ── Shell HTML ────────────────────────────────────────────────────────
        function buildShell() {
            return `
            <div class="app-shell">
                <!-- Body wrap -->
                <div class="body-wrap">
                    <nav class="module-nav" aria-label="LibrarySys navigation">
                        <div class="module-nav-inner">
                            <ul class="menu" id="ls-menu"></ul>
                        </div>
                    </nav>

                    <!-- Content -->
                    <main class="content">
                        <div class="container" id="ls-content"></div>
                    </main>
                </div>
            </div>`;
        }

        // ── Render ────────────────────────────────────────────────────────────
        function renderAll() {
            renderMenu();
            renderPage();
        }

        function canManageLibrary() {
            return state.role === "admin" || state.role === "librarian";
        }

        function getPages() {
            const pages = [{ id:"dashboard", icon:"🏠", label:"Dashboard" }];
            if (canManageLibrary()) {
                pages.push({ id:"visits",       icon:"📅", label:"Visits" });
                pages.push({ id:"books",        icon:"📚", label:"Books" });
                pages.push({ id:"transactions", icon:"🔄", label:"Transactions" });
                pages.push({ id:"penalties",    icon:"⚠️",  label:"Penalties" });
                pages.push({ id:"inventory",    icon:"📦", label:"Inventory" });
            } else {
                pages.push({ id:"catalog",      icon:"📚", label:"Catalog" });
                pages.push({ id:"my-books",     icon:"📖", label:"My Books" });
                pages.push({ id:"my-penalties", icon:"⚠️",  label:"My Penalties" });
            }
            return pages;
        }

        function renderMenu() {
            const menu = document.getElementById("ls-menu");
            if (!menu) return;
            menu.innerHTML = getPages().map(p => `
                <li><button class="tab-btn ${state.page === p.id ? "active" : ""}" data-page="${p.id}">
                    <span>${p.icon}</span><span class="label">${p.label}</span>
                </button></li>
            `).join("");
        }

        function renderPage() {
            const el = document.getElementById("ls-content");
            if (!el) return;
            if (!getPages().some(p => p.id === state.page)) {
                state.page = "dashboard";
                renderMenu();
            }
            switch (state.page) {
                case "dashboard":    el.innerHTML = pageDashboard();    break;
                case "books":        el.innerHTML = pageBooks();        break;
                case "visits":       el.innerHTML = pageVisits();       break;
                case "transactions": el.innerHTML = pageTransactions(); break;
                case "penalties":    el.innerHTML = pagePenalties();    break;
                case "inventory":    el.innerHTML = pageInventory();    break;
                case "catalog":      el.innerHTML = pageCatalog();      break;
                case "my-books":     el.innerHTML = pageMyBooks();      break;
                case "my-penalties": el.innerHTML = pageMyPenalties();  break;
                default:             el.innerHTML = pageDashboard();
            }
            wirePageEvents();
        }

        // ── Page: Dashboard ───────────────────────────────────────────────────
        function pageDashboard() {
            const s = state.stats;
            const canManage = canManageLibrary();
            const borrowedLabel = canManage ? "Borrowed" : "My Active";
            const borrowedValue = canManage ? (s.borrowed_books ?? 0) : (s.my_active_borrows ?? 0);
            const borrowedHelp = canManage ? "Currently out" : "Books with you";
            const riskLabel = canManage ? "Overdue" : "My Penalties";
            const riskValue = canManage ? (s.overdue_books ?? 0) : (s.my_unpaid_penalties ?? 0);
            const riskHelp = canManage ? "Past due date" : "Unpaid balance items";
            const readyTitles = state.books.filter(b => b.available_copies > 0).length;
            const visitLabel = canManage ? "Today's Visits" : "Ready Titles";
            const visitValue = canManage ? (s.today_visits ?? 0) : readyTitles;
            const visitHelp = canManage ? "Check-ins today" : "Available to borrow";
            return `
            <div class="page-head dash-hero">
                <div>
                    <span class="hero-kicker">${canManage ? "Library operations" : "Student library profile"}</span>
                    <h1>Dashboard</h1>
                    <p>Welcome back, ${esc(state.userName)}</p>
                </div>
                <div class="hero-meta">
                    <span class="page-tag">${esc(state.role)}</span>
                </div>
            </div>

            <div class="library-status-strip">
                <div>
                    <span>Available Copies</span>
                    <strong>${state.books.reduce((sum, b) => sum + (b.available_copies || 0), 0)}</strong>
                </div>
                <div>
                    <span>${canManage ? "Active Visits" : "Ready Titles"}</span>
                    <strong>${canManage ? state.visits.filter(v => !v.time_out).length : readyTitles}</strong>
                </div>
                <div>
                    <span>${canManage ? "Unpaid Fines" : "Borrow Limit"}</span>
                    <strong>${canManage ? (state.stats.unpaid_penalties ?? 0) : `${Math.max(0, 3 - (state.stats.my_active_borrows ?? 0))} left`}</strong>
                </div>
            </div>

            <div class="stats-grid">
                <div class="panel stat">
                    <div class="stat-row">
                        <div>
                            <h4>Total Books</h4>
                            <h2>${s.total_books ?? 0}</h2>
                            <p>In catalog</p>
                        </div>
                        <div class="icon-box icon-burgundy">📚</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div>
                            <h4>${borrowedLabel}</h4>
                            <h2>${borrowedValue}</h2>
                            <p>${borrowedHelp}</p>
                        </div>
                        <div class="icon-box icon-gold">🔄</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div>
                            <h4>${riskLabel}</h4>
                            <h2 style="color:#dc2626">${riskValue}</h2>
                            <p>${riskHelp}</p>
                        </div>
                        <div class="icon-box icon-red">⚠️</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div>
                            <h4>${visitLabel}</h4>
                            <h2>${visitValue}</h2>
                            <p>${visitHelp}</p>
                        </div>
                        <div class="icon-box icon-green">📅</div>
                    </div>
                </div>
            </div>

            ${canManage ? `
            <div class="panel quick-panel">
                <div class="section-title"><div class="bar"></div>Quick Actions</div>
                <div class="quick-actions">
                    <button class="quick-action-card tab-btn" data-page="visits"><span>📅</span><strong>Manage Visits</strong><small>Check students in and out</small></button>
                    <button class="quick-action-card tab-btn" data-page="books"><span>📚</span><strong>Manage Books</strong><small>Update catalog and copies</small></button>
                    <button class="quick-action-card tab-btn" data-page="transactions"><span>🔄</span><strong>Transactions</strong><small>Borrow, renew, and return</small></button>
                </div>
            </div>` : `
            <div class="panel quick-panel">
                <div class="section-title"><div class="bar"></div>Quick Actions</div>
                <div class="quick-actions">
                    <button class="quick-action-card tab-btn" data-page="catalog"><span>📚</span><strong>Browse Catalog</strong><small>Find and borrow available books</small></button>
                    <button class="quick-action-card tab-btn" data-page="my-books"><span>📖</span><strong>My Books</strong><small>Track due dates and status</small></button>
                    <button class="quick-action-card tab-btn" data-page="my-penalties"><span>⚠️</span><strong>My Penalties</strong><small>Review fines and clearance</small></button>
                </div>
            </div>`}

            <div class="dashboard-grid">
                <div class="panel">
                    <div class="panel-head">
                        <div class="section-title"><div class="bar"></div>${canManage ? "Recent Activity" : "Notifications"}</div>
                    </div>
                    <div class="panel-body">
                        ${canManage
                            ? (state.activityLog.length === 0
                                ? `<div class="empty-state"><div class="empty-icon">📋</div><p>No activity yet.</p></div>`
                                : `<ul class="log-list">${state.activityLog.map(l => `
                                    <li class="log-item">
                                        <div class="log-dot" style="background:${logColor(l.type)}"></div>
                                        <span class="log-msg">${esc(l.message)}</span>
                                        <span class="log-time">${timeAgo(l.at)}</span>
                                    </li>`).join("")}
                                </ul>`)
                            : (state.notifications.length === 0
                                ? `<div class="empty-state"><div class="empty-icon">🔔</div><p>No notifications yet.</p></div>`
                                : `<ul class="log-list">${state.notifications.map(n => `
                                    <li class="log-item">
                                        <div class="log-dot" style="background:${n.is_read ? "#9ca3af" : "#2563eb"}"></div>
                                        <span class="log-msg"><strong>${esc(n.title)}</strong><br>${esc(n.message)}</span>
                                        <span class="log-time">${timeAgo(n.at)}</span>
                                    </li>`).join("")}
                                </ul>`)}
                    </div>
                </div>
            </div>`;
        }

        // ── Page: Books — update table to show availability ───────────────────
        function pageBooks() {
            const canEdit   = state.role !== "student";
            const canDelete = state.role === "admin";
            const totalCopies = state.books.reduce((sum, b) => sum + b.quantity, 0);
            const availableCopies = state.books.reduce((sum, b) => sum + b.available_copies, 0);
            const lowStock = state.books.filter(b => b.available_copies > 0 && b.available_copies <= 2).length;
            return `
            <div class="page-head">
                <div><h1>Books</h1><p>Manage the library catalog</p></div>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="page-tag">Catalog</span>
                    ${canEdit ? `<button class="btn btn-primary" id="addBookBtn">+ Add Book</button>` : ""}
                </div>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>📚</span><strong>${state.books.length}</strong><small>Titles</small></div>
                <div class="mini-metric"><span>📦</span><strong>${totalCopies}</strong><small>Total copies</small></div>
                <div class="mini-metric"><span>✅</span><strong>${availableCopies}</strong><small>Available copies</small></div>
            </div>
            <div class="feature-band">
                <div>
                    <span class="hero-kicker">Catalog health</span>
                    <h2>${lowStock} low-stock titles need review</h2>
                    <p>Use the catalog table to update copies, metadata, and availability before the shelves run thin.</p>
                </div>
                <div class="feature-band-icon">📚</div>
            </div>
            <div class="panel search-panel">
                <input class="field" id="bookSearch" placeholder="🔍 Search by title, author, ISBN, category…">
            </div>
            <div class="panel">
                <div class="table-wrap">
                    ${state.books.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">📚</div><p>No books in catalog.</p></div>`
                        : `<table>
                            <thead><tr>
                                <th>Title</th><th>Author</th><th>Category</th><th>ISBN</th><th>Total</th><th>Available</th>
                                ${canEdit ? "<th>Actions</th>" : ""}
                            </tr></thead>
                            <tbody id="books-tbody">${state.books.map(b => bookRow(b, canEdit, canDelete)).join("")}</tbody>
                        </table>`}
                </div>
            </div>
            ${bookModal()}`;
        }

        function bookRow(b, canEdit, canDelete) {
            const avail = b.available_copies > 0
                ? `<span class="badge badge-returned">${b.available_copies}</span>`
                : `<span class="badge badge-overdue">0</span>`;
            return `<tr>
                <td><strong>${esc(b.title)}</strong>${b.description ? `<br><small style="color:#9ca3af">${esc(b.description).slice(0,60)}…</small>` : ""}</td>
                <td>${esc(b.author) || "<span style='color:#9ca3af'>—</span>"}</td>
                <td>${esc(b.category) || "—"}</td>
                <td style="font-family:monospace;font-size:12px;">${esc(b.isbn) || "—"}</td>
                <td><span class="badge badge-student">${b.quantity}</span></td>
                <td>${avail}</td>
                ${canEdit ? `<td><div class="actions">
                    <button class="action-btn btn-edit" data-action="edit-book" data-id="${b.id}">✏️ Edit</button>
                    ${canDelete ? `<button class="action-btn btn-delete" data-action="delete-book" data-id="${b.id}">🗑 Delete</button>` : ""}
                </div></td>` : ""}
            </tr>`;
        }

        function borrowModal(selectedBookId = "") {
            return `
            <div id="modal-borrow" class="ls-modal" style="display:none;">
                <div class="ls-modal-box">
                    <div class="ls-modal-header">
                        <h2>📚 Borrow Book</h2>
                        <button class="ls-modal-close" data-action="close-modal">×</button>
                    </div>
                    <form id="form-borrow">
                        ${borrowerFieldsHtml()}
                        <div class="form-group">
                            <label>Book <span style="color:#dc2626">*</span></label>
                            <select class="field select-field" name="book_id" required>
                                <option value="">— Select book —</option>
                                ${state.books.map(b => `<option value="${b.id}" ${String(b.id) === String(selectedBookId) ? "selected" : ""} ${b.available_copies < 1 ? "disabled" : ""}>
                                    ${esc(b.title)} - ${b.available_copies} available
                                </option>`).join("")}
                            </select>
                        </div>
                        <div class="btn-row">
                            <button type="submit" class="btn btn-primary" style="flex:1">✅ Confirm Borrow</button>
                            <button type="button" class="btn btn-outline" data-action="close-modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>`;
        }

        function bookModal(book) {
            const isEdit = !!book;
            return `
            <div id="modal-book" class="ls-modal" style="display:none;">
                <div class="ls-modal-box">
                    <div class="ls-modal-header">
                        <h2>📚 ${isEdit ? "Edit Book" : "Add Book"}</h2>
                        <button class="ls-modal-close" data-action="close-modal">×</button>
                    </div>
                    <form id="form-book" data-edit-id="${isEdit ? book.id : ""}">
                        <div class="form-group">
                            <label>Title <span style="color:#dc2626">*</span></label>
                            <input class="field" name="title" required value="${isEdit ? esc(book.title) : ""}">
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Author</label>
                                <input class="field" name="author" value="${isEdit ? esc(book.author) : ""}">
                            </div>
                            <div class="form-group">
                                <label>ISBN</label>
                                <input class="field" name="isbn" value="${isEdit ? esc(book.isbn) : ""}">
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Category</label>
                                <input class="field" name="category" value="${isEdit ? esc(book.category) : ""}">
                            </div>
                            <div class="form-group">
                                <label>Publisher</label>
                                <input class="field" name="publisher" value="${isEdit ? esc(book.publisher) : ""}">
                            </div>
                        </div>
                        <div class="grid-2">
                            <div class="form-group">
                                <label>Year Published</label>
                                <input class="field" name="year_published" type="number" min="1000" max="2100" value="${isEdit && book.year_published ? book.year_published : ""}">
                            </div>
                            <div class="form-group">
                                <label>Quantity <span style="color:#dc2626">*</span></label>
                                <input class="field" name="quantity" type="number" min="1" required value="${isEdit ? book.quantity : 1}">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Description</label>
                            <textarea class="field" name="description" rows="2">${isEdit ? esc(book.description) : ""}</textarea>
                        </div>
                        <div class="btn-row">
                            <button type="submit" class="btn btn-primary" style="flex:1">💾 ${isEdit ? "Update" : "Add Book"}</button>
                            <button type="button" class="btn btn-outline" data-action="close-modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>`;
        }

        // ── Page: Visits ──────────────────────────────────────────────────────
        function pageVisits() {
            const active = state.visits.filter(v => !v.time_out).length;
            const latest = state.visits[0];
            return `
            <div class="page-head">
                <div><h1>Visits</h1><p>Student check-in and check-out log</p></div>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="page-tag">Attendance</span>
                    <button class="btn btn-primary" id="checkInBtn">+ Check In</button>
                </div>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>📅</span><strong>${state.visits.length}</strong><small>Total records</small></div>
                <div class="mini-metric"><span>🟢</span><strong>${active}</strong><small>Currently inside</small></div>
                <div class="mini-metric"><span>✅</span><strong>${state.visits.length - active}</strong><small>Checked out</small></div>
            </div>
            <div class="feature-band">
                <div>
                    <span class="hero-kicker">Reading room flow</span>
                    <h2>${active > 0 ? `${active} student${active === 1 ? "" : "s"} currently inside` : "No active library sessions"}</h2>
                    <p>${latest ? `Latest visit: ${esc(latest.user_name)} for ${esc(latest.purpose || "library use")}.` : "Check students in as they arrive and close sessions when they leave."}</p>
                </div>
                <div class="feature-band-icon">📅</div>
            </div>
            <div class="panel">
                <div class="table-wrap">
                    ${state.visits.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">📅</div><p>No visits recorded.</p></div>`
                        : `<table>
                            <thead><tr><th>Student</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Purpose</th><th>Actions</th></tr></thead>
                            <tbody>${state.visits.map(v => `
                                <tr>
                                    <td><strong>${esc(v.user_name)}</strong></td>
                                    <td>${fmtDate(v.visit_date)}</td>
                                    <td>${fmtTime(v.time_in)}</td>
                                    <td>${v.time_out ? fmtTime(v.time_out) : `<span class="badge badge-borrowed">Active</span>`}</td>
                                    <td>${esc(v.purpose) || "—"}</td>
                                    <td><div class="actions">
                                        ${!v.time_out ? `<button class="action-btn btn-checkout" data-action="check-out" data-id="${v.id}">✅ Check Out</button>` : ""}
                                        ${state.role === "admin" ? `<button class="action-btn btn-delete" data-action="delete-visit" data-id="${v.id}">🗑</button>` : ""}
                                    </div></td>
                                </tr>`).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>
            <div id="modal-check-in" class="ls-modal" style="display:none;">
                <div class="ls-modal-box">
                    <div class="ls-modal-header">
                        <h2>📅 Check In Student</h2>
                        <button class="ls-modal-close" data-action="close-modal">×</button>
                    </div>
                    <form id="form-check-in">
                        ${borrowerFieldsHtml()}
                        <div class="form-group">
                            <label>Purpose</label>
                            <input class="field" name="purpose" placeholder="e.g. Studying, Research…">
                        </div>
                        <div class="btn-row">
                            <button type="submit" class="btn btn-primary" style="flex:1">✅ Check In</button>
                            <button type="button" class="btn btn-outline" data-action="close-modal">Cancel</button>
                        </div>
                    </form>
                </div>
            </div>`;
        }

        // ── Page: Transactions ────────────────────────────────────────────────
        function pageTransactions() {
            const active = state.transactions.filter(t => ["borrowed","overdue","penalized"].includes(t.status)).length;
            const returned = state.transactions.filter(t => t.status === "returned").length;
            const dueSoon = state.transactions.filter(t => {
                const diff = new Date(t.due_date) - new Date();
                return t.status === "borrowed" && diff >= 0 && diff < 2*86400000;
            }).length;
            return `
            <div class="page-head">
                <div><h1>Transactions</h1><p>Book borrowing and return records</p></div>
                <div style="display:flex;align-items:center;gap:10px;">
                    <span class="page-tag">Borrowing</span>
                    <button class="btn btn-primary" id="borrowBtn">+ Borrow Book</button>
                </div>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>🔄</span><strong>${active}</strong><small>Active loans</small></div>
                <div class="mini-metric"><span>✅</span><strong>${returned}</strong><small>Returned</small></div>
                <div class="mini-metric"><span>⚠️</span><strong>${state.transactions.filter(t => t.status === "overdue" || t.status === "penalized").length}</strong><small>Overdue or penalized</small></div>
            </div>
            <div class="feature-band">
                <div>
                    <span class="hero-kicker">Circulation desk</span>
                    <h2>${dueSoon} borrowed book${dueSoon === 1 ? "" : "s"} due soon</h2>
                    <p>Process returns, renewals, and borrowing from one operational queue.</p>
                </div>
                <div class="feature-band-icon">🔄</div>
            </div>
            <div class="panel">
                <div class="table-wrap">
                    ${state.transactions.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">🔄</div><p>No transactions yet.</p></div>`
                        : `<table>
                            <thead><tr><th>Student</th><th>Book</th><th>Borrowed</th><th>Due Date</th><th>Status</th><th>Actions</th></tr></thead>
                            <tbody>${state.transactions.map(t => {
                                const diff = new Date(t.due_date) - new Date();
                                const overdue = ["overdue", "penalized"].includes(t.status) || (t.status === "borrowed" && diff < 0);
                                const soon    = t.status === "borrowed" && diff >= 0 && diff < 2*86400000;
                                const canReturn = ["borrowed", "overdue", "penalized"].includes(t.status);
                                const canRenew = t.status === "borrowed";
                                return `<tr>
                                    <td><strong>${esc(t.user_name)}</strong></td>
                                    <td>${esc(t.book_title)}</td>
                                    <td>${fmtDate(t.borrow_date)}</td>
                                    <td>${fmtDate(t.due_date)}
                                        ${overdue ? `<br><span class="due-warning due-overdue">⚠ Overdue</span>` : ""}
                                        ${soon    ? `<br><span class="due-warning due-soon">🕐 Due soon</span>` : ""}
                                    </td>
                                    <td><span class="badge badge-${t.status}">${t.status}</span></td>
                                    <td><div class="actions">
                                        ${canReturn ? `<button class="action-btn btn-return" data-action="return-book"  data-id="${t.id}">↩ Return</button>` : ""}
                                        ${canRenew ? `<button class="action-btn btn-renew"  data-action="renew-book"   data-id="${t.id}">🔁 Renew</button>` : ""}
                                        ${state.role === "admin" ? `<button class="action-btn btn-delete" data-action="delete-transaction" data-id="${t.id}">🗑</button>` : ""}
                                    </div></td>
                                </tr>`;
                            }).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>
            ${borrowModal()}`;
        }

        // ── Page: My Books (student) ──────────────────────────────────────────
        function pageCatalog() {
            const available = state.books.filter(b => b.available_copies > 0).length;
            const categories = new Set(state.books.map(b => b.category).filter(Boolean)).size;
            return `
            <div class="page-head">
                <div><h1>Catalog</h1><p>Browse available titles and borrow books for your account</p></div>
                <div class="hero-meta">
                    <span class="page-tag">${available} available</span>
                    <span class="page-tag">${categories} categories</span>
                </div>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>📚</span><strong>${state.books.length}</strong><small>Total titles</small></div>
                <div class="mini-metric"><span>✅</span><strong>${available}</strong><small>Ready to borrow</small></div>
                <div class="mini-metric"><span>📖</span><strong>${state.stats.my_active_borrows ?? 0}</strong><small>My active books</small></div>
            </div>
            <div class="feature-band">
                <div>
                    <span class="hero-kicker">Student catalog</span>
                    <h2>Choose from ${available} available title${available === 1 ? "" : "s"}</h2>
                    <p>Search by title, author, ISBN, or category, then borrow directly into your account.</p>
                </div>
                <div class="feature-band-icon">📚</div>
            </div>
            <div class="panel search-panel">
                <input class="field" id="bookSearch" placeholder="🔍 Search title, author, ISBN, or category">
            </div>
            <div class="catalog-grid" id="catalog-grid">
                ${state.books.length === 0
                    ? `<div class="panel catalog-empty"><div class="empty-state"><div class="empty-icon">📚</div><p>No books in catalog.</p></div></div>`
                    : state.books.map(b => catalogCard(b)).join("")}
            </div>
            ${borrowModal()}`;
        }

        function catalogCard(b) {
            const available = b.available_copies > 0;
            return `
            <article class="catalog-card" data-book-search="${esc(`${b.title} ${b.author} ${b.isbn} ${b.category}`).toLowerCase()}">
                <div class="catalog-cover">📚</div>
                <div class="catalog-info">
                    <div class="catalog-topline">
                        <span class="badge ${available ? "badge-returned" : "badge-overdue"}">${available ? `${b.available_copies} available` : "Unavailable"}</span>
                        ${b.category ? `<span class="muted-chip">${esc(b.category)}</span>` : ""}
                    </div>
                    <h3>${esc(b.title)}</h3>
                    <p>${esc(b.author) || "Unknown author"}</p>
                    ${b.description ? `<small>${esc(b.description).slice(0, 110)}${b.description.length > 110 ? "..." : ""}</small>` : ""}
                </div>
                <button class="btn ${available ? "btn-primary" : "btn-outline"}" data-action="open-borrow" data-id="${b.id}" ${available ? "" : "disabled"}>
                    ${available ? "Borrow" : "Not Available"}
                </button>
            </article>`;
        }

        function pageMyBooks() {
            return `
            <div class="page-head">
                <div><h1>My Books</h1><p>Your borrowed books and due dates</p></div>
                <div class="hero-meta">
                    <span class="page-tag">Student</span>
                    <button class="btn btn-primary tab-btn" data-page="catalog">📚 Browse Catalog</button>
                </div>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>📖</span><strong>${state.transactions.length}</strong><small>Total records</small></div>
                <div class="mini-metric"><span>🔄</span><strong>${state.transactions.filter(t => ["borrowed","overdue","penalized"].includes(t.status)).length}</strong><small>Active</small></div>
                <div class="mini-metric"><span>⚠️</span><strong>${state.transactions.filter(t => t.status === "overdue" || t.status === "penalized").length}</strong><small>Needs attention</small></div>
            </div>
            <div class="panel">
                <div class="table-wrap">
                    ${state.transactions.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">📖</div><p>You have no borrowed books.</p></div>`
                        : `<table>
                            <thead><tr><th>Book</th><th>Borrowed</th><th>Due Date</th><th>Status</th></tr></thead>
                            <tbody>${state.transactions.map(t => {
                                const diff = new Date(t.due_date) - new Date();
                                const overdue = ["overdue", "penalized"].includes(t.status) || (t.status === "borrowed" && diff < 0);
                                const soon    = t.status === "borrowed" && diff >= 0 && diff < 2*86400000;
                                return `<tr>
                                    <td><strong>${esc(t.book_title)}</strong></td>
                                    <td>${fmtDate(t.borrow_date)}</td>
                                    <td>${fmtDate(t.due_date)}
                                        ${overdue ? `<br><span class="due-warning due-overdue">⚠ Overdue</span>` : ""}
                                        ${soon    ? `<br><span class="due-warning due-soon">🕐 Due soon</span>` : ""}
                                    </td>
                                    <td><span class="badge badge-${t.status}">${t.status}</span></td>
                                </tr>`;
                            }).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>`;
        }

        // ── Event wiring ──────────────────────────────────────────────────────
        function wireGlobal() {
            // Tab navigation — delegated to root
            root.addEventListener("click", function (e) {
                const btn = e.target.closest(".tab-btn[data-page]");
                if (btn) {
                    e.preventDefault();
                    state.page = btn.dataset.page;
                    renderAll();
                }
            });
        }

        function wirePageEvents() {
            const content = document.getElementById("ls-content");
            if (!content) return;

            // ── Modal trigger buttons ─────────────────────────────────────────
            const addBookBtn = document.getElementById("addBookBtn");
            const checkInBtn = document.getElementById("checkInBtn");
            const borrowBtn  = document.getElementById("borrowBtn");
            if (addBookBtn) addBookBtn.addEventListener("click", () => showModal("modal-book"));
            if (checkInBtn) checkInBtn.addEventListener("click", () => showModal("modal-check-in"));
            if (borrowBtn)  borrowBtn.addEventListener("click",  () => showModal("modal-borrow"));

            // ── Live book search filter ───────────────────────────────────────
            const bookSearch = document.getElementById("bookSearch");
            if (bookSearch) {
                bookSearch.addEventListener("input", function () {
                    const q      = this.value.toLowerCase();
                    const catalog = document.getElementById("catalog-grid");
                    if (catalog) {
                        catalog.querySelectorAll(".catalog-card").forEach(card => {
                            card.style.display = card.dataset.bookSearch.includes(q) ? "" : "none";
                        });
                        return;
                    }
                    const tbody  = document.getElementById("books-tbody");
                    if (!tbody) return;
                    const canEdit   = state.role !== "student";
                    const canDelete = state.role === "admin";
                    const filtered  = state.books.filter(b =>
                        b.title.toLowerCase().includes(q) ||
                        (b.author   || "").toLowerCase().includes(q) ||
                        (b.isbn     || "").toLowerCase().includes(q) ||
                        (b.category || "").toLowerCase().includes(q)
                    );
                    tbody.innerHTML = filtered.map(b => bookRow(b, canEdit, canDelete)).join("");
                });
            }

            // ── Delegated action handler ──────────────────────────────────────
            content.addEventListener("click", async function (e) {
                const btn    = e.target.closest("[data-action]");
                if (!btn) return;
                const action = btn.dataset.action;
                const id     = btn.dataset.id ? parseInt(btn.dataset.id) : null;

                if (action === "close-modal") { hideModals(); return; }

                if (action === "open-borrow") {
                    const existing = document.getElementById("modal-borrow");
                    if (existing) existing.outerHTML = borrowModal(id || "");
                    else content.insertAdjacentHTML("beforeend", borrowModal(id || ""));
                    showModal("modal-borrow");
                    wireFormEvents();
                    return;
                }

                // Books
                if (action === "edit-book") {
                    const book = state.books.find(b => b.id === id);
                    if (!book) return;
                    const existing = document.getElementById("modal-book");
                    if (existing) existing.outerHTML = bookModal(book);
                    else content.insertAdjacentHTML("beforeend", bookModal(book));
                    showModal("modal-book");
                    wireFormEvents();
                    return;
                }
                if (action === "delete-book") {
                    if (!confirm("Delete this book?")) return;
                    try {
                        await api(`${API_BASE}/library-sys/api/books/${id}`, { method: "DELETE" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }

                // Visits
                if (action === "check-out") {
                    try {
                        await api(`${API_BASE}/library-sys/api/visits/${id}/check-out`, { method: "POST" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }
                if (action === "delete-visit") {
                    if (!confirm("Delete this visit record?")) return;
                    try {
                        await api(`${API_BASE}/library-sys/api/visits/${id}`, { method: "DELETE" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }

                // Transactions
                if (action === "return-book") {
                    try {
                        await api(`${API_BASE}/library-sys/api/transactions/${id}/return`, { method: "POST" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }
                if (action === "renew-book") {
                    try {
                        await api(`${API_BASE}/library-sys/api/transactions/${id}/renew`, { method: "POST" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }
                if (action === "delete-transaction") {
                    if (!confirm("Delete this transaction?")) return;
                    try {
                        await api(`${API_BASE}/library-sys/api/transactions/${id}`, { method: "DELETE" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }

                // Penalties
                if (action === "pay-penalty") {
                    if (!confirm("Mark this penalty as paid?")) return;
                    try {
                        await api(`${API_BASE}/library-sys/api/penalties/${id}/pay`, { method: "POST" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }
                if (action === "waive-penalty") {
                    if (!confirm("Waive this penalty?")) return;
                    try {
                        await api(`${API_BASE}/library-sys/api/penalties/${id}/waive`, { method: "POST" });
                        await loadData();
                        renderAll();
                    } catch (err) { alert(err.message); }
                    return;
                }
            });

            wireFormEvents();
        }

        function wireFormEvents() {
            // Book form
            const formBook = document.getElementById("form-book");
            if (formBook && !formBook._wired) {
                formBook._wired = true;
                formBook.addEventListener("submit", async function (e) {
                    e.preventDefault();
                    const fd = new FormData(formBook);
                    const editId = formBook.dataset.editId;
                    const payload = {
                        title:          fd.get("title"),
                        author:         fd.get("author")         || null,
                        isbn:           fd.get("isbn")           || null,
                        category:       fd.get("category")       || null,
                        publisher:      fd.get("publisher")      || null,
                        year_published: fd.get("year_published") ? parseInt(fd.get("year_published")) : null,
                        description:    fd.get("description")    || null,
                        quantity:       parseInt(fd.get("quantity")),
                    };
                    try {
                        if (editId) {
                            const u = await api(`${API_BASE}/library-sys/api/books/${editId}`, { method:"PUT", body:JSON.stringify(payload) });
                            const i = state.books.findIndex(b => b.id === parseInt(editId));
                            if (i !== -1) state.books[i] = u;
                        } else {
                            const c = await api(`${API_BASE}/library-sys/api/books`, { method:"POST", body:JSON.stringify(payload) });
                            state.books.push(c);
                        }
                        await loadData();
                        hideModals(); renderAll();
                    } catch (err) { alert(err.message); }
                });
            }

            // Check-in form
            const formCI = document.getElementById("form-check-in");
            if (formCI && !formCI._wired) {
                formCI._wired = true;
                formCI.addEventListener("submit", async function (e) {
                    e.preventDefault();
                    const payload = { ...readBorrowerFromForm(formCI), purpose: formCI.querySelector("[name=purpose]")?.value || null };
                    try {
                        await api(`${API_BASE}/library-sys/api/visits/check-in`, { method:"POST", body:JSON.stringify(payload) });
                        await loadData();
                        hideModals(); renderAll();
                    } catch (err) { alert(err.message); }
                });
            }

            // Borrow form
            const formBorrow = document.getElementById("form-borrow");
            if (formBorrow && !formBorrow._wired) {
                formBorrow._wired = true;
                formBorrow.addEventListener("submit", async function (e) {
                    e.preventDefault();
                    const payload = {
                        ...readBorrowerFromForm(formBorrow),
                        book_id: parseInt(formBorrow.querySelector("[name=book_id]").value, 10),
                    };
                    try {
                        await api(`${API_BASE}/library-sys/api/transactions/borrow`, { method:"POST", body:JSON.stringify(payload) });
                        await loadData();
                        hideModals(); renderAll();
                    } catch (err) { alert(err.message); }
                });
            }
        }

        // ── Modal helpers ─────────────────────────────────────────────────────
        function showModal(id) {
            const m = document.getElementById(id);
            if (!m) return;
            m.style.display = "flex";
            m.addEventListener("click", function (e) {
                if (e.target === m) hideModals();
            }, { once: true });
        }

        function hideModals() {
            document.querySelectorAll(".ls-modal").forEach(m => m.style.display = "none");
        }

        // ── Page: Penalties (librarian/admin) ─────────────────────────────────
        function pagePenalties() {
            const penalties = state.penalties || [];
            const unpaidAmt = penalties.filter(p=>p.status==="unpaid").reduce((s,p)=>s+parseFloat(p.amount||0),0);
            const paidAmt   = penalties.filter(p=>p.status==="paid").reduce((s,p)=>s+parseFloat(p.amount||0),0);
            const waivedAmt = penalties.filter(p=>p.status==="waived").reduce((s,p)=>s+parseFloat(p.amount||0),0);
            return `
            <div class="page-head">
                <div><h1>Penalties</h1><p>Manage overdue fines and settlements</p></div>
                <span class="page-tag">Fines</span>
            </div>
            <div class="stats-grid stats-grid-3">
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Unpaid</h4><h2 style="color:#dc2626">${penalties.filter(p=>p.status==="unpaid").length}</h2>
                        <p>₱${unpaidAmt.toFixed(2)} total</p></div>
                        <div class="icon-box icon-red">⚠️</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Paid</h4><h2 style="color:#16a34a">${penalties.filter(p=>p.status==="paid").length}</h2>
                        <p>₱${paidAmt.toFixed(2)} collected</p></div>
                        <div class="icon-box icon-green">✅</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Waived</h4><h2 style="color:#d97706">${penalties.filter(p=>p.status==="waived").length}</h2>
                        <p>₱${waivedAmt.toFixed(2)} waived</p></div>
                        <div class="icon-box icon-gold">🔖</div>
                    </div>
                </div>
            </div>
            <div class="panel">
                <div class="table-wrap">
                    ${penalties.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">✅</div><p>No penalties on record.</p></div>`
                        : `<table>
                            <thead><tr>
                                <th>Student</th><th>Book</th><th>Amount</th><th>Reason</th>
                                <th>Issued</th><th>Status</th><th>Actions</th>
                            </tr></thead>
                            <tbody>${penalties.map(p => `
                                <tr>
                                    <td><strong>${esc(p.user_name)}</strong><br>
                                        <small style="color:#9ca3af">${esc(p.user_email)}</small></td>
                                    <td>${esc(p.book_title||"—")}</td>
                                    <td><strong style="color:#dc2626">₱${parseFloat(p.amount).toFixed(2)}</strong></td>
                                    <td>${esc(p.reason)}</td>
                                    <td>${fmtDate(p.issued_date)}</td>
                                    <td>${penaltyBadge(p.status)}</td>
                                    <td><div class="actions">
                                        ${p.status==="unpaid" ? `
                                            <button class="action-btn btn-return" data-action="pay-penalty" data-id="${p.id}">✅ Mark Paid</button>
                                            ${state.role==="admin" ? `<button class="action-btn btn-renew" data-action="waive-penalty" data-id="${p.id}">🔖 Waive</button>` : ""}
                                        ` : ""}
                                    </div></td>
                                </tr>`).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>`;
        }

        function penaltyBadge(status) {
            const map = { unpaid:"badge-overdue", paid:"badge-returned", waived:"badge-student" };
            return `<span class="badge ${map[status]||"badge-student"}">${status}</span>`;
        }

        // ── Page: Inventory (librarian/admin) ─────────────────────────────────
        function pageInventory() {
            const books      = state.books || [];
            const outOfStock = books.filter(b => b.available_copies === 0);
            const lowStock   = books.filter(b => b.available_copies > 0 && b.available_copies <= 2);
            const totalCopies = books.reduce((s,b)=>s+b.quantity,0);
            const availCopies = books.reduce((s,b)=>s+b.available_copies,0);
            return `
            <div class="page-head">
                <div><h1>Inventory</h1><p>Book availability and stock tracking</p></div>
                <span class="page-tag">Stock</span>
            </div>
            <div class="stats-grid stats-grid-4">
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Total Titles</h4><h2>${books.length}</h2><p>${totalCopies} copies</p></div>
                        <div class="icon-box icon-burgundy">📚</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Available</h4><h2 style="color:#16a34a">${availCopies}</h2><p>Ready to borrow</p></div>
                        <div class="icon-box icon-green">✅</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Out of Stock</h4><h2 style="color:#dc2626">${outOfStock.length}</h2><p>All copies out</p></div>
                        <div class="icon-box icon-red">📭</div>
                    </div>
                </div>
                <div class="panel stat">
                    <div class="stat-row">
                        <div><h4>Low Stock</h4><h2 style="color:#d97706">${lowStock.length}</h2><p>1–2 copies left</p></div>
                        <div class="icon-box icon-gold">⚠️</div>
                    </div>
                </div>
            </div>
            <div class="panel">
                <div class="panel-head">
                    <div class="section-title"><div class="bar"></div>Stock Overview</div>
                </div>
                <div class="table-wrap">
                    ${books.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">📦</div><p>No books in inventory.</p></div>`
                        : `<table>
                            <thead><tr>
                                <th>Title</th><th>Author</th><th>Category</th>
                                <th style="text-align:center">Total</th>
                                <th style="text-align:center">Available</th>
                                <th style="text-align:center">Borrowed</th>
                                <th>Status</th>
                            </tr></thead>
                            <tbody>${books.map(b => {
                                const borrowed = b.quantity - b.available_copies;
                                let lbl, cls;
                                if (b.available_copies === 0)       { lbl="Out of Stock"; cls="badge-overdue"; }
                                else if (b.available_copies <= 2)   { lbl="Low Stock";    cls="badge-borrowed"; }
                                else                                 { lbl="In Stock";     cls="badge-returned"; }
                                return `<tr>
                                    <td><strong>${esc(b.title)}</strong></td>
                                    <td>${esc(b.author)||"—"}</td>
                                    <td>${esc(b.category)||"—"}</td>
                                    <td style="text-align:center">${b.quantity}</td>
                                    <td style="text-align:center"><strong style="color:#16a34a">${b.available_copies}</strong></td>
                                    <td style="text-align:center"><strong style="color:#2563eb">${borrowed}</strong></td>
                                    <td><span class="badge ${cls}">${lbl}</span></td>
                                </tr>`;
                            }).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>
            ${outOfStock.length > 0 ? `
            <div class="panel" style="margin-top:20px;">
                <div class="panel-head">
                    <div class="section-title"><div class="bar" style="background:#dc2626"></div>⚠ Out of Stock</div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Title</th><th>Author</th><th>Total Copies</th></tr></thead>
                        <tbody>${outOfStock.map(b=>`
                            <tr>
                                <td><strong>${esc(b.title)}</strong></td>
                                <td>${esc(b.author)||"—"}</td>
                                <td style="text-align:center">${b.quantity}</td>
                            </tr>`).join("")}
                        </tbody>
                    </table>
                </div>
            </div>` : ""}`;
        }

        function notifIcon(type) {
            const map = {
                book_borrowed:"📚", book_returned:"✅", due_date_alert:"🕐",
                overdue_alert:"⚠️", penalty_issued:"💰", penalty_paid:"✅",
            };
            return map[type] || "🔔";
        }

        // ── Page: My Penalties (student) ──────────────────────────────────────
        function pageMyPenalties() {
            const penalties = state.penalties || [];
            const total = penalties.filter(p=>p.status==="unpaid").reduce((s,p)=>s+parseFloat(p.amount||0),0);
            const paid = penalties.filter(p=>p.status==="paid").length;
            const unpaid = penalties.filter(p=>p.status==="unpaid").length;
            return `
            <div class="page-head">
                <div><h1>My Penalties</h1><p>Your outstanding fines and payment history</p></div>
                <span class="page-tag">Fines</span>
            </div>
            <div class="page-metrics">
                <div class="mini-metric"><span>⚠️</span><strong>${unpaid}</strong><small>Unpaid penalties</small></div>
                <div class="mini-metric"><span>₱</span><strong>${total.toFixed(2)}</strong><small>Outstanding balance</small></div>
                <div class="mini-metric"><span>✅</span><strong>${paid}</strong><small>Paid records</small></div>
            </div>
            ${total > 0
                ? `<div class="notice-band notice-danger">
                    <span>⚠️</span>
                    <div>
                        <strong>Outstanding Balance: ₱${total.toFixed(2)}</strong>
                        <p>Please settle your penalties to continue borrowing books.</p>
                    </div>
                </div>`
                : `<div class="notice-band notice-success">
                    <span>✅</span>
                    <div>
                        <strong>No outstanding penalties</strong>
                        <p>You are clear to borrow from the catalog.</p>
                    </div>
                </div>`}
            <div class="panel">
                <div class="table-wrap">
                    ${penalties.length === 0
                        ? `<div class="empty-state"><div class="empty-icon">✅</div><p>No penalties on record.</p></div>`
                        : `<table>
                            <thead><tr>
                                <th>Book</th><th>Amount</th><th>Reason</th>
                                <th>Issued</th><th>Paid</th><th>Status</th>
                            </tr></thead>
                            <tbody>${penalties.map(p=>`
                                <tr>
                                    <td>${esc(p.book_title||"—")}</td>
                                    <td><strong style="color:#dc2626">₱${parseFloat(p.amount).toFixed(2)}</strong></td>
                                    <td>${esc(p.reason)}</td>
                                    <td>${fmtDate(p.issued_date)}</td>
                                    <td>${p.paid_date ? fmtDate(p.paid_date) : "—"}</td>
                                    <td>${penaltyBadge(p.status)}</td>
                                </tr>`).join("")}
                            </tbody>
                        </table>`}
                </div>
            </div>`;
        }

    } // end bootApp

})(); // end IIFE
