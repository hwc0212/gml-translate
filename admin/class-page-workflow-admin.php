<?php
/** Page progress and bounded, snapshot-safe failed-item operations. */
if (!defined('ABSPATH')) exit;
final class GML_Page_Workflow_Admin {
    public function __construct() {
        static $registered=false;
        if($registered) return;
        $registered=true;
        add_action('wp_ajax_gml_page_workflow',[$this,'action']);
        add_action('admin_enqueue_scripts',[$this,'assets']);
    }
    public function assets() {
        if(($_GET['page']??'')!=='gml-translate' || !in_array($_GET['tab']??'',['pages','failures'],true)) return;
        wp_enqueue_script('gml-page-workflow',GML_PLUGIN_URL.'assets/js/page-workflow.js',[],GML_VERSION,true);
        wp_enqueue_style('gml-page-workflow',GML_PLUGIN_URL.'assets/css/page-workflow.css',[],GML_VERSION);
        wp_localize_script('gml-page-workflow','gmlPageWorkflow',['url'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('gml_page_workflow'),'i18n'=>[
            'snapshot'=>__('Read-only snapshot after this operation (UTC). Table rows remain the earlier view; anonymous cache freshness is separate.','gml-translate'),
            'failed'=>__('Request failed. Refresh and try again.','gml-translate'),
            'changed'=>__('The active task changed. Refresh to review.','gml-translate'),
            'task'=>__('Task','gml-translate'),'submitting'=>__('Submitting...','gml-translate'),
            'provider'=>__('Provider configuration requires attention.','gml-translate'),
            'candidate'=>__('Candidate ready. Compare with the saved translation, then explicitly save your choice.','gml-translate'),
            'proposal'=>__('AI candidate (not saved)','gml-translate'),
            'apply'=>__('Use candidate in editor','gml-translate'),
            'confirm'=>__('Replace the text in this editor with the AI candidate? This does not save it.','gml-translate'),
            'draft'=>__('Unsaved edits kept. Save or copy your drafts before refreshing for current results.','gml-translate'),
            'waiting'=>__('Check WordPress Cron and provider cooldown; refresh for current status.','gml-translate'),
            'states'=>['accepted'=>__('Accepted','gml-translate'),'waiting'=>__('Waiting','gml-translate'),'generating'=>__('Generating','gml-translate'),'candidate'=>__('Candidate','gml-translate'),'saved'=>__('Saved','gml-translate'),'failed'=>__('Failed','gml-translate'),'expired'=>__('Expired','gml-translate'),'idle'=>__('Idle','gml-translate')]
        ]]);
    }
    public function action() {
        check_ajax_referer('gml_page_workflow','nonce');
        if(!current_user_can('manage_options')) wp_send_json_error(['message'=>__('Permission denied.','gml-translate')],403);
        $operation=sanitize_key($_POST['operation']??'');
        $id=absint($_POST['id']??0);
        $expected=sanitize_text_field(wp_unslash($_POST['snapshot']??''));
        if(in_array($operation,['keep_source','revoke_keep_source'],true)) {
            $result=GML_Item_Resolution::decide($id,absint($_POST['resource_id']??0),sanitize_text_field(wp_unslash($_POST['resolution_snapshot']??'')),
                $operation==='keep_source'?'keep_source':'revoke',($_POST['critical_confirmation']??'')==='KEEP SOURCE');
            if(is_wp_error($result)) wp_send_json_error(['message'=>$result->get_error_message(),'code'=>$result->get_error_code()],409);
            wp_send_json_success(['state'=>'resolved','reload'=>true,'message'=>__('Page decision saved. Translation assets and background pause are unchanged.','gml-translate')]);
        }
        if($operation==='status') {
            $request = sanitize_text_field( wp_unslash( $_POST['request_id'] ?? '' ) );
            $pending = GML_Manual_Translation::pending_id_from_storage( $job );
            $changed = [ 'code'=>'task_changed', 'message'=>__('The active task changed. Refresh to review.','gml-translate') ];
            if ( is_wp_error( $pending ) || ! $id || ! $expected || ! $request || (int) ( $job['id'] ?? 0 ) !== $id
                || ( $job['request_id'] ?? null ) !== $request || ( $job['snapshot'] ?? null ) !== $expected ) {
                wp_send_json_error( $changed, 409 );
            }
            // A completed job outlives the proposed text and its review snapshot.
            $text = '';
            if ( ( $job['state'] ?? '' ) === 'candidate' ) {
                $snapshot = GML_Manual_Translation::snapshot( $id );
                $proposal = get_option( 'gml_translation_candidate_' . $id, [] );
                if ( ! $snapshot || ! hash_equals( $expected, GML_Manual_Translation::token( $snapshot ) )
                    || ( $proposal['snapshot'] ?? null ) !== $expected || ( $proposal['request_id'] ?? null ) !== $request
                    || ! is_string( $proposal['text'] ?? null ) || $proposal['text'] !== ( $job['candidate'] ?? null ) ) {
                    wp_send_json_error( $changed, 409 );
                }
                $text = $proposal['text'];
            }
            if(($job['expires']??0)<time() && in_array($job['state']??'',['accepted','waiting','generating'],true)) $job['state']='expired';
            $status=['id'=>$id,'request_id'=>$request,'state'=>$job['state']??'idle','candidate'=>$text,
                'error'=>$job['error']??'','next_run'=>wp_next_scheduled(GML_Queue_Processor::CRON_HOOK),
                'cooldown'=>GML_Queue_Processor::get_backoff(),'circuit'=>GML_Queue_Processor::circuit_is_open()];
            wp_send_json_success($status);
        }
        if($operation==='ai') {
            $result=GML_Manual_Translation::request($id,$expected);
            if(is_wp_error($result)) {
                $messages=[
                    'ai_disabled'=>__('AI translation is disabled or its key is unavailable.','gml-translate'),
                    'provider_circuit'=>__('Test and repair the provider configuration first.','gml-translate'),
                    'worker_busy'=>__('A worker request is already running. Retry when it finishes.','gml-translate'),
                    'manual_busy'=>__('Another explicit item is being processed.','gml-translate'),
                    'source_conflict'=>__('The source or translation changed. Refresh and review it again.','gml-translate'),
                    'rate_limited'=>__('Wait 30 seconds before another explicit request.','gml-translate'),
                    'language_disabled'=>__('This local language is disabled.','gml-translate'),
                    'transaction_unavailable'=>__('Transactional storage is required.','gml-translate'),
                    'queue_write'=>__('The request could not be saved.','gml-translate'),
                    'job_write'=>__('The request could not be recorded.','gml-translate')
                ];
                wp_send_json_error(['message'=>$messages[$result->get_error_code()]??$result->get_error_message(),'code'=>$result->get_error_code()],409);
            }
            wp_send_json_success($result);
        }
        if($operation==='save') {
            $saved=GML_Manual_Translation::save_manual($id,$expected,wp_unslash($_POST['translation']??''),!empty($_POST['release_hold']));
            if(!$saved) wp_send_json_error(['message'=>__('Not saved: source/translation conflict, invalid text, or held content requires explicit release. Refresh and review.','gml-translate')],409);
            wp_send_json_success(['state'=>'saved','reload'=>true,'snapshot'=>GML_Manual_Translation::token(GML_Manual_Translation::snapshot($id)),'message'=>__('Manual translation saved. Related pages are being refreshed.','gml-translate')]);
        }
        if($operation==='defer') {
            $lock=GML_Atomic_Option_Lock::acquire(GML_Queue_Processor::LOCK_OPTION,10);
            if(!$lock) wp_send_json_error(['message'=>__('Worker busy. Try again after the current request.','gml-translate')],409);
            try {
                $snapshot=GML_Manual_Translation::snapshot($id);
                $pending = GML_Manual_Translation::pending_id_from_storage();
                $conflict=is_wp_error($pending) || $pending===$id || !$snapshot || !hash_equals($expected,GML_Manual_Translation::token($snapshot));
                global $wpdb;
                $ok=$conflict?false:$wpdb->update($wpdb->prefix.'gml_queue',['status'=>'failed','attempts'=>3,'priority'=>-1],['id'=>$id]);
            } finally { GML_Atomic_Option_Lock::release(GML_Queue_Processor::LOCK_OPTION,$lock); }
            if(is_wp_error($pending) || $pending===$id) wp_send_json_error(['message'=>__('Check the current explicit request before deferring this item.','gml-translate')],409);
            if($conflict) wp_send_json_error(['message'=>__('The source or translation changed. Refresh and review it again.','gml-translate')],409);
            if($ok===false) wp_send_json_error(['message'=>__('Could not defer item.','gml-translate')],500);
            GML_Translation_Activity::record('item_deferred',['queue_id'=>$id,'actor'=>get_current_user_id()]);
            wp_send_json_success(['state'=>'deferred','reload'=>true,'message'=>__('Deferred; this text remains required for page completion.','gml-translate')]);
        }
        if($operation==='settings') {
            $old=GML_Page_Readiness_Policy::threshold();
            $old_demand=(bool)get_option('gml_page_demand_enabled',false);
            $percent=max(1,min(100,(int)($_POST['threshold']??98)));
            update_option('gml_page_ready_percent',$percent,false);
            update_option('gml_page_demand_enabled',!empty($_POST['demand']),false);
            update_option('gml_page_demand_days',max(1,min(30,(int)($_POST['days']??7))),false);
            $locations=get_registered_nav_menus();
            $location=sanitize_key($_POST['menu']??'primary');
            if(isset($locations[$location])) update_option('gml_priority_menu_location',$location,false);
            $keys=[];
            foreach(array_slice(preg_split('/\s+/',trim(wp_unslash($_POST['priorities']??''))),0,100) as $key) {
                $resource=GML_Resource_Identity::resolve($key);
                if($resource && $resource->is_eligible()) $keys[]=$resource->get_key();
            }
            update_option('gml_priority_resource_keys',array_values(array_unique($keys)),false);
            if(($old!==$percent || $old_demand!==!empty($_POST['demand'])) && !GML_Page_Cache::invalidate_all_clusters()) {
                update_option('gml_page_ready_percent',$old,false);
                update_option('gml_page_demand_enabled',$old_demand,false);
                wp_send_json_error(['message'=>'Cache invalidation could not be recorded. Previous readiness and demand settings were restored.'],500);
            }
            wp_send_json_success(['state'=>'saved','message'=>__('Page workflow settings saved.','gml-translate')]);
        }
        if($operation==='inventory'){
            $key=sanitize_text_field(wp_unslash($_POST['resource']??''));
            $resource=GML_Resource_Identity::resolve($key);
            if(!$resource || !$resource->is_eligible()) wp_send_json_error(['message'=>'Resource is unavailable.'],404);
            $manifest=GML_Resource_Manifest_Store::get_by_key($resource->get_key());
            $token=sanitize_text_field(wp_unslash($_POST['snapshot']??''));
            if(!$manifest || !hash_equals($this->inventory_token($resource,$manifest),$token)) wp_send_json_error(['message'=>'Resource changed. Reload before refreshing inventory.'],409);
            if(($_POST['cache_effects']??'')!=='1') wp_send_json_error(['message'=>'Acknowledge the internal cache generation change and external cache outbox first.'],400);
            $result=(new GML_Resource_Manifest_Discovery())->refresh_inventory($resource,GML_Resource_Manifest_Store::snapshot_version($manifest),$resource->get_source_revision());
            if(is_wp_error($result)) wp_send_json_error(['message'=>$result->get_error_message().' The manifest or some language snapshots may already have changed; review current state before retrying.','code'=>$result->get_error_code()],409);
            wp_send_json_success(['message'=>'Inventory refreshed for this resource and configured languages using stored translations. No AI translation was requested. Internal cache invalidation and an external cache outbox may have been recorded. The displayed rows still describe the snapshot loaded before this operation.','reload'=>false,'inventory_snapshot'=>$this->inventory_result_snapshot($resource)]);
        }
        if($operation==='priority') {
            $key=sanitize_text_field(wp_unslash($_POST['resource']??''));
            $lang=sanitize_key($_POST['language']??'');
            $resource=GML_Resource_Identity::resolve($key);
            if(!$resource || !$resource->is_eligible() || !in_array($lang,GML_Language_Utils::enabled_local_target_codes(),true)) wp_send_json_error(['message'=>'Invalid resource or language.'],400);
            global $wpdb;
            $manifest=GML_Resource_Manifest_Store::get_by_key($key);
            if(!$manifest || $manifest->discovery_state!=='complete') wp_send_json_error(['message'=>'Scan the current page content first.'],409);
            // This explicit page/language request, unlike inventory-only discovery,
            // authorizes the missing-set enqueue but never resumes paused AI work.
            $discovered=(new GML_Resource_Manifest_Discovery())->discover($resource,$lang);
            if(is_wp_error($discovered) || $discovered!==true) wp_send_json_error(['message'=>is_wp_error($discovered)?$discovered->get_error_message():'Page discovery failed.'],409);
            $manifest=GML_Resource_Manifest_Store::get_by_key($key);
            $relations=GML_Resource_Manifest_Store::relation_table();
            $count=$wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}gml_queue q INNER JOIN $relations s ON s.source_hash=q.source_hash
                SET q.priority=1000 WHERE s.resource_id=%d AND s.manifest_generation=%d AND q.target_lang=%s AND q.status='pending'",
                $manifest->id,$manifest->manifest_generation,$lang));
            if($count===false) wp_send_json_error(['message'=>'Priority update failed.'],500);
            if(GML_Translation_State::work_enabled()) GML_Queue_Processor::ensure_scheduled();
            wp_send_json_success(['state'=>'prioritized','message'=>__('Missing page text was queued and prioritized. Existing failures require explicit recovery. The background pause setting is unchanged.','gml-translate')]);
        }
        wp_send_json_error(['message'=>'Unknown action.'],400);
    }
    private function form_start($operation,array $fields=[]) {
        echo '<form class="gml-workflow-form" method="post"><input type="hidden" name="operation" value="'.esc_attr($operation).'">';
        foreach($fields as $key=>$value) echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
    }
    public function render($tab) {
        if(!current_user_can('manage_options')) return;
        echo '<section class="gml-page-workflow"><div id="gml-workflow-status" role="status" aria-live="polite"></div>';
        if($tab==='pages') $this->pages(); else $this->failures();
        echo '</section>';
    }
    private function pages() {
        global $wpdb;
        echo '<h2>'.esc_html__('Page Translation and SEO Status','gml-translate').'</h2>';
        echo '<p>'.esc_html__('Translation item coverage describes a stored content inventory. Current-version SEO readiness is evaluated separately; 100% does not by itself establish index readiness. Language-level AI queue state is shared across resources and does not mean this page or its protected text is being processed.','gml-translate').'</p>';
        $cache=(array)get_option('gml_resource_cache_worker_status',[]);
        GML_External_Cache_Admin::render();
        if(!apply_filters('gml_resource_cluster_cache_adapters',[])) echo '<p>'.esc_html__('GML page cache updates are active. External server/CDN cache needs an exact-URL adapter; external purge is not yet confirmed.','gml-translate').'</p>';
        $this->form_start('settings');
        echo '<table class="form-table"><tr><th><label for="gml-page-threshold">'.esc_html__('SEO readiness threshold (%)','gml-translate').'</label></th><td><input id="gml-page-threshold" name="threshold" type="number" min="1" max="100" value="'.esc_attr(GML_Page_Readiness_Policy::threshold()).'"></td></tr>';
        echo '<tr><th>'.esc_html__('First-party page demand','gml-translate').'</th><td><label><input type="checkbox" name="demand" value="1" '.checked(get_option('gml_page_demand_enabled',false),true,false).'> '.esc_html__('Enable anonymous aggregate counts after site consent','gml-translate').'</label> <input aria-label="Retention days" type="number" min="1" max="30" name="days" value="'.esc_attr(GML_Page_Demand::retention_days()).'"> '.esc_html__('days','gml-translate').'</td></tr>';
        echo '<tr><th>'.esc_html__('Primary navigation','gml-translate').'</th><td><select name="menu">';
        foreach(get_registered_nav_menus() as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected(get_option('gml_priority_menu_location','primary'),$key,false).'>'.esc_html($label).'</option>';
        echo '</select></td></tr><tr><th>'.esc_html__('Priority resource keys','gml-translate').'</th><td><textarea name="priorities" rows="3" class="large-text">'.esc_textarea(implode("\n",(array)get_option('gml_priority_resource_keys',[]))).'</textarea></td></tr></table>';
        submit_button(__('Save Page Workflow','gml-translate')); echo '</form>';
        $page=max(1,absint($_GET['workflow_page']??1));
        $result=GML_Resource_Approval::list_resources(['page'=>$page,'per_page'=>25]);
        $resources=[];
        foreach($result['rows'] as $row) $resources[]=$row['resource_key'];
        $clusters=GML_Public_Eligibility::get_clusters_bulk($resources);
        $schedules=[];
        $inventory=[];
        $records=$this->readiness_records($result['rows']);
        $inventory_forms=[];
        echo '<table class="widefat striped"><thead><tr><th>'.esc_html__('Page / Language','gml-translate').'</th><th>'.esc_html__('Translation items','gml-translate').'</th><th>'.esc_html__('Current-version SEO readiness','gml-translate').'</th><th>'.esc_html__('Actions','gml-translate').'</th></tr></thead><tbody>';
        foreach($result['rows'] as $row) {
            $status=$clusters[$row['resource_key']]['languages'][$row['target_lang']]??[];
            $policy=$status['page_readiness']??[];
            $critical=$policy['critical_fields']??[];
            $bytes=(int)($policy['source_bytes']??0);
            $length=$bytes?floor((int)($policy['translated_bytes']??0)*1000/$bytes)/10:null;
            if(!isset($schedules[$row['target_lang']])) $schedules[$row['target_lang']]=GML_Translation_Controls::queue_status($row['target_lang']);
            $schedule=$schedules[$row['target_lang']];
            $record=$records[$row['resource_id']][$row['target_lang']]??[];
            if(!isset($inventory[$row['resource_key']]))$inventory[$row['resource_key']]=GML_Resource_Manifest_Manager::diagnostics($row['resource_key']);
            $diagnostics=$inventory[$row['resource_key']];
            $current=in_array($status['machine_status']??'',['complete','incomplete'],true)
                && ($record['status']??'')===($status['machine_status']??'')
                && hash_equals((string)($row['translation_fingerprint']??''),(string)($record['translation_fingerprint']??''))
                && (int)($record['manifest_generation']??0)===(int)($status['manifest_generation']??-1)
                && (int)($record['global_generation']??0)===(int)($status['global_generation']??-1)
                && (int)($record['current_manifest_generation']??0)===(int)($status['manifest_generation']??-1)
                && (int)($record['current_global_generation']??0)===(int)($status['global_generation']??-1)
                && ($record['discovery_state']??'')==='complete'
                && ($diagnostics['manifest_state']??'')==='complete'
                && (int)($diagnostics['current_global_generation']??0)===(int)($status['global_generation']??-1);
            $required=$current?(int)($policy['required_count']??0):(int)($record['required_count']??0);
            $translated=$current?(int)($policy['translated_count']??0):(int)($record['translated_count']??0);
            $percent=$required?floor($translated*1000/$required)/10:0;
            echo '<tr><td><code>'.esc_html($row['resource_key']).'</code><br>'.esc_html(strtoupper($row['target_lang'])).'</td><td>';
            echo esc_html__('Translation item coverage','gml-translate').': '.esc_html($record?$percent.'% ('.$translated.' / '.$required.')':__('Not recorded','gml-translate')).'<br>';
            echo esc_html__('Stored inventory version:','gml-translate').' '.esc_html($record['manifest_generation']??__('Not recorded','gml-translate')).'<br>';
            if($current){
                echo esc_html__('Resolved coverage','gml-translate').': '.esc_html(($policy['resolved_percent']??0).'%').'<br>';
                foreach(['auto_count'=>__('Auto','gml-translate'),'manual_count'=>__('Manual','gml-translate'),'keep_source_count'=>__('Keep source','gml-translate'),'unresolved_count'=>__('Unresolved','gml-translate')] as $key=>$label)echo esc_html($label).': '.esc_html($policy[$key]??0).' ';
            }else{
                echo '<p>'.esc_html__('Stored inventory figures are not a measurement of the edited version. Current counts, missing fields and length coverage await evaluation.','gml-translate').'</p>';
            }
            echo '<p>'.esc_html__('Language-level AI queue:','gml-translate').' '.esc_html($schedule['state']??'unknown').'</p></td><td>';
            $reason=self::reason_label($status['reason']??'unknown', $policy);
            if(!$current && in_array($status['reason']??'unknown',['ready','eligible','eligible_partial','stale','unknown','rebuilding','render_error'],true))$reason=__('Current-version readiness needs evaluation.','gml-translate');
            echo '<strong>'.esc_html($reason).'</strong><br>';
            $length_label=!$current?__('Pending current-version evaluation','gml-translate'):(!empty($policy['unknown_source_count'])?sprintf(__('Incomplete measurement: %d source lengths are not recorded.','gml-translate'),(int)$policy['unknown_source_count']):($length===null?__('Not measured','gml-translate'):$length.'%'));
            echo esc_html__('Length coverage:','gml-translate').' '.esc_html($length_label).'<br>';
            echo esc_html__('Missing fields:','gml-translate').' '.esc_html($current?($critical?implode(', ',$critical):__('None','gml-translate')):__('Not evaluated for this version','gml-translate')).'<br>';
            echo esc_html__('Critical unresolved:','gml-translate').' '.esc_html($current?($policy['critical_unresolved_count']??$row['critical_missing_count']):__('Not evaluated for this version','gml-translate'));
            self::render_status_diagnostics($status);
            $this->readiness_work($diagnostics,$record,$current);
            echo '</td><td>';
            $resource=empty($inventory_forms[$row['resource_key']])?GML_Resource_Identity::resolve($row['resource_key']):null;
            $manifest=$resource?GML_Resource_Manifest_Store::get_by_key($resource->get_key()):null;
            if($resource && $manifest){
                $inventory_forms[$row['resource_key']]=true;
                $this->form_start('inventory',['resource'=>$row['resource_key'],'snapshot'=>$this->inventory_token($resource,$manifest)]);
                echo '<p><label><input type="checkbox" name="cache_effects" value="1" required> '.esc_html__('Allow internal GML page-cache generation changes and resource URL cache outbox entries. Configured adapters may later purge public resource tags and current/historical URLs.','gml-translate').'</label></p>';
                echo '<button type="submit" class="button">'.esc_html__('Refresh inventory only — all configured languages','gml-translate').'</button><p>'.esc_html__('Reuses stored translations; does not queue missing translations or start retries. A failed refresh may need manual follow-up.','gml-translate').'</p></form>';
            }
            $this->form_start('priority',['resource'=>$row['resource_key'],'language'=>$row['target_lang']]);

            echo '<button type="submit" class="button">'.esc_html__('Queue Missing Text and Prioritize','gml-translate').'</button></form> ';
            echo '<a href="'.esc_url(add_query_arg(['page'=>'gml-translate','tab'=>'failures','resource'=>$row['resource_id'],'language'=>$row['target_lang']],admin_url('admin.php'))).'">'.esc_html__('Review Items','gml-translate').'</a></td></tr>';
        }
        echo '</tbody></table>';
        $this->pagination($page,$result['pages']);
    }
    private function inventory_token($resource,$manifest) {
        return hash_hmac('sha256',wp_json_encode([$resource->get_key(),GML_Resource_Manifest_Store::snapshot_version($manifest),$resource->get_source_revision()]),wp_salt('nonce'));
    }
    /** One bounded read for displayed resource/language pairs, never a rescan. */
    private function readiness_records(array $rows) {
        global $wpdb;
        $where=[];$args=[];$result=[];
        foreach(array_slice($rows,0,25) as $row){
            $where[]='(r.resource_id=%d AND r.target_lang=%s)';
            array_push($args,(int)$row['resource_id'],(string)$row['target_lang']);
        }
        if(!$where)return [];
        $table=GML_Resource_Manifest_Store::readiness_table();
        $manifests=GML_Resource_Manifest_Store::manifest_table();
        $records=$wpdb->get_results($wpdb->prepare("SELECT r.resource_id,r.target_lang,r.manifest_generation,r.global_generation,r.required_count,r.translated_count,r.translation_fingerprint,r.status,r.calculated_at,m.manifest_generation AS current_manifest_generation,m.global_generation AS current_global_generation,m.discovery_state FROM $table r INNER JOIN $manifests m ON m.id=r.resource_id WHERE ".implode(' OR ',$where),$args),ARRAY_A);
        if($wpdb->last_error!=='')return [];
        foreach((array)$records as $record)$result[$record['resource_id']][$record['target_lang']]=$record;
        return $result;
    }
    private function recorded_time($value,$mysql=false) {
        if(!$value)return __('Not recorded','gml-translate');
        if($mysql){
            try{$value=(new DateTimeImmutable((string)$value,wp_timezone()))->getTimestamp();}
            catch(Exception $error){return __('Not recorded','gml-translate');}
        }
        return wp_date('Y-m-d H:i:s T',(int)$value);
    }
    /** Show only existing evidence. A global lock is not per-page liveness. */
    private function readiness_work(array $diagnostics,array $record,$current) {
        $evaluated=in_array($record['status']??'',['complete','incomplete'],true);
        echo '<details class="gml-readiness-work"><summary>'.esc_html__('Inventory and readiness work','gml-translate').'</summary>';
        echo '<p>'.esc_html($evaluated?__('Stored readiness evaluation:','gml-translate'):__('Readiness state recorded:','gml-translate')).' '.esc_html($this->recorded_time($record['calculated_at']??'',true));
        if($evaluated && !$current)echo ' '.esc_html__('(previous snapshot)','gml-translate');
        echo '</p>';
        if(!$evaluated)echo '<p>'.esc_html__('This state has no separately recorded completion time; the state timestamp is not proof of a finished evaluation.','gml-translate').'</p>';
        echo '<p>'.esc_html__('Manifest state:','gml-translate').' '.esc_html($diagnostics['manifest_state']??'unknown').' / '.esc_html__('Readiness row:','gml-translate').' '.esc_html($record['status']??'missing').'</p>';
        echo '<p>'.esc_html__('Page in inventory pending list:','gml-translate').' '.esc_html(!empty($diagnostics['resource_pending'])?__('Yes','gml-translate'):__('No','gml-translate')).'</p>';
        echo '<p>'.esc_html__('Site-wide inventory worker lock:','gml-translate').' '.esc_html(!empty($diagnostics['lock_active'])?__('Held','gml-translate'):__('Not held','gml-translate')).'</p>';
        echo '<p>'.esc_html__('A pending-list entry, claimed readiness row or site-wide lock does not confirm this page is currently running. Absence from the list does not prove completion.','gml-translate').'</p>';
        $events=array_filter(array_map('intval',array_intersect_key($diagnostics,array_flip(['next_dirty_run','next_inventory_recovery','next_inventory_page','next_backfill_run']))));
        echo '<p>'.esc_html__('Next recorded site-wide inventory event:','gml-translate').' '.esc_html($this->recorded_time($events?min($events):0)).'</p>';
        $drain = wp_next_scheduled( GML_Resource_Readiness::REBUILD_HOOK, [ 'drain' ] );
        $recovery = wp_next_scheduled( GML_Resource_Readiness::REBUILD_HOOK, [ 'recovery' ] );
        echo '<p>' . esc_html__( 'Separate readiness rebuild: next drain / hourly recovery:', 'gml-translate' ) . ' ' . esc_html( $this->recorded_time( $drain ) . ' / ' . $this->recorded_time( $recovery ) ) . '</p>';
        if(!empty($diagnostics['resource_retry_after']))echo '<p>'.esc_html__('Recorded page retry time:','gml-translate').' '.esc_html($this->recorded_time($diagnostics['resource_retry_after'])).'</p>';
        $failure=$diagnostics['last_failure']??[];
        if($failure)echo '<p>'.esc_html__('Most recent recorded inventory failure (may be historical):','gml-translate').' '.esc_html($failure['error_code']??'unknown').' / '.esc_html($failure['phase']??'unknown').' / '.esc_html($this->recorded_time($failure['updated_at']??0)).'</p>';
        echo '<p>'.esc_html__('Recorded event and retry times are scheduling data, not completion estimates or proof that a task executed.','gml-translate').'</p></details>';
    }
    private function inventory_items( $language, $resource, $page, $scope = '' ) {
        if ( ! $resource && $scope === '' ) {
            echo '<p>' . esc_html__( 'Choose a resource ID above, or open Needs Attention from Page Progress, to inspect manifest-only items. Translation queue results do not establish inventory completeness.', 'gml-translate' ) . '</p>';
            return;
        }
        $result = GML_Resource_Manifest_Store::inventory_gaps( $language, $resource, $page, $scope );
        if ( ! empty( $result['error'] ) ) { echo '<p class="notice notice-error">' . esc_html__( 'The inventory could not be read. This is not evidence that no items need attention.', 'gml-translate' ) . '</p>'; return; }
        echo '<h3>' . esc_html__( 'Current inventory items — independent of the AI queue', 'gml-translate' ) . '</h3><p>' . esc_html__( 'Only current complete manifests are listed here. A pending or stale inventory must be checked in Page Progress. Missing source cannot be translated or resolved by guessing.', 'gml-translate' ) . '</p>';
        echo '<p>' . esc_html__( 'Counts below are resource-language references; shared assets may appear on several resources. This view performs no scan, refresh, enqueue or cache maintenance.', 'gml-translate' ) . '</p>';
        echo '<p>' . esc_html( sprintf( __( '%d inventory-language items requiring source or translation review', 'gml-translate' ), $result['total'] ) ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Resource / language', 'gml-translate' ) . '</th><th>' . esc_html__( 'Source / metadata', 'gml-translate' ) . '</th><th>' . esc_html__( 'Queue / action', 'gml-translate' ) . '</th></tr></thead><tbody>';
        foreach ( $result['rows'] as $row ) {
            echo '<tr class="gml-inventory-item"><td><code>' . esc_html( $row->resource_key ) . '</code><br>' . esc_html( strtoupper( $row->target_lang ) ) . '</td><td>';
            echo $row->source_text !== null ? esc_html( wp_html_excerpt( $row->source_text, 300, '…' ) ) : '<strong>' . esc_html__( 'Source unavailable; the original cannot be reviewed here. Do not guess. Review scope before refreshing the authoritative inventory.', 'gml-translate' ) . '</strong>';
            $issue_labels = [ 'source_unavailable'=>__('Inventory anomaly: source unavailable; cannot translate or queue this reference.','gml-translate'), 'unqueued'=>__('Source verified; no active queue entry. Review permits a manual translation.','gml-translate'), 'held'=>__('Held translation: use the existing review controls.','gml-translate'), 'queued'=>__('A queue record already exists; this is not an unqueued source.','gml-translate') ];
            echo '<p><strong>' . esc_html( $issue_labels[$row->issue_type] ?? $row->issue_type ) . '</strong></p>';
            if ( !(int)$row->source_bytes ) echo '<p>' . esc_html__('Source length unavailable; no zero-length resolution was inferred.','gml-translate') . '</p>';
            echo '<p><code>' . esc_html( $row->source_hash ) . '</code> / ' . esc_html( $row->context_type ) . '</p></td><td>' . esc_html( $row->queue_id ? $row->queue_status : __( 'No translation queue entry', 'gml-translate' ) );
            $url = add_query_arg( [ 'page'=>'gml-translate','tab'=>'review','resource'=>$row->resource_key,'lang'=>$row->target_lang,'edit_hash'=>$row->source_hash ], admin_url( 'admin.php' ) );
            echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Review current inventory', 'gml-translate' ) . '</a></p></td></tr>';
        }
        echo '</tbody></table>';
        if ( $result['pages'] > 1 ) $this->pagination( $page, $result['pages'] );
    }

    private function failures() {
        global $wpdb;
        $lang=sanitize_key($_GET['language']??'');
        $inventory_scope = sanitize_key($_GET['scope']??'current');
        if(in_array($inventory_scope,['inventory','unqueued','source_unavailable'],true)){
            $resource=absint($_GET['resource']??0);$page=max(1,absint($_GET['workflow_page']??1));
            echo '<h2>'.esc_html__('Inventory issues — read only','gml-translate').'</h2><form method="get"><input type="hidden" name="page" value="gml-translate"><input type="hidden" name="tab" value="failures"><select name="scope">';
            foreach(['inventory'=>__('Current inventory issues','gml-translate'),'unqueued'=>__('Verified source / unqueued','gml-translate'),'source_unavailable'=>__('Source unavailable / inventory integrity','gml-translate'),'current'=>__('Current queue actions','gml-translate'),'history'=>__('Queue history','gml-translate')] as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($inventory_scope,$key,false).'>'.esc_html($label).'</option>';
            echo '</select> <input name="language" aria-label="Language" value="'.esc_attr($lang).'"> <input name="resource" aria-label="Resource ID" type="number" value="'.esc_attr($resource?:'').'"> <button class="button">'.esc_html__('Filter','gml-translate').'</button></form>';
            $this->inventory_items($lang,$resource,$page,$inventory_scope==='inventory'?'all':$inventory_scope);return;
        }
        $history=($_GET['scope']??'current')==='history';
        $resolved=($_GET['scope']??'current')==='resolved';
        $deferred=($_GET['scope']??'current')==='deferred';
        $resource=absint($_GET['resource']??0);
        $reason=sanitize_text_field(wp_unslash($_GET['reason']??''));
        $page=max(1,absint($_GET['workflow_page']??1));
        $scope=GML_Translation_Readiness::current_queue_scope_sql('q');
        if($scope==='') $scope='1=1'; // Unknown inventory remains visible, never silently obsolete.
        $scope="(($scope) OR q.error_message LIKE '[candidate_ready]%')";
        $where=$history?"((q.status='failed' AND NOT ($scope)) OR (q.status='completed' AND COALESCE(q.error_message,'')<>''))":"q.status='failed' AND ($scope)";
        if(!$history) {
            $valid="EXISTS(SELECT 1 FROM {$wpdb->prefix}gml_index ti WHERE ti.source_hash=q.source_hash AND ti.source_lang=q.source_lang AND ti.target_lang=q.target_lang AND ti.status IN ('auto','manual'))";
            $held="EXISTS(SELECT 1 FROM {$wpdb->prefix}gml_index ti WHERE ti.source_hash=q.source_hash AND ti.source_lang=q.source_lang AND ti.target_lang=q.target_lang AND ti.status NOT IN ('auto','manual'))";
            $join=GML_Item_Resolution::join_sql('m','s','q.target_lang','q.source_lang');
            $local=$resource?$wpdb->prepare(' AND m.id=%d',$resource):'';
            $relation="SELECT 1 FROM ".GML_Resource_Manifest_Store::relation_table().' s INNER JOIN '.GML_Resource_Manifest_Store::manifest_table()." m ON m.id=s.resource_id AND m.manifest_generation=s.manifest_generation $join
                WHERE s.source_hash=q.source_hash AND s.context_type=q.context_type AND m.discovery_state='complete'
                AND m.global_generation=".(int)GML_Resource_Manifest_Manager::global_generation().$local;
            $where=$resolved?"NOT $held AND EXISTS($relation AND k.id IS NOT NULL)":"(q.status IN ('failed','pending','processing') OR $held) AND ($scope) AND (NOT $valid OR q.error_message LIKE '[candidate_ready]%') AND EXISTS($relation AND (k.id IS NULL OR $held))";
            if(!$resolved) $where.=$deferred?' AND q.priority<0':' AND q.priority>=0';
        }
        if($lang!=='') $where.=$wpdb->prepare(' AND q.target_lang=%s',$lang);
        if($reason!=='') $where.=$wpdb->prepare(' AND q.error_message LIKE %s','%'.$wpdb->esc_like($reason).'%');
        if($resource) $where.=$wpdb->prepare(' AND EXISTS(SELECT 1 FROM '.GML_Resource_Manifest_Store::relation_table().' s INNER JOIN '.GML_Resource_Manifest_Store::manifest_table().' m ON m.id=s.resource_id AND m.manifest_generation=s.manifest_generation WHERE s.source_hash=q.source_hash AND m.id=%d)',$resource);
        $table=$wpdb->prefix.'gml_queue';
        $group="SELECT MAX(q.id) AS id,COUNT(*) AS failure_records FROM $table q WHERE $where GROUP BY q.source_hash,q.source_lang,q.target_lang,q.context_type,BINARY q.source_text";
        $total=(int)$wpdb->get_var("SELECT COUNT(*) FROM ($group) assets");
        $rows=$wpdb->get_results($wpdb->prepare("SELECT q.*,assets.failure_records FROM $table q INNER JOIN ($group) assets ON assets.id=q.id ORDER BY q.processed_at DESC,q.id DESC LIMIT 20 OFFSET %d",($page-1)*20));
        echo '<h2>'.esc_html__('Failed / Needs Attention','gml-translate').'</h2><form method="get"><input type="hidden" name="page" value="gml-translate"><input type="hidden" name="tab" value="failures"><select name="scope">';
        foreach(['inventory'=>__('Current inventory issues','gml-translate'),'unqueued'=>__('Verified source / unqueued','gml-translate'),'source_unavailable'=>__('Source unavailable / inventory integrity','gml-translate'),'current'=>__('Current actionable','gml-translate'),'resolved'=>__('Kept source decisions','gml-translate'),'deferred'=>__('Deferred','gml-translate'),'history'=>__('History','gml-translate')] as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($history?'history':($resolved?'resolved':($deferred?'deferred':'current')),$key,false).'>'.esc_html($label).'</option>';
        echo '</select> <input name="language" placeholder="'.esc_attr__('Language','gml-translate').'" value="'.esc_attr($lang).'"> <input name="resource" type="number" placeholder="'.esc_attr__('Resource ID','gml-translate').'" value="'.esc_attr($resource?:'').'"> <input name="reason" placeholder="'.esc_attr__('Error category','gml-translate').'" value="'.esc_attr($reason).'"> <button class="button">'.esc_html__('Filter','gml-translate').'</button></form>';
        $this->inventory_items($lang,$resource,$page);
        echo '<table class="widefat striped"><thead><tr><th>'.esc_html__('Source / Context','gml-translate').'</th><th>'.esc_html__('Error','gml-translate').'</th><th>'.esc_html__('Translation / Actions','gml-translate').'</th></tr></thead><tbody>';
        foreach($rows as $row) {
            $snapshot=GML_Manual_Translation::snapshot($row->id);
            $token=$snapshot?GML_Manual_Translation::token($snapshot):'';
            if((int)$row->failure_records>1) {
                $history_rows=$wpdb->get_results($wpdb->prepare("SELECT id,processed_at,created_at,attempts,error_message FROM $table WHERE source_hash=%s AND source_lang=%s AND target_lang=%s AND context_type=%s AND BINARY source_text=BINARY %s ORDER BY id DESC LIMIT 25",$row->source_hash,$row->source_lang,$row->target_lang,$row->context_type,$row->source_text));
            } else $history_rows=[];
            echo '<tr data-queue-id="'.esc_attr($row->id).'"><td style="max-width:380px;overflow-wrap:anywhere;">'.esc_html($row->source_text).'<p>'.esc_html(strtoupper($row->target_lang).' / '.$row->context_type).'</p><details><summary>'.esc_html__('Affected pages','gml-translate').' ('.count($snapshot['resources']??[]).')</summary>';
            foreach($snapshot['resources']??[] as $ref) echo '<div><code>'.esc_html($ref['resource_key']).'</code></div>';
            echo '</details></td><td style="max-width:260px;overflow-wrap:anywhere;">'.esc_html(GML_AI_HTTP_Transport::redact($row->error_message)).'<p>'.esc_html($row->processed_at?:$row->created_at).' / '.esc_html($row->attempts).' '.esc_html__('attempts','gml-translate').'</p></td><td>';
            $diagnostic=GML_Translation_Error::diagnostic($row);
            if($diagnostic) {
                echo '<details class="gml-protected-diagnostic"><summary>'.esc_html__('Protected content difference (not saved)','gml-translate').'</summary><dl>';
                foreach (['rule'=>__('Rule','gml-translate'),'source_token'=>__('Source token','gml-translate'),'candidate_token'=>__('Candidate token','gml-translate'),'source_hash'=>__('Source hash','gml-translate')] as $key=>$label)
                    echo '<dt>'.esc_html($label).'</dt><dd><code>'.esc_html($diagnostic[$key]??__('Missing token','gml-translate')).'</code></dd>';
                echo '</dl><p>'.esc_html__('This rejected candidate was not written to Translation Memory. Sensitive URL parts are replaced with identity digests. Review before editing.','gml-translate').'</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere;max-width:560px;">'.esc_html($diagnostic['candidate']??'').'</pre>';
                if(!empty($diagnostic['candidate_truncated'])) echo '<p>'.esc_html__('Diagnostic candidate was truncated at the storage limit.','gml-translate').'</p>';
                echo '</details>';
            } elseif(strpos((string)$row->error_message,'[protected_term]')===0) {
                echo '<p>'.esc_html__('No candidate diagnostic was retained for this attempt. The old message alone cannot prove what the provider changed.','gml-translate').'</p>';
            }
            if($history_rows) {
                echo '<details><summary>'.esc_html(sprintf(__('%d stored records for this asset','gml-translate'),$row->failure_records)).'</summary>';
                foreach($history_rows as $entry) echo '<p>'.esc_html(($entry->processed_at?:$entry->created_at).' / '.$entry->attempts.' / '.GML_AI_HTTP_Transport::redact($entry->error_message)).'</p>';
                echo '</details>';
            }
            if(!$history && $snapshot) {
                $fields=['id'=>$row->id,'snapshot'=>$token];
                echo '<p>'.esc_html__('Manual translation updates this shared asset on all affected pages. Keep source text applies only to the selected page and language.','gml-translate').'</p>';
                foreach($snapshot['resources'] as $ref) {
                    if($resource && (int)$ref['id']!==$resource) continue;
                    $decision=GML_Item_Resolution::snapshot($row->id,$ref['id']);
                    if(!$decision) continue;
                    $active=!empty($decision['decision']);
                    $this->form_start($active?'revoke_keep_source':'keep_source',['id'=>$row->id,'resource_id'=>$ref['id'],'resolution_snapshot'=>GML_Item_Resolution::token($decision)]);
                    echo '<p><code>'.esc_html($ref['resource_key']).'</code> / '.esc_html(strtoupper($row->target_lang)).'</p>';
                    if(!$active && !empty($decision['relation']['critical'])) echo '<p class="gml-critical-warning">'.esc_html__('Critical content: keeping source may publish untranslated SEO, product, payment or safety information. Verify this exact source and page before confirming.','gml-translate').'</p><label><input type="checkbox" name="critical_confirmation" value="KEEP SOURCE" required> '.esc_html__('I explicitly approve this critical item in its original language on this page.','gml-translate').'</label><br>';
                    if(!$active) echo '<p>'.esc_html__('This resolves the item for this page; it does not count as translated. A changed source snapshot requires a new decision.','gml-translate').'</p>';
                    echo '<button class="button">'.esc_html($active?__('Revoke Keep source','gml-translate'):__('Keep source text','gml-translate')).'</button></form>';
                }
                if($resolved) {
                    echo '<p>'.esc_html__('Revoke the page decision before requesting a replacement translation for that page.','gml-translate').'</p></td></tr>';
                    continue;
                }
                $this->form_start('save',$fields);
                if(!empty($snapshot['tm'])) echo '<details><summary>'.esc_html__('Saved translation','gml-translate').' ('.esc_html($snapshot['tm']['status']).')</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere;">'.esc_html($snapshot['tm']['translated_text']).'</pre></details>';
                echo '<textarea name="translation" class="large-text" rows="4" aria-label="'.esc_attr__('Translation','gml-translate').'">'.esc_textarea($snapshot['tm']['translated_text']??'').'</textarea>';
                $candidate=(array)get_option('gml_translation_candidate_'.(int)$row->id,[]);
                if ( ( $candidate['snapshot'] ?? null ) === $token && is_string( $candidate['text'] ?? null ) && $candidate['text'] !== '' ) {
                    echo '<details class="gml-workflow-proposal"><summary>'.esc_html__('AI candidate (not saved)','gml-translate').'</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere;">'.esc_html($candidate['text']).'</pre>';
                    echo '<button type="button" class="button gml-use-proposal">'.esc_html__('Use candidate in editor','gml-translate').'</button></details>';
                }
                if(($snapshot['tm']['status']??'')==='pending') echo '<label><input type="checkbox" name="release_hold" value="1"> '.esc_html__('I reviewed this held text and explicitly release it as manual.','gml-translate').'</label><br>';
                echo '<button class="button">'.esc_html__('Save Manual Translation','gml-translate').'</button></form>';
                $this->form_start('ai',$fields);
                echo '<button class="button button-primary">'.esc_html__('AI Translate This Item','gml-translate').'</button></form>';
                $this->form_start('defer',$fields);
                echo '<button class="button">'.esc_html__('Defer','gml-translate').'</button></form>';
            } else echo esc_html__('Historical or stale source: rescan current content before translating.','gml-translate');
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if(!$rows) echo '<p>'.esc_html__('No matching translation queue entries. This does not establish inventory completeness; see current inventory items above. Historical failures remain in History.','gml-translate').'</p>';
        $this->pagination($page,(int)ceil($total/20));
    }
    private function pagination($page,$pages) {
        echo '<p>'.esc_html($page.' / '.max(1,$pages)).' ';
        if($page>1) echo '<a class="button" href="'.esc_url(add_query_arg('workflow_page',$page-1)).'">'.esc_html__('Previous','gml-translate').'</a> ';
        if($page<$pages) echo '<a class="button" href="'.esc_url(add_query_arg('workflow_page',$page+1)).'">'.esc_html__('Next','gml-translate').'</a>';
        echo '</p>';
    }
    public static function render_status_diagnostics( array $status ) {
        $labels = [
            'inventory_not_current' => __( 'Inventory: current-version evaluation is required.', 'gml-translate' ),
            'source_unavailable' => __( 'Inventory integrity: source text is unavailable; do not translate the hash or automatically Keep source.', 'gml-translate' ),
            'source_length_unavailable' => __( 'Length measurement: some source lengths are unavailable.', 'gml-translate' ),
            'translation_missing' => __( 'Translation completeness: unresolved items remain; inspect their sources first.', 'gml-translate' ),
            'quality_hold' => __( 'Translation review: held content requires explicit review.', 'gml-translate' ),
            'critical_missing' => __( 'Critical fields: unresolved content remains.', 'gml-translate' ),
        ];
        echo '<ul class="gml-status-diagnostics">';
        if ( array_key_exists( 'source_indexable', $status ) ) echo '<li>' . esc_html( $status['source_indexable'] ? __( 'Source indexing policy: indexable under the current resource checks; search-engine indexing is not guaranteed.', 'gml-translate' ) : __( 'Source indexing policy: noindex or excluded. Completing translations does not override this policy.', 'gml-translate' ) ) . '</li>';
        foreach ( $status['page_readiness']['diagnostic_reasons'] ?? [] as $code ) if ( isset( $labels[$code] ) ) echo '<li>' . esc_html( $labels[$code] ) . '</li>';
        echo '<li>' . esc_html__( 'Public / Private is GML publication eligibility, not an HTTP status or a cache-freshness guarantee.', 'gml-translate' ) . '</li></ul>';
    }

    /** Read only the completed operation's current resource; no scheduler or adapter call. */
    private function inventory_result_snapshot( $resource ) {
        global $wpdb;
        $manifest = GML_Resource_Manifest_Store::get_by_key( $resource->get_key() );
        if ( ! $manifest ) return [ 'error' => 'manifest_unavailable' ];
        // Inventory AJAX deliberately skips normal frontend initialization.
        // Reuse only its read-only source-policy filter for this observation.
        $indexability = [ new GML_Publication_Gate( null, false ), 'filter_indexability_bulk' ];
        add_filter( 'gml_translation_resources_indexable', $indexability, 10, 3 );
        try { $cluster = GML_Public_Eligibility::get_cluster( $resource ); }
        finally { remove_filter( 'gml_translation_resources_indexable', $indexability, 10 ); }
        $languages = [];
        foreach ( $cluster['languages'] as $lang => $status ) {
            if ( $lang === $cluster['source_lang'] ) continue;
            $policy = $status['page_readiness'] ?? [];
            $languages[$lang] = [ 'machine' => $status['machine_status'], 'public_eligible' => $status['public_eligible'], 'reason' => $status['reason'],
                'diagnostic_reasons' => $policy['diagnostic_reasons'] ?? [], 'required' => $policy['required_count'] ?? null,
                'translated' => $policy['translated_count'] ?? null, 'unknown_source_lengths' => $policy['unknown_source_count'] ?? null ];
        }
        $token = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", GML_Page_Cache::CLUSTER_PREFIX . (int) $manifest->id ) );
        $read_failed = $wpdb->last_error !== ''; $cursor = GML_Resource_Cache_Worker::cursor( $manifest->id );
        $read_failed = $read_failed || $wpdb->last_error !== '';
        $current_observation = is_string( $token ) && $token !== '' && hash_equals( $token, (string) ( $cursor['token'] ?? '' ) );
        return [ 'observed_at' => current_time( 'mysql', true ), 'resource_key' => $resource->get_key(), 'manifest_generation' => (int) $manifest->manifest_generation,
            'global_generation' => (int) $manifest->global_generation, 'manifest_state' => $manifest->discovery_state, 'source_indexable' => $cluster['resource_indexable'], 'languages' => $languages,
            'cache' => [ 'internal_generation' => GML_Page_Cache::generation(), 'outbox_pending' => $read_failed ? null : (bool) $token,
                'recorded_state' => $read_failed ? 'read_failed' : ( $current_observation ? ( $cursor['state'] ?? 'pending' ) : ( $token ? 'pending_unobserved' : 'no_pending_record' ) ),
                'observation_matches_pending_token' => $current_observation, 'observation_scope' => 'stored_record_only_host_and_config_not_revalidated', 'public_freshness' => 'not_established_by_inventory_refresh' ] ];
    }

    public static function reason_label($reason, array $policy = []) {
        if ( $reason === 'below_page_threshold' ) {
            $diagnostics = $policy['diagnostic_reasons'] ?? [];
            if ( in_array( 'source_unavailable', $diagnostics, true ) ) return __( 'Inventory source text is unavailable. Refresh authoritative inventory before translating; do not translate the hash.', 'gml-translate' );
            if ( in_array( 'source_length_unavailable', $diagnostics, true ) ) return __( 'Source length measurement is incomplete. Verify the current inventory before assessing coverage.', 'gml-translate' );
        }
        $labels=['ready'=>__('SEO ready','gml-translate'),'eligible'=>__('SEO ready','gml-translate'),'eligible_partial'=>__('SEO ready under the page policy','gml-translate'),
            'critical_missing'=>__('Critical items still need a translation or an explicit source decision.','gml-translate'),
            'below_page_threshold'=>__('Resolved count or length coverage is below the page threshold.','gml-translate'),
            'quality_hold'=>__('A quality hold must be reviewed before publication.','gml-translate'),'rejected'=>__('The current page review is rejected.','gml-translate'),
            'stale'=>__('The current source or translation snapshot needs readiness evaluation.','gml-translate'),'resource_noindex'=>__('The source page is noindex or excluded.','gml-translate'),
            'unknown'=>__('The current page has not been measured.','gml-translate')];
        return $labels[$reason]??$reason;
    }
}
