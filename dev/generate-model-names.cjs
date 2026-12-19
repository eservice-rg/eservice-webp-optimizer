const fs=require('fs');
const models=JSON.parse(fs.readFileSync('eservice-webp-optimizer/assets/models.json')).models;
const names=new Intl.DisplayNames(['it'],{type:'language',fallback:'none'});
const special={
 aze_cyrl:'Azero (cirillico)',chi_sim:'Cinese (semplificato)',chi_sim_vert:'Cinese (semplificato, verticale)',chi_tra:'Cinese (tradizionale)',chi_tra_vert:'Cinese (tradizionale, verticale)',
 deu_latf:'Tedesco (Fraktur)',enm:'Inglese medio',frk:'Francone / Fraktur',frm:'Francese medio',grc:'Greco antico',ita_old:'Italiano (storico)',jpn_vert:'Giapponese (verticale)',kat_old:'Georgiano (storico)',kmr:'Curdo (kurmanji)',kor_vert:'Coreano (verticale)',spa_old:'Spagnolo (storico)',srp_latn:'Serbo (latino)',uzb_cyrl:'Uzbeco (cirillico)',
 ceb:'Cebuano',chr:'Cherokee',fil:'Filippino',syr:'Siriaco',
};
const scripts={Arabic:'araba',Armenian:'armena',Bengali:'bengalese',Canadian_Aboriginal:'sillabica aborigena canadese',Cherokee:'cherokee',Cyrillic:'cirillica',Devanagari:'devanagari',Ethiopic:'etiopica',Fraktur:'Fraktur',Georgian:'georgiana',Greek:'greca',Gujarati:'gujarati',Gurmukhi:'gurmukhi',HanS:'cinese semplificata',HanS_vert:'cinese semplificata (verticale)',HanT:'cinese tradizionale',HanT_vert:'cinese tradizionale (verticale)',Hangul:'hangul',Hangul_vert:'hangul (verticale)',Hebrew:'ebraica',Japanese:'giapponese',Japanese_vert:'giapponese (verticale)',Kannada:'kannada',Khmer:'khmer',Lao:'laotiana',Latin:'latina',Malayalam:'malayalam',Myanmar:'birmana',Oriya:'odia',Sinhala:'singalese',Syriac:'siriaca',Tamil:'tamil',Telugu:'telugu',Thaana:'thaana',Thai:'thailandese',Tibetan:'tibetana',Vietnamese:'vietnamita'};
let out={};
for(const [code,m] of Object.entries(models)) {
 let translated=special[code];
 if(code.startsWith('script_'))translated='Scrittura: '+scripts[code.slice(7)];
 if(!translated) {try{translated=names.of(m.locale||code);}catch{}}
 if(!translated){console.warn('Missing',code,m.name);translated=m.name;}
 out[code]=translated[0].toLocaleUpperCase('it')+translated.slice(1);
}
fs.writeFileSync('eservice-webp-optimizer/languages/models-it.json',JSON.stringify(out,null,2)+'\n');
console.log(Object.keys(out).length,'OCR language names');
