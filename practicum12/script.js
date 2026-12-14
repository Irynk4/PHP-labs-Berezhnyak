'use strict';

// ===== Дані домену =====
// Ліміт часу (секунди) береться з об'єкта питання, а не захардкоджений у таймері.
const questions = [
    { text: 'Який метод повертає 2D-контекст canvas?', options: ['getContext', 'getCanvas', 'createContext', 'draw2D'], correct: 0, timeLimit: 15 },
    { text: 'Що очищає прямокутну область canvas?', options: ['fillRect', 'clearRect', 'strokeRect', 'reset'], correct: 1, timeLimit: 10 },
    { text: 'Яка функція планує наступний кадр анімації?', options: ['setTimeout', 'setInterval', 'requestAnimationFrame', 'nextFrame'], correct: 2, timeLimit: 10 },
    { text: 'Яка CSS-властивість найпродуктивніша для анімації руху?', options: ['top', 'margin-left', 'width', 'transform'], correct: 3, timeLimit: 15 },
    { text: 'Де дані зберігаються після закриття вкладки?', options: ['У змінній', 'У localStorage', 'У DOM', 'У стеку викликів'], correct: 1, timeLimit: 12 },
];

const STORAGE_KEY = 'quizResults';
const $ = (id) => document.getElementById(id);

// ===== Canvas =====
const canvas = $('timer');
const ctx = canvas.getContext('2d');
const SIZE = canvas.width; // логічний розмір 200x200
// Чітке зображення на екранах з високою щільністю пікселів
const ratio = window.devicePixelRatio || 1;
canvas.style.width = canvas.style.height = `${SIZE}px`;
canvas.width = canvas.height = SIZE * ratio;
ctx.scale(ratio, ratio);

// ===== Стан =====
const state = {
    index: 0,        // номер поточного питання
    score: 0,
    remaining: 0,    // залишок часу, мс
    limit: 1,        // повний час на питання, мс
    deadline: 0,     // момент завершення за шкалою performance.now()
    frameId: null,   // id кадру для cancelAnimationFrame
    phase: 'idle',   // idle | running | paused | answered
};

// Малює один кадр: сіре кільце, дугу залишку часу та секунди в центрі
function drawTimer() {
    const center = SIZE / 2;
    const radius = 82;
    const fraction = Math.max(0, state.remaining / state.limit);
    const startAngle = -Math.PI / 2; // 12 година

    ctx.clearRect(0, 0, SIZE, SIZE);

    ctx.lineWidth = 16;
    ctx.lineCap = 'butt';
    ctx.strokeStyle = '#e4e8ee';
    ctx.beginPath();
    ctx.arc(center, center, radius, 0, Math.PI * 2);
    ctx.stroke();

    const color = fraction > 0.5 ? '#2f7d32' : fraction > 0.25 ? '#e08a00' : '#c62828';
    if (fraction > 0) {
        ctx.lineCap = 'round';
        ctx.strokeStyle = color;
        ctx.beginPath();
        ctx.arc(center, center, radius, startAngle, startAngle + Math.PI * 2 * fraction);
        ctx.stroke();
    }

    ctx.fillStyle = color;
    ctx.font = 'bold 48px system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(Math.ceil(state.remaining / 1000), center, center);
}

// ===== Цикл анімації =====
// Залишок рахується від реального часу, тому не залежить від частоти екрана
function tick(now) {
    state.remaining = Math.max(0, state.deadline - now);
    drawTimer();

    if (state.remaining === 0) {
        finishQuestion(null); // час вийшов
        return;
    }
    state.frameId = requestAnimationFrame(tick);
}

function startLoop() {
    stopLoop(); // щоб ніколи не працювало два цикли одночасно
    state.deadline = performance.now() + state.remaining;
    state.phase = 'running';
    state.frameId = requestAnimationFrame(tick);
}

function stopLoop() {
    cancelAnimationFrame(state.frameId);
    state.frameId = null;
}

// ===== Логіка вікторини =====
function showQuestion() {
    const question = questions[state.index];
    $('progress').textContent = `Питання ${state.index + 1} із ${questions.length} · бали: ${state.score}`;
    $('question').textContent = question.text;
    $('feedback').textContent = '';
    $('next').hidden = true;

    $('answers').replaceChildren(...question.options.map((option, i) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = `${i + 1}. ${option}`;
        button.addEventListener('click', () => finishQuestion(i));
        return button;
    }));

    state.limit = state.remaining = question.timeLimit * 1000;
    drawTimer();
    $('pause').disabled = false;
    startLoop();
}

