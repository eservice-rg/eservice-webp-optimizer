import { PHP } from '@php-wasm/universal';
import { loadNodeRuntime } from '@php-wasm/node';
import fs from 'node:fs';
import path from 'node:path';
let failed=false;
for(const version of ['7.4','8.3']){
 const php=new PHP(await loadNodeRuntime(version,{emscriptenOptions:{processId:version==='7.4'?74:83}}));
 const root=path.resolve('work/eservice-webp-optimizer');
 php.mkdir('/plugin');
 for(const dir of ['includes','assets','assets/vendor'])php.mkdir('/plugin/'+dir);
 for(const f of ['includes/frontend.php','includes/models.php','assets/models.json','assets/vendor-integrity.json',...fs.readdirSync(root+'/assets/vendor').map(x=>'assets/vendor/'+x)])php.writeFile('/plugin/'+f,fs.readFileSync(root+'/'+f));
 try {const res=await php.run({code:fs.readFileSync('qa/hooks-test.php','utf8')});console.log(version,res.text,res.errors);if(!res.text.includes('PASS revocation recognized'))failed=true;}catch(e){console.error(version,e);failed=true;}
}
process.exit(failed?1:0);
