@extends('marketplace.layout')
@push('head')
    <meta name="robots" content="noindex,nofollow">
    @include('marketplace.demo.style')
@endpush
@section('content')
<article class="mm-profile trade-sample" data-trial>
    <header class="try-banner">
        <div><strong>Interactive demo</strong><span>Fictional shops and events. Nothing is charged, sent or saved when you leave.</span></div>
        <button type="button" class="try-link" data-reset>Reset demo</button>
    </header>
    <nav class="try-switch" aria-label="Choose a demo view">
        <button type="button" data-view="visitor" aria-pressed="true">@yield('visitor-label')</button>
        <button type="button" data-view="workspace" aria-pressed="false">@yield('workspace-label')</button>
    </nav>
    <noscript>Enable JavaScript to try the sample controls.</noscript>
    @yield('art')
    <div data-panel="visitor">@yield('visitor')</div>
    <div data-panel="workspace" hidden>@yield('workspace')</div>
    @yield('dialogs')
    <aside class="try-footer">
        @yield('counterpart')
        <a class="try-link" href="#main">Back to top ↑</a>
    </aside>
    <div class="try-toast" role="status" aria-live="polite"></div>
</article>
@endsection
@push('scripts')
<script type="module">
const initial = document.querySelector('[data-trial]').cloneNode(true);
function startDemo(host) {
    const one = selector => host.querySelector(selector);
    const all = selector => [...host.querySelectorAll(selector)];
    const on = (selector, handler) => all(selector).forEach(el => el.addEventListener('click', () => handler(el)));
    const money = dollars => '$' + dollars.toFixed(2);
    let timer;
    function notice(message) {
        clearTimeout(timer);
        one('.try-toast').textContent = message;
        timer = setTimeout(() => { one('.try-toast').textContent = ''; }, 3200);
    }
    function view(name, focus = false) {
        for (const section of all('[data-panel]')) section.hidden = section.dataset.panel !== name;
        for (const tab of all('[data-view]')) {
            const active = name === tab.dataset.view;
            tab.setAttribute('aria-pressed', String(active));
            if (active && focus) tab.focus();
        }
    }
    function openDialog(id) {
        const modal = one(id);
        modal.showModal();
        modal.scrollTop = 0;
    }
    on('[data-view]', tab => view(tab.dataset.view));
    on('[data-go]', button => view(button.dataset.go, true));
    on('[data-dismiss]', button => button.closest('dialog').close());
    on('[data-reset]', () => {
        clearTimeout(timer);
        const fresh = initial.cloneNode(true);
        host.replaceWith(fresh);
        startDemo(fresh);
        fresh.querySelector('[data-view]').focus();
    });
    @yield('tools')
}
startDemo(document.querySelector('[data-trial]'));
</script>
@endpush
