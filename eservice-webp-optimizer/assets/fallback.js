/* Capture failed optimized resource loads. No external API or DOM replacement. */
document.addEventListener('error', event => {
  const el=event.target;
  if(el instanceof HTMLImageElement && el.parentElement?.matches('picture.eswebp-picture')){
    const source=el.parentElement.querySelector('source[type="image/webp"]');
    if(source)source.remove();
  }
  if(el instanceof HTMLLinkElement && el.hasAttribute('data-eswebp-css-original')){
    const url=el.getAttribute('data-eswebp-css-original');
    el.removeAttribute('data-eswebp-css-original');
    el.href=url;
  }
},true);
