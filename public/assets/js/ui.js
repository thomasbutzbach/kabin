// Kleine UI-Helfer: DOM-Erzeugung, modale Dialoge (statt prompt/confirm)
// und ein transientes Fehlerbanner.

/**
 * Erzeugt ein DOM-Element.
 * Wichtig: `html` setzt innerHTML und ist NUR für serverseitig
 * sanitisiertes HTML gedacht (z. B. gerendertes Markdown). Für Nutzertext
 * immer Kinder als String übergeben (werden als Textknoten eingefügt).
 */
export function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);

    for (const [key, value] of Object.entries(props)) {
        if (value === null || value === undefined) continue;
        if (key === 'class') node.className = value;
        else if (key === 'html') node.innerHTML = value;
        else if (key === 'dataset') Object.assign(node.dataset, value);
        else if (key.startsWith('on') && typeof value === 'function') {
            node.addEventListener(key.slice(2).toLowerCase(), value);
        } else {
            node.setAttribute(key, value);
        }
    }

    for (const child of children.flat()) {
        if (child === null || child === undefined || child === false) continue;
        node.append(child.nodeType ? child : document.createTextNode(String(child)));
    }
    return node;
}

export function clear(node) {
    while (node.firstChild) node.removeChild(node.firstChild);
}

function closeAndRemove(dialog) {
    dialog.close();
    dialog.remove();
}

/**
 * Einzeiliger Text-Dialog (Ersatz für prompt). Resolved mit dem Wert
 * oder null bei Abbruch.
 */
export function promptDialog({ title, label = '', value = '', placeholder = '', submitLabel = 'Speichern' }) {
    return new Promise((resolve) => {
        const input = el('input', { type: 'text', value, placeholder, class: 'dialog-input' });

        const form = el('form', { method: 'dialog', class: 'dialog-form',
            onsubmit: (e) => { e.preventDefault(); const v = input.value.trim(); closeAndRemove(dialog); resolve(v === '' ? null : v); } },
            el('h2', { class: 'dialog-title' }, title),
            label ? el('label', { class: 'dialog-label' }, label) : null,
            input,
            el('div', { class: 'dialog-actions' },
                el('button', { type: 'button', class: 'btn', onclick: () => { closeAndRemove(dialog); resolve(null); } }, 'Abbrechen'),
                el('button', { type: 'submit', class: 'btn btn-primary' }, submitLabel),
            ),
        );

        const dialog = el('dialog', { class: 'dialog', oncancel: () => { closeAndRemove(dialog); resolve(null); } }, form);
        document.body.append(dialog);
        dialog.showModal();
        input.focus();
        input.select();
    });
}

/**
 * Bestätigungsdialog (Ersatz für confirm). Resolved mit true/false.
 */
export function confirmDialog({ title, message = '', confirmLabel = 'OK', danger = false }) {
    return new Promise((resolve) => {
        const form = el('form', { method: 'dialog', class: 'dialog-form' },
            el('h2', { class: 'dialog-title' }, title),
            message ? el('p', { class: 'dialog-message' }, message) : null,
            el('div', { class: 'dialog-actions' },
                el('button', { type: 'button', class: 'btn', onclick: () => { closeAndRemove(dialog); resolve(false); } }, 'Abbrechen'),
                el('button', { type: 'button', class: 'btn ' + (danger ? 'btn-danger' : 'btn-primary'),
                    onclick: () => { closeAndRemove(dialog); resolve(true); } }, confirmLabel),
            ),
        );
        const dialog = el('dialog', { class: 'dialog', oncancel: () => { closeAndRemove(dialog); resolve(false); } }, form);
        document.body.append(dialog);
        dialog.showModal();
    });
}

// --- Markdown-Formatierung für die Toolbar -----------------------------

function applyInline(textarea, marker, placeholder) {
    const { selectionStart: s, selectionEnd: e, value } = textarea;
    const inner = value.slice(s, e) || placeholder;
    textarea.value = value.slice(0, s) + marker + inner + marker + value.slice(e);
    const start = s + marker.length;
    textarea.setSelectionRange(start, start + inner.length);
    textarea.focus();
}

function applyLinePrefix(textarea, prefix) {
    const { selectionStart: s, value } = textarea;
    const lineStart = value.lastIndexOf('\n', s - 1) + 1;
    textarea.value = value.slice(0, lineStart) + prefix + value.slice(lineStart);
    const pos = s + prefix.length;
    textarea.setSelectionRange(pos, pos);
    textarea.focus();
}

