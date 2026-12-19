/* e-Service WebP: optional late-DOM / lazy attribute delivery. */
(() => {
  'use strict';
  const node = document.getElementById('eswebp-runtime-data');
  if (!node) return;
  let cfg;
  try {
    cfg = JSON.parse(node.textContent);
    if (!document.createElement('canvas').toDataURL('image/webp').startsWith('data:image/webp')) return;
  } catch (_) { return; }
  const pendingUrls=new Map(), misses=new Set();
  let lookupTimer=null, lookupBusy=false, lookupCount=0;
  const lookup = (v,el) => {
    try {
      const url = new URL(v, document.baseURI);
      const key=url.href;
      const result=cfg.map[key] || cfg.map[key.replace(/^http:/, 'https:')] || null;
      if(result)return result;
      if(!el || !cfg.lookup || !/^https?:$/.test(url.protocol) || !/\.(?:jpe?g|png)$/i.test(url.pathname) || url.search || url.hash || url.origin!==location.origin || misses.has(key) || lookupCount>=400)return null;
      if(!pendingUrls.has(key)){if(lookupCount+pendingUrls.size>=400)return null;pendingUrls.set(key,new Set());}
      pendingUrls.get(key).add(el);
      if(!lookupTimer&&!lookupBusy)lookupTimer=setTimeout(fetchMappings,15);
      return null;
    } catch (_) { return null; }
  };
  async function fetchMappings() {
    lookupTimer=null;if(lookupBusy||!pendingUrls.size)return;
    const batch=[...pendingUrls.entries()].slice(0,20);
    for(const [k] of batch)pendingUrls.delete(k);
    lookupBusy=true;lookupCount+=batch.length;
    try {
      const r=await fetch(cfg.lookup,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({urls:batch.map(x=>x[0])}),cache:'no-store'});
      const data=r.ok?await r.json():{};
      for(const [key,elements] of batch) {
        if(typeof data[key]==='string') {
          cfg.map[key]=data[key];
          for(const el of elements){if(el.isConnected){seen.delete(el);queue.add(el);}}
        } else misses.add(key);
      }
      schedule();
    } catch (_) {for(const [key] of batch)misses.add(key);}
    finally {lookupBusy=false;if(pendingUrls.size&&!lookupTimer)lookupTimer=setTimeout(fetchMappings,30);}
  }
  const sets = ['srcset', 'data-srcset', 'data-lazy-srcset'];
  const attrs = ['data-src','data-lazy-src','data-original','data-lazyload','data-bg','data-bgimage','data-background','data-background-image'];
  const seen = new WeakMap(), originals = new WeakMap(), bgApplied=new WeakMap(), queue = new Set();
  const mapSet = (set,el) => {
    const parts = set.split(',').map(p => p.trim().match(/^(\S+)(?:\s+(\d+w|\d+(?:\.\d+)?x))?$/));
    if (parts.some(p => !p || !lookup(p[1],el))) return null;
    return parts.map(p => lookup(p[1],el) + (p[2] ? ' ' + p[2] : '')).join(', ');
  };
  const assign = (el, attr, value) => {
    if (!value || value === el.getAttribute(attr)) return;
    let old = originals.get(el);
    if (!old) {
      old = {};
      originals.set(el, old);
      el.addEventListener('error', () => {
        for (const [a, v] of Object.entries(old)) {
          if (el.getAttribute(a) === v.replaced) el.setAttribute(a, v.original);
          if(el instanceof HTMLImageElement && ['data-src','data-lazy-src','data-original','data-lazyload'].includes(a) && el.getAttribute('src')===v.replaced)el.setAttribute('src',v.original);
          if(el instanceof HTMLImageElement && a.endsWith('srcset')&&el.getAttribute('srcset')===v.replaced)el.setAttribute('srcset',v.original);
        }
        originals.delete(el);
        seen.set(el, 'failed');
      }, {once: true});
    }
    old[attr] = {original: el.getAttribute(attr), replaced: value};
    el.setAttribute(attr, value);
    // If hydration already copied a lazy URL into src, update the active resource as well.
    // The original may already have started loading; this is a fallback, not the primary path.
    if(cfg.runtime&&el instanceof HTMLImageElement&&['data-src','data-lazy-src','data-original','data-lazyload'].includes(attr)&&!el.hasAttribute('srcset')&&el.getAttribute('src')===old[attr].original)assign(el,'src',value);
    if(cfg.runtime&&el instanceof HTMLImageElement&&['data-srcset','data-lazy-srcset'].includes(attr)&&el.getAttribute('srcset')===old[attr].original)assign(el,'srcset',value);
  };
  const scan = (el) => {
    if (!(el instanceof Element) || el.closest('picture,svg,video,iframe,template,noscript,.no-eswebp') || seen.get(el) === 'failed') return;
    if (cfg.lazy) {
      for (const a of sets.slice(1)) {
        const v=el.getAttribute(a); if(v) assign(el,a,mapSet(v,el));
      }
      for (const a of attrs) {
        const v=el.getAttribute(a); if(v) assign(el,a,lookup(v,el));
      }
    }
    if (cfg.runtime && el instanceof HTMLImageElement && !attrs.some(a => el.hasAttribute(a))) {
      const set=el.getAttribute('srcset'), src=el.getAttribute('src');
      if(set) {const w=mapSet(set,el);if(w){assign(el,'srcset',w);if(src)assign(el,'src',lookup(src,el));}}
      else if(src)assign(el,'src',lookup(src,el));
    }
    if (cfg.runtime && window.CSS && CSS.supports('background-image','image-set(url("x") type("image/webp"), url("y") type("image/jpeg"))')) {
      const rec=bgApplied.get(el), inline=el.style.backgroundImage, klass=el.getAttribute('class');
      if(rec&&(rec.klass!==klass||rec.applied!==inline)){
        if(rec.applied===inline){if(rec.previous)el.style.backgroundImage=rec.previous;else el.style.removeProperty('background-image');}
        bgApplied.delete(el);seen.delete(el);
      }
      const bg=getComputedStyle(el).backgroundImage;
      if(seen.get(el)===bg)return;
      seen.set(el,bg);
      const m=bg.match(/^url\(["']?(.*?)["']?\)$/);
      const w=m&&lookup(m[1],el);
      if(w) {
        const previous=el.style.backgroundImage;
        el.style.backgroundImage='image-set(url('+JSON.stringify(w)+') type("image/webp"),url('+JSON.stringify(m[1])+') type("'+(m[1].toLowerCase().endsWith('.png')?'image/png':'image/jpeg')+'"))';
        bgApplied.set(el,{previous,applied:el.style.backgroundImage,klass});
      }
    }
  };
  let scheduled=false;
  const flush=()=>{scheduled=false;let n=0;for(const e of queue){queue.delete(e);scan(e);if(++n>=80)break;}if(queue.size)schedule();};
  const schedule=()=>{if(!scheduled){scheduled=true;requestAnimationFrame(flush);}};
  const add=el=>{if(!(el instanceof Element))return;queue.add(el);el.querySelectorAll(cfg.runtime?'*':'img,[data-src],[data-lazy-src],[data-original],[data-lazyload],[data-bg],[data-bgimage],[data-background],[data-background-image],[data-srcset],[data-lazy-srcset]').forEach(x=>queue.add(x));schedule();};
  const observer=new MutationObserver(records=>{for(const r of records){if(r.type==='attributes'){queue.add(r.target);schedule();}else r.addedNodes.forEach(add);}});
  observer.observe(document.documentElement,{subtree:true,childList:true,attributes:true,attributeFilter:attrs.concat(sets,['src','style','class'])});
  if(document.body)add(document.body);
  document.addEventListener('DOMContentLoaded',()=>{if(document.body)add(document.body);},{once:true});
})();
