# e-Service WebP Optimizer — Quick start (English)

## Install or update

1. Back up the WordPress database, plugin directory, and existing e-Service WebP cache.
2. On a staging site, upload the installable ZIP from **Plugins → Add New Plugin → Upload Plugin**. Use **Replace current with uploaded** if a previous release is installed. Keep the existing plugin slug; do not uninstall it before upgrading.
3. Open **e-Service WebP → Dashboard**. Existing settings, OCR results, manual classifications, and conversion queues remain stored. A new installation initializes the catalog; use **Bulk conversion** as the single operations center.
4. **Lingua / Language** controls the plugin's interface. Automatic uses Italian when the WordPress site language is Italian, otherwise English. English and Italian are also selectable explicitly. This setting is independent of the WordPress language, user profile language, and OCR languages.
5. In **OCR settings and languages**, select and save the desired recognition languages. The plugin downloads only selected, verified models; images are not sent to another service. Open **Bulk conversion** and press **Process everything** to scan, run OCR and convert in sequence, or **Start / resume OCR** for OCR only. Keep that administrative tab open during OCR.
6. Confirm or change image classifications when required. Manual classification takes precedence. Conversion preserves originals and skips WebP copies that are not smaller.
7. Monitor the three progress bars on **Dashboard** or **Bulk conversion**. During discovery the total is provisional. The site uses WP-Cron for scan/conversion; OCR runs in an administrative browser only. The monitor polls every ten seconds while the page is visible.
8. Enable optional **Compatibility** features gradually on staging, check layout and Network requests, and purge page/CDN caches when appropriate. Keep exclusions for protected paths.

## Rollback

Back up database and plugin/cache directories first. Replace the plugin files with the previous version ZIP without uninstalling. Restore the backed-up database and cache if a previous schema or site state must be recovered. Originals are never intentionally overwritten by conversion.

## Release status and limitations

Compatibility with every theme, builder and hosting environment is not certified. Test on a staging site first; see the technical guide (`GUIDA.md`). Vendor technical errors, original file names, recognized text and external WordPress interface remain independent of the plugin's language setting.

## Full built-in manual (rc.4)
Open **e-Service WebP → User guide** for the complete manual, with real screenshots of an isolated WordPress test site, all screens, counters, progress bars, settings, actions, filters, outcomes and troubleshooting. The guide follows the selected plugin interface language and does not change settings or processing. Its local search filters chapters and contents; click each example screenshot to enlarge it. Example data are not your site’s data.

## Operations center (rc.5)
Process everything runs scan, OCR and conversion in order and automatically returns to Automatic mode at the end. Server cycles respect the OCR gate even when the browser is closed. Separate Scan / resume scan, Start / resume OCR and Start / resume conversion operate independently. Pause everything retains queues; Resume current mode continues saved work. Automatic mode restores background scan/conversion without waiting for OCR. Classification is a review and manual correction screen; queued conversions run when the selected operating mode permits. See the updated built-in bilingual guide.

## Automatic return (2.0.0)
When all phases are finished, the server restores Automatic mode under the worker lock, even if the browser closed after OCR and WP-Cron is working. Terminal skips/errors remain visible and the last completed-run summary retains its date and counts. Pending or paused work prevents automatic return. Newly uploaded attachments and thumbnails are converted without waiting for OCR when automatic discovery and cron are active, with conservative configured quality (default JPEG 95) for unclassified images. Later OCR is optional and only processes pending or invalidated work in the admin browser.
