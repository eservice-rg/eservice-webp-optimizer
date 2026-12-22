# Dipendenze e licenze
## Motore distribuito localmente
- **Tesseract.js 6.0.1**, Apache-2.0 — https://github.com/naptha/tesseract.js/tree/v6.0.1 . Pacchetto npm tesseract.js@6.0.1; integrità npm sha512-/sPvMvrCtgxnNRCjbTYbr7BRu0yfWDsMZQ2a/T5aN/L1t8wUQN6tTWv6p6FwzpoEBA0jrN2UD2SX4QQFRdoDbA==. Inclusi tesseract.min.js, worker.min.js e rispettivi file LICENSE.txt originali, LICENSE.md upstream.
- **Tesseract.js-core 6.0.0**, Apache-2.0 — https://github.com/naptha/tesseract.js-core/tree/v6.0.0 . Pacchetto npm tesseract.js-core@6.0.0; integrità npm sha512-1Qncm/9oKM7xgrQXZXNB+NRh19qiXGhxlrR8EwFbK5SaUbPZnS5OMtP/ghtqfd23hsr1ZvZbZjeuAGcMxd/ooA==. Inclusi core LSTM WASM JS (normale/SIMD) non modificati.
- **tessdata_fast** — https://github.com/tesseract-ocr/tessdata_fast — Apache-2.0. Revisione immutabile `87416418657359cb625c412a48b6e1d6d41c29bd`. Il manifest contiene 161 modelli OCR LSTM (fra lingue e script), dimensioni e identificatori blob Git SHA-1 predisposti a partire dall'albero upstream. Esclusi `osd` (orientamento, non lingua OCR LSTM) e `equ` (modello matematico legacy, non LSTM). Verifica a download ed ogni riutilizzo; i modelli non sono inclusi nello ZIP e non vengono scaricati finché non selezionati e autorizzati esplicitamente nella schermata OCR. La verifica SHA-1 è quella dell'oggetto Git immutabile, associata a lunghezza e TLS; non equivale a firma digitale o ad attestation firmata.
- Hash SHA-256 dei file vendor in assets/vendor-integrity.json. Verificati prima dell'uso OCR e in Diagnostica. Per autenticità del pacchetto consultare il checksum ZIP della consegna. L'integrità non sostituisce una firma dell'autore.
- Dipendenze C/C++ del core: Tesseract (Apache-2.0), Leptonica, libjpeg, giflib, libpng, libtiff, libwebp, zlib, OpenLibm. I relativi avvisi/license upstream o repository e commit esatti sono elencati in docs/licenses e docs/CORE-SUBMODULES.md.
- I testi delle licenze e gli avvisi dei pacchetti minificati sono inclusi. I sorgenti PHP/JS/CSS del plugin sono completi e in chiaro; gli upstream minificati e compilati sono riproducibili dai repository sopra, con informazioni di build nel bundle sorgente.

## Licenza del plugin
Il plugin è distribuito con licenza GPL-3.0-or-later, confermata dal titolare Davide Puzzo. I componenti di terzi mantengono le rispettive licenze. Vedere LICENSE-plugin-GPL-3.0. Il nome utente del contributor WordPress.org è `merchantpure`.

## Runtime PHP/WordPress
Solo WordPress, PHP 7.4+, GD oppure Imagick, WP-Cron, database WordPress. Nessuna API a pagamento, nessun Tesseract CLI o software OCR da installare sul server. I test usano WordPress Playground, PHP WASM, Chromium, Playwright e Node come strumenti di sviluppo, non dipendenze del plugin installato.
