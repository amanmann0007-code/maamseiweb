(()=>{'use strict';
 const toggle=document.querySelector('.menu-toggle'),nav=document.querySelector('#navigation');
 toggle?.addEventListener('click',()=>{const open=toggle.getAttribute('aria-expanded')!=='true';toggle.setAttribute('aria-expanded',String(open));nav.classList.toggle('open',open)});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&nav?.classList.contains('open')){nav.classList.remove('open');toggle.setAttribute('aria-expanded','false');toggle.focus()}});
 const top=document.querySelector('.back-top');if(top)top.addEventListener('click',()=>window.scrollTo({top:0,behavior:document.documentElement.dataset.motion==='full'?'smooth':'instant'}));
 const search=document.querySelector('#course-search'),category=document.querySelector('#course-category');
 const slugify=value=>value.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
 if(search&&category){
  const hash=location.hash.slice(1);
  if(hash.startsWith('category-')){const requested=hash.slice(9);const match=[...category.options].find(option=>option.value&&slugify(option.value)===requested);if(match)category.value=match.value;}
  const filter=()=>{let count=0;document.querySelectorAll('#course-grid .course-card').forEach(card=>{const visible=(!category.value||card.dataset.category===category.value)&&card.dataset.search.includes(search.value.trim().toLowerCase());card.hidden=!visible;if(visible)count++});document.querySelector('#course-count').textContent=`${count} learning ${count===1?'path':'paths'}`;document.querySelector('#course-empty').hidden=count>0;};
  search.addEventListener('input',filter);category.addEventListener('change',filter);
  search.closest('form').addEventListener('submit',e=>{e.preventDefault();filter();const p=new URLSearchParams();if(search.value)p.set('q',search.value);if(category.value)p.set('category',category.value);history.replaceState(null,'','/courses'+(p.size?'#'+p.toString():''))});
  document.querySelector('#reset-courses')?.addEventListener('click',()=>{search.value='';category.value='';filter();history.replaceState(null,'','/courses');search.focus()});filter();
 }
 document.querySelectorAll('a.email-contact[data-email]').forEach(link=>{try{const email=atob(link.dataset.email);if(/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)){link.href=`mailto:${email}`;const text=link.querySelector('[data-email-text]');if(text)text.textContent=email;else link.textContent=email;link.setAttribute('aria-label',`Email ${email}`)}}catch(_){}});
 const slider=document.querySelector('[data-hero-slider]');
 if(slider){
  const slides=[...slider.querySelectorAll('[data-hero-slide]')],dots=[...slider.querySelectorAll('[data-hero-to]')],pause=slider.querySelector('[data-hero-toggle]');
  const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
  let current=0,timer=null,playing=!reduced.matches;
  const show=index=>{current=(index+slides.length)%slides.length;slides.forEach((slide,i)=>{slide.classList.toggle('is-active',i===current);slide.setAttribute('aria-hidden',String(i!==current))});dots.forEach((dot,i)=>{if(i===current)dot.setAttribute('aria-current','true');else dot.removeAttribute('aria-current')})};
  const clear=()=>{if(timer){window.clearInterval(timer);timer=null}};
  const schedule=()=>{clear();if(playing&&!reduced.matches&&!document.hidden&&!slider.contains(document.activeElement))timer=window.setInterval(()=>show(current+1),6000)};
  const setPlaying=value=>{playing=value;pause.textContent=playing?'Pause':'Play';pause.setAttribute('aria-label',playing?'Pause slideshow':'Play slideshow');pause.setAttribute('aria-pressed',String(!playing));schedule()};
  slider.querySelector('[data-hero-prev]')?.addEventListener('click',()=>{show(current-1);schedule()});
  slider.querySelector('[data-hero-next]')?.addEventListener('click',()=>{show(current+1);schedule()});
  dots.forEach((dot,i)=>dot.addEventListener('click',()=>{show(i);schedule()}));
  pause?.addEventListener('click',()=>setPlaying(!playing));
  slider.addEventListener('mouseenter',clear);slider.addEventListener('mouseleave',schedule);
  slider.addEventListener('focusin',clear);slider.addEventListener('focusout',event=>{if(!slider.contains(event.relatedTarget))schedule()});
  document.addEventListener('visibilitychange',schedule);
  reduced.addEventListener?.('change',event=>{if(event.matches)setPlaying(false);else setPlaying(true)});
  schedule();
 }
 const offerPopup=document.querySelector('[data-offer-popup]');
 if(offerPopup){
  const key=`maan-offer-popup-seen-${offerPopup.dataset.offerId}`;
  let seen=false;try{seen=sessionStorage.getItem(key)==='1'}catch(_){}
  const remember=()=>{try{sessionStorage.setItem(key,'1')}catch(_){}};
  const dismiss=()=>{remember();if(offerPopup.open)offerPopup.close()};
  offerPopup.querySelector('[data-offer-close]')?.addEventListener('click',dismiss);
  offerPopup.querySelector('[data-offer-cta]')?.addEventListener('click',remember);
  offerPopup.addEventListener('click',event=>{if(event.target===offerPopup)dismiss()});
  offerPopup.addEventListener('close',remember);
  if(!seen)window.setTimeout(()=>{if(!offerPopup.open){if(typeof offerPopup.showModal==='function')offerPopup.showModal();else offerPopup.setAttribute('open','')}},650);
 }
 const courseForm=document.querySelector('#enquiry-form select[name="course"]');
 if(courseForm&&location.hash.startsWith('#course-')){const requested=location.hash.slice(8);const match=[...courseForm.options].find(option=>option.value&&slugify(option.value)===requested);if(match){courseForm.value=match.value;requestAnimationFrame(()=>document.querySelector('#enquiry-form')?.scrollIntoView({behavior:'smooth',block:'center'}));}}
 document.querySelectorAll('[data-confirm]').forEach(form=>form.addEventListener('submit',e=>{if(!confirm(form.dataset.confirm))e.preventDefault()}));
})();
