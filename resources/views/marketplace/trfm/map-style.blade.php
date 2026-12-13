<style>
    .trfm-map {
        --tm-ink: #193d30;
        --tm-border: #d7dfd3;
        --tm-tint: #eef4e8;
        --tm-accent: #ffc856;
        color: var(--tm-ink);
        font: 500 16px/1.38 var(--sans, sans-serif);
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .trfm-map *, .trfm-map { box-sizing: border-box }
    .trfm-map [hidden] { display: none !important }
    .trfm-map h2, .trfm-map h3 { font: 700 25px/1.1 var(--sans, sans-serif); margin: 0; color: inherit }
    .trfm-map h2 { font: 400 clamp(30px, 4vw, 46px)/1.05 Georgia, serif; letter-spacing: -.035em }
    .trfm-map :is(button, input, select) {
        appearance: auto; margin: 0; padding: 8px 12px; font: 500 16px/1.2 var(--sans, sans-serif);
        border: 1px solid var(--tm-border); color: inherit; background: white; border-radius: 10px;
        width: 100%; min-width: 0; min-height: 44px; max-width: 100%;
    }
    .trfm-map button {
        display: inline-flex; justify-content: center; align-items: center; gap: 6px; width: auto;
        cursor: pointer; font-weight: 650; font-size: 15px; white-space: nowrap; touch-action: manipulation;
    }
    .trfm-map button:disabled { opacity: .42; cursor: default }
    .trfm-map button:not(:disabled):hover { background-color: var(--tm-tint); border-color: #88a692 }
    .trfm-map button:is(.tm-primary, .tm-add, [aria-pressed=true]) { background-color: var(--tm-ink); color: white; border-color: var(--tm-ink) }
    .trfm-map button:is(.tm-primary, .tm-add, [aria-pressed=true]):hover { background-color: #305c43 }
    .trfm-map .tm-danger { color: #973c2d }
    .trfm-map button svg { width: 19px; height: 19px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linejoin: round; stroke-linecap: round }
    .trfm-map :focus-visible { outline: 3px solid #28759e; outline-offset: 1px; z-index: 3 }
    .tm-heading, .tm-toolbar, .tm-footer, .tm-actions, .tm-key, .tm-landmarks {
        display: flex; gap: 10px; flex-wrap: wrap; align-items: center; justify-content: space-between;
    }
    .tm-actions { gap: 7px; justify-content: flex-end }
    .tm-muted, .tm-footer { color: #536854; font-size: 15px; font-weight: 500 }
    .tm-desk { display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 33%); gap: 16px; align-items: start; margin-block: 16px 8px }
    .tm-work, .tm-selection, .tm-directory { min-width: 0; border: 1px solid var(--tm-border); background: white; border-radius: 18px; padding: 12px }
    .tm-toolbar { margin-bottom: 10px; gap: 6px }
    .tm-group { display: flex }
    .tm-group button { border-radius: 0; min-width: 40px; padding: 6px }
    .tm-group button:first-child { border-radius: 10px 0 0 10px }
    .tm-group button:last-child { border-radius: 0 10px 10px 0 }
    .tm-group button + button { margin-left: -1px }
    .tm-viewport {
        width: 100%; aspect-ratio: 850 / 903; position: relative; overflow: auto; border-radius: 12px;
        isolation: isolate; scrollbar-width: thin; background: #dce8cb;
    }
    .tm-stage {
        position: relative; container-type: inline-size; width: 100%; aspect-ratio: 850 / 903;
        color: var(--tm-ink); background-color: #eff4ea; user-select: none; -webkit-user-select: none;
        background-image: radial-gradient(#97b4a5 .8px, transparent .9px); background-size: 2.5% 2.5%;
        overflow: hidden;
    }
    .tm-park, .tm-pins, .tm-places { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none }
    .tm-stage.tm-plain :is(.tm-park, .tm-places) { display: none }
    .tm-stage.tm-moving { cursor: crosshair; outline: 3px solid #b47019; outline-offset: -3px }
    .tm-places span {
        position: absolute; transform: translate(-50%, -50%); border-radius: 50%; background: #85462c;
        color: white; font: 700 2cqw/4cqw var(--sans,sans-serif); width: 4%; text-align: center;
    }
    .trfm-map .tm-pins button {
        position: absolute; transform: translate(-50%, -50%) rotate(-26.565deg); pointer-events: auto;
        padding: 0; min-height: 0; min-width: 0; width: 3.85%; height: 3.4%; border-radius: .6cqw;
        color: white; background: #205b43; border: .12cqw solid #123b30;
        font: 700 clamp(7px, 1.99cqw, 22px)/1 var(--sans, sans-serif);
        box-shadow: 0 .2cqw .25cqw #1b443c36; cursor: grab; touch-action: none; -webkit-touch-callout: none;
    }
    .trfm-map .tm-pins button.tm-narrow { width: 5.1%; height: 2.2%; font-size: min(1.95cqw, 22px); border-width: 0 }
    .trfm-map .tm-plain .tm-pins button { transform: translate(-50%, -50%); width: 7.1%; height: 5.1%; font-size: clamp(9px, 2.6cqw, 24px) }
    .trfm-map .tm-pins button.tm-long { font-size: 1.35cqw; letter-spacing: -.05em }
    .trfm-map .tm-pins button.tm-open { color: var(--tm-ink); border: .2cqw dashed var(--tm-ink); background: white }
    .trfm-map .tm-pins button:is(:hover,:focus-visible,[aria-pressed=true],.tm-drop) {
        color: #352d15; background: var(--tm-accent); border-color: #613b0d; z-index: 2;
        box-shadow: 0 0 0 .22cqw white, 0 0 0 .45cqw #ac6c10;
    }
    .trfm-map .tm-pins button.tm-dragging { cursor: grabbing; z-index: 4; opacity: .85 }
    .tm-key, .tm-landmarks { justify-content: center; margin-top: 12px; gap: 6px 15px; font-size: 14px }
    .tm-key span { display: inline-flex; gap: 6px; align-items: center }
    .tm-key span::before { content: ""; width: 13px; height: 13px; border-radius: 4px; background: #205b43 }
    .tm-key span:nth-child(2)::before { background: white; border: 1px dashed var(--tm-ink) }
    .tm-key span:nth-child(3)::before { background: var(--tm-accent); border: 1px solid #613b0d }
    .tm-landmarks { font-size: 13px; padding-top: 10px; border-top: 1px solid var(--tm-border) }
    .tm-landmarks b { display: inline-block; width: 20px; line-height: 20px; text-align: center; border-radius: 50%; background: #85462c; color: white }
    .tm-sidebar, .tm-selection, .tm-directory { display: grid; gap: 10px; min-width: 0; grid-template-columns: minmax(0, 1fr) }
    .tm-sidebar { gap: 14px }
    .tm-selection, .tm-directory { padding: 16px }
    .tm-selection { border-top: 5px solid var(--tm-accent) }
    .tm-zone { color: #38563c; background: var(--tm-tint); font-size: 13px; padding: 4px 8px; border-radius: 7px }
    .tm-zone:empty { display: none }
    .tm-selection strong { font-size: 20px; line-height: 1.2 }
    .tm-selection .tm-actions { justify-content: flex-start; gap: 5px; margin-top: 4px }
    .tm-selection button { flex-grow: 1; padding-inline: 7px }
    .tm-list { max-height: 350px; overflow: auto; scrollbar-width: thin; padding: 3px; margin-inline: -3px }
    .tm-list button {
        display: flex; width: 100%; text-align: left; justify-content: flex-start; white-space: normal;
        border-color: transparent; padding: 8px; gap: 10px; min-height: 48px;
    }
    .tm-list b { min-width: 34px; flex-shrink: 0; max-width: 36%; text-align: center; color: var(--tm-ink); background: var(--tm-tint); border-radius: 6px; padding: 6px }
    .tm-list span { display: block; font-size: 13px; font-weight: 500; opacity: .86 }
    .tm-list strong { font-weight: 600 }
    .tm-footer { gap: 4px; padding-top: 2px }
    .tm-footer span { flex: 1 1 160px }
    .tm-footer button { text-decoration: underline; background: transparent; border-color: transparent }
    .trfm-map dialog {
        position: fixed; inset: 0; margin: auto; width: min(440px, calc(100% - 26px)); max-width: none;
        max-height: 91dvh; border: 0; border-radius: 20px; padding: clamp(16px, 4vw, 24px);
        color: var(--tm-ink); background: #fffef9; box-shadow: 0 20px 70px #08191045; overscroll-behavior: contain;
    }
    .trfm-map dialog::backdrop { background: #10281dc2 }
    .trfm-map form, .tm-step, .tm-fields, .trfm-map label { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; margin: 0 }
    .tm-fields { grid-template-columns: repeat(2, minmax(0,1fr)) }
    .trfm-map label { gap: 6px; font-size: 15px; font-weight: 600; cursor: pointer }
    .trfm-map label:is(.tm-check, .tm-choice) { grid-template-columns: 22px minmax(0,1fr); gap: 10px; align-items: center }
    .trfm-map input:is([type=checkbox], [type=radio]) { width: 21px; height: 21px; padding: 0; min-height: 0; accent-color: var(--tm-ink) }
    .tm-choice { padding: 12px; border: 1px solid var(--tm-border); border-radius: 12px; background: white }
    .tm-choice:has(:checked) { background: var(--tm-tint); border-color: var(--tm-ink) }
    .tm-choice b { display: block; font-weight: 700; font-size: 18px }
    .tm-choice span { font-size: 14px; font-weight: 500 }
    .tm-preview { width: min(100%, 30dvh); margin: auto; pointer-events: none }
    .tm-preview .tm-stage { border-radius: 12px }
    .tm-preview .tm-pins button { pointer-events: none; font-size: 2cqw !important }
    .tm-message { background: #fff2d0; border-radius: 8px; padding: 10px; font-size: 14px }
    .tm-message:empty { display: none }
    @media (max-width: 820px) {
        .tm-desk { grid-template-columns: minmax(0,1fr); gap: 10px }
        .tm-work { padding: 8px }
        .tm-group button { min-width: 34px }
        .tm-toolbar { gap: 4px }
        .tm-add { padding-inline: 7px !important }
        .tm-list { max-height: 260px }
        .tm-key, .tm-landmarks { gap: 5px 9px }
        .tm-landmarks { font-size: 12px }
        .tm-selection { padding: 12px }
    }
    .tm-sheet { display: none }
    @media print {
        body.tm-print > :not(.tm-sheet) { display: none !important }
        body.tm-print, body.tm-print .tm-sheet {
            display: block; background: white; margin: 0; padding: 0; width: 100%; max-width: none;
            overflow: visible; height: auto; print-color-adjust: exact; -webkit-print-color-adjust: exact;
        }
        .tm-sheet h2, .tm-sheet p { text-align: center; margin: 0 0 6px }
        .tm-sheet .tm-stage { width: 90% !important; margin: auto }
        .tm-sheet .tm-print-grid { columns: 2; column-gap: 22px; font-size: 13px; line-height: 1.9 }
        .tm-sheet .tm-print-grid div { break-inside: avoid; border-bottom: 1px solid var(--tm-border) }
        .tm-sheet .tm-print-grid b { display: inline-block; min-width: 26px }
        .tm-sheet section { break-before: page }
    }
</style>
