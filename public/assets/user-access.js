const normalize = text => text.toLowerCase().trim().replace(/\s+/g, ' ');
function matches(text, query, channel = null) {
    const normalized = normalize(text);
    return normalize(query).split(' ').every(word =>
        channel && /^d\d+$/.test(word) ? word === channel : normalized.includes(word)
    );
}
const accountSearch = document.getElementById('account-search');
accountSearch?.addEventListener('input', () => {
    const accounts = [...document.querySelectorAll('[data-user]')];
    for (const row of accounts) row.hidden = !matches(row.textContent, accountSearch.value);
    document.getElementById('no-accounts').hidden = accounts.some(row => !row.hidden);
});

function setupPermissions(form) {
    const query = form.querySelector('#permission-query');
    const recorder = form.querySelector('#permission-nvr');
    const selectedOnly = form.querySelector('#filter-selected');
    const role = form.elements.namedItem('role');
    const groups = [...form.querySelectorAll('[data-recorder]')].map(section => ({
        section,
        all: section.querySelector('[data-all]'),
        count: section.querySelector('[data-count]'),
        cameras: [...section.querySelectorAll('.permission-cameras input')].map(input => ({
            input, row: input.closest('label'),
            channel: input.value.split('-').pop(),
            text: section.querySelector('strong').textContent + ' ' + input.closest('label').textContent,
        })),
    }));
    function refresh() {
        const admin = role.value === 'admin';
        form.querySelector('#admin-note').hidden = !admin;
        form.querySelector('#permission-options').hidden = admin;
        const count = form.querySelector('#selected-camera-count');
        count.hidden = admin;
        if (admin || !groups.length) return;
        const only = selectedOnly.getAttribute('aria-pressed') === 'true';
        let total = 0, visible = 0;
        for (const group of groups) {
            const include = !recorder.value || group.section.dataset.recorder === recorder.value;
            let selected = 0, shown = 0, checked = 0;
            for (const { row, input, text, channel } of group.cameras) {
                row.hidden = !include || (only && !input.checked) || !matches(text, query.value, channel);
                if (input.checked) selected++;
                if (row.hidden) continue;
                shown++;
                if (input.checked) checked++;
            }
            group.section.hidden = !shown;
            group.all.checked = shown > 0 && checked === shown;
            group.all.indeterminate = checked > 0 && checked < shown;
            group.count.textContent = selected + ' dari ' + group.cameras.length + ' terpilih';
            total += selected;
            visible += shown;
        }
        count.textContent = total + ' terpilih · ' + visible + ' ditampilkan';
        form.querySelector('#no-permissions').hidden = visible > 0;
    }
    for (const group of groups) {
        group.all.addEventListener('change', () => {
            for (const {input, row} of group.cameras) {
                if (!row.hidden) input.checked = group.all.checked;
            }
        });
    }
    form.addEventListener('invalid', event => {
        const details = event.target.closest('details');
        if (details) details.open = true;
    }, true);
    form.addEventListener('change', refresh);
    query?.addEventListener('input', refresh);
    query?.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
    });
    selectedOnly?.addEventListener('click', () => {
        selectedOnly.setAttribute('aria-pressed', String(selectedOnly.getAttribute('aria-pressed') !== 'true'));
        refresh();
    });
    form.querySelector('#clear-permission-filters')?.addEventListener('click', () => {
        query.value = recorder.value = '';
        selectedOnly.setAttribute('aria-pressed', 'false');
        refresh();
    });
    refresh();
}
const editor = document.getElementById('access-editor');
if (editor) setupPermissions(editor);
