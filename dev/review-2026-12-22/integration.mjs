import { loadNodeRuntime } from '@php-wasm/node';
import { bootWordPressAndRequestHandler } from '@wp-playground/wordpress';
import fs from 'node:fs';
import path from 'node:path';
let pid=100;
const root=path.resolve('work/eservice-webp-optimizer');
const plugin='/wordpress/wp-content/plugins/eservice-webp-optimizer';
for(const [wp,phpv] of [['69','8.3'],['62','7.4']]){
 console.log('BOOT',wp,phpv);
 try{
 const handler=await bootWordPressAndRequestHandler({
  createPhpRuntime:()=>loadNodeRuntime(phpv,{emscriptenOptions:{processId:pid++}}),
  siteUrl:'https://example.test',phpVersion:phpv,
  wordPressZip:new File([fs.readFileSync('qa/wp'+wp+'.zip')],'wordpress.zip'),
  sqliteIntegrationPluginZip:new File([fs.readFileSync('qa/sqlite.zip')],'sqlite.zip'),
  onProgress:console.log,
  constants:{WP_DEBUG:true,WP_DEBUG_DISPLAY:true,DISABLE_WP_CRON:true},
 });
 const php=await handler.getPrimaryPhp();
 php.mkdir(plugin);
 for(const name of fs.readdirSync(root,{recursive:true})){
  const rel=path.join(root,name),dest=plugin+'/'+name;
  if(fs.statSync(rel).isDirectory())php.mkdir(dest);else php.writeFile(dest,fs.readFileSync(rel));
 }
 const result=await php.run({code:fs.readFileSync('qa/integration.php','utf8')});
 console.log(result.text,result.errors);
 if(!result.text.includes('INTEGRATION PASS')||result.errors)process.exitCode=1;
 }catch(e){console.error(e);process.exitCode=1;}
}
process.exit(process.exitCode||0);
