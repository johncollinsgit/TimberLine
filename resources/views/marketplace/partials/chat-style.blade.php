<style>
.mm-chat{max-width:44rem;margin-inline:auto;overflow-wrap:anywhere}
.mm-chat .chat-list{margin:1.2rem 0;padding:clamp(1rem,3vw,1.6rem);border:1px solid #d2ddd1;border-radius:18px;background:#fffefa}
.mm-chat .chat-list h2{font-size:1.2rem;margin:0 0 .6rem;color:#214839}
.mm-chat .chat-list .button{margin-top:.9rem}
.mm-chat .chat-entry{display:flex;justify-content:space-between;align-items:center;gap:.8rem;min-height:52px;border-top:1px solid #e1e6dc;padding:.9rem 0;text-decoration:none;color:#173e30}
.mm-chat .chat-entry:hover strong{text-decoration:underline}
.mm-chat .chat-entry small,.mm-chat time{display:block;color:#556558;font-size:.86rem}
.mm-chat .chat-unread{flex:none;border-radius:2rem;font-size:.85rem;font-weight:700;padding:.25rem .7rem;color:#fff;background:#245341}
.mm-chat textarea{font-size:1rem;width:100%;box-sizing:border-box;scroll-margin:8rem}
.mm-chat summary{display:flex;align-items:center;justify-content:space-between;gap:10px;list-style:none;cursor:pointer;min-height:2.75rem}
.mm-chat summary::-webkit-details-marker{display:none}
.mm-chat summary::after{content:'';flex:none;width:10px;height:10px;border:solid currentColor;border-width:0 2px 2px 0;transform:rotate(45deg);margin:0 6px 5px 0}
.mm-chat details[open]>summary::after{transform:rotate(225deg);margin-block:5px 0}
.mm-chat h1{font:600 clamp(1.8rem,5vw,2.6rem)/1.12 Georgia,serif;color:#173e30}
.mm-chat .back-link{display:inline-flex;align-items:center;font-size:1rem;min-height:44px}
@media(max-width:480px){.mm-chat .button{width:100%;min-height:46px}.mm-chat .chat-entry{flex-wrap:wrap;gap:.4rem}.mm-chat .chat-entry>span:first-child{flex:1 1 9rem}}
.mm-chat.chat-room{width:min(42rem,100% - 24px);margin:clamp(10px,3vw,30px) auto 24px;padding:clamp(10px,2.5vw,19px);border:1px solid #dde4da;border-radius:22px;background:#fffefa;color:#173e30}
.mm-chat .chat-video:not([hidden]){display:flex;align-items:center;justify-content:center;gap:8px;min-height:44px;margin:8px 0;border-radius:12px;background:#e9efe4;color:#193e2f;font-weight:600;font-size:.94rem;text-decoration:none}
.mm-chat .chat-video:hover{background:#dfead9}
.mm-chat .chat-header{display:grid;grid-template-columns:44px 1fr 44px;align-items:center;gap:6px;padding-bottom:10px;border-bottom:1px solid #dfe7de}
.mm-chat .chat-icon{display:inline-grid;place-items:center;background:transparent;color:#234c3b;border:0;border-radius:50%;cursor:pointer;padding:0;width:44px;height:44px;min-height:44px;min-width:44px}
.mm-chat .chat-icon:hover{background:#eaf1e6}
.mm-chat .chat-icon svg{stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;fill:none;width:24px;height:24px}
.mm-chat .chat-header h1{margin:0;letter-spacing:normal;font-size:clamp(1.05rem,4vw,1.35rem)}
.mm-chat .chat-shop{display:flex;align-items:center;justify-content:center;gap:10px;text-decoration:none;color:#173e30}
.mm-chat .chat-shop:hover span:last-child{text-decoration:underline}
.mm-chat .chat-recipient{display:block;text-align:center;font:500 .92rem/1.2 var(--sans,sans-serif);color:#446652;margin-top:4px}
.mm-chat .chat-photo{display:grid;place-items:center;flex:none;width:44px;height:44px;border-radius:50%;background:#e6eedf;font-size:1rem;overflow:hidden}
.mm-chat .chat-photo img{width:100%;height:100%;object-fit:cover}
.mm-chat #chat-settings{padding:14px 18px 16px;width:min(23rem,100% - 32px);margin:auto;max-height:85dvh;background:#fffefa;color:#173e30;border:1px solid #d6dfd4;border-radius:18px;box-shadow:0 16px 56px #12362426}
.mm-chat #chat-settings::backdrop{background:#102f2859}
.mm-chat #chat-settings a{text-decoration:underline}
.mm-chat .chat-settings-heading{display:flex;align-items:center;justify-content:space-between}
.mm-chat #chat-settings h2{margin:0;font-size:1.25rem}
.mm-chat #chat-settings h3{margin:10px 0 4px;font-size:1rem}
.mm-chat #chat-settings p,.mm-chat .chat-invite p,.mm-chat .chat-intro{font-size:.96rem;line-height:1.42;margin:8px 0 12px}
.mm-chat #chat-settings details{border-top:1px solid #dfe7de;margin-top:10px}
.mm-chat #chat-settings details>summary{min-height:44px;padding:8px 0}
.mm-chat #chat-settings details>summary::after{content:"";flex:none;width:10px;height:10px;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin:0 4px 0 8px}
.mm-chat #chat-settings details[open]>summary::after{transform:translateY(2px) rotate(225deg)}
.mm-chat #chat-settings .button{white-space:normal}
.mm-chat #chat-settings .chat-alert-settings{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid #dfe7de}
.mm-chat #chat-settings .chat-alert-settings h3{font:650 .94rem/1.3 var(--sans,sans-serif);margin:0}
.mm-chat #chat-settings .chat-alert-settings p{font-size:.84rem;margin:4px 0 0}
.mm-chat #chat-settings .chat-alert-settings .button{min-height:44px;padding:8px 12px}
.mm-chat .chat-scroll{overflow:auto;max-height:55vh;max-height:clamp(11rem,100dvh - 20rem,38rem)}
.mm-chat .chat-scroll>div{flex:none;min-width:0}
.mm-chat .chat-page{display:grid;place-items:center;min-height:44px;font-size:.9rem;color:#204834;text-decoration:underline}
.mm-chat .mm-conversation-history{display:grid;grid-template-columns:minmax(0,1fr);gap:7px;list-style:none;margin:0;padding:12px 0}
.mm-chat .mm-conversation-history li{margin:0;list-style:none}
.mm-chat .mm-conversation-history li:target{box-shadow:inset 0 0 0 2px #ad7942;scroll-margin-block:14px}
.mm-chat .chat-day{justify-self:center;font-size:.8rem;color:#55695d;margin:0 0 3px}
.mm-chat :is(.chat-sent,.chat-received){width:fit-content;max-width:88%;padding:9px 13px;border-radius:17px 17px 17px 5px;background:#eef1e9;font-size:1rem;line-height:1.36;color:#193b2e}
.mm-chat .chat-author{position:absolute;clip-path:inset(50%);height:1px;width:1px;overflow:hidden}
.mm-chat .chat-body{white-space:pre-wrap}
.mm-chat .chat-alert-return{display:inline-flex;align-items:center;min-height:44px;padding:0 12px;margin:8px 0 0;border:1px solid #cad7cb;border-radius:10px;color:#234c3b;text-decoration:none;font-weight:650}
.mm-chat .chat-alert-return:hover{background:#eaf1e6}
.mm-chat .chat-focused{outline:2px solid #3d6c50;outline-offset:-2px;scroll-margin-block:90px 12px}
.mm-chat .chat-focus-label{display:block;color:#345f46;font-size:.84rem;font-weight:700;margin-bottom:3px}
.mm-chat .mm-ask-item{gap:12px;grid-template-columns:minmax(0,1fr)}
.mm-chat .mm-ask-item .mm-thread-items{margin-bottom:0}
.mm-chat .mm-ask-item textarea{min-height:86px;font-size:1rem}
.mm-chat .mm-ask-quantity,.mm-chat .mm-ask-actions{display:flex;flex-direction:row;align-items:center;justify-content:space-between;gap:12px}
.mm-chat .mm-ask-quantity input{width:6rem;min-height:44px;padding:.55rem;font-size:1rem}
.mm-chat .mm-ask-actions{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:8px}
.mm-chat .mm-ask-actions .button{min-width:0;width:100%;min-height:46px;padding:10px 6px;border-radius:12px;font-size:1rem;line-height:1.25}
.mm-chat .mm-ask-actions a.button{text-decoration:none}
.mm-chat .chat-sent{justify-self:end;border-radius:17px 17px 5px;background:#1d503d;color:#fff}
.mm-chat .mm-conversation-history time{display:inline-block;float:right;padding:5px 0 0 .6rem;font-size:.75rem;line-height:1.35;color:#516157}
.mm-chat .chat-sent time{color:#d7e7dd}
.mm-chat .chat-compose{display:flex;flex-wrap:wrap;align-items:end;gap:6px;background:white;border:1px solid #bacbbb;border-radius:26px;margin:10px 0 0;padding:4px}
.mm-chat .chat-reply-context{display:flex;align-items:center;justify-content:space-between;gap:6px 12px;flex-wrap:wrap;flex-basis:100%;padding:0 10px;border-bottom:1px solid #dce5da;color:#284438;font-size:.88rem}
.mm-chat .chat-reply-context a,.mm-chat .chat-question-action{display:inline-flex;align-items:center;min-height:44px;color:#234c3b;font-weight:650;text-underline-offset:3px}
.mm-chat .chat-question-action{align-self:start;text-decoration:none;border:1px solid #cad7cb;border-radius:10px;padding:0 10px}
.mm-chat .chat-context-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:5px;font-size:.88rem}
.mm-chat .chat-question-action:hover{background:#eaf1e6}
.mm-chat .chat-sent .chat-question-action{background:#f4f6ef;border-color:transparent}
.mm-chat .chat-sent .chat-question-action:hover{background:#e5eddf}
.mm-chat .chat-sent .chat-focus-label{color:#d7e7dd}
.mm-chat .chat-compose:focus-within{outline:2px solid #38735a;outline-offset:2px}
.mm-chat .chat-compose textarea{display:block;field-sizing:content;resize:none;flex:1;min-width:0;min-height:44px;max-height:8rem;font-size:1rem;line-height:22px;box-sizing:border-box;padding:11px 4px 11px 12px;border:none;outline:none;background:transparent;color:#193b2e;box-shadow:none}
.mm-chat .chat-compose .chat-send{background:#1d503d;color:white}
.mm-chat .chat-compose .chat-send:hover{background:#15392d}
.mm-chat .chat-invite{font-size:.92rem;margin:6px 6px 0}
@media(max-width:420px){.mm-chat.chat-room{width:calc(100% - 14px);padding:8px;border-radius:18px}.mm-chat .chat-shop{gap:7px}.mm-chat .chat-header{gap:2px;padding-bottom:8px}.mm-chat :is(.chat-sent,.chat-received){padding:8px 11px}}
.mm-chat.chat-index{width:min(42rem,100% - 24px);margin:clamp(12px,3vw,28px) auto 32px}
.mm-chat .chat-title,.mm-chat .chat-links,.mm-chat .chat-search,.mm-chat .chat-person{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.mm-chat .chat-title h1{margin:0;font-size:clamp(1.45rem,5vw,2rem);letter-spacing:normal}
.mm-chat .chat-tool,.mm-chat .chat-choice{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;padding:7px 14px;border-radius:24px;line-height:1.15;background:#194b37;color:white;font-size:.95rem;font-weight:600;text-decoration:none;cursor:pointer;border:0}
.mm-chat .chat-choice{padding:6px 10px;background:#e8f0e3;font-size:.89rem;color:#173e30}
.mm-chat .chat-tool:hover,.mm-chat .chat-choice:hover{background:#10372a;color:white}
.mm-chat .chat-links a{display:flex;align-items:center;min-height:44px;color:#365d48;text-underline-offset:3px;font-size:.95rem}
.mm-chat.chat-index .chat-list{padding:12px 16px;margin:4px 0 12px}
.mm-chat.chat-index .chat-entry{padding:10px 0;min-height:52px}
.mm-chat.chat-index .chat-entry .craft-avatar{flex:none;width:40px;height:40px;border-radius:50%;object-fit:cover}
.mm-chat.chat-index .chat-entry .craft-initial{display:grid;place-items:center;background:#e6eedf;color:#173e30;font-weight:bold}
.mm-chat.chat-index .chat-summary{flex:1 1 7rem;min-width:0}
.mm-chat.chat-index .chat-entry:last-child{padding-bottom:2px}
.mm-chat.chat-index .chat-entry strong{font-size:1.02rem}
.mm-chat .chat-person{flex:1 1 8rem;flex-wrap:nowrap;justify-content:start;color:#173e30;text-decoration:none}
.mm-chat .chat-person span:last-child{min-width:0}
.mm-chat .chat-entry form{margin:0}
.mm-chat .chat-search{margin:14px 0;flex-wrap:nowrap}
.mm-chat .chat-search input{flex:1;min-width:0;font:inherit;border:1px solid #bacbbb;border-radius:24px;background:white;padding:10px 15px}
@media(max-width:430px){.mm-chat.chat-index .chat-list{padding:10px}.mm-chat .chat-person{flex-basis:7rem}.mm-chat .chat-person .chat-photo{width:34px;height:34px}.mm-chat .chat-choice{padding-inline:8px}.mm-chat .chat-title .chat-tool{padding-inline:12px}}
.mm-chat [data-new-replies][hidden]{display:none}
.mm-chat [data-new-replies]{margin:4px 0 8px;width:100%}
.mm-chat .notice-video summary{cursor:pointer;font-weight:600;min-height:44px;padding:.7rem 0}
.mm-chat .notice-video p{margin:0 0 .5rem}
.mm-chat .notice-video[open]{margin-bottom:.8rem}
</style>
