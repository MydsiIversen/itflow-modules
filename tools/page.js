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
        when.className = 'meta';
        text.textContent = comment.body_text;
        item.append(name, ' ', when, text);
        list.append(item);
    });
    section.querySelector('h4').after(list);
    if (comments.length > shown) {
        section.querySelector('p:last-child').append(' (' + (comments.length - shown) + ' earlier ones are there)');
    }
});
