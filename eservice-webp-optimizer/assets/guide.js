/* Local manual search; never sends requests or changes plugin state. */
(() => {
  'use strict';
  const root=document.getElementById('eswebp-guide');
  if (!root) return;
  const query=root.querySelector('#eswebp-guide-query'), reset=root.querySelector('#eswebp-guide-reset'), status=root.querySelector('#eswebp-guide-status');
  const chapters=[...root.querySelectorAll('[data-guide-chapter]')], links=[...root.querySelectorAll('[data-guide-index]')];
  const normalize=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase();
  const records=chapters.map(el=>({el,search:normalize(el.textContent),id:el.dataset.guideChapter}));
  function filter(){
    const term=normalize(query.value.trim()), words=term.split(/\s+/).filter(Boolean);
    let count=0; const visible=new Set();
    for(const record of records){const match=words.every(word=>record.search.includes(word));record.el.hidden=!match;if(match){count++;visible.add(record.id);}}
    for(const link of links)link.hidden=!visible.has(link.dataset.guideIndex);
    status.textContent=term?(count?status.dataset.found.replace('{0}',String(count)):status.dataset.none):'';
  }
  query.addEventListener('input',filter);
  reset.addEventListener('click',()=>{query.value='';filter();query.focus();});
  query.addEventListener('keydown',e=>{if(e.key==='Escape'){query.value='';filter();}});
})();
