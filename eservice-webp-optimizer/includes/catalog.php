<?php
defined('ABSPATH') || exit;

final class ESWebP_Catalog {
    const SCHEMA = 2;
    const SCAN = 'eswebp_scan_generation';
    const SCAN_ACTIVE = 'eswebp_scan_active';
    const SCAN_METRICS = 'eswebp_scan_metrics';
    const ACTIVITY = 'eswebp_worker_activity';
    const EXT = '/\.(?:jpe?g|png|webp)$/iD';
    const LIMIT = 12000000;
    private static $roots;
    private static $settings;
    private static $class_cache = [];

    static function table() { global $wpdb; return $wpdb->prefix.'eswebp_files'; }
    static function dirs() { global $wpdb; return $wpdb->prefix.'eswebp_dirs'; }

    static function boot() {
        add_filter('cron_schedules', function ($s) { $s['eswebp_minute']=['interval'=>60,'display'=>(eswebp_t('e-Service ogni minuto'))]; return $s; });
        register_activation_hook(dirname(__DIR__).'/eservice-webp-optimizer.php',[self::class,'install']);
        register_deactivation_hook(dirname(__DIR__).'/eservice-webp-optimizer.php',[ES_WebP::class,'deactivate']);
        add_action('admin_init',[self::class,'upgrade'],5);
        add_action(ES_WebP::JOB,[self::class,'tick']);
        // Remove the obsolete extra worker schedule during upgrade; no anonymous conversion endpoint.
        add_filter('wp_update_attachment_metadata',[self::class,'attachment'],20,2);
        add_action('delete_attachment',[self::class,'deleted']);
        add_action('switch_theme',[self::class,'request_scan']);
    }
    static function upgrade() {
        if (current_user_can('manage_options') && (int)get_option('eswebp_schema',0)!==self::SCHEMA) self::install();
    }
    static function install() {
        if (is_multisite()) wp_die(esc_html(eswebp_t('e-Service WebP richiede per ora un sito WordPress singolo.')));
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $t=self::table(); $d=self::dirs(); $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $t (
id char(64) NOT NULL,
root_key varchar(64) NOT NULL,
rel text NOT NULL,
fingerprint char(64) NOT NULL DEFAULT '',
mtime bigint unsigned NOT NULL DEFAULT 0,
bytes bigint unsigned NOT NULL DEFAULT 0,
manual varchar(12) NOT NULL DEFAULT '',
auto_class varchar(12) NOT NULL DEFAULT '',
ocr_config char(64) NOT NULL DEFAULT '',
ocr_data longtext NULL,
ocr_done text NULL,
ocr_state varchar(12) NOT NULL DEFAULT 'pending',
conv_key char(64) NOT NULL DEFAULT '',
conv_state varchar(12) NOT NULL DEFAULT 'pending',
conv_bytes bigint unsigned NOT NULL DEFAULT 0,
reason varchar(64) NOT NULL DEFAULT '',
generation bigint unsigned NOT NULL DEFAULT 0,
lease char(36) NOT NULL DEFAULT '',
lease_lang varchar(64) NOT NULL DEFAULT '',
lease_until bigint unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
KEY conversion (conv_state,id),
KEY conv_key (conv_key),
KEY ocr (ocr_state,id),
KEY generation (generation)
) $charset;");
        dbDelta("CREATE TABLE $d (
id char(64) NOT NULL,
root_key varchar(64) NOT NULL,
rel text NOT NULL,
pos bigint unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id)
) $charset;");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($d)))!==$d) wp_die(esc_html(eswebp_t('Impossibile creare il catalogo WebP.')));
        if ((int)get_option('eswebp_schema',0)!==self::SCHEMA) {
            $s=ES_WebP::settings(); $old=(array)get_option(ES_WebP::OPT,[]);
            if(!isset($old['doubt_quality']))$s['doubt_quality']=$s['quality'];
            if(!isset($old['fail_quality']))$s['fail_quality']=$s['quality'];
            $dynamic=(array)get_option('eswebp_dynamic_modes',[]);
            // Preserve all beta options, manual classifications and generated files.
            $s['lazy']=(int)(!empty($dynamic['lazy'])||!empty($dynamic['slider'])||get_option('eswebp_generic_enabled',false));
            $s['inline_css']=(int)!empty(get_option('eswebp_extended_modes',[])['background']);
            $s['runtime']=(int)get_option('eswebp_runtime_enabled',false);
            if(!isset($old['ocr_langs']))$s['ocr_langs']=array_values(array_unique(array_merge($s['ocr_langs'],ESWebP_Models::suggestions())));
            update_option(ES_WebP::OPT,$s,false);
            update_option('eswebp_schema',self::SCHEMA,false);
            self::request_scan();
        }
        wp_clear_scheduled_hook('eswebp_extra_tick');
        if (!wp_next_scheduled(ES_WebP::JOB)) wp_schedule_event(time()+60,'eswebp_minute',ES_WebP::JOB);
    }
    static function ready() { return (int)get_option('eswebp_schema',0)===self::SCHEMA; }
    static function settings() { return self::$settings ?? (self::$settings=ES_WebP::settings()); }
    static function reset() { self::$settings=null; self::$roots=null; self::$class_cache=[]; }
    static function roots() {
        if (self::$roots!==null) return self::$roots;
        $s=self::settings(); $u=wp_get_upload_dir(); $r=['uploads'=>[$u['basedir'],$u['baseurl']]];
        if ($s['theme_assets']) {
            $r['theme_'.substr(hash('sha256',get_template()),0,24)]=[get_template_directory(),get_template_directory_uri()];
            if (get_template()!==get_stylesheet()) $r['theme_'.substr(hash('sha256',get_stylesheet()),0,24)]=[get_stylesheet_directory(),get_stylesheet_directory_uri()];
        }
        if ($s['plugin_assets']) foreach ((array)get_option('active_plugins',[]) as $p) {
            $dir=dirname($p);
            if ($dir==='.' || !self::rel_ok($dir) || $dir==='eservice-webp-optimizer') continue;
            $r['plugin_'.substr(hash('sha256',$dir),0,24)]=[WP_PLUGIN_DIR.'/'.$dir,plugins_url($dir)];
        }
        $out=[];
        foreach ($r as $k=>[$dir,$url]) {
            $real=realpath($dir);
            if ($real && is_dir($real) && !is_link($dir)) $out[$k]=[rtrim(wp_normalize_path($real),'/'),rtrim($url,'/')];
        }
        return self::$roots=$out;
    }
    static function rel_ok($rel) {
        return is_string($rel) && strlen($rel)<=2048 && $rel!=='' && !preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f\\\\]|^/|(?:^|/)\.(?=[^/])~',$rel);
    }
    static function hidden($rel) {
        return preg_match('~(?:^|/)(?:eservice-webp-cache|node_modules|\.git|cache|backups?|wpvividbackups|updraft|ai1wm-backups|private|protected|woocommerce_uploads|wc-logs|wflogs)(?:/|$)~i',$rel);
    }
    static function allowed($key,$rel) {
        foreach ((array)(self::settings()['excluded_paths']??[]) as $prefix)
            if(is_string($prefix)&&($rel===$prefix||strpos($rel,$prefix.'/')===0))return false;
        return (bool)apply_filters('eswebp_public_path_allowed',true,$key,$rel);
    }
    static function path($key,$rel,$css=false) {
        $r=self::roots();
        if (!isset($r[$key]) || !self::rel_ok($rel) || self::hidden($rel) || !self::allowed($key,$rel) || !preg_match($css?'/\.css$/iD':self::EXT,$rel)) return false;
        $candidate=$r[$key][0].'/'.$rel;
        if($key==='uploads') {
            $ancestor=dirname($candidate);
            while($ancestor!==$r[$key][0]&&strpos($ancestor,$r[$key][0].'/')===0) {
                if(is_file($ancestor.'/.htaccess')||is_file($ancestor.'/web.config')||is_file($ancestor.'/.private'))return false;
                $ancestor=dirname($ancestor);
            }
        }
        $real=realpath($candidate);
        if (!$real || !is_file($real) || !is_readable($real) || is_link($candidate)) return false;
        $real=wp_normalize_path($real);
        // Reject all symlink aliases, including ancestor links; do not read outside approved roots.
        return $real===$candidate ? $real : false;
    }
    static function location($path) {
        $real=realpath($path);
        if (!$real) return false;
        $real=wp_normalize_path($real);
        foreach (self::roots() as $key=>[$base]) {
            if (strpos($real,$base.'/')!==0) continue;
            $rel=substr($real,strlen($base)+1);
            if (self::path($key,$rel)!==$real) continue;
            return [$key,$rel,$real];
        }
        return false;
    }
    static function id($key,$rel) { return hash('sha256',$key.'|'.$rel); }
    static function url($key,$rel) {
        $r=self::roots(); if (!isset($r[$key])) return false;
        return $r[$key][1].'/'.implode('/',array_map('rawurlencode',explode('/',$rel)));
    }
    static function row($id) {
        global $wpdb;
        if (!self::ready() || !is_string($id) || !preg_match('/^[a-f0-9]{64}$/D',$id)) return null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%s',self::table(),$id),ARRAY_A);
    }
    static function fingerprint($path) {
        clearstatcache(true,$path); $size=@filesize($path);
        if (!$size || $size>20000000) return '';
        $h=@hash_file('sha256',$path);
        return is_string($h)?$h:'';
    }
    static function config() {
        $s=self::settings(); $langs=ESWebP_Models::selected();
        return hash('sha256',wp_json_encode(['v'=>ESWebP_Models::REV,'langs'=>$langs,'threshold'=>(int)$s['ocr_threshold'],'side'=>(int)$s['ocr_max_side'],'engine'=>'tesseract.js-6.0.1/psm11']));
    }
    static function effective($manual,$auto,$valid=true) {
        if (in_array($manual,['photo','text','doubt'],true)) return $manual;
        return $valid && in_array($auto,['text','doubt','failed'],true)?$auto:'doubt';
    }
    static function quality($source) {
        $s=self::settings(); if ($s['mode']==='uniform') return (int)$s['quality'];
        $loc=self::location($source);
        if (!$loc) return (int)$s['doubt_quality'];
        [$key,$rel]=$loc; $id=self::id($key,$rel);
        if (!array_key_exists($id,self::$class_cache)) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            $row=self::ready()?$wpdb->get_row($wpdb->prepare('SELECT manual,auto_class,ocr_config,mtime,bytes FROM %i WHERE id=%s',self::table(),$id),ARRAY_A):null;
            $old=$key==='uploads'?(array)get_option('eswebp_file_classes',[]):[];
            $manual=$row ? $row['manual'] : ($old[$rel]??'');
            $valid=$row && $row['ocr_config']===self::config() && (int)$row['mtime']===(int)@filemtime($source) && (int)$row['bytes']===(int)@filesize($source);
            self::$class_cache[$id]=self::effective($manual,$row['auto_class']??'',$valid);
        }
        $class=self::$class_cache[$id];
        return (int)$s[['photo'=>'photo_quality','text'=>'quality','failed'=>'fail_quality','doubt'=>'doubt_quality'][$class]];
    }
    static function target($path) {
        $loc=self::location($path);
        if (!$loc || !preg_match('/\.(?:jpe?g|png)$/iD',$loc[2])) return false;
        return self::target_for_location($loc,preg_match('/\.png$/iD',$loc[2])?100:self::quality($loc[2]));
    }
    static function target_for_row($path,$row) {
        $s=self::settings();
        $class=self::effective($row['manual'],$row['auto_class'],$row['ocr_config']===self::config());
        $q=preg_match('/\.png$/iD',$path)?100:($s['mode']==='uniform'?(int)$s['quality']:(int)$s[['photo'=>'photo_quality','text'=>'quality','failed'=>'fail_quality','doubt'=>'doubt_quality'][$class]]);
        return self::target_for_location([$row['root_key'],$row['rel'],$path],$q);
    }
    static function target_for_location($loc,$quality) {
        [$key,$rel,$source]=$loc; clearstatcache(true,$source); $stat=@stat($source);
        if (!$stat || !$stat['size']) return false;
        // Exact beta 6 cache key for upload files; namespace theme/plugin paths.
        $identity=$key==='uploads'?$rel:$key.'/'.$rel;
        $hash=hash('sha256','1.2.0|'.$identity.'|'.$stat['mtime'].'|'.$stat['ctime'].'|'.$stat['size'].'|'.$quality);
        [$dir,$url]=ES_WebP::root();
        if (is_link($dir)) return false;
        return [$dir.'/'.$hash.'.webp',$url.'/'.$hash.'.webp',$hash,$stat['size'],$source];
    }
    static function memory_ok($w,$h,$bytes) {
        if ($w<=0 || $h<=0 || $w*$h>self::LIMIT || $bytes>20000000) return false;
        $limit=wp_convert_hr_to_bytes(ini_get('memory_limit'));
        return $limit<=0 || memory_get_usage(true)+$w*$h*12+$bytes*2+16000000<$limit;
    }
    static function request_scan() {
        if (!self::ready()) return false;
        $lock=ES_WebP::lock(); if (!$lock) return false;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        try { return self::start_scan(); } finally { fclose($lock); }
    }
    static function start_scan() {
        global $wpdb; self::reset();
        $gen=max(time(),(int)get_option(self::SCAN,0)+1); $d=self::dirs();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ($wpdb->query($wpdb->prepare('DELETE FROM %i',$d))===false) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        foreach (self::roots() as $key=>$v) $wpdb->insert($d,['id'=>self::id($key,''),'root_key'=>$key,'rel'=>'','pos'=>0]);
        update_option(self::SCAN,$gen,false);
        update_option(self::SCAN_METRICS,['generation'=>$gen,'done'=>0,'started'=>time(),'partial'=>false],false);
        update_option(self::SCAN_ACTIVE,1,false);
        return true;
    }
    static function discover($key,$rel,$gen=0) {
        global $wpdb; $path=self::path($key,$rel);
        if (!$path) return false;
        $id=self::id($key,$rel); $t=self::table();
        $row=self::row($id); $mtime=(int)@filemtime($path); $bytes=(int)@filesize($path);
        // Full rescan hashes every supported, bounded original; no full-image read in PHP memory.
        $fp=self::fingerprint($path); $changed=!$row || $row['conv_state']==='missing' || $row['fingerprint']!==$fp || (int)$row['bytes']!==$bytes || (int)$row['mtime']!==$mtime;
        $values=['mtime'=>$mtime,'bytes'=>$bytes,'fingerprint'=>$fp,'generation'=>$gen?:((int)get_option(self::SCAN,0))];
        if (!$row) {
            $old=$key==='uploads'?(array)get_option('eswebp_file_classes',[]):[];
            $manual=in_array($old[$rel]??'',['photo','text','doubt'],true)?$old[$rel]:'';
            $values+=['id'=>$id,'root_key'=>$key,'rel'=>$rel,'manual'=>$manual];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            if ($wpdb->insert($t,$values)===false) return false;
        } else {
            if ($changed) $values+=['ocr_config'=>'','ocr_data'=>'','ocr_done'=>'','ocr_state'=>'pending','auto_class'=>'','lease'=>'','lease_until'=>0,'conv_state'=>'pending','conv_key'=>'','conv_bytes'=>0,'reason'=>''];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            if ($wpdb->update($t,$values,['id'=>$id])===false) return false;
        }
        unset(self::$class_cache[$id]);
        return $id;
    }
    static function scan_step($deadline,$max=160) {
        global $wpdb; $d=self::dirs(); $g=(int)get_option(self::SCAN,0); $roots=self::roots();
        if (!get_option(self::SCAN_ACTIVE)) return;
        $metrics=(array)get_option(self::SCAN_METRICS,[]);
        // An upgrade can resume a legacy scan without restarting it.
        if ((int)($metrics['generation']??0)!==$g || !isset($metrics['done'])) $metrics=['generation'=>$g,'done'=>0,'started'=>time(),'partial'=>true];
        $count=0;
        try {
        while ($count<$max && microtime(true)<$deadline) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            $job=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i ORDER BY id LIMIT 1',$d),ARRAY_A);
            if (!$job) {
                // Rows of disabled roots remain for classification preservation; mark stale only for accessible roots.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
                foreach ($roots as $key=>$unused) $wpdb->query($wpdb->prepare("UPDATE %i SET conv_state='missing',ocr_state='missing',reason='not_found',lease='',lease_until=0 WHERE generation<>%d AND root_key=%s",self::table(),$g,$key));
                update_option(self::SCAN_ACTIVE,0,false); update_option('eswebp_scan_finished',time(),false); return;
            }
            $key=$job['root_key']; $rel=$job['rel']; $pos=(int)$job['pos'];
            $dir=isset($roots[$key])?$roots[$key][0].($rel!==''?'/'.$rel:''):'';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            if (!$dir || ($rel!=='' && (!self::rel_ok($rel)||self::hidden($rel))) || !is_dir($dir) || wp_normalize_path(realpath($dir)?:'')!==$dir) { $metrics['done']+=(int)($wpdb->delete($d,['id'=>$job['id']])===1); continue; }
            $finish=true;
            try {
                $iter=new DirectoryIterator($dir);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
                if ($pos>0) { try {$iter->seek($pos);} catch (OutOfBoundsException $e) {$metrics['done']+=(int)($wpdb->delete($d,['id'=>$job['id']])===1); continue;} }
                while ($iter->valid()) {
                    if ($count>=$max || microtime(true)>=$deadline) { $finish=false; break; }
                    $count++; $f=$iter->current();
                    if (!$f->isDot() && !$f->isLink()) {
                        $child=($rel!==''?$rel.'/':'').$f->getFilename();
                        if (self::rel_ok($child) && !self::hidden($child) && self::allowed($key,$child)) {
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
                            if ($f->isDir() && !($key==='uploads'&&(is_file($f->getPathname().'/.htaccess')||is_file($f->getPathname().'/web.config')||is_file($f->getPathname().'/.private')))) $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (id,root_key,rel,pos) VALUES (%s,%s,%s,0)',$d,self::id($key,$child),$key,$child));
                            elseif ($f->isFile() && preg_match(self::EXT,$child)) self::discover($key,$child,$g);
                        }
                    }
                    $iter->next(); $pos++;
                }
            } catch (Throwable $e) { self::log('scan_error'); }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            if ($finish) $metrics['done']+=(int)($wpdb->delete($d,['id'=>$job['id']])===1); else $wpdb->update($d,['pos'=>$pos],['id'=>$job['id']]);
        }
        } finally { update_option(self::SCAN_METRICS,$metrics,false); }
    }
    static function attachment($meta,$id) {
        if (!self::ready() || !self::settings()['auto']) return $meta;
        $lock=ES_WebP::lock(); if (!$lock) {update_option('eswebp_rescan_requested',1,false);return $meta;}
        try { foreach (ES_WebP::paths($id,$meta) as $p) if ($loc=self::location($p)) self::discover($loc[0],$loc[1]); }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        finally {fclose($lock);}
        return $meta;
    }
    static function deleted($id) { update_option('eswebp_rescan_requested',1,false); }
    // Explicit, durable operating policy; legacy sites default to their existing automatic mode.
    const WORKFLOW = 'eswebp_bulk_mode';
    const WORKFLOW_REV = 'eswebp_bulk_revision';
    const WORKFLOW_LAST = 'eswebp_bulk_last_complete';
    static function mode() {
        $mode=get_option(self::WORKFLOW,'automatic');
        return in_array($mode,['automatic','scan','ocr','convert','all'],true)?$mode:'automatic';
    }
    static function last_all() {
        $last=get_option(self::WORKFLOW_LAST,[]);
        if (!is_array($last)||empty($last['time'])) return null;
        $out=[]; foreach (['time','revision','auto_revision','total','analyzed','failed','converted','native','skipped','errors'] as $k) $out[$k]=max(0,(int)($last[$k]??0));
        $out['date_label']=ESWebP_I18n::date($out['time']);
        return $out;
    }
    static function workflow($counts=null) {
        $mode=self::mode(); $paused=(bool)get_option('eswebp_hold');
        $active=(bool)get_option(self::SCAN_ACTIVE);
        $finished=(int)get_option('eswebp_scan_finished',0)>0&&!$active;
        $requested=in_array($mode,['automatic','all'],true)&&(bool)get_option('eswebp_rescan_requested');
        if ($counts===null) $counts=self::stats();
        $left=max(0,(int)($counts['total']??0)-(int)($counts['analyzed']??0)-(int)($counts['failed']??0));
        $pending=(int)($counts['pending']??0);
        $scanNeeded=$active||!$finished||$requested;
        $phase='done';
        if ($mode==='all') $phase=$scanNeeded?'scan':($left?'ocr':($pending?'convert':'done'));
        elseif ($mode==='scan') $phase=$active?'scan':'done';
        elseif ($mode==='ocr') $phase=$left?'ocr':'done';
        elseif ($mode==='convert') $phase=$pending?'convert':'done';
        else $phase=$scanNeeded?'scan':($pending?'convert':'done');
        return ['mode'=>$mode,'revision'=>(int)get_option(self::WORKFLOW_REV,0),'paused'=>$paused,'phase'=>$phase,
            'scan_allowed'=>!$paused&&in_array($mode,['automatic','scan','all'],true),
            'ocr_allowed'=>!$paused&&($mode==='ocr'||$mode==='automatic'||($mode==='all'&&!$scanNeeded)),
            'conversion_allowed'=>!$paused&&($mode==='automatic'||$mode==='convert'||($mode==='all'&&!$scanNeeded&&$left===0)),
            'scan_requested'=>$requested,'ocr_remaining'=>$left,'conversion_remaining'=>$pending,'last_all'=>self::last_all()];
    }
    // Server-owned terminal transition. Called ONLY under the shared worker lock.
    // Read-only progress requests never alter the mode. Failed/skipped work is terminal,
    // but an incomplete directory queue, outstanding OCR, conversion or pause blocks completion.
    static function finish_all() {
        if (self::mode()!=='all'||get_option('eswebp_hold')||get_option(self::SCAN_ACTIVE)||get_option('eswebp_rescan_requested')||!(int)get_option('eswebp_scan_finished',0)) return false;
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',self::dirs()))!==0) return false;
        $st=self::stats();
        $total=(int)($st['total']??0);
        if (!array_key_exists('total',$st)||(int)($st['pending']??0)!==0||
            (int)($st['analyzed']??0)+(int)($st['failed']??0)!==$total||
            (int)($st['converted']??0)+(int)($st['native']??0)+(int)($st['skipped']??0)+(int)($st['errors']??0)!==$total) return false;
        $rev=(int)get_option(self::WORKFLOW_REV,0);
        $last=['time'=>time(),'revision'=>$rev,'auto_revision'=>$rev+1,'total'=>$total];
        foreach (['analyzed','failed','converted','native','skipped','errors'] as $k) $last[$k]=(int)($st[$k]??0);
        update_option(self::WORKFLOW_LAST,$last,false);
        update_option(self::WORKFLOW,'automatic',false);
        update_option(self::WORKFLOW_REV,$rev+1,false);
        return true;
    }
    // Must run under the existing shared worker lock. Commands never reset OCR/manual results except explicit retry of conversions.
    static function workflow_command($op) {
        if (!in_array($op,['automatic','scan','ocr','convert','all','pause','resume','retry'],true)) return new WP_Error('workflow',(eswebp_t('Comando non valido.')));
        $before=self::workflow();
        $mode=$before['mode'];
        $next=in_array($op,['automatic','scan','ocr','convert','all'],true)?$op:$mode;
        if (($op==='ocr'||$op==='all'||($op==='resume'&&in_array($mode,['ocr','all'],true)))&&!ESWebP_Models::selected())
            return new WP_Error('workflow',(eswebp_t('Seleziona almeno una lingua in Impostazioni OCR.')));
        if ($op==='retry') {self::invalidate(false);return true;}
        if ($op==='pause') update_option('eswebp_hold',1,false);
        else {
            update_option(self::WORKFLOW,$next,false);
            update_option('eswebp_hold',0,false);
            // Resume an in-flight scan rather than discarding its directory queue.
            if (($op==='scan'&&!get_option(self::SCAN_ACTIVE)) ||
                ($op==='all'&&!get_option(self::SCAN_ACTIVE)&&($mode!=='all'||$before['phase']==='done')) ||
                ($op==='resume'&&in_array($next,['scan','all'],true)&&!(int)get_option('eswebp_scan_finished',0)&&!get_option(self::SCAN_ACTIVE))) {
                delete_option('eswebp_rescan_requested'); self::start_scan();
            }
        }
        update_option(self::WORKFLOW_REV,$before['revision']+1,false);
        return true;
    }
    static function tick() {
        if (!self::ready() || get_option('eswebp_hold') || self::mode()==='ocr' || (self::mode()!=='all'&&!ES_WebP::available())) return;
        $lock=ES_WebP::lock(); if (!$lock) return;
        try {
            // Recheck the operating policy after acquiring the lock.
            if (get_option('eswebp_hold') || self::mode()==='ocr') return;
            // Finalize already-finished sequences (including upgrades from rc.5), even
            // when the server is too busy to encode more images. No browser is required.
            if (self::finish_all()) return;
            if (!ES_WebP::available()) return;
            $mode=self::mode();
            update_option('eswebp_last_tick',time(),false);
            if (in_array($mode,['automatic','all'],true) && !get_option(self::SCAN_ACTIVE) && (get_option('eswebp_rescan_requested') || time()-(int)get_option('eswebp_scan_finished',0)>DAY_IN_SECONDS)) {
                delete_option('eswebp_rescan_requested'); self::start_scan();
            }
            $deadline=microtime(true)+8;
            if (in_array($mode,['automatic','scan','all'],true) && get_option(self::SCAN_ACTIVE)) {
                update_option(self::ACTIVITY,['phase'=>'scan','time'=>time()],false);
                self::scan_step(min($deadline,microtime(true)+3));
            }
            // In all mode, never convert until scanning and every selected OCR pass have ended.
            if ($mode!=='scan'&&($mode!=='all'||self::workflow()['conversion_allowed'])) {
            global $wpdb; $t=self::table();
            $roots=array_keys(self::roots()); if (!$roots) return;
            $in=implode(',',array_fill(0,count($roots),'%s'));
            $args=array_merge([$t],$roots,[(int)self::settings()['batch']]);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only fixed SQL fragments and generated %s placeholders are interpolated; every identifier and value is prepared. Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE conv_state='pending' AND root_key IN ($in) ORDER BY id LIMIT %d",$args),ARRAY_A);
            foreach ($rows as $row) {
                if (microtime(true)>=$deadline || !ES_WebP::available()) break;
                update_option(self::ACTIVITY,['phase'=>'conversion','time'=>time(),'id'=>$row['id']],false);
                self::convert_row($row);
            }
            }
            // Same lock as conversion: no new phase can slip between completion and reset.
            if ($mode==='all') self::finish_all();

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        } finally { delete_option(self::ACTIVITY); fclose($lock); }
        if (get_option('eswebp_cache_dirty') && time()-(int)get_option('eswebp_cache_flushed',0)>600) {update_option('eswebp_cache_flushed',time(),false);self::flush_cache();}
    }
    static function convert_row($row) {
        global $wpdb; $path=self::path($row['root_key'],$row['rel']); $id=$row['id']; $state='skipped'; $after=0; $key=''; $reason='unsupported_or_not_smaller';
        if (!$path) {$state='missing';$reason='not_found';}
        elseif (preg_match('/\.webp$/iD',$path)) {$state='native';$reason='already_webp';}
        elseif (preg_match('/\.png$/iD',$path)&&!class_exists('Imagick')&&ES_WebP::png_alpha($path)&&!ES_WebP::valid(ES_WebP::target($path))) {$reason='png_alpha_lossless_unverified';}
        elseif (!$row['bytes'] || $row['bytes']>20000000) {$reason='size_limit';}
        elseif (($info=@getimagesize($path)) && self::memory_ok($info[0],$info[1],(int)$row['bytes'])) {
            $current=self::fingerprint($path);
            if($current!==$row['fingerprint']) { self::discover($row['root_key'],$row['rel']);return; }
            $target=self::target($path);
            if ($target) {
                $key=$target[2];
                if (ES_WebP::valid($target,true)) $after=(int)filesize($target[0]);
                else {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
                    if (is_file($target[0]) && !is_link($target[0])) @unlink($target[0]); // generated file only
                    $after=ES_WebP::convert($target);
                }
                if ($after && ES_WebP::valid($target,true)) {$state='converted';$reason='';}
                else {
                    $after=0;$reason=ES_WebP::reason()?:'unsupported_or_not_smaller';
                    if(in_array($reason,['encoder_missing','atomic_write_failed','encoder_exception','invalid_encoded_image','cache_symlink'],true))$state='error';
                    if($reason==='source_changed')$state='pending';
                }
            }
        } else {$reason='invalid_or_memory_limit';}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $wpdb->update(self::table(),['conv_key'=>$key,'conv_state'=>$state,'conv_bytes'=>$after,'reason'=>$reason],['id'=>$id]);
        if ($state==='error') self::log($reason);
        if ($state==='converted') self::changed();
    }
    static function manual($id,$class) {
        global $wpdb; $row=self::row($id);
        if (!$row || !in_array($class,['','photo','text','doubt'],true)) return false;
        if (!self::path($row['root_key'],$row['rel'])) return false;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $ok=$wpdb->update(self::table(),['manual'=>$class,'conv_state'=>'pending','conv_bytes'=>0,'reason'=>''],['id'=>$id]);
        if ($ok===false) return false;
        // Keep legacy manual option synchronized for rollback (uploads only).
        if ($row['root_key']==='uploads') {
            $map=(array)get_option('eswebp_file_classes',[]);
            if ($class==='') unset($map[$row['rel']]); else $map[$row['rel']]=$class;
            update_option('eswebp_file_classes',$map,false);
        }
        unset(self::$class_cache[$id]); self::changed(); return true;
    }
    static function invalidate($ocr=false) {
        global $wpdb; $t=self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ($ocr) $wpdb->query($wpdb->prepare("UPDATE %i SET ocr_state='pending',ocr_config='',ocr_data='',ocr_done='',auto_class='',lease='',lease_until=0 WHERE ocr_state<>'missing'",$t));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $wpdb->query($wpdb->prepare("UPDATE %i SET conv_state='pending',conv_bytes=0,reason='' WHERE conv_state<>'missing'",$t));
        self::reset(); self::changed();
    }
    static function changed() {
        // A cheap monotonic generation for runtime/cache integration, flushed periodically.
        update_option('eswebp_cache_dirty',1,false);
    }
    static function flush_cache() {
        delete_option('eswebp_cache_dirty');
        if (function_exists('sg_cachepress_purge_cache')) sg_cachepress_purge_cache();
        if (function_exists('rocket_clean_domain')) rocket_clean_domain();
        if (function_exists('w3tc_flush_all')) w3tc_flush_all();
        if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented third-party integration hook; name must match the provider.
        do_action('litespeed_purge_all');
        do_action('eswebp_cache_changed');
    }
    static function log($message) {
        $logs=(array)get_option('eswebp_logs',[]);
        $logs[]=['time'=>time(),'message'=>sanitize_key($message)];
        update_option('eswebp_logs',array_slice($logs,-100),false);
    }
    static function progress() {
        global $wpdb;
        $st=self::stats();
        $counts=[];
        foreach (['total','analyzed','failed','manual','auto_text','converted','native','skipped','pending','errors','saved','ocr_active'] as $k) $counts[$k]=max(0,(int)($st[$k]??0));
        $generation=(int)get_option(self::SCAN,0);
        $scan_active=(bool)get_option(self::SCAN_ACTIVE);
        $scan_finished=(int)get_option('eswebp_scan_finished',0);
        $metrics=(array)get_option(self::SCAN_METRICS,[]);
        $known=(int)($metrics['generation']??0)===$generation && isset($metrics['done']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $queued=max(0,(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',self::dirs())));
        $activity=(array)get_option(self::ACTIVITY,[]);
        $running=false;
        if (!empty($activity['time']) && time()-(int)$activity['time']<120) {
            $lockfile=ES_WebP::root()[0].'/.worker.lock';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local file descriptor required for bounded reads or flock; no URL or arbitrary path.
            if (is_file($lockfile) && !is_link($lockfile) && ($probe=@fopen($lockfile,'rb'))) {
                $running=!flock($probe,LOCK_SH|LOCK_NB);
                if (!$running) flock($probe,LOCK_UN);
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
                fclose($probe);
            }
        }
        $phase=$running?($activity['phase']??''):'';
        $converting=0;
        if ($phase==='conversion' && !empty($activity['id'])) {
            $row=self::row($activity['id']);
            if ($row && $row['conv_state']==='pending' && isset(self::roots()[$row['root_key']])) $converting=1;
        }
        $last=(int)get_option('eswebp_last_tick',0);
        return [
            'counts'=>$counts,
            'saved_label'=>ESWebP_I18n::bytes($counts['saved'],2),
            'scan'=>['active'=>$scan_active,'finished'=>$scan_finished>0&&!$scan_active&&$queued===0,'generation'=>$generation,
                'queued'=>$queued,'done'=>$known?max(0,(int)$metrics['done']):0,
                'tracked'=>$known,'partial'=>!$known||!empty($metrics['partial'])],
            'worker'=>['phase'=>$phase,'converting'=>$converting,'paused'=>(bool)get_option('eswebp_hold'),'available'=>ES_WebP::available(),
                'last'=>$last,'last_label'=>$last?ESWebP_I18n::date($last):(eswebp_t('mai')),
                'last_age'=>$last?max(0,time()-$last):null,
                'cron_disabled'=>defined('DISABLE_WP_CRON') && DISABLE_WP_CRON],
            'languages'=>count(ESWebP_Models::selected()),
            'workflow'=>self::workflow($counts),
        ];
    }

    static function stats() {
        global $wpdb; $t=self::table(); $roots=array_keys(self::roots()); if (!$roots) return [];
        $in=implode(',',array_fill(0,count($roots),'%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only fixed SQL fragments and generated %s placeholders are interpolated; every identifier and value is prepared. Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        return $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total, SUM(ocr_state='done') analyzed,SUM(ocr_state='failed') failed,SUM(manual<>'') manual,SUM(auto_class='text') auto_text,SUM(conv_state='converted') converted,SUM(conv_state='native') native,SUM(lease<>'' AND lease_until >= %d AND ocr_state='pending') ocr_active,SUM(conv_state='skipped') skipped,SUM(conv_state='error') errors,SUM(conv_state='pending') pending,SUM(CASE WHEN conv_state='converted' THEN bytes-conv_bytes ELSE 0 END) saved FROM %i WHERE root_key IN ($in) AND conv_state<>'missing'",array_merge([time(),$t],$roots)),ARRAY_A)?:[];
    }
}
