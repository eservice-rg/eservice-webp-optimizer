<?php
require '/wordpress/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once WP_PLUGIN_DIR.'/plugin-check/plugin.php';
use WordPress\Plugin_Check\Checker\Default_Check_Repository;
use WordPress\Plugin_Check\Checker\Check_Repository;
use WordPress\Plugin_Check\Checker\Check_Categories;
use WordPress\Plugin_Check\Checker\Check_Context;
use WordPress\Plugin_Check\Checker\Checks;
$repo=new Default_Check_Repository();
$checks=Check_Categories::filter_checks_by_categories($repo->get_checks(Check_Repository::TYPE_STATIC),['plugin_repo'])->to_map();
$ctx=new Check_Context(WP_PLUGIN_DIR.'/eservice-webp-optimizer/eservice-webp-optimizer.php','eservice-webp-optimizer','new');
foreach($checks as $slug=>$check){
 try{$result=(new Checks())->run_checks($ctx,[$check]); echo json_encode(['check'=>$slug,'errors'=>$result->get_error_count(),'warnings'=>$result->get_warning_count(),'details'=>$result->get_errors(),'notices'=>$result->get_warnings()],JSON_UNESCAPED_SLASHES)."\n";}
 catch(Throwable $e){echo json_encode(['check'=>$slug,'incomplete'=>$e->getMessage()])."\n";}
}
echo "PCP COMPLETE\n";
