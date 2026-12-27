<?php
/*
	row_properties.php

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

declare(strict_types = 1);

namespace disks\zfs\scheduler\snapshot\replicate;

use common\properties as myp;

class row_properties extends grid_properties {
	public function init_path(): myp\property_list {
		$description = gettext('Select Pool, Filesystem or Volume');
		$property = parent::init_path();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('path')->
			set_input_type($property::INPUT_TYPE_SELECT)->
			filter_use_default();
		return $property;
	}
	protected $x_destination_type;
/**
 *	Selector of the destination, part of the form only, it is not saved
 */
	public function init_destination_type(): myp\property_list {
		$property = $this->x_destination_type = new myp\property_list($this);
		$property->
			set_name('destinationtype')->
			set_title(gettext('Copy To'))->
			set_options(['local' => gettext('This NAS'),'remote' => gettext('Another NAS (SSH)')])->
			set_description(gettext('Where the copy is kept. The form only shows the settings of the selected destination.'))->
			set_defaultvalue('local')->
			set_id('destinationtype')->
			set_input_type($property::INPUT_TYPE_SELECT)->
			filter_use_default();
		return $property;
	}
	final public function get_destination_type(): myp\property_list {
		return $this->x_destination_type ?? $this->init_destination_type();
	}
	public function init_target(): myp\property_list {
		$description = gettext('Dataset of this NAS that receives the copy. The copy is created below it with the name of the source and is kept read-only.');
		$property = parent::init_target();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('destination')->
			set_input_type($property::INPUT_TYPE_SELECT)->
			filter_use_default();
		return $property;
	}
	public function init_remote_host(): myp\property_text {
		$description = gettext('Name or IP address of the destination NAS.');
		$property = parent::init_remote_host();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('remotehost')->
			set_size(60)->
			set_maxlength(253)->
			set_placeholder('nas2.local')->
			filter_use_default_set_regexp('/^([A-Za-z0-9][A-Za-z0-9._:-]*)?$/')->
			filter_use_default();
		return $property;
	}
	public function init_remote_user(): myp\property_text {
		$description = gettext('SSH user on the destination NAS. It needs permission to receive ZFS datasets.');
		$property = parent::init_remote_user();
		$property->
			set_description($description)->
			set_defaultvalue('root')->
			set_id('remoteuser')->
			set_size(40)->
			set_maxlength(32)->
			set_placeholder('root')->
			filter_use_default_set_regexp('/^([a-z_][a-z0-9_.-]*)?$/')->
			filter_use_default();
		return $property;
	}
	public function init_remote_port(): myp\property_int {
		$description = gettext('SSH port of the destination NAS.');
		$property = parent::init_remote_port();
		$property->
			set_description($description)->
			set_defaultvalue(22)->
			set_id('remoteport')->
			set_min(1)->
			set_max(65535)->
			filter_use_default();
		return $property;
	}
	public function init_keep_destination(): myp\property_int {
		$description = gettext('Number of the newest snapshots of this task to keep on the destination. Older ones are deleted after each successful replication, unless the daily, weekly or monthly rule keeps them. The newest one is always kept. With all four numbers at 0 nothing is deleted.');
		$property = parent::init_keep_destination();
		$property->
			set_description($description)->
			set_defaultvalue(0)->
			set_id('keepdestination')->
			set_min(0)->
			set_max(9999)->
			filter_use_default();
		return $property;
	}
	public function init_keep_daily(): myp\property_int {
		$description = gettext('Keep the last snapshot of each of this many days (UTC) on the destination.');
		$property = parent::init_keep_daily();
		$property->
			set_description($description)->
			set_defaultvalue(0)->
			set_id('keepdaily')->
			set_min(0)->
			set_max(9999)->
			filter_use_default();
		return $property;
	}
	public function init_keep_weekly(): myp\property_int {
		$description = gettext('Keep the last snapshot of each of this many weeks on the destination. A week starts on Monday.');
		$property = parent::init_keep_weekly();
		$property->
			set_description($description)->
			set_defaultvalue(0)->
			set_id('keepweekly')->
			set_min(0)->
			set_max(9999)->
			filter_use_default();
		return $property;
	}
	public function init_keep_monthly(): myp\property_int {
		$description = gettext('Keep the last snapshot of each of this many months on the destination.');
		$property = parent::init_keep_monthly();
		$property->
			set_description($description)->
			set_defaultvalue(0)->
			set_id('keepmonthly')->
			set_min(0)->
			set_max(9999)->
			filter_use_default();
		return $property;
	}
	public function init_exclude(): myp\property_text {
		$description = gettext('Descendent datasets which are not replicated, relative to the source and separated by commas. Only used when Recursive is enabled.');
		$property = parent::init_exclude();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('exclude')->
			set_size(60)->
			set_maxlength(1024)->
			set_placeholder('tmp, jails/cache')->
			filter_use_default_set_regexp('/^([A-Za-z0-9_.:\/, -]*)$/')->
			filter_use_default();
		return $property;
	}
	public function init_bandwidth_limit(): myp\property_int {
		$description = gettext('Maximum transfer rate in KiB per second, 0 for no limit. It requires mbuffer.');
		$property = parent::init_bandwidth_limit();
		$property->
			set_description($description)->
			set_defaultvalue(0)->
			set_id('bandwidthlimit')->
			set_min(0)->
			set_max(10000000)->
			filter_use_default();
		return $property;
	}
	public function init_remote_dataset(): myp\property_text {
		$description = gettext('Existing dataset on the destination NAS. The copy is created below it with the name of the source.');
		$property = parent::init_remote_dataset();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('remotedataset')->
			set_size(60)->
			set_maxlength(255)->
			set_placeholder('pool/backup')->
			filter_use_default_set_regexp('/^([A-Za-z0-9][A-Za-z0-9_.:\/-]*)?$/')->
			filter_use_default();
		return $property;
	}
	public function init_host_key(): myp\property_text {
		$description = gettext('Public host key of the destination NAS. Leave empty to fetch it when saving, then compare the fingerprint. Clear it if the destination gets a new key.');
		$property = parent::init_host_key();
		$property->
			set_description($description)->
			set_defaultvalue('')->
			set_id('hostkey')->
			set_size(60)->
			set_maxlength(1000)->
			set_placeholder('')->
			filter_use_default_set_regexp('/^((ssh-ed25519|ssh-rsa|ecdsa-sha2-nistp(256|384|521)) [A-Za-z0-9+\/=]+)?$/')->
			filter_use_default();
		return $property;
	}
	public function init_recursive(): myp\property_bool {
		$caption = gettext('Replicate all descendent datasets.');
		$property = parent::init_recursive();
		$property->
			set_caption($caption)->
			set_id('recursive')->
			filter_use_default();
		return $property;
	}
	public function init_scheduler(): myp\property_bool {
		$description = gettext('Commands are executed by the scheduler when the minute, hour, and month of year fields match the current time, and when at least one of the two day fields (day of month, or day of week) matches the current time.');
		$property = parent::init_scheduler();
		$property->
			set_defaultvalue(true)->
			set_description($description)->
			set_id('scheduler')->
			filter_use_default();
		return $property;
	}
	public function init_preset(): myp\property_list {
		$title = gettext('Presets');
		$property = parent::init_preset();
		$property->
			set_defaultvalue('@daily')->
			set_id('preset')->
			set_title($title)->
			filter_use_default();
		return $property;
	}
	public function init_minutes(): myp\property_list_multi {
		$options = [];
		for($i = 0;$i <= 59;$i++):
			$options[$i] = $i;
		endfor;
		$property = parent::init_minutes();
		$property->
			set_defaultvalue('')->
			set_id('minute')->
			set_options($options)->
			filter_use_default();
		return $property;
	}
	public function init_hours(): myp\property_list_multi {
		$options = [];
		for($i = 0;$i <= 23;$i++):
			$options[$i] = $i;
		endfor;
		$property = parent::init_hours();
		$property->
			set_defaultvalue('')->
			set_id('hour')->
			set_options($options)->
			filter_use_default();
		return $property;
	}
	public function init_days(): myp\property_list_multi {
		$options = [];
		for($i = 1;$i <= 31;$i++):
			$options[$i] = $i;
		endfor;
		$property = parent::init_days();
		$property->
			set_defaultvalue('')->
			set_id('day')->
			set_options($options)->
			filter_use_default();
		return $property;
	}
	public function init_months(): myp\property_list_multi {
		global $g_months;

		$options = $g_months;
		$property = parent::init_months();
		$property->
			set_defaultvalue('')->
			set_id('month')->
			set_options($options)->
			filter_use_default();
		return $property;
	}
	public function init_weekdays(): myp\property_list_multi {
		global $g_weekdays;

		$options = $g_weekdays;
		$property = parent::init_weekdays();
		$property->
			set_defaultvalue('')->
			set_id('weekday')->
			set_options($options)->
			filter_use_default();
		return $property;
	}
	public function init_all_minutes(): myp\property_int {
		$property = parent::init_all_minutes();
		$property->
			set_defaultvalue(1)->
			set_id('all_mins')->
			set_min(0)->
			set_max(1)->
			filter_use_default();
		return $property;
	}
	public function init_all_hours(): myp\property_int {
		$property = parent::init_all_hours();
		$property->
			set_defaultvalue(1)->
			set_id('all_hours')->
			set_min(0)->
			set_max(1)->
			filter_use_default();
		return $property;
	}
	public function init_all_days(): myp\property_int {
		$property = parent::init_all_days();
		$property->
			set_defaultvalue(1)->
			set_id('all_days')->
			set_min(0)->
			set_max(1)->
			filter_use_default();
		return $property;
	}
	public function init_all_months(): myp\property_int {
		$property = parent::init_all_months();
		$property->
			set_defaultvalue(1)->
			set_id('all_months')->
			set_min(0)->
			set_max(1)->
			filter_use_default();
		return $property;
	}
	public function init_all_weekdays(): myp\property_int {
		$property = parent::init_all_weekdays();
		$property->
			set_defaultvalue(1)->
			set_id('all_weekdays')->
			set_min(0)->
			set_max(1)->
			filter_use_default();
		return $property;
	}
}
