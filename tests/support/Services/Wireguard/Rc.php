<?php
/*
	Rc.php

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
 *	Runs etc/rc.d/wireguard with sh. rc.subr and every system command are replaced, the
 *	fake commands write what they are asked to do to a log.
 *	The XMLStarlet query that writes wg0.conf is not tested here.
 */
function wireguard_rc(string $command,array $env = []) : array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	$work = sys_get_temp_dir() . '/wireguard-rc-' . bin2hex(random_bytes(6));
	mkdir("$work/bin",0700,true);
	$fakes = [
		'ifconfig' => 'case "$2" in
"") [ -f "$WORK/up" ] ;;
create) : > "$WORK/up" ;;
destroy) rm -f "$WORK/up" ;;
esac',
		'kldload' => ':',
		'logger' => ':',
		'route' => ':',
		'wg' => '[ -z "$FAKE_SETCONF_FAIL" ]',
		'xml' => 'case "$*" in
unesc) cat ;;
*"[Interface]"*) echo "[Interface]" ;;
*) printf "%s\n" $FAKE_ALLOWED ;;
esac'
	];
	foreach($fakes as $name => $body):
		$log = ($name === 'xml') ? '' : "echo \"$name \$*\" >> \"\$WORK/log\"\n";
		file_put_contents("$work/bin/$name","#!/bin/sh\n$log$body\n");
		chmod("$work/bin/$name",0700);
	endforeach;
	file_put_contents("$work/rc.subr",'load_rc_config() { :; }
configxml_get() { echo "$FAKE_ADDRESS"; }
run_rc_command() { eval "\$${1}_cmd"; }
');
	$script = str_replace(
		['. /etc/rc.subr','. /etc/configxml.subr','/sbin/ifconfig','/sbin/kldload','/sbin/route','/usr/bin/logger','/usr/bin/wg ','/usr/local/bin/xml'],
		[". $work/rc.subr",':',"$work/bin/ifconfig","$work/bin/kldload","$work/bin/route","$work/bin/logger","$work/bin/wg ","$work/bin/xml"],
		file_get_contents("$root/etc/rc.d/wireguard")
	);
	file_put_contents("$work/wireguard",$script);
	if($env['up'] ?? false) touch("$work/up");
	$environment = [
		'PATH' => getenv('PATH'),'WORK' => $work,'wireguard_dir' => "$work/etc",'wireguard_logfile' => "$work/wireguard.log",'configxml_file' => "$work/config.xml",
		'FAKE_ADDRESS' => $env['address'] ?? '10.99.0.1/24','FAKE_ALLOWED' => $env['allowed'] ?? '',
		'FAKE_SETCONF_FAIL' => ($env['setconf_fails'] ?? false) ? '1' : ''
	];
	$process = proc_open(['/bin/sh',"$work/wireguard",$command],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes,$work,$environment);
	$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	$status = proc_close($process);
	$config = "$work/etc/wg0.conf";
	$result = [
		'status' => $status,'output' => $output,
		'log' => is_file("$work/log") ? str_replace("$work/etc",'DIR',file_get_contents("$work/log")) : '',
		'up' => is_file("$work/up"),
		'events' => is_file("$work/wireguard.log") ? file_get_contents("$work/wireguard.log") : '',
		'config' => is_file($config),
		'config_mode' => is_file($config) ? fileperms($config) & 0777 : null,
		'dir_mode' => is_dir("$work/etc") ? fileperms("$work/etc") & 0777 : null
	];
	exec('rm -rf ' . escapeshellarg($work));
	return $result;
}
