<?php
/*
	shared_toolbox.php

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
use common\sphere as mys;
use DOMDocument;

use const UPDATENOTIFY_MODE_DIRTY;
use const UPDATENOTIFY_MODE_DIRTY_CONFIG;
use const UPDATENOTIFY_MODE_MODIFIED;
use const UPDATENOTIFY_MODE_NEW;

use function exec;
use function updatenotify_clear;
use function write_config;

/**
 *	Wrapper class for autoloading functions
 */
class shared_toolbox {
	private const NOTIFICATION_NAME = __NAMESPACE__;
	private const NOTIFICATION_PROCESSOR = 'process_notification';
	private const ROW_IDENTIFIER = 'uuid';
/**
 *	Process notifications
 *	@param int $mode
 *	@param string $data
 *	@return int
 */
	public static function process_notification(int $mode,string $data) {
		$retval = 0;
		$sphere = grid_toolbox::init_sphere();
		$sphere->row_id = arr::search_ex($data,$sphere->grid,$sphere->get_row_identifier());
		if($sphere->row_id !== false):
			switch($mode):
				case UPDATENOTIFY_MODE_NEW:
				case UPDATENOTIFY_MODE_MODIFIED:
					break;
				case UPDATENOTIFY_MODE_DIRTY_CONFIG:
				case UPDATENOTIFY_MODE_DIRTY:
					unset($sphere->grid[$sphere->row_id]);
					write_config();
					break;
				default:
					break;
			endswitch;
		endif;
		updatenotify_clear($sphere->get_notifier(),$data);
		return $retval;
	}
/**
 *	Destination of a task as shown in the overview
 *	@param grid_properties $cop
 *	@param array $row
 *	@return string
 */
	public static function get_destination_text(grid_properties $cop,array $row): string {
		$host = $row[$cop->get_remote_host()->get_name()] ?? '';
		if($host === ''):
			return $row[$cop->get_target()->get_name()] ?? '';
		endif;
		return sprintf('%s@%s: %s',$row[$cop->get_remote_user()->get_name()] ?? '',$host,$row[$cop->get_remote_dataset()->get_name()] ?? '');
	}
/**
 *	Public SSH key of this NAS for replication, the key pair is created on first use
 *	@global array $config
 *	@return string
 */
	public static function get_public_key(): string {
		global $config;

		$key = &arr::make_branch($config,'zfs','replication');
		if(empty($key['privatekey']) || empty($key['publickey'])):
			$directory = sprintf('/tmp/zfsreplication.%s',bin2hex(random_bytes(8)));
			if(!mkdir($directory,0700)):
				return '';
			endif;
			$file = $directory . '/key';
			$comment = escapeshellarg('zfs-replication@' . php_uname('n'));
			exec(sprintf('/usr/bin/ssh-keygen -q -t ed25519 -N "" -C %s -f %s',$comment,escapeshellarg($file)),$output,$exit_status);
			if($exit_status === 0):
				$key['privatekey'] = base64_encode(file_get_contents($file));
				$key['publickey'] = trim(file_get_contents($file . '.pub'));
				write_config();
			endif;
			@unlink($file);
			@unlink($file . '.pub');
			@rmdir($directory);
		endif;
		return $key['publickey'] ?? '';
	}
/**
 *	Fetch the public host key of a remote NAS
 *	@param string $host validated host name
 *	@param int $port
 *	@return string "type key" or an empty string
 */
	public static function fetch_host_key(string $host,int $port): string {
//		XigmaNAS has no ssh-keyscan, ssh records the key before it tries to log in
		$file = tempnam('/tmp','hostkey');
		if($file === false):
			return '';
		endif;
		$options = '-o BatchMode=yes -o PubkeyAuthentication=no -o ConnectTimeout=10 -o StrictHostKeyChecking=accept-new -o HashKnownHosts=no -o GlobalKnownHostsFile=/dev/null';
		exec(sprintf('/usr/bin/ssh %s -o UserKnownHostsFile=%s -p %d -- %s exit 2>/dev/null',$options,escapeshellarg($file),$port,escapeshellarg($host)));
		$fields = explode(' ',trim((string)file_get_contents($file)));
		unlink($file);
		return (count($fields) >= 3) ? $fields[1] . ' ' . $fields[2] : '';
	}
/**
 *	SHA256 fingerprint of a public host key, in the format of ssh-keygen -l
 *	@param string $host_key
 *	@return string
 */
	public static function get_fingerprint(string $host_key): string {
		$blob = base64_decode(explode(' ',$host_key)[1] ?? '',true);
		return empty($blob) ? '' : 'SHA256:' . rtrim(base64_encode(hash('sha256',$blob,true)),'=');
	}
/**
 *	Configure shared sphere settings
 *	@global array $config
 *	@param mys\root $sphere
 */
	public static function init_sphere(mys\root $sphere) {
		global $config;

		$sphere->
			set_notifier(self::NOTIFICATION_NAME)->
			set_notifier_processor(sprintf('%s::%s',self::class,self::NOTIFICATION_PROCESSOR))->
			set_row_identifier(self::ROW_IDENTIFIER)->
			set_enadis(true)->
			set_lock(false)->
			add_page_title(gettext('Disks'),gettext('ZFS'),gettext('Scheduler'),gettext('Snapshot'),gettext('Replicate'));
		$sphere->grid = &arr::make_branch($config,'zfs','scheduler','snapshotreplicate','param');
	}
/**
 *	Add the tab navigation menu of this sphere
 *	@param DOMDocument $document
 *	@return int
 */
	public static function add_tabnav(DOMDocument $document) {
		$retval = 0;
		$document->
			add_area_tabnav()->
				push()->
				add_tabnav_upper()->
					ins_tabnav_record('disks_zfs_zpool.php',gettext('Pools'))->
					ins_tabnav_record('disks_zfs_dataset.php',gettext('Datasets'))->
					ins_tabnav_record('disks_zfs_volume.php',gettext('Volumes'))->
					ins_tabnav_record('disks_zfs_snapshot.php',gettext('Snapshots'))->
					ins_tabnav_record('disks_zfs_scheduler_snapshot_replicate.php',gettext('Scheduler'),gettext('Reload page'),true)->
					ins_tabnav_record('disks_zfs_config.php',gettext('Configuration'))->
					ins_tabnav_record('disks_zfs_settings.php',gettext('Settings'))->
				pop()->
				add_tabnav_lower()->
					ins_tabnav_record('disks_zfs_scheduler_snapshot_replicate.php',gettext('Create Snapshot'))->
					ins_tabnav_record('disks_zfs_scheduler_snapshot_destroy.php',gettext('Destroy Snapshot'))->
					ins_tabnav_record('disks_zfs_scheduler_snapshot_replicate.php',gettext('Replicate Snapshot'),gettext('Reload page'),true)->
					ins_tabnav_record('disks_zfs_scheduler_pool_scrub.php',gettext('Scrub Pool'));
		return $retval;
	}
}
