<?php
require __DIR__.'/../bootstrap-mock.php';
require __DIR__.'/../../admin/class-page-workflow-admin.php';
$cases=[
 ['below_page_threshold',['diagnostic_reasons'=>['source_unavailable','source_length_unavailable','translation_missing']],'Inventory source text is unavailable'],
 ['below_page_threshold',['diagnostic_reasons'=>['source_length_unavailable','translation_missing']],'Source length measurement is incomplete'],
 ['below_page_threshold',['diagnostic_reasons'=>['translation_missing']],'Resolved count or length coverage is below'],
 ['resource_noindex',['diagnostic_reasons'=>['source_unavailable']],'The source page is noindex or excluded'],
 ['quality_hold',['diagnostic_reasons'=>['source_unavailable']],'A quality hold'],
 ['stale',['diagnostic_reasons'=>['source_unavailable']],'The current source or translation snapshot'],
 ['eligible_partial',['diagnostic_reasons'=>['translation_missing']],'SEO ready under the page policy'],
];
foreach($cases as [$reason,$policy,$label])gml_test_assert(strpos(GML_Page_Workflow_Admin::reason_label($reason,$policy),$label)===0,'display distinguishes '.$reason.' / '.implode(',',$policy['diagnostic_reasons']));
echo "OK readiness labels are presentation-only\n";
