import { PHP } from '@php-wasm/universal';
import { loadNodeRuntime } from '@php-wasm/node';
import fs from 'node:fs';
import path from 'node:path';
const root=path.resolve('work/eservice-webp-optimizer');
const files=fs.readdirSync(root,{recursive:true}).filter(x=>x.endsWith('.php'));
for (const version of ['7.4','8.3']) {
 const php=new PHP(await loadNodeRuntime(version,{emscriptenOptions:{processId:version==='7.4'?74:83}}));
 let failed=0;
 for(const f of files) {
  const b=Buffer.from(fs.readFileSync(path.join(root,f))).toString('base64');
  const res=await php.run({code:`<?php try { token_get_all(base64_decode('${b}'),TOKEN_PARSE); echo 'PASS'; } catch (Throwable $e) { echo 'FAIL: '.$e->getMessage(); }`});
  if(res.text!=='PASS')failed++;
  console.log(version,f,res.text);
 }
 if(failed)process.exitCode=1;
}

process.exit(process.exitCode||0);
