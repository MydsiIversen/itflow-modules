const REPO = 'https://api.github.com/repos/MydsiIversen/itflow-modules';
document.documentElement.classList.add('js');

// What GitHub knows: downloads of each release, likes and comments on each thread. Asked for once in ten minutes
async function github(path) {
    const kept = JSON.parse(sessionStorage.getItem(path) || 'null');
    if (kept && Date.now() - kept.at < 600000) {
        return kept.data;
    }
    const answer = await fetch(REPO + path);
    if (!answer.ok) {
        throw new Error(answer.status);
    }
    const data = await answer.json();
    sessionStorage.setItem(path, JSON.stringify({ at: Date.now(), data }));
    return data;
}

// The releases of a module are called <module>-<version>, like wallboard-1.1.1
const numbers = Promise.all([github('/releases?per_page=100'), github('/issues?state=all&per_page=100')]).then(([releases, issues]) => {
    const downloads = {};
    releases.forEach((release) => {
        const name = release.tag_name.replace(/-[0-9.]+$/, '');
        downloads[name] = (downloads[name] || 0) + release.assets.reduce((sum, asset) => sum + asset.download_count, 0);
    });
    const threads = new Map(issues.map((issue) => [issue.number, { likes: issue.reactions['+1'] + issue.reactions.heart, comments: issue.comments }]));
    return { downloads, threads };
}).catch(() => null);

numbers.then((known) => {
    if (!known) {
        return;
    }
    const thread = document.querySelector('.comments');
    document.querySelectorAll('[data-stat]').forEach((element) => {
        const row = element.closest('.row');
        const issue = Number(row ? row.dataset.issue : (thread ? thread.dataset.issue : 0));
        const count = element.dataset.stat === 'downloads' ? known.downloads[element.dataset.of] : (known.threads.get(issue) || {})[element.dataset.stat];
        if (row) {
            row.dataset[element.dataset.stat] = count || 0;
        }
        // Nothing yet says nothing, rather than a zero
        if (count) {
            element.textContent = count.toLocaleString() + (element.dataset.one ? ' ' + (count === 1 ? element.dataset.one : element.dataset.many) : '');
            element.hidden = false;
        }
    });
});

// ---------- the list: category, search and order ----------
const list = document.getElementById('list');
if (list) {
    const rows = [...list.children];
    const search = document.getElementById('search');
    const order = document.getElementById('sort');
    const links = [...document.querySelectorAll('.categories a')];
    let by = 'updated';
    // From the search box on another page
    search.value = new URLSearchParams(location.search).get('q') || '';

    const show = () => {
        // An address from before modules had pages of their own, like #wallboard
        const old = location.hash === '#know' ? 'help' : (rows.find((row) => '#' + row.id === location.hash) || {}).id;
        if (old) {
            location.replace(old + '/');
            return;
        }
        const category = links.some((link) => link.hash === location.hash) ? location.hash.slice(1) : 'all';
        const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
        links.forEach((link) => link.classList.toggle('on', link.hash === '#' + category));
        order.querySelectorAll('button').forEach((button) => button.classList.toggle('on', button.dataset.by === by));
        rows.forEach((row) => {
            row.hidden = (category !== 'all' && row.dataset.category !== category) || !words.every((word) => row.dataset.words.includes(word));
        });
        const name = (a, b) => a.dataset.name.localeCompare(b.dataset.name);
        const compare = {
            name,
            updated: (a, b) => b.dataset.updated.localeCompare(a.dataset.updated) || name(a, b),
            added: (a, b) => b.dataset.added.localeCompare(a.dataset.added) || name(a, b),
            downloads: (a, b) => (b.dataset.downloads || 0) - (a.dataset.downloads || 0) || name(a, b),
            likes: (a, b) => (b.dataset.likes || 0) - (a.dataset.likes || 0) || name(a, b),
        }[by];
        list.append(...rows.sort(compare));
        document.querySelector('.nothing').hidden = rows.some((row) => !row.hidden);
    };
    search.form.addEventListener('submit', (event) => event.preventDefault());
    order.hidden = false;
    search.addEventListener('input', show);
    addEventListener('hashchange', show);
    order.addEventListener('click', (event) => {
        by = event.target.dataset.by || by;
        show();
    });
    show();
}

