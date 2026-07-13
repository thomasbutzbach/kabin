// kabin – clientseitige Oberfläche.
// Rendert Login, Board-Ansicht (Lanes + Karten, Drag & Drop) und Archiv.
// Sämtliche Serverkommunikation läuft über api.js; gerendertes Markdown
// kommt bereits sanitisiert vom Backend.

import { api, setCsrfToken, ApiError } from './api.js';
import { el, clear, promptDialog, confirmDialog, alertDialog, cardDialog, colorDialog, boardPickerDialog, showError, showInfo } from './ui.js';

const Sortable = window.Sortable;
const LAST_BOARD_KEY = 'kabin.lastBoardId';
const VERSION = document.getElementById('app').dataset.version || '';

const state = {
    boards: [],
    currentBoardId: null,
    board: null,
    view: 'board',   // 'board' | 'archive'
    archive: [],
};

const root = () => document.getElementById('app');

// Nach einem Karten-Drag (forceFallback) feuert der Browser noch ein click auf
// die Karte. Dieses Flag verschluckt genau diesen einen Klick, damit sich nach
// dem Verschieben nicht der Bearbeiten-Dialog öffnet.
let suppressCardClick = false;

// ---------------------------------------------------------------- Fehler

function handleError(err) {
    if (err instanceof ApiError && err.status === 401) {
        setCsrfToken(null);
        showError('Sitzung abgelaufen. Bitte erneut anmelden.');
        renderLogin();
        return;
    }
    console.error(err);
    showError(err instanceof ApiError ? err.message : 'Ein Fehler ist aufgetreten.');
}

async function guard(fn) {
    try {
        await fn();
    } catch (err) {
        handleError(err);
    }
}

// ---------------------------------------------------------------- Laden

async function loadBoards() {
    state.boards = (await api.boards()).boards;
}

async function loadBoard(id) {
    const data = await api.board(id);
    state.board = data.board;
    state.currentBoardId = id;
    localStorage.setItem(LAST_BOARD_KEY, String(id));
}

async function refreshBoard() {
    if (state.currentBoardId !== null) {
        await loadBoard(state.currentBoardId);
    }
    render();
}

function pickInitialBoardId() {
    if (state.boards.length === 0) return null;
    const stored = Number(localStorage.getItem(LAST_BOARD_KEY));
    return state.boards.some((b) => b.id === stored) ? stored : state.boards[0].id;
}

// ---------------------------------------------------------------- Login

function renderLogin() {
    const app = root();
    app.removeAttribute('aria-busy');
    clear(app);

    const password = el('input', { type: 'password', class: 'dialog-input', placeholder: 'Passwort', autocomplete: 'current-password', required: 'required' });

    const form = el('form', { class: 'login-form',
        onsubmit: (e) => {
            e.preventDefault();
            guard(async () => {
                const res = await api.login(password.value);
                setCsrfToken(res.csrf_token);
                await enterApp();
            });
        } },
        el('h1', { class: 'login-title' }, 'kabin'),
        el('label', { class: 'dialog-label' }, 'Passwort'),
        password,
        el('button', { type: 'submit', class: 'btn btn-primary btn-block' }, 'Anmelden'),
    );

    app.append(el('div', { class: 'login' },
        el('img', { class: 'login-signet', src: '/assets/kabin-signet.svg', alt: '', width: '84', height: '84' }),
        form,
    ));
    password.focus();
}

// ---------------------------------------------------------------- App-Einstieg

async function enterApp() {
    await loadBoards();
    state.currentBoardId = pickInitialBoardId();
    if (state.currentBoardId !== null) {
        await loadBoard(state.currentBoardId);
    } else {
        state.board = null;
    }
    state.view = 'board';
    render();
}

// ---------------------------------------------------------------- Rendern

