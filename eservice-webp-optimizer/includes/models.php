<?php
defined('ABSPATH') || exit;

final class ESWebP_Models {
    const REV='87416418657359cb625c412a48b6e1d6d41c29bd';
    private static $manifest;
    const CONSENT_OPTION='eswebp_ocr_remote_consent';
    const CONSENT_SCOPE='github-tessdata-fast-v1';
    static function consent() { return get_option(self::CONSENT_OPTION,'')===self::CONSENT_SCOPE; }
    static function consent_error() { return new WP_Error('consent_required',eswebp_t('Modello OCR mancante o non integro. Autorizza il download da GitHub in Impostazioni OCR e lingue, poi riprendi.')); }
    static function all() {
        if (self::$manifest===null) {
            $data=json_decode(file_get_contents(dirname(__DIR__).'/assets/models.json'),true);
            self::$manifest=($data['revision']??'')===self::REV?$data['models']:[];
        }
        return self::$manifest;
    }
    static function selected() {
        $raw=ESWebP_Catalog::settings()['ocr_langs'];
        $out=array_values(array_intersect(array_keys(self::all()),is_array($raw)?$raw:[]));
        sort($out,SORT_STRING); return $out;
    }
    static function suggestions() {
        $locales=[get_locale()];
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented third-party integration hook; name must match the provider.
        $wpml=apply_filters('wpml_active_languages',null,['skip_missing'=>0]);
        if (is_array($wpml)) foreach ($wpml as $k=>$v) $locales[]=$v['default_locale']??$v['language_code']??$k;
        if (function_exists('pll_languages_list')) $locales=array_merge($locales,(array)pll_languages_list(['fields'=>'locale']));
        $out=[];
        foreach ($locales as $l) {
            $l=strtolower(str_replace('-','_',(string)$l)); $short=explode('_',$l)[0];
            if ($short==='zh') {$out[]=preg_match('/(?:tw|hk|mo|hant)/',$l)?'chi_tra':'chi_sim'; continue;}
            if ($short==='pt') {$out[]='por';continue;}
            if ($short==='sr') {$out[]=strpos($l,'latin')!==false?'srp_latn':'srp';continue;}
            foreach (self::all() as $code=>$m) if ($m['locale'] && ($m['locale']===$short||$code===$short)) {$out[]=$code;break;}
        }
        return array_values(array_unique(array_intersect($out,array_keys(self::all()))));
    }
    static function dir() { return ES_WebP::root()[0].'/ocr-models-'.substr(self::REV,0,12); }
    static function safe_dir() {
        $d=self::dir(); $base=ES_WebP::root()[0];
        return !is_link($base)&&!is_link($d)&&wp_mkdir_p($d)&&wp_normalize_path(realpath($d)?:'')===wp_normalize_path(realpath($base).'/'.basename($d));
    }
    static function file($code) {
        return is_string($code)&&isset(self::all()[$code])?self::dir().'/'.$code.'.traineddata':false;
    }
    static function verify($file,$model) {
        if (!is_file($file)||is_link($file)||@filesize($file)!==(int)$model['size']) return false;
        // Git's immutable object ID covers the object type, length, and contents.
        $hash=hash_init('sha1');hash_update($hash,'blob '.$model['size']."\0");
        if (!hash_update_file($hash,$file)) return false;
        return hash_equals($model['blob'],hash_final($hash));
    }
    static function download($code) {
        $model=self::all()[$code]??null;
        if (!$model || !in_array($code,self::selected(),true)) return new WP_Error('language',(eswebp_t('Lingua non selezionata.')));
        if (!self::safe_dir()) return new WP_Error('directory',(eswebp_t('Cache modelli non scrivibile.')));
        $file=self::file($code);
        if (self::verify($file,$model)) return $file;
        if (!self::consent()) return self::consent_error();
        $lockfile=self::dir().'/.download.lock';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local file descriptor required for bounded reads or flock; no URL or arbitrary path.
        if (is_link($lockfile)||!($lock=fopen($lockfile,'c'))) return new WP_Error('lock',(eswebp_t('Cache non disponibile.')));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        if (!flock($lock,LOCK_EX|LOCK_NB)) {fclose($lock);return new WP_Error('busy',(eswebp_t('Un modello è già in download. Riprova.')));}
        $tmp=$file.'.'.wp_generate_password(12,false,false).'.tmp';
        try {
            if (self::verify($file,$model)) return $file;
            $free=@disk_free_space(self::dir());
            if ($free!==false && $free<$model['size']+268435456) return new WP_Error('disk',(eswebp_t('Spazio insufficiente per il modello.')));
            // Fixed HTTPS origin and immutable revision; no redirect, user URL, or user filename.
            $url='https://raw.githubusercontent.com/tesseract-ocr/tessdata_fast/'.self::REV.'/'.$model['path'];
            // Consent is required even for direct authenticated model requests. Cache hits above stay offline.
            if (!self::consent()) return self::consent_error();
            // Repository review note: this fixed remote URL delivers selected, non-executable OCR model data only; the engine, workers and WASM are bundled locally.
            $r=wp_safe_remote_get($url,['timeout'=>120,'redirection'=>0,'stream'=>true,'filename'=>$tmp,'limit_response_size'=>(int)$model['size']+1,'sslverify'=>true,'user-agent'=>'e-Service WebP Optimizer/'.ES_WebP::VERSION,'headers'=>['Accept-Encoding'=>'identity']]);
            if (is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200 || !self::verify($tmp,$model)) return new WP_Error('integrity',(eswebp_t('Download non riuscito o modello non integro. Verifica l’accesso HTTPS a GitHub.')));
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same-directory atomic publication; WP_Filesystem move can fall back to a non-atomic copy.
            if (is_link($file)||!rename($tmp,$file)) return new WP_Error('write',(eswebp_t('Impossibile salvare il modello.')));
            return $file;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.unlink_unlink -- Close the local descriptor and release flock in every exit path. Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
        } finally {if (is_file($tmp)&&!is_link($tmp)) @unlink($tmp);fclose($lock);}
    }
    static function delete($code) {
        $path=self::file($code);
        if (!$path || is_link(self::dir())||is_link($path)) return false;
        if (!is_file($path)) return true;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
        return unlink($path);
    }
    static function installed() {
        $result=[];
        foreach (self::all() as $code=>$m) {
            $f=self::file($code);
            if (!is_link(self::dir())&&!is_link($f)&&is_file($f)&&filesize($f)===$m['size']) $result[]=$code;
        }
        return $result;
    }
    static function vendor_ok() {
        $files=json_decode(file_get_contents(dirname(__DIR__).'/assets/vendor-integrity.json'),true);
        if (!is_array($files)||!$files) return false;
        foreach ($files as $name=>$sha) {
            if (basename($name)!==$name || !is_file(dirname(__DIR__).'/assets/vendor/'.$name) || !hash_equals($sha,hash_file('sha256',dirname(__DIR__).'/assets/vendor/'.$name))) return false;
        }
        return true;
    }
}
