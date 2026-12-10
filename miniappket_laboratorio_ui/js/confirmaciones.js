window.MK=window.MK||{};
MK.confirmar=function(titulo,mensaje){const d=document.querySelector('#mk-confirmacion');if(!d||d.open)return Promise.resolve(false);d.querySelector('h2').textContent=titulo;d.querySelector('p').textContent=mensaje;d.returnValue='cancelar';return new Promise(resolve=>{d.addEventListener('close',()=>resolve(d.returnValue==='confirmar'),{once:true});d.showModal();});};
