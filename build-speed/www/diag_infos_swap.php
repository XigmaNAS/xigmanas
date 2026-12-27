<?php
/*
	diag_infos_swap.php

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

require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once 'diag_infos.inc';

function diag_infos_swap_ajax() {
	global $g,$config;

	$swapdevice = 'NONE';
	$swapinfo = sprintf('%s/swapdevice',$g['etc_path']);
	if(file_exists($swapinfo)):
		$swapdevice = trim(file_get_contents($swapinfo));
	endif;
	if($swapdevice == 'NONE' && !isset($config['system']['swap']['enable'])):
		return gettext('Swap is disabled.');
	else:
		$cmd = '/usr/sbin/swapinfo';
		unset($rawdata);
		exec($cmd,$rawdata);
		return implode("\n",$rawdata);
	endif;
}
if(is_ajax()):
	$status['area_refresh'] = diag_infos_swap_ajax();
	render_ajax($status);
endif;
$pgtitle = [gettext('Diagnostics'),gettext('Information'),gettext('Swap')];
$document = new_page($pgtitle);
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
diagInfosAddTabs($document,'diag_infos_swap.php');
$pagecontent->
	add_area_data()->
		add_table_data_settings()->
			push()->
			ins_colgroup_data_settings()->
			addTHEAD()->
				c2_titleline(gettext('Swap Information & Status'))->
			pop()->
			addTBODY()->
				addTR()->
					insTDwC('celltag',gettext('Information'))->
					addTDwC('celldata')->
						addElement('pre',['class' => 'cmdoutput'])->
							addElement('span',['id' => 'area_refresh'],diag_infos_swap_ajax());
//	add additional javascript code
$js_document_ready = <<<'EOJ'
	var gui = new GUI;
	gui.recall(5000,5000,'diag_infos_swap.php',null,function(data) {
		if($('#area_refresh').length > 0) {
			$('#area_refresh').text(data.area_refresh);
		}
	});
EOJ;
$body->add_js_document_ready($js_document_ready);
$document->render();
