// script.js — фронтенд демонстраційного клієнта API (fetch, малювання DOM, обробка помилок, CSRF)

const API = "api.php";

// CSRF-токен видає сервер у meta-тезі сторінки; кожен POST надсилає його в заголовку X-CSRF-Token.
let csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || "";

document.addEventListener("DOMContentLoaded", () => {
    document.getElementById("createForm").addEventListener("submit", onCreate);
    document.getElementById("bookForm").addEventListener("submit", onBook);
    document.getElementById("reloadBtn").addEventListener("click", loadRooms);
    document.getElementById("minCap").addEventListener("input", loadRooms);
    document.getElementById("legacy").addEventListener("change", loadRooms);

    const today = new Date().toISOString().slice(0, 10);
    document.getElementById("bIn").min = today;
    document.getElementById("bOut").min = today;

    loadRooms();
    loadBookings();
});

/** Отримує новий токен (якщо сесія на сервері закінчилась, а сторінка лишилась відкритою). */
async function refreshCsrf() {
    try {
        const response = await fetch(`${API}?resource=csrf`, { cache: "no-store" });
        const body = await response.json();
        if (body.success) csrfToken = body.data.csrf_token;
    } catch (err) {
        /* залишаємо старий токен: сервер відповість 403, і користувач побачить повідомлення */
    }
}

/** Один запит до API: повертає {status, body}. Помилки мережі та не-JSON відповіді обробляються тут. */
async function request(query, options, isWrite) {
    let status = 0;
    let body;
    try {
        const headers = { ...(options.headers || {}) };
        if (isWrite) headers["X-CSRF-Token"] = csrfToken;
        const response = await fetch(`${API}?${query}`, { ...options, headers });
        status = response.status;
        body = await response.json();
    } catch (err) {
        body = { success: false, error: "Не вдалося отримати коректну JSON-відповідь від сервера." };
    }
    return { status, body };
}

/**
 * Єдина функція запиту до API; $log=false — не перезаписувати блок «Остання відповідь API».
 * Якщо POST відхилено з 403 (токен застарів) — один раз оновлюємо токен і повторюємо запит.
 */
async function api(query, options = {}, log = true) {
    const isWrite = !!options.method && options.method.toUpperCase() !== "GET";
    let result = await request(query, options, isWrite);
    if (isWrite && result.status === 403) {
        await refreshCsrf();
        result = await request(query, options, isWrite);
    }
    if (log) showLog(result.status, result.body);
    return result;
}

async function loadRooms() {
    const min = document.getElementById("minCap").value.trim();
    const legacy = document.getElementById("legacy").checked;
    const query = "resource=rooms&debug=1"
        + (legacy ? "&mode=legacy" : "")
        + (min ? `&min_capacity=${encodeURIComponent(min)}` : "");
    const { body } = await api(query);

    if (!body.success) {
        showMessage(body.error, true);
        return;
    }
    renderRooms(body.data);
    fillSelect(body.data);
}

async function loadBookings() {
    const { body } = await api("resource=bookings", {}, false);
    if (!body.success) {
        showMessage(body.error, true);
        return;
    }
    renderBookings(body.data);
}

async function onCreate(e) {
    e.preventDefault();
    const payload = {
        number: document.getElementById("cNumber").value,
        capacity: document.getElementById("cCapacity").value,
        price_per_night: document.getElementById("cPrice").value,
    };
    const { body } = await api("resource=rooms", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
    });

    if (body.success) {
        e.target.reset();
        await loadRooms();
        showMessage(`Кімнату «${body.data.number}» створено (id ${body.data.id}).`, false);
    } else {
        showMessage(body.error, true);
    }
}

async function onBook(e) {
    e.preventDefault();
    const roomId = document.getElementById("bRoom").value;
    if (!roomId) {
        showMessage("Спочатку додайте кімнату та оберіть її зі списку.", true);
        return;
    }
    const payload = {
        check_in: document.getElementById("bIn").value,
        check_out: document.getElementById("bOut").value,
        guest_name: document.getElementById("bGuest").value,
    };
    const { body } = await api(`resource=rooms&action=book&id=${encodeURIComponent(roomId)}`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload),
    });

    if (body.success) {
        const d = body.data;
        showMessage(
            `Заброньовано кімнату ${d.room_number}: ${d.check_in} – ${d.check_out}, ` +
            `${d.nights} діб, до сплати ${d.total_price} грн.`,
            false
        );
        await loadBookings();
    } else {
        showMessage(body.error, true);
    }
}

