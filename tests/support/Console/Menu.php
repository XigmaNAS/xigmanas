<?php
/*
	Menu.php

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

/*
 *	Runs etc/rc.initial, the console menu, with sh. rc.subr, the platform files and the
 *	scripts behind the entries are replaced, the fake scripts write their name to a log.
 */
function console_menu(array $choices,string $platform = 'x64-embedded',bool $low_memory = false) : array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	$work = sys_get_temp_dir() . '/console-menu-' . bin2hex(random_bytes(6));
	mkdir("$work/etc",0700,true);
	file_put_contents("$work/etc/platform",$platform);
	file_put_contents("$work/etc/boot_lowmem",$low_memory ? '1' : '0');
	file_put_contents("$work/rc.subr",'configxml_isset() { return 1; }
reset() { :; }
');
	$source = file_get_contents("$root/etc/rc.initial");
	preg_match_all('~/etc/rc\.(?:initial\.[a-z0-9]+|banner)|/usr/sbin/kbdmap~',$source,$commands);
	foreach(array_unique($commands[0]) as $command):
		$fake = "$work/etc/" . basename($command);
		file_put_contents($fake,"#!/bin/sh\necho " . basename($command) . " >> \"$work/log\"\n");
		chmod($fake,0700);
		$source = preg_replace('~' . preg_quote($command,'~') . '(?![a-z0-9])~',$fake,$source);
	endforeach;
	file_put_contents("$work/rc.initial",str_replace(
		['. /etc/rc.subr','. /etc/configxml.subr','/etc/platform','/etc/boot_lowmem'],
		[". $work/rc.subr",':',"$work/etc/platform","$work/etc/boot_lowmem"],
		$source
	));
//	"6) Shell" leaves the endless loop
	$process = proc_open(['/bin/sh',"$work/rc.initial"],[0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']],$pipes,$work);
	fwrite($pipes[0],implode("\n",[...$choices,'6']) . "\n");
	fclose($pipes[0]);
	$output = stream_get_contents($pipes[1]);
	$errors = stream_get_contents($pipes[2]);
	proc_close($process);
	$log = is_file("$work/log") ? file("$work/log",FILE_IGNORE_NEW_LINES) : [];
	exec('rm -rf ' . escapeshellarg($work));
	preg_match_all('/(?<![\w-])(\d+)\) (\S+(?: \S+)*)/',$output,$entries);
	return [
//		number => title of the first time the menu was shown
		'entries' => array_reverse(array_combine(array_reverse($entries[1]),array_reverse($entries[2])),true),
		'called' => array_values(array_diff($log,['rc.banner'])),
		'output' => $output,'errors' => $errors
	];
}
