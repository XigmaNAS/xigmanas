<?php
/*
	diag_infos_raid.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
*/

require_once 'autoload.php';
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once 'diag_infos.inc';

$sphere_array = ['concat','mirror','stripe','vinum'];
$pgtitle = [gettext('Diagnostics'),gettext('Information'),gettext('Software RAID')];
$document = new_page($pgtitle);
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
diagInfosAddTabs($document,'diag_infos_raid.php');
$area_data = $pagecontent->add_area_data();
foreach($sphere_array as $sphere_record):
	$tds = $area_data->add_table_data_settings();
	$tds->ins_colgroup_data_settings();
	$thead = $tds->addTHEAD();
	$thead->c2_titleline(sprintf('GEOM %s',$sphere_record));
	$pre = $tds->addTBODY()->
		addTR()->
			insTDwC('celltag',gettext('Information'))->
			addTDwC('celldata')->
				addElement('pre',['class' => 'cmdoutput']);
	if(count(get_conf_disks_filtered_ex('class',sprintf('g%s',$sphere_record))) > 0):
		unset($rawdata);
		disks_geom_cmd($sphere_record,'list','',true,false,$rawdata);
		$pre->addElement('span',[],implode("\n",$rawdata));
	else:
		$pre->addElement('span',[],gettext('n/a'));
	endif;
endforeach;
$document->render();
