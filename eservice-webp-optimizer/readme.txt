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

**Heavy WordPress images slowing down your site? You should not have to buy another subscription just to optimize them.**

Large JPEG and PNG files can make pages slower to load, particularly on mobile connections. Compressing a whole media library indiscriminately can also make product labels, promotional graphics and text difficult to read. Replacing the originals is risky, and adding a CDN or caching service does not address every image optimization decision at its source.

**Optimize images on your own WordPress site. Keep your originals, your control and your budget.**

e-Service WebP Optimizer is a dedicated, non-destructive WebP image optimizer. It is free, with no paid version, required CDN, cache subscription, account or API key. It creates smaller compatible WebP copies of JPEG and PNG files without replacing original uploads or modifying theme or other plugin files. It works alongside your existing performance tools if you use them.

**Go beyond the Media Library. Optimize only when WebP is actually smaller.**

Sliders, galleries and theme or plugin graphics can load image files that never appear in the Media Library. e-Service WebP Optimizer recursively discovers JPEG and PNG files in public uploads folders, including unregistered images, and can additionally scan the active theme, child theme and active plugin asset directories when enabled. Exclusions protect paths that should not be processed.

A WebP copy is retained only when it is smaller than the original and passes image validity and fidelity checks. Compatible frontend markup can then offer the WebP version while keeping the original JPEG or PNG as a browser fallback. Optional adapters help with CSS backgrounds and dynamic images; some sliders and galleries may still use originals. No forced conversion or universal slider compatibility is promised.

The distinctive workflow combines a local image catalog, configurable quality, browser-based Tesseract.js OCR and manual image classification. Photos and text-bearing or uncertain images can be optimized at different quality settings, helping preserve readable labels and graphics. Your images and extracted text are not uploaded to an external OCR service. Optional verified OCR language model downloads are described under External services. Independent plugin by Davide Puzzo (e-Service); WebP refers to the image format, not an affiliation with Google.

* Recursively discover public uploads, including images outside the Media Library, thumbnails and optional active theme/plugin assets.
* Keep only valid, smaller WebP copies; retain original JPEG/PNG fallback.
* Choose photo, text, uncertain and OCR-failure quality independently. Manual classifications take precedence. An empty OCR result alone is not proof of a text-free photograph.
* Choose from 161 LSTM language and script models. Italian and English are initially selected, with additional site-language suggestions from WPML or Polylang when available.
* Run scanning, OCR and conversion separately or together using the bulk processing screen. A complete run returns to automatic mode; new uploads and thumbnails are then processed in the background without waiting for OCR.
* View live progress, OCR results, classifications, conversion reasons and estimated savings.
* Enable optional responsive markup, lazy-loading, CSS background and dynamic image handling individually. Original images remain the fallback.
* Use the bilingual Italian/English interface and illustrated built-in manual. The interface follows the WordPress site language by default (Italian if Italian, otherwise English), with an independent language setting.

The plugin is free and does not rely on a paid OCR service. Conversion and discovery generally use WP-Cron; OCR uses the administrator's browser, so the bulk processing page must remain open during the OCR phase.

= Video tutorial =

https://youtu.be/fg4cmXMcYLo

== Installation ==

1. Back up the database, original uploads and generated cache. Test on a staging site first.
2. Install and activate the plugin via Plugins > Add New. For an existing beta/RC installation, replace the plugin in its existing `eservice-webp-optimizer` directory; do not delete the old plugin first.
3. Open e-Service WebP > Settings and review the quality and server limits. Only use the optimizer for public image paths; exclude all private or access-controlled media directories before scanning.
4. Open OCR settings and select and save the desired recognition languages. If any selected model is missing, review the external service disclosure and explicitly authorize GitHub downloads in OCR settings. Download the models manually or let OCR fetch them on demand. You can revoke authorization at any time.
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

= How is the frontend markup adapted? =

With WordPress 6.9 or later the plugin uses the core template enhancement filter, only when core enables it. On WordPress 6.2–6.8 it uses standard content, text-widget, thumbnail and enqueued stylesheet filters instead. Hardcoded template images or styles outside those hooks may remain original. Optional lazy/dynamic delivery is available separately; browser-side replacement can result in an additional request. The plugin does not create or close a frontend output buffer.

