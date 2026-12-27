<?php
/*
	disks_zfs_scheduler_snapshot_replicate_edit.php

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

use common\arr;
use disks\zfs\scheduler\snapshot\replicate\row_toolbox as toolbox;
use disks\zfs\scheduler\snapshot\replicate\shared_toolbox;

const REPLICATE_ERROR_FORMAT = '%s: %s';

//	init indicators
$input_errors = [];
$prerequisites_ok = true;
//	preset $savemsg when a reboot is pending
if(file_exists($d_sysrebootreqd_path)):
	$savemsg = get_std_save_message(0);
endif;
//	init properties and sphere
$cop = toolbox::init_properties();
$sphere = toolbox::init_sphere();
$rmo = toolbox::init_rmo();
[$page_method,$page_action,$page_mode] = $rmo->validate();
//	determine page mode and validate resource id
if($page_method === 'GET'):
	if($page_action === 'add'): // bring up a form with default values and let the user modify it
		$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->get_defaultvalue();
	elseif($page_action === 'edit'): // modify the data of the provided resource id and let the user modify it
		$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->validate_input(INPUT_GET);
	endif;
elseif($page_method === 'POST'):
	switch($page_action):
		case 'add': // bring up a form with default values and let the user modify it
			$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->get_defaultvalue();
			break;
		case 'cancel': // cancel - nothing to do
			$sphere->row[$sphere->get_row_identifier()] = null;
			break;
		case 'clone':
			$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->get_defaultvalue();
			break;
		case 'edit': // edit requires a resource id, get it from input and validate
			$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->validate_input();
			break;
		case 'save': // modify requires a resource id, get it from input and validate
			$sphere->row[$sphere->get_row_identifier()] = $cop->get_row_identifier()->validate_input();
			break;
		default:
			break;
	endswitch;
endif;
/*
 *	exit if $sphere->row[$sphere->row_identifier()] is null
 */
if(is_null($sphere->get_row_identifier_value())):
	header($sphere->get_parent()->get_location());
	exit;
endif;
/*
 *	search resource id in sphere
 */
$sphere->row_id = arr::search_ex($sphere->get_row_identifier_value(),$sphere->grid,$sphere->get_row_identifier());
/*
 *	start determine record update mode
 */
$updatenotify_mode = updatenotify_get_mode($sphere->get_notifier(),$sphere->get_row_identifier_value()); // get updatenotify mode
$record_mode = RECORD_ERROR;
if($sphere->row_id === false): // record does not exist in config
	if(in_array($page_mode,[PAGE_MODE_ADD,PAGE_MODE_CLONE,PAGE_MODE_POST],true) && $updatenotify_mode == UPDATENOTIFY_MODE_UNKNOWN): // ADD or CLONE or POST
		$record_mode = RECORD_NEW;
	endif;
else: // record found in configuration
	if(in_array($page_mode,[PAGE_MODE_EDIT,PAGE_MODE_POST,PAGE_MODE_VIEW],true)): // EDIT or POST or VIEW
		switch($updatenotify_mode):
			case UPDATENOTIFY_MODE_NEW:
				$record_mode = RECORD_NEW_MODIFY;
				break;
			case UPDATENOTIFY_MODE_MODIFIED:
				$record_mode = RECORD_MODIFY;
				break;
			case UPDATENOTIFY_MODE_UNKNOWN:
				$record_mode = RECORD_MODIFY;
				break;
			default:
				break;
		endswitch;
	endif;
endif;
if($record_mode === RECORD_ERROR): // oops, something went wrong
	header($sphere->get_parent()->get_location());
	exit;
endif;
$isrecordnew = $record_mode === RECORD_NEW;
$isrecordnewmodify = $record_mode === RECORD_NEW_MODIFY;
$isrecordmodify = $record_mode === RECORD_MODIFY;
$isrecordnewornewmodify = $isrecordnew || $isrecordnewmodify;
/*
 *	end determine record update mode
 */
