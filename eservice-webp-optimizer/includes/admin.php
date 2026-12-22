<?php
defined('ABSPATH') || exit;

final class ESWebP_Admin {
    const AJAX='eswebp_v2';
    private static $pages=['eswebp'=>'Dashboard','eswebp-settings'=>'Impostazioni generali','eswebp-bulk'=>'Conversione massiva','eswebp-review'=>'WebP classificazione','eswebp-ocr'=>'Impostazioni OCR e lingue','eswebp-compat'=>'Compatibilità','eswebp-diagnostics'=>'Diagnostica e log','eswebp-cache'=>'Gestione cache','eswebp-language'=>'Lingua / Language','eswebp-guide'=>'Guida'];
    static function boot() {
        add_action('admin_menu',[self::class,'menu']);
        add_action('admin_enqueue_scripts',[self::class,'assets']);
        add_action('admin_post_eswebp_v2',[self::class,'post']);
        add_action('wp_ajax_'.self::AJAX,[self::class,'ajax']);
        add_action('wp_ajax_eswebp_model',[self::class,'serve_model']);
        add_filter('attachment_fields_to_edit',[self::class,'media_field'],10,2);
        add_filter('attachment_fields_to_save',[self::class,'media_save'],10,2);
    }
    static function menu() {
        add_menu_page('e-Service WebP Optimizer','e-Service WebP','manage_options','eswebp',[self::class,'page'],'dashicons-format-image',58);
        foreach (self::$pages as $slug=>$label) add_submenu_page('eswebp',eswebp_t($label),eswebp_t($label),'manage_options',$slug,[self::class,'page']);
    }
    static function page_key() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation/filter/notice; model streaming is authorized by auth() before reading.
        $p=isset($_GET['page'])&&is_string($_GET['page'])?sanitize_key(wp_unslash($_GET['page'])):'eswebp';
        return isset(self::$pages[$p])?$p:'eswebp';
    }
    static function assets($hook) {
        if (!current_user_can('manage_options') || strpos($hook,'eswebp')===false) return;
        $url=plugin_dir_url(dirname(__DIR__).'/eservice-webp-optimizer.php');
        wp_enqueue_style('eswebp-ui',$url.'assets/admin.css',[],ES_WebP::VERSION);
        $page=self::page_key();
        if ($page==='eswebp-guide') {
            wp_enqueue_style('eswebp-guide',$url.'assets/guide.css',[],ES_WebP::VERSION);
            wp_enqueue_script('eswebp-guide',$url.'assets/guide.js',[],ES_WebP::VERSION,true);
        }
        if (in_array($page,['eswebp','eswebp-bulk'],true)) {
            wp_enqueue_script('eswebp-progress-ui',$url.'assets/progress.js',[],ES_WebP::VERSION,true);
            wp_localize_script('eswebp-progress-ui','ESWebPProgress',['ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce(self::AJAX),'locale'=>ESWebP_I18n::locale(),'strings'=>ESWebP_I18n::dictionary()]);
        }
        if (in_array($page,['eswebp-bulk','eswebp-review','eswebp-ocr'],true)) {
            if ($page==='eswebp-bulk' && ESWebP_Models::vendor_ok()) wp_enqueue_script('eswebp-tesseract',$url.'assets/vendor/tesseract.min.js',[],'6.0.1',true);
            wp_enqueue_script('eswebp-admin',$url.'assets/admin.js',[],ES_WebP::VERSION,true);
            wp_localize_script('eswebp-admin','ESWebPAdmin',[
                'ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce(self::AJAX),'vendor'=>$url.'assets/vendor/',
                'locale'=>ESWebP_I18n::locale(),'strings'=>ESWebP_I18n::dictionary(),'langs'=>ESWebP_Models::selected(),'maxSide'=>(int)ESWebP_Catalog::settings()['ocr_max_side'],'page'=>$page,'remoteConsent'=>ESWebP_Models::consent(),
            ]);
        }
    }
    static function a($key,$default='') {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared getter used by nonce/capability-checked POST handlers, including the nonce parameter itself.
        return isset($_POST[$key])&&is_string($_POST[$key])?sanitize_textarea_field(wp_unslash($_POST[$key])):$default;
    }
    static function form($cmd) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="eswebp-form">';
        wp_nonce_field(self::AJAX);
        echo '<input type="hidden" name="action" value="eswebp_v2"><input type="hidden" name="cmd" value="'.esc_attr($cmd).'"><input type="hidden" name="page" value="'.esc_attr(self::page_key()).'">';
    }
    static function button($cmd,$label,$primary=false) {
        self::form($cmd);submit_button($label,$primary?'primary':'secondary','submit',false);echo '</form>';
    }
    static function post() {
        if (!current_user_can('manage_options')) wp_die(esc_html(eswebp_t('Accesso negato.')),'',['response'=>403]);
        if (!wp_verify_nonce(self::a('_wpnonce'),self::AJAX)) wp_die(esc_html(eswebp_t('Accesso negato o sessione scaduta.')),'',['response'=>403]);
        $cmd=sanitize_key(self::a('cmd')); $page=sanitize_key(self::a('page')); $notice='ok';
        // Language is an independent preference: no conversion lock, cache invalidation or OCR reset.
        if ($cmd==='ui_language') {
            $value=self::a('ui_language');
            if (!in_array($value,['auto','it','en'],true)) wp_die(esc_html(eswebp_t('Lingua dell’interfaccia non valida.')), '', ['response'=>400]);
            update_option(ESWebP_I18n::OPTION,$value,false);
            wp_safe_redirect(add_query_arg(['page'=>'eswebp-language','eswebp_notice'=>'language'],admin_url('admin.php'))); exit;
        }
        // Explicit and independent site-wide opt-in; settings, OCR and activation never grant it.
        if (in_array($cmd,['ocr_consent_grant','ocr_consent_revoke'],true)) {
            update_option(ESWebP_Models::CONSENT_OPTION,$cmd==='ocr_consent_grant'?ESWebP_Models::CONSENT_SCOPE:'revoked',false);
            wp_safe_redirect(add_query_arg(['page'=>'eswebp-ocr','eswebp_notice'=>'ok'],admin_url('admin.php'))); exit;
        }
        if (!ESWebP_Catalog::ready()) wp_die(esc_html(eswebp_t('Catalogo non inizializzato.')));
        if ($cmd==='tick') ESWebP_Catalog::tick();
        elseif ($cmd==='purge_page_cache') ESWebP_Catalog::flush_cache();
        else {
            $lock=ES_WebP::lock(); if (!$lock) wp_die(esc_html(eswebp_t('Worker occupato, riprova fra pochi secondi.')));
            try {
                $s=ESWebP_Catalog::settings();
                if ($cmd==='settings') {
                    foreach (['serve','auto','demand'] as $k) $s[$k]=(int)isset($_POST[$k]);
                    foreach (['quality','photo_quality','doubt_quality','fail_quality'] as $k) $s[$k]=max(1,min(100,(int)self::a($k,(string)$s[$k])));
                    $s['batch']=max(1,min(12,(int)self::a('batch','12')));
                    $s['load']=max(1,min(64,(float)self::a('load','64')));
                    $s['mode']=self::a('mode')==='uniform'?'uniform':'classified';
                    update_option(ES_WebP::OPT,$s,false); ESWebP_Catalog::invalidate();
                } elseif ($cmd==='compat') {
                    foreach (['markup','woocommerce','lazy','inline_css','external_css','runtime','theme_assets','plugin_assets'] as $k) $s[$k]=(int)isset($_POST[$k]);
                    $prefixes=preg_split('/\r?\n/',self::a('excluded_paths'));
                    $s['excluded_paths']=[];
                    foreach(array_slice($prefixes,0,100) as $prefix) {
                        $prefix=trim($prefix," \t/");
                        if(ESWebP_Catalog::rel_ok($prefix))$s['excluded_paths'][]=$prefix;
                    }
                    $s['excluded_paths']=array_values(array_unique($s['excluded_paths']));
                    update_option(ES_WebP::OPT,$s,false); ESWebP_Catalog::reset(); ESWebP_Catalog::start_scan(); ESWebP_Catalog::changed();
                } elseif ($cmd==='ocr_settings') {
                    $raw=isset($_POST['langs'])&&is_array($_POST['langs'])?array_map('sanitize_text_field',wp_unslash($_POST['langs'])):[];
                    $langs=array_values(array_intersect(array_keys(ESWebP_Models::all()),array_filter($raw,'is_string'))); sort($langs,SORT_STRING);
                    $s['ocr_langs']=$langs; $s['ocr_threshold']=max(20,min(100,(int)self::a('ocr_threshold','65')));
                    $s['ocr_max_side']=max(800,min(3000,(int)self::a('ocr_max_side','2400')));
                    $old=ESWebP_Catalog::config(); update_option(ES_WebP::OPT,$s,false); ESWebP_Catalog::reset();
                    if ($old!==ESWebP_Catalog::config()) ESWebP_Catalog::invalidate(true);
                } elseif (in_array($cmd,['scan','pause','resume','retry'],true)) {
                    $result=ESWebP_Catalog::workflow_command($cmd);
                    if (is_wp_error($result)) $notice='workflow_error';
                }
                elseif ($cmd==='reset_ocr') ESWebP_Catalog::invalidate(true);
                elseif ($cmd==='manual') {
                    $raw=isset($_POST['ids'])&&is_array($_POST['ids'])?array_map('sanitize_text_field',wp_unslash($_POST['ids'])):[];
                    $class=self::a('manual');
                    foreach (array_slice($raw,0,100) as $id) if (is_string($id)) ESWebP_Catalog::manual($id,$class);
                } elseif ($cmd==='cleanup') {
                    self::cleanup();
                } else $notice='unknown';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
            } finally {fclose($lock);}
        }
        if (in_array($cmd,['settings','compat','ocr_settings','manual','cleanup'],true) && get_option('eswebp_cache_dirty')) ESWebP_Catalog::flush_cache();
        wp_safe_redirect(add_query_arg(['page'=>isset(self::$pages[$page])?$page:'eswebp','eswebp_notice'=>$notice],admin_url('admin.php'))); exit;
    }
    static function cleanup() {
        // Only remove generated, unreferenced and older copies; no original/model/CSS file.
        global $wpdb; $dir=ES_WebP::root()[0]; if (!is_dir($dir)||is_link($dir)) return;
        $t=ESWebP_Catalog::table(); $n=0;
        foreach (new DirectoryIterator($dir) as $f) {
            if ($n>=1000) break;
            if ($f->isLink()||!$f->isFile()||$f->getMTime()>time()-7*DAY_IN_SECONDS) continue;
            $name=$f->getFilename();
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
            if (preg_match('/^style-[a-f0-9]{64}\.css$/D',$name) && $f->getMTime()<time()-14*DAY_IN_SECONDS) {if(@unlink($f->getPathname()))$n++;continue;}
            if (!preg_match('/^([a-f0-9]{64})\.webp(?:\.lossless)?(?:\.[A-Za-z0-9]{12}\.tmp)?$/D',$name,$m)) continue;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            if ($wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE conv_key=%s LIMIT 1",$t,$m[1]))) continue;
            if (get_option(ESWebP_Catalog::SCAN_ACTIVE)) break;
            // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only plugin-generated, validated cache/temp files; no filtered path substitution.
            if (@unlink($f->getPathname())) $n++;
        }
        update_option('eswebp_cleanup_count',$n,false); ESWebP_Catalog::changed();
    }
    static function page() {
        if (!current_user_can('manage_options')) return;
        $p=self::page_key();
        $title=$p==='eswebp-language'?eswebp_t('Lingua dell’interfaccia'):eswebp_t(self::$pages[$p]);
        echo '<div class="wrap eswebp" lang="'.esc_attr(ESWebP_I18n::language()).'"><h1>'.esc_html($title).' — e-Service WebP</h1>';
        if (!in_array($p,['eswebp-language','eswebp-guide'],true) && !ESWebP_Catalog::ready()) {echo '<p>'.esc_html(eswebp_t('Catalogo non inizializzato.')).'</p></div>';return;}
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation/filter/notice; model streaming is authorized by auth() before reading.
        if (isset($_GET['eswebp_notice'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation/filter/notice; model streaming is authorized by auth() before reading.
            $notice=is_string($_GET['eswebp_notice'])?sanitize_key(wp_unslash($_GET['eswebp_notice'])):'';
            $message=$notice==='language'?'Lingua dell’interfaccia salvata.':($notice==='workflow_error'?'Seleziona almeno una lingua in Impostazioni OCR.':'Operazione richiesta completata. Verificare lo stato qui sotto.');
            echo '<div class="notice notice-info is-dismissible"><p>'.esc_html(eswebp_t($message)).'</p></div>';
        }
        switch($p) {
            case 'eswebp': self::dashboard();break;
            case 'eswebp-settings': self::settings();break;
            case 'eswebp-bulk': self::bulk();break;
            case 'eswebp-review': self::review();break;
            case 'eswebp-ocr': self::ocr_settings();break;
            case 'eswebp-compat': self::compat();break;
            case 'eswebp-diagnostics': self::diagnostics();break;
            case 'eswebp-cache': self::cache();break;
            case 'eswebp-language': self::language_settings();break;
            case 'eswebp-guide': ESWebP_Guide::render();break;
        }
        echo '</div>';
    }
    static function language_settings() {
        $pref=ESWebP_I18n::preference();
        echo '<p><strong>'.esc_html(eswebp_t('Lingua attuale:')).'</strong> '.esc_html(ESWebP_I18n::language()==='it'?'Italiano':'English').'</p>';
        self::form('ui_language');
        echo '<p><label for="eswebp-ui-language">'.esc_html(eswebp_t('Lingua dell’interfaccia')).'</label> <select id="eswebp-ui-language" name="ui_language">';
        foreach (['auto'=>eswebp_t('Automatica (lingua del sito WordPress)'),'it'=>'Italiano','en'=>'English'] as $value=>$label) echo '<option value="'.esc_attr($value).'" '.selected($pref,$value,false).'>'.esc_html($label).'</option>';
        echo '</select></p><p>'.esc_html(eswebp_t('In modalità automatica il plugin usa l’italiano se la lingua del sito WordPress è italiana; altrimenti usa l’inglese.')).'</p><p>'.esc_html(eswebp_t('Questa scelta riguarda soltanto l’interfaccia del plugin. Non modifica WordPress, le lingue OCR, le classificazioni o le conversioni.')).'</p>';
        submit_button(eswebp_t('Salva lingua')); echo '</form>';
    }
    static function dashboard() {
        $snapshot=ESWebP_Catalog::progress(); $st=$snapshot['counts'];
        echo '<div class="eswebp-stats">';
        foreach (['total'=>(eswebp_t('Individuate')),'analyzed'=>(eswebp_t('OCR completato')),'failed'=>(eswebp_t('OCR fallito')),'manual'=>(eswebp_t('Manuali')),'auto_text'=>(eswebp_t('Con testo (OCR)')),'converted'=>(eswebp_t('Convertite')),'skipped'=>(eswebp_t('Scartate')),'pending'=>(eswebp_t('In coda di conversione')),'errors'=>(eswebp_t('Errori'))] as $k=>$label) echo '<div><strong data-eswebp-stat="'.esc_attr($k).'">'.esc_html(ESWebP_I18n::number((int)($st[$k]??0))).'</strong><span>'.esc_html($label).'</span></div>';
        echo '<div><strong data-eswebp-stat="saved_label">'.esc_html($snapshot['saved_label']).('</strong><span>'.esc_html(eswebp_t('Risparmio potenziale')).'</span></div></div>');
        self::progress_panel($snapshot);
        echo ('<p>'.esc_html(eswebp_t('I file originali rimangono invariati. I risultati OCR sono conservati nel database del sito; il motore viene eseguito soltanto nella schermata amministrativa.')).'</p>');
        echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=eswebp-review')).('">'.esc_html(eswebp_t('Apri classificazione')).'</a> <a class="button" href="').esc_url(admin_url('admin.php?page=eswebp-bulk')).('">'.esc_html(eswebp_t('Apri centro operativo')).'</a></p>');
    }
    static function progress_panel($snapshot) {
        echo ('<section class="eswebp-live" aria-label="'.esc_attr(eswebp_t('Avanzamento elaborazione')).'" data-eswebp-progress="').esc_attr(wp_json_encode($snapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)).'">';
        echo ('<div class="eswebp-live-head"><h2>'.esc_html(eswebp_t('Avanzamento elaborazione')).'</h2><span class="eswebp-live-update" id="eswebp-live-update">'.esc_html(eswebp_t('Aggiornamento automatico ogni 10 secondi')).'</span></div>');
        echo ('<div id="eswebp-live-summary" class="eswebp-live-summary" role="status" aria-live="polite">'.esc_html(eswebp_t('Caricamento stato…')).'</div>');
        echo '<div class="eswebp-progress-grid">';
        foreach (['scan'=>(eswebp_t('Scansione dei file')),'ocr'=>(eswebp_t('Analisi OCR')),'conversion'=>(eswebp_t('Conversione WebP'))] as $key=>$label) {
            echo '<article class="eswebp-progress-card" data-phase="'.esc_attr($key).'"><div class="eswebp-progress-head"><h3>'.esc_html($label).'</h3><span data-state class="eswebp-phase-state">—</span></div><div class="eswebp-progress-count" data-count>—</div><progress max="100" aria-label="'.esc_attr($label).'"></progress><p data-detail class="eswebp-progress-detail">—</p><p data-eta class="eswebp-estimate">—</p></article>';
        }
        echo ('</div><p id="eswebp-live-worker" class="eswebp-live-worker">'.esc_html(eswebp_t('Ultimo ciclo:')).' ').esc_html($snapshot['worker']['last_label']).('</p><p id="eswebp-live-note" class="eswebp-live-note"></p><noscript><p>'.esc_html(eswebp_t('Attiva JavaScript per vedere l’avanzamento. Le statistiche sopra vengono aggiornate ricaricando la pagina.')).'</p></noscript></section>');
    }
    static function checks($labels,$s) {
        foreach ($labels as $key=>$label) echo '<p><label><input type="checkbox" name="'.esc_attr($key).'" value="1" '.checked(!empty($s[$key]),true,false).'> '.esc_html($label).'</label></p>';
    }
    static function number($key,$label,$s,$min,$max,$step='1') {
        echo '<p><label>'.esc_html($label).' <input type="number" name="'.esc_attr($key).'" value="'.esc_attr($s[$key]).'" min="'.esc_attr($min).'" max="'.esc_attr($max).'" step="'.esc_attr($step).'"></label></p>';
    }
    static function settings() {
        $s=ESWebP_Catalog::settings();self::form('settings');
        self::checks(['serve'=>(eswebp_t('Offri WebP nel sito')),'auto'=>(eswebp_t('Individua automaticamente nuovi allegati')),'demand'=>(eswebp_t('Accoda immagini locali individuate nel markup (senza OCR)'))],$s);
        echo ('<p><label>'.esc_html(eswebp_t('Modalità')).' <select name="mode"><option value="classified" ').selected($s['mode'],'classified',false).('>'.esc_html(eswebp_t('Classificata')).'</option><option value="uniform" ').selected($s['mode'],'uniform',false).('>'.esc_html(eswebp_t('Uniforme')).'</option></select></label></p>');
        foreach (['photo_quality'=>(eswebp_t('Fotografia senza testo')),'quality'=>(eswebp_t('Immagine con testo / uniforme')),'doubt_quality'=>(eswebp_t('Immagine dubbia')),'fail_quality'=>(eswebp_t('OCR fallito'))] as $k=>$l) self::number($k,$l,$s,1,100);
        self::number('batch',(eswebp_t('File per ciclo')),$s,1,12); self::number('load',(eswebp_t('Soglia di carico server')),$s,1,64,'0.5');
        echo ('<p>'.esc_html(eswebp_t('PNG: lossless, quando encoder e caratteristiche lo consentono. Mai servire un WebP più pesante.')).'</p>');
        submit_button((eswebp_t('Salva impostazioni')));echo '</form>';
    }
    static function bulk() {
        self::progress_panel(ESWebP_Catalog::progress());
        echo '<section id="eswebp-operations" class="eswebp-operations" aria-labelledby="eswebp-operations-title">';
        echo '<h2 id="eswebp-operations-title">'.esc_html(eswebp_t('Centro operativo')).'</h2><p>'.esc_html(eswebp_t('Scegli una singola fase oppure esegui tutte le fasi in sequenza. Le code e i risultati già salvati vengono mantenuti.')).'</p>';
        echo '<div class="eswebp-workflow-actions">';
        foreach ([
            'scan'=>['Scansiona / riprendi scansione','Individua i file; non avvia OCR o conversione.'],
            'ocr'=>['Avvia / riprendi OCR','Analizza il catalogo attuale; lascia aperta questa pagina.'],
            'convert'=>['Avvia / riprendi conversione','Converte la coda attuale senza attendere OCR.'],
            'all'=>['Elabora tutto','Scansione → OCR → conversione. Al termine torna in modalità automatica.'],
        ] as $op=>$labels) {
            echo '<div class="eswebp-op"><button type="button" class="button'.esc_attr($op==='all'?' button-primary':'').'" data-eswebp-op="'.esc_attr($op).'">'.esc_html(eswebp_t($labels[0])).'</button><p>'.esc_html(eswebp_t($labels[1])).'</p></div>';
        }
        echo '</div><div class="eswebp-workflow-current" aria-live="polite"><strong>'.esc_html(eswebp_t('Modalità corrente:')).'</strong> <span id="eswebp-workflow-mode">—</span><p id="eswebp-workflow-status" role="status">—</p>';
        echo '<p id="eswebp-workflow-last" hidden></p><div class="eswebp-ocr-task"><span id="eswebp-ocr-status" role="status" aria-live="polite"></span><progress id="eswebp-progress" max="1" value="0" aria-label="'.esc_attr(eswebp_t('Avanzamento OCR')).'"></progress></div></div>';
        echo '<div class="eswebp-actions">';
        foreach (['pause'=>'Sospendi tutto','resume'=>'Riprendi modalità corrente','cycle'=>'Esegui un ciclo','retry'=>'Riprova conversioni','automatic'=>'Modalità automatica'] as $op=>$label)
            echo '<button type="button" class="button" data-eswebp-op="'.esc_attr($op).'">'.esc_html(eswebp_t($label)).'</button>';
        echo '</div><p>'.esc_html(eswebp_t('Scansione e conversione possono proseguire via WP-Cron anche a pagina chiusa. L’OCR richiede questa pagina aperta; riaprila e premi Riprendi modalità corrente per continuare.')).'</p>';
        echo '<p>'.esc_html(eswebp_t('Elabora tutto ripristina automaticamente la modalità Automatica a sequenza conclusa. Le nuove immagini vengono convertite in background senza attendere l’OCR; potrai analizzarle successivamente.')).'</p>';
        echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=eswebp-review')).'">'.esc_html(eswebp_t('Apri classificazione')).'</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=eswebp-ocr')).'">'.esc_html(eswebp_t('Impostazioni OCR e lingue')).'</a></p>';
        echo '<noscript><p>'.esc_html(eswebp_t('Attiva JavaScript per utilizzare il centro operativo.')).'</p></noscript></section>';
    }
    static function review() {
        global $wpdb; $t=ESWebP_Catalog::table();$roots=array_keys(ESWebP_Catalog::roots());
        if (!$roots) return;
        $in=implode(',',array_fill(0,count($roots),'%s'));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog search.
        $search=isset($_GET['s'])&&is_string($_GET['s'])?sanitize_text_field(wp_unslash($_GET['s'])):'';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog filter.
        $filter=isset($_GET['status'])&&is_string($_GET['status'])?sanitize_key(wp_unslash($_GET['status'])):'';
        $args=array_merge([$t],$roots,['%'.$wpdb->esc_like($search).'%',$filter]);
        // Each filter is expressed as a constant CASE branch, not a dynamically concatenated clause.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live plugin-owned catalog; dynamic IN contains only %s placeholders.
        $total=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE root_key IN ($in) AND conv_state<>'missing' AND rel LIKE %s AND CASE %s WHEN 'pending' THEN ocr_state='pending' WHEN 'text' THEN auto_class='text' WHEN 'doubt' THEN auto_class='doubt' WHEN 'failed' THEN ocr_state='failed' WHEN 'manual' THEN manual<>'' WHEN 'converted' THEN conv_state='converted' WHEN 'skipped' THEN conv_state='skipped' WHEN 'error' THEN conv_state='error' ELSE 1 END",$args));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalog pagination.
        $page=max(1,min(max(1,(int)ceil($total/24)),isset($_GET['pg'])&&is_scalar($_GET['pg'])?absint($_GET['pg']):1));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live plugin-owned catalog; dynamic IN contains only %s placeholders.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE root_key IN ($in) AND conv_state<>'missing' AND rel LIKE %s AND CASE %s WHEN 'pending' THEN ocr_state='pending' WHEN 'text' THEN auto_class='text' WHEN 'doubt' THEN auto_class='doubt' WHEN 'failed' THEN ocr_state='failed' WHEN 'manual' THEN manual<>'' WHEN 'converted' THEN conv_state='converted' WHEN 'skipped' THEN conv_state='skipped' WHEN 'error' THEN conv_state='error' ELSE 1 END ORDER BY rel,id LIMIT 24 OFFSET %d",array_merge($args,[($page-1)*24])),ARRAY_A);
        $st=ESWebP_Catalog::stats();
        echo ('<p><strong>'.esc_html(eswebp_t('OCR completate:')).' ').esc_html((int)($st['analyzed']??0)).' / '.esc_html((int)($st['total']??0)).('</strong> · '.esc_html(eswebp_t('Fallite:')).' ').esc_html((int)($st['failed']??0)).'</p>';
        echo '<p>'.esc_html(eswebp_t('Consulta e correggi le classificazioni. La scelta manuale prevale e accoda la nuova conversione; l’assenza di testo riconosciuto lascia la classe dubbia.')).'</p><p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page=eswebp-bulk')).'">'.esc_html(eswebp_t('Vai al centro operativo — Conversione massiva')).'</a></p>';
        echo '<form method="get" class="eswebp-actions"><input type="hidden" name="page" value="eswebp-review"><input type="search" name="s" value="'.esc_attr($search).('" placeholder="'.esc_attr(eswebp_t('Cerca percorso')).'"><select name="status"><option value="">'.esc_html(eswebp_t('Tutti gli stati')).'</option>');
        foreach (['pending'=>(eswebp_t('OCR da fare')),'text'=>(eswebp_t('OCR testo')),'doubt'=>(eswebp_t('OCR dubbia')),'failed'=>(eswebp_t('OCR fallito')),'manual'=>(eswebp_t('Manuali')),'converted'=>(eswebp_t('Convertite')),'skipped'=>(eswebp_t('Scartate')),'error'=>(eswebp_t('Errori conversione'))] as $k=>$label) echo '<option value="'.esc_attr($k).'" '.selected($filter,$k,false).'>'.esc_html($label).'</option>';
        echo ('</select><button class="button">'.esc_html(eswebp_t('Filtra')).'</button><span>').esc_html($total).(' '.esc_html(eswebp_t('immagini')).'</span></form>');
        self::form('manual'); echo ('<div class="eswebp-actions"><label><input type="checkbox" id="eswebp-select-page"> '.esc_html(eswebp_t('Seleziona pagina')).'</label><select name="manual"><option value="">'.esc_html(eswebp_t('Usa classificazione automatica')).'</option><option value="photo">'.esc_html(eswebp_t('Fotografia senza testo')).'</option><option value="text">'.esc_html(eswebp_t('Con testo')).'</option><option value="doubt">'.esc_html(eswebp_t('Dubbia')).'</option></select><button class="button button-primary">'.esc_html(eswebp_t('Applica e accoda')).'</button></div><div class="eswebp-grid">');
        foreach ($rows as $row) {
            $src=ESWebP_Catalog::url($row['root_key'],$row['rel']);$auto=ESWebP_I18n::state($row['auto_class']);
            $texts=json_decode((string)$row['ocr_data'],true);$text='';
            if(is_array($texts))foreach($texts as $lang=>$result) if(!empty($result['text']))$text.=$lang.' ('.(int)($result['confidence']??0).'%) : '.$result['text']."\n";
            echo '<article class="eswebp-item"><a href="'.esc_url($src).'" target="_blank" rel="noopener"><img src="'.esc_url($src).'" loading="lazy" decoding="async" alt=""></a><label><input type="checkbox" name="ids[]" value="'.esc_attr($row['id']).'"> '.esc_html($row['rel']).'</label><small>'.esc_html($row['root_key']).('</small><dl><dt>'.esc_html(eswebp_t('Manuale')).'</dt><dd>').esc_html(ESWebP_I18n::state($row['manual'])).('</dd><dt>'.esc_html(eswebp_t('Automatica')).'</dt><dd>').esc_html($auto.' ('.ESWebP_I18n::state($row['ocr_state']).')').('</dd><dt>'.esc_html(eswebp_t('Conversione')).'</dt><dd>').esc_html(ESWebP_I18n::state($row['conv_state']).' '.ESWebP_I18n::reason($row['reason'])).'</dd></dl>';
            if ($text!=='') echo ('<details><summary>'.esc_html(eswebp_t('Testo OCR')).'</summary><pre>').esc_html($text).'</pre></details>';
            echo '</article>';
        }
        echo ('</div></form><p>'.esc_html(eswebp_t('Pagina')).' ').esc_html($page).(' '.esc_html(eswebp_t('di')).' ').esc_html(max(1,ceil($total/24))).' ';
        foreach ([$page-1=>(eswebp_t('Precedente')),$page+1=>(eswebp_t('Successiva'))] as $pg=>$label) if ($pg>=1&&$pg<=ceil($total/24)) echo '<a class="button" href="'.esc_url(add_query_arg(['page'=>'eswebp-review','s'=>$search,'status'=>$filter,'pg'=>$pg],admin_url('admin.php'))).'">'.esc_html($label).'</a> ';
        echo '</p>';
    }
    static function ocr_settings() {
        $s=ESWebP_Catalog::settings();$selected=ESWebP_Models::selected();$installed=ESWebP_Models::installed();$suggested=ESWebP_Models::suggestions();
        echo ('<p>'.esc_html(eswebp_t('Modelli Tesseract LSTM:')).' ').esc_html(count(ESWebP_Models::all())).(esc_html(eswebp_t('. I modelli delle lingue selezionate sono verificati e conservati sul sito. Nessuna foto viene inviata all’esterno. Selezionare molte lingue aumenta i tempi, non il numero di worker simultanei.')).'</p>');
        $consent=ESWebP_Models::consent();
        echo '<section class="eswebp-panel" id="eswebp-remote-consent"><h2>'.esc_html(eswebp_t('Download esterni dei modelli OCR')).'</h2>';
        echo '<p><strong>'.esc_html(eswebp_t($consent?'Autorizzazione attiva':'Autorizzazione non concessa')).'</strong></p>';
        echo '<p>'.esc_html(eswebp_t('Il consenso è facoltativo e disattivato per impostazione predefinita. Con l’autorizzazione, il server può scaricare solo i modelli selezionati mancanti o non integri da raw.githubusercontent.com (repository pubblico tesseract-ocr/tessdata_fast, revisione fissa), quando un amministratore avvia l’OCR o il download manuale.')).'</p>';
        echo '<p>'.esc_html(eswebp_t('GitHub riceve i normali dati della connessione HTTPS: indirizzo IP del server, percorso del modello richiesto e identificativo del plugin. Non vengono trasmessi fotografie, testo OCR, credenziali o contenuti del sito. Motore e analisi restano locali.')).'</p>';
        echo '<p><a href="'.esc_url('https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement').'" target="_blank" rel="noopener noreferrer">'.esc_html(eswebp_t('Informativa privacy GitHub')).'</a> · <a href="'.esc_url('https://docs.github.com/en/site-policy/github-terms/github-terms-of-service').'" target="_blank" rel="noopener noreferrer">'.esc_html(eswebp_t('Termini di servizio GitHub')).'</a></p>';
        echo '<p>'.esc_html(eswebp_t('Puoi revocare il consenso in qualsiasi momento: i download successivi saranno bloccati, ma eventuali richieste già in corso possono terminare. I modelli locali validi, i risultati OCR e la conversione restano utilizzabili. Se manca un modello, l’OCR attende che tu autorizzi il download e riprenda il lavoro.')).'</p>';
        self::button($consent?'ocr_consent_revoke':'ocr_consent_grant',eswebp_t($consent?'Revoca autorizzazione GitHub':'Autorizzo i download da GitHub'),!$consent);
        echo '</section>';
        self::form('ocr_settings');self::number('ocr_threshold',(eswebp_t('Confidenza minima per segnalare testo')),$s,20,100);self::number('ocr_max_side',(eswebp_t('Lato massimo OCR, pixel')),$s,800,3000);
        echo ('<input id="eswebp-lang-search" type="search" placeholder="'.esc_attr(eswebp_t('Cerca lingua o codice')).'"><div class="eswebp-actions"><button type="button" class="button" id="eswebp-lang-all">'.esc_html(eswebp_t('Seleziona tutte')).'</button><button type="button" class="button" id="eswebp-lang-none">'.esc_html(eswebp_t('Deseleziona tutte')).'</button><button type="button" class="button" id="eswebp-lang-suggest">'.esc_html(eswebp_t('Seleziona lingue sito / WPML / Polylang')).'</button></div><div class="eswebp-langs">');
        foreach (ESWebP_Models::all() as $code=>$m) echo '<label class="eswebp-lang"><input type="checkbox" name="langs[]" value="'.esc_attr($code).'" data-suggested="'.esc_attr(in_array($code,$suggested,true)?'1':'0').'" data-locale="'.esc_attr($m['locale']?:$code).'" data-model-search="'.esc_attr($m['name'].' '.ESWebP_I18n::model_name($code,$m['name'])).'" '.checked(in_array($code,$selected,true),true,false).'> '.esc_html(ESWebP_I18n::model_name($code,$m['name']).' ('.$code.')').'<small>'.esc_html(ESWebP_I18n::bytes($m['size']).(in_array($code,$installed,true)?' · '.eswebp_t('in cache'):'')).'</small></label>';
        echo '</div>';submit_button((eswebp_t('Salva lingue e configurazione')));echo ('</form><div class="eswebp-actions"><button class="button" type="button" id="eswebp-model-download" '.disabled(!$consent,true,false).'>'.esc_html(eswebp_t('Scarica modelli selezionati salvati')).'</button><button class="button" type="button" id="eswebp-model-delete">'.esc_html(eswebp_t('Elimina modelli in cache')).'</button><span id="eswebp-model-status" role="status"></span></div>');
        self::button('reset_ocr',(eswebp_t('Azzera risultati OCR (mantiene le scelte manuali)')));
    }
    static function compat() {
        $s=ESWebP_Catalog::settings();self::form('compat');
        self::checks(['markup'=>(eswebp_t('Markup statico e responsive: picture / source')),'woocommerce'=>(eswebp_t('Adattatore WooCommerce della beta (variazioni)')),'lazy'=>(eswebp_t('Attributi lazy e slider già presenti nel markup')),'inline_css'=>(eswebp_t('Sfondi CSS inline semplici')),'external_css'=>(eswebp_t('Fogli CSS locali compatibili (copie generate)')),'runtime'=>(eswebp_t('Elementi dinamici e sfondi semplici (può causare richiesta originale prima del WebP)')),'theme_assets'=>(eswebp_t('Scansiona tema attivo e child')),'plugin_assets'=>(eswebp_t('Scansiona directory dei plugin attivi'))],$s);
        echo ('<p><label>'.esc_html(eswebp_t('Percorsi privati / da escludere (uno per riga, relativo a ciascuna radice autorizzata)')).'<br><textarea name="excluded_paths" rows="5" cols="55">').esc_textarea(implode("\n",(array)($s['excluded_paths']??[]))).'</textarea></label></p>';
        echo ('<p>'.esc_html(eswebp_t('Queste opzioni sono indipendenti. Attivare progressivamente e collaudare layout e Network. Risorse remote, CSS complessi, gallerie che richiedono tag o URL originali e srcset incompleti possono mantenere l’originale. Nessun file di tema o plugin viene alterato.')).'</p>');submit_button((eswebp_t('Salva compatibilità')));echo '</form>';
    }
    static function diagnostics() {
        global $wpdb; $t=ESWebP_Catalog::table();
        echo '<ul><li>PHP: '.esc_html(PHP_VERSION).'</li><li>Encoder Imagick: '.esc_html(class_exists('Imagick')?eswebp_t('presente'):eswebp_t('assente')).'</li><li>Encoder GD WebP: '.esc_html(function_exists('imagewebp')?eswebp_t('presente'):eswebp_t('assente')).'</li><li>'.esc_html(eswebp_t('File motore OCR:')).' '.esc_html(ESWebP_Models::vendor_ok()?eswebp_t('integrità verificata'):eswebp_t('file mancanti o alterati')).'</li><li>WP-Cron: '.esc_html(wp_next_scheduled(ES_WebP::JOB)?eswebp_t('evento presente'):eswebp_t('non pianificato')).'</li><li>Cache: '.esc_html(ES_WebP::root()[0]).'</li></ul>';
        echo ('<h2>'.esc_html(eswebp_t('Motivazioni degli scarti')).'</h2><ul>');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        foreach ($wpdb->get_results($wpdb->prepare("SELECT reason,COUNT(*) n FROM %i WHERE reason<>'' GROUP BY reason",$t),ARRAY_A) as $r) echo '<li>'.esc_html(ESWebP_I18n::reason($r['reason']).': '.ESWebP_I18n::number($r['n'])).'</li>';
        echo ('</ul><h2>'.esc_html(eswebp_t('Ultimi eventi')).'</h2><ul>');
        foreach (array_reverse((array)get_option('eswebp_logs',[])) as $r) echo '<li>'.esc_html(ESWebP_I18n::date($r['time']).' — '.ESWebP_I18n::reason($r['message'])).'</li>';
        echo '</ul>';
    }
    static function cache() {
        echo ('<p>'.esc_html(eswebp_t('La pulizia rimuove soltanto copie generate non referenziate dal catalogo da almeno 7 giorni. La scansione deve essere terminata. Non rimuove gli originali o i modelli OCR.')).'</p>');
        self::button('cleanup',(eswebp_t('Pulisci copie orfane')));self::button('purge_page_cache',(eswebp_t('Svuota cache pagina compatibili')));
        echo ('<p>'.esc_html(eswebp_t('Ultima pulizia:')).' ').esc_html((int)get_option('eswebp_cleanup_count',0)).(' '.esc_html(eswebp_t('file. Dopo le modifiche, svuotare anche eventuali cache CDN o cache non rilevate.')).'</p>');
    }
    static function auth() {
        if (!current_user_can('manage_options')||!check_ajax_referer(self::AJAX,'nonce',false)) wp_send_json_error(['message'=>(eswebp_t('Accesso negato o sessione scaduta.'))],403);
    }
    static function ok($data=[]) {wp_send_json_success($data);}
    static function error($msg,$status=400) {wp_send_json_error(['message'=>$msg],$status);}
    static function serve_model() {
        self::auth();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation/filter/notice; model streaming is authorized by auth() before reading.
        $file=isset($_GET['file'])&&is_string($_GET['file'])?sanitize_text_field(wp_unslash($_GET['file'])):'';
        if (!preg_match('~^/([A-Za-z0-9_]+)\.traineddata$~D',$file,$match)) self::error((eswebp_t('Modello non valido.')));
        if (!ESWebP_Models::vendor_ok()) self::error((eswebp_t('Integrità motore non valida.')),500);
        $path=ESWebP_Models::download($match[1]);
        if (is_wp_error($path)) self::error($path->get_error_message(),503);
        self::stream($path,'application/octet-stream');
    }
    static function ajax() {
        self::auth();
        if (!ESWebP_Catalog::ready()) self::error((eswebp_t('Catalogo non disponibile.')),503);
        $cmd=sanitize_key(self::a('cmd'));
        if ($cmd==='progress') { nocache_headers(); self::ok(ESWebP_Catalog::progress()); }
        if ($cmd==='cycle') {
            ESWebP_Catalog::tick(); nocache_headers(); self::ok(ESWebP_Catalog::progress());
        }
        if ($cmd==='workflow') {
            $op=self::a('op');
            if (!in_array($op,['automatic','scan','ocr','convert','all','pause','resume','retry'],true)) self::error(eswebp_t('Comando non valido.'));
            $lock=ES_WebP::lock(); if (!$lock) self::error(eswebp_t('Worker occupato.'),409);
            try {$result=ESWebP_Catalog::workflow_command($op);}
            catch (Throwable $e) {$result=new WP_Error('workflow',eswebp_t('Errore di elaborazione.'));}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
            finally {fclose($lock);}
            if (is_wp_error($result)) self::error($result->get_error_message(),400);
            nocache_headers(); self::ok(ESWebP_Catalog::progress());
        }
        if ($cmd==='model') {
            $code=self::a('lang');
            if (!ESWebP_Models::vendor_ok()) self::error((eswebp_t('Integrità motore non valida.')),500);
            $file=ESWebP_Models::download($code);
            if (is_wp_error($file)) self::error($file->get_error_message(),503);
            self::stream($file,'application/octet-stream');
        }
        if ($cmd==='download') {
            $file=ESWebP_Models::download(self::a('lang'));
            if (is_wp_error($file)) self::error($file->get_error_message(),503);
            self::ok();
        }
        if ($cmd==='delete_models') {
            // Fixed list of filenames; do not remove arbitrary user paths.
            if (!ESWebP_Models::safe_dir()) self::error((eswebp_t('Cache non disponibile.')));
            $lp=ESWebP_Models::dir().'/.download.lock';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local file descriptor required for bounded reads or flock; no URL or arbitrary path.
            if (is_link($lp)||!($l=fopen($lp,'c'))) self::error((eswebp_t('Cache non disponibile.')));
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
            if (!flock($l,LOCK_EX|LOCK_NB)) {fclose($l);self::error((eswebp_t('Download in corso.')),409);}
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
            $n=0;try {foreach (array_keys(ESWebP_Models::all()) as $code) if (is_file(ESWebP_Models::file($code))&&ESWebP_Models::delete($code)) $n++;} finally {fclose($l);}
            self::ok(['removed'=>$n]);
        }
        if ($cmd==='image') {
            $row=self::leased();
            $path=ESWebP_Catalog::path($row['root_key'],$row['rel']);
            $info=$path?@getimagesize($path):false;
            if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||!ESWebP_Catalog::memory_ok($info[0],$info[1],(int)$row['bytes'])||ESWebP_Catalog::fingerprint($path)!==$row['fingerprint']) self::error((eswebp_t('Immagine non disponibile o oltre i limiti.')),422);
            self::stream($path,$info['mime']);
        }
        if (!in_array($cmd,['claim','result','release'],true)) self::error((eswebp_t('Comando non valido.')));
        $lock=ES_WebP::lock();if (!$lock) self::error((eswebp_t('Worker occupato.')),409);
        // wp_send_json exits and PHP finally is not guaranteed on exit: close before responding.
        try {
            if ($cmd==='claim') $result=self::claim(self::a('lang'));
            elseif ($cmd==='result') $result=self::save_result();
            else $result=self::release();
        } catch (Throwable $e) {$result=new WP_Error('internal',(eswebp_t('Errore di elaborazione.'))); ESWebP_Catalog::log('ocr_internal');}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        finally {fclose($lock);}
        if (is_wp_error($result)) self::error($result->get_error_message(),409);
        self::ok($result);
    }
    static function stream($path,$mime) {
        // Respect buffers owned by WordPress, PHP and other plugins. If another
        // component already emitted content, fail rather than corrupt the file.
        if (headers_sent()) exit;
        foreach (ob_get_status(true) as $buffer) {
            if (!empty($buffer['buffer_used'])) self::error((eswebp_t('Risposta binaria non disponibile.')),500);
        }
        nocache_headers(); header('Content-Type: '.$mime); header('X-Content-Type-Options: nosniff');
        // Length is intentionally omitted: an upstream compression/output
        // handler may transform the response.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream a bounded validated image/model to an authorized administrator without holding the data in PHP memory.
        readfile($path);exit;
    }
    static function leased($exit=true) {
        $r=ESWebP_Catalog::row(self::a('id'));$lease=self::a('lease');
        if (!$r || !$lease || !hash_equals($r['lease'],$lease) || (int)$r['lease_until']<time() || $r['ocr_config']!==ESWebP_Catalog::config() || !hash_equals($r['lease_lang'],self::a('lang'))) {
            if ($exit) self::error((eswebp_t('Analisi scaduta o configurazione cambiata.')),409);
            return false;
        }
        return $r;
    }
    static function claim($lang) {
        global $wpdb;
        $revision=self::a('revision');
        if ($revision!=='' && (!ctype_digit($revision)||(int)$revision!==(int)get_option(ESWebP_Catalog::WORKFLOW_REV,0))) {
            $last=ESWebP_Catalog::last_all();
            if (ctype_digit($revision)&&$last&&ESWebP_Catalog::mode()==='automatic'&&!get_option('eswebp_hold')&&
                $last['revision']===(int)$revision&&$last['auto_revision']===(int)get_option(ESWebP_Catalog::WORKFLOW_REV,0)) return ['done'=>true];
            return new WP_Error('workflow',eswebp_t('Modalità modificata o sospesa. Premi Riprendi modalità corrente.'));
        }
        $mode=ESWebP_Catalog::mode();
        if (get_option('eswebp_hold')||in_array($mode,['scan','convert'],true)||($mode==='all'&&(get_option(ESWebP_Catalog::SCAN_ACTIVE)||get_option('eswebp_rescan_requested')||!(int)get_option('eswebp_scan_finished',0))))
            return new WP_Error('workflow',eswebp_t('OCR non consentito nella fase corrente.'));
        if (!in_array($lang,ESWebP_Models::selected(),true)) return new WP_Error('lang',(eswebp_t('Lingua non selezionata.')));
        $roots=array_keys(ESWebP_Catalog::roots()); if (!$roots) return ['done'=>true];
        $in=implode(',',array_fill(0,count($roots),'%s'));$t=ESWebP_Catalog::table();$config=ESWebP_Catalog::config();
        $args=array_merge([$t],$roots,[$config,time(),'%'.$wpdb->esc_like('|'.$lang.'|').'%',$config]);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only fixed SQL fragments and generated %s placeholders are interpolated; every identifier and value is prepared. Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE root_key IN ($in) AND conv_state<>'missing' AND (ocr_config<>%s OR ocr_state='pending') AND lease_until<%d AND (ocr_done IS NULL OR ocr_done NOT LIKE %s OR ocr_config<>%s) ORDER BY id LIMIT 1",$args),ARRAY_A);
        if (!$row) return ['done'=>true];
        $path=ESWebP_Catalog::path($row['root_key'],$row['rel']);
        if (!$path) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
            $wpdb->update($t,['ocr_state'=>'missing','conv_state'=>'missing','reason'=>'not_found'],['id'=>$row['id']]);return ['retry'=>true];
        }
        $fp=ESWebP_Catalog::fingerprint($path);
        if ($fp!==$row['fingerprint']) {ESWebP_Catalog::discover($row['root_key'],$row['rel']);$row=ESWebP_Catalog::row($row['id']);}
        $lease=wp_generate_uuid4();$values=['lease'=>$lease,'lease_lang'=>$lang,'lease_until'=>time()+600];
        if ($row['ocr_config']!==$config) $values+=['ocr_config'=>$config,'ocr_state'=>'pending','ocr_data'=>'{}','ocr_done'=>'','auto_class'=>''];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ($wpdb->update($t,$values,['id'=>$row['id']])===false) return new WP_Error('db',(eswebp_t('Catalogo non aggiornabile.')));
        return ['id'=>$row['id'],'lease'=>$lease,'name'=>$row['rel'],'lang'=>$lang];
    }
    static function release() {
        global $wpdb; $r=self::leased(false);if (!$r) return [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        $wpdb->update(ESWebP_Catalog::table(),['lease'=>'','lease_until'=>0],['id'=>$r['id']]);return [];
    }
    static function save_result() {
        global $wpdb; $r=self::leased(false);$lang=self::a('lang');
        if (!$r || !in_array($lang,ESWebP_Models::selected(),true)) return new WP_Error('stale',(eswebp_t('Analisi scaduta o configurazione cambiata.')));
        $path=ESWebP_Catalog::path($r['root_key'],$r['rel']);
        if (!$path||ESWebP_Catalog::fingerprint($path)!==$r['fingerprint']) {
            if($path)ESWebP_Catalog::discover($r['root_key'],$r['rel']);
            return new WP_Error('changed',(eswebp_t('Originale modificato; accodato di nuovo.')));
        }
        $text=sanitize_textarea_field(substr(self::a('text'),0,12000));
        $confidence=max(0,min(100,(float)self::a('confidence','0')));
        $failed=self::a('failed')==='1';$data=json_decode((string)$r['ocr_data'],true); if(!is_array($data))$data=[];
        $positive=!$failed&&$confidence>=(int)ESWebP_Catalog::settings()['ocr_threshold']&&preg_match('/[\p{L}\p{N}]{2,}|[\p{Han}\p{Hiragana}\p{Katakana}]/u',$text);
        // Keep per-language confidence/state while bounding transcripts in the database.
        $text=function_exists('mb_substr')?mb_substr($text,0,$positive?2000:250,'UTF-8'):substr($text,0,$positive?2000:250);
        // Repeated identical transcripts do not need a second stored copy.
        foreach($data as $other=>$prior) if($other!==$lang && $text!=='' && ($prior['text']??'')===$text) {$text='';break;}
        $data[$lang]=['text'=>$text,'confidence'=>$confidence,'failed'=>$failed,'positive'=>(bool)$positive];
        $done=count(array_intersect(array_keys($data),ESWebP_Models::selected()))===count(ESWebP_Models::selected());
        $positive=false;$success=false;foreach($data as $v) {$positive=$positive||!empty($v['positive']);$success=$success||empty($v['failed']);}
        $auto=$positive?'text':($success?'doubt':'failed');
        $state=$done?($success?'done':'failed'):'pending';
        $values=['ocr_data'=>wp_json_encode($data),'ocr_done'=>'|'.implode('|',array_keys($data)).'|','auto_class'=>$auto,'ocr_state'=>$state,'lease'=>'','lease_until'=>0];
        if ($r['auto_class']!==$auto && !$r['manual']) $values+=['conv_state'=>'pending','conv_bytes'=>0,'reason'=>''];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned custom tables for a live queue/catalog; persistent cache would make lock, progress and state decisions stale.
        if ($wpdb->update(ESWebP_Catalog::table(),$values,['id'=>$r['id']])===false) return new WP_Error('db',(eswebp_t('Risultato non salvato.')));
        if ($r['auto_class']!==$auto) ESWebP_Catalog::changed();
        return ['state'=>$state,'auto'=>$auto];
    }
    static function media_field($fields,$post) {
        if (!current_user_can('manage_options')||!ESWebP_Catalog::ready())return $fields;
        $loc=ESWebP_Catalog::location(get_attached_file($post->ID,true)); if(!$loc)return $fields;
        $r=ESWebP_Catalog::row(ESWebP_Catalog::id($loc[0],$loc[1]));
        $value=$r['manual']??''; $html='<select name="attachments['.intval($post->ID).'][eswebp_class]">';
        foreach ([''=>(eswebp_t('Automatica')),'photo'=>(eswebp_t('Fotografia')),'text'=>(eswebp_t('Con testo')),'doubt'=>(eswebp_t('Dubbia'))] as $k=>$label)$html.='<option value="'.esc_attr($k).'" '.selected($value,$k,false).'>'.esc_html($label).'</option>';
        $html.='</select><input type="hidden" name="attachments['.intval($post->ID).'][eswebp_nonce]" value="'.esc_attr(wp_create_nonce('eswebp_media_'.$post->ID)).'">';
        $fields['eswebp_class']=['label'=>'e-Service WebP','input'=>'html','html'=>$html];return $fields;
    }
    static function media_save($post,$attachment) {
        $id=(int)$post['ID'];
        if(!current_user_can('manage_options')||!current_user_can('edit_post',$id)||!isset($attachment['eswebp_class'],$attachment['eswebp_nonce'])||!is_string($attachment['eswebp_class'])||!is_string($attachment['eswebp_nonce'])||!wp_verify_nonce($attachment['eswebp_nonce'],'eswebp_media_'.$id))return $post;
        $lock=ES_WebP::lock();if(!$lock)return $post;
        try {foreach(ES_WebP::paths($id) as $p) if($loc=ESWebP_Catalog::location($p)) { $key=ESWebP_Catalog::discover($loc[0],$loc[1]);if($key)ESWebP_Catalog::manual($key,$attachment['eswebp_class']);}}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local descriptor and release flock in every exit path.
        finally {fclose($lock);}return $post;
    }
}