/**
 * Скасування бронювання: підтвердження confirm() + POST із CSRF-токеном.
 * confirm() лише запобігає випадковому кліку; справжній захист від підробки запиту — токен на сервері.
 */
async function onCancel(booking) {
    const ok = window.confirm(
        `Скасувати бронювання №${booking.id} (кімната ${booking.room_number}, ` +
        `${booking.check_in} – ${booking.check_out})? Дію не можна відмінити.`
    );
    if (!ok) return;

    const { body } = await api(
        `resource=bookings&action=cancel&id=${encodeURIComponent(booking.id)}`,
        { method: "POST" }
    );
    showMessage(body.success ? `Бронювання №${booking.id} скасовано.` : body.error, !body.success);
    await loadBookings();
}

function emptyRow(tbody, colSpan, text) {
    const tr = document.createElement("tr");
    const td = document.createElement("td");
    td.colSpan = colSpan;
    td.className = "empty";
    td.textContent = text;
    tr.appendChild(td);
    tbody.appendChild(tr);
}

function renderRooms(rooms) {
    const tbody = document.getElementById("rooms");
    tbody.innerHTML = "";

    if (rooms.length === 0) {
        emptyRow(tbody, 6, "Кімнат не знайдено.");
        return;
    }

    rooms.forEach((room) => {
        const tr = document.createElement("tr");
        const cells = [
            room.id,
            room.number,
            `${room.capacity} осіб`,
            `${Number(room.price_per_night).toFixed(2)} грн`,
            room.same_capacity_count,
        ];
        cells.forEach((text) => {
            const td = document.createElement("td");
            td.textContent = text; // textContent захищає від XSS: дані ніколи не інтерпретуються як HTML
            tr.appendChild(td);
        });

        const tdBtn = document.createElement("td");
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "small";
        btn.textContent = "Обрати";
        btn.addEventListener("click", () => {
            document.getElementById("bRoom").value = room.id;
            document.getElementById("bIn").focus();
        });
        tdBtn.appendChild(btn);
        tr.appendChild(tdBtn);

        tbody.appendChild(tr);
    });
}

function renderBookings(bookings) {
    const tbody = document.getElementById("bookings");
    tbody.innerHTML = "";

    if (bookings.length === 0) {
        emptyRow(tbody, 6, "Бронювань немає.");
        return;
    }

    bookings.forEach((b) => {
        const tr = document.createElement("tr");
        [b.id, b.room_number, b.guest_name || "—", b.check_in, b.check_out].forEach((text) => {
            const td = document.createElement("td");
            td.textContent = text; // guest_name вводить користувач — лише textContent
            tr.appendChild(td);
        });

        const tdBtn = document.createElement("td");
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "small danger";
        btn.textContent = "Скасувати";
        btn.addEventListener("click", () => onCancel(b));
        tdBtn.appendChild(btn);
        tr.appendChild(tdBtn);

        tbody.appendChild(tr);
    });
}

function fillSelect(rooms) {
    const select = document.getElementById("bRoom");
    const previous = select.value;
    select.innerHTML = "";
    rooms.forEach((room) => {
        const opt = document.createElement("option");
        opt.value = room.id;
        opt.textContent = `${room.number} (${room.capacity} осіб)`;
        select.appendChild(opt);
    });
    if (previous) select.value = previous;
}

function showLog(status, body) {
    const log = document.getElementById("log");
    log.textContent = `HTTP ${status || "—"}\n` + JSON.stringify(body, null, 2);
    log.className = "log " + (status >= 200 && status < 300 ? "ok" : "err");
}

function showMessage(text, isError) {
    const box = document.getElementById("message");
    box.textContent = text;
    box.className = "message " + (isError ? "error" : "success");
}