// choice - індекс обраної відповіді або null, якщо час вийшов
function finishQuestion(choice) {
    if (state.phase !== 'running') return;

    // Фіксуємо залишок саме в момент кліку
    if (choice !== null) state.remaining = Math.max(0, state.deadline - performance.now());
    stopLoop();
    state.phase = 'answered';
    drawTimer();

    const { correct } = questions[state.index];
    const buttons = $('answers').children;
    [...buttons].forEach((button) => { button.disabled = true; });
    buttons[correct].classList.add('correct');

    if (choice === correct) {
        state.score++;
        $('feedback').textContent = 'Правильно!';
    } else {
        if (choice !== null) buttons[choice].classList.add('wrong');
        $('feedback').textContent = choice === null ? 'Час вийшов!' : 'Неправильно.';
    }

    $('progress').textContent = `Питання ${state.index + 1} із ${questions.length} · бали: ${state.score}`;
    $('pause').disabled = true;
    $('next').textContent = state.index === questions.length - 1 ? 'Завершити' : 'Далі';
    $('next').hidden = false;
}

function startQuiz() {
    state.index = 0;
    state.score = 0;
    $('start').disabled = true;
    $('stop').disabled = false;
    $('pause').textContent = 'Пауза';
    showQuestion();
}

// Повертає інтерфейс у початковий стан і зупиняє анімацію
function resetQuiz(message) {
    stopLoop();
    state.phase = 'idle';
    $('answers').replaceChildren();
    $('question').textContent = '';
    $('feedback').textContent = '';
    $('progress').textContent = message;
    $('next').hidden = true;
    $('start').disabled = false;
    $('pause').disabled = true;
    $('stop').disabled = true;
    $('pause').textContent = 'Пауза';
    state.remaining = 0;
    drawTimer();
}

function nextQuestion() {
    state.index++;
    if (state.index < questions.length) {
        showQuestion();
        return;
    }
    saveResult(state.score, questions.length);
    resetQuiz(`Вікторину завершено! Результат: ${state.score} із ${questions.length}`);
}

function togglePause() {
    if (state.phase === 'running') {
        state.remaining = Math.max(0, state.deadline - performance.now());
        stopLoop();
        state.phase = 'paused';
        $('pause').textContent = 'Продовжити';
    } else if (state.phase === 'paused') {
        $('pause').textContent = 'Пауза';
        startLoop();
    }
    // Під час паузи відповідати не можна
    [...$('answers').children].forEach((button) => { button.disabled = state.phase === 'paused'; });
}

// ===== Збереження результатів у localStorage =====
function loadResults() {
    try {
        const data = JSON.parse(localStorage.getItem(STORAGE_KEY));
        return Array.isArray(data) ? data : [];
    } catch {
        return [];
    }
}

function saveResult(score, total) {
    const results = [{ score, total, date: new Date().toISOString() }, ...loadResults()].slice(0, 10);
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(results));
    } catch {
        // сховище недоступне - вікторина працює й без історії
    }
    renderResults();
}

function renderResults() {
    const items = loadResults().map(({ score, total, date }) => {
        const li = document.createElement('li');
        li.textContent = `${score} із ${total} - ${new Date(date).toLocaleString('uk-UA')}`;
        return li;
    });
    $('results').replaceChildren(...items);
    $('clear').hidden = items.length === 0;
}

// ===== Події =====
$('start').addEventListener('click', startQuiz);
$('pause').addEventListener('click', togglePause);
$('stop').addEventListener('click', () => resetQuiz('Вікторину зупинено. Результат не збережено.'));
$('next').addEventListener('click', nextQuestion);
$('clear').addEventListener('click', () => {
    localStorage.removeItem(STORAGE_KEY);
    renderResults();
});

document.addEventListener('keydown', (event) => {
    const button = $('answers').children[Number(event.key) - 1];
    if (button) button.click(); // вимкнені кнопки клік ігнорують
});

// Вкладка неактивна - ставимо на паузу, щоб час не «згорів»
document.addEventListener('visibilitychange', () => {
    if (document.hidden && state.phase === 'running') togglePause();
});

drawTimer();
renderResults();
