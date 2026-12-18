// Wallboard: keeps the board fresh, runs the countdowns, and moves things instead of swapping them
(function () {
    const EVERY = 10;        // seconds between two looks at ITFlow
    const SOON = 30 * 60;    // a deadline closer than this is amber
    const board = document.getElementById('board');
    const state = document.getElementById('state');
    const clock = document.getElementById('clock');
    const news = document.getElementById('news');
    const choice = document.getElementById('motion');
    const meta = () => document.getElementById('meta').dataset;
    const build = meta().build;
    let skew = meta().now * 1000 - Date.now();    // the server's clock, as a TV's own is often wrong
    let last = Date.now();
    let busy = false;

    // ---------- animations: off, calm (things move) or lively (and news comes across the screen) ----------

    function motion() {
        return document.body.dataset.motion;
    }
    if (choice) {
        const saved = localStorage.getItem('wallboard-motion');
        choice.value = ['off', 'calm', 'lively'].includes(saved) ? saved : (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'off' : 'calm');
        document.body.dataset.motion = choice.value;
        choice.addEventListener('change', () => {
            document.body.dataset.motion = choice.value;
            localStorage.setItem('wallboard-motion', choice.value);
        });
    }

    const play = (element, frames, time, more) => element.animate(frames, Object.assign({ duration: time, easing: 'cubic-bezier(.2, .7, .2, 1)' }, more));
    const keyed = () => new Map([...board.querySelectorAll('[data-key]')].map((element) => [element.dataset.key, element]));
    const counts = () => new Map([...board.querySelectorAll('[data-counter]')].map((element) => [element.dataset.counter, Number(element.querySelector('strong').textContent)]));

    function countTo(element, from, to) {
        const start = performance.now();
        const step = (now) => {
            const part = Math.min(1, (now - start) / 700);
            element.textContent = Math.round(from + (to - from) * part);
            if (part < 1) {
                requestAnimationFrame(step);
            }
        };
        requestAnimationFrame(step);
        play(element, [{ transform: 'scale(1)' }, { transform: 'scale(1.14)' }, { transform: 'scale(1)' }], 700);
    }

    async function show(html) {
        const fresh = document.createElement('template');
        fresh.innerHTML = html;
        const moving = motion() !== 'off';
        const before = keyed();
        const numbers = counts();
        const after = new Set([...fresh.content.querySelectorAll('[data-key]')].map((element) => element.dataset.key));

        if (moving) {
            // What leaves goes first: green when it was resolved, plain when it only dropped off the list
            const leaving = [...before].filter(([key]) => key.startsWith('ticket-') && !after.has(key));
            await Promise.all(leaving.map(([key, row]) => {
                row.classList.toggle('resolved', after.has(key.replace('ticket', 'done')));
                return play(row, [{ opacity: 1, transform: 'none' }, { opacity: 1, transform: 'none', offset: .4 }, { opacity: 0, transform: 'translateX(3rem)' }], 900, { fill: 'forwards' }).finished;
            }));
        }
        const tops = new Map([...before].map(([key, element]) => [key, element.getBoundingClientRect().top]));
        board.replaceChildren(fresh.content);
        tick();
        if (!moving) {
            return;
        }
        keyed().forEach((element, key) => {
            if (tops.has(key)) {
                const distance = tops.get(key) - element.getBoundingClientRect().top;
                if (Math.abs(distance) > 1) {
                    play(element, [{ transform: 'translateY(' + distance + 'px)' }, { transform: 'none' }], 800);
                }
            } else {
                play(element, [{ opacity: 0, transform: 'translateX(-2rem)' }, { opacity: 1, transform: 'none' }], 700);
                play(element, [{ backgroundColor: 'rgba(90, 169, 230, .4)' }, { backgroundColor: 'transparent' }], 4000);
            }
        });
        board.querySelectorAll('[data-counter]').forEach((element) => {
            const number = element.querySelector('strong');
            const was = numbers.get(element.dataset.counter);
            const is = Number(number.textContent);
            if (was !== undefined && was !== is) {
                countTo(number, was, is);
            }
        });
        if (motion() === 'lively') {
            [...board.querySelectorAll('.latest [data-key]')].filter((element) => !before.has(element.dataset.key)).reverse().forEach((element) => tell(element));
        }
    }

    // ---------- lively: what is new comes across the top, one at a time ----------

    let telling = Promise.resolve();

    function tell(element) {
        const line = document.createElement('p');
        line.className = element.className;
        line.append(element.querySelector('.what').textContent.trim(), ' ', element.querySelector('.which').textContent.trim());
        announce(line);
    }

    function announce(line) {
        telling = telling.then(async () => {
            news.replaceChildren(line);
            await play(line, [{ transform: 'translateY(-130%)' }, { transform: 'none', offset: .12 }, { transform: 'none', offset: .88 }, { transform: 'translateY(-130%)' }], 3600, { fill: 'both' }).finished;
            news.replaceChildren();
        });
    }

    // ---------- clocks ----------

    function span(seconds) {
        const two = (number) => String(number).padStart(2, '0');
        if (seconds < 3600) {
            return Math.floor(seconds / 60) + ':' + two(seconds % 60);
        }
        if (seconds < 2 * 86400) {
            return Math.floor(seconds / 3600) + ' h ' + two(Math.floor(seconds % 3600 / 60)) + ' min';
        }
        return Math.floor(seconds / 86400) + ' days';
    }

    function tick() {
        const now = Math.floor((Date.now() + skew) / 1000);
        clock.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        board.querySelectorAll('[data-due]').forEach((row) => {
            const left = row.dataset.due - now;
            row.querySelector('.due').textContent = left >= 0 ? 'in ' + span(left) : span(-left) + ' late';
            const look = left < 0 ? 'late' : (left <= SOON ? 'warn' : '');
            // It ran out while we were looking
            if (look === 'late' && row.className === 'warn' && motion() !== 'off') {
                play(row, [{ backgroundColor: 'rgba(255, 122, 107, .55)' }, { backgroundColor: 'transparent' }], 2500);
                if (motion() === 'lively') {
                    const line = document.createElement('p');
                    line.className = 'late';
                    line.textContent = 'Overdue ' + row.querySelector('.subject').textContent.trim();
                    announce(line);
                }
            }
            row.className = look;
        });
        board.querySelectorAll('[data-at]').forEach((element) => {
            const ago = Math.max(0, now - element.dataset.at);
            element.textContent = ago < 60 ? 'just now' : (ago < 3600 ? Math.floor(ago / 60) + ' min ago' : Math.floor(ago / 3600) + ' h ago');
        });
    }

    // ---------- keeping it fresh ----------

    function lost(why) {
        state.textContent = why + ' Showing ' + new Date(last).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) + '.';
        state.className = 'lost';
    }

    async function refresh() {
        if (busy) {
            return;
        }
        busy = true;
        try {
            const answer = await fetch(document.body.dataset.refresh, { cache: 'no-store' });
            if (answer.redirected) {
                lost('Signed out. Reload the page to sign in.');
            } else if (answer.status === 404) {
                // The TV link was switched off: nothing of it stays on the screen
                location.reload();
            } else if (!answer.ok) {
                throw new Error(answer.status);
            } else {
                await show(await answer.text());
                document.body.dataset.motion = meta().motion || document.body.dataset.motion;
                skew = meta().now * 1000 - Date.now();
                last = Date.now();
                state.textContent = '';
                state.className = '';
                if (meta().build !== build) {
                    location.reload();
                }
            }
        } catch (error) {
            lost('No connection to ITFlow.');
        }
        busy = false;
    }

    // Keeps the screen from going to sleep, where the browser can
    const stayAwake = () => document.visibilityState === 'visible' && navigator.wakeLock && navigator.wakeLock.request('screen').catch(() => {});

    document.getElementById('full').addEventListener('click', () => document.documentElement.requestFullscreen());
    document.addEventListener('visibilitychange', stayAwake);
    stayAwake();
    tick();
    setInterval(tick, 1000);
    setInterval(refresh, EVERY * 1000);
})();
