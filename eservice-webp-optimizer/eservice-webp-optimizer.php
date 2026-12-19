<?php
/**
 * Plugin Name: e-Service WebP Optimizer
 * Description: Generates smaller WebP copies for WordPress and WooCommerce, preserving originals. / Genera copie WebP più leggere, conservando gli originali.
 * Version: 2.0.0
 * Author: Davide Puzzo
 * Author URI: https://www.e-service-online.com
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: eservice-webp-optimizer
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Legacy e-Service WebP class name preserved for upgrades and existing integrations.
final class ES_WebP {
    const VERSION = '2.0.0';
    const OPT = 'eswebp_settings';
    private static $reason = '';
    static function reason() { return self::$reason; }
    static function refused($reason) { self::$reason=$reason; return 0; }
    const JOB = 'eswebp_tick';
    const RUN = 'eswebp_run';
    const PENDING = '_eswebp_pending';
    const RESULT = '_eswebp_result';

    static function settings() {
        return wp_parse_args(get_option(self::OPT, []), [
            'serve' => 1, 'auto' => 1, 'demand' => 1, 'quality' => 95, 'photo_quality' => 80, 'mode' => 'classified', 'batch' => 12, 'background' => 1, 'load' => 64, 'doubt_quality' => 95, 'fail_quality' => 95, 'theme_assets'=>0, 'plugin_assets'=>0, 'markup'=>1, 'woocommerce'=>1, 'lazy'=>0, 'inline_css'=>0, 'external_css'=>0, 'runtime'=>0, 'ocr_langs'=>['ita','eng'], 'ocr_threshold'=>65, 'ocr_max_side'=>2400,
        ]);
    }

    static function quality_for($source) {
        return ESWebP_Catalog::quality($source);
    }
    static function root() {
        $u = wp_get_upload_dir();
        return [$u['basedir'].'/eservice-webp-cache', $u['baseurl'].'/eservice-webp-cache', $u];
    }
    static function target($path) {
        return ESWebP_Catalog::target($path);
    }

    static function paths($id, $meta = null) {
        if (!in_array(get_post_mime_type($id), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return [];
        }
        $path = get_attached_file($id, true);
        if (!$path) {
            return [];
        }
        $meta = is_array($meta) ? $meta : wp_get_attachment_metadata($id, true);
        $paths = [$path];
        foreach (($meta['sizes'] ?? []) as $size) {
            if (!empty($size['file'])) {
                $paths[] = dirname($path).'/'.basename($size['file']);
            }
        }
        if (!empty($meta['original_image'])) {
            $paths[] = dirname($path).'/'.basename($meta['original_image']);
        }
        return array_values(array_unique($paths));
    }

    static function imagick($source, $tmp, $png, $quality) {
        $image = new Imagick();
        try {
            $image->readImage($source);
            if ($image->getNumberImages() !== 1 || $image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
                return false;
            }
            if (!$png && $image->getImageOrientation() > Imagick::ORIENTATION_TOPLEFT) {
                return false;
            }
            if ($png && $image->getImageDepth() > 8) {
                return false;
            }
            $profiles = $image->getImageProfiles('icc', true);
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality($quality);
            $image->setOption('webp:lossless', $png ? 'true' : 'false');
            $image->setOption('webp:exact', 'true');
            $image->setOption('webp:method', '3');
            $image->setOption('webp:thread-level', '0');
            if (!$image->writeImage($tmp)) {
                throw new RuntimeException((eswebp_t('Codifica Imagick non disponibile.')));
            }
            if ($profiles) {
                $check = new Imagick($tmp);
                try {
                    return $profiles === $check->getImageProfiles('icc', true);
                } finally {
                    $check->clear();
                }
            }
            return true;
        } finally {
            $image->clear();
        }
    }

    static function png_alpha($path) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local file descriptor required for bounded reads or flock; no URL or arbitrary path.
        $f=@fopen($path,'rb');if(!$f)return true;
        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded read of validated local PNG header; avoids loading entire image.
            $head=fread($f,33);
            if(strlen($head)!==33||substr($head,0,8)!=="\x89PNG\r\n\x1a\n")return true;
            if(in_array(ord($head[25]),[4,6],true))return true;
            // tRNS precedes IDAT; never decompress pixels merely to detect transparency.
            for($i=0;$i<1024;$i++) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded read of validated local PNG header; avoids loading entire image.
                $chunk=fread($f,8);if(strlen($chunk)!==8)return true;
                $len=unpack('N',substr($chunk,0,4))[1];$type=substr($chunk,4,4);
                if($type==='tRNS')return true;
                if($type==='IDAT')return false;
                if($len>20000000||fseek($f,$len+4,SEEK_CUR)!==0)return true;
            }
            return true;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        } finally {fclose($f);}
    }
    static function png_proof($target,$verify) {
        if(!self::png_alpha($target[4]))return true;
        $out=$target[0];$marker=$out.'.lossless';
        clearstatcache(true,$out);$stat=@stat($out);if(!$stat)return false;
        $proof=hash_hmac('sha256',$target[2].'|'.$stat['size'].'|'.$stat['mtime'].'|'.$stat['ctime'],wp_salt('auth'));
        if(!is_link($marker)&&is_file($marker)&&hash_equals($proof,(string)@file_get_contents($marker)))return true;
        if(!$verify||!class_exists('Imagick')||is_link($marker))return false;
        $a=$b=null;
        try {
            $a=new Imagick($target[4]);$b=new Imagick($out);
            if($a->getNumberImages()!==1||$b->getNumberImages()!==1||!hash_equals($a->getImageSignature(),$b->getImageSignature()))return false;
            if($a->getImageProfiles('icc',true)!==$b->getImageProfiles('icc',true))return false;
            $tmp=$marker.'.'.wp_generate_password(12,false,false).'.tmp';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same-directory atomic publication; WP_Filesystem move can fall back to a non-atomic copy.
            try {return file_put_contents($tmp,$proof,LOCK_EX)===strlen($proof)&&rename($tmp,$marker);}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
            finally {if(is_file($tmp)&&!is_link($tmp))unlink($tmp);}
        } catch(Throwable $e){return false;}
        finally {if($a)$a->clear();if($b)$b->clear();}
    }

    static function gd($source, $tmp, $png, $quality) {
        // GD cannot carry colour profiles. Only use it for unprofiled, standard RGB images.
        if (!function_exists('imagewebp') || ($png && (!defined('IMG_WEBP_LOSSLESS') || self::png_alpha($source)))) {
            return false;
        }
        $bytes = file_get_contents($source);
        if ($bytes === false || preg_match('/ICC_PROFILE|iCCP|gAMA|cHRM|acTL/', $bytes)) {
            return false;
        }
        if (!$png && strpos($bytes, "Exif".chr(0)) !== false) {
            if (!function_exists('exif_read_data')) return false;
            $ex = @exif_read_data($source);
            if (!$ex || (int) ($ex['Orientation'] ?? 1) !== 1 || (isset($ex['ColorSpace']) && (int) $ex['ColorSpace'] !== 1)) return false;
        }
        if ($png && ord($bytes[24]) > 8) {
            return false;
        }
        $info = getimagesize($source);
        if (!$png && ($info['channels'] ?? 3) !== 3) {
            return false;
        }
        $image = $png ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
        if (!$image) {
            return false;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        try { return imagewebp($image, $tmp, $png ? IMG_WEBP_LOSSLESS : $quality); } finally { imagedestroy($image); }
    }

    static function convert($target) {
        self::$reason='';
        [$out, , , $before, $source] = $target;
        if (is_link(dirname($out))) return self::refused('cache_symlink');
        if (is_file($out)) {
            return self::valid($target,true) ? (int) filesize($out) : self::refused('cache_invalid');
        }
        $info = @getimagesize($source);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || $info[0] * $info[1] > 12000000 || $before > 20000000) {
            return self::refused('invalid_or_size_limit');
        }
        if (!ESWebP_Catalog::memory_ok($info[0], $info[1], $before)) return self::refused('memory_limit');
        $png = $info[2] === IMAGETYPE_PNG;
        // Preserve animated PNG and sub-8-bit alpha fidelity when the encoder cannot represent it.
        if ($png && strpos((string) file_get_contents($source), 'acTL') !== false) {
            return self::refused('animated_png');
        }
        $quality = $png ? 100 : self::quality_for($source);
        $tmp = $out.'.'.wp_generate_password(12, false, false).'.tmp';
        try {
            $written = false;
            if (class_exists('Imagick')) {
                try {
                    $written = self::imagick($source, $tmp, $png, $quality);
                    if (!$written) {
                        return self::refused('encoder_fidelity_guard');
                    }
                } catch (Throwable $e) {
                    $written = false;
                }
            }
            if (!$written && !self::gd($source, $tmp, $png, $quality)) {
                return self::refused(function_exists('imagewebp')?'encoder_fidelity_guard':'encoder_missing');
            }
            clearstatcache(true, $tmp);
            $result = is_file($tmp) ? @getimagesize($tmp) : false;
            $after = $result ? filesize($tmp) : 0;
            if (!$result || $result[2] !== IMAGETYPE_WEBP || $result[0] !== $info[0] || $result[1] !== $info[1] || !$after) return self::refused('invalid_encoded_image');
            if ($after >= $before) return self::refused('not_smaller');
            if ((self::target($source)[2] ?? null) !== $target[2]) return self::refused('source_changed');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same-directory atomic publication; WP_Filesystem move can fall back to a non-atomic copy.
            if(!rename($tmp,$out))return self::refused('atomic_write_failed');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
            if($png&&!self::png_proof($target,true)) { @unlink($out);return self::refused('png_alpha_lossless_unverified'); }
            return $after;
        } catch (Throwable $e) {
            return self::refused('encoder_exception');
        } finally {
            if (is_file($tmp)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
                unlink($tmp);
            }
        }
    }

    static function lock() {
        [$dir] = self::root();
        if (is_link($dir) || !wp_mkdir_p($dir) || is_link($dir.'/.worker.lock') || wp_normalize_path(realpath($dir)?:'')!==wp_normalize_path(realpath(dirname($dir)).'/'.basename($dir))) {
            return false;
        }
        if (!is_file($dir.'/index.html') && !is_link($dir.'/index.html')) @file_put_contents($dir.'/index.html','',LOCK_EX);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local file descriptor required for bounded reads or flock; no URL or arbitrary path.
        $lock = fopen($dir.'/.worker.lock', 'c');
        if (!$lock) {
            return false;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
            fclose($lock);
            return false;
        }
        return $lock;
    }

    static function available() {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
        $limit = (float) self::settings()['load'];
        $free = @disk_free_space(wp_get_upload_dir()['basedir']);
        return (!$load || $load[0] < $limit) && ($free === false || $free > 268435456);
    }

    static function valid($target,$verify_png=false) {
        if (!$target || is_link($target[0]) || !is_file($target[0])) return false;
        clearstatcache(true, $target[0]);
        $size = @filesize($target[0]);
        if (!$size || $size >= $target[3]) return false;
        $a = @getimagesize($target[4]); $b = @getimagesize($target[0]);
        return $a && $b && $b[2] === IMAGETYPE_WEBP && $a[0] === $b[0] && $a[1] === $b[1] && ($a[2]!==IMAGETYPE_PNG||self::png_proof($target,$verify_png));
    }
    static function url($url, $id = 0) {
        return ESWebP_Frontend::webp($url);
    }

    static function picture($html, $id) {
        if (!$id || is_admin() || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)
            || !self::settings()['serve'] || !class_exists('WP_HTML_Tag_Processor')
            || !preg_match('/^\s*<img\b/i', $html)) {
            return $html;
        }
        $tag = new WP_HTML_Tag_Processor($html);
        if (!$tag->next_tag('IMG') || $tag->get_attribute('data-srcset') || $tag->get_attribute('data-src')) {
            return $html;
        }
        $src = $tag->get_attribute('src');
        if (!is_string($src) || !($webp = self::url($src, $id))) {
            return $html;
        }
        $srcset = $tag->get_attribute('srcset');
        $sizes = $tag->get_attribute('sizes');
        $variants = [];
        if (is_string($srcset) && $srcset !== '') {
            foreach (explode(',', $srcset) as $entry) {
                if (!preg_match('/^(\S+)\s+(\d+w|\d+(?:\.\d+)?x)$/', trim($entry), $parts)) {
                    return $html;
                }
                $variant = self::url($parts[1], $id);
                if (!$variant) return $html;
                $variants[] = $variant.' '.$parts[2];
            }
        }
        $source = '<source type="image/webp" srcset="'.esc_attr($variants ? implode(', ', $variants) : $webp).'"';
        if ($variants && is_string($sizes) && $sizes !== '') {
            $source .= ' sizes="'.esc_attr($sizes).'"';
        }
        $sync = '';
        if (function_exists('is_product') && is_product() && function_exists('wc_get_product')) {
            $product = wc_get_product(get_queried_object_id());
            if ($product && $product->is_type('variable')) {
                $sync = ' data-eswebp-src="'.esc_attr($src).'" data-eswebp-srcset="'.esc_attr(is_string($srcset) ? $srcset : '').'"';
            }
        }
        return '<picture class="eswebp-picture" style="display:contents"'.$sync.'>'.$source.'>'.$html.'</picture>';
    }

    static function sync_variations() {
        if (!self::settings()['serve'] || !function_exists('is_product') || !is_product()
            || !function_exists('wc_get_product')) {
            return;
        }
        $product = wc_get_product(get_queried_object_id());
        if (!$product || !$product->is_type('variable')) {
            return;
        }
        $script = <<<'JS'
(function () {
    function sync(image) {
        const picture = image.parentElement;
        if (!picture || !picture.matches('picture[data-eswebp-src]')) return;
        const source = picture.querySelector('source[type="image/webp"]');
        if (!source) return;
        const original = image.getAttribute('src') === picture.dataset.eswebpSrc
            && (image.getAttribute('srcset') || '') === picture.dataset.eswebpSrcset;
        if (original) source.removeAttribute('media');
        else source.setAttribute('media', 'not all');
    }
    const gallery = document.querySelector('.woocommerce-product-gallery');
    if (!gallery) return;
    const observer = new MutationObserver(function (records) {
        records.forEach(function (record) {
            if (record.target.tagName === 'IMG') sync(record.target);
        });
    });
    observer.observe(gallery, {subtree: true, attributes: true, attributeFilter: ['src', 'srcset']});
    gallery.querySelectorAll('picture[data-eswebp-src] > img').forEach(sync);
})();
JS;
        wp_print_inline_script_tag($script);
    }

    static function deactivate() {
        wp_clear_scheduled_hook(self::JOB);
        wp_clear_scheduled_hook('eswebp_extra_tick');
    }
}
require_once __DIR__.'/includes/i18n.php';
require_once __DIR__.'/includes/catalog.php';
require_once __DIR__.'/includes/models.php';
require_once __DIR__.'/includes/frontend.php';
require_once __DIR__.'/includes/guide.php';
require_once __DIR__.'/includes/admin.php';
ESWebP_Catalog::boot();
ESWebP_Admin::boot();
ESWebP_Frontend::boot();
