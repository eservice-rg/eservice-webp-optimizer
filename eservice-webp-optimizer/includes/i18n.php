<?php
defined('ABSPATH') || exit;

/**
 * Independent, site-wide plugin language. Never switches WordPress locale or OCR settings.
 * Italian source strings and the bundled English dictionary are deliberately local.
 */
final class ESWebP_I18n {
    const OPTION = 'eswebp_ui_language';
    private static $english;
    private static $model_names;
    static function preference() {
        $value=get_option(self::OPTION,'auto');
        return in_array($value,['auto','it','en'],true)?$value:'auto';
    }
    static function site_language() {
        $site=get_option('WPLANG',false);
        if ($site===false) $site=defined('WPLANG')?WPLANG:($GLOBALS['wp_local_package']??'');
        $site=(string)$site;
        return preg_match('/^it(?:[_-]|$)/i',$site)?'it':'en';
    }
    static function language() {
        $selected=self::preference();
        return $selected==='auto'?self::site_language():$selected;
    }
    static function locale() { return self::language()==='it'?'it-IT':'en-US'; }
    static function dictionary() {
        if (self::$english===null) {
            $data=json_decode(file_get_contents(dirname(__DIR__).'/languages/en.json'),true);
            self::$english=is_array($data)?$data:[];
        }
        return self::language()==='en'?self::$english:[];
    }
    static function t($source) {
        $dict=self::dictionary();
        return $dict[$source]??$source;
    }
    static function model_name($code,$english) {
        if (self::language()!=='it') return $english;
        if (self::$model_names===null) {
            $data=json_decode(file_get_contents(dirname(__DIR__).'/languages/models-it.json'),true);
            self::$model_names=is_array($data)?$data:[];
        }
        return self::$model_names[$code]??$english;
    }
    static function number($value,$decimals=0) {
        $it=self::language()==='it';
        return number_format((float)$value,$decimals,$it?',':'.',$it?'.':',');
    }
    static function bytes($value,$decimals=0) {
        $value=max(0,(float)$value);
        foreach (['TB'=>1099511627776,'GB'=>1073741824,'MB'=>1048576,'KB'=>1024,'B'=>1] as $unit=>$factor) {
            if ($value >= $factor || $unit==='B') return self::number($value/$factor,$unit==='B'?0:$decimals).' '.$unit;
        }
        return '0 B';
    }
    static function date($ts) { return wp_date(self::language()==='it'?'d/m/Y H:i:s':'Y-m-d H:i:s',(int)$ts); }
    static function state($code) {
        $labels=['photo'=>'Fotografia','text'=>'Con testo','doubt'=>'Dubbia','failed'=>'OCR fallito','done'=>'Completata','pending'=>'In attesa','converted'=>'Convertita','skipped'=>'Scartata','error'=>'Errore','native'=>'Già WebP','missing'=>'File mancante'];
        return $code!==''?self::t($labels[$code]??$code):'—';
    }
    static function reason($code) {
        $labels=[
            'cache_symlink'=>'Cache con collegamento simbolico','cache_invalid'=>'Copia in cache non valida',
            'invalid_or_size_limit'=>'Immagine non valida o limite dimensioni','memory_limit'=>'Limite memoria',
            'animated_png'=>'PNG animato','encoder_fidelity_guard'=>'Fedeltà dell’immagine non garantita',
            'encoder_missing'=>'Encoder non disponibile','invalid_encoded_image'=>'Immagine convertita non valida',
            'not_smaller'=>'WebP non più leggero','source_changed'=>'Originale modificato',
            'atomic_write_failed'=>'Scrittura atomica non riuscita','png_alpha_lossless_unverified'=>'Trasparenza PNG lossless non verificabile',
            'encoder_exception'=>'Errore encoder','unsupported_or_not_smaller'=>'Formato non supportato o WebP non più leggero',
            'not_found'=>'File non trovato','already_webp'=>'Già WebP','size_limit'=>'Limite dimensioni',
            'invalid_or_memory_limit'=>'Immagine non valida o limite memoria','scan_error'=>'Errore scansione',
            'ocr_internal'=>'Errore interno OCR'
        ];
        return self::t($labels[$code]??$code);
    }
}
function eswebp_t($source) { return ESWebP_I18n::t($source); }