function applyLink(textarea) {
    const { selectionStart: s, selectionEnd: e, value } = textarea;
    const label = value.slice(s, e) || 'Text';
    const snippet = '[' + label + '](https://)';
    textarea.value = value.slice(0, s) + snippet + value.slice(e);
    const urlStart = s + label.length + 3;
    textarea.setSelectionRange(urlStart, urlStart + 8); // "https://" markiert
    textarea.focus();
}

// `block: true` markiert zeilenbezogene Werkzeuge (Prefix am Zeilenanfang).
// Sie ergeben nur in mehrzeiligen Feldern Sinn – die Überschrift bekommt
// deshalb nur die Inline-Werkzeuge (siehe markdownToolbar).
const MD_TOOLS = [
    { label: 'B', title: 'Fett', style: 'font-weight:700', run: (t) => applyInline(t, '**', 'fett') },
    { label: 'I', title: 'Kursiv', style: 'font-style:italic', run: (t) => applyInline(t, '*', 'kursiv') },
    { label: 'S', title: 'Durchgestrichen', style: 'text-decoration:line-through', run: (t) => applyInline(t, '~~', 'durchgestrichen') },
    { label: 'H', title: 'Überschrift', block: true, run: (t) => applyLinePrefix(t, '## ') },
    { label: '“ ”', title: 'Zitat', block: true, run: (t) => applyLinePrefix(t, '> ') },
    { label: '• Liste', title: 'Liste', block: true, run: (t) => applyLinePrefix(t, '- ') },
    { label: '</>', title: 'Code', run: (t) => applyInline(t, '`', 'code') },
    { label: '🔗', title: 'Link', run: (t) => applyLink(t) },
];

function markdownToolbar(textarea, { inlineOnly = false } = {}) {
    const tools = inlineOnly ? MD_TOOLS.filter((tool) => !tool.block) : MD_TOOLS;
    return el('div', { class: 'md-toolbar' },
        ...tools.map((tool) => el('button', {
            type: 'button', class: 'md-btn', title: tool.title, style: tool.style || null,
            // mousedown statt click: Fokus/Selektion im Textarea bleibt erhalten.
            onmousedown: (e) => { e.preventDefault(); tool.run(textarea); },
        }, tool.label)),
    );
}

/**
 * Karten-Dialog (Anlegen/Bearbeiten). Resolved mit
 * { action: 'save'|'archive'|'delete', headline, body } oder null.
 */
export function cardDialog({ headline = '', body = '', isNew = false }) {
    return new Promise((resolve) => {
        const headlineInput = el('textarea', { class: 'dialog-input dialog-headline', rows: '2', placeholder: 'Überschrift (Markdown)' });
        headlineInput.value = headline;
        const bodyInput = el('textarea', { class: 'dialog-input dialog-body', rows: '8', placeholder: 'Beschreibung (Markdown)' });
        bodyInput.value = body;

        const finish = (action) => {
            const h = headlineInput.value.trim();
            if ((action === 'save') && h === '') { headlineInput.focus(); return; }
            closeAndRemove(dialog);
            resolve({ action, headline: h, body: bodyInput.value });
        };

        // Bewusst kein „Löschen" hier – an dieser Stelle zu gefährlich.
        // Archivieren ist reversibel und ausreichend.
        const secondaryActions = isNew ? [] : [
            el('button', { type: 'button', class: 'btn', onclick: () => finish('archive') }, 'Archivieren'),
        ];

        const form = el('form', { method: 'dialog', class: 'dialog-form dialog-card',
            onsubmit: (e) => { e.preventDefault(); finish('save'); } },
            el('h2', { class: 'dialog-title' }, isNew ? 'Neue Karte' : 'Karte bearbeiten'),
            el('label', { class: 'dialog-label' }, 'Überschrift'),
            markdownToolbar(headlineInput, { inlineOnly: true }),
            headlineInput,
            el('label', { class: 'dialog-label' }, 'Beschreibung'),
            markdownToolbar(bodyInput),
            bodyInput,
            el('div', { class: 'dialog-actions' },
                el('button', { type: 'button', class: 'btn', onclick: () => { closeAndRemove(dialog); resolve(null); } }, 'Abbrechen'),
                ...secondaryActions,
                el('button', { type: 'submit', class: 'btn btn-primary' }, 'Speichern'),
            ),
        );

        const dialog = el('dialog', { class: 'dialog', oncancel: () => { closeAndRemove(dialog); resolve(null); } }, form);
        document.body.append(dialog);
        dialog.showModal();
        headlineInput.focus();
    });
}

