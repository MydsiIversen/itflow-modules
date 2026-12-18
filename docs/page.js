// Search among many: every word has to be somewhere in a module's name, summary or points
const search = document.getElementById('search');
if (search) {
    search.closest('label').hidden = false;
    search.addEventListener('input', () => {
        const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
        let found = 0;
        document.querySelectorAll('.category').forEach((category) => {
            let here = 0;
            category.querySelectorAll('.card').forEach((card) => {
                card.hidden = !words.every((word) => card.dataset.words.includes(word));
                here += card.hidden ? 0 : 1;
            });
            category.hidden = here === 0;
            found += here;
        });
        document.querySelector('.nothing').hidden = found > 0;
    });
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
    const shown = 10;
    let comments;
    try {
        const answer = await fetch('https://api.github.com/repos/MydsiIversen/itflow-modules/issues/' + section.dataset.issue + '/comments?per_page=100',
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
    section.querySelector('h2').after(list);
    if (comments.length > shown) {
        section.querySelector('p:last-child').append(' (' + (comments.length - shown) + ' earlier ones are there)');
    }
});
