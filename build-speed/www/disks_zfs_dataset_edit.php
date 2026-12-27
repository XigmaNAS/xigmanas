<?php
/*
	disks_zfs_dataset_edit.php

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
require_once 'zfs.inc';
require_once 'co_sphere.php';

use common\arr;
use common\uuid;
use gui\document;

function disks_zfs_dataset_edit_fq_name(string $pool,string $name): string {
	return $pool . '/' . $name;
}
/**
 *	Cipher and key format to use for a clone of a dataset. Only these are copied, never the key.
 *	@param array|null $source The configuration of the dataset which is cloned.
 *	@param array $ciphers Known ciphers, as keys.
 *	@param array $formats Key formats which can be chosen, as keys.
 *	@param array $defaults Default row.
 *	@return array [cipher, key format]
 */
function disks_zfs_dataset_edit_clone_encryption(?array $source,array $ciphers,array $formats,array $defaults): array {
	$cipher = (string)($source['encryption'] ?? $defaults['encryption']);
	$format = (string)($source['keyformat'] ?? $defaults['keyformat']);
	if(!isset($ciphers[$cipher]) || !isset($formats[$format])):
		return [$defaults['encryption'],$defaults['keyformat']];
	endif;
	return [$cipher,$format];
}
/**
 *	Fields of a new dataset which copy the settings of an existing one. The name stays empty.
 *	@param array $source The configuration of the dataset which is cloned.
 *	@param array $defaults Default row.
 *	@return array
 */
function disks_zfs_dataset_edit_clone_row(array $source,array $defaults): array {
	$row = [
		'name' => $defaults['name'],
		'pool' => $source['pool'][0] ?? $defaults['pool'],
		'canmount' => isset($source['canmount']),
		'readonly' => isset($source['readonly']),
		'xattr' => isset($source['xattr']),
		'snapdir' => isset($source['snapdir']),
		'casesensitivity' => $source['casesensitivity'] ?? $defaults['casesensitivity'],
		'accessrestrictions' => [
			'owner' => $source['accessrestrictions']['owner'] ?? $defaults['accessrestrictions']['owner'],
			'group' => $source['accessrestrictions']['group'][0] ?? $defaults['accessrestrictions']['group'],
			'mode' => $source['accessrestrictions']['mode'] ?? $defaults['accessrestrictions']['mode']
		]
	];
	foreach(['compression','dedup','sync','atime','aclinherit','aclmode','quota','reservation','desc'] as $property):
		$row[$property] = $source[$property] ?? $defaults[$property];
	endforeach;
	return $row;
}
/**
 *	Submit button which asks before it does the action.
 *	@param string $action Value of the button, its id is button_ followed by it.
 *	@param string $label Text of the button, translated.
 *	@param string $question Question to confirm, translated.
 *	@return string
 */
function disks_zfs_dataset_edit_confirm_button(string $action,string $label,string $question): string {
	return sprintf('<button type="submit" name="submit" value="%1$s" id="button_%1$s" class="formbtn" onclick="return confirm(\'%2$s\');">%3$s</button>',$action,htmlspecialchars(addslashes($question)),htmlspecialchars($label));
}
/**
 *	Warning about the key which is stored on the system.
 */
function disks_zfs_dataset_edit_autokey_warning(): string {
	return '<div><font color="red"><b>' . htmlspecialchars(gettext('Warning')) . '</b></font>: '
		. htmlspecialchars(gettext('The key is stored in a file on this system, readable only by root. Whoever gets the whole system gets the key too. The data is only protected against the loss of the disks.')) . '</div>';
}
/**
 *	Rows to store the key for the boot, or to delete it.
 *	@param bool $active The key is stored already.
 *	@param bool $ask_key Show the field for the key, which is not needed when the key was just entered above.
 */
function disks_zfs_dataset_edit_autokey_rows(bool $active,bool $ask_key = true): void {
	if($active):
		$text = '<div>' . htmlspecialchars(gettext('The key is stored on this system and the dataset is unlocked at boot.')) . '</div>'
			. '<div>' . disks_zfs_dataset_edit_confirm_button('autokey_off',gettext('Delete the stored key'),gettext('The stored key will be deleted and the dataset will stay locked after a reboot until you unlock it. Continue?')) . '</div>';
		html_text2('autokey_state',gettext('At boot'),$text);
	elseif($ask_key):
		html_passwordbox2('autokey_secret',gettext('Unlock at boot'),'',gettext('Enter the key to store it on this system. The dataset is then unlocked by itself at boot.') . disks_zfs_dataset_edit_autokey_warning(),false,40);
		html_text2('autokey_on',gettext('Store the key'),'<button type="submit" name="submit" value="autokey_on" id="button_autokey_on" class="formbtn">' . htmlspecialchars(gettext('Store the key and unlock at boot')) . '</button>');
	endif;
}
/**
 *	Warning above a field for a key when the page was not opened over HTTPS.
 *	@return string
 */
function disks_zfs_dataset_edit_https_warning(): string {
	$is_https = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off';
	if($is_https):
		return '';
	endif;
	return '<div><b><font color="red">' . gettext('WARNING') . '</font>: '
		. gettext('This page was not opened over HTTPS. The key would travel unencrypted over the network. Use HTTPS (System > General > WebGUI) before you enter a key.')
		. '</b></div>';
}
/**
 *	Button which fills the key fields with a random hex key.
 *	@return string
 */
function disks_zfs_dataset_edit_keygen_button(): string {
	return '<div><input type="button" id="keygen" class="formbtn" value="' . htmlspecialchars(gettext('Generate a random hex key')) . '" onclick="generate_random_key();"/> '
		. gettext('The key is not shown. It is copied to the clipboard.') . ' <span id="keygen_msg"></span></div>';
}
/**
 *	Rows to replace the key of an unlocked dataset.
 *	@param string $format Current key format.
 *	@param array $formats Key formats which can be chosen.
 *	@param string $title Title of the key format row.
 */
