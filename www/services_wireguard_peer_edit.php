<?php
/*
	services_wireguard_peer_edit.php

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
require_once 'wireguard.inc';

use common\arr;
use	common\uuid;
use gui\document;

$uuid = $_POST['uuid'] ?? $_GET['uuid'] ?? null;
$a_peer = &arr::make_branch($config,'wireguard','peer');
arr::sort_key($a_peer,'name');
if(isset($uuid) && (false !== ($cnid = arr::search_ex($uuid,$a_peer,'uuid')))):
	$pconfig['uuid'] = $a_peer[$cnid]['uuid'];
	$pconfig['enable'] = isset($a_peer[$cnid]['enable']);
	$pconfig['name'] = $a_peer[$cnid]['name'] ?? '';
	$pconfig['publickey'] = $a_peer[$cnid]['publickey'] ?? '';
	$pconfig['allowedips'] = $a_peer[$cnid]['allowedips'] ?? '';
	$pconfig['endpoint'] = $a_peer[$cnid]['endpoint'] ?? '';
	$pconfig['keepalive'] = $a_peer[$cnid]['keepalive'] ?? '';
	$pconfig['presharedkey'] = $a_peer[$cnid]['presharedkey'] ?? '';
else:
	$pconfig['uuid'] = uuid::create_v4();
	$pconfig['enable'] = true;
	$pconfig['name'] = '';
	$pconfig['publickey'] = '';
	$pconfig['allowedips'] = '';
	$pconfig['endpoint'] = '';
	$pconfig['keepalive'] = '25';
	$pconfig['presharedkey'] = '';
endif;
//	the stored pre-shared key is shown, it has to be copied to the peer
$has_psk = ($pconfig['presharedkey'] !== '');
if($_POST):
	unset($input_errors);
	$pconfig = $_POST;
	$pconfig['presharedkey'] = (isset($uuid) && ($cnid !== false)) ? ($a_peer[$cnid]['presharedkey'] ?? '') : '';
	if(isset($_POST['Cancel']) && $_POST['Cancel']):
		header("Location: services_wireguard_peer.php");
		exit;
	endif;
	$input_errors = [];
//	Input validation.
	$peer = [];
	$peer['uuid'] = $_POST['uuid'];
	$peer['name'] = wireguard_clean($_POST['name'] ?? '');
	$peer['publickey'] = wireguard_clean($_POST['publickey'] ?? '');
	$peer['allowedips'] = str_replace(' ','',wireguard_clean($_POST['allowedips'] ?? ''));
	$peer['endpoint'] = wireguard_clean($_POST['endpoint'] ?? '');
	$peer['keepalive'] = wireguard_clean($_POST['keepalive'] ?? '');
	if($peer['name'] === ''):
		$input_errors[] = gtext('The name is required.');
	endif;
	if(!wireguard_key_is_valid($peer['publickey'])):
		$input_errors[] = gtext('The public key is not valid. It has 44 characters and ends with an equals sign.');
	endif;
	if(!wireguard_cidr_list_is_valid($peer['allowedips'])):
		$input_errors[] = gtext('The allowed IPs must be addresses with prefix length, for example 10.99.0.2/32. Several addresses are separated by commas.');
	endif;
	if(($peer['endpoint'] !== '') && !wireguard_endpoint_is_valid($peer['endpoint'])):
		$input_errors[] = gtext('The endpoint must be a host name or IP address, a colon and a port, for example vpn.example.com:51820.');
	endif;
	if(($peer['keepalive'] !== '') && (preg_match('/^[0-9]{1,5}$/',$peer['keepalive']) !== 1 || (int)$peer['keepalive'] > 65535)):
		$input_errors[] = gtext('The keepalive must be a number of seconds between 0 and 65535.');
	endif;
//	Two peers cannot have the same public key.
	foreach($a_peer as $r_peer):
		if(($r_peer['uuid'] !== $peer['uuid']) && (($r_peer['publickey'] ?? '') === $peer['publickey'])):
			$input_errors[] = gtext('Another peer already uses this public key.');
			break;
		endif;
	endforeach;
//	Pre-shared key: keep the stored one, take the one typed in, or create a new one on request.
	$peer['presharedkey'] = $pconfig['presharedkey'];
	$psk = wireguard_clean($_POST['psk'] ?? '');
	if(($psk !== '') && (isset($_POST['newpsk']) || isset($_POST['removepsk']))):
		$input_errors[] = gtext('Either enter a pre-shared key or select to create or remove one, not both.');
	elseif($psk !== ''):
		if(wireguard_key_is_valid($psk)):
			$peer['presharedkey'] = $psk;
		else:
			$input_errors[] = gtext('The pre-shared key is not valid. It has 44 characters and ends with an equals sign.');
		endif;
	elseif(isset($_POST['newpsk'])):
		$helpinghand = wireguard_genpsk();
		if(is_null($helpinghand)):
			$input_errors[] = gtext('The pre-shared key could not be created. Is wg(8) available?');
		else:
			$peer['presharedkey'] = $helpinghand;
		endif;
	elseif(isset($_POST['removepsk'])):
		$peer['presharedkey'] = '';
	endif;
	if(empty($input_errors)):
		if(isset($_POST['enable'])):
			$peer['enable'] = true;
		endif;
		if(isset($uuid) && ($cnid !== false)):
			$a_peer[$cnid] = $peer;
			$mode = UPDATENOTIFY_MODE_MODIFIED;
		else:
			$a_peer[] = $peer;
			$mode = UPDATENOTIFY_MODE_NEW;
		endif;
		updatenotify_set('wireguard',$mode,$peer['uuid']);
		write_config();
		header('Location: services_wireguard_peer.php');
		exit;
	endif;
	$has_psk = ($pconfig['presharedkey'] !== '');
	$pconfig['enable'] = isset($_POST['enable']);
endif;
$pgtitle = [gtext('Services'),gtext('WireGuard'),gtext('Peers'),isset($uuid) ? gtext('Edit') : gtext('Add')];
include 'fbegin.inc';
$document = new document();
$document->
	add_area_tabnav()->
		push()->
		add_tabnav_upper()->
			ins_tabnav_record(href: 'services_wireguard.php',value: gettext('Settings'))->
			ins_tabnav_record(href: 'services_wireguard_peer.php',value: gettext('Peers'),title: gettext('Reload page'),active: true);
$document->render();
?>
<form action="services_wireguard_peer_edit.php" method="post" name="iform" id="iform" class="pagecontent"><div class="area_data_top"></div><div id="area_data_frame">
<?php
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gettext('Peer Settings'));
?>
		</thead>
		<tbody>
<?php
			html_checkbox2(ctrlname: 'enable',title: gettext('Enable'),checked: !empty($pconfig['enable']),caption: gettext('Enable this peer.'),desc: '',required: false,readonly: false,onclick: '',altpadding: false);
			html_inputbox2(ctrlname: 'name',title: gettext('Name'),value: $pconfig['name'] ?? '',desc: gettext('A name to recognize this peer, for example the name of the phone or the laptop.'),required: true,size: 30,readonly: false,altpadding: false,maxlength: 0,placeholder: '');
			html_inputbox2(ctrlname: 'publickey',title: gettext('Public Key'),value: $pconfig['publickey'] ?? '',desc: gettext('The public key of the peer. It is shown by the WireGuard client of the peer.'),required: true,size: 60,readonly: false,altpadding: false,maxlength: 44,placeholder: '');
			html_inputbox2(ctrlname: 'allowedips',title: gettext('Allowed IPs'),value: $pconfig['allowedips'] ?? '',desc: gettext('The addresses this peer may use inside the tunnel, for example 10.99.0.2/32. Traffic for these addresses is sent to this peer. Several addresses are separated by commas. A default route (0.0.0.0/0) is not added to this NAS.'),required: true,size: 60,readonly: false,altpadding: false,maxlength: 0,placeholder: '');
			html_inputbox2(ctrlname: 'endpoint',title: gettext('Endpoint'),value: $pconfig['endpoint'] ?? '',desc: gettext('Address and UDP port of the peer, for example vpn.example.com:51820. Leave this field empty for a peer that connects to this NAS from changing addresses, such as a phone.'),required: false,size: 40,readonly: false,altpadding: false,maxlength: 0,placeholder: '');
			html_inputbox2(ctrlname: 'keepalive',title: gettext('Keepalive'),value: $pconfig['keepalive'] ?? '',desc: gettext('Seconds between packets that keep the tunnel open behind a NAT router. 25 is a good value for a peer behind a router. Leave this field empty to turn it off.'),required: false,size: 8,readonly: false,altpadding: false,maxlength: 5,placeholder: '');
			if($has_psk):
				html_textinfo2('presharedkey',gettext('Current Pre-shared Key'),htmlspecialchars($pconfig['presharedkey']));
			endif;
			html_inputbox2(ctrlname: 'psk',title: gettext('Enter Pre-shared Key'),value: $pconfig['psk'] ?? '',desc: gettext('Paste the key if the peer already has one. It must be the same on both sides. Leave this field empty to keep the current setting.'),required: false,size: 60,readonly: false,altpadding: false,maxlength: 44,placeholder: '');
			if($has_psk):
				html_checkbox2(ctrlname: 'newpsk',title: gettext('Pre-shared Key'),checked: false,caption: gettext('Create a new pre-shared key.'),desc: gettext('If you create a new key, copy the new value to the peer after you save.'),required: false,readonly: false,onclick: '',altpadding: false);
				html_checkbox2(ctrlname: 'removepsk',title: '',checked: false,caption: gettext('Remove the pre-shared key.'),desc: '',required: false,readonly: false,onclick: '',altpadding: false);
			else:
				html_checkbox2(ctrlname: 'newpsk',title: gettext('Pre-shared Key'),checked: false,caption: gettext('Create a pre-shared key.'),desc: gettext('An optional extra secret shared with the peer for more protection. Copy the value to the peer after you save.'),required: false,readonly: false,onclick: '',altpadding: false);
			endif;
?>
		</tbody>
	</table>
	<div id="submit">
		<input name="Submit" type="submit" class="formbtn" value="<?=(isset($uuid) && ($cnid !== false)) ? gtext('Save') : gtext('Add')?>" />
		<input name="Cancel" type="submit" class="formbtn" value="<?=gtext('Cancel');?>" />
		<input name="uuid" type="hidden" value="<?=htmlspecialchars((string)$pconfig['uuid']);?>" />
	</div>
<?php
	include 'formend.inc';
?>
</div><div class="area_data_pot"></div></form>
<?php
include 'fend.inc';
