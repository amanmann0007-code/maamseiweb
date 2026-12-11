(() => {
 const sheet=document.querySelector('.certificate-sheet'),canvas=document.querySelector('.certificate-canvas');
 const resize=()=>{const scale=Math.min(1,document.documentElement.clientWidth/1122);sheet.style.transform=`scale(${scale})`;canvas.style.width=`${1122*scale}px`;canvas.style.height=`${794*scale}px`;};
 resize();window.addEventListener('resize',resize);window.addEventListener('afterprint',resize);
})();
