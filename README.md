# e-Service WebP Optimizer

![e-Service WebP Optimizer](.github/assets/banner-772x250.png)

A non-destructive WordPress image optimizer that creates smaller WebP copies while keeping original files. Local multilingual OCR and manual classification help preserve the readability of text in images.

## Video tutorial

[![Watch the tutorial: local OCR and bulk WebP conversion](https://i.ytimg.com/vi/fg4cmXMcYLo/mqdefault.jpg)](https://youtu.be/fg4cmXMcYLo)

[Watch on YouTube](https://youtu.be/fg4cmXMcYLo)

## Features

- Scan media, thumbnails and optional public theme and plugin assets.
- Separate quality settings for photos, text, uncertain images and OCR failures; manual classifications take precedence.
- Browser-based Tesseract.js / WebAssembly OCR with selectable languages and scripts, local saved results and pause/resume.
- Bulk scan, OCR and conversion with progress indicators; automatic conversion of new uploads using conservative quality.
- Optional responsive markup, lazy-loading, CSS backgrounds and dynamic-image handling, with original-image fallback.
- Bilingual English/Italian administration and illustrated guides.

![Dashboard](.github/assets/screenshot-1.png)

## Installation

Install version 2.0.0 from the [official WordPress.org plugin directory](https://wordpress.org/plugins/eservice-webp-optimizer/), or download the [released ZIP](https://downloads.wordpress.org/plugin/eservice-webp-optimizer.2.0.0.zip). Back up files and data, test on staging first, install using Plugins > Add New > Upload Plugin, and review settings before starting bulk processing.

Requires single-site WordPress 6.2+, PHP 7.4+, GD with WebP encoding or Imagick, working WordPress cron, and a modern browser for OCR. Multisite is not supported. OCR runs only in an administrator's browser while it remains open; visitors never run OCR. Missing selected language models are fetched from the documented upstream GitHub repository only after explicit, revocable administrator consent (off by default); verified cached models continue to work offline. No photos or recognized text are sent to an external OCR service.

**Release status:** 2.0.0 is published in the [WordPress.org plugin directory](https://wordpress.org/plugins/eservice-webp-optimizer/). WordPress 6.9+ uses the native template enhancement filter; earlier WordPress versions use supported scoped content, widget, thumbnail and stylesheet filters. Direct template markup may stay original on earlier versions. Generic integrations are implemented, but not every combination of theme, builder, slider and shared hosting has been tested. Validate compatibility and network behavior on your own staging site.

## Documentation and source

- [English user guide](eservice-webp-optimizer/docs/GUIDE-EN.md) · [Guida italiana](eservice-webp-optimizer/docs/GUIDA.md)
- [Changelog](eservice-webp-optimizer/docs/CHANGELOG.md)
- [Plugin readme and external services](eservice-webp-optimizer/readme.txt)
- [Dependencies and licenses](eservice-webp-optimizer/docs/DIPENDENZE.md)
- [Plugin source](eservice-webp-optimizer/) — PHP, JS, CSS and bundled OCR runtime.
- [Development inputs](dev/) — version-pinned npm dependencies, OCR model tree and helper scripts from the source bundle.

The plugin is GPL-3.0-or-later. Tesseract.js and other third-party dependencies keep their respective licenses; see the bundled notices and upstream source references. Development inputs are not needed to install or run the plugin.

## Italiano

Converte immagini JPEG e PNG in WebP quando le copie risultano compatibili e più leggere, conservando gli originali. Comprende OCR locale multilingue, classificazione manuale e automatica, conversione massiva, gestione cache e guida illustrata bilingue. La versione 2.0.0 è [disponibile su WordPress.org](https://wordpress.org/plugins/eservice-webp-optimizer/); verifica sempre la compatibilità sul tuo ambiente di prova.

## Author

Davide Puzzo — [e-Service](https://www.e-service-online.com).