$cops = [
	'enable' => $cop->get_enable(),
	'path' => $cop->get_path(),
	'target' => $cop->get_target(),
	'remote_host' => $cop->get_remote_host(),
	'remote_user' => $cop->get_remote_user(),
	'remote_port' => $cop->get_remote_port(),
	'remote_dataset' => $cop->get_remote_dataset(),
	'host_key' => $cop->get_host_key(),
	'recursive' => $cop->get_recursive(),
	'keep_destination' => $cop->get_keep_destination(),
	'keep_daily' => $cop->get_keep_daily(),
	'keep_weekly' => $cop->get_keep_weekly(),
	'keep_monthly' => $cop->get_keep_monthly(),
	'bandwidth_limit' => $cop->get_bandwidth_limit(),
	'exclude' => $cop->get_exclude(),
	'description' => $cop->get_description(),
	'scheduler' => $cop->get_scheduler(),
	'preset' => $cop->get_preset(),
	'minutes' => $cop->get_minutes(),
	'hours' => $cop->get_hours(),
	'days' => $cop->get_days(),
	'weekdays' => $cop->get_weekdays(),
	'months' => $cop->get_months(),
	'all_minutes' => $cop->get_all_minutes(),
	'all_hours' => $cop->get_all_hours(),
	'all_days' => $cop->get_all_days(),
	'all_weekdays' => $cop->get_all_weekdays(),
	'all_months' => $cop->get_all_months()
];
$a_path = [];
$exit_status = 0;
mwexec2('zfs list -H -o name -t filesystem,volume 2>&1',$rawdata,$exit_status);
if($exit_status == 0):
	foreach($rawdata as $line):
		$a_path[$line] = $line;
	endforeach;
endif;
$cop->get_path()->set_options($a_path);
$a_target = ['' => gettext('None')];
mwexec2('zfs list -H -o name -t filesystem 2>&1',$rawtarget,$exit_status);
if($exit_status == 0):
	foreach($rawtarget as $line):
		$a_target[$line] = $line;
	endforeach;
endif;
$cop->get_target()->set_options($a_target);
switch($page_mode):
	case PAGE_MODE_ADD:
		foreach($cops as $cops_element):
			$sphere->row[$cops_element->get_name()] = $cops_element->get_defaultvalue();
		endforeach;
		break;
	case PAGE_MODE_CLONE:
		foreach($cops as $cops_element):
			$name = $cops_element->get_name();
			$sphere->row[$name] = $cops_element->validate_input() ?? $cops_element->get_defaultvalue();
		endforeach;
//		adjust page mode
		$page_mode = PAGE_MODE_ADD;
		break;
	case PAGE_MODE_EDIT:
		$source = $sphere->grid[$sphere->row_id];
		foreach($cops as $cops_element):
			$name = $cops_element->get_name();
			$sphere->row[$name] = $cops_element->validate_config($source);
		endforeach;
		break;
	case PAGE_MODE_POST:
		if($isrecordmodify):
			$source = $sphere->grid[$sphere->row_id];
		endif;
		foreach($cops as $cops_element):
			$name = $cops_element->get_name();
			if($isrecordmodify && !$cops_element->get_editableonmodify()):
//				validate protected items from config
				$sphere->row[$name] = $cops_element->validate_config($source);
				if(is_null($sphere->row[$name])):
					$sphere->row[$name] = $source[$name] ?? '';
					$input_errors[] = $cops_element->get_message_error();
				endif;
			else:
				$sphere->row[$name] = $cops_element->validate_input();
				if(is_null($sphere->row[$name])):
					$sphere->row[$name] = filter_input(INPUT_POST,$name,FILTER_DEFAULT) ?? '';
					$input_errors[] = $cops_element->get_message_error();
				endif;
			endif;
		endforeach;
		if((int)$sphere->row[$cop->get_bandwidth_limit()->get_name()] > 0 && !is_executable('/usr/local/bin/mbuffer')):
			$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$cop->get_bandwidth_limit()->get_title(),gettext('mbuffer is not installed on this system.'));
		endif;
//		local and remote replication need different settings
		$destination_type = $cop->get_destination_type()->validate_input() ?? 'local';
		$sphere->row[$cop->get_destination_type()->get_name()] = $destination_type;
		$remote_host = $sphere->row[$cop->get_remote_host()->get_name()];
		if($destination_type === 'local'):
			$source_path = $sphere->row[$cop->get_path()->get_name()];
			$target_path = $sphere->row[$cop->get_target()->get_name()];
			if($target_path === ''):
				$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$cop->get_target()->get_title(),gettext('Select a destination.'));
			elseif($source_path !== '' && str_starts_with($target_path . '/',$source_path . '/')):
