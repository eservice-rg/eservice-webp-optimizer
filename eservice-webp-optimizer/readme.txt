=== e-Service WebP Optimizer ===
Contributors: merchantpure
Tags: webp, image optimization, ocr, image classification, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Generate smaller WebP copies while keeping originals. Local multilingual OCR and manual classification help preserve readable text in images.

== Description ==

e-Service WebP Optimizer is a non-destructive image optimizer with a local image catalog, configurable quality and a browser-based Tesseract.js OCR engine. It generates JPEG and PNG WebP copies only when smaller and compatible with the original. It does not replace original uploads or modify theme or other plugin files.

* Scan media originals, thumbnails and optional public theme and plugin assets.
* Choose photo, text, uncertain and OCR-failure quality independently. Manual classifications take precedence. An empty OCR result alone is not proof of a text-free photograph.
* Choose from 161 LSTM language and script models. Italian and English are initially selected, with additional site-language suggestions from WPML or Polylang when available.
* Run scanning, OCR and conversion separately or together using the bulk processing screen. A complete run returns to automatic mode; new uploads and thumbnails are then processed in the background without waiting for OCR.
* View live progress, OCR results, classifications, conversion reasons and estimated savings.
* Enable optional responsive markup, lazy-loading, CSS background and dynamic image handling individually. Original images remain the fallback.
* Use the bilingual Italian/English interface and illustrated built-in manual. The interface follows the WordPress site language by default (Italian if Italian, otherwise English), with an independent language setting.

The plugin is free and does not rely on a paid OCR service. Conversion and discovery generally use WP-Cron; OCR uses the administrator's browser, so the bulk processing page must remain open during the OCR phase.

== Installation ==

1. Back up the database, original uploads and generated cache. Test on a staging site first.
2. Install and activate the plugin via Plugins > Add New. For an existing beta/RC installation, replace the plugin in its existing `eservice-webp-optimizer` directory; do not delete the old plugin first.
3. Open e-Service WebP > Settings and review the quality and server limits. Only use the optimizer for public image paths; exclude all private or access-controlled media directories before scanning.
4. Open OCR settings and select and save the desired recognition languages. Download only the selected models, or let the OCR start download them on demand.
5. Open Bulk processing and select Process everything. Keep this page open for OCR; scanning and conversion may continue via WP-Cron. It is also possible to run each phase separately.
6. Enable optional compatibility adapters individually and check layout and actual image network requests. Clear page/CDN caches if needed.

== Frequently Asked Questions ==

= Are original images deleted or overwritten? =

No. The plugin generates separate WebP copies and keeps originals. Cache cleanup concerns generated files only.

= Does the OCR run for site visitors? =

No. OCR is performed only in the administrator's browser. The browser must remain open during analysis. Saved results are reused after resuming. New images are converted at conservative quality in automatic mode and can be analyzed later.

= What are the quality defaults? =

JPEG photos 80, text 95, uncertain 95, failed OCR 95; PNG lossless when fidelity can be verified; 12 files per batch, load average limit 64 (not a CPU percentage). The administrator can adjust these values.

= What is required? =

A single-site WordPress installation, PHP 7.4 or newer, GD with WebP support or Imagick for encoding, WP-Cron or system cron, and a modern browser supporting WebAssembly, Web Workers and Canvas for OCR. Multisite is not supported. No server-side Tesseract executable is required.

= Is every image converted? =

No. The plugin keeps originals when WebP is larger, an encoder cannot preserve required characteristics or the source exceeds its conservative resource limits (20 MB or 12 megapixels). GD alone cannot guarantee exact 8-bit PNG alpha. GIF, SVG, AVIF and animated PNG are not converted. Remote and excluded paths are not processed. Some complex CSS, dynamic galleries or sliders may keep original images. Test optional adapters with your actual theme and builder; universal compatibility is not guaranteed.

= Is private media supported? =

Public assets only. Generated WebP files are publicly accessible under the uploads cache. Do not use the plugin on private/protected media; configure exclusions before scanning. The plugin cannot infer every access-control policy used by another plugin or web server. Review the cache when changing a file's visibility.

= Where is my data stored? =

The catalog, OCR transcripts, preferences and manual classifications are stored in the site's database. Generated copies and verified language data are stored under the uploads cache. Deactivation stops scheduled work without deleting data or originals. The built-in User guide describes the controls and maintenance options.

== External services ==

The OCR JavaScript, worker and WebAssembly engine are included locally; they are not downloaded at runtime. When an administrator explicitly requests OCR or downloads selected models, the WordPress server fetches the selected language data files from the public Tesseract tessdata_fast GitHub repository (HTTPS at raw.githubusercontent.com, pinned to commit 87416418657359cb625c412a48b6e1d6d41c29bd). These data files are not executable code. Size and Git blob hash are checked before use. The remote service sees the normal network request (including the server IP and requested model path); photographs, OCR text, site content and credentials are not transmitted to it. No model is downloaded merely by activating the plugin or by a visitor browsing the site. No account or API key is needed. The service is governed by [GitHub Terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) and [GitHub Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

== Source code and licenses ==

Plugin code: GPL-3.0-or-later, copyright Davide Puzzo. All plugin PHP, first-party JavaScript and CSS source files are included. Tesseract.js 6.0.1 and Tesseract.js-core 6.0.0 are distributed under Apache-2.0 with their license notices and upstream dependencies. Their corresponding original source and build instructions can be found at [Tesseract.js v6.0.1](https://github.com/naptha/tesseract.js/tree/v6.0.1) and [Tesseract.js-core v6.0.0](https://github.com/naptha/tesseract.js-core/tree/v6.0.0). Models are from [tessdata_fast](https://github.com/tesseract-ocr/tessdata_fast/tree/87416418657359cb625c412a48b6e1d6d41c29bd). Version pins, submodule commits, licenses and verification details are included in docs/DIPENDENZE.md and docs/CORE-SUBMODULES.md. See the built-in guide or docs/GUIDE-EN.md and docs/GUIDA.md for usage.

== Changelog ==

= 2.0.0 =
* Local multilingual OCR, persistent catalog and manual classification.
* Bulk operation center with automatic return after complete processing.
* Live progress, bilingual interface and illustrated guide.
* Prepared SQL identifiers, administrative output escaping and input validation refinements.
* Updated repository documentation and confirmed GPL-3.0-or-later licensing.

== Upgrade Notice ==

= 2.0.0 =
Back up first. Updates from 2.0.0-beta.6 and RC builds preserve originals, settings, classification and compatible cached copies. Do not uninstall before replacing the plugin.
