import {createWorker} from 'tesseract.js';
import path from 'node:path';
let fail=false;
for(const [lang,expected] of [['eng','industrial image optimizer'],['ita','leggibile']]){
 const worker=await createWorker(lang,1,{
   corePath:path.resolve('work/eservice-webp-optimizer/assets/vendor/tesseract-core-lstm.wasm.js'),
   langPath:path.resolve('qa/models'),gzip:false,cacheMethod:'none'
 });
 try {
 const r=await worker.recognize(path.resolve('qa/'+lang+'.png'));
 const pass=r.data.text.toLowerCase().includes(expected);
 console.log(lang,JSON.stringify(r.data.text),r.data.confidence,pass?'PASS':'FAIL');fail ||= !pass;
 if(lang==='eng'){const blank=await worker.recognize(path.resolve('qa/no-text.png'));console.log('no-text',JSON.stringify(blank.data.text),blank.data.text.trim()===''?'PASS':'FAIL');fail ||= blank.data.text.trim()!=='';}
 }finally{await worker.terminate();}
}
process.exit(fail?1:0);
