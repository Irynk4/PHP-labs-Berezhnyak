// script.js — фронтенд демонстраційного клієнта API (fetch, малювання DOM, обробка помилок)

const API = "api.php";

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
});

/**
 * Єдина функція запиту до API: повертає {status, body} і пише відповідь у блок логу.
 * Помилки мережі та не-JSON відповіді обробляються тут же.
 */
async function api(query, options = {}) {
    let status = 0;
    let body;
    try {
        const response = await fetch(`${API}?${query}`, options);
        status = response.status;
        body = await response.json();
    } catch (err) {
        body = { success: false, error: "Не вдалося отримати коректну JSON-відповідь від сервера." };
    }
    showLog(status, body);
    return { status, body };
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
    } else {
        showMessage(body.error, true);
    }
}

function renderRooms(rooms) {
    const tbody = document.getElementById("rooms");
    tbody.innerHTML = "";

    if (rooms.length === 0) {
        const tr = document.createElement("tr");
        const td = document.createElement("td");
        td.colSpan = 6;
        td.className = "empty";
        td.textContent = "Кімнат не знайдено.";
        tr.appendChild(td);
        tbody.appendChild(tr);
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
            td.textContent = text; // textContent захищає від XSS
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

function hideMessage() {
    document.getElementById("message").className = "message hidden";
}
