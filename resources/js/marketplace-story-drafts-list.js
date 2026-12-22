const section = document.querySelector('[data-story-drafts]');
if (section) {
    const prefix = 'mm:story:' + section.dataset.storyDrafts + '-';
    const workspaces = new Map(Array.from(section.querySelectorAll('template[data-workspace]'),
        template => [template.dataset.workspace, template]));
    const list = section.querySelector('ul');
    const formats = new Map([['journal', 'Studio journal'], ['introduction', 'Maker introduction'], ['recap', 'Market recap']]);
    const date = new Intl.DateTimeFormat(undefined, {month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'});

    function renderDrafts() {
        let drafts = [];
        try {
            drafts = Object.keys(sessionStorage).filter(key => key.startsWith(prefix)).flatMap(key => {
                const scope = /^(shop-[1-9]\d{0,18}|event-[1-9]\d{0,18})(?:-introduce-([1-9]\d{0,18}))?$/.exec(key.slice(prefix.length));
                const template = scope && workspaces.get(scope[1]);
                if (!template || (scope[2] && !scope[1].startsWith('event-'))) return [];
                let draft;
                try { draft = JSON.parse(sessionStorage.getItem(key)); } catch { return []; }
                if (!draft?.key || draft.key === section.dataset.posted || !Number.isFinite(draft.time)
                    || draft.time < Date.now() - 86400000 || draft.time > Date.now()) return [];
                const content = Object.entries(draft.values ?? {}).some(([name, value]) =>
                    name !== 'story_format' && typeof value === 'string' && value.trim());
                const featuredMakers = Array.isArray(draft.values?.vendors) && draft.values.vendors.length > 0;
                if (!draft.hadPhoto && !content && !featuredMakers) return [];
                const format = formats.get(draft.values?.story_format) ?? (scope[1].startsWith('shop-') ? 'Quick post' : 'Market update');
                return [{scope, template, draft, format}];
            }).sort((a, b) => b.draft.time - a.draft.time);
        } catch { /* Storage can be unavailable. */ }

        list.replaceChildren(...drafts.map(({scope, template, draft, format}) => {
            const item = template.content.cloneNode(true);
            const label = item.querySelector('[data-draft-kind]');
            const link = item.querySelector('a');
            const sameKind = drafts.some(other => other.draft !== draft && other.scope[1] === scope[1] && other.format === format);
            label.textContent = sameKind ? format + ' · ' + date.format(draft.time) : format;
            link.setAttribute('aria-label', link.getAttribute('aria-label') + ', ' + label.textContent);
            if (scope[2]) {
                const url = new URL(link.getAttribute('href'), window.location.origin);
                url.searchParams.set('introduce', scope[2]);
                link.href = url.href;
            }
            return item;
        }));
        section.hidden = drafts.length === 0;
    }

    renderDrafts();
    window.addEventListener('pageshow', renderDrafts);
}
