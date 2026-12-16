import { initGallery } from './evergrove-gallery';
import { initInquiry } from './evergrove-inquiry';

const $ = (selector) => document.querySelector(selector);

if ($('[data-portfolio]')) initGallery();
if ($('[data-evergrove-calculator]')) import('./evergrove-planner');
initInquiry();

function closeMenus(except = null) {
    document.querySelectorAll('nav details[open]').forEach((item) => {
        if (except !== item) item.open = false;
    });
}
document.addEventListener('click', (event) => {
    closeMenus(event.target.closest('nav details summary')?.parentElement);
    const scroll = event.target.closest('[data-scroll]');
    if (scroll) location.hash = scroll.dataset.scroll;
});
document.addEventListener('focusin', (event) => closeMenus(event.target.closest('nav details')));
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    $('nav details[open] summary')?.focus();
    closeMenus();
});

// Previously shared links to homepage sections still resolve after the split.
function handleFragment() {
    const id = location.hash.slice(1);
    if ($('#home') && id === 'examples') {
        location.replace('#work');
        return;
    }
    if (
        $('#home') &&
        ['everbranch', 'enterprise', 'website', 'media', 'software', 'repair', 'tools'].includes(id)
    ) {
        location.replace('/services/' + id);
        return;
    }
    if (id === 'work' || id === 'demos') document.getElementById(id)?.scrollIntoView();
    if (id.startsWith('cost-') || id === 'barrel') {
        document.querySelectorAll('.films video').forEach((video) => video.pause());
        const heading = document.getElementById(id)?.querySelector('h2, h3');
        if (heading) {
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
        }
    }
}
window.addEventListener('hashchange', handleFragment);
if (performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') {
    handleFragment();
}

function showBarrelPhoto(el) {
    const stage = el.querySelector('.barrel-stage'),
        img = stage.querySelector('img');
    el.classList.remove('ready');
    el.classList.add('unavailable');
    img.src = stage.dataset.raised;
    img.alt = 'Carolina Barrel Company lift bar with the shelf raised above the barrel';
    el.querySelector('[role=status]').textContent =
        'The 3D viewer is unavailable. Here’s the bar with the shelf raised.';
}
const barrel = $('#barrel');
if (barrel) {
    document.addEventListener(
        'play',
        (event) => {
            if (event.target.tagName !== 'VIDEO') return;
            document.querySelectorAll('video').forEach((video) => {
                if (video !== event.target) video.pause();
            });
        },
        true,
    );
    const load = () =>
        import('./evergrove-barrel')
            .then(({ mountBarrel }) => {
                const release = mountBarrel(barrel, showBarrelPhoto);
                window.addEventListener('pagehide', (event) => {
                    if (!event.persisted) release();
                });
            })
            .catch(() => showBarrelPhoto(barrel));
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    observer.disconnect();
                    load();
                }
            },
            { rootMargin: '500px' },
        );
        observer.observe(barrel);
    } else load();
}

let introPlayed = false;
function playIdentity() {
    const hero = $('.hero');
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    if (!hero || introPlayed || motion.matches) return;
    introPlayed = true;
    const clip = document.createElement('video');
    clip.className = 'identity';
    clip.setAttribute('aria-hidden', 'true');
    clip.muted = true;
    clip.defaultMuted = true;
    clip.playsInline = true;
    clip.disablePictureInPicture = true;
    clip.preload = 'auto';
    clip.src = '/brand/evergrove-site/signature.mp4';
    clip.defaultPlaybackRate = 1.65;
    clip.playbackRate = clip.defaultPlaybackRate;
    hero.querySelector('.wrap').append(clip);
    let failSafe,
        finished = false;
    function finish() {
        if (finished) return;
        finished = true;
        clearTimeout(failSafe);
        motion.removeEventListener('change', finish);
        document.removeEventListener('visibilitychange', finish);
        window.removeEventListener('hashchange', finish);
        hero.classList.remove('signing');
        clip.pause();
        setTimeout(() => clip.remove(), motion.matches ? 0 : 550);
    }
    clip.onplaying = () => {
        if (!finished) {
            clearTimeout(failSafe);
            failSafe = setTimeout(finish, 2800);
        }
    };
    clip.onerror = clip.onended = finish;
    clip.ontimeupdate = () => {
        if (clip.currentTime >= 3.32) finish();
    };
    motion.addEventListener('change', finish);
    document.addEventListener('visibilitychange', finish);
    window.addEventListener('hashchange', finish);
    hero.classList.add('signing');
    failSafe = setTimeout(finish, 1500);
    clip.play().catch(finish);
}

if (
    (!location.hash || location.hash === '#home') &&
    performance.getEntriesByType('navigation')[0]?.type !== 'back_forward'
)
    playIdentity();
