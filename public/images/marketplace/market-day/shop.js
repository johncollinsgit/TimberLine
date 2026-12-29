(() => {
    const root = document.querySelector('.market-day');
    if (!root) return;
    const q = s => root.querySelector(s);
    if (matchMedia('(max-width: 530px)').matches) q('#goods-query').placeholder = 'Search';
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    const welcome = q('#day-welcome');
    const song = q('[data-day-song]');
    const sound = q('[data-day-sound]');
    const mute = q('[data-day-mute]');
    const storage = {
        get(key) { try { return localStorage.getItem('mm-day-' + key); } catch { return null; } },
        set(key, value) { try { localStorage.setItem('mm-day-' + key, value); } catch {} }
    };
    let townsTimer;
    function open(dialog) {
        if (!dialog?.showModal || document.querySelector('dialog[open]')) return;
        dialog.showModal();
        if (dialog === welcome) {
            const mark = q('.day-mark');
            if (!motion.matches) mark.src = mark.dataset.motion;
            const town = q('[data-day-towns]');
            if (!town || motion.matches) return;
            const names = JSON.parse(town.dataset.dayTowns);
            let i = 0;
            if (names.length > 1) townsTimer = setInterval(() => {
                if (document.hidden || motion.matches) return;
                town.textContent = names[++i % names.length];
                town.animate?.([{opacity:0,transform:'translateY(4px)'},{opacity:1,transform:'none'}],{duration:420});
            }, 2500);
        } else {
            const video = dialog.querySelector('video');
            if (video) {
                song.pause();
                video.src = video.dataset.src;
                video.play().catch(() => {});
            }
        }
    }
    sound.setAttribute('aria-pressed',String(storage.get('quiet') !== 'yes'));
    sound.onclick = () => {
        const quiet = sound.getAttribute('aria-pressed') === 'true';
        sound.setAttribute('aria-pressed',String(!quiet));
        storage.set('quiet',quiet ? 'yes' : 'no');
    };
    song.onplaying = () => mute.hidden = false;
    song.onpause = song.onended = () => mute.hidden = true;
    mute.onclick = () => {
        song.pause();
        sound.setAttribute('aria-pressed', 'false');
        storage.set('quiet', 'yes');
    };
    q('[data-day-enter]').onclick = () => {
        if (sound.getAttribute('aria-pressed') === 'true') {
            song.currentTime = 0;
            song.play().catch(() => {});
        }
        welcome.close();
    };
    root.querySelectorAll('dialog').forEach(dialog => {
        dialog.addEventListener('close', () => {
            if (dialog === welcome) {
                storage.set('visited','1');
                clearInterval(townsTimer);
                const pin = q('.landPin');
                pin.classList.remove('dropped');
                requestAnimationFrame(() => { void pin.offsetWidth; pin.classList.add('dropped'); });
            }
            const video = dialog.querySelector('video');
            if (video) {video.pause(); video.removeAttribute('src'); video.load();}
        });
        dialog.onclick = e => {
            if (e.target !== dialog) return;
            const r = dialog.getBoundingClientRect();
            if (e.clientX<r.left || e.clientX>r.right || e.clientY<r.top || e.clientY>r.bottom) dialog.close();
        };
    });
    root.addEventListener('click', e => {
        const trigger = e.target.closest('[data-day-open]');
        if (trigger && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
            const dialog = document.getElementById(trigger.dataset.dayOpen);
            if (!dialog?.showModal) return;
            e.preventDefault();
            song.pause();
            open(dialog);
        }
        if (e.target.closest('[data-day-close]')) e.target.closest('dialog').close();
        const tab = e.target.closest('.day-tabs button');
        if (tab) for (const button of root.querySelectorAll('.day-tabs button')) {
            button.setAttribute('aria-pressed', String(button === tab));
            document.getElementById(button.getAttribute('aria-controls')).hidden = button !== tab;
        }
    });
    const filter = q('[data-day-filter]');
    if (filter) {
        filter.oninput = () => {
            const term = filter.value.trim().toLowerCase();
            for (const label of filter.form.querySelectorAll('.day-choice')) {
                label.hidden = !label.textContent.toLowerCase().includes(term);
                if (label.hidden) label.querySelector('input').checked = false;
            }
            const first = q('.day-choice:not([hidden]) input');
            if (first && !q('.day-choice input:checked')) first.checked = true;
            q('[data-no-dates]').hidden = !!first;
            q('[data-use-market]').disabled = !first;
        };
    }
    root.querySelectorAll('[data-day-follow]').forEach(form => form.onsubmit = async e => {
        e.preventDefault();
        const button = form.querySelector('button');
        const fields = new FormData(form);
        fields.set('following',button.value);
        button.disabled = true;
        const msg = q('[data-follow-message]');
        try {
            const response = await fetch(form.action, {method:'POST', body:fields, headers:{Accept:'application/json'}});
            const data = await response.json();
            if (!response.ok || typeof data.selected !== 'boolean') throw new Error();
            button.value = data.selected ? '0' : '1';
            button.textContent = data.selected ? 'Following' : 'Follow';
            const count = root.querySelectorAll('[data-day-follow] button[value="0"]').length;
            q('.day-strip strong').textContent = count ? count + (count === 1 ? ' maker' : ' makers') + ' you follow' : 'Meet the makers';
            msg.textContent = '';
        } catch {
            msg.textContent = 'Couldn’t update this follow. Refresh and try again.';
        } finally {button.disabled = false;}
    });
    const trees = q('[data-day-trees]');
    if (trees) {
        let visible = false, paused = motion.matches || navigator.connection?.saveData, timer, resting = false;
        const button = q('[data-tree-toggle]');
        function sync() {
            clearTimeout(timer);
            button.textContent = paused ? '▶' : 'Ⅱ';
            button.setAttribute('aria-label',paused ? 'Play tree animation' : 'Pause tree animation');
            if (paused || !visible || document.hidden || q('dialog[open]')) {trees.pause(); return;}
            if (resting) {
                timer = setTimeout(() => { resting = false; trees.currentTime = 2.2; sync(); },9000 + Math.random()*6300);
                return;
            }
            if (!trees.src) trees.src = trees.dataset.src;
            trees.play().catch(() => {if (trees.error) button.hidden = true;});
        }
        function rest() {trees.pause();resting = true;sync();}
        trees.ontimeupdate = () => {
            if (!resting && trees.currentTime >= 2.08 && !trees.dataset.open) {
                trees.dataset.open = 'true'; rest();
            }
        };
        trees.onended = rest;
        trees.onerror = () => button.hidden = true;
        button.hidden = false;
        button.onclick = () => {paused = !paused; if (!paused && resting) {resting = false; trees.currentTime=2.2;} sync();};
        new IntersectionObserver(([entry]) => {visible = entry.intersectionRatio >= .45; sync();}, {threshold:[0,.45]}).observe(trees);
        const observer = new MutationObserver(sync);
        root.querySelectorAll('dialog').forEach(dialog => observer.observe(dialog,{attributes:true,attributeFilter:['open']}));
        motion.addEventListener('change',()=>{paused=motion.matches; sync();});
        document.addEventListener('visibilitychange',sync);
    }
    if (welcome.hasAttribute('data-day-autostart') && !storage.get('visited')
        && !location.search && !location.hash && !document.querySelector('[role="alert"]')) open(welcome);
})();
