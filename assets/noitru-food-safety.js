(() => {
    const body = document.getElementById('ntSafetyRows');
    const template = document.getElementById('ntSafetyRowTemplate');
    const add = document.getElementById('ntSafetyAdd');
    if (!body || !template || !add) return;
    let index = body.rows.length;
    const refreshNumbers = () => {
        Array.from(body.rows).forEach((row, i) => { row.querySelector('[data-safety-number]').textContent = i + 1; });
        add.disabled = body.rows.length >= 60;
    };
    add.addEventListener('click', () => {
        if (body.rows.length >= 60) return;
        const fragment = template.content.cloneNode(true);
        fragment.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
        index++;
        const input = fragment.querySelector('input:not([type="hidden"]),select');
        body.append(fragment);
        refreshNumbers();
        input?.focus();
    });
    body.addEventListener('click', event => {
        const remove = event.target.closest('[data-safety-remove]');
        if (!remove) return;
        remove.closest('[data-safety-row]').remove();
        refreshNumbers();
    });
    refreshNumbers();
})();
