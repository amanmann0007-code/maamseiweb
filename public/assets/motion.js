/* Native scrolling, viewport reveals, and a visitor-controlled motion preference. */
(() => {
  const root = document.documentElement;
  const preference = matchMedia('(prefers-reduced-motion: reduce)');
  let choice = null;
  try { choice = localStorage.getItem('maan-motion'); } catch (_) {}
  let observer;
  const candidates = new Set(document.querySelectorAll('body:not(.admin-body) main .reveal'));
  const selectors = '.section-heading,.page-intro,.form-card,.faq details,.article-header,.prose > *,.article-end,.benefit-list article,.topic-list > div,.contact-steps > div,footer .footer-grid > div';
  if (!document.body.classList.contains('admin-body')) {
    document.querySelectorAll(selectors).forEach(element => candidates.add(element));
    document.querySelectorAll('main > section').forEach(section => {
      if (!section.querySelector('.reveal') && ![...candidates].some(element => section.contains(element))) candidates.add(section);
    });
  }
  // Animate the outer card/column only, so nested opacity doesn't delay readable content.
  const targets = [...candidates].filter(element => ![...candidates].some(parent => parent !== element && parent.contains(element)));
  targets.forEach((element, index) => {
    element.classList.add('reveal');
    element.style.setProperty('--reveal-delay', `${index % 3 * 90}ms`);
    if (element.matches('.hero-visual,.contact-art,.visit-panel')) element.dataset.reveal = 'scale';
    if (element.matches('.why-intro,.contact-story')) element.dataset.reveal = 'left';
    if (element.matches('.contact-form,.course-sidebar')) element.dataset.reveal = 'right';
  });
  // Nested elements that already carried a reveal class must stay visible.
  [...candidates].filter(element => !targets.includes(element)).forEach(element => element.classList.remove('reveal'));
  const mode = () => ['full','reduced','off'].includes(choice) ? choice : preference.matches ? 'reduced' : 'full';
  const apply = () => {
    observer?.disconnect();
    const current = mode();
    root.dataset.motion = current;
    root.classList.remove('motion');
    targets.forEach(element => element.classList.add('in-view'));
    if (current !== 'off' && 'IntersectionObserver' in window) {
      // Keep what is already on screen readable; only approaching sections start hidden.
      targets.forEach(element => {
        const rect = element.getBoundingClientRect();
        element.classList.toggle('in-view', rect.top < innerHeight && rect.bottom > 0);
      });
      root.classList.add('motion');
      observer = new IntersectionObserver(entries => entries.forEach(entry => {
        if (entry.isIntersecting) entry.target.classList.add('in-view');
        else if (entry.boundingClientRect.top >= innerHeight) entry.target.classList.remove('in-view');
      }), { threshold: 0, rootMargin: '0px 0px -48px 0px' });
      targets.forEach(element => observer.observe(element));
    }
    document.querySelectorAll('.motion-toggle').forEach(button => {
      button.textContent = current === 'full' ? 'Animations: on' : current === 'reduced' ? 'Animations: reduced' : 'Animations: off';
      button.setAttribute('aria-pressed', String(current === 'full'));
    });
  };
  apply();
  document.querySelectorAll('.motion-toggle').forEach(button => button.addEventListener('click', () => {
    choice = mode() === 'full' ? 'off' : 'full';
    try { localStorage.setItem('maan-motion', choice); } catch (_) {}
    apply();
  }));
  preference.addEventListener('change', () => { if (!choice) apply(); });
  // Use native smooth scrolling for in-page navigation, keeping wheel/touch behavior native.
  document.addEventListener('click', event => {
    const link = event.target.closest('a[href^="#"]');
    if (!link || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
    const hash = link.getAttribute('href');
    let id;
    try { id = decodeURIComponent(hash.slice(1)); } catch (_) { return; }
    const destination = document.getElementById(id);
    if (!destination) return;
    event.preventDefault();
    destination.scrollIntoView({behavior:mode()==='full'?'smooth':'instant',block:'start'});
    history.pushState(null,'',hash);
  });
})();
