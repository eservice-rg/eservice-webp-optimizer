# 2.0.0 — pacchetto di revisione WordPress.org

- Revisione del 22 dicembre 2026: filtro template nativo di WordPress 6.9+, filtri circoscritti nelle versioni precedenti, inizializzazione runtime separata e streaming binario senza cancellare i buffer di altri componenti. Documentazione di compatibilità aggiornata in entrambe le lingue.

- Revisione privacy (20 dicembre 2026): consenso esplicito e revocabile, disattivato per default, per download esterni dei soli modelli OCR selezionati mancanti; nessun invio di immagini o risultati, cache locale utilizzabile offline. Disclosure e guida bilingue aggiornate.

- Metadati e readme allineati al repository; licenza GPL-3.0-or-later confermata.
- Query parametrizzate con identificatori `%i`, escaping e validazione degli input.
- Conservate le funzionalità della rc.6, incluse guide bilingui e ritorno automatico.

# Changelog

## 2.0.0-rc.6 — 18 dicembre 2026
- Elabora tutto ripristina automaticamente la modalità Automatica a conclusione effettiva delle tre fasi; transizione server sotto lock, non dipendente dal browser.
- Riepilogo persistente dell’ultimo Elabora tutto, con data e contatori degli esiti; avviso distinto in caso di errori. Nessun reset di risultati, classi o cache.
- La conversione automatica dei nuovi allegati riprende senza attendere OCR, con qualità prudente per immagini non classificate.
- Manuale bilingue aggiornato (12 capitoli, 158 spiegazioni per lingua), screenshot aggiornati.

## 2.0.0-rc.5 — 18 dicembre 2026
- Conversione massiva diventa il centro operativo unico con fasi singole, Elabora tutto sequenziale, pausa/ripresa persistenti, ciclo manuale e modalità automatica.
- Gate server sotto lock: le modalità singole sospendono le altre fasi; Elabora tutto attende scansione e OCR prima della conversione. Il browser coordina l’OCR locale, WP-Cron continua le fasi server consentite.
- WebP classificazione diventa la schermata di consultazione e correzione, con accesso al centro operativo. Dashboard aggiornata per la fase e la modalità corrente.
- Manuale bilingue aggiornato (12 capitoli, 157 spiegazioni per lingua), con 20 screenshot nuovi.
- Nessun reset di schema, classi o risultati preesistenti; modalità automatica iniziale conserva il comportamento rc.4.

## 2.0.0-rc.4 — 18 dicembre 2026
- Nuovo sottomenu **Guida / User guide**, con manuale completo nella lingua dell’interfaccia: 12 capitoli e 151 voci di spiegazione per lingua.
- 20 screenshot reali (10 per lingua) di WordPress isolato con dati dimostrativi, navigabili e ingrandibili, inclusi in locale.
- Indice con collegamenti alle sezioni, ricerca testuale accent-insensitive in tempo reale, azzeramento del filtro e collegamenti alle schermate operative.
- La guida è consultabile anche con catalogo non inizializzato; accesso amministrativo, nessuna elaborazione OCR, nessun AJAX del plugin, nessun cambiamento di schema o stato.
- Restano invariati i gate di collaudo di compatibilità universale sullo staging reale.

## 2.0.0-rc.3 — 18 dicembre 2026
- Interface bilingue italiano/inglese: tutte le schermate, navigazione, progressi live, messaggi OCR, errori amministrativi e diagnostica.
- Nuovo sottomenu **Lingua / Language** con selezione automatica (lingua del sito WP italiana → italiano; ogni altra lingua → inglese), Italiano e English.
- Preferenza indipendente dal catalogo, dal tema, dalle lingue OCR e dalla lingua dell'utente WordPress; nessuna modifica alle code o agli originali.
- Nomi italiani per tutti i 161 modelli, traduzioni dei codici di esito, formattazione numerica coerente con la lingua. Dizionari locali senza servizi esterni.
- Schema invariato. Guida rapida in inglese inclusa. Rimane il gate di collaudo di compatibilità sullo staging reale.

## 2.0.0-rc.2 — 18 dicembre 2026
- Dashboard: mantenute tutte le schede statistiche, con aggiornamento automatico e barre separate per scansione, OCR e conversione WebP; presente anche in Conversione massiva.
- Stati espliciti, conteggio directory note, file in attesa, file in lavorazione (worker e lease), WebP nativi, scarti ed errori, ultimo ciclo e avviso cron. Stime del tempo residuo soltanto con avanzamento osservato e denominatore stabile; la stima della scansione resta provvisoria.
- Nuovo endpoint amministrativo di sola lettura protetto dal nonce esistente e da manage_options; nessun avvio OCR/conversione dal monitor; polling ogni 10 secondi solo nelle relative pagine visibili.
- Schema invariato. Le scansioni già in corso proseguono senza reset, con conteggio parziale delle directory dopo l'aggiornamento.
- Non dichiarata stabile; richiedeva ulteriori test su ambienti reali.

## 2.0.0-rc.1 — 18 dicembre 2026
Release candidate funzionale della 2.0.0, non aggiornamento beta marginale.
- Recupero e mantenimento del convertitore originale beta 6, della cache-key storica degli uploads e delle opzioni/classi manuali.
- Catalogo persistente con migrazione, scansione a blocchi, code riprendibili, fingerprint SHA-256, stato e motivazione conversione, classificazione foto/testo/dubbia/fallita.
- Tesseract.js 6.0.1 con WASM locale e core 6.0.0; 161 modelli OCR/script LSTM, cache linguistica selettiva e integrità; selezione multilingue e suggerimenti WPML/Polylang.
- Coda OCR solo amministrativa, singolo worker, pausa/ripresa, persistenza per modello, protezione contro risultati scaduti e modifiche a file/configurazione. Nessuna foto a servizi esterni.
- Interfaccia unificata WebP classificazione, otto sottosezioni amministrative, statistiche e diagnostica.
- Opzioni distinte per qualità di immagini dubbie e fallite, PNG lossless oppure originale; protezione addizionale alpha e validazione delle copie.
- Supporto generico radici pubbliche tema/child/plugin, markup statico e responsive, lazy/dinamico, sfondi inline e copie CSS esterne; fallback ed esclusioni per percorsi privati.
- Nonce/ruoli, limiti input, convalida percorsi, lock, conversione atomica, cache and cleanup. Rimosso l'endpoint worker pubblico della beta e il rilevatore OCR nativo/shell che non implementavano Tesseract.js.
- Consegna test di regressione, guida, licenze e procedura rollback.
- Da completare ulteriori prove con temi e builder commerciali su ambienti reali.

## 2.0.0-beta.6 — prerequisito
Versione di base recuperata il 18 dicembre 2026. Era presente un unico file PHP. OCR da shell e TextDetector nativo non persistente, classificazione limitata agli scarti e code/adattatori separati.
