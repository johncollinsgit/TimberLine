<style>
    .eb-invite-dialog { position:fixed; inset:0; margin:auto; box-sizing:border-box; width:min(38rem,calc(100% - 32px)); max-width:none; max-height:calc(100dvh - 32px); padding:0; border:1px solid #b6bd9e; border-radius:15px; background:#fffbed; color:#243d32; box-shadow:0 24px 100px rgb(22 38 26 / .28); overflow:auto; }
    .eb-invite-dialog::backdrop { background:rgb(246 247 243 / .78); }
    .eb-invite-dialog[open]:not(:modal) {
        z-index:100;
        box-shadow:0 24px 100px rgb(22 38 26 / .28), 0 0 0 100vmax rgb(246 247 243 / .78);
    }
    .eb-invite-art { display:block; width:100%; height:auto; max-height:220px; aspect-ratio:3/1; object-fit:cover; }
    .eb-invite-content { padding:clamp(20px,4vw,34px); }
    .eb-invite-tenant { margin:0 0 7px; font-size:14px; font-weight:650; color:#566b53; overflow-wrap:anywhere; }
    .eb-invite-content h2 { margin:0; color:#243d32; font:500 clamp(30px,5vw,43px)/1.08 "Iowan Old Style",Georgia,serif; letter-spacing:-.045em; }
    .eb-invite-content p.eb-invite-copy { margin:12px 0 21px; color:#4e5a4c; font-size:16px; line-height:1.5; }
    .eb-invite-actions { display:flex; gap:9px; flex-wrap:wrap; }
    .eb-invite-actions button { appearance:none; min-height:44px; padding:9px 17px; color:#fffdf3; background:#294b36; border:1px solid #294b36; border-radius:7px; line-height:1.3; font-family:inherit; font-size:15px; font-weight:650; cursor:pointer; }
    .eb-invite-actions button[value=skip] { color:#294b36; background:#fffbed; border-color:#a5b397; }
    .eb-invite-actions button:focus-visible { outline:3px solid #9c681f; outline-offset:3px; }
    @media(max-width:390px) { .eb-invite-dialog { width:calc(100% - 22px); } .eb-invite-actions { display:grid; } }
    @media(max-height:460px) { .eb-invite-art { max-height:95px; } .eb-invite-content { padding:17px; } }
</style>
<dialog open id="workspace-setup-invitation" class="eb-invite-dialog" data-workspace-invitation aria-labelledby="workspace-invitation-title" aria-describedby="workspace-invitation-copy">
    <img class="eb-invite-art" src="{{ asset('images/onboarding/workspace-watercolor.webp') }}" width="1500" height="500" alt="">
    <div class="eb-invite-content">
        <p class="eb-invite-tenant">{{ $tenant->name }}</p>
        <h2 id="workspace-invitation-title">Set up your workspace</h2>
        <p class="eb-invite-copy" id="workspace-invitation-copy">
            @if(app(\App\Services\Tenancy\WorkspaceSettingsService::class)->canManage($tenant, auth()->user()))
                Tell us about your business and choose a first task. You can skip these questions and explore now. Return anytime from Settings → Setup guide.
            @else
                Choose your table spacing and set a reminder for this workspace. You can change both in Settings anytime.
            @endif
        </p>
        <form class="eb-invite-actions" method="post" action="{{ route('workspace-settings.invitation', ['tenant' => $tenant->slug]) }}">
            @csrf
            <button type="submit" name="choice" value="start" autofocus>Set up workspace</button>
            <button type="submit" name="choice" value="skip">Skip for now</button>
        </form>
    </div>
</dialog>
<script>
    (() => {
        const invite = document.getElementById('workspace-setup-invitation');
        if (!invite || invite.dataset.mounted || !invite.showModal) return;
        invite.dataset.mounted = 'true';
        invite.removeAttribute('open');
        invite.addEventListener('cancel', event => {
            event.preventDefault();
            invite.querySelector('form').requestSubmit(invite.querySelector('[value=skip]'));
        });
        invite.showModal();
    })();
</script>