function render() {
    const app = root();
    // Horizontale Scroll-Position sichern, damit das Neu-Rendern (z. B. nach
    // einem Drag & Drop) die Ansicht nicht zur ersten Lane zurückspringt.
    const scroll = captureBoardScroll();
    app.removeAttribute('aria-busy');
    clear(app);
    app.append(renderHeader());
    app.append(state.view === 'archive' ? renderArchive() : renderBoardView());

    if (state.view === 'board' && Sortable) {
        attachSortables();
    }
    restoreBoardScroll(scroll);
}

// Scroll-Position des Board-Containers festhalten – inkl. Board-ID, damit sie
// nur beim erneuten Rendern desselben Boards wiederhergestellt wird (beim
// Wechsel auf ein anderes Board soll bewusst links begonnen werden).
function captureBoardScroll() {
    const container = document.querySelector('.board-scroll');
    const lanes = document.querySelector('.lanes');
    if (!container || !lanes) return null;
    return { boardId: Number(lanes.dataset.boardId), left: container.scrollLeft };
}

function restoreBoardScroll(prev) {
    if (!prev || state.view !== 'board' || !state.board || state.board.id !== prev.boardId) return;
    const container = document.querySelector('.board-scroll');
    if (container) container.scrollLeft = prev.left;
}

function renderHeader() {
    const tabs = el('nav', { class: 'board-tabs' },
        ...state.boards.map((b) => el('button', {
            class: 'board-tab' + (b.id === state.currentBoardId && state.view === 'board' ? ' active' : ''),
            dataset: { boardId: b.id },
            onclick: () => guard(async () => { state.view = 'board'; await loadBoard(b.id); render(); }),
        },
        b.color ? el('span', { class: 'tab-dot', style: 'background:' + b.color }) : null,
        b.name)),
    );

    const current = state.boards.find((b) => b.id === state.currentBoardId);
    const switcher = el('button', { class: 'board-switch', onclick: openBoardPicker,
        disabled: state.boards.length === 0 ? 'disabled' : null },
        current && current.color ? el('span', { class: 'tab-dot', style: 'background:' + current.color }) : null,
        el('span', { class: 'board-switch-name' }, current ? current.name : 'Board wählen'),
        el('span', { class: 'board-switch-caret', 'aria-hidden': 'true' }, '▾'),
    );

    return el('header', { class: 'app-header' },
        el('div', { class: 'brand' },
            el('img', { class: 'brand-logo', src: '/assets/kabin-logo.svg', alt: 'kabin', width: '85', height: '28' }),
            VERSION ? el('span', { class: 'brand-version' }, 'v' + VERSION) : null,
        ),
        switcher,
        tabs,
        el('div', { class: 'header-actions' },
            el('button', { class: 'btn btn-small', onclick: onCreateBoard }, '+ Board'),
            el('button', { class: 'btn btn-small', onclick: onImportTrello, title: 'Trello-Export (JSON) importieren' }, 'Import'),
            el('button', { class: 'btn btn-small' + (state.view === 'archive' ? ' active' : ''), onclick: onToggleArchive },
                state.view === 'archive' ? 'Zurück' : 'Archiv'),
            el('button', { class: 'btn btn-small', onclick: onLogout }, 'Abmelden'),
        ),
    );
}

function renderBoardView() {
    if (state.boards.length === 0) {
        return el('main', { class: 'empty-state' },
            el('p', {}, 'Noch kein Board vorhanden.'),
            el('button', { class: 'btn btn-primary', onclick: onCreateBoard }, 'Erstes Board anlegen'),
        );
    }

    const board = state.board;
    const lanes = el('div', { class: 'lanes', dataset: { boardId: board.id } },
        ...board.lanes.map(renderLane),
    );

    return el('main', { class: 'board-main' },
        el('div', { class: 'board-toolbar' },
            el('h1', { class: 'board-name' }, board.name),
            el('button', { class: 'btn btn-small', onclick: () => onRenameBoard(board) }, 'Umbenennen'),
            el('button', { class: 'btn btn-small', onclick: () => onSetBoardColor(board) }, 'Farbe'),
            el('button', { class: 'btn btn-small', onclick: () => onExportBoard(board), title: 'Board als JSON exportieren' }, 'Export'),
            el('button', { class: 'btn btn-small btn-danger', onclick: () => onDeleteBoard(board) }, 'Löschen'),
        ),
        el('div', { class: 'board-scroll' + (board.color ? ' has-color' : ''), style: board.color ? 'background:' + board.color : null },
            lanes,
            el('button', { class: 'add-lane', onclick: () => onCreateLane(board.id) }, '+ Lane'),
        ),
    );
}

