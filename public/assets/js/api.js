// API-Client für kabin. Kapselt fetch, JSON, CSRF-Token und Fehler.
// Das Backend liefert ausschließlich JSON; hier liegt die einzige Stelle,
// die mit der HTTP-API spricht.

let csrfToken = null;

export function setCsrfToken(token) {
    csrfToken = token;
}

export class ApiError extends Error {
    constructor(status, message) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
    }
}

const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

async function request(method, path, body) {
    const opts = { method, headers: {} };

    if (body !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(body);
    }
    if (WRITE_METHODS.includes(method) && csrfToken) {
        opts.headers['X-CSRF-Token'] = csrfToken;
    }

    const res = await fetch('/api' + path, opts);

    if (res.status === 204) {
        return null;
    }

    const data = await res.json().catch(() => null);
    if (!res.ok) {
        throw new ApiError(res.status, (data && data.error) || 'Unbekannter Fehler.');
    }
    return data;
}

export const api = {
    // Auth
    session: () => request('GET', '/auth/session'),
    login: (password) => request('POST', '/auth/login', { password }),
    logout: () => request('POST', '/auth/logout'),

    // Boards
    boards: () => request('GET', '/boards'),
    board: (id) => request('GET', '/boards/' + id),
    createBoard: (name, color) => request('POST', '/boards', { name, color: color || null }),
    updateBoard: (id, fields) => request('PATCH', '/boards/' + id, fields),
    exportBoard: (id) => request('GET', '/boards/' + id + '/export'),
    moveBoard: (id, index) => request('PATCH', '/boards/' + id + '/move', { index }),
    deleteBoard: (id) => request('DELETE', '/boards/' + id),

    // Lanes
    createLane: (boardId, title) => request('POST', '/lanes', { board_id: boardId, title }),
    renameLane: (id, title) => request('PATCH', '/lanes/' + id, { title }),
    moveLane: (id, index) => request('PATCH', '/lanes/' + id + '/move', { index }),
    deleteLane: (id) => request('DELETE', '/lanes/' + id),

    // Cards
    createCard: (laneId, headline, body) => request('POST', '/cards', { lane_id: laneId, headline, body }),
    updateCard: (id, fields) => request('PATCH', '/cards/' + id, fields),
    moveCard: (id, laneId, index) => request('PATCH', '/cards/' + id + '/move', { lane_id: laneId, index }),
    archiveCard: (id) => request('POST', '/cards/' + id + '/archive'),
    unarchiveCard: (id) => request('POST', '/cards/' + id + '/unarchive'),
    deleteCard: (id) => request('DELETE', '/cards/' + id),

    // Archiv
    archive: () => request('GET', '/archive'),

    // Import
    importTrello: (data) => request('POST', '/import/trello', { data }),
};
