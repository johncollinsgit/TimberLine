export function initGallery() {
    const $ = (selector) => document.querySelector(selector);
    const current = $('#demos') ? 'everbranch' : 'home';
    // Only the curated server-side catalog is rendered by this module.
    const portfolio = JSON.parse($('[data-portfolio]').dataset.portfolio);
    function focusReturnTarget(link) {
        if (!link) return;
        link.focus({ preventScroll: true });
        const rect = link.getBoundingClientRect();
        if (rect.top < 0 || rect.bottom > innerHeight) link.scrollIntoView({ block: 'nearest' });
    }
    function responsive(full, short) {
        if (!short || full === short) return full;
        return '<span class="wide-copy">' + full + '</span><span class="phone-copy">' + short + '</span>';
    }

    function link(label, url, style = 'plain', accessible = '') {
        let ext = url.startsWith('http');
        return (
            '<a class="' +
            style +
            '" href="' +
            url +
            '" ' +
            (accessible ? 'aria-label="' + accessible + '" ' : '') +
            (ext ? 'target="_blank" rel="noopener"' : '') +
            '>' +
            label +
            '</a>'
        );
    }

    const demoBrief = {
        'Carolina Barrel Company': 'Rotate the barrel and try the lift.',
        'Modern Forestry': 'Make a sample candle sale.',
        'Dance & Sign with Tina': 'Register a family for camp.',
        'Everbranch Service': 'Quote and schedule a job.',
        'Campus facilities': 'Assign a repair to a crew.',
        'Everbranch Properties': 'Get a rental ready for guests.',
        'Coffee shop': 'Manage a pickup order.',
        'Everbranch Teams': 'Plan a market day.',
    };

    function photoLink(image, url, label) {
        return link(image, url, 'photo-link', label);
    }
    function workTitle(p, name) {
        if (!p.compact || name !== p.name || current === 'everbranch') return name;
        let compact = p.compact;
        if (p.name === 'Carolina Barrel Company')
            compact = 'Carolina Barrel<span class="company-suffix"> Co.</span>';
        return '<span class="work-full">' + name + '</span><span class="work-short">' + compact + '</span>';
    }
    function mobileProjects(view) {
        const items = portfolio.filter((item) => !(current === 'everbranch' && item.externalDemo));
        const sites = items.filter((p) => p.site).map((p) => ({ p, demo: false }));
        const demos = items.filter((p) => p.demo).map((p) => ({ p, demo: true }));
        const extra = demos.filter((d) => d.p.site);
        const cards =
            view === 'site'
                ? sites
                : view === 'demo'
                  ? demos
                  : [...sites, ...demos.filter((d) => !d.p.site), ...extra];
        const html = cards
            .map(({ p, demo }) => {
                const name = demo && p.demoName ? p.demoName : p.name;
                const pic = demo
                    ? p.demoPhoto || p.photo
                    : p === portfolio[0]
                      ? '/brand/evergrove-site/branch.webp'
                      : p.sitePhoto || p.photo;
                const contents =
                    '<img class="scenery" loading="lazy" src="' +
                    pic +
                    '" alt="">' +
                    (demo ? '<span class="demo-tag">Demo</span>' : '') +
                    '<div class="story"><h3>' +
                    workTitle(p, name) +
                    '</h3></div>';
                const extraClass = view === 'all' && demo && p.site ? ' more-demo' : '';
                const label = demo ? name + ' demo' + (p.demoName ? ' · ' + p.name : '') : name + ' website';
                const accessible =
                    p.compact && name === p.name && current !== 'everbranch' && !p.name.includes(p.compact)
                        ? p.compact + ' · ' + label
                        : label;
                return link(
                    contents,
                    demo ? p.demo : p.site,
                    'project mobile-project ' + (p.community || '') + extraClass,
                    accessible,
                );
            })
            .join('');
        return (
            html +
            (view === 'all' && extra.length
                ? '<button type="button" class="more-projects">Show ' + extra.length + ' more demos</button>'
                : '')
        );
    }
    function projectCards(view, compact = false) {
        if (compact) return mobileProjects(view);
        return portfolio
            .filter(
                (item) => (view === 'all' || item[view]) && !(current === 'everbranch' && item.externalDemo),
            )
            .map((item) => {
                const featured = item === portfolio[0] && view !== 'site';
                const site = item.site && view !== 'demo',
                    demo = item.demo && view !== 'site';
                const image = featured
                    ? '<img class="brand-eb" src="' + item.photo + '" alt="Everbranch">'
                    : '<img class="scenery" loading="lazy" src="' +
                      (item === portfolio[0]
                          ? '/brand/evergrove-site/branch.webp'
                          : (view === 'demo' && item.demoPhoto) || item.photo) +
                      '" alt="">';
                const photo = photoLink(
                    image,
                    site ? item.site : item.demo,
                    (site ? 'Visit ' : 'Try demo for ') + item.name,
                );
                const heading = featured
                    ? photo
                    : '<h3>' +
                      (view === 'demo' && item.externalDemo ? 'Convertible Lift Barrel Bar' : item.name) +
                      '</h3>';
                const picture = featured ? '' : photo;
                const links =
                    (item.site && view !== 'demo'
                        ? link(
                              responsive(item.visit, 'Visit site'),
                              item.site,
                              'plain',
                              'Visit site for ' + item.name + ' · ' + item.visit,
                          )
                        : '') +
                    (item.demo && view !== 'site' ? link(item.tryIt, item.demo) : '') +
                    (featured ? '<button class="plain" data-view="demo">Browse demos</button>' : '');
                return (
                    '<article class="project' +
                    (featured ? ' featured' : item.community ? ' community ' + item.community : '') +
                    '">' +
                    picture +
                    '<div class="story"><div class="label">' +
                    item.type +
                    (!item.site ? ' · Demo' : '') +
                    '</div>' +
                    heading +
                    '<p>' +
                    responsive(
                        view === 'demo' && item.externalDemo
                            ? 'Drag to rotate, scroll to zoom and try the moving shelf and front door.'
                            : (view === 'site' && item.live) || item.text,
                        view === 'site'
                            ? ' '
                            : demoBrief[item.name] || 'Manage customers and jobs in one place.',
                    ) +
                    '</p><div class="actions">' +
                    links +
                    '</div></div></article>'
                );
            })
            .join('');
    }

    const phoneGallery = matchMedia('(max-width:700px)');
    function gallery(view = phoneGallery.matches ? 'all' : 'site') {
        const phone = phoneGallery.matches;
        const totals = (id) => portfolio.filter((p) => p[id]).length;
        const names = {
            site: 'Live sites (' + totals('site') + ')',
            demo: 'Demos (' + totals('demo') + ')',
            all: 'All work',
        };
        const filters = (phone ? ['all', 'site', 'demo'] : ['site', 'demo', 'all'])
            .map(
                (key) =>
                    '<button data-view="' +
                    key +
                    '" aria-pressed="' +
                    (view === key) +
                    '">' +
                    names[key] +
                    '</button>',
            )
            .join('');
        return (
            '<section id="work" class="work"><div class="work-banner"><div class="wrap gallery-heading"><h2>Our work in action</h2><div role="group" aria-label="Filter our work" class="filters">' +
            filters +
            '</div></div></div><div class="showcase wrap" data-filter="' +
            view +
            '" aria-live="polite">' +
            projectCards(view, phone) +
            '</div></section>'
        );
    }
    function expandGallery() {
        const work = $('#work');
        work.dataset.selection = 'all';
        work.dataset.expanded = 'true';
        work.querySelector('.more-projects')?.remove();
    }
    function rebuildGallery(view, expanded, href) {
        $('#work').outerHTML = gallery(view);
        const work = $('#work');
        if (view) work.dataset.selection = view;
        // The desktop view combines each site and demo. A returning phone user
        // may need the extra cards revealed to see the link they followed.
        const target = href && [...work.querySelectorAll('a')].find((a) => a.getAttribute('href') === href);
        if (view === 'all' && (expanded || target?.classList.contains('more-demo'))) expandGallery();
        return target;
    }
    document.addEventListener('click', (e) => {
        const button = e.target.closest('.more-projects');
        if (!button) return;
        const grid = button.closest('.showcase');
        expandGallery();
        grid.querySelector('.more-demo').focus({ preventScroll: true });
    });
    phoneGallery.addEventListener('change', () => {
        if ($('#demos')) $('#demos').outerHTML = demoList();
        const work = $('#work');
        if (!work) return;
        const active = work.contains(document.activeElement) ? document.activeElement : null;
        const href = active?.getAttribute('href');
        const view =
            work.dataset.selection || (href ? work.querySelector('.showcase').dataset.filter : undefined);
        const target = rebuildGallery(view, work.dataset.expanded === 'true', href);
        if (target) focusReturnTarget(target);
        else if (active?.dataset.view)
            focusReturnTarget($('#work .filters [data-view="' + active.dataset.view + '"]'));
    });
    function demoList() {
        return (
            '<section id="demos" class="demos"><h2>Choose a demo</h2><div class="showcase">' +
            projectCards('demo', phoneGallery.matches) +
            '</div></section>'
        );
    }
    document.addEventListener('click', (e) => {
        const el = e.target.closest('[data-view]');
        if (!el) return;
        const view = el.dataset.view;
        const fromFeature = !!el.closest('.featured');
        document
            .querySelectorAll('.filters button')
            .forEach((btn) => btn.setAttribute('aria-pressed', btn.dataset.view === view));
        delete $('#work').dataset.expanded;
        $('#work').dataset.selection = view;
        $('.showcase').dataset.filter = view;
        $('.showcase').innerHTML = projectCards(view, phoneGallery.matches);
        if (fromFeature) {
            $('.filters [aria-pressed="true"]').focus({ preventScroll: true });
            $('#work').scrollIntoView();
        }
    });

    if (current === 'everbranch') {
        $('#demos').outerHTML = demoList();
    } else {
        const saved = history.state?.portfolio;
        const view = ['site', 'demo', 'all'].includes(saved?.view) ? saved.view : undefined;
        rebuildGallery(view, saved?.expanded);
        document.addEventListener('click', (event) => {
            if (!event.target.closest('#work, .more-projects, [data-view]')) return;
            const work = $('#work');
            history.replaceState(
                {
                    ...history.state,
                    portfolio: {
                        view: work.dataset.selection,
                        expanded: work.dataset.expanded === 'true',
                    },
                },
                '',
            );
        });
    }
}
