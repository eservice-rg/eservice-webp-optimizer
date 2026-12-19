/* Dashboard monitoring only: never starts a conversion or OCR task. */
(() => {
  'use strict';
  const cfg=window.ESWebPProgress, panel=document.querySelector('[data-eswebp-progress]');
  if (!cfg || !panel) return;
  const t=(source,...args)=>(cfg.strings?.[source]??source).replace(/\{(\d+)\}/g,(match,i)=>i<args.length?String(args[i]):match);
  const locale=cfg.locale||'it-IT';
  const summary=panel.querySelector('#eswebp-live-summary'), stamp=panel.querySelector('#eswebp-live-update');
  const fmt=new Intl.NumberFormat(locale), pctFmt=new Intl.NumberFormat(locale,{maximumFractionDigits:1});
  const n=x=>Math.max(0,Number(x)||0), text=(el,value)=>{if(el && el.textContent!==value)el.textContent=value;};
  const cards={}; for(const key of ['scan','ocr','conversion'])cards[key]=panel.querySelector('[data-phase="'+key+'"]');
  const samples={};
  function duration(seconds){
    const mins=Math.max(1,Math.ceil(seconds/60));
    if(mins<60)return mins===1?(t('meno di 2 min')):mins+' min';
    const hours=Math.floor(mins/60), rest=mins%60;
    if(hours<24)return hours+' h'+(rest?' '+rest+' min':'');
    return t('{0} giorni circa',Math.ceil(hours/24));
  }
  // Estimate only when the denominator is stable and real advancement was observed.
  // Never extrapolate during the initial expanding directory scan or a paused process.
  function estimate(key,done,total,enabled,generation){
    const now=Date.now(), prior=samples[key];
    if(!enabled || total<=done || total<=0){
      delete samples[key];return '';
    }
    if(!prior || prior.total!==total || prior.generation!==generation || prior.done>done){
      samples[key]={total,done,at:now,rate:0,lastProgress:now,generation};return (t('Tempo residuo: stima in preparazione'));
    }
    if(done>prior.done && now>prior.at){
      const rate=(done-prior.done)/((now-prior.at)/1000);
      prior.rate=prior.rate?prior.rate*.5+rate*.5:rate;
      prior.done=done;prior.at=now;prior.lastProgress=now;
    }
    if(!prior.rate || now-prior.lastProgress>150000)return (t('Tempo residuo: stima non ancora affidabile'));
    return (t('Tempo residuo stimato:')+' ')+duration((total-done)/prior.rate);
  }
  function card(key,{state,kind,done,total,indeterminate=false,count,detail,eta='',complete=false}){
    const el=cards[key], bar=el.querySelector('progress');
    el.dataset.kind=kind;
    text(el.querySelector('[data-state]'),state);
    const pct=complete?100:total>0?Math.min(100,done/total*100):0;
    if(indeterminate)bar.removeAttribute('value');
    else bar.value=pct;
    text(el.querySelector('[data-count]'),count+(indeterminate?'':' · '+pctFmt.format(pct)+'%'));
    text(el.querySelector('[data-detail]'),detail);
    text(el.querySelector('[data-eta]'),eta);
  }
  let renderedRevision=-1;
  function render(data){
    if(data.workflow&&data.workflow.revision<renderedRevision)return;
    if(data.workflow)renderedRevision=data.workflow.revision;
    const c=data.counts,s=data.scan,w=data.worker, flow=data.workflow||{mode:'automatic',phase:'done',scan_allowed:!w.paused,ocr_allowed:!w.paused,conversion_allowed:!w.paused};
    const total=n(c.total), analyzed=n(c.analyzed), failed=n(c.failed), ocrDone=Math.min(total,analyzed+failed);
    const ocrLeft=Math.max(0,total-ocrDone), ocrActive=Math.min(ocrLeft,n(c.ocr_active));
    const converted=n(c.converted), native=n(c.native), skipped=n(c.skipped), errors=n(c.errors);
    const conversionDone=Math.min(total,converted+native+skipped+errors), pending=n(c.pending), running=Math.min(pending,n(w.converting));
    const blocked=w.paused||!w.available, stale=w.last_age===null||w.last_age>150;
    const queued=n(s.queued), dirDone=n(s.done), scanTotal=queued+dirDone, scanDone=!s.active&&s.finished&&!flow.scan_requested;
    const scanKind=s.active?(blocked||!flow.scan_allowed?'paused':w.phase==='scan'?'active':'waiting'):scanDone?'done':'waiting';
    const scanState=s.active?(w.paused?(t('Sospesa')):!flow.scan_allowed?t('Fase non selezionata'):!w.available?(t('Limiti server')):w.phase==='scan'?(t('In corso')):(t('In attesa del ciclo'))):scanDone?(t('Completata')):flow.scan_requested?t('In attesa del ciclo'):(t('Non avviata'));
    card('scan',{state:scanState,kind:scanKind,done:dirDone,total:scanTotal,complete:scanDone,
      indeterminate:s.active&&!s.tracked,
      count:scanDone&&!s.tracked?(t('Scansione conclusa')):s.active&&!s.tracked?fmt.format(queued)+(' '+t('directory in coda')):fmt.format(dirDone)+' / '+fmt.format(scanTotal)+(' '+t('directory')),
      detail:s.active?fmt.format(queued)+(' '+t('in coda · Il totale cresce durante la scoperta.')):scanDone?(t('Nessuna directory in coda.')):(t('In attesa della prima scansione.')),
      eta:s.active?(s.partial?(t('Conteggio parziale (scansione precedente all’aggiornamento).')):(estimate('scan',dirDone,scanTotal,s.tracked&&!blocked&&flow.scan_allowed&&!stale,s.generation)||(t('Avanzamento provvisorio sulle directory già note.'))).replace((t('Tempo residuo stimato:')),(t('Tempo stimato (directory note):')))):'',
    });
    const ocrComplete=scanDone&&ocrLeft===0;
    let ocrState=ocrComplete?(failed?(t('Conclusa con errori OCR')):(t('Completata'))):w.paused?t('Sospesa'):flow.mode==='all'&&flow.phase==='scan'?t('In attesa della scansione'):!flow.ocr_allowed?t('Fase non selezionata'):!data.languages?(t('Lingue non selezionate')):ocrActive?(t('Analisi assegnate')):ocrLeft?(t('In attesa / sospesa')):(t('In attesa della scansione'));
    card('ocr',{state:ocrState,kind:ocrComplete?(failed?'warning':'done'):ocrActive?'active':'waiting',done:ocrDone,total,
      complete:ocrComplete,count:fmt.format(ocrDone)+' / '+fmt.format(total)+(' '+t('immagini')),
      detail:fmt.format(analyzed)+' '+t('riuscite')+' · '+fmt.format(failed)+' '+t('fallite')+' · '+fmt.format(Math.max(0,ocrLeft-ocrActive))+(' '+t('in attesa'))+(ocrActive?' · '+fmt.format(ocrActive)+(' '+t('assegnate')):''),
      eta:estimate('ocr',ocrDone,total,scanDone&&flow.ocr_allowed&&ocrActive>0,s.generation)||(ocrLeft?(t('Avvia o riprendi OCR in Conversione massiva.')):''),
    });
    const convComplete=scanDone&&pending===0&&conversionDone===total&&(flow.mode!=='all'||ocrComplete);
    const convState=convComplete?(errors?(t('Conclusa con errori')):(t('Completata'))):w.paused?(t('Sospesa')):flow.mode==='all'&&flow.phase==='scan'?t('In attesa della scansione'):flow.mode==='all'&&flow.phase==='ocr'?t('In attesa dell’OCR'):!flow.conversion_allowed?t('Fase non selezionata'):!w.available?(t('Limiti server')):running?(t('In corso')):pending?(t('In attesa del ciclo')):(t('In attesa della scansione'));
    card('conversion',{state:convState,kind:convComplete?(errors?'warning':'done'):blocked||!flow.conversion_allowed?'paused':running?'active':'waiting',
      done:conversionDone,total,complete:convComplete,count:fmt.format(conversionDone)+' / '+fmt.format(total)+(' '+t('immagini')),
      detail:fmt.format(converted)+' '+t('convertite')+' · '+fmt.format(native)+' '+t('già WebP')+' · '+fmt.format(skipped)+' '+t('scartate')+' · '+fmt.format(errors)+' '+t('errori')+' · '+fmt.format(Math.max(0,pending-running))+(' '+t('in coda'))+(running?' · '+fmt.format(running)+(' '+t('in lavorazione')):''),
      eta:estimate('conversion',conversionDone,total,scanDone&&!blocked&&flow.conversion_allowed&&!stale&&pending>0,s.generation)||(pending?(t('Tempo residuo: in attesa di dati sufficienti.')):''),
    });
    let headline,kind;
    if(w.paused){
      headline=t('Elaborazione sospesa. I risultati e le code sono conservati.');kind='paused';
    }else if(scanDone&&convComplete&&ocrComplete){
      const restored=flow.mode==='automatic'&&flow.last_all&&flow.last_all.auto_revision===flow.revision;
      headline=restored?(errors||failed?t('Elabora tutto concluso con errori. Modalità automatica ripristinata; controlla la diagnostica.'):t('Elabora tutto completato. Modalità automatica ripristinata.')):(errors||failed?t('Scansione, OCR e conversione conclusi — verificare gli errori.'):t('Scansione, OCR e conversione completati.'));
      kind=errors||failed?'warning':'done';
    }else if(flow.mode==='all'){
      if(flow.phase==='scan'){headline=t('Elabora tutto: scansione prima di OCR e conversione.');kind='active';}
      else if(flow.phase==='ocr'){headline=t('Elabora tutto: analisi OCR prima della conversione.');kind='active';}
      else {headline=t('Elabora tutto: conversione WebP dopo la scansione e l’OCR.');kind='active';}
      if(!w.available&&flow.phase!=='ocr'){headline+=' '+t('Limiti server');kind='warning';}
      if(flow.phase==='ocr'&&!data.languages){headline+=' '+t('Lingue non selezionate');kind='warning';}
    }else if(flow.mode==='scan'){
      headline=s.active?t('Solo scansione: OCR e conversione non avviati.'):t('Scansione conclusa. Avvia OCR o conversione.');kind=s.active?'active':'waiting';
    }else if(flow.mode==='ocr'){
      headline=ocrLeft?t('Solo OCR: la conversione attende un comando.'):t('OCR concluso per il catalogo attuale. Avvia la conversione.');kind='waiting';
    }else if(flow.mode==='convert'){
      headline=pending?t('Solo conversione: elaborazione della coda attuale.'):t('Coda attuale conclusa. Scansione e OCR sono separati.');kind=pending?'active':'waiting';
    }else if(scanDone&&convComplete){
      headline=t('Scansione e conversione completate. OCR ancora da completare.');kind='waiting';
    }else if(!w.available){
      headline=scanDone?t('Conversione in attesa: limiti di carico o spazio disco.'):t('Scansione e conversione in attesa: limiti di carico o spazio disco.');kind='warning';
    }else if(s.active){headline=t('Scansione in corso — potrebbero essere individuate altre immagini.');kind='active';}
    else{headline=t('Elaborazione non ancora terminata.');kind='waiting';}
    summary.dataset.kind=kind;text(summary,headline);
    text(panel.querySelector('#eswebp-live-worker'),(t('Ultimo ciclo:')+' ')+w.last_label+' · '+(running?(t('Conversione di un file in corso')):w.phase==='scan'?(t('Worker di scansione attivo')):(t('Nessun file in conversione in questo istante')))+(w.cron_disabled?(' · '+t('WP-Cron disabilitato')):'')+(!blocked&&stale&&((s.active&&flow.scan_allowed)||(pending&&flow.conversion_allowed))?(' · '+t('Nessun ciclo recente: controlla il cron.')):''));
    text(panel.querySelector('#eswebp-live-note'),(s.active?(t('Le percentuali OCR e conversione riguardano solo le immagini individuate finora.')+' '):'')+(t('L’OCR richiede la schermata Conversione massiva aperta; le analisi assegnate possono restare riservate fino alla scadenza in caso di chiusura del browser. Gli errori e le immagini scartate contano come esiti del tentativo, non come conversioni riuscite.')));
    for(const el of document.querySelectorAll('[data-eswebp-stat]')){
      const key=el.dataset.eswebpStat;text(el,key==='saved_label'?data.saved_label:fmt.format(n(c[key])));
    }
    window.dispatchEvent(new CustomEvent('eswebp:progress',{detail:data}));
  }
  window.addEventListener('eswebp:workflow-update',e=>{if(e.detail)render(e.detail);});
  let timer=null, busy=false, stopped=false;
  async function poll(){
    if(stopped||busy||document.hidden)return;
    busy=true;
    const ctl=new AbortController(), timeout=setTimeout(()=>ctl.abort(),8000);
    try{
      const body=new URLSearchParams({action:'eswebp_v2',cmd:'progress',nonce:cfg.nonce});
      const response=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',cache:'no-store',body,signal:ctl.signal});
      if(response.status===403){stopped=true;text(stamp,(t('Sessione scaduta: ricarica la pagina.')));return;}
      const json=await response.json();if(!response.ok||!json.success)throw Error((t('Stato non disponibile')));
      render(json.data);
      text(stamp,t('Aggiornato alle {0} · ogni 10 s',new Date().toLocaleTimeString(locale,{hour12:false})));
    }catch(_){text(stamp,(t('Aggiornamento non riuscito — ultimo stato disponibile.')));}
    finally{clearTimeout(timeout);busy=false;}
  }
  try{render(JSON.parse(panel.dataset.eswebpProgress));}catch(_){}
  timer=setInterval(poll,10000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)void poll();});
  window.addEventListener('pagehide',()=>{clearInterval(timer);timer=null;});
  window.addEventListener('pageshow',e=>{if(e.persisted&&!timer){timer=setInterval(poll,10000);void poll();}});
})();
