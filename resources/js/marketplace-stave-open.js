const media = {
    cocktail: 'carolina-lift-barrel-whiskey.glb',
    convertible: 'motorized-barrel-shelf-v2.glb',
    table: 'arcade-barrel-reference-v11.glb',
};
for(const detail of document.querySelectorAll('.sr-detail[data-model]')){
    const file=media[detail.dataset.model];
    if(!file || !window.HTMLDialogElement?.prototype.showModal)continue;
    const button=document.createElement('button');
    button.type='button';
    button.className='sr-shape-button';
    button.textContent='Inspect in 3D';
    button.setAttribute('aria-haspopup','dialog');
    button.onclick=async()=>{
        button.disabled=true;
        try{
            const { inspectPiece }=await import('./marketplace-stave-model.js');
            await inspectPiece(detail.querySelector('h2').textContent, '/images/marketplace/stave-models/'+file);
        } catch {button.textContent='Retry 3D view';}
        finally{button.disabled=false;}
    };
    detail.append(button);
}