= Is private media supported? =

Public assets only. Generated WebP files are publicly accessible under the uploads cache. Do not use the plugin on private/protected media; configure exclusions before scanning. The plugin cannot infer every access-control policy used by another plugin or web server. Review the cache when changing a file's visibility.

= Where is my data stored? =

The catalog, OCR transcripts, preferences and manual classifications are stored in the site's database. Generated copies and verified language data are stored under the uploads cache. Deactivation stops scheduled work without deleting data or originals. The built-in User guide describes the controls and maintenance options.

== External services ==

The OCR JavaScript, worker and WebAssembly engine are included locally; they are not downloaded at runtime. Only after an administrator expressly grants optional site-wide consent in OCR settings and languages (off by default, including upgrades), when an administrator requests OCR or downloads selected models, the WordPress server fetches the selected language data files from the public Tesseract tessdata_fast GitHub repository (HTTPS at raw.githubusercontent.com, pinned to commit 87416418657359cb625c412a48b6e1d6d41c29bd). These data files are not executable code. Size and Git blob hash are checked before use. The remote service sees the normal network request (including the server IP, requested model path and plugin identifier in the HTTP User-Agent); photographs, OCR text, site content and credentials are not transmitted to it. No model is downloaded merely by activating the plugin or by a visitor browsing the site. Revocation blocks subsequent downloads; any request already in progress may finish. Locally cached, verified models continue to work without consent. If a required model is unavailable, OCR stops without marking it as failed and can resume after authorization. No account or API key is needed. The service is governed by [GitHub Terms](https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) and [GitHub Privacy Statement](https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

== Source code and licenses ==

Plugin code: GPL-3.0-or-later, copyright Davide Puzzo. All plugin PHP, first-party JavaScript and CSS source files are included. Tesseract.js 6.0.1 and Tesseract.js-core 6.0.0 are distributed under Apache-2.0 with their license notices and upstream dependencies. Their corresponding original source and build instructions can be found at [Tesseract.js v6.0.1](https://github.com/naptha/tesseract.js/tree/v6.0.1) and [Tesseract.js-core v6.0.0](https://github.com/naptha/tesseract.js-core/tree/v6.0.0). Models are from [tessdata_fast](https://github.com/tesseract-ocr/tessdata_fast/tree/87416418657359cb625c412a48b6e1d6d41c29bd). Version pins, submodule commits, licenses and verification details are included in docs/DIPENDENZE.md and docs/CORE-SUBMODULES.md. See the built-in guide or docs/GUIDE-EN.md and docs/GUIDA.md for usage.

== Screenshots ==

1. Dashboard with image statistics and live processing progress.
2. Bulk processing: run discovery, OCR and conversion individually or as a complete workflow.
3. Image classification: previews, OCR results, filters and manual overrides.
4. OCR settings and multilingual model selection.
5. General settings: image quality and server limits.
6. Compatibility switches and exclusions for public resource paths.
7. Diagnostics for encoder, OCR and processing status.
8. Generated-cache management.
9. Italian or English interface language selection.
10. Built-in illustrated user guide with searchable chapters and navigation.

== Changelog ==

= 2.0.0 =
* Core-managed frontend template enhancement in WordPress 6.9+; scoped public content/stylesheet filters on earlier versions. Binary streaming no longer discards other components’ buffers.
* Explicit, optional GitHub model-download consent with revocation; verified cached models remain usable offline.
* Local multilingual OCR, persistent catalog and manual classification.
* Bulk operation center with automatic return after complete processing.
* Live progress, bilingual interface and illustrated guide.
* Prepared SQL identifiers, administrative output escaping and input validation refinements.
* Updated repository documentation and confirmed GPL-3.0-or-later licensing.

== Upgrade Notice ==

= 2.0.0 =
Back up first. Updates from 2.0.0-beta.6 and RC builds preserve originals, settings, classification and compatible cached copies. Do not uninstall before replacing the plugin.
