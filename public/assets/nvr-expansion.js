// Expand in place: moving or replacing a video can interrupt its media session.
export function createCameraExpansion(doc = document) {
    let active = null;
    let returnFocus = null;
    function close(resumeGrid = true) {
        if (!active) return;
        const onClose = active.onClose;
        active.tile.classList.remove('is-expanded');
        active.tile.removeAttribute('role');
        active.tile.removeAttribute('aria-modal');
        active.button.textContent = 'Perbesar';
        active.button.setAttribute('aria-expanded', 'false');
        doc.body.classList.remove('camera-expanded');
        active = null;
        returnFocus?.focus();
        returnFocus = null;
        if (resumeGrid) onClose?.();
    }
    function toggle(tile, button, onClose) {
        if (active?.tile === tile) { close(); return; }
        close();
        returnFocus = doc.activeElement;
        active = { tile, button, onClose };
        tile.classList.add('is-expanded');
        tile.setAttribute('role', 'dialog');
        tile.setAttribute('aria-modal', 'true');
        button.textContent = 'Kembali ke grid';
        button.setAttribute('aria-expanded', 'true');
        doc.body.classList.add('camera-expanded');
        button.focus();
    }
    doc.addEventListener('keydown', event => {
        if (!active) return;
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        else if (event.key === 'Tab' && !event.altKey && !event.ctrlKey && !event.metaKey) {
            const controls = [...active.tile.querySelectorAll('button:not([disabled]), video[controls], a[href]')].filter(element => !element.closest('[hidden]') && element.getClientRects().length);
            const index = controls.indexOf(doc.activeElement);
            const next = event.shiftKey ? (index <= 0 ? controls.length - 1 : index - 1) : (index + 1) % controls.length;
            event.preventDefault();
            controls[next]?.focus();
        }
    });
    doc.addEventListener('focusin', event => {
        if (active && !active.tile.contains(event.target)) active.button.focus();
    });
    return { toggle, close };
}
