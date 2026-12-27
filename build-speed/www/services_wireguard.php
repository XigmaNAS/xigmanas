<?php
/*
	services_wireguard.php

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
require_once 'co_sphere.php';
require_once 'wireguard.inc';

use common\arr;

function services_wireguard_get_sphere() {
	global $config;
	$sphere = new co_sphere_settings('services_wireguard','php');
	$sphere->row_default = [
		'enable' => false,
		'address' => '10.99.0.1/24',
		'port' => 51820
	];
	$sphere->grid = &arr::make_branch($config,'wireguard');
	return $sphere;
}
$sphere = services_wireguard_get_sphere();
$gt_button_apply_confirm = gtext('Do you want to apply these settings?');
$input_errors = [];
$a_message = [];
//	identify page mode
$page_mode = ($_POST) ? PAGE_MODE_POST : PAGE_MODE_VIEW;
switch($page_mode):
	case PAGE_MODE_POST:
		if(isset($_POST['submit'])):
			$page_action = $_POST['submit'];
			switch($page_action):
				case 'edit':
					$page_mode = PAGE_MODE_EDIT;
					break;
				case 'save':
					break;
				case 'enable':
					break;
				case 'disable':
					break;
				default:
					$page_mode = PAGE_MODE_VIEW;
					$page_action = 'view';
					break;
			endswitch;
		else:
			$page_mode = PAGE_MODE_VIEW;
			$page_action = 'view';
		endif;
		break;
	case PAGE_MODE_VIEW:
		$page_action = 'view';
		break;
endswitch;
//	get configuration data, depending on the source
switch($page_action):
	case 'save':
		$source = $_POST;
		break;
	default:
		$source = $sphere->grid;
		break;
endswitch;
$sphere->row['enable'] = isset($source['enable']);
$sphere->row['address'] = wireguard_clean($source['address'] ?? $sphere->row_default['address']);
$sphere->row['port'] = $source['port'] ?? $sphere->row_default['port'];
//	the private key never goes to the browser; it is only replaced on request
$privatekey = is_string($sphere->grid['privatekey'] ?? null) ? $sphere->grid['privatekey'] : '';
$newkey = ($page_action === 'save') ? isset($_POST['newkey']) : ($privatekey === '');
//	process enable
switch($page_action):
	case 'enable':
		if($sphere->row['enable']):
			$page_mode = PAGE_MODE_VIEW;
			$page_action = 'view';
		else: // enable and run a full validation
			$sphere->row['enable'] = true;
			$page_action = 'save'; // continue with save procedure
		endif;
		break;
endswitch;
//	process save and disable
switch($page_action):
	case 'save':
		//	Input validation.
		$reqdfields = ['address','port'];
		$reqdfieldsn = [gtext('Interface Address'),gtext('UDP Port')];
		$reqdfieldst = ['string','port'];
		do_input_validation($sphere->row,$reqdfields,$reqdfieldsn,$input_errors);
		do_input_validation_type($sphere->row,$reqdfields,$reqdfieldsn,$reqdfieldst,$input_errors);
		if(empty($input_errors) && !wireguard_cidr_list_is_valid($sphere->row['address'])):
			$input_errors[] = gtext('The interface address must be an IP address with prefix length, for example 10.99.0.1/24. Several addresses are separated by commas.');
		endif;
		if(empty($input_errors) && ($newkey || !wireguard_key_is_valid($privatekey))):
			$helpinghand = wireguard_genkey();
			if(is_null($helpinghand)):
				$input_errors[] = gtext('The private key could not be created. Is wg(8) available?');
			else:
				$privatekey = $helpinghand;
			endif;
		endif;
		if(empty($input_errors)):
			$sphere->row['privatekey'] = $privatekey;
			$sphere->copyrowtogrid();
			write_config();
			$retval = 0;
			config_lock();
			$retval |= rc_update_service('wireguard');
			config_unlock();
			header($sphere->get_location());
			exit;
		else:
			$page_mode = PAGE_MODE_EDIT;
			$page_action = 'edit';
		endif;
		break;
	case 'disable':
		if($sphere->row['enable']): // if enabled, disable it
			$sphere->row['enable'] = false;
			$sphere->grid['enable'] = $sphere->row['enable'];
			write_config();
			$retval = 0;
			config_lock();
			$retval |= rc_update_service('wireguard');
			config_unlock();
			header($sphere->get_location());
			exit;
		endif;
		$page_mode = PAGE_MODE_VIEW;
		$page_action = 'view';
		break;
endswitch;
//	determine final page mode
[$page_mode,$is_readonly] = calc_skipviewmode($page_mode);
//	the public key is derived from the stored private key
$publickey = wireguard_pubkey($privatekey);
$is_running = (mwexec('/etc/rc.d/wireguard onestatus') === 0);
$pgtitle = [gtext('Services'),gtext('WireGuard'),gtext('Settings')];
include 'fbegin.inc';
switch($page_mode):
	case PAGE_MODE_VIEW:
?>
<script>
//<![CDATA[
$(window).on("load", function() {
	$("#iform").submit(function() { spinner(); });
	$(".spin").click(function() { spinner(); });
});
//]]>
</script>
<?php
		break;
	case PAGE_MODE_EDIT:
?>
<script>
//<![CDATA[
$(window).on("load", function() {
	$("#iform").submit(function() {	spinner(); });
	$(".spin").click(function() { spinner(); });
	$("#button_save").click(function () {
		return confirm("<?=$gt_button_apply_confirm;?>");
	});
});
//]]>
</script>
<?php
		break;
endswitch;
?>
<table id="area_navigator"><tbody>
	<tr><td class="tabnavtbl"><ul id="tabnav">
		<li class="tabact"><a href="services_wireguard.php" title="<?=gtext('Reload page');?>"><span><?=gtext('Settings');?></span></a></li>
		<li class="tabinact"><a href="services_wireguard_peer.php"><span><?=gtext('Peers');?></span></a></li>
	</ul></td></tr>
</tbody></table>
<form action="<?=$sphere->get_scriptname();?>" method="post" name="iform" id="iform"><table id="area_data"><tbody><tr><td id="area_data_frame">
<?php
	if(file_exists($d_sysrebootreqd_path)):
		print_info_box(get_std_save_message(0));
	endif;
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
	if(($page_mode === PAGE_MODE_VIEW) && $sphere->row['enable'] && !$is_running):
		print_warning_box(gtext('WireGuard is enabled but it is not running. Run "/etc/rc.d/wireguard start" from a shell to see the reason.'));
	endif;
	foreach($a_message as $r_message):
		print_info_box($r_message);
	endforeach;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			switch($page_mode):
				case PAGE_MODE_VIEW:
					html_titleline2(gettext('WireGuard'));
					break;
				case PAGE_MODE_EDIT:
					html_titleline_checkbox2('enable',gettext('WireGuard'),$sphere->row['enable'],gettext('Enable'));
					break;
			endswitch;
?>
		</thead>
		<tbody>
<?php
			switch($page_mode):
				case PAGE_MODE_VIEW:
					html_textinfo2('enable',gettext('Service Enabled'),$sphere->row['enable'] ? gettext('Yes') : gettext('No'));
					html_textinfo2('status',gettext('Status'),$is_running ? gettext('Running') : gettext('Stopped'));
					html_textinfo2('address',gettext('Interface Address'),htmlspecialchars($sphere->row['address']));
					html_textinfo2('port',gettext('UDP Port'),htmlspecialchars((string)$sphere->row['port']));
					html_textinfo2('publickey',gettext('Public Key'),is_null($publickey) ? gettext('Not created yet.') : htmlspecialchars($publickey));
					break;
				case PAGE_MODE_EDIT:
					html_inputbox2('address',gettext('Interface Address'),$sphere->row['address'],gettext('IP address of this NAS inside the tunnel, with prefix length, for example 10.99.0.1/24. Use a private network that is not used anywhere else. Several addresses are separated by commas.'),true,40);
					html_inputbox2('port',gettext('UDP Port'),$sphere->row['port'],gettext('UDP port the NAS listens on. The default is 51820. Open this port in the firewall of your router.'),true,20);
					html_textinfo2('publickey',gettext('Public Key'),is_null($publickey) ? gettext('A key pair is created when you save.') : htmlspecialchars($publickey));
					html_checkbox2('newkey',gettext('New Key Pair'),$newkey,gettext('Create a new private key.'),gettext('The peers must be given the new public key. The private key is stored in the configuration and is never shown.'),false);
					break;
			endswitch;
?>
		</tbody>
	</table>
	<div id="submit">
<?php
		switch($page_mode):
			case PAGE_MODE_VIEW:
				echo $sphere->html_button('edit',gettext('Edit'));
				if($sphere->row['enable']):
					echo $sphere->html_button('disable',gettext('Disable'));
				else:
					echo $sphere->html_button('enable',gettext('Enable'));
				endif;
				break;
			case PAGE_MODE_EDIT:
				echo $sphere->html_button('save',gettext('Apply'));
				echo $sphere->html_button('cancel',gettext('Cancel'));
				break;
		endswitch;
?>
	</div>
<?php
	include 'formend.inc';
?>
</td></tr></tbody></table></form>
<?php
include 'fend.inc';
