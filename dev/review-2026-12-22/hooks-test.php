<?php
define('ABSPATH','/');
class WP_HTML_Tag_Processor {
    private $html, $seen=false;
    function __construct($s){$this->html=$s;}
    function next_tag($name=null){if($this->seen)return false;$this->seen=true;return stripos($this->html,'<img')!==false;}
    function get_attribute($a){return preg_match('~\\b'.preg_quote($a,'~').'="([^"]*)"~i',$this->html,$m)?$m[1]:null;}
}
class ESWebP_Catalog {
    public static $s=['serve'=>1,'markup'=>1,'inline_css'=>0,'external_css'=>0,'lazy'=>1,'runtime'=>0,'woocommerce'=>0];
    static function settings(){return self::$s;}
    static function ready(){return true;}
    static function roots(){return [];}
}
class WP_Error {public $code; function __construct($code,$m){$this->code=$code;}}
class ES_WebP { static function root(){return ['/tmp/cache','https://example.test/cache'];} }
function add_filter($hook,$cb,$p=10){$GLOBALS['hooks'][$hook]=$cb;}
function is_admin(){return $GLOBALS['admin']??false;}
function is_feed(){return false;} function is_preview(){return false;} function is_trackback(){return false;} function wp_doing_ajax(){return false;}
function wp_json_encode($v,$flags){return json_encode($v,$flags);}
function wp_get_inline_script_tag($json,$attrs){return '<script id="'.$attrs['id'].'" type="'.$attrs['type'].'">'.$json.'</script>';}
function rest_url($p){return 'https://example.test/wp-json/'.$p;}
function esc_attr($v){return htmlspecialchars($v,ENT_QUOTES);}
function esc_url_raw($u){return $u;} function wp_unslash($u){return $u;}
function wp_parse_url($u,$component=-1){return parse_url($u,$component);}
function home_url($p){return 'https://example.test'.$p;}
function get_option($k,$d=false){return $GLOBALS['options'][$k]??$d;}
function wp_normalize_path($p){return $p;}
function wp_mkdir_p($p){return is_dir($p)||mkdir($p,0777,true);}
function eswebp_t($s){return $s;}
function wp_safe_remote_get($u,$a){$GLOBALS['requests']++;return new WP_Error('network','blocked for test');}
function is_wp_error($v){return $v instanceof WP_Error;}
function wp_generate_password($l,$a,$b){return 'test123';}
function check($b,$m){if(!$b)throw new RuntimeException($m);echo "PASS $m\n";}
require '/plugin/includes/frontend.php';
require '/plugin/includes/models.php';
if (PHP_VERSION_ID>=80000) {function wp_start_template_enhancement_output_buffer(){}}
ob_start();$level=ob_get_level();
$GLOBALS['hooks']=[];ESWebP_Frontend::start();
$ok=ob_get_level()===$level&&ob_get_contents()==='';ob_end_clean();
check($ok,'frontend does not alter an existing buffer');
if(PHP_VERSION_ID>=80000) check(isset($GLOBALS['hooks']['wp_template_enhancement_output_buffer'])&&!isset($GLOBALS['hooks']['the_content']),'6.9+ core template filter only');
else check(isset($GLOBALS['hooks']['the_content'],$GLOBALS['hooks']['post_thumbnail_html'],$GLOBALS['hooks']['widget_text_content'],$GLOBALS['hooks']['style_loader_tag'])&&!isset($GLOBALS['hooks']['wp_template_enhancement_output_buffer']),'legacy fragment and style hooks only');
$GLOBALS['hooks']=[];$GLOBALS['admin']=true;ESWebP_Frontend::start();check(!$GLOBALS['hooks'],'no public filters in admin');$GLOBALS['admin']=false;
$memo=new ReflectionProperty(ESWebP_Frontend::class,'memo');$memo->setAccessible(true);$memo->setValue(null,['|/test.jpg'=>'/cache/test.webp']);
$img='<img src="/test.jpg" alt="Example" width="100">';
$result=ESWebP_Frontend::fragment($img);
check(strpos($result,'<picture')===0&&strpos($result,$img)!==false,'picture retains original image exact markup and ALT');
check(ESWebP_Frontend::fragment($result)===$result,'picture is idempotent');
check(ESWebP_Frontend::fragment('<script>var x=\'<img src="/test.jpg">\';</script>')==='<script>var x=\'<img src="/test.jpg">\';</script>','script remains unchanged');
check(ESWebP_Frontend::fragment('<img src="/missing.jpg">')==='<img src="/missing.jpg">','missing WebP falls back to original');
ob_start();ESWebP_Frontend::print_runtime_data();ESWebP_Frontend::print_runtime_data();$data=ob_get_clean();
check(substr_count($data,'eswebp-runtime-data')===1&&strpos($data,'wp-json')!==false,'runtime configuration emitted once with REST fallback');
check(ESWebP_Frontend::markup('{"data":"hello"}')==='{"data":"hello"}','non-HTML unchanged');
check(!ESWebP_Models::consent(),'OCR remote download consent defaults to off');
check(ESWebP_Models::vendor_ok(),'bundled OCR integrity');
check(count(ESWebP_Models::all())===161,'161 OCR models');
ESWebP_Catalog::$s['ocr_langs']=['eng'];$GLOBALS['requests']=0;
$r=ESWebP_Models::download('eng');check($r instanceof WP_Error&&$r->code==='consent_required'&&$GLOBALS['requests']===0,'no model HTTP request without consent');
$r=ESWebP_Models::download('../eng');check($r instanceof WP_Error&&$r->code==='language'&&$GLOBALS['requests']===0,'rejects unselected/path traversal model');
$GLOBALS['options'][ESWebP_Models::CONSENT_OPTION]=ESWebP_Models::CONSENT_SCOPE;check(ESWebP_Models::consent(),'explicit consent recognized');
$GLOBALS['options'][ESWebP_Models::CONSENT_OPTION]='revoked';check(!ESWebP_Models::consent(),'revocation recognized');
