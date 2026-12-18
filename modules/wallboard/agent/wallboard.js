// Fetches the board again every 30 seconds, and says so when it can't
(function () {
    const board = document.getElementById('board');
    const state = document.getElementById('state');
    const clock = document.getElementById('clock');
    const full = document.getElementById('full');
    let last = new Date();

    const time = (date) => date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });

    function tick() {
        clock.textContent = time(new Date());
    }

    function lost(why) {
        state.textContent = why + ' Showing ' + time(last) + '.';
        state.className = 'lost';
    }

    async function refresh() {
        try {
            const answer = await fetch('board.php', { cache: 'no-store' });
            // Signed out: ITFlow sends the sign-in page instead
            if (answer.redirected) {
                lost('Signed out. Reload the page to sign in.');
                return;
            }
            if (!answer.ok) {
                throw new Error(answer.status);
            }
            board.innerHTML = await answer.text();
            last = new Date();
            state.textContent = '';
            state.className = '';
        } catch (error) {
            lost('No connection to ITFlow.');
        }
    }

    full.addEventListener('click', () => document.documentElement.requestFullscreen());
    tick();
    setInterval(tick, 1000);
    setInterval(refresh, 30000);
})();
