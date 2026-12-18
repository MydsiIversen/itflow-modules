// Asks check.php a batch at a time, and lists what it finds. Names are put in as text.
(() => {
    const button = document.getElementById('check');
    const bar = document.getElementById('progress');
    const list = document.getElementById('found');
    const rows = list.querySelector('tbody');
    const said = document.getElementById('said');
    const all = button.dataset.ids ? button.dataset.ids.split(',') : [];

    const cell = (row, ...inside) => { const td = row.insertCell(); td.append(...inside); return td; };
    const badge = (text, tone) => Object.assign(document.createElement('span'), { className: `badge rounded-pill text-bg-${tone} me-1`, textContent: text });
    const link = (text, href) => Object.assign(document.createElement('a'), { textContent: text, href });

    const show = found => {
        rows.replaceChildren();
        found.sort((a, b) => b.times - a.times || a.client.localeCompare(b.client) || a.name.localeCompare(b.name));
        for (const one of found) {
            const row = rows.insertRow();
            cell(row, link(one.name, one.url));
            cell(row, one.client || 'No client');
            const why = cell(row);
            if (one.times) why.append(badge('Leaked', 'danger'));
            if (one.short) why.append(badge('Short', 'warning'));
            if (one.times) why.append(`Seen ${one.times.toLocaleString('en')} ${one.times === 1 ? 'time' : 'times'}`);
        }
        list.hidden = !found.length;
    };

    button.addEventListener('click', async () => {
        button.disabled = true;
        bar.hidden = false;
        bar.max = all.length;
        bar.value = 0;
        said.className = 'text-body-secondary';
        said.textContent = 'Checking...';
        let found = [], checked = 0, unknown = 0;
        try {
            for (let i = 0; i < all.length; i += 200) {
                const body = new URLSearchParams({ csrf_token: button.dataset.token, ids: all.slice(i, i + 200).join(',') });
                const answer = await fetch('check.php', { method: 'POST', body, headers: { Accept: 'application/json' } });
                const data = await answer.json().catch(() => ({ error: 'ITFlow gave no usable answer. Reload the page and try again.' }));
                if (data.error) throw new Error(data.error);
                found = found.concat(data.found);
                checked += data.checked;
                unknown += data.unknown;
                bar.value = Math.min(all.length, i + 200);
                show(found);
            }
            const leaked = found.filter(one => one.times).length;
            said.className = leaked ? 'text-danger-emphasis' : 'text-success-emphasis';
            said.textContent = `${checked} checked. ${leaked ? `${leaked} leaked: change ${leaked === 1 ? 'it' : 'those'} first.` : 'None of them has leaked.'}`
                + (unknown ? ` ${unknown} couldn't be checked, because Have I Been Pwned didn't answer or ITFlow couldn't open them. Try again later.` : '');
        } catch (error) {
            said.className = 'text-danger-emphasis';
            said.textContent = error.message;
        }
        bar.hidden = true;
        button.disabled = false;
        button.textContent = 'Check again';
    });
})();