function renderLane(lane) {
    const cards = el('div', { class: 'lane-cards', dataset: { laneId: lane.id } },
        ...lane.cards.map(renderCard),
    );

    return el('section', { class: 'lane', dataset: { laneId: lane.id } },
        el('div', { class: 'lane-header' },
            el('span', { class: 'lane-title' }, lane.title),
            el('div', { class: 'lane-menu' },
                el('button', { class: 'icon-btn', title: 'Umbenennen', onclick: () => onRenameLane(lane) }, '✎'),
                el('button', { class: 'icon-btn', title: 'Löschen', onclick: () => onDeleteLane(lane) }, '🗑'),
            ),
        ),
        cards,
        el('button', { class: 'add-card', onclick: () => onCreateCard(lane.id) }, '+ Karte'),
    );
}

function renderCard(card) {
    return el('article', { class: 'card', dataset: { cardId: card.id },
        onclick: () => { if (suppressCardClick) { suppressCardClick = false; return; } onEditCard(card); } },
        el('div', { class: 'card-headline', html: card.headline_html }),
        card.body_html ? el('div', { class: 'card-body', html: card.body_html }) : null,
    );
}

function renderArchive() {
    if (state.archive.length === 0) {
        return el('main', { class: 'empty-state' }, el('p', {}, 'Keine archivierten Karten.'));
    }

    return el('main', { class: 'archive' },
        ...state.archive.map((board) => el('section', { class: 'archive-board' },
            el('h2', { class: 'archive-board-name' }, board.name),
            ...board.lanes.map((lane) => el('div', { class: 'archive-lane' },
                el('h3', { class: 'archive-lane-title' }, lane.title),
                ...lane.cards.map((card) => el('article', { class: 'card archive-card' },
                    el('div', { class: 'card-headline', html: card.headline_html }),
                    card.body_html ? el('div', { class: 'card-body', html: card.body_html }) : null,
                    el('div', { class: 'archive-card-actions' },
                        el('button', { class: 'btn btn-small', onclick: () => onReactivate(card.id) }, 'Reaktivieren'),
                        // Endgültiges Löschen bewusst nur hier im Archiv – erst so
                        // lässt sich eine Lane vollständig leeren (und danach löschen).
                        el('button', { class: 'btn btn-small btn-danger', onclick: () => onDeleteArchivedCard(card.id) }, 'Löschen'),
                    ),
                )),
            )),
        )),
    );
}

// ---------------------------------------------------------------- Drag & Drop

