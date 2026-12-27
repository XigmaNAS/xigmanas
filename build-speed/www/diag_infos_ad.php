<?php
/*
	diag_infos_ad.php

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

arr::make_branch($config,'ad');
$pgtitle = [gettext('Diagnostics'),gettext('Information'),gettext('MS Active Directory')];
$document = new_page($pgtitle);
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
diagInfosAddTabs($document,'diag_infos_ad.php');
$area_data = $pagecontent->add_area_data();
$table = $area_data->add_table_data_settings();
$table->ins_colgroup_data_settings();
$thead = $table->addTHEAD();
$tbody = $table->addTBODY();
$thead->c2_titleline(gettext('MS Active Directory Information & Status'));
if(is_bool($test = $config['ad']['enable'] ?? false) ? $test : true):
	unset($rawdata);
	$cmd = sprintf('/usr/local/bin/net rpc testjoin -S %s 2>&1',escapeshellarg($config['ad']['domaincontrollername']));
	exec($cmd,$rawdata);
	$tbody->addTR()->
		insTDwC('celltag',gettext('Result of testjoin'))->
		addTDwC('celldata')->
			addElement('pre',['class' => 'cmdoutput'])->
				addElement('span',[],implode("\n",$rawdata));
	unset($rawdata);
	$cmd = '/usr/local/bin/wbinfo -p 2>&1';
	exec($cmd,$rawdata);
	$tbody->addTR()->
		insTDwC('celltag',gettext('Winbindd Availability'))->
		addTDwC('celldata')->
			addElement('pre',['class' => 'cmdoutput'])->
				addElement('span',[],implode("\n",$rawdata));
	unset($rawdata);
	$cmd = '/usr/local/bin/wbinfo -t 2>&1';
	exec($cmd,$rawdata);
	$tbody->addTR()->
		insTDwC('celltag',gettext('Trust Account Status'))->
		addTDwC('celldata')->
			addElement('pre',['class' => 'cmdoutput'])->
				addElement('span',[],implode("\n",$rawdata));
	$table = $area_data->add_table_data_settings();
	$table->ins_colgroup_data_settings();
	$thead = $table->addTHEAD();
	$tbody = $table->addTBODY();
	$thead->c2_titleline(gettext('Imported Users'));
	unset($rawdata);
	$cmd = sprintf('/usr/local/bin/net rpc user -S %s -U %s -v 2>&1',
		escapeshellarg($config['ad']['domaincontrollername']),
		escapeshellarg(sprintf('%s%%%s',$config['ad']['username'],$config['ad']['password']))
	);
	exec($cmd,$rawdata);
	$tbody->addTR()->
		insTDwC('celltag',gettext('Information'))->
		addTDwC('celldata')->
			addElement('pre',['class' => 'cmdoutput'])->
				addElement('span',[],implode("\n",$rawdata));
else:
	$tbody->addTR()->
		insTDwC('celltag',gettext('Information'))->
		addTDwC('celldata')->
			addElement('pre',['class' => 'cmdoutput'])->
				addElement('span',[],gettext('AD authentication is disabled.'));
endif;
$document->render();
