@push('head')
<style>
.watch-channel .watch-library{margin:1rem 0 1.45rem;padding:.65rem 0;border-block:1px solid var(--line)}
.watch-library .watch-tools,.watch-actions,.watch-next,.watch-library .watch-controls{display:flex;align-items:center;gap:.55rem 1rem;flex-wrap:wrap}
.watch-library .watch-tools{justify-content:space-between}
.watch-library button,.watch-actions button{font:inherit;line-height:1.2;color:var(--ink,#183d33);cursor:pointer;border:1px solid var(--line);border-radius:1.35rem;background:transparent;min-height:40px;padding:.55rem .9rem;display:inline-flex;align-items:center;gap:.45rem}
.watch-library button:disabled{cursor:default;opacity:.45}
.watch-actions{margin:.7rem 0;font-size:.93rem}
.watch-actions [data-watch-save]{font-weight:650}
.watch-actions svg{fill:none}
.watch-actions button[aria-pressed=true] svg{fill:currentColor}
.watch-actions button[aria-pressed=true],.watch-library button[aria-expanded=true]{color:#fffdfa;background:#244d3b;border-color:#244d3b}
.watch-library label{display:inline-flex;flex-direction:row;align-items:center;justify-content:flex-start;gap:.5rem;min-height:44px;margin:0;font-size:.95rem;cursor:pointer}
.watch-library input[type=checkbox]{flex:none;min-height:0;width:1.1rem;height:1.1rem;margin:0;accent-color:#244d3b}
.watch-library small,.watch-library p{font-size:.9rem}
.watch-library [role=status]:empty{display:none}
.watch-library .watch-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(26rem,100%),1fr));gap:.65rem 1rem;list-style:none;margin:.85rem 0;padding:0}
.watch-library .watch-list li{border-top:1px solid var(--line);display:flex;align-items:center;flex-wrap:wrap;gap:.5rem;padding:.65rem 0}
.watch-library .watch-list a{flex:1 1 14rem;display:grid;grid-template-columns:5.8rem minmax(0,1fr);align-items:center;gap:.75rem;text-decoration:none;color:inherit;min-width:0;overflow-wrap:anywhere}
.watch-library .watch-list img{width:100%;aspect-ratio:16/9;object-fit:cover;border-radius:.5rem}
.watch-library .watch-list small,.watch-library progress{display:block;margin-top:.25rem}
.watch-library progress{accent-color:#ad552e;width:100%;height:.4rem}
.watch-library .watch-controls{gap:.4rem}
.watch-library .watch-controls button{padding:.45rem .65rem;font-size:.9rem;min-width:40px;justify-content:center}
.watch-library [data-watch-manage-blocks]{min-height:44px}
.watch-library details > summary,.watch-library .watch-clear{min-height:44px}
.watch-actions .watch-reset{padding:.2rem;border:none;text-decoration:underline;text-underline-offset:.2rem}
.watch-next{padding:1rem 0;margin-top:1.3rem;border-block:1px solid var(--line)}
.watch-next span{font-size:.9rem}
.watch-suggestions{margin:2rem 0}
.watch-suggestions .watch-grid{grid-template-columns:repeat(auto-fit,minmax(min(16rem,100%),1fr))}
.watch-suggestions .watch-tile{max-width:29rem}
@media(prefers-reduced-motion:no-preference){
.watch-actions button,.watch-library button{transition:background-color .15s ease,color .15s ease}
.watch-actions button:active,.watch-library button:active{transform:translateY(1px)}
}
</style>
@endpush
<section hidden class="watch-library" aria-label="Your video library" data-watch-tools data-scope="{{ $scope }}" data-catalog="{{ route('marketplace.public.watch.library') }}">
    <div class="watch-tools">
        <div class="watch-controls">
            <button type="button" aria-controls="watch-queue" aria-expanded="false" data-panel="queue">Watch later <strong data-count="queue">0</strong></button>
            <button type="button" aria-controls="watch-resume" aria-expanded="false" data-panel="resume" hidden>Continue watching <strong data-count="resume"></strong></button>
        </div>
        <label><input type="checkbox" data-watch-consent autocomplete="off"> Remember my place on this browser</label>
    </div>
    <p role="status" data-watch-status></p>
    <section id="watch-queue" hidden>
        <h2 class="sr-only">Watch later</h2>
        <p data-queue-empty>Save videos to watch later.</p>
        <ol class="watch-list" data-list="queue"></ol>
    </section>
    <section id="watch-resume" hidden>
        <h2 class="sr-only">Continue watching</h2>
        <ol class="watch-list" data-list="resume"></ol>
    </section>
    <details>
        <summary>Storage and privacy</summary>
        <p>Saved videos and playback positions stay in this browser. Playback positions expire after 30 days.
            @if($scope === 'guest')
                Other guests using this browser can see this list.
            @endif
        </p>
        <div class="watch-controls">
            @if($scope !== 'guest')
                <a class="button secondary compact" data-watch-manage-blocks href="{{ route('marketplace.public.social.hub') }}#connections">Manage blocks</a>
            @endif
            <button type="button" class="watch-clear" data-watch-clear>Clear saved videos and positions</button>
        </div>
    </details>
</section>
