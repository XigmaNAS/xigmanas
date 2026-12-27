<?php
/*
	grid_toolbox.php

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

namespace disks\zfs\scheduler\snapshot\replicate;

use common\arr;
use common\properties as myp;
use common\rmo as myr;
use common\sphere as mys;
use common\toolbox as myt;

use const UPDATENOTIFY_MODE_DIRTY;
use const UPDATENOTIFY_MODE_DIRTY_CONFIG;

use function config_lock;
use function config_unlock;
use function get_std_save_message;
use function new_page;
use function rc_update_service;
use function unicode_escape_javascript;
use function updatenotify_cbm_delete;
use function updatenotify_cbm_disable;
use function updatenotify_cbm_enable;
use function updatenotify_cbm_toggle;
use function updatenotify_exists;
use function updatenotify_get_mode;
use function updatenotify_process;
use function write_config;

/**
 *	Wrapper class for autoloading functions
 */
class grid_toolbox extends myt\grid_toolbox {
	const BUTTON_RUN = 'rows.run';
	const BUTTON_TEST = 'rows.test';

/**
 *	Create the sphere object
 *	@return mys\grid
 */
	public static function init_sphere() {
		$sphere = new mys\grid();
		shared_toolbox::init_sphere($sphere);
		$sphere->
			set_script('disks_zfs_scheduler_snapshot_replicate')->
			set_modify('disks_zfs_scheduler_snapshot_replicate_edit')->
			setmsg_sym_add(gettext('Add Schedule'))->
			setmsg_sym_mod(gettext('Edit Schedule'))->
			setmsg_sym_del(gettext('Schedule is marked for deletion'))->
			setmsg_sym_loc(gettext('Schedule is locked'))->
			setmsg_sym_unl(gettext('Schedule is unlocked'))->
			setmsg_cbm_delete(gettext('Delete Selected Schedules'))->
			setmsg_cbm_delete_confirm(gettext('Do you want to delete selected schedules?'))->
			setmsg_cbm_disable(gettext('Disable Selected Schedules'))->
			setmsg_cbm_disable_confirm(gettext('Do you want to disable selected schedules?'))->
			setmsg_cbm_enable(gettext('Enable Selected Schedules'))->
			setmsg_cbm_enable_confirm(gettext('Do you want to enable selected schedules?'))->
			setmsg_cbm_toggle(gettext('Toggle Selected Schedules'))->
			setmsg_cbm_toggle_confirm(gettext('Do you want to toggle selected schedules?'));
		return $sphere;
	}
/**
 *	Create the request method object
 *	@param grid_properties $cop
 *	@param mys\grid $sphere
 *	@return myr\rmo The request method object
 */
	public static function init_rmo(grid_properties $cop,mys\grid $sphere) {
		$rmo = myr\rmo_grid_templates::rmo_base($cop,$sphere);
		$rmo->add('POST',self::BUTTON_RUN,PAGE_MODE_POST);
		$rmo->add('POST',self::BUTTON_TEST,PAGE_MODE_POST);
		return $rmo;
	}
/**
 *	Create the properties object
 *	@return grid_properties The properties object
 */
	public static function init_properties() {
		return new grid_properties();
	}
/**
 *	Read a yes/no property of a row, a value that is not a boolean counts as yes
 *	@param array $row
 *	@param string $name
 *	@return bool
 */
	private static function row_flag(array $row,string $name): bool {
		$value = $row[$name] ?? false;
		return is_bool($value) ? $value : true;
	}
/**
 *	Add the column titles of the overview table
 *	@param mixed $tr The table row of the header
 *	@param grid_properties $cop
 *	@param mys\grid $sphere
 *	@param bool $sortable Use the sortable header, only useful with more than one record
 */
	private static function add_table_head($tr,grid_properties $cop,mys\grid $sphere,bool $sortable): void {
		if($sortable):
			$tr->
				push()->
				addTHwC('lhelc sorter-false parser-false')->
					ins_cbm_checkbox_toggle($sphere)->
				pop();
		else:
			$tr->insTHwC('lhelc');
		endif;
		$tr->
			insTHwC('lhell',$cop->get_path()->get_title())->
			insTHwC('lhell',$cop->get_target()->get_title())->
			insTHwC('lhell',$cop->get_preset()->get_title())->
			insTHwC('lhelc',$cop->get_recursive()->get_title())->
			insTHwC('lhell',$cop->get_description()->get_title())->
			insTHwC('lhell',gettext('Last run'))->
			insTHwC($sortable ? 'lhelc sorter-image' : 'lhelc',gettext('Status'))->
			insTHwC($sortable ? 'lhebl sorter-false parser-false' : 'lhebl',$cop->get_toolbox()->get_title());
	}
/**
 *	Add one table row for every schedule
 *	@param mixed $tbody
 *	@param grid_properties $cop
 *	@param mys\grid $sphere
 */
	private static function add_table_rows($tbody,grid_properties $cop,mys\grid $sphere): void {
		$preset_name = $cop->get_preset()->get_name();
		$preset_options = $cop->get_preset()->get_options();
		foreach($sphere->grid as $sphere->row_id => $sphere->row):
			$notificationmode = updatenotify_get_mode($sphere->get_notifier(),$sphere->get_row_identifier_value());
			$is_notdirty = (UPDATENOTIFY_MODE_DIRTY != $notificationmode) && (UPDATENOTIFY_MODE_DIRTY_CONFIG != $notificationmode);
			$is_enabled = !$sphere->is_enadis_enabled() || self::row_flag($sphere->row,$cop->get_enable()->get_name());
			$is_notprotected = !$sphere->is_lock_enabled() || !self::row_flag($sphere->row,$cop->get_protected()->get_name());
			$dc = $is_enabled ? '' : 'd';
			$preset_value = $preset_options[$sphere->row[$preset_name]] ?? gettext('Invalid');
			$tbody->
				addTR()->
					push()->
					addTDwC('lcelc' . $dc)->
						ins_cbm_checkbox($sphere,!($is_notdirty && $is_notprotected))->
					pop()->
					insTDwC('lcell' . $dc,$sphere->row[$cop->get_path()->get_name()] ?? '')->
					insTDwC('lcell' . $dc,shared_toolbox::get_destination_text($cop,$sphere->row))->
					insTDwC('lcell' . $dc,$preset_value)->
					ins_enadis_icon($sphere->row[$cop->get_recursive()->get_name()] ?? false)->
					insTDwC('lcell' . $dc,$sphere->row[$cop->get_description()->get_name()] ?? '')->
					insTDwC('lcell' . $dc,task_runner::get_last_run_text($sphere->get_row_identifier_value()))->
					ins_enadis_icon($is_enabled)->
					add_toolbox_area()->
						ins_toolbox($sphere,$is_notprotected,$is_notdirty)->
						ins_maintainbox($sphere,false)->
						ins_informbox($sphere,false);
		endforeach;
	}
/**
 *	Render the page
 *	@global array $input_errors
 *	@global string $errormsg
 *	@global string $savemsg
 *	@param grid_properties $cop
 *	@param mys\grid $sphere
 */
	public static function render(grid_properties $cop,mys\grid $sphere) {
		global $input_errors;
		global $errormsg;
		global $savemsg;

		$record_exists = count($sphere->grid) > 0;
		$morethanonerecord = count($sphere->grid) > 1;
		$a_col_width = ['5%','15%','15%','9%','7%','15%','19%','7%','8%'];
		$n_col_width = count($a_col_width);
		if($morethanonerecord):
			$document = new_page($sphere->get_page_title(),$sphere->get_script()->get_scriptname(),'tablesort');
		else:
			$document = new_page($sphere->get_page_title(),$sphere->get_script()->get_scriptname());
		endif;
//		get areas
		$body = $document->getElementById('main');
		$pagecontent = $document->getElementById('pagecontent');
//		add tab navigation
		shared_toolbox::add_tabnav($document);
//		create data area
		$content = $pagecontent->add_area_data();
//		display information, warnings and errors
		$content->
			ins_input_errors($input_errors)->
			ins_info_box($savemsg)->
			ins_error_box($errormsg);
		if(updatenotify_exists($sphere->get_notifier())):
			$content->ins_config_has_changed_box();
		endif;
//		add content
		$table = $content->add_table_data_selection();
		$table->ins_colgroup_with_styles('width',$a_col_width);
		$thead = $table->addTHEAD();
		$tbody = $table->addTBODY();
		$tfoot = $table->addTFOOT();
		$thead->ins_titleline(gettext('Overview'),$n_col_width);
		self::add_table_head($thead->addTR(),$cop,$sphere,$morethanonerecord);
		if($record_exists):
			self::add_table_rows($tbody,$cop,$sphere);
		else:
			$tfoot->ins_no_records_found($n_col_width);
		endif;
		$tfoot->ins_record_add($sphere,$n_col_width);
		$document->
			add_area_buttons()->
				ins_button_submit(id: 'run_selected_rows',value: self::BUTTON_RUN,content: gettext('Run now'))->
				ins_button_submit(id: 'test_selected_rows',value: self::BUTTON_TEST,content: gettext('Test connection'))->
				ins_cbm_button_enadis($sphere)->
				ins_cbm_button_delete($sphere);
//		additional javascript code
		$body->ins_javascript($sphere->get_js());
//		the run and test buttons are enabled together with the others
		$body->ins_javascript(implode("\n",[
			'var ab_disable_base = ab_disable' . $sphere->get_cbm_suffix() . ';',
			'ab_disable' . $sphere->get_cbm_suffix() . ' = function (flag) {',
			"\t" . 'ab_disable_base(flag);',
			"\t" . '$("#run_selected_rows,#test_selected_rows").prop("disabled",flag);',
			'};'
		]));
		$body->add_js_on_load($sphere->get_js_on_load());
		$body->add_js_on_load('$("#run_selected_rows").click(function () { return confirm(' . unicode_escape_javascript(gettext('Do you want to run the selected tasks now?')) . '); });');
		$body->add_js_document_ready($sphere->get_js_document_ready());
		$document->render();
	}
/**
 *	The selected tasks which exist and are not marked for deletion
 *	@param mys\root $sphere
 *	@return array The rows
 */
	private static function selected_rows(mys\root $sphere): array {
		$rows = [];
		$selected = filter_input(INPUT_POST,$sphere->get_cbm_name(),FILTER_DEFAULT,['flags' => FILTER_REQUIRE_ARRAY,'options' => ['default' => []]]);
		foreach($selected ?? [] as $uuid):
			$row_id = arr::search_ex($uuid,$sphere->grid,$sphere->get_row_identifier());
			if($row_id !== false):
				$mode = updatenotify_get_mode($sphere->get_notifier(),$uuid);
				if($mode != UPDATENOTIFY_MODE_DIRTY && $mode != UPDATENOTIFY_MODE_DIRTY_CONFIG):
					$rows[] = $sphere->grid[$row_id];
				endif;
			endif;
		endforeach;
		return $rows;
	}
/**
 *	Start the selected tasks in the background
 *	@global string|array $savemsg
 *	@param mys\root $sphere
 */
	private static function run_selected(mys\root $sphere): void {
		global $savemsg;

		$messages = [];
		foreach(self::selected_rows($sphere) as $row):
			$source = task_runner::clean($row['path'] ?? '');
			if(task_runner::start($row[$sphere->get_row_identifier()])):
				$messages[] = sprintf(gettext('The replication of %s has been started, reload the page to see how it ends.'),$source);
			else:
				$messages[] = sprintf(gettext('The replication of %s is already running.'),$source);
			endif;
		endforeach;
		$savemsg = $messages;
	}
/**
 *	Test the selected tasks and show what was found
 *	@global array $input_errors
 *	@global string|array $savemsg
 *	@param myp\container $cop
 *	@param mys\root $sphere
 */
	private static function test_selected(myp\container $cop,mys\root $sphere): void {
		global $input_errors;
		global $savemsg;

		$messages = [];
		foreach(self::selected_rows($sphere) as $row):
			$source = task_runner::clean($row[$cop->get_path()->get_name()] ?? '');
			[$success,$lines] = task_runner::test($row[$sphere->get_row_identifier()]);
			foreach($lines as $line):
				if($success):
					$messages[] = sprintf('%s: %s',$source,$line);
				else:
					$input_errors[] = sprintf('%s: %s',$source,$line);
				endif;
			endforeach;
		endforeach;
		$savemsg = $messages;
	}
/**
 *	process request method
 *	@global string $d_sysrebootreqd_path
 *	@global array $input_errors
 *	@global string $errormsg
 *	@global string $savemsg
 *	@param myp\container $cop
 *	@param mys\root $sphere
 *	@param myr\rmo $rmo
 */
	public static function looper(myp\container $cop,mys\root $sphere,myr\rmo $rmo) {
		global $d_sysrebootreqd_path;
		global $input_errors;
		global $errormsg;
		global $savemsg;

//		preset $savemsg in case a reboot is pending
		if(file_exists($d_sysrebootreqd_path)):
			$savemsg = get_std_save_message(0);
		endif;
		[$page_method,$page_action] = $rmo->validate();
		if($page_method === 'SESSION' && $page_action === $sphere->get_script()->get_basename()):
//			catch error code
			$retval = filter_var($_SESSION[$sphere->get_script()->get_basename()],FILTER_VALIDATE_INT,['options' => ['default' => 0]]);
			unset($_SESSION['submit'],$_SESSION[$sphere->get_script()->get_basename()]);
			$savemsg = get_std_save_message($retval);
		elseif($page_method === 'POST'):
			switch($page_action):
				case 'apply':
					$retval = 0;
					$retval |= updatenotify_process($sphere->get_notifier(),$sphere->get_notifier_processor());
					config_lock();
					$retval |= rc_update_service('cron');
					config_unlock();
					$_SESSION['submit'] = $sphere->get_script()->get_basename();
					$_SESSION[$sphere->get_script()->get_basename()] = $retval;
					header($sphere->get_script()->get_location());
					exit;
				case $sphere->get_cbm_button_val_delete():
					updatenotify_cbm_delete($sphere,$cop);
					header($sphere->get_script()->get_location());
					exit;
				case $sphere->get_cbm_button_val_toggle():
					if(updatenotify_cbm_toggle($sphere,$cop)):
						write_config();
					endif;
					header($sphere->get_script()->get_location());
					exit;
				case $sphere->get_cbm_button_val_enable():
					if(updatenotify_cbm_enable($sphere,$cop)):
						write_config();
					endif;
					header($sphere->get_script()->get_location());
					exit;
				case $sphere->get_cbm_button_val_disable():
					if(updatenotify_cbm_disable($sphere,$cop)):
						write_config();
					endif;
					header($sphere->get_script()->get_location());
					exit;
				case self::BUTTON_RUN:
					self::run_selected($sphere);
					break;
				case self::BUTTON_TEST:
					self::test_selected($cop,$sphere);
					break;
				default:
					break;
			endswitch;
		endif;
	}
}