// ---------- a module: one tab at a time ----------
const tabs = document.getElementById('tabs');
if (tabs) {
    const open = () => {
        const target = document.getElementById(location.hash.slice(1));
        const tab = (target && target.closest('.tab')) || document.getElementById('overview');
        document.querySelectorAll('.tab').forEach((section) => section.classList.toggle('open', section === tab));
        tabs.querySelectorAll('a').forEach((link) => link.classList.toggle('on', link.hash === '#' + tab.id));
    };
    tabs.addEventListener('click', (event) => {
        const link = event.target.closest('a');
        if (link) {
            // Without the jump down the page a link to it would make
            event.preventDefault();
            history.replaceState(null, '', link.hash);
            open();
        }
    });
    addEventListener('hashchange', open);
    open();
}

// The recordings: pause and play, and still from the start for who asked their system for less movement
document.querySelectorAll('.tv video').forEach((video) => {
    const button = video.parentElement.querySelector('.pause');
    const label = () => { button.textContent = video.paused ? 'Play' : 'Pause'; };
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        video.removeAttribute('autoplay');
        video.pause();
    }
    button.addEventListener('click', () => video.paused ? video.play() : video.pause());
    video.addEventListener('play', label);
    video.addEventListener('pause', label);
    label();
});

// A picture, as large as the screen allows. A click anywhere or Escape closes it
document.querySelectorAll('.shot a').forEach((link) => {
    link.addEventListener('click', (event) => {
        event.preventDefault();
        const large = document.createElement('dialog');
        const image = document.createElement('img');
        large.className = 'large';
        image.src = link.href;
        image.alt = link.closest('figure').querySelector('figcaption').textContent.replace(' Click it to see it larger.', '');
        large.append(image);
        large.addEventListener('click', () => large.close());
        large.addEventListener('close', () => large.remove());
        document.body.append(large);
        large.showModal();
    });
});

document.querySelectorAll('.copy').forEach((button) => {
    button.hidden = !navigator.clipboard;
    button.addEventListener('click', async () => {
        await navigator.clipboard.writeText(button.parentElement.querySelector('code').textContent);
        button.textContent = 'Copied';
        setTimeout(() => { button.textContent = 'Copy'; }, 2000);
    });
});

// Shows each module's comments from its GitHub thread. Without them the link to the thread is still there
document.querySelectorAll('.comments').forEach(async (section) => {
    const shown = 20;
    let comments;
    try {
        const answer = await fetch(REPO + '/issues/' + section.dataset.issue + '/comments?per_page=100',
            { headers: { Accept: 'application/vnd.github.text+json' } });
        comments = answer.ok ? await answer.json() : [];
    } catch (error) {
        comments = [];
    }
    if (!comments.length) {
        return;
    }
    const list = document.createElement('ol');
    comments.slice(-shown).forEach((comment) => {
        const item = document.createElement('li');
        const name = document.createElement('strong');
        const when = document.createElement('a');
        const text = document.createElement('p');
        name.textContent = comment.user ? comment.user.login : 'Someone';
        when.textContent = new Date(comment.created_at).toLocaleDateString([], { year: 'numeric', month: 'short', day: 'numeric' });
        when.href = comment.html_url;
        when.className = 'when';
        text.textContent = comment.body_text;
        item.append(name, ' ', when, text);
        list.append(item);
    });
    section.append(list);
    if (comments.length > shown) {
        list.insertAdjacentText('beforebegin', (comments.length - shown) + ' earlier ones are on GitHub.');
    }
});
