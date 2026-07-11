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

        const secondaryActions = isNew ? [] : [
            el('button', { type: 'button', class: 'btn', onclick: () => finish('archive') }, 'Archivieren'),
            el('button', { type: 'button', class: 'btn btn-danger', onclick: () => finish('delete') }, 'Löschen'),
        ];

        const form = el('form', { method: 'dialog', class: 'dialog-form dialog-card',
            onsubmit: (e) => { e.preventDefault(); finish('save'); } },
            el('h2', { class: 'dialog-title' }, isNew ? 'Neue Karte' : 'Karte bearbeiten'),
            el('label', { class: 'dialog-label' }, 'Überschrift'),
            headlineInput,
            el('label', { class: 'dialog-label' }, 'Beschreibung'),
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

let errorTimer = null;

export function showError(message) {
    let banner = document.querySelector('.error-banner');
    if (!banner) {
        banner = el('div', { class: 'error-banner', role: 'alert' });
        document.body.append(banner);
    }
    banner.textContent = message;
    banner.classList.add('visible');
    clearTimeout(errorTimer);
    errorTimer = setTimeout(() => banner.classList.remove('visible'), 4000);
}
