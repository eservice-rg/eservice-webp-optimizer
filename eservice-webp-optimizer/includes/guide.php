<?php
defined('ABSPATH') || exit;

/** Local, read-only bilingual documentation. No conversion state is queried or modified. */
final class ESWebP_Guide {
    const PAGES=[
        'dashboard'=>'eswebp','settings'=>'eswebp-settings','bulk'=>'eswebp-bulk',
        'review'=>'eswebp-review','ocr'=>'eswebp-ocr','compat'=>'eswebp-compat',
        'diagnostics'=>'eswebp-diagnostics','cache'=>'eswebp-cache','language'=>'eswebp-language',
        'guide'=>'eswebp-guide',
    ];
    private static function data($lang) {
        $path=dirname(__DIR__).'/languages/guide-'.$lang.'.json';
        if (!is_readable($path)) return [];
        $value=json_decode((string)file_get_contents($path),true);
        return is_array($value)?$value:[];
    }
    static function render() {
        if (!current_user_can('manage_options')) return;
        $lang=ESWebP_I18n::language()==='it'?'it':'en';
        $d=self::data($lang); if (!$d || empty($d['chapters'])) {
            echo '<p>'.esc_html(eswebp_t('Guida non disponibile.')).'</p>';return;
        }
        echo '<div id="eswebp-guide" class="eswebp-guide">';
        echo '<div id="eswebp-guide-index" class="eswebp-guide-intro"><p class="eswebp-guide-lead">'.esc_html($d['intro']).'</p><p>'.esc_html($d['screenshots']).'</p>';
        echo '<div class="eswebp-guide-search"><label for="eswebp-guide-query">'.esc_html($d['search']).'</label> <input type="search" id="eswebp-guide-query" placeholder="'.esc_attr($d['placeholder']).'" autocomplete="off"> <button type="button" class="button" id="eswebp-guide-reset">'.esc_html($d['reset']).'</button></div>';
        echo '<p id="eswebp-guide-status" role="status" aria-live="polite" data-none="'.esc_attr($d['none']).'" data-found="'.esc_attr($d['found']).'"></p>';
        echo '<h2>'.esc_html($d['index']).'</h2><nav aria-label="'.esc_attr($d['index']).'"><ul class="eswebp-guide-index">';
        foreach ($d['chapters'] as $c) echo '<li data-guide-index="'.esc_attr($c['id']).'"><a href="#eswebp-manual-'.esc_attr($c['id']).'">'.esc_html($c['title']).'</a></li>';
        echo '</ul></nav></div>';
        foreach ($d['chapters'] as $c) {
            $id=sanitize_key($c['id']);
            echo '<section class="eswebp-guide-chapter" id="eswebp-manual-'.esc_attr($id).'" data-guide-chapter="'.esc_attr($id).'"><div class="eswebp-guide-heading"><h2>'.esc_html($c['title']).'</h2>';
            if (isset(self::PAGES[$id]) && $id!=='guide') echo '<a class="button" href="'.esc_url(admin_url('admin.php?page='.self::PAGES[$id])).'">'.esc_html($d['open']).'</a>';
            echo '</div><p class="eswebp-guide-purpose">'.esc_html($c['purpose']).'</p>';
            if (isset(self::PAGES[$id])) self::figure($lang,$id,$c['title'],$d);
            foreach (($c['groups']??[]) as $g) {
                echo '<h3>'.esc_html($g['title']).'</h3><dl class="eswebp-guide-list">';
                foreach ($g['rows'] as $r) echo '<div><dt>'.esc_html($r[0]).'</dt><dd>'.esc_html($r[1]).'</dd></div>';
                echo '</dl>';
            }
            foreach (($c['notes']??[]) as $note) echo '<p class="eswebp-guide-note">'.esc_html($note).'</p>';
            echo '<p class="eswebp-guide-back"><a href="#eswebp-guide-index">'.esc_html($d['back']).'</a></p></section>';
        }
        echo '</div>';
    }
    private static function figure($lang,$id,$title,$d) {
        if (!isset(self::PAGES[$id])) return;
        $rel='assets/guide/'.$lang.'/'.$id.'.webp';
        $path=dirname(__DIR__).'/'.$rel;
        if (!is_file($path)) return;
        $dim=@getimagesize($path); if (!$dim) return;
        $url=plugin_dir_url(dirname(__DIR__).'/eservice-webp-optimizer.php').$rel.'?ver='.ES_WebP::VERSION;
        $alt=$d['image'].' — '.$title;
        echo '<figure class="eswebp-guide-figure"><a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer" aria-label="'.esc_attr($d['zoom'].' — '.$title).'"><img src="'.esc_url($url).'" alt="'.esc_attr($alt).'" width="'.esc_attr($dim[0]).'" height="'.esc_attr($dim[1]).'" loading="lazy" decoding="async"></a><figcaption>'.esc_html($alt).' · <a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html($d['zoom']).'</a></figcaption></figure>';
    }
}
