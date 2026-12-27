<?php
/*
	zfs.inc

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
require_once 'config.inc';
require_once 'util.inc';
require_once 'properties_zfs_dataset.php';

use common\arr;
use	common\uuid;

/**
 *	Get list of available zpools
 *	@return array An array containg the requested informations:
 *	@code
 *	[poolname] => array(
 *		[name] => pool
 *		[size] => 4.66G
 *		[alloc]
 *		[free]
 *		[expandsz]
 *		[frag] => 0%
 *		[cap] => 0%
 *		[dedup] => 1.00x
 *		[health] => ONLINE
 *		[altroot] => -)
 *		[used] => 112K
 *		[avail] => 4.66G
 *	@endcode
 */
function zfs_get_pool_list() {
	$sphere = [];
	$a_zpool = cli_zpool_info('','name,size,alloc,free,expandsz,frag,cap,dedup,health,altroot,guid');
	if(!empty($a_zpool)):
		foreach($a_zpool as $r_pool):
//			map names of zpool list -o options to local options
			$pool_name = $r_pool['name'];
			$row = [];
			$row['name'] = $pool_name;
			$row['size'] = is_numeric($r_pool['size']) ? $r_pool['size'] : 0;
			$row['alloc'] = is_numeric($r_pool['alloc']) ? $r_pool['alloc'] : 0;
			$row['free'] = $row['size'] - $row['alloc'];
			$row['expandsz'] = $r_pool['expandsz'];
			$row['frag'] = $r_pool['frag'];
			$row['cap'] = $row['size'] > 0 ? $row['alloc'] / $row['size'] * 100 : 0;
			$row['dedup'] = $r_pool['dedup'];
			$row['health'] = $r_pool['health'];
			$row['altroot'] = $r_pool['altroot'];
			$row['guid'] = $r_pool['guid'];
			$a_zfs = cli_zfs_info($pool_name,'used,avail');
			if(empty($a_zfs)):
				$row['used'] = -1;
				$row['avail'] = -1;
			else:
				foreach($a_zfs as $r_zfs):
//					there should be only one row
					$row['used'] = $r_zfs['used'];
					$row['avail'] = $r_zfs['avail'];
				endforeach;
			endif;
			$sphere[$pool_name] = $row;
		endforeach;
	endif;
	return $sphere;
}
/**
 *	Get zpool information from cli zpool command.
 *	If you don't specify zpool properties, the preset zpool properties will be returned.
 *	If you specify zpool properties, they must be separated with a comma.
 *	Property names returned are lowercase.
 *	The function returns an empty array on error or when the zpool is unknown to zfs.
 *	@param string $poolname The name of the pool or null.
 *	@param string $zpool_properties A comma separated list of zpool properties.
 *	@return array Array with zpool properties of all zpools or the given zpool.
 */
function cli_zpool_info(?string $poolname = null,string $zpool_properties = 'name,size,alloc,free,expandsz,frag,cap,dedup,health,altroot') {
//	initialize return value
	$a_return_result = [];
//	poolname must contain at least one printable character
	if(preg_match('/\S/',$poolname) !== 1):
		$poolname = null;
	endif;
//	get the property fields
	$a_property_name = explode(',',$zpool_properties);
//	does the 'all' property exist?
	if(array_search('all',$a_property_name) !== false):
//		reset $zpool_properties, they are included in 'all'
		$zpool_properties = 'all';
//		reset property fields, they will be re-initialized
		$a_property_name = [];
//		prepare cli command
		$a_cmd = ['zpool','list','-p','-o','all'];
//		if defined, add poolname
		if(isset($poolname)):
			$a_cmd[] = escapeshellarg($poolname);
		endif;
//		compile cli command
		$cmd = implode(' ',$a_cmd);
		mwexec2($cmd,$a_output,$exitcode);
//		we need the first row to collect the names of the properties
		if(($exitcode == 0) && (count($a_output) > 0)):
			$a_property_name = preg_split('/[\s]+/',trim($a_output[0]));
		endif;
		unset($a_cmd,$a_output,$cmd,$exitcode);
	endif;
	if(!empty($a_property_name)):
//		convert all property names to lowercase
		$a_property_name = array_map('strtolower',$a_property_name);
//		prepare cli command
		$a_cmd = ['zpool','list','-pH','-o',escapeshellarg($zpool_properties)];
//		if defined, add poolname
		if(isset($poolname)):
			$a_cmd[] = escapeshellarg($poolname);
		endif;
//		compile cli command
		$cmd = implode(' ',$a_cmd);
		mwexec2($cmd,$a_output,$exitcode);
//		at least 1 line must be returned
		if(($exitcode == 0) && (count($a_output) > 0)):
			$n_key = count($a_property_name);
			foreach($a_output as $a_row):
				$a_property_value = explode("\t",$a_row);
				if($n_key === count($a_property_value)):
//					merge key and value
					$a_return_result[] = array_combine($a_property_name,$a_property_value);
				endif;
			endforeach;
		endif;
		unset($a_cmd,$a_output,$cmd,$exitcode);
	endif;
	return $a_return_result;
}
/**
 *	Get zfs option information via cli
 *	If you don't specify options the preset options will be returned.
 *	If you specify options they must be separated with a comma. Whitespaces are ignored
 *	Option keys returned are lowercase.
 *	The function returns an empty array on error or when the zpool is unknown to zfs.
 *	@param string $name
 *	@param string $options
 *	@return array
 */
function cli_zfs_info($name = '',$options = '') {
	$a_return = [];
	$a_val = [];
	if(preg_match('/\S/',$name)):
		$name = ltrim($name);
		$cliname = escapeshellarg($name);
	else:
		$cliname = '';
	endif;
//	remove all whitespaces
	$clioptions = preg_replace('/\s/','',$options);
//	options must not be blank
	if(empty($options)):
		$options = 'name,used,avail,refer,mountpoint';
	endif;
//	get the key fields
	$a_key = explode(',',$clioptions);
//	has the all option been selected?
	if(array_search('all',$a_key) !== false):
//		reset other options, they are included in 'all'
		$clioptions = 'all';
		$a_key = [];
		$clicmd = sprintf('zfs list -o %s %s',$clioptions,$cliname);
		unset($a_line);
		mwexec2($clicmd,$a_line,$exitcode);
//		we need the first line to collect the header names
		if((0 == $exitcode) && (0 < count($a_line))):
			$a_key = preg_split('/[\s]+/',trim($a_line[0]));
		endif;
	endif;
	if(!empty($a_key)):
//		$a_key to lowercase
		$a_key = array_map('strtolower',$a_key);
		$clicmd = sprintf('zfs list -pH -o %s %s',$clioptions,$cliname);
		unset($a_line);
		mwexec2($clicmd,$a_line,$exitcode);
//		at least 1 line must be returned
		if((0 == $exitcode) && (0 < count($a_line))):
			foreach($a_line as $r_line):
				$a_val = explode("\t",$r_line);
				if(count($a_key) === count($a_val)):
					$a_return[] = array_combine($a_key,$a_val);
				endif;
			endforeach;
		endif;
	endif;
	return $a_return;
}
/**
 *	Configure, create and start a zpool.
 *	@global array $config
 *	@param string $uuid The UUID of the zpool.
 *	@return int Return 0 if successful, otherwise 1
 */
