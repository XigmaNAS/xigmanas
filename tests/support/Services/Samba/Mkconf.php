<?php
/*
	Mkconf.php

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
 *	Runs samba_mkconf_cmd of the Samba rc script with sh and returns what it asks XMLStarlet
 *	to do. The fake xml writes its arguments to a log, the query itself is not run.
 */
function samba_mkconf_query() : string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	$script = file_get_contents("$root/build/ports/samba422/files/xigmanas-samba.in");
	preg_match('/^samba_mkconf_cmd\(\) \{.*?^\}/ms',$script,$function);
	$work = sys_get_temp_dir() . '/samba-mkconf-' . bin2hex(random_bytes(6));
	mkdir($work,0700);
	file_put_contents("$work/xml",'#!/bin/sh
[ "$1" = unesc ] && exec cat
printf "%s\n" "$@" >> "' . $work . '/log"
');
	chmod("$work/xml",0700);
	$shell = implode("\n",[
		'samba_mkconf_user_shares() { :; }',
		"samba_config=$work/smb4.conf configxml_file=$work/config.xml",
		str_replace('/usr/local/bin/xml',"$work/xml",$function[0] ?? 'exit 1'),
		'samba_mkconf_cmd'
	]);
	$process = proc_open(['/bin/sh','-c',$shell],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes,$work,['PATH' => getenv('PATH')]);
	stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	proc_close($process);
	$log = is_file("$work/log") ? file_get_contents("$work/log") : '';
	exec('rm -rf ' . escapeshellarg($work));
	return $log;
}
