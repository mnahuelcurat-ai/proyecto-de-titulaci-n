window.MK = window.MK || {};
MK.notificar = function(tipo,titulo,mensaje){
 const zona=document.querySelector('#mk-notificaciones');if(!zona)return;
 const tipoValido=['exito','error','aviso','info'].includes(tipo)?tipo:'info';
 const aviso=document.createElement('div');aviso.className='mk-notice';aviso.dataset.type=tipoValido;
 aviso.setAttribute('role',['error','aviso'].includes(tipoValido)?'alert':'status');
 const ns='http://www.w3.org/2000/svg', icono=document.createElementNS(ns,'svg');
 icono.setAttribute('viewBox','0 0 24 24');icono.setAttribute('fill','none');icono.setAttribute('stroke','currentColor');icono.setAttribute('stroke-width','2');icono.setAttribute('stroke-linecap','round');icono.setAttribute('stroke-linejoin','round');icono.setAttribute('aria-hidden','true');icono.setAttribute('class','mk-notice-icon');
 const trazos={exito:['M22 12a10 10 0 1 1-6-9.2','m8 11 4 4L22 6'],error:['M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20','m9 9 6 6m0-6-6 6'],aviso:['M12 3 2 21h20L12 3Z','M12 9v5m0 3h.01'],info:['M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20','M12 11v6m0-10h.01']};
 trazos[tipoValido].forEach(d=>{const p=document.createElementNS(ns,'path');p.setAttribute('d',d);icono.append(p);});
 const contenido=document.createElement('div'),t=document.createElement('strong'),p=document.createElement('p'),b=document.createElement('button');
 t.textContent=titulo;p.textContent=mensaje;b.type='button';b.textContent='×';b.setAttribute('aria-label','Cerrar notificación');contenido.append(t,p);aviso.append(icono,contenido,b);
 const barra=document.createElement('span'); barra.className='mk-notice-progress'; barra.setAttribute('aria-hidden','true'); aviso.append(barra); zona.append(aviso);
 const duracion={exito:4000,error:8000,aviso:6000,info:5000}[tipoValido];
 let restante=duracion, anterior=null, frame=0, cerrado=false, hover=false, foco=false;
 function cerrar(){if(cerrado)return; cerrado=true; cancelAnimationFrame(frame); aviso.classList.add('mk-notice-exit'); setTimeout(()=>aviso.remove(),220);}
 function tick(ahora){if(cerrado)return; if(anterior!==null && !hover && !foco && !document.hidden) restante-=Math.min(ahora-anterior,100); anterior=ahora; barra.style.transform=`scaleX(${Math.max(0,restante/duracion)})`; if(restante<=0)cerrar(); else frame=requestAnimationFrame(tick);}
 aviso.addEventListener('mouseenter',()=>hover=true); aviso.addEventListener('mouseleave',()=>hover=false);
 aviso.addEventListener('focusin',()=>foco=true); aviso.addEventListener('focusout',e=>foco=aviso.contains(e.relatedTarget));
 b.addEventListener('click',cerrar); frame=requestAnimationFrame(tick);
};

function cargarFlash(){document.querySelectorAll('[data-mk-flash]').forEach(el=>{MK.notificar(el.dataset.tipo,el.dataset.titulo,el.dataset.mensaje);el.remove();});}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',cargarFlash);else cargarFlash();
