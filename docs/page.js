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
    section.querySelector('h3').after(list);
    if (comments.length > shown) {
        section.querySelector('p:last-child').append(' (' + (comments.length - shown) + ' earlier ones are there)');
    }
});
