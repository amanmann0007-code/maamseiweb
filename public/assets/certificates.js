(() => {
 const frame=document.querySelector('#certificate-preview');
 if(frame){const resize=()=>frame.style.height=`${frame.clientWidth*794/1122+4}px`;resize();new ResizeObserver(resize).observe(frame);}
 document.querySelector('#print-certificate')?.addEventListener('click',()=>{if(frame?.contentWindow){frame.contentWindow.focus();frame.contentWindow.print();}});
})();