//				the copy must not be created inside its own source
				$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$cop->get_target()->get_title(),gettext('The destination cannot be the source dataset or one of its descendants.'));
			elseif($source_path !== '' && $target_path . '/' . basename($source_path) === $source_path):
//				the copy gets the name of the source, below the parent of the source it is the source
				$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$cop->get_target()->get_title(),gettext('The copy would be the source dataset itself, select another destination.'));
			endif;
		else:
			foreach([$cop->get_remote_host(),$cop->get_remote_user(),$cop->get_remote_dataset()] as $required):
				if($sphere->row[$required->get_name()] === ''):
					$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$required->get_title(),gettext('A value is required for a remote destination.'));
				endif;
			endforeach;
			$host_key_name = $cop->get_host_key()->get_name();
			if(empty($input_errors) && $sphere->row[$host_key_name] === ''):
				$sphere->row[$host_key_name] = shared_toolbox::fetch_host_key($remote_host,(int)$sphere->row[$cop->get_remote_port()->get_name()]);
				if($sphere->row[$host_key_name] === ''):
					$input_errors[] = sprintf(REPLICATE_ERROR_FORMAT,$cop->get_host_key()->get_title(),gettext('The destination NAS did not answer.'));
				endif;
			endif;
		endif;
		if($prerequisites_ok && empty($input_errors)):
//			an empty remote host makes a task local, drop the settings of the other destination
			if($destination_type === 'local'):
				foreach([$cop->get_remote_host(),$cop->get_remote_dataset(),$cop->get_host_key()] as $unused):
					$sphere->row[$unused->get_name()] = '';
				endforeach;
			else:
				$sphere->row[$cop->get_target()->get_name()] = '';
			endif;
			unset($sphere->row[$cop->get_destination_type()->get_name()]);
			$sphere->upsert();
			if($isrecordnew):
				updatenotify_set($sphere->get_notifier(),UPDATENOTIFY_MODE_NEW,$sphere->get_row_identifier_value(),$sphere->get_notifier_processor());
			elseif($updatenotify_mode === UPDATENOTIFY_MODE_UNKNOWN):
				updatenotify_set($sphere->get_notifier(),UPDATENOTIFY_MODE_MODIFIED,$sphere->get_row_identifier_value(),$sphere->get_notifier_processor());
			endif;
			write_config();
			header($sphere->get_parent()->get_location()); // cleanup
			exit;
		endif;
		break;
	default:
		break;
endswitch;
//	a saved task is remote when it has a remote host
$sphere->row[$cop->get_destination_type()->get_name()] ??= ($sphere->row[$cop->get_remote_host()->get_name()] ?? '') === '' ? 'local' : 'remote';
$sphere->add_page_title($isrecordnew ? gettext('Add') : gettext('Edit'));
$public_key = shared_toolbox::get_public_key();
$fingerprint = shared_toolbox::get_fingerprint((string)($sphere->row[$cop->get_host_key()->get_name()] ?? ''));
$document = new_page($sphere->get_page_title(),$sphere->get_script()->get_scriptname());
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
shared_toolbox::add_tabnav($document);
//	create data area
$content = $pagecontent->add_area_data();
//	display information, warnings and errors
$content->
	ins_input_errors($input_errors)->
	ins_info_box($savemsg)->
	ins_error_box($errormsg);
