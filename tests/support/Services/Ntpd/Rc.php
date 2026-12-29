<?php
/*
	Htpasswd.php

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
 *	Runs etc/rc.d/ntpd and etc/rc.d/ntpdate with sh. rc.subr, the configuration and every
 *	system command are replaced.
 */
function ntp_script(string $script,string $command,array $config,array $fakes = []) : array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	$work = sys_get_temp_dir() . '/ntpd-rc-' . bin2hex(random_bytes(6));
	mkdir("$work/config",0700,true);
	foreach($config as $xpath => $value):
		file_put_contents("$work/config/" . preg_replace('/[^A-Za-z0-9]/','_',$xpath),$value);
	endforeach;
//	configxml answers from one file for each XPath expression, XigmaNAS has no md5sum
	file_put_contents("$work/rc.subr",'load_rc_config() { :; }
configxml_file_of() { printf %s "$1" | tr -c \'A-Za-z0-9\' _; }
configxml_isset() { [ -f "$WORK/config/$( configxml_file_of "$1" )" ]; }
configxml_get() { cat "$WORK/config/$( configxml_file_of "$1" )" 2>/dev/null; echo; }
configxml_get_count() { _i=0; while configxml_isset "$1[$(( _i + 1 ))]"; do _i=$(( _i + 1 )); done; echo ${_i}; }
run_rc_command() { rc_flags="${ntpdate_flags}"; eval "\$${1}_cmd"; }
');
	foreach(['pgrep' => 'false','ntpdate' => 'echo "$*" >> "$WORK/ntpdate.log"',...$fakes] as $name => $body):
		file_put_contents("$work/$name","#!/bin/sh\n$body\n");
		chmod("$work/$name",0700);
	endforeach;
	file_put_contents("$work/script",str_replace(
		['. /etc/rc.subr','. /etc/configxml.subr','/bin/pgrep'],
		[". $work/rc.subr",':',"$work/pgrep"],
		file_get_contents("$root/etc/rc.d/$script")
	));
	$environment = ['PATH' => "$work:" . getenv('PATH'),'WORK' => $work,'ntpd_conffile' => "$work/etc/ntp.conf",'ntpd_dbdir' => "$work/db",'ntpdate_program' => "$work/ntpdate"];
	$process = proc_open(['/bin/sh',"$work/script",$command],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes,$work,$environment);
	$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	$status = proc_close($process);
	$result = [
		'status' => $status,'output' => $output,
		'config' => is_file("$work/etc/ntp.conf") ? file("$work/etc/ntp.conf",FILE_IGNORE_NEW_LINES) : [],
		'ntpdate' => is_file("$work/ntpdate.log") ? file_get_contents("$work/ntpdate.log") : ''
	];
	exec('rm -rf ' . escapeshellarg($work));
	return $result;
}

function ntpd_conf(array $config) : array {
	return ntp_script('ntpd','mkconf',$config)['config'];
}

//	the time synchronization entry etc/rc.d/cron writes into the crontab
function ntp_crontab(array $config) : string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	preg_match('/^mkconf_ntp\(\) \{.*?^\}/ms',file_get_contents("$root/etc/rc.d/cron"),$function);
	$shell = 'cron_config=/dev/stdout
configxml_isset() { case " $SET " in *" $1 "*) return 0;; esac; return 1; }
configxml_get() { echo 300; }
' . $function[0] . "\nmkconf_ntp";
	$process = proc_open(['/bin/sh','-c',$shell],[1 => ['pipe','w']],$pipes,null,['PATH' => getenv('PATH'),'SET' => implode(' ',$config)]);
	$output = stream_get_contents($pipes[1]);
	proc_close($process);
	return $output;
}
