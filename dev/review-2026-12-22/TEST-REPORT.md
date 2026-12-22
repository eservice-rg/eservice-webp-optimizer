# e-Service WebP Optimizer 2.0.0 — rapporto di revisione WordPress.org
Data: 22 dicembre 2026. Autore: Davide Puzzo, e-Service.

## Pacchetto verificato
Nome: e-Service-WebP-Optimizer-2.0.0-revisione-WordPress-2026-12-22.zip
SHA-256: 63f8651e6fea61b44bce16efd0f16b2007a50c388f82b55e2c6725753ae59cca
Dimensione: 4226652 byte. 66 file, verifica ZIP senza errori.
Base: pacchetto in revisione privacy del 20 dicembre, fornito dall’autore; non riscritto da zero.

## Riscontro del revisore
- Titolarità: record TXT alla radice e-service-online.com, valore wordpressorg-merchantpure-verification, pubblicamente verificato. Richiesta di conservare nome e slug esistente; nessuna affiliazione con Google dichiarata. La verifica definitiva della titolarità e del nome resta del team WordPress.org.
- Distinzione: OCR locale multilingue, qualità prudente in presenza di testo/dubbio, classificazioni manuali prevalenti, originali preservati, senza invio di foto o testo. Nessuna pretesa di unicità assoluta.
- Buffer: sostituito ob_start nel frontend con wp_template_enhancement_output_buffer (6.9+) gestito dal core. Per 6.2–6.8 filtri the_content, widget_text_content, post_thumbnail_html e style_loader_tag. Configurazione JSON anticipata per il runtime e lookup REST di fallback. Rimossa anche la cancellazione indiscriminata dei buffer dal metodo stream; risposte già contaminate non vengono consegnate come file validi.
- Privacy OCR: conservato il consenso facoltativo e revocabile, disattivato di default; i modelli verificati restano disponibili offline. Guide e README aggiornati.

## Test eseguiti su questa revisione
| Test | Esito |
|---|---|
| Parsing PHP 7.4 e 8.3, tutti i 7 file PHP | 14/14 |
| Test PHP isolati con stub WP (2 runtime) | 32/32 |
| WordPress 6.9 / PHP 8.3.37, SQLite isolato, attivazione reale e HTML processor reale | 15/15 |
| WordPress 6.2 / PHP 7.4.33, SQLite isolato, attivazione reale e HTML processor reale | 15/15 |
| Sintassi JavaScript Node --check: admin, fallback, guide, progress, runtime | 5/5 |
| Motore WASM Tesseract locale con modelli eng e ita realmente scaricati e verificati | 3/3 |
| Plugin Check 2.2.0, controlli statici categoria plugin_repo | 27 controlli: 0 warning, 2 finding da valutare |
| Integrità del pacchetto e dei componenti OCR | PASS |

OCR: inglese “Industrial image optimizer” (confidenza 95), italiano “L’immagine è leggibile” (96), immagine uniforme senza testo (risultato vuoto). Test con Tesseract.js 6.0.1 Node, core WASM locale incluso nel plugin; non è un nuovo test browser end-to-end.
Test WP: attivazione/schema, consenso off, manifest 161, integrità libreria, rispetto buffer altrui, hook nativi/fallback, responsive srcset e sizes, idempotenza picture, lazy originale, config runtime singola e arricchimento, assenza di richiesta modello senza consenso, grant/revoke. Le copie WebP sono simulate nel test dei mapping; non è un nuovo test del decoder/encoder o dei builder commerciali. Non è stato modificato alcun sito di produzione.

## Plugin Check
I due finding OffloadedContent sono invariati rispetto all'ultima submission:
- includes/admin.php:277: hostname in testo informativo sottoposto a escaping; non è una richiesta di risorsa.
- includes/models.php:72: richiesta HTTPS di soli dati OCR .traineddata, consenso esplicito, commit fissato e hash verificato; nessun codice eseguibile remoto.
Nessuna soppressione aggiunta per questi finding; il revisore deve confermare la valutazione.

## Esiti per controllo Plugin Check

| Controllo | Errori | Avvisi |
|---|---:|---:|
| i18n_usage | 0 | 0 |
| code_obfuscation | 0 | 0 |
| plugin_content | 0 | 0 |
| file_type | 0 | 0 |
| plugin_header_fields | 0 | 0 |
| late_escaping | 0 | 0 |
| safe_redirect | 0 | 0 |
| plugin_updater | 0 | 0 |
| plugin_uninstall | 0 | 0 |
| plugin_review_phpcs | 0 | 0 |
| direct_db_queries | 0 | 0 |
| enqueued_resources | 0 | 0 |
| plugin_readme | 0 | 0 |
| localhost | 0 | 0 |
| no_unfiltered_uploads | 0 | 0 |
| trademarks | 0 | 0 |
| offloading_files | 2 | 0 |
| write_file | 0 | 0 |
| setting_sanitization | 0 | 0 |
| prefixing | 0 | 0 |
| direct_db | 0 | 0 |
| minified_files | 0 | 0 |
| direct_file_access | 0 | 0 |
| external_admin_menu_links | 0 | 0 |
| menu_image_icon | 0 | 0 |
| wp_functions_compatibility | 0 | 0 |
| react_usage | 0 | 0 |

## Limiti
Non ricollaudati in questa sessione WordPress 7.2, browser Network reale, temi/page builder e slider commerciali, streaming AJAX completo, migrazione integrale dalla beta. Il precedente pacchetto dichiarava test ulteriori; non vengono conteggiati come nuovi test. La compatibilità con qualunque sito non è garantita. Le versioni prima della 6.9 possono lasciare originali le immagini hardcoded al di fuori dei filtri standard.