function zfs_zpool_configure(string $uuid) {
	global $config;

	$zpool_features = [
//		FreeBSD 8.4
//		FreeBSD 9.2
		'async_destroy',
		'empty_bpobj',
		'lz4_compress',
//		FreeBSD 9.3
		'multi_vdev_crash_dump',
		'spacemap_histogram',
		'enabled_txg',
		'hole_birth',
		'extensible_dataset',
		'bookmarks',
		'filesystem_limits',
//		FreeBSD 10.2
		'embedded_data',
		'large_blocks',
//		FreeBSD 11.0
		'sha512',
		'skein',
//		FreeBSD 11.2
		'zpool_checkpoint',
		'device_removal',
		'obsolete_counts',
//		FreeBSD 11.3
		'spacemap_v2'
//		FreeBSD 12
//		'large_dnode'
	];
	$zpool_properties = [
		'atime' => 'off',
		'compression' => 'lz4'
	];
	$pool_devices = [
		'stripe' => [],
		'mirror' => [],
		'raidz1' => [],
		'raidz2' => [],
		'raidz3' => [],
		'l2arc' => [],
		'log' => [],
		'log-mirror' => [],
		'spare' => []
	];
	$running_index = 0;
	$a_param = [];
	$sphere_grid = arr::make_branch($config,'zfs','pools','pool');
	$a_vdevices = arr::make_branch($config,'zfs','vdevices','vdevice');
//	get pool
	$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
	if($sphere_row_id === false):
		return 1;
	endif;
	$pool = $sphere_grid[$sphere_row_id];
	if(!is_array($pool)):
		return 1;
	endif;
//	get pool name
	if(!(isset($pool['name']) && preg_match('/\S/',$pool['name']))):
		return 1;
	endif;
	$pool_name = ltrim($pool['name']);
//	get mount point
	if(isset($pool['mountpoint']) && preg_match('/\S/',$pool['mountpoint'])):
//		alternative mountpoint
		$mountpoint = ltrim($pool['mountpoint']);
	else:
//		set default mountpoint
		$mountpoint = sprintf('/mnt/%s',$pool_name);
	endif;
//	compose command
	$a_param[] = 'zpool';
	$a_param[] = 'create';
//	add force parameter if set
	if(isset($pool['force'])):
		$a_param[] = '-f';
	endif;
//	do not enable all available features
	$a_param[] = '-d';
//	enable selected feature flags
	foreach($zpool_features as $zpool_feature):
		$a_param[] = sprintf('-o feature@%s=enabled',$zpool_feature);
	endforeach;
//	set selected properties on the pool filesystem
	foreach($zpool_properties as $zpool_property => $zpool_value):
		$a_param[] = sprintf('-O %s=%s',$zpool_property,$zpool_value);
	endforeach;
	$a_param[] = '-m';
	$a_param[] = escapeshellarg($mountpoint);
//	add root parameter if set
	if(isset($pool['root']) && preg_match('/\S/',$pool['root'])):
		$a_param[] = '-R';
		$a_param[] = escapeshellarg($pool['root']);
	endif;
//	add pool name
	$a_param[] = escapeshellarg($pool_name);
//	add pool vdevs
	foreach($pool['vdevice'] as $vdevicev):
		$index = arr::search_ex($vdevicev,$a_vdevices,'name');
		if($index === false):
			return 1;
		endif;
		$vdevice = $a_vdevices[$index];
		if(array_key_exists('device',$vdevice) && is_array($vdevice['device']) && (count($vdevice['device']) > 0)):
			switch($vdevice['type']):
				case 'stripe':
				case 'disk':
				case 'file':
//					we can have many data devices, collect them in a single row
					$referer = 'stripe';
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][] = escapeshellarg($device_name);
					endforeach;
					break;
				case 'mirror':
				case 'raidz1':
				case 'raidz2':
				case 'raidz3':
//					we can have many vdevs, collect them in separate rows
					$referer = $vdevice['type'];
					$pool_devices[$referer][$running_index] = [];
					$pool_devices[$referer][$running_index][] = $referer;
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][$running_index][] = escapeshellarg($device_name);
					endforeach;
					$running_index++;
					break;
				case 'cache':
//					we can have many cache devices, collect them in a single row
					$referer = 'l2arc';
					if(count($pool_devices[$referer]) === 0):
						$pool_devices[$referer][] = 'cache';
					endif;
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][] = escapeshellarg($device_name);
					endforeach;
					break;
				case 'log':
//					only one log or log-mirror vdev definition allowed
					$referer = 'log';
					if(count($pool_devices['log-mirror']) !== 0):
						return 1;
					endif;
					if(count($pool_devices[$referer]) !== 0):
						return 1;
					endif;
					$pool_devices[$referer][] = 'log';
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][] = escapeshellarg($device_name);
					endforeach;
					break;
				case 'log-mirror':
//					only one log or log-mirror vdev definition allowed
					$referer = 'log-mirror';
					if(count($pool_devices['log']) !== 0):
						return 1;
					endif;
					if(count($pool_devices[$referer]) !== 0):
						return 1;
					endif;
					$pool_devices[$referer][] = 'log';
					$pool_devices[$referer][] = 'mirror';
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][] = escapeshellarg($device_name);
					endforeach;
					break;
				case 'spare':
//					we can have many spare devices, collect them in a single row
					$referer = 'spare';
					if(count($pool_devices[$referer]) === 0):
						$pool_devices[$referer][] = 'spare';
					endif;
					foreach($vdevice['device'] as $device_name):
						$pool_devices[$referer][] = escapeshellarg($device_name);
					endforeach;
					break;
				default:
					return 1;
					break;
			endswitch;
		endif;
	endforeach;
//	calculate parameter groups, stripe must be in first place
	foreach(['stripe','mirror','raidz1','raidz2','raidz3','log','log-mirror','l2arc','spare'] as $referer):
		if(count($pool_devices[$referer]) > 0):
			switch($referer):
				case 'mirror':
				case 'raidz1':
				case 'raidz2':
				case 'raidz3':
					foreach($pool_devices[$referer] as $row):
						$a_param[] = implode(' ',$row);
					endforeach;
					break;
				case 'stripe':
				case 'log':
				case 'log-mirror':
				case 'l2arc':
				case 'spare':
					$a_param[] = implode(' ',$pool_devices[$referer]);
					break;
			endswitch;
		endif;
	endforeach;
	$cmd = implode(' ',$a_param);
//	execute command
	write_log($cmd);
	$result = mwexec($cmd,true);
	if(0 != $result):
		return 1;
	endif;
//	modify access restrictions.
	@chmod($mountpoint,octdec(777));
	return 0;
}
/**
 *	Destroy a zpool by uuid.
 *	@global array $config System configuration
 *	@param string $uuid The UUID of the zpool.
 *	@return int Returns 0 if successful, otherwise 1
 */