$content->
	add_table_data_settings()->
		ins_colgroup_data_settings()->
		push()->
		addTHEAD()->
			c2($cops['enable'],$sphere,false,false,gettext('Scheduler'))->
		pop()->
		push()->
		addTBODY()->
			c2_titleline(gettext('Source'))->
			c2($cops['path'],$sphere,true,$cops['path']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['recursive'],$sphere,false,$cops['recursive']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['exclude'],$sphere,false,$cops['exclude']->is_readonly_rowmode($isrecordnewornewmodify))->
		pop()->
		push()->
		addTBODY()->
			c2_separator()->
			c2_titleline(gettext('Destination'))->
			c2($cop->get_destination_type(),$sphere,true,false)->
			c2($cops['target'],$sphere,true,$cops['target']->is_readonly_rowmode($isrecordnewornewmodify))->
		pop()->
		push()->
		addTBODY(['id' => 'remote_destination'])->
			c2_titleline(gettext('Remote NAS (SSH)'))->
			c2_textinfo('remotesetup',gettext('Before Saving'),gettext('On the destination NAS: enable SSH, create the destination dataset and add the public key shown below to the user root in Access > Public Keys.'))->
			c2_textinfo('publickey',gettext('Public Key of this NAS'),$public_key)->
			c2($cops['remote_host'],$sphere,true,$cops['remote_host']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['remote_user'],$sphere,false,$cops['remote_user']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['remote_port'],$sphere,false,$cops['remote_port']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['remote_dataset'],$sphere,true,$cops['remote_dataset']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['host_key'],$sphere,false,$cops['host_key']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2_textinfo('fingerprint',gettext('Host Key Fingerprint'),$fingerprint)->
		pop()->
		push()->
		addTBODY()->
			c2_textinfo('copypath',gettext('Copy Location'),'')->
			c2_separator()->
			c2_titleline(gettext('Retention on the Destination'))->
			c2($cops['keep_destination'],$sphere,false,$cops['keep_destination']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['keep_daily'],$sphere,false,$cops['keep_daily']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['keep_weekly'],$sphere,false,$cops['keep_weekly']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['keep_monthly'],$sphere,false,$cops['keep_monthly']->is_readonly_rowmode($isrecordnewornewmodify))->
		pop()->
		push()->
		addTBODY()->
			c2_separator()->
			c2_titleline(gettext('Options'))->
			c2($cops['bandwidth_limit'],$sphere,false,$cops['bandwidth_limit']->is_readonly_rowmode($isrecordnewornewmodify))->
			c2($cops['description'],$sphere,false,$cops['description']->is_readonly_rowmode($isrecordnewornewmodify))->
		pop()->
		addTBODY()->
			c2_separator()->
			c2_titleline(gettext('Schedule'))->
			c2_scheduler($cops,$sphere,false,$cops['scheduler']->is_readonly_rowmode($isrecordnewornewmodify));
$buttons = $document->add_area_buttons();
if($isrecordnew):
	$buttons->ins_button_add();
else:
	$buttons->ins_button_save();
	if($prerequisites_ok && empty($input_errors)):
		$buttons->ins_button_clone();
	endif;
endif;
$buttons->ins_button_cancel();
$buttons->ins_input_hidden($sphere->get_row_identifier(),$sphere->get_row_identifier_value());
//	additional javascript code
$body->ins_javascript($sphere->get_js());
$body->add_js_on_load($sphere->get_js_on_load());
$body->add_js_document_ready($sphere->get_js_document_ready());
//	show the settings of the selected destination only, hidden fields must not be required
$body->add_js_document_ready(<<<'EOJ'
$('#destinationtype').on('change',function() {
	var remote = this.value === 'remote';
	$('#destination_tr').toggle(!remote);
	$('#remote_destination').toggle(remote);
	$('#destination').prop('required',!remote);
	$('#remotehost,#remotedataset').prop('required',remote);
}).trigger('change');
//	excluded datasets only make sense for a recursive task
$('#recursive').on('change',function() {
	$('#exclude_tr').toggle(this.checked);
}).trigger('change');
//	show where the copy is going to be: <destination>/<last name of the source>
function copy_location() {
	var name = String($('#path').val() || '').split('/').pop();
	var remote = $('#destinationtype').val() === 'remote';
	var parent = String((remote ? $('#remotedataset').val() : $('#destination').val()) || '').replace(/\/+$/,'');
	var host = String($('#remotehost').val() || '').trim();
	var text = '-';
	if(name !== '' && parent !== '' && (!remote || host !== '')) {
		text = (remote ? host + ':' : '') + parent + '/' + name;
	}
	$('#copypath').text(text);
}
$('#path,#destinationtype,#destination,#remotehost,#remotedataset').on('change input',copy_location);
copy_location();
EOJ);
$document->render();