function disks_zfs_dataset_edit_changekey_rows(string $format,array $formats,string $title): void {
	html_radiobox2('keyformat',$title,$format,$formats,'<div>' . gettext('A passphrase needs 8 to 512 characters, a hex key exactly 64. The current key is not needed.') . '</div>',true);
	$helpinghand = disks_zfs_dataset_edit_https_warning()
		. '<div>' . gettext('Keep the new key safe: without it the data cannot be recovered. The old key will not work anymore.') . '</div>'
		. disks_zfs_dataset_edit_keygen_button();
	html_passwordconfbox2('keysecret','keysecret_confirm',gettext('New key'),'','',$helpinghand,false,40,false,gettext('New key'),gettext('Confirm new key'));
	html_text2('changekey',gettext('Change key'),disks_zfs_dataset_edit_confirm_button('changekey',gettext('Change key'),gettext('The key will be replaced and the old key will not work anymore. Continue?')));
}
function disks_zfs_dataset_edit_get_sphere() {
	global $config;

	$sphere = new co_sphere_row('disks_zfs_dataset_edit','php');
	$sphere->set_row_identifier('uuid');
	$sphere->get_parent()->set_basename('disks_zfs_dataset','php');
	$sphere->set_notifier('zfsdataset');
	$sphere->row_default = [
		'name' => '',
		'pool' => '',
		'compression' => 'off',
		'dedup' => 'off',
		'sync' => 'standard',
		'atime' => 'off',
		'aclinherit' => 'restricted',
		'aclmode' => 'discard',
		'casesensitivity' => 'sensitive',
		'canmount' => true,
		'readonly' => false,
		'xattr' => true,
		'snapdir' => false,
		'quota' => '',
		'reservation' => '',
		'desc' => '',
		'accessrestrictions' => [
			'owner' => 'root',
			'group' => 'wheel',
			'mode' => '0777'
		],
		'encryption' => 'off',
		'keyformat' => 'passphrase',
		'keylocation' => 'prompt'
	];
	$sphere->grid = &arr::make_branch($config,'zfs','datasets','dataset');
	if(!empty($sphere->grid)):
		arr::sort_key($sphere->grid,'name');
	endif;
	return $sphere;
}
$sphere = disks_zfs_dataset_edit_get_sphere();
$input_errors = [];
$prerequisites_ok = true;
//	determine page mode
$clone_source = null;
$clone_from_config = false;
$clone_notice = '';
$action = filter_input(INPUT_POST,'submit',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
if($action !== false):
	switch($action):
		case 'cancel':
			header($sphere->get_parent()->get_location());
			exit;
			break;
		case 'clone':
			$id = uuid::create_v4();
			$sphere->row[$sphere->get_row_identifier()] = $id;
			$mode_page = PAGE_MODE_CLONE;
//			the dataset which is cloned, its encryption is not part of the form
			$source_id = filter_input(INPUT_POST,$sphere->get_row_identifier(),FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
			$source_row_id = ($source_id !== false && uuid::is_v4($source_id)) ? arr::search_ex($source_id,$sphere->grid,$sphere->get_row_identifier()) : false;
			if($source_row_id !== false):
				$clone_source = $sphere->grid[$source_row_id];
			endif;
			break;
		case 'save':
			$id = filter_input(INPUT_POST,$sphere->get_row_identifier(),FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
			if($id === false):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			if(!uuid::is_v4($id)):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			$sphere->row[$sphere->get_row_identifier()] = $id;
			$mode_page = PAGE_MODE_POST;
			break;
		case 'loadkey':
		case 'unloadkey':
		case 'autokey_on':
		case 'autokey_off':
		case 'changekey':
			$id = filter_input(INPUT_POST,$sphere->get_row_identifier(),FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
			if($id === false || !uuid::is_v4($id)):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			$row_id = arr::search_ex($id,$sphere->grid,$sphere->get_row_identifier());
//			only for a dataset which exists, not for one that is waiting to be created
			if($row_id === false || updatenotify_get_mode($sphere->get_notifier(),$id) === UPDATENOTIFY_MODE_NEW):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			$dataset = disks_zfs_dataset_edit_fq_name($sphere->grid[$row_id]['pool'][0],$sphere->grid[$row_id]['name']);
			if($action === 'loadkey'):
				$key_secret = filter_input(INPUT_POST,'loadkey_secret',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$key_result = zfs_dataset_load_key($dataset,$key_secret);
				if($key_result[0] && filter_input(INPUT_POST,'loadkey_store',FILTER_VALIDATE_BOOLEAN)):
					$store_result = zfs_dataset_autokey_enable($dataset,$key_secret);
					$key_result = [$store_result[0],$key_result[1] . ' ' . $store_result[1]];
				endif;
			elseif($action === 'autokey_on'):
				$key_secret = filter_input(INPUT_POST,'autokey_secret',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$key_result = zfs_dataset_autokey_enable($dataset,$key_secret);
			elseif($action === 'autokey_off'):
				$key_result = zfs_dataset_autokey_disable($dataset);
			elseif($action === 'changekey'):
				$key_values = [];
				foreach(['keyformat','keysecret','keysecret_confirm'] as $field):
					$key_values[$field] = filter_input(INPUT_POST,$field,FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				endforeach;
				$key_result = zfs_dataset_change_key($dataset,(string)$key_values['keyformat'],(string)$key_values['keysecret'],(string)$key_values['keysecret_confirm']);
//				the configuration keeps the key format, it is shown on this page and copied to clones
				$key_state_new = zfs_dataset_key_format($dataset);
				if($key_state_new !== null && ($sphere->grid[$row_id]['keyformat'] ?? '') !== $key_state_new):
					$sphere->grid[$row_id]['keyformat'] = $key_state_new;
					write_config();
				endif;
			else:
				$key_result = zfs_dataset_unload_key($dataset);
			endif;
//			show the result on the page after a redirect, so that reloading the page does not repeat the action
			$_SESSION['zfs_dataset_key_result'] = $key_result;
			header(sprintf('Location: %s?submit=edit&%s=%s',$sphere->get_scriptname(),$sphere->get_row_identifier(),$id));
			exit;
			break;
		default:
			header($sphere->get_parent()->get_location());
			exit;
			break;
	endswitch;
else:
	$action = filter_input(INPUT_GET,'submit',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
//	if($action !== false):
	switch($action):
		case 'add':
			$sphere->row[$sphere->get_row_identifier()] = uuid::create_v4();
			$mode_page = PAGE_MODE_ADD;
			break;
		case 'edit':
			$id = filter_input(INPUT_GET,$sphere->get_row_identifier(),FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
			if($id === false):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			if(!uuid::is_v4($id)):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			$sphere->row[$sphere->get_row_identifier()] = $id;
			$mode_page = PAGE_MODE_EDIT;
			break;
		case 'clone':
//			new dataset with the settings of an existing one, from the list
			$source_id = filter_input(INPUT_GET,$sphere->get_row_identifier(),FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
			$source_row_id = ($source_id !== false && uuid::is_v4($source_id)) ? arr::search_ex($source_id,$sphere->grid,$sphere->get_row_identifier()) : false;
			if($source_row_id === false):
				header($sphere->get_parent()->get_location());
				exit;
			endif;
			$clone_source = $sphere->grid[$source_row_id];
			$clone_from_config = true;
			$sphere->row[$sphere->get_row_identifier()] = uuid::create_v4();
			$mode_page = PAGE_MODE_CLONE;
			break;
		default:
			header($sphere->get_parent()->get_location());
			exit;
			break;
	endswitch;
//	else:
//		header($sphere->get_parent()->get_location());
//		exit;
//	endif;
endif;
$a_volume = &arr::make_branch($config,'zfs','volumes','volume');
if(empty($a_volume)):
else:
	arr::sort_key($a_volume,'name');
endif;
$a_pool = &arr::make_branch($config,'zfs','pools','pool');
if(empty($a_pool)):
	$errormsg = gtext('No configured pools.') . ' ' . '<a href="' . 'disks_zfs_zpool.php' . '">' . gtext('Please add a pool first.') . '</a>';
	$prerequisites_ok = false;
else:
	arr::sort_key($a_pool,'name');
endif;
$l_encryption = [
	'off' => gettext('No encryption'),
	'on' => gettext('Use default encryption cipher suite'),
	'aes-128-ccm' => gettext('Use aes-128-ccm encryption cipher suite'),
	'aes-192-ccm' => gettext('Use aes-192-ccm encryption cipher suite'),
	'aes-256-ccm' => gettext('Use aes-256-ccm encryption cipher suite'),
	'aes-128-gcm' => gettext('Use aes-128-gcm encryption cipher suite'),
	'aes-192-gcm' => gettext('Use aes-192-gcm encryption cipher suite'),
	'aes-256-gcm' => gettext('Use aes-256-gcm encryption cipher suite')
];
$t_keyformat = gettext('Key format');
$l_keyformat = [
	'raw' => gettext('Raw Key'),
	'hex' => gettext('Hex Key'),
	'passphrase' => gettext('Passphrase')
];
//	a raw key is 32 bytes of binary data and cannot be typed into a form
$l_keyformat_input = [
	'passphrase' => gettext('Passphrase'),
	'hex' => gettext('Hex key (64 hexadecimal characters)')
];
$l_keylocation = [
	'prompt' => gettext('Prompt'),
	'file' => gettext('File'),
	'https' => gettext('HTTPS'),
	'http' => gettext('HTTP')
];
$sphere->row_id = arr::search_ex($sphere->row[$sphere->get_row_identifier()],$sphere->grid,$sphere->get_row_identifier());
//	determine record update mode
$mode_updatenotify = updatenotify_get_mode($sphere->get_notifier(),$sphere->row[$sphere->get_row_identifier()]); // get updatenotify mode
$mode_record = RECORD_ERROR;
if($sphere->row_id === false): // record does not exist in config
	if((PAGE_MODE_POST == $mode_page) || (PAGE_MODE_ADD == $mode_page || (PAGE_MODE_CLONE == $mode_page))): // POST, ADD or CLONE
		switch($mode_updatenotify):
			case UPDATENOTIFY_MODE_UNKNOWN:
				$mode_record = RECORD_NEW;
				break;
		endswitch;
	endif;
else: // record found in config
	if((PAGE_MODE_POST == $mode_page) || (PAGE_MODE_EDIT == $mode_page)): // POST or EDIT
		switch($mode_updatenotify):
			case UPDATENOTIFY_MODE_NEW:
				$mode_record = RECORD_NEW_MODIFY;
				break;
			case UPDATENOTIFY_MODE_MODIFIED:
			case UPDATENOTIFY_MODE_UNKNOWN:
				$mode_record = RECORD_MODIFY;
				break;
		endswitch;
	endif;
endif;
if(RECORD_ERROR == $mode_record): // oops, someone tries to cheat, over and out
	header($sphere->get_parent()->get_location());
	exit;
endif;
$isrecordnew = (RECORD_NEW === $mode_record);
$isrecordnewmodify = (RECORD_NEW_MODIFY === $mode_record);
$isrecordmodify = (RECORD_MODIFY === $mode_record);
$isrecordnewornewmodify = ($isrecordnew || $isrecordnewmodify);
switch($mode_page):
	case PAGE_MODE_ADD:
		$sphere->row['name'] = $sphere->row_default['name'];
		$sphere->row['pool'] = $sphere->row_default['pool'];
		$sphere->row['compression'] = $sphere->row_default['compression'];
		$sphere->row['dedup'] = $sphere->row_default['dedup'];
		$sphere->row['sync'] = $sphere->row_default['sync'];
		$sphere->row['atime'] = $sphere->row_default['atime'];
		$sphere->row['aclinherit'] = $sphere->row_default['aclinherit'];
		$sphere->row['aclmode'] = $sphere->row_default['aclmode'];
		$sphere->row['casesensitivity'] = $sphere->row_default['casesensitivity'];
		$sphere->row['canmount'] = $sphere->row_default['canmount'];
		$sphere->row['readonly'] = $sphere->row_default['readonly'];
		$sphere->row['xattr'] = $sphere->row_default['xattr'];
		$sphere->row['snapdir'] = $sphere->row_default['snapdir'];
		$sphere->row['quota'] = $sphere->row_default['quota'];
		$sphere->row['reservation'] = $sphere->row_default['reservation'];
		$sphere->row['desc'] = $sphere->row_default['desc'];
		$sphere->row['accessrestrictions'] = $sphere->row_default['accessrestrictions'];
		$sphere->row['encryption'] = $sphere->row_default['encryption'];
		$sphere->row['keyformat'] = $sphere->row_default['keyformat'];
		$sphere->row['keylocation'] = $sphere->row_default['keylocation'];
		break;
	case PAGE_MODE_CLONE:
		if($clone_from_config):
			$sphere->row = array_merge($sphere->row,disks_zfs_dataset_edit_clone_row($clone_source,$sphere->row_default));
			[$sphere->row['encryption'],$sphere->row['keyformat']] = disks_zfs_dataset_edit_clone_encryption($clone_source,$l_encryption,$l_keyformat_input,$sphere->row_default);
			$sphere->row['keylocation'] = $sphere->row_default['keylocation'];
			$mode_page = PAGE_MODE_ADD;
			break;
		endif;
		$sphere->row['name'] = filter_input(INPUT_POST,'name',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['name']]]);
		$sphere->row['pool'] = filter_input(INPUT_POST,'pool',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['pool']]]);
		$sphere->row['compression'] = filter_input(INPUT_POST,'compression',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['compression']]]);
		$sphere->row['dedup'] = filter_input(INPUT_POST,'dedup',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['dedup']]]);
		$sphere->row['sync'] = filter_input(INPUT_POST,'sync',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['sync']]]);
		$sphere->row['atime'] = filter_input(INPUT_POST,'atime',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['atime']]]);
		$sphere->row['aclinherit'] = filter_input(INPUT_POST,'aclinherit',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['aclinherit']]]);
		$sphere->row['aclmode'] = filter_input(INPUT_POST,'aclmode',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['aclmode']]]);
		$sphere->row['casesensitivity'] = filter_input(INPUT_POST,'casesensitivity',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
//		get casesensitivity from physical dataset when no POST information was found
		if($sphere->row['casesensitivity'] === false):
			$cmd = sprintf('zfs get -Hp -o value casesensitivity %s',escapeshellarg(sprintf('%s/%s',$sphere->row['pool'],$sphere->row['name'])));
			unset($retdat);
			unset($retval);
			mwexec2($cmd,$retdat,$retval);
			switch($retval):
//				case 1: // An error occured.
//					$helpinghand = 'sensitive';
//					break;
				case 0: // Successful completion.
					$helpinghand = $retdat[0];
					break;
//				case 2: // Invalid command line options were specified.
//					$helpinghand = 'sensitive';
//					break;
				default:
					$helpinghand = 'sensitive';
					break;
			endswitch;
			$sphere->row['casesensitivity'] = $helpinghand;
		endif;
		$sphere->row['canmount'] = filter_input(INPUT_POST,'canmount',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['readonly'] = filter_input(INPUT_POST,'readonly',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['xattr'] = filter_input(INPUT_POST,'xattr',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['snapdir'] = filter_input(INPUT_POST,'snapdir',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['quota'] = filter_input(INPUT_POST,'quota',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['quota']]]);
		$sphere->row['reservation'] = filter_input(INPUT_POST,'reservation',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['reservation']]]);
		$sphere->row['desc'] = filter_input(INPUT_POST,'desc',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['desc']]]);
		$sphere->row['accessrestrictions']['owner'] = filter_input(INPUT_POST,'owner',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['accessrestrictions']['owner']]]);
		$sphere->row['accessrestrictions']['group'] = filter_input(INPUT_POST,'group',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['accessrestrictions']['group']]]);
