<?php
/*
	diag_infos_disks_info.php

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

use common\arr;

$a_disk = &arr::make_branch($config,'disks','disk');
$pgtitle = [gettext('Diagnostics'),gettext('Information'),gettext('Disks (Info)')];
$document = new_page($pgtitle);
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
diagInfosAddTabs($document,'diag_infos_disks_info.php');
//	create data area
$content = $pagecontent->add_area_data();
//	display information, warnings and errors
if(empty($a_disk)):
	$content->
		add_table_data_settings()->
			ins_colgroup_data_settings()->
			push()->
			addTHEAD()->
				c2_titleline(gettext('Disks (Info) Information'))->
			pop()->
			addTBODY()->
				addTR()->
					addTDwC('celltag',gettext('Information'))->
					addTDwC('celldata',gettext('No configured disks found.'));
else:
	foreach($a_disk as $diskk => $diskv):
		$diskcontent = $content->
			add_table_data_settings()->
				ins_colgroup_data_settings();
		$thead = $diskcontent->addTHEAD();
		$tbody = $diskcontent->addTBODY();
		$thead->c2_titleline(sprintf(gettext('Device /dev/%s - %s'),$diskv['name'],$diskv['desc']));
		exec(sprintf('diskinfo -v %s',escapeshellarg($diskv['devicespecialfile'])),$rawdata);
//		remove first line
		$rawdata = array_slice($rawdata,1);
		foreach($rawdata as $line):
			$a_line = explode('#',$line);
			if(count($a_line) === 2):
				$tbody->
					addTR()->
						insTDwC('celltag',ucfirst(trim($a_line[1])))->
						insTDwC('celldata',trim($a_line[0]));
			endif;
		endforeach;
		unset($rawdata);
	endforeach;
endif;
$document->render();