function attachSortables() {
    // Boards sortieren.
    const tabs = document.querySelector('.board-tabs');
    if (tabs) {
        new Sortable(tabs, {
            animation: 150,
            onEnd: (evt) => guard(async () => {
                await api.moveBoard(Number(evt.item.dataset.boardId), evt.newIndex);
                await loadBoards();
                render();
            }),
        });
    }

    // Lanes innerhalb des Boards sortieren (nur über den Lane-Kopf ziehbar).
    const lanes = document.querySelector('.lanes');
    if (lanes) {
        new Sortable(lanes, {
            group: 'lanes',
            handle: '.lane-header',
            animation: 150,
            onEnd: (evt) => guard(async () => {
                await api.moveLane(Number(evt.item.dataset.laneId), evt.newIndex);
                await refreshBoard();
            }),
        });
    }

    // Karten innerhalb/zwischen Lanes verschieben.
    document.querySelectorAll('.lane-cards').forEach((container) => {
        new Sortable(container, {
            group: 'cards',
            animation: 150,
            // forceFallback: statt des halbtransparenten Browser-Drag-Images
            // zieht ein echter DOM-Klon (.sortable-drag) am Cursor – den können
            // wir stylen (leichter Tilt, siehe CSS). fallbackTolerance
            // sorgt dafür, dass ein simpler Klick weiterhin die Karte öffnet.
            // fallbackOnBody: Klon an <body> hängen, sonst versetzt ihn das
            // fixe Positionieren im Scroll-Container weit weg vom Cursor.
            forceFallback: true,
            fallbackTolerance: 3,
            fallbackOnBody: true,
            onStart: () => { suppressCardClick = false; },
            onEnd: (evt) => {
                // Den click, der gleich nach dem Drop feuert, unterdrücken.
                suppressCardClick = true;
                setTimeout(() => { suppressCardClick = false; }, 0);
                guard(async () => {
                    await api.moveCard(
                        Number(evt.item.dataset.cardId),
                        Number(evt.to.dataset.laneId),
                        evt.newIndex,
                    );
                    await refreshBoard();
                });
            },
        });
    });
}

// ---------------------------------------------------------------- Aktionen

function openBoardPicker() {
    guard(async () => {
        const id = await boardPickerDialog({ boards: state.boards, currentId: state.currentBoardId });
        if (id === null) return;
        state.view = 'board';
        if (id !== state.currentBoardId || !state.board) await loadBoard(id);
        render();
    });
}

function onCreateBoard() {
    guard(async () => {
        const name = await promptDialog({ title: 'Neues Board', label: 'Name', submitLabel: 'Anlegen' });
        if (!name) return;
        const res = await api.createBoard(name);
        await loadBoards();
        state.view = 'board';
        await loadBoard(res.board.id);
        render();
    });
}

function onImportTrello() {
    const input = el('input', { type: 'file', accept: '.json,application/json', style: 'display:none' });
    input.addEventListener('change', () => {
        const file = input.files && input.files[0];
        input.remove();
        if (!file) return;

        guard(async () => {
            const text = await file.text();
            let data;
            try {
                data = JSON.parse(text);
            } catch {
                showError('Die Datei ist kein gültiges JSON.');
                return;
            }

            const res = await api.importTrello(data);
            const r = res.import;
            await loadBoards();
            state.view = 'board';
            await loadBoard(r.board_id);
            render();
            showInfo(`„${r.name}" importiert: ${r.lanes} Lanes, ${r.active_cards} Karten` +
                (r.archived_cards ? `, ${r.archived_cards} archiviert` : '') + '.');
        });
    });
    document.body.append(input);
    input.click();
}