// Kuratierte, gedämpfte Board-Farben – funktionieren mit hellen Lanes darauf.
export const BOARD_COLORS = [
    { name: 'Salbei', hex: '#6f8f6a' },
    { name: 'Tanne', hex: '#3f6f63' },
    { name: 'Rauchblau', hex: '#5b7fa6' },
    { name: 'Schiefer', hex: '#5a6577' },
    { name: 'Pflaume', hex: '#7d5f86' },
    { name: 'Ton', hex: '#b3714e' },
    { name: 'Ocker', hex: '#a98a3f' },
    { name: 'Altrosa', hex: '#a76472' },
];

/**
 * Board-Farbwähler. Resolved mit einem Hex-String, '' für "Standard"
 * (Farbe entfernen) oder null bei Abbruch.
 */
export function colorDialog({ current = null }) {
    return new Promise((resolve) => {
        const swatch = (hex, label, isDefault = false) => el('button', {
            type: 'button',
            class: 'swatch' + ((current === hex || (isDefault && !current)) ? ' selected' : '') + (isDefault ? ' swatch-default' : ''),
            title: label,
            style: isDefault ? null : 'background:' + hex,
            onclick: () => { closeAndRemove(dialog); resolve(isDefault ? '' : hex); },
        }, isDefault ? 'Standard' : '');

        const form = el('form', { method: 'dialog', class: 'dialog-form' },
            el('h2', { class: 'dialog-title' }, 'Board-Farbe'),
            el('div', { class: 'swatches' },
                swatch(null, 'Standard', true),
                ...BOARD_COLORS.map((c) => swatch(c.hex, c.name)),
            ),
            el('div', { class: 'dialog-actions' },
                el('button', { type: 'button', class: 'btn', onclick: () => { closeAndRemove(dialog); resolve(null); } }, 'Abbrechen'),
            ),
        );

        const dialog = el('dialog', { class: 'dialog', oncancel: () => { closeAndRemove(dialog); resolve(null); } }, form);
        document.body.append(dialog);
        dialog.showModal();
    });
}

/**
 * Reiner Hinweis-/Fehler-Dialog mit einem einzigen Button (kein Abbrechen).
 * Resolved, sobald der Dialog geschlossen wird.
 */
export function alertDialog({ title, message = '', buttonLabel = 'OK' }) {
    return new Promise((resolve) => {
        const form = el('form', { method: 'dialog', class: 'dialog-form' },
            el('h2', { class: 'dialog-title' }, title),
            message ? el('p', { class: 'dialog-message' }, message) : null,
            el('div', { class: 'dialog-actions' },
                el('button', { type: 'button', class: 'btn btn-primary',
                    onclick: () => { closeAndRemove(dialog); resolve(); } }, buttonLabel),
            ),
        );
        const dialog = el('dialog', { class: 'dialog', oncancel: () => { closeAndRemove(dialog); resolve(); } }, form);
        document.body.append(dialog);
        dialog.showModal();
    });
}

/**
 * Board-Auswahl als Bottom-Sheet (für schmale Screens, wo die Pill-Leiste
 * zu gedrängt ist). Resolved mit der gewählten Board-ID oder null bei Abbruch.
 */
export function boardPickerDialog({ boards, currentId }) {
    return new Promise((resolve) => {
        const item = (b) => el('button', {
            type: 'button',
            class: 'board-picker-item' + (b.id === currentId ? ' current' : ''),
            onclick: () => { closeAndRemove(dialog); resolve(b.id); },
        },
            el('span', { class: 'tab-dot', style: b.color ? 'background:' + b.color : 'background:transparent' }),
            el('span', { class: 'board-picker-name' }, b.name),
            b.id === currentId ? el('span', { class: 'board-picker-check' }, '✓') : null,
        );

        const form = el('form', { method: 'dialog', class: 'dialog-form board-picker-form' },
            el('h2', { class: 'dialog-title' }, 'Board wählen'),
            el('div', { class: 'board-picker-list' }, ...boards.map(item)),
        );

        const dialog = el('dialog', { class: 'dialog board-picker', oncancel: () => { closeAndRemove(dialog); resolve(null); } }, form);
        // Klick auf den Backdrop schließt ohne Auswahl.
        dialog.addEventListener('click', (e) => { if (e.target === dialog) { closeAndRemove(dialog); resolve(null); } });
        document.body.append(dialog);
        dialog.showModal();
    });
}

let bannerTimer = null;

function showBanner(message, variant) {
    let banner = document.querySelector('.toast-banner');
    if (!banner) {
        banner = el('div', { class: 'toast-banner', role: 'status' });
        document.body.append(banner);
    }
    banner.textContent = message;
    banner.className = 'toast-banner ' + variant + ' visible';
    clearTimeout(bannerTimer);
    bannerTimer = setTimeout(() => banner.classList.remove('visible'), 4000);
}

export function showError(message) {
    showBanner(message, 'error');
}

export function showInfo(message) {
    showBanner(message, 'info');
}
