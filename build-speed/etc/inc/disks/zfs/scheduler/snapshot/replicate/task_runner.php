<?php
/*
	task_runner.php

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

/**
 *	Start and check the replication tasks and read how their last run ended.
 *	Everything it returns can be put into a page: what comes from the engine
 *	may contain text sent by the other NAS.
 */
class task_runner {
	const SCRIPT = '/etc/zfs_replicate.sh';
	const RUNDIR = '/var/run';
/**
 *	@param string $uuid
 *	@return bool
 */
	private static function is_uuid(string $uuid): bool {
		return preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i',$uuid) === 1;
	}
/**
 *	Remove everything a page could take for markup
 *	@param string $text
 *	@return string
 */
	public static function clean(string $text): string {
		$text = strtr(mb_scrub($text),['<' => "\u{2039}",'>' => "\u{203a}",'&' => "\u{ff06}"]);
		return trim(preg_replace('/[\x00-\x1f\x7f]+/',' ',$text));
	}
/**
 *	@param string $uuid
 *	@return bool true while the task holds its lock
 */
	public static function is_running(string $uuid): bool {
		$lock = sprintf('%s/zfs_replicate_%s.lock',self::RUNDIR,$uuid);
		if(!self::is_uuid($uuid) || !file_exists($lock)):
			return false;
		endif;
		exec('/usr/bin/lockf -k -s -t 0 ' . escapeshellarg($lock) . ' /usr/bin/true',$output,$status);
		return $status === 75;
	}
/**
 *	One line about the last run of a task
 *	@param string $uuid
 *	@return string
 */
	public static function get_last_run_text(string $uuid): string {
		$file = sprintf('%s/zfs_replicate_%s.status',self::RUNDIR,$uuid);
		if(!self::is_uuid($uuid) || !is_readable($file)):
			return gettext('Never');
		endif;
		$status = [];
		foreach(file($file,FILE_IGNORE_NEW_LINES) ?: [] as $line):
			[$key,$value] = array_pad(explode('=',$line,2),2,'');
			$status[$key] = $value;
		endforeach;
		$time = date('Y-m-d H:i',(int)($status['time'] ?? 0));
		$result = $status['result'] ?? '';
		if($result === 'ok'):
			return sprintf('%s %s',gettext('OK'),$time);
		endif;
		if($result === 'running'):
			return sprintf('%s %s',self::is_running($uuid) ? gettext('Running since') : gettext('Interrupted'),$time);
		endif;
		return sprintf('%s %s: %s',gettext('Failed'),$time,mb_strimwidth(self::clean($status['message'] ?? ''),0,160,'...'));
	}
/**
 *	Run a task in the background, it goes on after the page is done
 *	@param string $uuid
 *	@return bool false if the task is already running or the uuid is not valid
 */
	public static function start(string $uuid): bool {
		if(!self::is_uuid($uuid) || self::is_running($uuid)):
			return false;
		endif;
		exec(sprintf('/usr/bin/nohup /bin/sh %s %s > /dev/null 2>&1 &',escapeshellarg(self::SCRIPT),escapeshellarg($uuid)));
		return true;
	}
/**
 *	Check the connection and the destination of a task, nothing is sent
 *	@param string $uuid
 *	@return array [bool success, string[] lines]
 */
	public static function test(string $uuid): array {
		if(!self::is_uuid($uuid)):
			return [false,[gettext('Invalid')]];
		endif;
		exec(sprintf('/bin/sh %s --test %s 2>&1',escapeshellarg(self::SCRIPT),escapeshellarg($uuid)),$output,$status);
		return [$status === 0,array_values(array_filter(array_map([self::class,'clean'],$output),'strlen'))];
	}
}
