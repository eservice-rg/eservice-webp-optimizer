/* e-Service WebP: browser-only Tesseract.js / WASM OCR. No remote image processing. */
(() => {
  'use strict';
  const cfg = window.ESWebPAdmin;
  if (!cfg) return;
  const t=(source,...args)=>(cfg.strings?.[source]??source).replace(/\{(\d+)\}/g,(match,i)=>i<args.length?String(args[i]):match);
  const $ = id => document.getElementById(id);
  const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
  const banner = (el,msg) => {if(el)el.textContent=msg;};
  async function request(cmd, data={}, binary=false, signal) {
    const body = new URLSearchParams({action:'eswebp_v2',nonce:cfg.nonce,cmd,...data});
    const response = await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',cache:'no-store',body,signal});
    if (binary && response.ok && !response.headers.get('content-type')?.includes('json')) return response.blob();
    let result;
    try {result=await response.json();} catch (_) {throw new Error(t('Risposta server non valida (HTTP {0}).',response.status));}
    if (!response.ok || !result.success) {
      const error = new Error(result.data?.message || (t('Richiesta non riuscita.')));
      error.status=response.status;throw error;
    }
    return result.data;
  }
  async function retry(cmd,data,signal,binary=false) {
    for(let i=0;;i++) {
      try {return await request(cmd,data,binary,signal);}
      catch(e) {if(e.status!==409||i>=5||signal?.aborted)throw e;await pause(500*(i+1));}
    }
  }
  const boxes = () => [...document.querySelectorAll('input[name="langs[]"]')];
  $('eswebp-lang-search')?.addEventListener('input',e=>{
    const term=e.target.value.toLocaleLowerCase();
    for(const box of boxes())box.closest('label').hidden=!(box.closest('label').textContent+' '+(box.dataset.modelSearch||'')).toLocaleLowerCase().includes(term);
  });
  $('eswebp-lang-all')?.addEventListener('click',()=>boxes().forEach(x=>x.checked=true));
  $('eswebp-lang-none')?.addEventListener('click',()=>boxes().forEach(x=>x.checked=false));
  $('eswebp-lang-suggest')?.addEventListener('click',()=>boxes().forEach(x=>x.checked=x.dataset.suggested==='1'));
  $('eswebp-select-page')?.addEventListener('change',e=>document.querySelectorAll('input[name="ids[]"]').forEach(x=>x.checked=e.target.checked));
  const dl=$('eswebp-model-download'), del=$('eswebp-model-delete'), modelStatus=$('eswebp-model-status');
  if(dl)dl.addEventListener('click',async()=>{
    dl.disabled=true;del.disabled=true;
    try {
      if(!cfg.langs.length) throw Error((t('Salva almeno una lingua.')));
      for(let i=0;i<cfg.langs.length;i++) {
        banner(modelStatus,t('Modello {0}/{1} — {2}',i+1,cfg.langs.length,cfg.langs[i]));
        await request('download',{lang:cfg.langs[i]});
      }
      banner(modelStatus,(t('Download completato. Ricarica la pagina per aggiornare lo stato.')));
    }catch(e){banner(modelStatus,e.message);}finally{dl.disabled=!cfg.remoteConsent;del.disabled=false;}
  });
  if(del)del.addEventListener('click',async()=>{
    if(!window.confirm((t('Eliminare i modelli OCR scaricati? I risultati restano salvati.'))))return;
    dl.disabled=true;del.disabled=true;
    try {const result=await request('delete_models');banner(modelStatus,t('{0} modelli rimossi. Ricarica la pagina.',result.removed));}
    catch(e){banner(modelStatus,e.message);}finally{dl.disabled=!cfg.remoteConsent;del.disabled=false;}
  });
  const operations=$('eswebp-operations'), status=$('eswebp-ocr-status'), progress=$('eswebp-progress');
  if(!operations)return;
  const workflowStatus=$('eswebp-workflow-status'), modeLabel=$('eswebp-workflow-mode');
  const controls=[...operations.querySelectorAll('[data-eswebp-op]')];
  let controller=null, worker=null, leased=null, commandBusy=false, snapshot=null;
  const names={automatic:'Automatica',scan:'Solo scansione',ocr:'Solo OCR',convert:'Solo conversione',all:'Elabora tutto'};
  function syncControls(){
    for(const button of controls){
      const op=button.dataset.eswebpOp;
      button.disabled=commandBusy||!!controller&&op!=='pause'||op==='pause'&&!!snapshot?.workflow?.paused;
    }
  }
  function returned(w,revision){
    return w.mode==='automatic'&&!w.paused&&w.last_all&&w.last_all.auto_revision===w.revision&&(revision===undefined||w.last_all.revision===revision);
  }
  function finishMessage(w){
    return t(w.last_all.errors||w.last_all.failed?'Elabora tutto concluso con errori. Modalità automatica ripristinata; controlla la diagnostica.':'Elabora tutto completato. Modalità automatica ripristinata.');
  }
  function update(data){
    if(!data?.workflow||(snapshot?.workflow&&data.workflow.revision<snapshot.workflow.revision))return;
    snapshot=data;
    modeLabel.textContent=t(names[data.workflow.mode]||'Automatica')+(data.workflow.paused?' — '+t('Sospesa'):'');
    for(const button of controls){
      const active=button.dataset.eswebpOp===data.workflow.mode;
      if(['scan','ocr','convert','all','automatic'].includes(button.dataset.eswebpOp))button.setAttribute('aria-pressed',String(active));
    }
    const last=$('eswebp-workflow-last'), history=data.workflow.last_all;
    if(last){last.hidden=!history;if(history)last.textContent=t('Ultimo Elabora tutto: {0} · {1} immagini · {2} scarti · {3} errori conversione · {4} OCR falliti.',history.date_label,history.total,history.skipped,history.errors,history.failed);}
    if(!controller&&!commandBusy)banner(workflowStatus,data.workflow.paused?t('Elaborazione sospesa. Premi Riprendi modalità corrente.'):
      returned(data.workflow)&&data.workflow.phase==='done'?finishMessage(data.workflow):
      data.workflow.phase==='done'?t('Nessuna attività in attesa per la modalità corrente.'):
      data.workflow.phase==='ocr'?t('OCR in attesa del browser. Premi Riprendi modalità corrente.'):t('I cicli server possono proseguire tramite WP-Cron.'));
    syncControls();
  }
  window.addEventListener('eswebp:progress',e=>update(e.detail));
  try{update(JSON.parse(document.querySelector('[data-eswebp-progress]').dataset.eswebpProgress));}catch(_){}
  function show(data){
    update(data);
    window.dispatchEvent(new CustomEvent('eswebp:workflow-update',{detail:data}));
  }
  const checked = async(promise, signal, ms) => {
    let timer, abort;
    try {
      return await Promise.race([promise,new Promise((_,reject)=>{
        timer=setTimeout(()=>reject(new Error((t('Tempo OCR esaurito.')))),ms);
        abort=()=>reject(new DOMException((t('OCR sospeso')),'AbortError'));
        signal.addEventListener('abort',abort,{once:true});if(signal.aborted)abort();
      })]);
    }finally{clearTimeout(timer);signal.removeEventListener('abort',abort);}
  };
  async function terminate() {
    const w=worker;worker=null;if(w)try{await w.terminate();}catch(_){}
  }
  async function openWorker(lang,signal) {
    banner(status,t('Preparazione modello {0}…',lang));
    // Preflight on the same-origin server gives a clear consent/integrity error before starting WASM.
    // Cache hits use the verified local file; absent models require the server-side opt-in.
    await retry('download',{lang},signal);
    // Tesseract.js 6.0.1 accepts a language code, not a byte-array language object during Init.
    // The worker requests the verified stream from the authenticated, same-origin AJAX endpoint.
    const languagePath = new URL(cfg.ajax,location.href);
    languagePath.searchParams.set('action','eswebp_model');
    languagePath.searchParams.set('nonce',cfg.nonce);
    const langPath = languagePath.href+'&file=';
    let rejectWorker;
    const initFailure = new Promise((_,reject)=>{rejectWorker=reject;});
    const opening=Tesseract.createWorker(lang,1,{
      workerPath:cfg.vendor+'worker.min.js',
      corePath:cfg.vendor,
      langPath,
      workerBlobURL:false,cacheMethod:'none',gzip:false,
      logger:m=>{if(progress&&Number.isFinite(m.progress))progress.value=m.progress;},
      errorHandler:e=>rejectWorker(new Error(String(e).slice(0,200)))
    });
    let accepted=false;
    // If initialization times out, dispose any worker that later finishes.
    opening.then(w=>{if(!accepted&&signal.aborted)w.terminate();}).catch(()=>{});
    try {worker=await checked(Promise.race([opening,initFailure]),signal,150000);accepted=true;}
    catch(e){opening.then(w=>w.terminate()).catch(()=>{});throw e;}
    await worker.setParameters({tessedit_pageseg_mode:Tesseract.PSM.SPARSE_TEXT});
  }
  async function resize(blob) {
    const bitmap=await createImageBitmap(blob);
    try {
      const ratio=Math.min(1,cfg.maxSide/Math.max(bitmap.width,bitmap.height));
      const canvas=document.createElement('canvas');
      canvas.width=Math.max(1,Math.round(bitmap.width*ratio));canvas.height=Math.max(1,Math.round(bitmap.height*ratio));
      const ctx=canvas.getContext('2d',{alpha:false});
      if(!ctx)throw Error((t('Canvas non disponibile.')));
      ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);ctx.drawImage(bitmap,0,0,canvas.width,canvas.height);
      const result=await new Promise((resolve,reject)=>canvas.toBlob(x=>x?resolve(x):reject(Error((t('Immagine non leggibile.')))),'image/png'));
      canvas.width=canvas.height=1;
      return result;
    }finally{bitmap.close();}
  }
  async function runOCR(signal,revision) {
    let count=0;
    try {
      if(!window.Tesseract||!window.WebAssembly||!window.Worker||!window.createImageBitmap)throw Error(t('Motore OCR non disponibile o integrità non valida. Usa un browser recente.'));
      if(!cfg.langs.length)throw Error(t('Seleziona almeno una lingua in Impostazioni OCR.'));
      for(const lang of cfg.langs) {
        if(signal.aborted)break;
        let batch=0;
        for(;;) {
          if(signal.aborted)break;
          // Do not abort a claim between server reservation and receipt; release it on a user pause.
          const task=await retry('claim',{lang,revision:String(revision)},undefined);
          if(task.done)break;if(task.retry)continue;
          leased={id:task.id,lease:task.lease,lang};
          if(signal.aborted)break;
          if(!worker||batch>=25){await terminate();await openWorker(lang,signal);batch=0;}
          banner(status,t('{0} — {1} · {2} analisi salvate',lang,task.name,count));
          let result;
          try {
            const source=await request('image',leased,true,signal);
            const img=await checked(resize(source),signal,30000);
            const ocr=await checked(worker.recognize(img),signal,120000);
            result={text:String(ocr.data.text||'').slice(0,10000),confidence:String(ocr.data.confidence||0),failed:'0'};
          }catch(e){
            if(signal.aborted)throw e;
            result={text:'',confidence:'0',failed:'1'};
            await terminate();
          }
          await retry('result',{...leased,...result},signal);
          leased=null;count++;batch++;if(progress)progress.value=1;
          await pause(40);
        }
        await terminate();
      }
      if(!signal.aborted)banner(status,t('Passaggio OCR completato: {0} analisi salvate.',count));
      return count;
    }finally{
      if(leased){try{await retry('release',leased,undefined);}catch(_){}leased=null;}
      await terminate();
    }
  }
  async function runWorkflow(initial){
    if(controller)return;
    const c=new AbortController(), {signal}=c;controller=c;syncControls();
    const revision=initial.workflow.revision;
    const mode=initial.workflow.mode;
    let data=initial;
    try{
      while(!signal.aborted){
        const w=data.workflow;
        if(mode==='all'&&returned(w,revision)){banner(workflowStatus,finishMessage(w));break;}
        if(w.revision!==revision||w.mode!==mode||w.paused){
          banner(workflowStatus,t('Modalità modificata o sospesa. Premi Riprendi modalità corrente.'));break;
        }
        if(w.phase==='done'){
          // The server owns the transition, even when OCR finishes with no conversion jobs.
          if(mode==='all'){data=await retry('cycle',{},signal);show(data);if(data.workflow.mode==='all')await pause(1500);continue;}
          banner(workflowStatus,t('Fase selezionata conclusa per il catalogo attuale.'));
          break;
        }
        if(w.phase==='ocr'){
          if(!data.languages)throw Error(t('Seleziona almeno una lingua in Impostazioni OCR.'));
          banner(workflowStatus,t('Analisi OCR in corso — mantieni aperta questa pagina.'));
          try {await runOCR(signal,revision);}
          catch(e){
            if(signal.aborted)throw e;
            // A concurrent scan request in all mode legitimately returns the workflow to scan.
            const fresh=await retry('progress',{},signal);
            if((mode==='all'&&returned(fresh.workflow,revision))||(fresh.workflow.revision===revision&&fresh.workflow.mode==='all'&&fresh.workflow.phase==='scan')){data=fresh;show(data);continue;}
            throw e;
          }
          if(signal.aborted)break;
          data=await retry('progress',{},signal);show(data);
          if(data.workflow.phase==='ocr'){
            banner(workflowStatus,t('Restano analisi in attesa o assegnate. Nuovo controllo tra pochi secondi.'));
            await pause(5000);
            data=await retry('progress',{},signal);show(data);
          }
          continue;
        }
        if(w.phase==='scan'||w.phase==='convert'){
          banner(workflowStatus,w.phase==='scan'?t('Scansione in corso — cicli limitati dal server.'):t('Conversione in corso — cicli limitati dal server.'));
          if(data.worker.available){
            data=await retry('cycle',{},signal);show(data);
          }else{
            banner(workflowStatus,t('Limiti del server: attendo prima del prossimo ciclo.'));
          }
          if(data.workflow.phase==='done'||data.workflow.phase==='ocr')continue;
          // Do not monopolize shared-hosting resources. Cron and manual cycles share the same lock.
          await pause(data.worker.available?4000:10000);
          if(signal.aborted)break;
          data=await retry('progress',{},signal);show(data);
        }else break;
      }
    }catch(e){if(!signal.aborted)banner(workflowStatus,t('{0} — puoi riprendere.',e.message));}
    finally{
      if(signal.aborted&&status.textContent)banner(status,t('OCR sospeso. I risultati salvati restano disponibili.'));
      controller=null;syncControls();
    }
  }
  async function operate(op){
    if(commandBusy||(controller&&op!=='pause'))return;
    if(op==='retry'&&!window.confirm(t('Riaccodare tutte le conversioni? I risultati OCR e manuali restano salvati.')))return;
    commandBusy=true;syncControls();
    if(op==='pause'&&controller){controller.abort();void terminate();}
    if(op!=='cycle')banner(status,'');
    banner(workflowStatus,t('Operazione in corso…'));
    let next;
    try{
      const data=await retry(op==='cycle'?'cycle':'workflow',op==='cycle'?{}:{op},undefined);
      show(data);
      if(op==='pause')banner(workflowStatus,t('Elaborazione sospesa. Premi Riprendi modalità corrente.'));
      else if(op==='cycle')banner(workflowStatus,t('Ciclo richiesto. Verifica le barre.'));
      else if(op==='retry')banner(workflowStatus,t('Conversioni riaccodate. Avvia la fase desiderata o riprendi la modalità corrente.'));
      else next=data;
    }catch(e){banner(workflowStatus,t('{0} — puoi riprendere.',e.message));}
    finally{commandBusy=false;syncControls();}
    if(next)void runWorkflow(next);
  }
  for(const button of controls)button.addEventListener('click',()=>{void operate(button.dataset.eswebpOp);});
  window.addEventListener('pagehide',()=>{if(controller)controller.abort();void terminate();});
})();
