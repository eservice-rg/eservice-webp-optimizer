<?php
defined('ABSPATH') || exit;
final class ESWebP_Frontend {
    private static $memo=[];
    private static $css_memo=[];
    private static $need_scan=false;
    private static $css_count=0;
    private static $runtime_data='';
    static function boot() {
        add_action('template_redirect',[self::class,'start'],0);
        add_action('wp_enqueue_scripts',[self::class,'assets'],1);
        add_action('wp_head',[self::class,'print_runtime_data'],5);
        add_action('rest_api_init',function(){
            register_rest_route('eswebp/v1','/lookup',['methods'=>'POST','permission_callback'=>'__return_true','callback'=>[self::class,'lookup']]);
        });
        add_filter('wp_get_attachment_image',function($html,$id) {
            if (self::eligible() && ESWebP_Catalog::settings()['woocommerce'] && function_exists('is_woocommerce') && (is_woocommerce()||is_cart()||is_checkout())) return ES_WebP::picture($html,$id);
            return $html;
        },20,2);
        add_action('wp_footer',function(){
            if (self::eligible() && ESWebP_Catalog::settings()['woocommerce']) ES_WebP::sync_variations();
        },30);
        add_action('shutdown',function(){
            if (self::$need_scan && !get_option(ESWebP_Catalog::SCAN_ACTIVE)) update_option('eswebp_rescan_requested',1,false);
        });
    }
    static function eligible() {
        return !is_admin()&&!is_feed()&&!is_preview()&&!is_trackback()&&!wp_doing_ajax()&&!(defined('REST_REQUEST')&&REST_REQUEST)&&ESWebP_Catalog::settings()['serve']&&ESWebP_Catalog::ready();
    }
    static function base() {
        // WordPress request path, not untrusted HTTP_HOST.
        $home=wp_parse_url(home_url('/'));
        $request=isset($_SERVER['REQUEST_URI'])&&is_string($_SERVER['REQUEST_URI'])?wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])),PHP_URL_PATH):'';
        return $home['scheme'].'://'.$home['host'].(isset($home['port'])?':'.$home['port']:'').($request&&$request[0]==='/'?$request:($home['path']??'/'));
    }
    static function absolute($value,$base=null) {
        if (!is_string($value)||$value===''||strlen($value)>4096||preg_match('/[\x00-\x20\x7f\\\\]/',$value)) return false;
        $base=$base?:self::base();$p=wp_parse_url($base);if (!$p||empty($p['host'])||empty($p['scheme']))return false;
        $prefix=$p['scheme'].'://'.$p['host'].(isset($p['port'])?':'.$p['port']:'');
        if(strpos($value,'//')===0)$value=$p['scheme'].':'.$value;
        elseif(!preg_match('/^[a-z][a-z0-9+.-]*:/i',$value)) {
            if ($value[0]==='/') $value=$prefix.$value;
            else $value=$prefix.preg_replace('~/[^/]*$~','/',$p['path']??'/').$value;
        }
        $parts=wp_parse_url($value); if(!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))return false;
        $path=$parts['path']??'/'; $seg=[];
        foreach(explode('/',$path) as $i=>$x) {
            if ($x===''||$x==='.')continue;
            if ($x==='..') {if (!$seg)return false;array_pop($seg);continue;}
            if (preg_match('~(?:%2e|%2f|%5c|%00)~i',$x)) return false;
            $seg[]=$x;
        }
        $path='/'.implode('/',$seg).(substr($path,-1)==='/'&&$seg?'/':'');
        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port'])?':'.$parts['port']:'').$path.(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
    }
    static function resolve($url,$base=null,$css=false) {
        $abs=self::absolute($url,$base);if(!$abs)return false;
        $p=wp_parse_url($abs); if(!$css&&(isset($p['query'])||isset($p['fragment'])))return false;
        foreach(ESWebP_Catalog::roots() as $key=>[$dir,$rooturl]) {
            $r=wp_parse_url($rooturl);if (!$r||strtolower($p['host'])!==strtolower($r['host']??'')||($p['port']??null)!==($r['port']??null)) continue;
            $prefix=rtrim($r['path']??'','/').'/'; $pathname=$p['path']??'';
            if(strpos($pathname,$prefix)!==0)continue;
            $rel=rawurldecode(substr($pathname,strlen($prefix)));
            if (!($path=ESWebP_Catalog::path($key,$rel,$css)))continue;
            return [$key,$rel,$path,$abs];
        }
        return false;
    }
    static function webp($url,$base=null,$discover=true) {
        if(!is_string($url))return false;
        $key=($base?:'').'|'.$url;
        if(array_key_exists($key,self::$memo))return self::$memo[$key];
        $found=self::resolve($url,$base);
        $w=false;
        if($found && ($t=ES_WebP::target($found[2]))) {
            if(ES_WebP::valid($t)) $w=$t[1];
            elseif($discover&&ESWebP_Catalog::settings()['demand']&&!ESWebP_Catalog::row(ESWebP_Catalog::id($found[0],$found[1]))) self::$need_scan=true;
        }
        return self::$memo[$key]=$w;
    }
    static function srcset($set,$base=null) {
        if (!is_string($set)||trim($set)==='')return false;
        $out=[];
        foreach(explode(',',$set) as $part) {
            if(!preg_match('~^(\S+)(?:\s+(\d+w|\d+(?:\.\d+)?x))?$~',trim($part),$m))return false;
            $w=self::webp($m[1],$base);if(!$w)return false;
            $out[]=$w.(isset($m[2])?' '.$m[2]:'');
        }
        return implode(', ',$out);
    }
    static function assets() {
        if(!self::eligible()||!class_exists('WP_HTML_Tag_Processor'))return;
        $s=ESWebP_Catalog::settings();
        $url=plugin_dir_url(dirname(__DIR__).'/eservice-webp-optimizer.php');
        if($s['markup']||$s['woocommerce']||$s['external_css']) wp_enqueue_script('eswebp-fallback',$url.'assets/fallback.js',[],ES_WebP::VERSION,false);
        if($s['lazy']||$s['runtime']) wp_enqueue_script('eswebp-runtime',$url.'assets/runtime.js',[],ES_WebP::VERSION,false);
    }
    static function start() {
        if(!self::eligible()||!class_exists('WP_HTML_Tag_Processor'))return;
        $s=ESWebP_Catalog::settings();
        if(!$s['markup']&&!$s['inline_css']&&!$s['external_css']&&!$s['lazy']&&!$s['runtime'])return;
        // WordPress owns the response buffer (6.9+). Never open or close
        // another component's buffer, including when core buffering is disabled.
        if (function_exists('wp_start_template_enhancement_output_buffer')) {
            add_filter('wp_template_enhancement_output_buffer',[self::class,'markup'],20);
        } else {
            // Older core versions: process only complete, supported fragments.
            add_filter('the_content',[self::class,'fragment'],99);
            add_filter('widget_text_content',[self::class,'fragment'],99);
            add_filter('post_thumbnail_html',[self::class,'fragment'],99);
            add_filter('style_loader_tag',[self::class,'stylesheet_markup'],20);
        }
    }
    static function picture($html) {
        $t=new WP_HTML_Tag_Processor($html);
        if(!$t->next_tag('IMG'))return $html;
        foreach(['data-src','data-srcset','data-lazy-src','data-lazy-srcset','data-lazyload','data-original'] as $a)if($t->get_attribute($a))return $html;
        $class=(string)$t->get_attribute('class');
        // Explicit opt-out and slider/shop dynamic images retain the tag structure.
        if(preg_match('~woocommerce|variation|rev-slide|rs-layer|sr7-|swiper|slick|no-eswebp|skip-lazy~i',$class))return $html;
        $src=$t->get_attribute('src');$w=self::webp($src);
        if(!$w)return $html;
        $set=$t->get_attribute('srcset');$sizes=$t->get_attribute('sizes');
        if(is_string($set)&&$set!=='') { $w=self::srcset($set);if(!$w)return $html; }
        $source='<source type="image/webp" srcset="'.esc_attr($w).'"';
        if(is_string($sizes)&&$sizes!=='')$source.=' sizes="'.esc_attr($sizes).'"';
        return '<picture class="eswebp-picture" style="display:contents">'.$source.'>'.$html.'</picture>';
    }
    static function css_escape($v) {return str_replace(['\\','"',"\r","\n","\f"],['\\\\','\\"','\\d ','\\a ','\\c '],$v);}
    static function backgrounds($css,$base=null) {
        // Only single-URL declarations. Preserve the full shorthand (position, size,
        // repeat, color, attachment) and append a separate image override.
        $pattern= '~(?:/\*.*?\*/|"(?:\\\\.|[^"\\\\])*"|\x27(?:\\\\.|[^\x27\\\\])*\x27)(*SKIP)(*F)|(^|[;{])([ \t\r\n]*background(?:-image)?\s*:\s*)([^;{}]+)(?=;|}|$)~ims' ;
        return preg_replace_callback($pattern,function($m)use($base){
            $value=$m[3];
            if(preg_match('/(?:image-set|gradient|var)\s*\(/i',$value))return $m[0];
            $rx='~url\(\s*(["\x27]?)([^"\x27()\s;{}]+)\1\s*\)~i';
            if(preg_match_all($rx,$value,$urls)!==1)return $m[0];
            $url=$urls[2][0];$rest=trim(str_replace($urls[0][0],'',$value));
            $important=(bool)preg_match('/!important\s*$/i',$rest);
            $rest=trim(preg_replace('/!important\s*$/i','',$rest));
            if(stripos($m[2],'background-image')!==false && $rest!=='')return $m[0];
            if(strpbrk($rest,",()\"'")!==false)return $m[0];
            $w=self::webp($url,$base);if(!$w)return $m[0];
            $type=preg_match('/\.png$/i',$url)?'image/png':'image/jpeg';
            return $m[0].';background-image:image-set(url("'.self::css_escape($w).'") type("image/webp"),url("'.self::css_escape($url).'") type("'.$type.'"))'.($important?' !important':'');
        },$css)??$css;
    }
    static function markup($html) {
        if(!is_string($html)||strlen($html)>4000000||stripos($html,'<html')===false)return $html;
        if(!self::eligible()||!class_exists('WP_HTML_Tag_Processor'))return $html;
        $html=self::fragment($html);
        $html=self::stylesheet_markup($html);
        if(self::$runtime_data!=='' && strpos($html,self::$runtime_data)!==false) {
            $data=self::runtime_data(self::runtime_map($html));
            $html=str_replace(self::$runtime_data,$data,$html);
        }
        return $html;
    }
    static function fragment($html) {
        if(!is_string($html)||strlen($html)>4000000||!self::eligible()||!class_exists('WP_HTML_Tag_Processor'))return $html;
        $s=ESWebP_Catalog::settings();
        if($s['markup']&&! (function_exists('is_woocommerce')&&(is_woocommerce()||is_cart()||is_checkout()))) {
            $html=preg_replace_callback('~<!--.*?-->|<(script|style|textarea|template|picture|noscript|svg|rs-module|sr7-module)\b[^>]*>.*?</\1\s*>|<img\b(?:[^>"\x27]|"[^"]*"|\x27[^\x27]*\x27)*>~is',function($m){return stripos($m[0],'<img')===0?self::picture($m[0]):$m[0];},$html)??$html;
        }
        if($s['inline_css']) {
            $t=new WP_HTML_Tag_Processor($html);
            while($t->next_tag()){
                $style=$t->get_attribute('style');if(is_string($style)&&stripos($style,'image-set(')===false) {
                    $new=self::backgrounds($style);if($new!==$style)$t->set_attribute('style',$new);
                }
            }
            $html=$t->get_updated_html();
        }
        return $html;
    }
    static function stylesheet_markup($html) {
        if(!is_string($html)||strlen($html)>4000000||!self::eligible()||!class_exists('WP_HTML_Tag_Processor'))return $html;
        if(ESWebP_Catalog::settings()['external_css']) {
            $t=new WP_HTML_Tag_Processor($html);
            while($t->next_tag('LINK')) {
                if(strtolower((string)$t->get_attribute('rel'))!=='stylesheet'||$t->get_attribute('integrity')!==null||$t->get_attribute('crossorigin')!==null||$t->get_attribute('data-eswebp-css-original')!==null)continue;
                $href=$t->get_attribute('href');if(!is_string($href))continue;
                $w=self::stylesheet($href);
                if($w!==$href){$t->set_attribute('data-eswebp-css-original',$href);$t->set_attribute('href',$w);}
            }
            $html=$t->get_updated_html();
        }
        return $html;
    }
    private static function runtime_data($map) {
        $s=ESWebP_Catalog::settings();
        $json=wp_json_encode(['map'=>(object)$map,'lookup'=>rest_url('eswebp/v1/lookup'),'lazy'=>(bool)$s['lazy'],'runtime'=>(bool)$s['runtime']],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        return wp_get_inline_script_tag($json,['id'=>'eswebp-runtime-data','type'=>'application/json']);
    }
    static function print_runtime_data() {
        if(!self::eligible()||!class_exists('WP_HTML_Tag_Processor')||self::$runtime_data!=='')return;
        $s=ESWebP_Catalog::settings();
        if(!$s['lazy']&&!$s['runtime'])return;
        // Printed before the enqueued head script. REST lookup is the fallback
        // when full-template processing is not available or disabled by core.
        self::$runtime_data=self::runtime_data([]);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated by wp_get_inline_script_tag with JSON_HEX flags.
        echo self::$runtime_data;
    }
    static function runtime_map($html) {
        // Only embed mappings of URLs present on this page, not the site's whole media inventory.
        $out=[];$t=new WP_HTML_Tag_Processor($html);$count=0;
        while($t->next_tag() && $count<400) {
            $urls=[];
            foreach(['src','data-src','data-lazy-src','data-original','data-lazyload','data-bg','data-bgimage','data-background','data-background-image'] as $a) {
                $v=$t->get_attribute($a);if(is_string($v))$urls[]=$v;
            }
            foreach(['srcset','data-srcset','data-lazy-srcset'] as $a) {
                $v=$t->get_attribute($a);if(is_string($v)) foreach(explode(',',$v) as $p) if(preg_match('/^\s*(\S+)/',$p,$m))$urls[]=$m[1];
            }
            $style=$t->get_attribute('style');if(is_string($style)&&preg_match_all('~url\(\s*["\x27]?([^"\x27()\s]+)["\x27]?\s*\)~i',$style,$m))$urls=array_merge($urls,$m[1]);
            foreach($urls as $v) {
                $abs=self::absolute($v);if(!$abs||isset($out[$abs]))continue;
                if(++$count>400)break;
                if($w=self::webp($v))$out[$abs]=$w;
            }
        }
        // Dynamic asset URLs encoded as plain strings in existing slider/gallery configuration.
        if($count<400 && preg_match_all('~["\x27]((?:https?://|//|/)[^"\x27<>\s]{1,2048}\.(?:jpe?g|png))["\x27]~i',str_replace('\\/','/',$html),$matches)) {
            foreach(array_unique($matches[1]) as $v) {
                if(++$count>400)break;
                $abs=self::absolute($v);if($abs&&!isset($out[$abs])&&($w=self::webp($v)))$out[$abs]=$w;
            }
        }
        return $out;
    }
    static function lookup($request) {
        $s=ESWebP_Catalog::settings();
        if(!self::ready_for_lookup($s))return new WP_REST_Response([],200);
        // Read-only, bounded resolution of caller-supplied public image URLs. Never fetch network or convert.
        if(strlen($request->get_body())>40000)return new WP_Error('eswebp_size','Request too large',['status'=>413]);
        $urls=$request->get_param('urls');
        if(!is_array($urls)||count($urls)>20)return new WP_Error('eswebp_urls','Invalid URL list',['status'=>400]);
        $result=[];
        foreach($urls as $v) {
            if(!is_string($v)||strlen($v)>2048||!preg_match('~^https?://~i',$v))continue;
            if($w=self::webp($v,null,false))$result[$v]=$w;
        }
        $r=new WP_REST_Response((object)$result,200);$r->header('Cache-Control','private, no-store');return $r;
    }
    static function ready_for_lookup($s) {return ESWebP_Catalog::ready()&&$s['serve']&&($s['runtime']||$s['lazy']);}
    static function stylesheet($url) {
        if(!self::eligible()||!ESWebP_Catalog::settings()['external_css']||!is_string($url))return $url;
        if(isset(self::$css_memo[$url]))return self::$css_memo[$url];
        $result=self::css_copy($url);
        return self::$css_memo[$url]=$result?:$url;
    }
    static function css_copy($url) {
        $r=self::resolve($url,null,true);if(!$r||self::$css_count++>=8)return false;
        $path=$r[2];$size=@filesize($path);if(!$size||$size>300000)return false;
        $css=@file_get_contents($path);if(!$css||stripos($css,'background')===false||stripos($css,'@import')!==false||preg_match('/sourceMappingURL|image-set\s*\(/i',$css))return false;
        // Don't modify files with escapes or constructs whose URL rebasing is ambiguous.
        // Match comments and strings as whole tokens so URL() within them is untouched.
        $safe=true;
        $pattern= '~(/\*.*?\*/|"(?:\\\\.|[^"\\\\])*"|\x27(?:\\\\.|[^\x27\\\\])*\x27)|url\(\s*(?:"([^"\\\\]*)"|\x27([^\x27\\\\]*)\x27|([^\s"\x27()\\\\]+))\s*\)~is';
        $unparsed=preg_replace($pattern,'',$css);
        if(!is_string($unparsed)||preg_match('/url\s*\(/i',$unparsed))return false;
        $rebased=preg_replace_callback($pattern,function($m)use($r,&$safe){
            if($m[1]!=='')return $m[0];
            $v=$m[2]??'';if($v==='')$v=$m[3]??'';if($v==='')$v=$m[4]??'';
            if($v===''||$v[0]==='#'){$safe=false;return $m[0];}
            if(preg_match('~^(?:data:|https?:|//)~i',$v))return $m[0];
            $abs=self::absolute($v,$r[3]);if(!$abs){$safe=false;return $m[0];}
            return 'url("'.self::css_escape($abs).'")';
        },$css);
        if(!$safe||!is_string($rebased))return false;
        $new=self::backgrounds($rebased,$r[3]);if($new===$rebased)return false;
        [$dir,$base]=ES_WebP::root();if(is_link($dir)||!wp_mkdir_p($dir))return false;
        $name='style-'.hash('sha256',$r[3].'|'.$new).'.css';$file=$dir.'/'.$name;
        if(is_link($file))return false;
        if(!is_file($file)){
            $lock=ES_WebP::lock();if(!$lock)return false;
            $tmp=$file.'.'.wp_generate_password(12,false,false).'.tmp';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same-directory atomic publication; WP_Filesystem move can fall back to a non-atomic copy.
            try {if(!is_file($file)&&file_put_contents($tmp,$new,LOCK_EX)===strlen($new))rename($tmp,$file);}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.unlink_unlink -- Close the local descriptor and release flock in every exit path. Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
            finally {if(is_file($tmp))unlink($tmp);fclose($lock);}
        }
        return is_file($file)&&!is_link($file)?$base.'/'.$name:false;
    }
}