//		calculate access mode from POST
		$helpinghand = 0;
		if(isset($_POST['mode_access']) && is_array($_POST['mode_access']) && (count($_POST['mode_access']) < 10)):
			foreach($_POST['mode_access'] as $r_mode_access):
				$helpinghand |= (257 > $r_mode_access) ? $r_mode_access : 0;
			endforeach;
		endif;
		$sphere->row['accessrestrictions']['mode'] = sprintf( "%04o",$helpinghand);
		[$sphere->row['encryption'],$sphere->row['keyformat']] = disks_zfs_dataset_edit_clone_encryption($clone_source,$l_encryption,$l_keyformat_input,$sphere->row_default);
		$sphere->row['keylocation'] = $sphere->row_default['keylocation'];
//		adjust page mode
		$mode_page = PAGE_MODE_ADD;
		break;
	case PAGE_MODE_EDIT:
		$sphere->row['name'] = $sphere->grid[$sphere->row_id]['name'];
		$sphere->row['pool'] = $sphere->grid[$sphere->row_id]['pool'][0];
		$sphere->row['compression'] = $sphere->grid[$sphere->row_id]['compression'];
		$sphere->row['dedup'] = $sphere->grid[$sphere->row_id]['dedup'];
		$sphere->row['sync'] = $sphere->grid[$sphere->row_id]['sync'];
		$sphere->row['atime'] = $sphere->grid[$sphere->row_id]['atime'];
		$sphere->row['aclinherit'] = $sphere->grid[$sphere->row_id]['aclinherit'];
		$sphere->row['aclmode'] = $sphere->grid[$sphere->row_id]['aclmode'];
		$sphere->row['canmount'] = isset($sphere->grid[$sphere->row_id]['canmount']);
		$sphere->row['readonly'] = isset($sphere->grid[$sphere->row_id]['readonly']);
		$sphere->row['xattr'] = isset($sphere->grid[$sphere->row_id]['xattr']);
		$sphere->row['snapdir'] = isset($sphere->grid[$sphere->row_id]['snapdir']);
		$sphere->row['quota'] = $sphere->grid[$sphere->row_id]['quota'];
		$sphere->row['reservation'] = $sphere->grid[$sphere->row_id]['reservation'];
		$sphere->row['desc'] = $sphere->grid[$sphere->row_id]['desc'];
		$sphere->row['accessrestrictions']['owner'] = $sphere->grid[$sphere->row_id]['accessrestrictions']['owner'];
		$sphere->row['accessrestrictions']['group'] = $sphere->grid[$sphere->row_id]['accessrestrictions']['group'][0];
		$sphere->row['accessrestrictions']['mode'] = $sphere->grid[$sphere->row_id]['accessrestrictions']['mode'];
		$sphere->row['encryption'] = $sphere->grid[$sphere->row_id]['encryption'] ?? $sphere->row_default['encryption'];
		$sphere->row['keyformat'] = $sphere->grid[$sphere->row_id]['keyformat'] ?? $sphere->row_default['keyformat'];
		$sphere->row['keylocation'] = $sphere->grid[$sphere->row_id]['keylocation'] ?? $sphere->row_default['keylocation'];
		switch($mode_record):
			case RECORD_NEW_MODIFY:
				$sphere->row['casesensitivity'] = $sphere->grid[$sphere->row_id]['casesensitivity'];
				break;
		endswitch;
		break;
	case PAGE_MODE_POST:
		$sphere->row['compression'] = filter_input(INPUT_POST,'compression',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['dedup'] = filter_input(INPUT_POST,'dedup',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['sync'] = filter_input(INPUT_POST,'sync',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['atime'] = filter_input(INPUT_POST,'atime',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['aclinherit'] = filter_input(INPUT_POST,'aclinherit',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['aclmode'] = filter_input(INPUT_POST,'aclmode',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['canmount'] = filter_input(INPUT_POST,'canmount',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['readonly'] = filter_input(INPUT_POST,'readonly',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['xattr'] = filter_input(INPUT_POST,'xattr',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['snapdir'] = filter_input(INPUT_POST,'snapdir',FILTER_VALIDATE_BOOL,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => false]]);
		$sphere->row['quota'] = filter_input(INPUT_POST,'quota',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['reservation'] = filter_input(INPUT_POST,'reservation',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['desc'] = filter_input(INPUT_POST,'desc',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['accessrestrictions']['owner'] = filter_input(INPUT_POST,'owner',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$sphere->row['accessrestrictions']['group'] = filter_input(INPUT_POST,'group',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
		$helpinghand = 0;
		if(isset($_POST['mode_access']) && is_array($_POST['mode_access']) && (count($_POST['mode_access']) < 10)):
			foreach($_POST['mode_access'] as $r_mode_access):
				$helpinghand |= (257 > $r_mode_access) ? $r_mode_access : 0;
			endforeach;
		endif;
		$sphere->row['accessrestrictions']['mode'] = sprintf( "%04o",$helpinghand);
		switch($mode_record):
			case RECORD_NEW:
			case RECORD_NEW_MODIFY:
				$sphere->row['name'] = filter_input(INPUT_POST,'name',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$sphere->row['pool'] = filter_input(INPUT_POST,'pool',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$sphere->row['casesensitivity'] = filter_input(INPUT_POST,'casesensitivity',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$sphere->row['encryption'] = filter_input(INPUT_POST,'encryption',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['encryption']]]);
				$sphere->row['keyformat'] = filter_input(INPUT_POST,'keyformat',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => $sphere->row_default['keyformat']]]);
				$sphere->row['keylocation'] = $sphere->row_default['keylocation'];
//				the key is never part of the configuration, it is kept apart until the dataset is created
				$key_secret = filter_input(INPUT_POST,'keysecret',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				$key_secret_confirm = filter_input(INPUT_POST,'keysecret_confirm',FILTER_UNSAFE_RAW,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => '']]);
				break;
			case RECORD_MODIFY:
				$sphere->row['name'] = $sphere->grid[$sphere->row_id]['name'];
				$sphere->row['pool'] = $sphere->grid[$sphere->row_id]['pool'][0];
				$sphere->row['encryption'] = $sphere->grid[$sphere->row_id]['encryption'] ?? $sphere->row_default['encryption'];
				$sphere->row['keyformat'] = $sphere->grid[$sphere->row_id]['keyformat'] ?? $sphere->row_default['keyformat'];
				$sphere->row['keylocation'] = $sphere->grid[$sphere->row_id]['keylocation'] ?? $sphere->row_default['keylocation'];
				break;
		endswitch;
//		Input validation
		$reqdfields = ['pool','name'];
		$reqdfieldsn = [gtext('Pool'),gtext('Name')];
		$reqdfieldst = ['string','string'];
		do_input_validation($sphere->row,$reqdfields,$reqdfieldsn,$input_errors);
		do_input_validation_type($sphere->row,$reqdfields,$reqdfieldsn,$reqdfieldst,$input_errors);
		if($prerequisites_ok && empty($input_errors)): // check for a valid name with format name[/name], blanks are excluded.
			if(zfs_is_valid_dataset_name($sphere->row['name']) === false):
				$input_errors[] = sprintf(gtext("The attribute '%s' contains invalid characters."),gtext('Name'));
			endif;
		endif;
//		1. RECORD_MODIFY: throw error if posted pool is different from configured pool.
//		2. RECORD_NEW: posted pool/name must not exist in configuration or live.
//		3. RECORD_NEW_MODIFY: if posted pool/name is different from configured pool/name: posted pool/name must not exist in configuration or live.
//		4. RECORD_MODIFY: if posted name is different from configured name: pool/posted name must not exist in configuration or live.
//
//		1.
		if($prerequisites_ok && empty($input_errors)):
			if($isrecordmodify && (strcmp($sphere->grid[$sphere->row_id]['pool'][0],$sphere->row['pool']) !== 0)):
				$input_errors[] = gtext('Pool name cannot be modified.');
			endif;
		endif;
//		2., 3., 4.
		if ($prerequisites_ok && empty($input_errors)):
			$poolslashname = escapeshellarg(sprintf('%s/%s',$sphere->row['pool'],$sphere->row['name'])); // create quoted full dataset name
			if($isrecordnew || (!$isrecordnew && (strcmp(escapeshellarg(sprintf('%s/%s',$sphere->grid[$sphere->row_id]['pool'][0],$sphere->grid[$sphere->row_id]['name'])),$poolslashname) !== 0))):
//				throw error when pool/name already exists in live
				if(empty($input_errors)):
					$cmd = sprintf("zfs get -H -o value type %s 2>&1",$poolslashname);
					unset($retdat);
					unset($retval);
					mwexec2($cmd,$retdat,$retval);
					switch($retval):
						case 1: // An error occured. => zfs dataset doesn't exist
							break;
						case 0: // Successful completion. => zfs dataset found
							$input_errors[] = sprintf(gtext('%s already exists as a %s.'),$poolslashname,$retdat[0]);
							break;
						case 2: // Invalid command line options were specified.
							$input_errors[] = gtext('Failed to execute command zfs.');
							break;
					endswitch;
				endif;
//				throw error when pool/name exists in configuration file, zfs->volumes->volume[]
				if(empty($input_errors)):
					foreach($a_volume as $r_volume):
						if (strcmp(escapeshellarg(sprintf('%s/%s',$r_volume['pool'][0],$r_volume['name'])),$poolslashname) === 0):
							$input_errors[] = sprintf(gtext('%s is already configured as a volume.'),$poolslashname);
							break;
						endif;
					endforeach;
				endif;
//				throw error when  pool/name exists in configuration file, zfs->datasets->dataset[]
				if(empty($input_errors)):
					foreach($sphere->grid as $r_dataset):
						if(strcmp(escapeshellarg(sprintf('%s/%s',$r_dataset['pool'][0],$r_dataset['name'])),$poolslashname) === 0):
							$input_errors[] = sprintf(gtext('%s is already configured as a filesystem.'),$poolslashname);
							break;
						endif;
					endforeach;
				endif;
			endif;
		endif;
//		encryption: only when a dataset is created, ZFS cannot change it afterwards
		if($prerequisites_ok && empty($input_errors) && $isrecordnewornewmodify):
			if(!array_key_exists($sphere->row['encryption'],$l_encryption)):
				$input_errors[] = sprintf(gtext("The attribute '%s' contains invalid characters."),gtext('Encryption'));
			elseif($sphere->row['encryption'] !== 'off'):
				if(!array_key_exists($sphere->row['keyformat'],$l_keyformat_input)):
					$input_errors[] = sprintf(gtext("The attribute '%s' contains invalid characters."),$t_keyformat);
				elseif(!zfs_pool_has_encryption_feature($sphere->row['pool'])):
					$input_errors[] = sprintf(gtext("The pool '%s' cannot create encrypted datasets. Activate the encryption feature in Disks > ZFS > Pools > Tools first."),$sphere->row['pool']);
				else:
					$key_pending = zfs_dataset_key_exists($sphere->row[$sphere->get_row_identifier()]);
					if($key_secret === '' && $key_secret_confirm === '' && $isrecordnewmodify && $key_pending):
//						nothing typed, keep the key which was entered before
					elseif($key_secret !== $key_secret_confirm):
						$input_errors[] = gtext('The key and its confirmation do not match.');
					else:
						$input_errors = array_merge($input_errors,zfs_dataset_key_validate($sphere->row['keyformat'],$key_secret));
					endif;
				endif;
			endif;
		endif;
		if($prerequisites_ok && empty($input_errors)):
//			convert listtags to arrays
			$helpinghand = $sphere->row['pool'];
			$sphere->row['pool'] = [$helpinghand];
			$helpinghand = $sphere->row['accessrestrictions']['group'];
			$sphere->row['accessrestrictions']['group'] = [$helpinghand];
			if($isrecordnewornewmodify):
				if($sphere->row['encryption'] === 'off'):
					unset($sphere->row['keyformat'],$sphere->row['keylocation']);
					zfs_dataset_key_discard($sphere->row[$sphere->get_row_identifier()]);
				elseif($key_secret !== ''):
					if(!zfs_dataset_key_store($sphere->row[$sphere->get_row_identifier()],$key_secret)):
						$input_errors[] = gtext('Failed to store the key temporarily.');
					endif;
				endif;
			elseif($sphere->row['encryption'] === 'off'):
				unset($sphere->row['keyformat'],$sphere->row['keylocation']);
			endif;
		endif;
		if($prerequisites_ok && empty($input_errors)):
			if($isrecordnew):
				$sphere->grid[] = $sphere->row;
				updatenotify_set($sphere->get_notifier(),UPDATENOTIFY_MODE_NEW,$sphere->row[$sphere->get_row_identifier()]);
			else:
				$sphere->grid[$sphere->row_id] = $sphere->row;
//				avoid unnecessary notifications, avoid mode modify if mode new already exists
				if(UPDATENOTIFY_MODE_UNKNOWN == $mode_updatenotify):
					updatenotify_set($sphere->get_notifier(),UPDATENOTIFY_MODE_MODIFIED,$sphere->row[$sphere->get_row_identifier()]);
				endif;
			endif;
			write_config();
			header($sphere->get_parent()->get_location());
			exit;
		endif;
		break;
endswitch;
$a_poollist = zfs_get_pool_list();
$l_poollist = [];
$use_si = is_sidisksizevalues();
foreach($a_pool as $r_pool):
	if(array_key_exists($r_pool['name'],$a_poollist)):
		$r_poollist = $a_poollist[$r_pool['name']];
		$helpinghand = sprintf('%s: %s',$r_pool['name'],format_bytes($r_poollist['size'],2,false,$use_si));
		if(!empty($r_pool['desc'])):
			$helpinghand .= ' ' . $r_pool['desc'];
		endif;
		$l_poollist[$r_pool['name']] = $helpinghand;
	endif;
endforeach;
$l_compressionmode = [
	'on' => gettext('On'),
	'off' => gettext('Off'),
//	'zstd' => gettext('Z Standard'),
	'lz4' => 'LZ4',
	'lzjb' => 'LZJB',
	'gzip' => 'GZIP',
	'gzip-1' => 'GZIP-1',
	'gzip-2' => 'GZIP-2',
	'gzip-3' => 'GZIP-3',
	'gzip-4' => 'GZIP-4',
	'gzip-5' => 'GZIP-5',
	'gzip-6' => 'GZIP-6',
	'gzip-7' => 'GZIP-7',
	'gzip-8' => 'GZIP-8',
	'gzip-9' => 'GZIP-9',
	'zle' => 'ZLE'
];
$l_dedup = [
	'on' => gettext('On'),
	'off' => gettext('Off'),
	'verify' => gettext('Verify'),
	'sha256' => 'SHA256',
	'sha256,verify' => gettext('SHA256, Verify')
];
$l_sync = [
	'standard' => gettext('Standard'),
	'always' => gettext('Always'),
	'disabled' => gettext('Disabled')
];
$l_atime = [
	'on' => gettext('On'),
	'off' => gettext('Off')
];
$l_aclinherit = [
	'discard' => gettext('Discard - Do not inherit entries'),
	'noallow' => gettext('Noallow - Only inherit deny entries'),
	'restricted' => gettext('Restricted - Inherit all but "write ACL" and "change owner"'),
	'passthrough' => gettext('Passthrough - Inherit all entries'),
	'passthrough-x' => gettext('Passthrough-X - Inherit all but "execute" when not specified')
];
$l_aclmode = [
	'discard' => gettext('Discard - Discard ACL'),
	'groupmask' => gettext('Groupmask - Mask ACL with mode'),
	'passthrough' => gettext('Passthrough - Do not change ACL'),
	'restricted' => gettext('Restricted')
];
$l_casesensitivity = [
	'sensitive' => gettext('Sensitive'),
	'insensitive' => gettext('Insensitive'),
	'mixed' => gettext('Mixed')
];
$l_users = [];
foreach(system_get_user_list() as $r_key => $r_value):
	$l_users[$r_key] = $r_key;
endforeach;
$l_groups = [];
foreach(system_get_group_list() as $r_key => $r_value):
	$l_groups[$r_key] = $r_key;
endforeach;
//	Calculate value of access right checkboxes, contains a) 0 for not checked or b) the required bit mask value
$mode_access = [];
$helpinghand = octdec($sphere->row['accessrestrictions']['mode']);
for($i = 0; $i < 9; $i++):
	$mode_access[$i] = $helpinghand & (1 << $i);
endfor;
//	result of loading or unloading a key
$key_message = '';
if($clone_source !== null && ($clone_source['encryption'] ?? 'off') !== 'off' && ($sphere->row['encryption'] ?? 'off') !== 'off'):
	$clone_notice = htmlspecialchars(gettext('The settings were copied, with the encryption. Enter a new key: keys are never copied.'));
endif;
if(isset($_SESSION['zfs_dataset_key_result']) && is_array($_SESSION['zfs_dataset_key_result'])):
	[$key_success,$key_text] = $_SESSION['zfs_dataset_key_result'];
	unset($_SESSION['zfs_dataset_key_result']);
//	the messages are translated with gtext, which escapes them already: escape the rest only, like the output of zfs
	$key_text_html = htmlspecialchars((string)$key_text,ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML5,'UTF-8',false);
	if($key_success):
		$key_message = $key_text_html;
	else:
		$input_errors[] = $key_text_html;
	endif;
endif;
//	state of the key of an existing encrypted dataset
$key_state = null;
$show_change_key = false;
$autokey_active = false;
if($isrecordmodify && ($sphere->row['encryption'] !== 'off') && !empty($sphere->row['pool']) && !empty($sphere->row['name'])):
	$key_state = zfs_dataset_key_info(disks_zfs_dataset_edit_fq_name($sphere->row['pool'],$sphere->row['name']));
	$autokey_active = ($key_state !== null) && zfs_dataset_autokey_active(disks_zfs_dataset_edit_fq_name($sphere->row['pool'],$sphere->row['name']));
endif;
$pgtitle = [gtext('Disks'),gtext('ZFS'),gtext('Datasets'),gtext('Dataset'),$isrecordnew ? gtext('Add') : gtext('Edit')];
include 'fbegin.inc';
$sphere->doj();
$document = new document();
$document->
	add_area_tabnav()->
		push()->
		add_tabnav_upper()->
			ins_tabnav_record('disks_zfs_zpool.php',gettext('Pools'))->
			ins_tabnav_record('disks_zfs_dataset.php',gettext('Datasets'),gettext('Reload page'),true)->
			ins_tabnav_record('disks_zfs_volume.php',gettext('Volumes'))->
			ins_tabnav_record('disks_zfs_snapshot.php',gettext('Snapshots'))->
			ins_tabnav_record('disks_zfs_scheduler_snapshot_create.php',gettext('Scheduler'))->
			ins_tabnav_record('disks_zfs_config.php',gettext('Configuration'))->
			ins_tabnav_record('disks_zfs_settings.php',gettext('Settings'))->
		pop()->
		add_tabnav_lower()->
			ins_tabnav_record('disks_zfs_dataset.php',gettext('Dataset'),gettext('Reload page'),true)->
			ins_tabnav_record('disks_zfs_dataset_info.php',gettext('Information'));
$document->render();
?>
<form action="<?=$sphere->get_scriptname();?>" method="post" name="iform" id="iform" class="pagecontent"><div class="area_data_top"></div><div id="area_data_frame">
<?php
	if(!empty($errormsg)):
		print_error_box($errormsg);
	endif;
	if($key_message === ''):
		$key_message = $clone_notice;
	endif;
	if($key_message !== ''):
		print_info_box($key_message);
	endif;
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
	if(file_exists($d_sysrebootreqd_path)):
		print_info_box(get_std_save_message(0));
	endif;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gettext('Settings'));
?>
		</thead>
		<tbody>
<?php
			html_inputbox2('name',gettext('Name'),$sphere->row['name'],'',true,60,$isrecordmodify,false,128,gettext('Enter a name for this dataset'));
			if($isrecordmodify):
				html_inputbox2('pool',gettext('Pool'),$sphere->row['pool'],'',true,60,true);
			else:
				html_combobox2('pool',gettext('Pool'),$sphere->row['pool'],$l_poollist,'',true,$isrecordmodify);
			endif;
			html_combobox2('compression',gettext('Compression'),$sphere->row['compression'],$l_compressionmode,gettext("Controls the compression algorithm used for this dataset. 'LZ4' is now the recommended compression algorithm. Setting compression to 'On' uses the LZ4 compression algorithm if the feature flag lz4_compress is active, otherwise LZJB is used. You can specify the 'GZIP' level by using the value 'GZIP-N', where N is an integer from 1 (fastest) to 9 (best compression ratio). Currently, 'GZIP' is equivalent to 'GZIP-6'."),true);
			$helpinghand = '<div>' . gettext('Controls the dedup method.') . '</div>'
				. '<div><b>'
				. '<font color="red">' . gettext('WARNING') . '</font>' . ': '
				. '<a href="https://www.xigmanas.com/wiki/doku.php?id=documentation:setup_and_user_guide:disks_zfs_datasets_dataset" target="_blank" rel="noreferrer">'
				. gettext('See ZFS datasets & deduplication wiki article BEFORE using this feature.')
				. '</a>'
				. '</b></div>';
			html_combobox2('dedup',gettext('Dedup'),$sphere->row['dedup'],$l_dedup,$helpinghand,true);
			html_radiobox2('sync',gettext('Sync'),$sphere->row['sync'],$l_sync,gettext('Controls the behavior of synchronous requests.'),true);
			html_combobox2('atime',gettext('Access Time (atime)'),$sphere->row['atime'],$l_atime,gettext('Controls whether the access time for files is updated when they are read. Turning this Off avoids producing write traffic when reading files and can result in significant performance gains.'),true);
			html_radiobox2('aclinherit',gettext('ACL inherit'),$sphere->row['aclinherit'],$l_aclinherit,gettext('This attribute determines the behavior of Access Control List inheritance.'),true);
			html_radiobox2('aclmode',gettext('ACL mode'),$sphere->row['aclmode'],$l_aclmode,gettext('This attribute controls the ACL behavior when a file is created or whenever the mode of a file or a directory is modified.'),true);
			if($isrecordnewornewmodify):
				html_radiobox2('casesensitivity',gettext('Case Sensitivity'),$sphere->row['casesensitivity'],$l_casesensitivity,gettext('This property indicates whether the file name matching algorithm used by the file system should be casesensitive, caseinsensitive, or allow a combination of both styles of matching'),false);
			endif;
			html_checkbox2('canmount',gettext('Canmount'),!empty($sphere->row['canmount']),gettext('If this property is disabled, the file system cannot be mounted.'),'',false);
			html_checkbox2('readonly',gettext('Readonly'),!empty($sphere->row['readonly']),gettext('Controls whether this dataset can be modified.'),'',false);
			html_checkbox2('xattr',gettext('Extended attributes'),!empty($sphere->row['xattr']),gettext('Enable extended attributes for this file system.'),'',false);
			html_checkbox2('snapdir',gettext('Snapshot Visibility'),!empty($sphere->row['snapdir']),gettext('If this property is enabled, the snapshots are displayed into .zfs directory.'),'',false);
			html_inputbox2('reservation',gettext('Reservation'),$sphere->row['reservation'],gettext("The minimum amount of space guaranteed to a dataset (usually empty). To specify the size use the following human-readable suffixes (for example, 'k', 'KB', 'M', 'Gb', etc.)."),false,10);
			html_inputbox2('quota',gettext('Quota'),$sphere->row['quota'],gettext("Limits the amount of space a dataset and its descendants can consume. This property enforces a hard limit on the amount of space used. This includes all space consumed by descendants, including file systems and snapshots. To specify the size use the following human-readable suffixes (for example, 'k', 'KB', 'M', 'Gb', etc.)."),false,10);
			html_inputbox2('desc',gettext('Description'),$sphere->row['desc'],gettext('You may enter a description here for your reference.'),false,40,false,false,40,gettext('Enter a description'));
?>
		</tbody>
	</table>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gettext('Encryption'));
?>
		</thead>
		<tbody>
<?php
			if($isrecordnewornewmodify):
				html_combobox2('encryption',gettext('Encryption'),$sphere->row['encryption'],$l_encryption,gettext('Encryption can only be chosen when the dataset is created. It cannot be changed afterwards. The pool needs the encryption feature, which can be activated in Disks > ZFS > Pools > Tools.'),true,false,'encryption_change()');
				$helpinghand = '<div>' . gettext('Format of the key. A passphrase needs 8 to 512 characters.') . '</div>'
					. '<div>' . gettext('8 characters is the minimum. 12 or more, or several unrelated words, are much safer. A random hex key is the safest.') . '</div>'
					. '<div>' . gettext('A hex key has exactly 64 characters, only the digits 0-9 and the letters a-f, for example:') . ' <code>0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef</code></div>'
					. '<div>' . gettext('Do not use the example. To get a random hex key, run this command in a shell:') . ' <code>openssl rand -hex 32</code></div>';
				html_radiobox2('keyformat',$t_keyformat,$sphere->row['keyformat'],$l_keyformat_input,$helpinghand,true);
				$helpinghand = disks_zfs_dataset_edit_https_warning()
					. '<div>' . gettext('The key is not stored in the configuration. Keep it safe: without it the data cannot be recovered.') . '</div>';
				if($isrecordnewmodify && zfs_dataset_key_exists($sphere->row[$sphere->get_row_identifier()])):
					$helpinghand .= '<div>' . gettext('A key was already entered. Leave both fields empty to keep it.') . '</div>';
				endif;
				$helpinghand .= disks_zfs_dataset_edit_keygen_button();
				html_passwordconfbox2('keysecret','keysecret_confirm',gettext('Key'),'','',$helpinghand,false,40,false,gettext('Key'),gettext('Confirm key'));
			else:
				$helpinghand = $l_encryption[$sphere->row['encryption']] ?? $sphere->row['encryption'];
				html_text2('encryption_info',gettext('Encryption'),$helpinghand);
				if($sphere->row['encryption'] !== 'off'):
					$helpinghand = $l_keyformat[$sphere->row['keyformat']] ?? $sphere->row['keyformat'];
					html_text2('keyformat_info',$t_keyformat,$helpinghand);
				endif;
				if($key_state !== null):
					if($key_state['encryptionroot'] !== disks_zfs_dataset_edit_fq_name($sphere->row['pool'],$sphere->row['name'])):
						html_text2('keystate',gettext('Key'),sprintf(gettext("The key of this dataset is managed by '%s'."),$key_state['encryptionroot']));
					elseif($key_state['keystatus'] === 'available'):
						$helpinghand = '<div><b><font color="green">' . gettext('Unlocked') . '</font></b>: ' . gettext('The data can be used.') . '</div>'
							. '<div>' . disks_zfs_dataset_edit_confirm_button('unloadkey',gettext('Lock'),gettext('The dataset will be unmounted and locked. Continue?')) . '</div>'
							. '<div>' . gettext('Lock unmounts the dataset and removes its key from memory. Shares and services cannot use the data until you unlock it again.') . '</div>'
							. '<div>' . gettext('It does not delete anything. If the dataset is in use it is not locked.') . '</div>';
						html_text2('keystate',gettext('Key'),$helpinghand);
						disks_zfs_dataset_edit_autokey_rows($autokey_active);
						disks_zfs_dataset_edit_changekey_rows($sphere->row['keyformat'],$l_keyformat_input,$t_keyformat);
						$show_change_key = true;
					else:
						$helpinghand = '<div><b><font color="red">' . gettext('Locked') . '</font></b>: ' . gettext('The data cannot be used until the dataset is unlocked.') . '</div>';
						html_text2('keystate',gettext('Key'),$helpinghand);
						html_passwordbox2('loadkey_secret',gettext('Enter the key'),'',gettext('The passphrase or the hex key. It is not stored.'),false,40);
						if(!$autokey_active):
							html_checkbox2('loadkey_store',gettext('At boot'),false,gettext('Also unlock this dataset automatically at boot.'),disks_zfs_dataset_edit_autokey_warning(),false);
						endif;
						html_text2('keyload',gettext('Unlock'),'<button type="submit" name="submit" value="loadkey" id="button_loadkey" class="formbtn">' . htmlspecialchars(gettext('Unlock')) . '</button>'
							. '<div>' . gettext('Unlock loads the key and mounts the dataset. After a reboot the dataset is locked again, unless it is unlocked at boot.') . '</div>');
						disks_zfs_dataset_edit_autokey_rows($autokey_active,false);
					endif;
				endif;
			endif;
?>
		</tbody>
	</table>
<?php
	if($isrecordnewornewmodify || $show_change_key):
?>
	<script>
	function encryption_change() {
		var cipher = document.getElementById('encryption');
		var off = (cipher !== null && cipher.value === 'off');
		var names = ['keyformat','keysecret','keysecret_confirm'];
		for (var i = 0; i < names.length; i++) {
			var list = document.getElementsByName(names[i]);
			for (var j = 0; j < list.length; j++) { list[j].disabled = off; }
		}
		document.getElementById('keygen').disabled = off;
		key_match_update();
		key_strength_update();
	}
	function key_match_update() {
		var key = document.getElementsByName('keysecret')[0];
		var confirm_field = document.getElementsByName('keysecret_confirm')[0];
		var icon = document.getElementById('keymatch_icon');
		var message = document.getElementById('keymatch_msg');
		var typed = !confirm_field.disabled && confirm_field.value !== '';
		var same = typed && (key.value === confirm_field.value);
		var text = same ? <?=json_encode(gettext('The keys match.'));?> : <?=json_encode(gettext('The key and its confirmation do not match.'));?>;
		icon.src = same ? 'images/fm_img/smallicons/accept.png' : 'images/fm_img/smallicons/cross.png';
		icon.alt = text;
		icon.title = text;
		icon.style.display = typed ? 'inline' : 'none';
		message.textContent = (typed && !same) ? text : '';
	}
	function key_strength_update() {
		var key = document.getElementsByName('keysecret')[0];
		var hint = document.getElementById('keystrength_msg');
		var hex = false;
		var formats = document.getElementsByName('keyformat');
		for (var i = 0; i < formats.length; i++) { if (formats[i].checked) { hex = (formats[i].value === 'hex'); } }
		var text = '';
		var color = 'red';
		if (!key.disabled && key.value !== '') {
			if (hex) {
				if (!/^[0-9a-fA-F]{64}$/.test(key.value)) { text = <?=json_encode(gettext('A hex key needs exactly 64 characters, only 0-9 and a-f.'));?>; }
			} else if (key.value.length < 8) {
				text = <?=json_encode(gettext('Too short: a passphrase needs at least 8 characters.'));?>;
			} else if (key.value.length < 12) {
				text = <?=json_encode(gettext('Short: 12 or more characters are safer.'));?>;
				color = 'darkorange';
			}
		}
		hint.style.color = color;
		hint.textContent = text;
	}
	function key_match_init() {
		var key = document.getElementsByName('keysecret')[0];
		var confirm_field = document.getElementsByName('keysecret_confirm')[0];
		var indicator = document.createElement('span');
		indicator.style.marginLeft = '6px';
		var icon = document.createElement('img');
		icon.id = 'keymatch_icon';
		icon.src = 'images/fm_img/smallicons/accept.png';
		icon.alt = '';
		icon.style.display = 'none';
		icon.style.verticalAlign = 'middle';
		var message = document.createElement('span');
		message.id = 'keymatch_msg';
		message.style.color = 'red';
		indicator.appendChild(icon);
		indicator.appendChild(message);
		confirm_field.parentNode.insertBefore(indicator,confirm_field.nextSibling);
		var strength = document.createElement('div');
		strength.id = 'keystrength_msg';
		strength.style.fontWeight = 'bold';
		key.parentNode.insertBefore(strength,key.nextSibling);
		key.addEventListener('input',key_match_update);
		key.addEventListener('input',key_strength_update);
		confirm_field.addEventListener('input',key_match_update);
		var formats = document.getElementsByName('keyformat');
		for (var i = 0; i < formats.length; i++) { formats[i].addEventListener('click',key_strength_update); }
	}
	function generate_random_key() {
		var bytes = new Uint8Array(32);
		window.crypto.getRandomValues(bytes);
		var key = '';
		for (var i = 0; i < bytes.length; i++) { key += ('0' + bytes[i].toString(16)).slice(-2); }
		var fields = [document.getElementsByName('keysecret')[0],document.getElementsByName('keysecret_confirm')[0]];
		for (var j = 0; j < fields.length; j++) { fields[j].type = 'password'; fields[j].value = key; }
		key_match_update();
		var formats = document.getElementsByName('keyformat');
		for (var k = 0; k < formats.length; k++) { formats[k].checked = (formats[k].value === 'hex'); }
		key_strength_update();
		copy_to_clipboard(key,function(copied) {
			var message = document.getElementById('keygen_msg');
			message.style.color = 'red';
			message.style.fontWeight = 'bold';
			if (copied) {
				message.textContent = <?=json_encode(gettext('Key copied. Paste it into a safe place before you save.'));?>;
			} else {
//				the key could not be copied and would be lost, show it as a last resort
				for (var m = 0; m < fields.length; m++) { fields[m].type = 'text'; }
				message.textContent = <?=json_encode(gettext('The key could not be copied. Copy it from the fields now and keep it in a safe place.'));?>;
			}
		});
	}
	function copy_to_clipboard(text,done) {
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(function() { done(true); },function() { done(copy_with_selection(text)); });
		} else {
			done(copy_with_selection(text));
		}
	}
	function copy_with_selection(text) {
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly','');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		var copied = false;
		try { copied = document.execCommand('copy'); } catch (e) { copied = false; }
		document.body.removeChild(area);
		return copied;
	}
//	Enter in a field of the new key must not press the first button of the page, which unloads the key
	function change_key_enter() {
		var button = document.getElementById('button_changekey');
		if (button === null) { return; }
		var names = ['keysecret','keysecret_confirm'];
		for (var i = 0; i < names.length; i++) {
			document.getElementsByName(names[i])[0].addEventListener('keydown',function(event) {
				if (event.key === 'Enter') { event.preventDefault(); button.click(); }
			});
		}
	}
	key_match_init();
	encryption_change();
	change_key_enter();
	</script>
<?php
	endif;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gettext('Access Restrictions'));
?>
		</thead>
		<tbody>
<?php
			html_combobox2('owner',gettext('Owner'),$sphere->row['accessrestrictions']['owner'],$l_users,'',false);
			html_combobox2('group',gettext('Group'),$sphere->row['accessrestrictions']['group'],$l_groups,'',false);
?>
			<tr>
				<td class="celltag"><?=gtext('Mode');?></td>
				<td class="celldata">
					<table class="area_data_selection">
						<colgroup>
							<col style="width:25%">
							<col style="width:25%">
							<col style="width:25%">
							<col style="width:25%">
						</colgroup>
						<thead>
							<tr>
								<td class="lhell"><?=gtext('Who');?></td>
								<td class="lhelc"><?=gtext('Read');?></td>
								<td class="lhelc"><?=gtext('Write');?></td>
								<td class="lhebc"><?=gtext('Execute');?></td>
							</tr>
						</thead>
						<tbody>
							<tr>
								<td class="lcell"><?=gtext('Owner');?>&nbsp;</td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="owner_r" value="256" <?php if ($mode_access[8] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="owner_w" value="128" <?php if ($mode_access[7] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcebc"><input type="checkbox" name="mode_access[]" id="owner_x" value= "64" <?php if ($mode_access[6] > 0) echo 'checked="checked"';?>/></td>
							</tr>
							<tr>
								<td class="lcell"><?=gtext('Group');?>&nbsp;</td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="group_r" value= "32" <?php if ($mode_access[5] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="group_w" value= "16" <?php if ($mode_access[4] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcebc"><input type="checkbox" name="mode_access[]" id="group_x" value=  "8" <?php if ($mode_access[3] > 0) echo 'checked="checked"';?>/></td>
							</tr>
							<tr>
								<td class="lcell"><?=gtext('Others');?>&nbsp;</td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="other_r" value=  "4" <?php if ($mode_access[2] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcelc"><input type="checkbox" name="mode_access[]" id="other_w" value=  "2" <?php if ($mode_access[1] > 0) echo 'checked="checked"';?>/></td>
								<td class="lcebc"><input type="checkbox" name="mode_access[]" id="other_x" value=  "1" <?php if ($mode_access[0] > 0) echo 'checked="checked"';?>/></td>
							</tr>
						</tbody>
					</table>
				</td>
			</tr>
		</tbody>
	</table>
	<div id="submit">
<?php
		echo $sphere->html_button('save',$isrecordnew ? gettext('Add') : gettext('Save'));
		if($prerequisites_ok && empty($input_errors) && !$isrecordnew):
			echo $sphere->html_button('clone',gettext('Clone Configuration'));
		endif;
		echo $sphere->html_button('cancel',gettext('Cancel'));
?>
		<input name="<?=$sphere->get_row_identifier();?>" type="hidden" value="<?=$sphere->row[$sphere->get_row_identifier()];?>"/>
	</div>
<?php
	include 'formend.inc';
?>
</div><div class="area_data_pot"></div></form>
<?php
include 'fend.inc';
