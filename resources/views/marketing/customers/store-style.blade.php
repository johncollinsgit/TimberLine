<style>
    .eb-contacts { max-width:62rem; min-width:0; margin:0 auto; display:grid; grid-template-columns:minmax(0,1fr); gap:.8rem; color:#183e32; overflow-wrap:anywhere; }
    .eb-contacts.add { max-width:42rem; }
    .eb-contacts header,.eb-contacts .tools,.eb-contacts article { display:flex; align-items:center; justify-content:space-between; gap:.6rem; flex-wrap:wrap; }
    .eb-contacts header { padding:1rem; border-radius:15px; background:linear-gradient(90deg,#fffaf0 1%,#fffaf0cc 35%,transparent 82%),url('{{ asset("brand/watercolor-home/blue-ridge.webp") }}') center 58% / cover; }
    .eb-contacts:has(.eb-store-nav) header { padding:0; background:none; }
    .eb-contacts h1 { font:600 clamp(1.35rem,3vw,1.85rem)/1.2 Georgia,serif; letter-spacing:-.025em; }
    .eb-contacts header a,.eb-contacts button:where(:not(.eb-store-selector)) { background:#fffefa; border:1px solid #c6d7cd; border-radius:11px; font-weight:650; padding:.65rem .95rem; text-align:center; cursor:pointer; }
    .eb-contacts .person,.eb-contacts header a,.eb-contacts .tools a,.eb-contacts button:where(:not(.eb-store-selector)),.eb-contacts summary { min-height:46px; display:inline-flex; align-items:center; justify-content:center; }
    .eb-contacts .primary { color:white; background:#154637; border-color:#154637; min-height:48px; }
    .eb-contacts button:where(:not(.eb-store-selector)):hover,.eb-contacts header a:hover { color:white; background:#23634b; }
    .eb-contacts .tools { justify-content:flex-start; column-gap:1rem; row-gap:.2rem; }
    .eb-contacts .tools a,.eb-contacts .people a:not(.person) { text-decoration:underline; font-weight:600; text-underline-offset:3px; }
    .eb-contacts .finder,.eb-contacts .editor,.eb-contacts .upload { display:grid; gap:.7rem; grid-template-columns:minmax(0,1fr) auto auto; }
    .eb-contacts input,.eb-contacts textarea,.eb-contacts select { width:100%; min-width:0; background:white; color:#203b33; font-size:1rem; font-weight:400; padding:.65rem .75rem; border:1px solid #aabab0; border-radius:10px; min-height:46px; }
    .eb-contacts .editor { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .eb-contacts .editor p,.eb-contacts .wide { grid-column:1/-1; }
    .eb-contacts .editor label,.eb-contacts .upload label { display:grid; gap:.2rem; font-weight:600; }
    .eb-contacts .people,.eb-contacts details { border:1px solid #d4e1db; border-radius:13px; background:white; }
    .eb-contacts .actions { padding:0 1rem .55rem; border-bottom:1px solid #e3ebe6; margin-bottom:.85rem; }
    .eb-contacts .people button { border-color:transparent; background:transparent; color:#436355; text-decoration:underline; text-underline-offset:3px; }
    .eb-contacts .people button:hover { background:#eef6ef; color:#163f34; }
    .eb-contacts summary { min-height:48px; width:100%; justify-content:flex-start; padding-inline:1rem; font-weight:700; cursor:pointer; }
    .eb-contacts summary::-webkit-details-marker { display:none; }
    .eb-contacts summary::before { content:'+'; font-size:1.4rem; padding-right:.55rem; }
    .eb-contacts details[open] summary::before { content:'−'; }
    .eb-contacts .upload { padding:0 1rem 1rem; grid-template-columns:minmax(0,1fr); }
    .eb-contacts article,.eb-contacts .people > p { padding:.55rem .9rem; }
    .eb-contacts article + article { border-top:1px solid #dfe8e4; }
    .eb-contacts .person { display:flex; flex:1 1 48%; flex-direction:column; min-width:0; align-items:flex-start; }
    .eb-contacts .person:hover strong { text-decoration:underline; }
    .eb-contacts .person span { color:#47584f; font-size:.95rem; }
    .eb-contacts [role="alert"] { color:#893614; font-size:.95rem; }
    .eb-contacts [role="status"] { padding:.65rem; background:#ecf6ee; border-radius:8px; }
    @media(max-width:560px) {
        .eb-contacts header { padding:.75rem; }
        .eb-contacts header a { max-width:100%; }
        .eb-contacts .tools { font-size:.93rem; }
        .eb-contacts .tools .ml-auto { margin-left:0; }
        .eb-contacts .finder { grid-template-columns:minmax(0,1fr) auto; }
        .eb-contacts .finder input { grid-column:1/-1; }
        .eb-contacts .editor { grid-template-columns:minmax(0,1fr); }
        .eb-contacts article { padding:.55rem .65rem; }
        .eb-contacts button:where(:not(.eb-store-selector)) { padding-inline:.8rem; }
    }
</style>