function zfs_zpool_destroy(string $uuid) {
	global $config;

	$result = 1;
	if(uuid::is_v4($uuid)):
		$sphere_grid = arr::make_branch($config,'zfs','pools','pool');
		$a_vdevices = arr::make_branch($config,'zfs','vdevices','vdevice');
//		get pool configuration
		$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
		if($sphere_row_id !== false):
			$sphere_row = $sphere_grid[$sphere_row_id];
			if(is_array($sphere_row)):
//				get pool name and mountpoint
				$pool_filter = [
					'name' => ['filter' => FILTER_VALIDATE_REGEXP,'flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => '/\S/']],
					'mountpoint' => ['filter' => FILTER_VALIDATE_REGEXP,'flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => '/\S/']]
				];
				$pool_filtered = filter_var_array($sphere_row,$pool_filter,true);
				if(!is_null($pool_filtered['name'])):
					$pool_name = ltrim($pool_filtered['name']);
//					get mount point
					if(is_null($pool_filtered['mountpoint'])):
						$mountpoint = sprintf('/mnt/%s',$pool_name);
					else:
						$mountpoint = ltrim($pool_filtered['mountpoint']);
					endif;
//					try to unmount first
//					...
//					destroy pool
					$cmd_zpool = sprintf('zpool destroy %s',escapeshellarg($pool_name));
					write_log($cmd_zpool);
					$result = mwexec($cmd_zpool,true);
//					remove mount moint
					@rmdir($mountpoint);
					if($result == 0):
//					destroy gnop devices
						arr::make_branch($sphere_row,'vdevice');
						foreach($sphere_row['vdevice'] as $vdevice_name):
							$a_vdevices_row_key = arr::search_ex($vdevice_name,$a_vdevices,'name');
							if($a_vdevices_row_key !== false):
								$a_vdevice = $a_vdevices[$a_vdevices_row_key];
								if(isset($a_vdevice['aft4k'])):
									arr::make_branch($a_vdevice,'device');
									foreach($a_vdevice['device'] as $device_name):
										$device_name_nop = sprintf('%s.nop',$device_name);
										$cmd_gnop = sprintf('gnop destroy %s',escapeshellarg($device_name_nop));
										write_log($cmd_gnop);
										$result = mwexec($cmd_gnop,true);
									endforeach;
								endif;
							endif;
						endforeach;
//					else:
//						zpool destroy command returned an error
					endif;
//				else:
//					pool name invalid or does not exist in pool configuration record
				endif;
//			else:
//				pool configuration record error
			endif;
//		else:
//			uuid not found
		endif;
//	else:
//		invalid uuid format
	endif;
	return $result;
}
/**
 *	Update properties of a zpool.
 *	@global array $config
 *	@param string $uuid The UUID of the zpool to be updated.
 *	@return int Returns 0 if successful, otherwise 1.
 */
function zfs_zpool_properties(string $uuid) {
	global $config;

	$result = 1;
	$supported_properties = [
		'mountpoint'
	];
	if(uuid::is_v4($uuid)):
		$sphere_grid = arr::make_branch($config,'zfs','pools','pool');
		$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
		if($sphere_row_id !== false):
			$sphere_row = $sphere_grid[$sphere_row_id];
			if(is_array($sphere_row)):
//				get pool name and mountpoint
				$pool_filter = [
					'name' => ['filter' => FILTER_VALIDATE_REGEXP,'flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => '/\S/']],
					'mountpoint' => ['filter' => FILTER_VALIDATE_REGEXP,'flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => '/\S/']]
				];
				$pool_filtered = filter_var_array($sphere_row,$pool_filter,true);
				if(!is_null($pool_filtered['name'])):
					$result = 0;
					$pool_name = ltrim($pool_filtered['name']);
//					get mount point
					if(is_null($pool_filtered['mountpoint'])):
						$mountpoint = sprintf('/mnt/%s',$pool_name);
					else:
						$mountpoint = ltrim($pool_filtered['mountpoint']);
					endif;
//					unmount pools
					$cmd = 'zfs umount -a';
					write_log($cmd);
					$result |= mwexec($cmd,true);
//					update zpool properties
					foreach($supported_properties as $property):
						$param = '';
						switch($property):
							case 'mountpoint':
								$param = sprintf('mountpoint=%s',escapeshellarg($mountpoint));
								break;
						endswitch;
//						update zpool property
						if(!empty($param)):
							$cmd = sprintf('zfs set %s %s',$param,escapeshellarg($pool_name));
							write_log($cmd);
							$result |= mwexec($cmd,true);
						endif;
					endforeach;
//					remount pools
					$cmd = 'zfs mount -a';
					write_log($cmd);
					$result |= mwexec($cmd,true);
//				else:
//					pool name invalid or does not exist in pool configuration record
				endif;
//			else:
//				pool configuration record error
			endif;
//		else:
//			uuid not found
		endif;
//	else:
//		invalid uuid format
	endif;
	return $result;
}
/**
 *	Wrapper to execute zpool commands.
 *	@param string $command Command to execute (e.g. upgrade).
 *	@param string $param The command parameter.
 *	@param bool $verbose Display command results or hide them.
 *	@param bool $stderr Redirect stderr to stdout to display error messages too.
 *	@param bool $out Catch command output
 *	@param array $output
 *	@return int Returns 0 if successful, 1 if error.
 */
function zfs_zpool_cmd(string $command,string $param,bool $verbose = false,bool $stderr = true,bool $out = false,array &$output = []) {
	$result = 1;
	$cmd = sprintf('zpool %s %s',$command,$param);
	write_log($cmd);
	if($verbose === true):
		if($stderr === true):
//			redirect error message to stdout
			$cmd .= ' 2>&1';
		endif;
		system($cmd,$result);
	else:
		if($out === true):
			mwexec2($cmd,$output,$result);
		else:
			$result = mwexec($cmd,true);
		endif;
	endif;
	return $result;
}
//	property of a dataset whose key is entered by the user
const ZFS_KEYLOCATION_PROMPT = 'keylocation=prompt';
/**
 *	Path of the file which keeps the key of a dataset that is not created yet.
 *	The key is never written to the configuration. It is kept in /var/run (memory
 *	disk, only readable by root) from the moment the dataset is saved in the
 *	WebGUI until the dataset is created or discarded.
 *	@param string $uuid UUID of the dataset.
 *	@return string Path of the key file.
 */
function zfs_dataset_key_path(string $uuid): string {
	return sprintf('/var/run/zfs_newkey_%s',preg_replace('/[^0-9a-fA-F-]/','',$uuid));
}
/**
 *	Store the key of a dataset that is not created yet.
 *	@param string $uuid UUID of the dataset.
 *	@param string $secret The passphrase or the hex key.
 *	@return bool True on success.
 */
function zfs_dataset_key_store(string $uuid,string $secret): bool {
	$path = zfs_dataset_key_path($uuid);
	$old_umask = umask(0077);
	$result = (@file_put_contents($path,$secret) === strlen($secret));
	umask($old_umask);
	if($result):
		$result = @chmod($path,0600);
	endif;
	if(!$result):
		zfs_dataset_key_discard($uuid);
	endif;
	return $result;
}
/**
 *	Check whether the key of a dataset that is not created yet was stored.
 *	@param string $uuid UUID of the dataset.
 *	@return bool
 */
function zfs_dataset_key_exists(string $uuid): bool {
	return is_file(zfs_dataset_key_path($uuid));
}
/**
 *	Delete the stored key of a dataset. The file is overwritten before it is removed.
 *	@param string $uuid UUID of the dataset.
 */
function zfs_dataset_key_discard(string $uuid): void {
	zfs_secure_delete(zfs_dataset_key_path($uuid));
}
/**
 *	Validate a key typed into the WebGUI.
 *	@param string $format 'passphrase' or 'hex'.
 *	@param string $secret The key.
 *	@return array List of error messages, empty when the key is acceptable.
 */
function zfs_dataset_key_validate(string $format,string $secret): array {
	$errors = [];
	switch($format):
		case 'passphrase':
			$length = strlen($secret);
			if($length < 8 || $length > 512):
				$errors[] = gtext('A passphrase needs 8 to 512 characters.');
			elseif(preg_match('/[\r\n\0]/',$secret) === 1):
				$errors[] = gtext('A passphrase must not contain line breaks.');
			endif;
			break;
		case 'hex':
			if(preg_match('/^[0-9a-fA-F]{64}$/',$secret) !== 1):
				$errors[] = gtext('A hex key needs exactly 64 hexadecimal characters.');
			endif;
			break;
		default:
			$errors[] = gtext('Unsupported key format.');
			break;
	endswitch;
	return $errors;
}
/**
 *	Check whether a pool can create encrypted datasets.
 *	@param string $pool Name of the pool.
 *	@return bool
 */
function zfs_pool_has_encryption_feature(string $pool): bool {
	$cmd = sprintf('zpool get -H -o value feature@encryption %s 2>&1',escapeshellarg($pool));
	unset($retdat);
	$retval = 1;
	mwexec2($cmd,$retdat,$retval);
	return ($retval === 0) && !empty($retdat) && in_array(trim($retdat[0]),['enabled','active'],true);
}
/**
 *	Run a zfs command without a shell. The key, if any, is sent to its standard input.
 *	@param array $args Arguments after the zfs command, each one is passed as is.
 *	@param string|null $stdin Data for the standard input.
 *	@return array [int exit code, string output]
 */
function zfs_run(array $args,?string $stdin = null): array {
	$descriptors = [0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']];
	$process = @proc_open(array_merge(['/sbin/zfs'],$args),$descriptors,$pipes);
	if(!is_resource($process)):
		return [1,'Failed to execute zfs.'];
	endif;
	if($stdin !== null):
		fwrite($pipes[0],$stdin);
	endif;
	fclose($pipes[0]);
	$output = trim(stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]));
	fclose($pipes[1]);
	fclose($pipes[2]);
	return [proc_close($process),$output];
}
/**
 *	Get the state of the key of a dataset.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return array|null ['keystatus' => string, 'encryptionroot' => string, 'encryption' => string], null when the dataset does not exist.
 */
function zfs_dataset_key_info(string $dataset): ?array {
	[$rc,$output] = zfs_run(['get','-H','-o','value','keystatus,encryptionroot,encryption',$dataset]);
	$lines = explode("\n",$output);
	if($rc !== 0 || count($lines) !== 3):
		return null;
	endif;
	return ['keystatus' => $lines[0],'encryptionroot' => $lines[1],'encryption' => $lines[2]];
}
/**
 *	Check that a dataset is an encrypted dataset which owns its key, and that the key is in the wanted state.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param bool $want_loaded True when the key must be loaded, false when it must not be loaded.
 *	@return string|null The error message, null when everything is fine.
 */
function zfs_dataset_key_precheck(string $dataset,bool $want_loaded): ?string {
	$info = zfs_dataset_key_info($dataset);
	$is_loaded = (($info['keystatus'] ?? '') === 'available');
	$error = null;
	if($info === null || $info['encryption'] === 'off'):
		$error = sprintf(gtext("'%s' is not an encrypted dataset."),$dataset);
	elseif($info['encryptionroot'] !== $dataset):
		$error = sprintf(gtext("The key of this dataset is managed by '%s'."),$info['encryptionroot']);
	elseif($is_loaded && !$want_loaded):
		$error = gtext('The dataset is already unlocked.');
	elseif(!$is_loaded && $want_loaded):
		$error = gtext('The dataset is locked.');
	endif;
	return $error;
}
/**
 *	List the filesystems of a dataset and the datasets below it.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $properties Properties to list, separated by commas, the name comes first.
 *	@return array Rows, each one is the list of the values.
 */
function zfs_dataset_tree(string $dataset,string $properties): array {
	[$rc,$output] = zfs_run(['list','-H','-t','filesystem','-r','-o',$properties,$dataset]);
	$rows = [];
	if($rc === 0 && $output !== ''):
		foreach(explode("\n",$output) as $line):
			$rows[] = explode("\t",$line);
		endforeach;
	endif;
	return $rows;
}
/**
 *	Mount a dataset and the datasets below it which are unlocked and not mounted.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return array [int number of mounted datasets, array of error messages]
 */
function zfs_dataset_mount_unlocked(string $dataset): array {
	$mounted = 0;
	$problems = [];
	foreach(zfs_dataset_tree($dataset,'name,keystatus,mounted,canmount') as $field):
		if(count($field) !== 4 || $field[1] !== 'available' || $field[2] !== 'no' || $field[3] !== 'on'):
			continue;
		endif;
		[$rc,$output] = zfs_run(['mount',$field[0]]);
		if($rc === 0):
			$mounted++;
		else:
			$problems[] = $output;
		endif;
	endforeach;
	return [$mounted,$problems];
}
/**
 *	Unmount a dataset and the datasets below it, the ones below first. Nothing is forced.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return string|null The error message for the first dataset which could not be unmounted, null when all are unmounted.
 */
function zfs_dataset_unmount_tree(string $dataset): ?string {
	foreach(array_reverse(zfs_dataset_tree($dataset,'name,mounted')) as $field):
		if(count($field) !== 2 || $field[1] !== 'yes'):
			continue;
		endif;
		[$rc,$output] = zfs_run(['unmount',$field[0]]);
		if($rc !== 0):
			write_log(sprintf('Error: Failed to unmount %s, the key of dataset %s stays loaded',$field[0],$dataset));
			return sprintf(gtext("Cannot unmount '%s', it is probably in use. The dataset stays unlocked. %s"),$field[0],$output);
		endif;
	endforeach;
	return null;
}
/**
 *	Load the key of an encrypted dataset and mount it and the datasets that use the same key.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $secret The passphrase or the hex key.
 *	@return array [bool success, string message]
 */
function zfs_dataset_load_key(string $dataset,string $secret): array {
	$error = zfs_dataset_key_precheck($dataset,false);
	if($error === null && $secret === ''):
		$error = gtext('Enter the key.');
	endif;
	if($error === null):
		[$rc,$output] = zfs_run(['load-key','-L','prompt',$dataset],$secret);
		if($rc !== 0):
			write_log(sprintf('Error: Failed to load the key of dataset %s',$dataset));
			$error = (stripos($output,'incorrect key') !== false) ? gtext('The key is not correct.') : sprintf(gtext('Failed to unlock the dataset: %s'),$output);
		endif;
	endif;
	if($error !== null):
		return [false,$error];
	endif;
	write_log(sprintf('Key loaded for dataset %s',$dataset));
	[$mounted,$problems] = zfs_dataset_mount_unlocked($dataset);
	if(!empty($problems)):
		return [false,sprintf(gtext('The dataset was unlocked but mounting failed: %s'),implode(' ',$problems))];
	endif;
	return [true,($mounted > 0) ? gtext('The dataset is unlocked and mounted.') : gtext('The dataset is unlocked. It is not mounted because Canmount is disabled.')];
}
/**
 *	Current key format of a dataset.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return string|null passphrase or hex, null when it cannot be read.
 */
function zfs_dataset_key_format(string $dataset): ?string {
	[$rc,$output] = zfs_run(['get','-H','-o','value','keyformat',$dataset]);
	return ($rc === 0 && in_array($output,['passphrase','hex'],true)) ? $output : null;
}
/**
 *	Check a new key before it replaces the key of a dataset.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $format passphrase or hex.
 *	@param string $secret The new key.
 *	@param string $confirm The new key, entered a second time.
 *	@return string|null The error message, null when the key can be changed.
 */
function zfs_dataset_change_key_precheck(string $dataset,string $format,string $secret,string $confirm): ?string {
	$error = zfs_dataset_key_precheck($dataset,true);
	if($error === null && $secret !== $confirm):
		$error = gtext('The key and its confirmation do not match.');
	endif;
	if($error === null):
		$errors = zfs_dataset_key_validate($format,$secret);
		$error = empty($errors) ? null : implode(' ',$errors);
	endif;
	return $error;
}
/**
 *	Replace the key which is stored for the boot with the new key.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $secret The new key.
 *	@return array [bool success, string message]
 */
function zfs_dataset_change_key_stored(string $dataset,string $secret): array {
	[$success,$text] = zfs_dataset_autokey_enable($dataset,$secret);
	if(!$success):
//		do not keep the old key, it does not work anymore
		zfs_dataset_autokey_forget($dataset);
		return [false,sprintf(gtext('The key was changed, but the new key could not be stored for the boot: %s'),$text)];
	endif;
	return [true,gtext('The key was changed. The new key is stored and the dataset will be unlocked at boot.')];
}
/**
 *	Replace the key of an unlocked dataset. The current key is not needed. A key
 *	which is stored for the boot is replaced too.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $format passphrase or hex.
 *	@param string $secret The new key.
 *	@param string $confirm The new key, entered a second time.
 *	@return array [bool success, string message]
 */
function zfs_dataset_change_key(string $dataset,string $format,string $secret,string $confirm): array {
	$error = zfs_dataset_change_key_precheck($dataset,$format,$secret,$confirm);
	$stored = false;
	if($error === null):
		$stored = zfs_dataset_autokey_active($dataset);
//		the key location is prompt until the new key is stored, so the old file is never used with the new key
		[$rc,$output] = zfs_run(['change-key','-o','keyformat=' . $format,'-o',ZFS_KEYLOCATION_PROMPT,$dataset],$secret);
		if($rc !== 0):
			write_log(sprintf('Error: Failed to change the key of dataset %s',$dataset));
			$error = sprintf(gtext('Failed to change the key: %s'),$output);
		endif;
	endif;
	if($error !== null):
		return [false,$error];
	endif;
	write_log(sprintf('The key of dataset %s was changed',$dataset));
	return $stored ? zfs_dataset_change_key_stored($dataset,$secret) : [true,gtext('The key was changed. Keep the new key safe.')];
}
/**
 *	Directory with the keys which are loaded at boot. Root only, it is kept with the configuration.
 */
function zfs_autokey_directory(): string {
	return '/cf/conf/zfskeys';
}
/**
 *	Path of the key file of a dataset.
 *	@param string $dataset Full name of the dataset, pool/name.
 */
function zfs_autokey_path(string $dataset): string {
	$name = preg_replace('/[^A-Za-z0-9._-]/','_',$dataset);
	return sprintf('%s/%s-%s.key',zfs_autokey_directory(),$name,substr(hash('sha256',$dataset),0,8));
}
/**
 *	Overwrite a file with zeros and delete it.
 */
function zfs_secure_delete(string $path): void {
	if(is_file($path)):
		$size = (int)@filesize($path);
		if($size > 0):
			@file_put_contents($path,str_repeat("\0",$size));
		endif;
		@unlink($path);
	endif;
}
/**
 *	Does the dataset load its key from a file at boot?
 *	@param string $dataset Full name of the dataset, pool/name.
 */
function zfs_dataset_autokey_active(string $dataset): bool {
	[$rc,$output] = zfs_run(['get','-H','-o','value','keylocation',$dataset]);
	return $rc === 0 && $output === 'file://' . zfs_autokey_path($dataset);
}
/**
 *	Keep the rc.conf setting zfskeys_enable in line with the key files: it is set while there is at least one key file.
 *	The entry is the same as the ones of System > Advanced > rc.conf. An entry made by the user is never changed.
 *	@global array $config
 */
function zfs_autokey_sync_rcconf(): void {
	global $config;

	$marker = 'ZFS encryption: load the keys at boot. Managed by the dataset pages.';
	$has_keys = !empty(glob(zfs_autokey_directory() . '/*.key'));
	$params = $config['system']['rcconf']['param'] ?? [];
	if(!is_array($params)):
		$params = [];
	endif;
	$changed = false;
	$found = false;
	foreach($params as $index => $param):
		if(($param['name'] ?? '') !== 'zfskeys_enable'):
			continue;
		endif;
		$found = true;
		if(!$has_keys && ($param['comment'] ?? '') === $marker):
			unset($params[$index]);
			$changed = true;
		endif;
	endforeach;
	if($has_keys && !$found):
		$params[] = ['uuid' => uuid::create_v4(),'name' => 'zfskeys_enable','value' => 'YES','comment' => $marker,'enable' => true];
		$changed = true;
	endif;
	if($changed):
		$config['system']['rcconf']['param'] = array_values($params);
		write_config();
	endif;
}
/**
 *	Check that a key can be stored for the boot: the dataset owns its key and the key is correct.
 *	The key is checked without loading it.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $secret The key, a passphrase or a hex key.
 *	@return string|null The error message, null when everything is fine.
 */
function zfs_dataset_autokey_precheck(string $dataset,string $secret): ?string {
	$info = zfs_dataset_key_info($dataset);
	$error = null;
	if($info === null || $info['encryption'] === 'off'):
		$error = sprintf(gtext("'%s' is not an encrypted dataset."),$dataset);
	elseif($info['encryptionroot'] !== $dataset):
		$error = sprintf(gtext("The key of this dataset is managed by '%s'."),$info['encryptionroot']);
	elseif($secret === ''):
		$error = gtext('Enter the key.');
	elseif(preg_match('/[\r\n]/',$secret)):
		$error = gtext('A key with line breaks cannot be stored.');
	else:
		[$rc,$output] = zfs_run(['load-key','-n','-L','prompt',$dataset],$secret);
		if($rc !== 0):
			$error = (stripos($output,'incorrect key') !== false) ? gtext('The key is not correct.') : sprintf(gtext('Failed to check the key: %s'),$output);
		endif;
	endif;
	return $error;
}
/**
 *	Write the key file, root only: the directory has mode 0700 and the file 0600.
 *	@param string $path Path of the key file.
 *	@param string $secret The key.
 *	@return bool True on success.
 */
function zfs_autokey_write_file(string $path,string $secret): bool {
	$directory = zfs_autokey_directory();
	$old_umask = umask(0077);
	$ready = (is_dir($directory) || @mkdir($directory,0700,true)) && @chmod($directory,0700) && (@file_put_contents($path,$secret) !== false) && @chmod($path,0600);
	umask($old_umask);
	if(!$ready):
		zfs_secure_delete($path);
	endif;
	return $ready;
}
/**
 *	Store the key of a dataset in a file, so that it is loaded at boot.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@param string $secret The key, a passphrase or a hex key.
 *	@return array [bool success, string message]
 */
function zfs_dataset_autokey_enable(string $dataset,string $secret): array {
	$path = zfs_autokey_path($dataset);
	$error = zfs_dataset_autokey_precheck($dataset,$secret);
	if($error === null && !zfs_autokey_write_file($path,$secret)):
		$error = gtext('The key file could not be written.');
	endif;
	if($error === null):
		[$rc,$output] = zfs_run(['set','keylocation=file://' . $path,$dataset]);
		if($rc !== 0):
			zfs_secure_delete($path);
			$error = sprintf(gtext('Failed to set the key location: %s'),$output);
		endif;
	endif;
	if($error !== null):
		write_log(sprintf('Error: Failed to store the key of dataset %s for the boot',$dataset));
		return [false,$error];
	endif;
	zfs_autokey_sync_rcconf();
	write_log(sprintf('The key of dataset %s is stored and will be loaded at boot',$dataset));
	return [true,gtext('The key is stored on this system and the dataset will be unlocked at boot.')];
}
/**
 *	Delete the stored key of a dataset, it will not be loaded at boot anymore.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return array [bool success, string message]
 */
function zfs_dataset_autokey_disable(string $dataset): array {
	if(!zfs_dataset_autokey_active($dataset)):
		return [false,gtext('The key of this dataset is not stored.')];
	endif;
	[$rc,$output] = zfs_run(['set',ZFS_KEYLOCATION_PROMPT,$dataset]);
	if($rc !== 0):
		write_log(sprintf('Error: Failed to remove the key location of dataset %s',$dataset));
		return [false,sprintf(gtext('Failed to change the key location: %s'),$output)];
	endif;
	zfs_secure_delete(zfs_autokey_path($dataset));
	zfs_autokey_sync_rcconf();
	write_log(sprintf('The stored key of dataset %s was deleted',$dataset));
	return [true,gtext('The stored key was deleted. The dataset will not be unlocked at boot anymore.')];
}
/**
 *	Delete the stored key of a dataset which does not exist anymore.
 *	@param string $dataset Full name of the dataset, pool/name.
 */
function zfs_dataset_autokey_forget(string $dataset): void {
	$path = zfs_autokey_path($dataset);
	if(is_file($path)):
		zfs_secure_delete($path);
		zfs_autokey_sync_rcconf();
	endif;
}
/**
 *	Set or clear the immutable flag of a directory.
 *	@param string $flag 'schg' or 'noschg'.
 *	@param string $path The directory.
 *	@return bool True on success.
 */
function zfs_set_immutable_flag(string $flag,string $path): bool {
	$descriptors = [0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']];
	$process = @proc_open(['/bin/chflags',$flag,$path],$descriptors,$pipes);
	if(!is_resource($process)):
		return false;
	endif;
	fclose($pipes[0]);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	return proc_close($process) === 0;
}
/**
 *	Is this path an empty directory, which is not a symbolic link?
 *	@param string $path
 *	@return bool
 */
function zfs_is_empty_directory(string $path): bool {
	return is_dir($path) && !is_link($path) && !(new FilesystemIterator($path))->valid();
}
/**
 *	Protect the mount points of encrypted datasets which are locked.
 *	A locked dataset is not mounted, but its mount point stays on the parent dataset, which is not
 *	encrypted. A service could write there and the data would end up unencrypted. The empty
 *	directory gets the immutable flag, nothing can be created in it. A later mount is not affected.
 *	@param string|null $root Full name of a dataset to protect together with the datasets below it, null for all datasets.
 *	@return int Number of directories which were protected.
 */
function zfs_dataset_protect_locked(?string $root = null): int {
	$args = ['list','-H','-t','filesystem','-o','keystatus,mounted,mountpoint'];
	if($root !== null):
		$args = array_merge($args,['-r',$root]);
	endif;
	[$rc,$output] = zfs_run($args);
	$count = 0;
	if($rc !== 0 || $output === ''):
		return $count;
	endif;
	foreach(explode("\n",$output) as $line):
		$fields = explode("\t",$line);
		if(count($fields) !== 3 || $fields[0] !== 'unavailable' || $fields[1] !== 'no' || !str_starts_with($fields[2],'/')):
			continue;
		endif;
		if(zfs_is_empty_directory($fields[2]) && zfs_set_immutable_flag('schg',$fields[2])):
			$count++;
		endif;
	endforeach;
	return $count;
}
/**
 *	Remove the protection of the mount point of a dataset which does not exist anymore.
 *	@param string $mountpoint The mount point the dataset had.
 */
function zfs_dataset_release_mountpoint(string $mountpoint): void {
	if(str_starts_with($mountpoint,'/') && zfs_is_empty_directory($mountpoint)):
		zfs_set_immutable_flag('noschg',$mountpoint);
	endif;
}
/**
 *	Unmount an encrypted dataset and unload its key.
 *	Nothing is forced: when something still uses the dataset the key stays loaded.
 *	@param string $dataset Full name of the dataset, pool/name.
 *	@return array [bool success, string message]
 */
function zfs_dataset_unload_key(string $dataset): array {
	$error = zfs_dataset_key_precheck($dataset,true) ?? zfs_dataset_unmount_tree($dataset);
	if($error === null):
		[$rc,$output] = zfs_run(['unload-key',$dataset]);
		if($rc !== 0):
			write_log(sprintf('Error: Failed to unload the key of dataset %s',$dataset));
			$error = sprintf(gtext('Failed to lock the dataset: %s'),$output);
		endif;
	endif;
	if($error !== null):
		return [false,$error];
	endif;
	zfs_dataset_protect_locked($dataset);
	write_log(sprintf('Key unloaded for dataset %s',$dataset));
	return [true,gtext('The dataset is locked.')];
}
/**
 *	Configure, create and start a ZFS dataset.
 *	@global array $config
 *	@param string $uuid The UUID of the dataset to be configured.
 *	@return int Return 0 if successful, otherwise 1.
 */
function zfs_dataset_configure(string $uuid) {
	global $config;

//	get dataset
	$sphere_grid = arr::make_branch($config,'zfs','datasets','dataset');
	$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
	if($sphere_row_id === false):
		return 1;
	endif;
	$sphere_row = $sphere_grid[$sphere_row_id];
	if(!is_array($sphere_row)):
		return 1;
	endif;
//	get pool name
	if(!(array_key_exists('pool',$sphere_row) && is_array($sphere_row['pool']) && (0 < count($sphere_row['pool'])) && preg_match('/\S/',$sphere_row['pool'][0]))):
		return 1;
	endif;
	$pool_name = ltrim($sphere_row['pool'][0]);
//	get dataset name
	if(!(array_key_exists('name',$sphere_row) && preg_match('/\S/',$sphere_row['name']))):
		return 1;
	endif;
	$filesystem_name = ltrim($sphere_row['name']);
	$fq_filesystem_name = sprintf('%s/%s',$pool_name,$filesystem_name);
	$a_param = [
		'zfs',
		'create'
	];
//	additional parameter
	$supported_options = [
		'aclinherit',
		'aclmode',
		'atime',
		'canmount',
		'casesensitivity',
		'compression',
		'dedup',
		'quota',
		'readonly',
		'reservation',
		'snapdir',
		'sync'
	];
	foreach($supported_options as $referer):
		switch($referer):
			case 'aclinherit':
			case 'aclmode':
			case 'atime':
			case 'casesensitivity':
			case 'compression':
			case 'dedup':
			case 'quota':
			case 'reservation':
			case 'sync':
				if(array_key_exists($referer,$sphere_row) && preg_match('/\S/',$sphere_row[$referer])):
					$a_param[] = '-o';
					$a_param[] = sprintf('%s=%s',$referer,trim($sphere_row[$referer]));
				endif;
				break;
			case 'canmount':
//			case 'xattr': // not supported in FreeBSD
				if(!array_key_exists($referer,$sphere_row)):
					$a_param[] = '-o';
					$a_param[] = sprintf('%s=off',$referer);
				endif;
				break;
			case 'readonly':
				if(array_key_exists($referer,$sphere_row)):
					$a_param[] = '-o';
					$a_param[] = sprintf('%s=on',$referer);
				endif;
				break;
			case 'snapdir':
				if(array_key_exists($referer,$sphere_row)):
					$a_param[] = '-o';
					$a_param[] = sprintf('%s=visible',$referer);
				endif;
				break;
		endswitch;
	endforeach;
//	options
	$mounted = isset($sphere_row['canmount']);
//	encryption, the key is read from the file where the WebGUI stored it
	$key_file = '';
	if(array_key_exists('encryption',$sphere_row) && preg_match('/^aes-(128|192|256)-(ccm|gcm)$|^on$/',$sphere_row['encryption'])):
		$keyformat = $sphere_row['keyformat'] ?? '';
		if(!in_array($keyformat,['passphrase','hex'],true) || !zfs_dataset_key_exists($uuid)):
			zfs_dataset_key_discard($uuid);
			write_log(sprintf('Error: Cannot create encrypted dataset %s, the key is missing',$fq_filesystem_name));
			return 1;
		endif;
		$key_file = zfs_dataset_key_path($uuid);
		$a_param[] = '-o';
		$a_param[] = sprintf('encryption=%s',$sphere_row['encryption']);
		$a_param[] = '-o';
		$a_param[] = sprintf('keyformat=%s',$keyformat);
		$a_param[] = '-o';
		$a_param[] = ZFS_KEYLOCATION_PROMPT;
	endif;
//	add filesystem name
	$a_param[] = escapeshellarg($fq_filesystem_name);
//	create dataset
	$result = 0;
	$cmd = implode(' ',$a_param);
	write_log($cmd);
	if($key_file !== ''):
//		zfs reads the key from standard input, it is never part of the command line
		$result |= mwexec(sprintf('%s < %s',$cmd,escapeshellarg($key_file)),true);
		zfs_dataset_key_discard($uuid);
	else:
		$result |= mwexec($cmd,true);
	endif;
	if($result != 0):
		write_log(sprintf('Error: Failed to create dataset %s',$fq_filesystem_name));
		return $result;
	endif;
//	check mountpoint
	$mountpoint = sprintf('/mnt/%s',$fq_filesystem_name);
	$cmd = sprintf('zfs list -H -t filesystem -o mountpoint %s',escapeshellarg($fq_filesystem_name));
	mwexec2($cmd,$rawdata2);
	if(!empty($rawdata2) && ($rawdata2[0] != 'none') && ($rawdata2[0] != 'legacy')):
		$mountpoint = $rawdata2[0];
	endif;
//	set access restrictions
	if(!empty($mountpoint) && isset($sphere_row['canmount'])):
		if(is_array($sphere_row['accessrestrictions'])):
			$mode = $sphere_row['accessrestrictions']['mode'];
			$owner = $sphere_row['accessrestrictions']['owner'];
			$group = $sphere_row['accessrestrictions']['group'][0];
			write_log(sprintf('Access restrictions to be set: %s %s %s %s',$mountpoint,$mode,$owner,$group));
			if(file_exists($mountpoint) && is_writable($mountpoint)):
				if(!@chmod($mountpoint,octdec($mode)) || !@chown($mountpoint,$owner) || !@chgrp($mountpoint,$group)):
					write_log(sprintf('Error: Failed to set access restrictions on directory %s',$mountpoint));
				endif;
			endif;
		endif;
	endif;
	return $result;
}
/**
 *	Delete a ZFS filesystem.
 *	@global array $config Configuration.
 *	@param string $uuid The UUID of the filesystem to be deleted.
 *	@param bool $recursively Recursvvly destroys all children.
 *	@return int 0 if successful, otherwise 1.
 */
function zfs_dataset_destroy(string $uuid,bool $recursively = false) {
	global $config;

	if(uuid::is_v4($uuid)):
//		get dataset
		$sphere_grid = arr::make_branch($config,'zfs','datasets','dataset');
		$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
		if($sphere_row_id !== false):
			$sphere_row = $sphere_grid[$sphere_row_id];
			if(is_array($sphere_row)):
//				get pool and filesystem name
				$pool_name = ltrim($sphere_row['pool'][0] ?? '');
				$filesystem_name = ltrim($sphere_row['name'] ?? '');
				if(preg_match('/\S/',$pool_name) && preg_match('/\S/',$filesystem_name)):
					$fq_filesystem_name = sprintf('%s/%s',$pool_name,$filesystem_name);
					$a_param = [
						'zfs',
						'destroy',
						'-f'
					];
//					additional parameter
					if($recursively):
						$a_param[] = '-r';
					endif;
//					add filesystem name
					[$rc_mp,$mountpoint] = zfs_run(['get','-H','-o','value','mountpoint',$fq_filesystem_name]);
					$a_param[] = escapeshellarg($fq_filesystem_name);
					$cmd = implode(' ',$a_param);
					write_log($cmd);
//					destroy filesystem
					$result = 0;
					$result |= mwexec($cmd,true);
					if($result != 0):
						write_log(sprintf('Error: Failed to destroy filesystem %s',$fq_filesystem_name));
					endif;
					if($result == 0 && $rc_mp === 0):
						zfs_dataset_release_mountpoint($mountpoint);
					endif;
					if($result == 0):
						zfs_dataset_autokey_forget($fq_filesystem_name);
					endif;
					return $result;
				endif;
			endif;
		endif;
	endif;
	return 1;
}
/**
 *	Update properties of a ZFS dataset.
 *	@global array $config
 *	@param string $uuid The UUID of the dataset to be updated.
 *	@return int Return 0 if successful, otherwise 1.
 */
function zfs_dataset_properties(string $uuid) {
	global $config;

	$sphere_grid = arr::make_branch($config,'zfs','datasets','dataset');
//	get dataset
	$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
	if($sphere_row_id === false):
		return 1;
	endif;
	$sphere_row = $sphere_grid[$sphere_row_id];
	if(!is_array($sphere_row)):
		return 1;
	endif;
//	get pool name
	if(!(isset($sphere_row['pool']) && is_array($sphere_row['pool']) && (0 < count($sphere_row['pool'])) && preg_match('/\S/',$sphere_row['pool'][0]))):
		return 1;
	endif;
	$pool_name = ltrim($sphere_row['pool'][0]);
//	get dataset name
	if(!(isset($sphere_row['name']) && preg_match('/\S/',$sphere_row['name']))):
		return 1;
	endif;
	$filesystem_name = ltrim($sphere_row['name']);
	$fq_filesystem_name = sprintf('%s/%s',$pool_name,$filesystem_name);
//	is the dataset mounted?
	$mounted = false;
	$cmd = sprintf('zfs list -H -t filesystem -o mounted %s',escapeshellarg($fq_filesystem_name));
	mwexec2($cmd,$rawdata);
	if(!empty($rawdata) && $rawdata[0] == 'yes'):
		$mounted = true;
	endif;
//	determine mountpoint
	$mountpoint = sprintf('/mnt/%s',$fq_filesystem_name);
	$cmd = sprintf('zfs list -H -t filesystem -o mountpoint %s',escapeshellarg($fq_filesystem_name));
	mwexec2($cmd,$rawdata2);
	if(!empty($rawdata2) && ($rawdata2[0] != 'none') && ($rawdata2[0] != 'legacy')):
		$mountpoint = ltrim($rawdata2[0]);
	endif;
//	properties
	$result = 0;
	$supported_options = [
		'aclinherit',
		'aclmode',
		'atime',
		'canmount',
		'compression',
		'dedup',
		'quota',
		'readonly',
		'reservation',
		'snapdir',
		'sync',
		'xattr'
	];
	foreach($supported_options as $referer):
		$param = '';
		switch($referer):
			case 'aclinherit':
			case 'aclmode':
			case 'atime':
			case 'compression':
			case 'dedup':
			case 'sync':
				if(isset($sphere_row[$referer]) && preg_match('/\S/',$sphere_row[$referer])):
					$param = sprintf('%s=%s',$referer,trim($sphere_row[$referer]));
				endif;
				break;
			case 'canmount':
				if(!isset($sphere_row['canmount'])):
					$param = 'canmount=off';
				else:
					$param = 'canmount=on';
				endif;
				break;
			case 'quota':
				if(isset($sphere_row['quota']) && preg_match('/\S/',$sphere_row['quota'])):
					$param = sprintf('quota=%s',trim($sphere_row['quota']));
				else:
					$param = 'quota=none';
				endif;
				break;
			case 'readonly':
				if(isset($sphere_row['readonly'])):
					$param = 'readonly=on';
				else:
					$param = 'readonly=off';
				endif;
				break;
			case 'reservation':
				if(isset($sphere_row['reservation']) && preg_match('/\S/',$sphere_row['reservation'])):
					$param = sprintf('reservation=%s',trim($sphere_row['reservation']));
				else:
					$param = 'reservation=none';
				endif;
				break;
			case 'snapdir':
				if(!isset($sphere_row['snapdir'])):
					$param = 'snapdir=hidden';
				else:
					$param = 'snapdir=visible';
				endif;
				break;
			case 'xattr':
/*
				if(!isset($sphere_row['xattr'])):
					$param = 'xattr=off';
				else:
					$param = 'xattr=on';
				endif;
 */
				break;
		endswitch;
//		update dataset properties
		if(!empty($param)):
			$cmd = sprintf('zfs set %s %s',$param,escapeshellarg($fq_filesystem_name));
			write_log($cmd);
			$result |= mwexec($cmd,true);
		endif;
	endforeach;
	if(isset($sphere_row['canmount']) && !$mounted):
		$cmd = sprintf('zfs mount %s',escapeshellarg($fq_filesystem_name));
		write_log($cmd);
		$result |= mwexec($cmd,true);
	endif;
//	set access restrictions
	if(!empty($mountpoint) && isset($sphere_row['canmount'])):
		if(is_array($sphere_row['accessrestrictions'])):
			$mode = $sphere_row['accessrestrictions']['mode'];
			$owner = $sphere_row['accessrestrictions']['owner'];
			$group = $sphere_row['accessrestrictions']['group'][0];
			write_log(sprintf('Access restrictions to be set: %s %s %s %s',$mountpoint,$mode,$owner,$group));
			if(file_exists($mountpoint) && is_writable($mountpoint)):
				if(!@chmod($mountpoint,octdec($mode)) || !@chown($mountpoint,$owner) || !@chgrp($mountpoint,$group)):
					write_log(sprintf('Error: Failed to set access restrictions on directory %s',$mountpoint));
				endif;
			endif;
		endif;
	endif;
	return $result;
}
/**
 *	Configure, create and start a ZFS volume.
 *	@global array $config
 *	@param string $uuid The UUID of the volume to be configured.
 *	@return int Return 0 if successful, otherwise 1.
 */
function zfs_volume_configure(string $uuid) {
	global $config;

	$sphere_grid = arr::make_branch($config,'zfs','volumes','volume');
	$prop = new properties_zfs_dataset();
	$supported_properties = [
		'sparse',
		'checksum',
		'compression',
		'dedup',
		'logbias',
		'primarycache',
		'secondarycache',
		'sync',
		'volblocksize',
		'volmode',
		'volsize'
	];
//	get volume
	$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
	if($sphere_row_id === false):
		return 1;
	endif;
	$sphere_row = $sphere_grid[$sphere_row_id];
	if(!is_array($sphere_row)):
		return 1;
	endif;
//	get pool name
	if(!(isset($sphere_row['pool']) && is_array($sphere_row['pool']) && (0 < count($sphere_row['pool'])) && preg_match('/\S/',$sphere_row['pool'][0]))):
		return 1;
	endif;
	$pool_name = ltrim($sphere_row['pool'][0]);
//	get volume name
	if(!(isset($sphere_row['name']) && preg_match('/\S/',$sphere_row['name']))):
		return 1;
	endif;
	$volume_name = ltrim($sphere_row['name']);
	$fq_volume_name = sprintf('%s/%s',$pool_name,$volume_name);
	$a_param = [
		'zfs',
		'create'
	];
//	additional parameter
	$required_properties = 1;
	foreach($supported_properties as $referer):
		switch($referer):
			case 'sparse':
				if(isset($sphere_row[$referer])):
					$a_param[] = '-s';
				endif;
				break;
			case 'volsize':
				$val = $prop->$referer->validate_value($sphere_row[$referer]);
				if(isset($val) && preg_match('/\S/',$val)):
					$a_param[] = '-V';
					$a_param[] = $val;
					$required_properties--;
				endif;
				break;
			case 'checksum':
			case 'compression':
			case 'dedup':
			case 'logbias':
			case 'primarycache':
			case 'secondarycache':
			case 'sync':
			case 'volblocksize':
			case 'volmode':
				$val = $prop->$referer->validate_value($sphere_row[$referer]);
				if(isset($val) && preg_match('/\S/',$val)):
					$a_param[] = '-o';
					$a_param[] = sprintf('%s=%s',$referer,$val);
				endif;
				break;
		endswitch;
	endforeach;
	if($required_properties > 0):
		return 1;
	endif;
//	add volume name
	$a_param[] = escapeshellarg($fq_volume_name);
	$cmd = implode(' ',$a_param);
//	create volume
	write_log($cmd);
	return mwexec($cmd,true);
}
/**
 *	Delete a ZFS volume.
 *	@global array $config Configuration.
 *	@param string $uuid The UUID of the volume to be deleted.
 *	@param bool $recursively Recursvvly destroys all children.
 *	@return int 0 if successful, otherwise 1.
 */
function zfs_volume_destroy(string $uuid,bool $recursively = false) {
	global $config;

	if(uuid::is_v4($uuid)):
//		get volume
		$sphere_grid = arr::make_branch($config,'zfs','volumes','volume');
		$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
		if($sphere_row_id !== false):
			$sphere_row = $sphere_grid[$sphere_row_id];
			if(is_array($sphere_row)):
//				get pool and volume name
				$pool_name = ltrim($sphere_row['pool'][0] ?? '');
				$volume_name =  ltrim($sphere_row['name'] ?? '');
				if(preg_match('/\S/',$pool_name) && preg_match('/\S/',$volume_name)):
					$fq_volume_name = sprintf('%s/%s',$pool_name,$volume_name);
					$a_param = [
						'zfs',
						'destroy'
					];
//					additional parameter
					if($recursively):
						$a_param[] = '-r';
					endif;
//					add volume name
					$a_param[] = escapeshellarg($fq_volume_name);
					$cmd = implode(' ',$a_param);
					write_log($cmd);
//					destroy volume
					$result = 0;
					$result |= mwexec($cmd,true);
					if($result != 0):
						write_log(sprintf('Error: Failed to destroy volume %s',$fq_volume_name));
					endif;
					return $result;
				endif;
			endif;
		endif;
	endif;
	return 1;
}
/**
 *	Calculates the reservation value
 *	@param string $volsize
 *	@return boolean|string
 */
function zfs_get_volume_reservation($volsize) {
	if(empty($volsize)):
		return '';
	endif;
	unset($matches);
	if(preg_match('/^([0-9]+(?:\.[0-9]+)?)(.*)$/',$volsize,$matches)):
//		increase by 3%
		$size = (float)$matches[1] * 1.03;
		$uom = $matches[2];
//		round up small values
		if(preg_match('/(m|k|^$)/',$uom)):
			$size = ceil($size);
		endif;
		return sprintf('%s%s',trim($size),trim($uom));
	endif;
	return false;
}
/**
 *	Update properties of a ZFS volume.
 *	@global array $config
 *	@param string $uuid The UUID of the volume to be updated.
 *	@return int Return 0 if successful, otherwise 1.
 */
function zfs_volume_properties(string $uuid) {
	global $config;

	$sphere_grid = arr::make_branch($config,'zfs','volumes','volume');
	$prop = new properties_zfs_dataset();
//	get volume
	$sphere_row_id = arr::search_ex($uuid,$sphere_grid,'uuid');
	if($sphere_row_id === false):
		return 1;
	endif;
	$sphere_row = $sphere_grid[$sphere_row_id];
	if(!is_array($sphere_row)):
		return 1;
	endif;
//	get pool name
	if(!(isset($sphere_row['pool']) && is_array($sphere_row['pool']) && (0 < count($sphere_row['pool'])) && preg_match('/\S/',$sphere_row['pool'][0]))):
		return 1;
	endif;
	$pool_name = ltrim($sphere_row['pool'][0]);
//	get volume name
	if(!(isset($sphere_row['name']) && preg_match('/\S/',$sphere_row['name']))):
		return 1;
	endif;
	$volume_name = ltrim($sphere_row['name']);
	$fq_volume_name = sprintf('%s/%s',$pool_name,$volume_name);
	$referer = 'volsize';
	$volsize = $prop->$referer->validate_value($sphere_row[$referer]);
	if(isset($volsize)):
		$reservation = zfs_get_volume_reservation($volsize);
		if($reservation === false):
			return 1;
		endif;
	endif;
	$supported_properties = [
		'sparse',
		'checksum',
		'compression',
		'dedup',
		'logbias',
		'primarycache',
		'secondarycache',
		'sync',
		'volmode',
		'volsize'
	];
	$a_param = [];
	$required_properties = 0;
	foreach($supported_properties as $referer):
		switch($referer):
			case 'sparse':
				if(isset($sphere_row['sparse'])):
					$a_param[] = sprintf('%s=%s','refreservation','none');
				elseif(isset($volsize)):
//					this might fail
					$a_param[] = sprintf('%s=%s','refreservation',$volsize);
				endif;
				break;
			case 'checksum':
			case 'compression':
			case 'dedup':
			case 'logbias':
			case 'primarycache':
			case 'secondarycache':
			case 'sync':
			case 'volmode':
				$val = $prop->$referer->validate_value($sphere_row[$referer]);
				if(isset($val) && preg_match('/\S/',$val)):
					$a_param[] = sprintf('%s=%s',$referer,$val);
				endif;
				break;
			case 'volsize':
				if(isset($volsize)):
					$a_param[] = sprintf('%s=%s',$referer,$volsize);
				endif;
				break;
		endswitch;
	endforeach;
	if(0 < $required_properties):
		return 1;
	endif;
	$param = implode(' ',$a_param);
//	Update volume properties
	if(empty($param)):
		return 1;
	endif;
	$cmd = sprintf('zfs set %s %s',$param,escapeshellarg($fq_volume_name));
	write_log($cmd);
	return mwexec($cmd,true);
}
/**
 *	Configure, create and start a ZFS snapshot.
 *	@param array snapshot The name of the snapshot to be configured.
 *	@return array An array containg the result:
 *	@code
 *	[output] => ['lines']
 *	[retval] => 0 if successful, otherwise 1
 *	@endcode
 */
function zfs_snapshot_configure($snapshot) {
	$result = ['output' => ['error'],'retval' => -1];
	if(empty($snapshot) || empty($snapshot['snapshot'])):
		return $result;
	endif;
	if(!preg_match('/.+\@.+/',$snapshot['snapshot'])):
		return $result;
	endif;
//	prepare command
	$a_param = [
		'zfs',
		'snapshot'
	];
//	additional parameter
	if(!empty($snapshot['recursive'])):
		$a_param[] = '-r ';
	endif;
//	add snapshot name
	$a_param[] = escapeshellarg($snapshot['snapshot']);
//	redirect stderr to stdout
	$a_param[] = '2>&1';
//	compile command
	$cmd = implode(' ',$a_param);
	write_log($cmd);
//	execute the command and save the log
	exec($cmd,$output,$retval);
	$result['output'] = $output;
	$result['retval'] = $retval;
	return $result;
}
/**
 *	Delete a ZFS snapshot.
 *	@param array $snapshot The name of the snapshot to be deleted.
 *	@return array An array containg the result:
 *	@code
 *	[output] => ['lines']
 *	[retval] => 0 if successful, otherwise 1
 *	@endcode
 */
function zfs_snapshot_destroy($snapshot) {
	$result = ['output' => ['error'],'retval' => -1];
	if(empty($snapshot) || empty($snapshot['snapshot'])):
		return $result;
	endif;
	if(!preg_match('/.+\@.+/',$snapshot['snapshot'])):
		return $result;
	endif;
//	prepare command
	$a_param = [
		'zfs',
		'destroy'
	];
//	additional parameter
	if(!empty($snapshot['recursive'])):
		$a_param[] = '-r';
	endif;
//	add snapshot name
	$a_param[] = escapeshellarg($snapshot['snapshot']);
//	redirect stderr to stdout
	$a_param[] = '2>&1';
//	compile command
	$cmd = implode(' ',$a_param);
	write_log($cmd);
//	execute the command, and save the log
	exec($cmd,$output,$retval);
	$result['output'] = $output;
	$result['retval'] = $retval;
	return $result;
}
/**
 *	Rollback a ZFS snapshot.
 *	@param array $snapshot
 *	@return array
 */
function zfs_snapshot_rollback($snapshot) {
	$result = ['output' => ['error'],'retval' => -1];
	if(empty($snapshot) || empty($snapshot['snapshot'])):
		return $result;
	endif;
	if(!preg_match('/.+\@.+/',$snapshot['snapshot'])):
		return $result;
	endif;
//	prepare command
	$a_param = [
		'zfs',
		'rollback'
	];
//	additional parameter
	if(!empty($snapshot['force_delete'])):
		$a_param[] = '-r';
	endif;
//	add snapshot name
	$a_param[] = escapeshellarg($snapshot['snapshot']);
//	redirect stderr to stdout
	$a_param[] = '2>&1';
//	compile command
	$cmd = implode(' ',$a_param);
	write_log($cmd);
//	execute the command and save the log
	exec($cmd,$output,$retval);
	$result['output'] = $output;
	$result['retval'] = $retval;
	return $result;
}
/**
 *	Clone a ZFS snapshot.
 *	@param array $snapshot The name of the snapshot to be cloned.
 *	@return array An array containg the result:
 *	@code
 *	[output] => ['lines']
 *	[retval] => 0 if successful, otherwise 1
 *	@endcode
 */
function zfs_snapshot_clone($snapshot) {
	$result = ['output' => ['error'],'retval' => -1];
	if(empty($snapshot) || empty($snapshot['snapshot'])):
		return $result;
	endif;
	if(!preg_match('/.+\@.+/',$snapshot['snapshot'])):
		return $result;
	endif;
	if(empty($snapshot['path'])):
		return $result;
	endif;
//	prepare command
	$a_param = [
		'zfs',
		'clone'
	];
//	additional parameter
//	add snapshot name
	$a_param[] = escapeshellarg($snapshot['snapshot']);
//	add path
	$a_param[] = escapeshellarg($snapshot['path']);
//	redirect stderr to stdout
	$a_param[] = '2>&1';
//	compile command
	$cmd = implode(' ',$a_param);
	write_log($cmd);
//	execute the command and save the log
	exec($cmd,$output,$retval);
	$result['output'] = $output;
	$result['retval'] = $retval;
	return $result;
}
/**
 *	Update properties of a ZFS snapshot.
 *	@param array $snapshot The name of the snapshot to be updated.
 *	@return int Return 0 if successful, otherwise 1.
 */
function zfs_snapshot_properties($snapshot) {
	if(empty($snapshot) || empty($snapshot['snapshot'])):
		return -1;
	endif;
	if(!preg_match('/.+\@.+/',$snapshot['snapshot'])):
		return -1;
	endif;
	$result = 0;
	foreach(explode(' ','dummy') as $referer):
		$param = '';
		switch($referer):
		endswitch;
//		update snapshot properties
		if(!empty($param)):
//			prepare command
			$a_param = [
				'zfs',
				'set'
			];
//			additional parameter
			$a_param[] = $param;
//			add snapshot name
			$a_param[] = escapeshellarg($snapshot['snapshot']);
//			compile command
			$cmd = implode(' ',$a_param);
			write_log($cmd);
			$result |= mwexec($cmd,true);
		endif;
	endforeach;
	return $result;
}
/**
 *	Delete a ZFS clone filesystem, volume.
 *	@param string $clone dataset The name of the dataset to be deleted.
 *	@return array An array containg the result:
 *	@code
 *	[output] => ['lines']
 *	[retval] => 0 if successful, otherwise 1
 *	@endcode
 */
function zfs_clone_destroy($clone) {
	$result = ['output' => ['error'],'retval' => -1];
	if(empty($clone) || empty($clone['path'])):
		return $result;
	endif;
	if(!preg_match('/.+\/.+/',$clone['path'])):
		return $result;
	endif;
//	prepare command
	$a_param = [
		'zfs',
		'destroy'
	];
//	additional parameter
//	add clone name
	$a_param[] = escapeshellarg($clone['path']);
//	redirect stderr to stdout
	$a_param[] = '2>&1';
//	compile command
	$cmd = implode(' ',$a_param);
	write_log($cmd);
//	execute the command and save the log
	exec($cmd,$output,$retval);
	$result['output'] = $output;
	$result['retval'] = $retval;
	return $result;
}
/**
 *	update notify for ZFS functions
 *	@param string $key
 *	@param string $function
 *	@return mixed
 */
function zfs_updatenotify_process($key,$function) {
	$a_notification = updatenotify_get($key);
	if(!is_array($a_notification)):
		$result = ['output' => ['empty'],'retval' => 0];
		return $result;
	endif;
	foreach($a_notification as $notificationv):
		$ret = call_user_func($function,$notificationv['mode'],$notificationv['data']);
		if(0 != $ret['retval']):
			return $ret;
		endif;
	endforeach;
	$result = ['output' => [],'retval' => 0];
	return $result;
}
/**
 *	Validate the name for a ZFS pool..
 *	- Pool name must be of type string.
 *	- An empty pool name is not allowed.
 *	- The pool name must begin with a letter, followed by alphanumeric, underscore, dash, colon, space and period characters.
 *	- The length of the pool name must be less than 256 characters.
 *	@param string $name ZFS pool name
 *	@return boolean
 */
function zfs_is_valid_poolname($name) {
//	The pool name must begin with a	letter, and can only contain alphanumeric characters as well as underscore ("_"), dash ("-"), colon (":"), space (" "), and period (".").
	$helpinghand = preg_quote('.-_: ','/');
	$regexp = '/^[A-Za-z][0-9A-Za-z' . $helpinghand . '.-_: ]*$/';
	$result = filter_var($name,FILTER_VALIDATE_REGEXP,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => $regexp]]);
	if(isset($result)):
//		pool names beginning with "mirror", "raidz", "draid" and "spare" are not allowed, as are names beginning with the pattern "c[0-9]".
		if(preg_match('/^(mirror|raidz|draid|spare|c[0-9])/',$name) === 1):
			return false;
		endif;
//		pool name cannot be "log"
		if(strcmp('log',$name) == 0):
			return false;
		endif;
		if(strlen($name) > 255):
			return false;
		endif;
		return true;
	endif;
	return false;
}
/**
 *	Validate the name for a ZFS filesystem.
 *	The name must begin with an alphanumeric character, followed by alphanumeric,
 *	underscore ("_"), dash ("-"), blank (" ") or period (".") characters.
 *	@param string $name ZFS filesystem name
 *	@return boolean
 */
function zfs_is_valid_dataset_name($name) {
//	only string with at least one non-whitespace character is allowed
	if(is_string($name) && preg_match('/\S/',$name)):
		$helpinghand = preg_quote('.-_ ','/');
		if(preg_match('/^[0-9a-z][0-9a-z' . $helpinghand . ']*(?:\/[0-9a-z][0-9a-z' . $helpinghand . ']*)*$/i',$name) === 1):
			return true;
		endif;
	endif;
	return false;
}
/**
 *	The volume name must begin with an alphanumeric character.
 *	Following characters must be alphanumeric, underscore ("_"), dash ("-"), blank (" ") or period (".").
 *	@param string $name ZFS volume name
 *	@return boolean
 */
function zfs_is_valid_volume_name($name) {
//	only string with at least one non-whitespace characters allowed
	if(is_string($name) && preg_match('/\S/',$name)):
		$helpinghand = preg_quote('.-_ ', '/');
		if(preg_match('/^[0-9a-z][0-9a-z' . $helpinghand . ']*(?:\/[0-9a-z][0-9a-z' . $helpinghand . ']*)*$/i',$name) === 1):
			return true;
		endif;
	endif;
	return false;
}