function onExportBoard(board) {
    guard(async () => {
        const data = await api.exportBoard(board.id);
        const json = JSON.stringify(data.export, null, 2);
        const url = URL.createObjectURL(new Blob([json], { type: 'application/json' }));
        const link = el('a', { href: url, download: exportFilename(board.name) });
        document.body.append(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        showInfo('Board exportiert.');
    });
}

function exportFilename(name) {
    const base = (name || 'board').replace(/[^\p{L}\p{N}._-]+/gu, '_').replace(/^_+|_+$/g, '');
    return (base || 'board') + '.json';
}

function onRenameBoard(board) {
    guard(async () => {
        const name = await promptDialog({ title: 'Board umbenennen', label: 'Name', value: board.name });
        if (!name) return;
        await api.updateBoard(board.id, { name });
        await loadBoards();
        await refreshBoard();
    });
}

function onSetBoardColor(board) {
    guard(async () => {
        const color = await colorDialog({ current: board.color || null });
        if (color === null) return; // abgebrochen
        await api.updateBoard(board.id, { color });
        await loadBoards();       // Farbpunkte in den Tabs aktualisieren
        await refreshBoard();
    });
}

function onDeleteBoard(board) {
    guard(async () => {
        const ok = await confirmDialog({ title: 'Board löschen?', message: `„${board.name}" samt allen Lanes und Karten wird gelöscht.`, confirmLabel: 'Löschen', danger: true });
        if (!ok) return;
        await api.deleteBoard(board.id);
        localStorage.removeItem(LAST_BOARD_KEY);
        await enterApp();
    });
}

function onCreateLane(boardId) {
    guard(async () => {
        const title = await promptDialog({ title: 'Neue Lane', label: 'Titel', submitLabel: 'Anlegen' });
        if (!title) return;
        await api.createLane(boardId, title);
        await refreshBoard();
    });
}

function onRenameLane(lane) {
    guard(async () => {
        const title = await promptDialog({ title: 'Lane umbenennen', label: 'Titel', value: lane.title });
        if (!title) return;
        await api.renameLane(lane.id, title);
        await refreshBoard();
    });
}

function onDeleteLane(lane) {
    guard(async () => {
        // Nur leere Lanes lassen sich löschen. Sichtbare (aktive) Karten sofort
        // per Modal abfangen; archivierte Karten kennt das Frontend nicht –
        // die deckt der Backend-Guard (409) ab.
        if (lane.cards.length > 0) {
            const n = lane.cards.length;
            await alertDialog({
                title: 'Lane nicht leer',
                message: `„${lane.title}" enthält noch ${n} Karte${n === 1 ? '' : 'n'}. Verschiebe oder archiviere sie zuerst.`,
            });
            return;
        }

        const ok = await confirmDialog({ title: 'Lane löschen?', message: `„${lane.title}" wird gelöscht.`, confirmLabel: 'Löschen', danger: true });
        if (!ok) return;

        try {
            await api.deleteLane(lane.id);
        } catch (err) {
            if (err instanceof ApiError && err.status === 409) {
                await alertDialog({ title: 'Lane nicht leer', message: err.message });
                return;
            }
            throw err;
        }
        await refreshBoard();
    });
}

function onCreateCard(laneId) {
    guard(async () => {
        const res = await cardDialog({ isNew: true });
        if (!res || res.action !== 'save') return;
        await api.createCard(laneId, res.headline, res.body);
        await refreshBoard();
    });
}

function onEditCard(card) {
    guard(async () => {
        const res = await cardDialog({ headline: card.headline, body: card.body });
        if (!res) return;

        if (res.action === 'save') {
            await api.updateCard(card.id, { headline: res.headline, body: res.body });
        } else if (res.action === 'archive') {
            await api.archiveCard(card.id);
        }
        await refreshBoard();
    });
}

function onReactivate(cardId) {
    guard(async () => {
        await api.unarchiveCard(cardId);
        state.archive = (await api.archive()).boards;
        render();
    });
}

function onDeleteArchivedCard(cardId) {
    guard(async () => {
        const ok = await confirmDialog({ title: 'Karte endgültig löschen?', message: 'Die archivierte Karte wird unwiderruflich gelöscht.', confirmLabel: 'Löschen', danger: true });
        if (!ok) return;
        await api.deleteCard(cardId);
        state.archive = (await api.archive()).boards;
        render();
    });
}

function onToggleArchive() {
    guard(async () => {
        if (state.view === 'archive') {
            state.view = 'board';
            render();
            return;
        }
        state.archive = (await api.archive()).boards;
        state.view = 'archive';
        render();
    });
}

function onLogout() {
    guard(async () => {
        await api.logout();
        setCsrfToken(null);
        renderLogin();
    });
}

// ---------------------------------------------------------------- Start

guard(async () => {
    const session = await api.session();
    if (session.authenticated) {
        setCsrfToken(session.csrf_token);
        await enterApp();
    } else {
        renderLogin();
    }
});
