(()=>{
  const button=document.querySelector('[data-menu]');
  const menu=document.querySelector('[data-nav]');
  if(button && menu){
    const setOpen=(open)=>{menu.classList.toggle('open',open);button.setAttribute('aria-expanded',String(open));button.setAttribute('aria-label',open?'Zamknij menu':'Otwórz menu');};
    button.addEventListener('click',()=>setOpen(!menu.classList.contains('open')));
    menu.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>setOpen(false)));
    document.addEventListener('keydown',e=>{if(e.key==='Escape')setOpen(false);});
    document.addEventListener('click',e=>{if(!menu.contains(e.target)&&!button.contains(e.target))setOpen(false);});
    window.addEventListener('resize',()=>{if(window.innerWidth>820)setOpen(false);});
  }
  if('IntersectionObserver' in window){
    const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{if(entry.isIntersecting){entry.target.classList.add('visible');observer.unobserve(entry.target);}}),{threshold:.07});
    document.querySelectorAll('.reveal').forEach(el=>observer.observe(el));
  }else{document.querySelectorAll('.reveal').forEach(el=>el.classList.add('visible'));}
})();
