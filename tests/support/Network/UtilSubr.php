<?php
/*
	UtilSubr.php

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
 *	Runs a function of etc/util.subr with sh, ifconfig and netstat are replaced.
 *	$inet and $inet6 are the address lines ifconfig prints, $netstat what netstat prints.
 */
function util_subr(string $call,array $inet = [],array $inet6 = [],string $netstat = '') : string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	$work = sys_get_temp_dir() . '/util-subr-' . bin2hex(random_bytes(6));
	mkdir("$work/bin",0700,true);
	foreach(['inet' => $inet,'inet6' => $inet6] as $family => $addresses):
		file_put_contents("$work/$family","em0: flags=8843<UP,RUNNING> metric 0 mtu 1500\n" . implode('',array_map(fn($line) => "\t$family $line\n",$addresses)));
	endforeach;
	file_put_contents("$work/netstat",$netstat);
	$fakes = [
		//	"ifconfig em0 inet" or "ifconfig -f inet:cidr em0 inet"
		'ifconfig' => 'for family; do :; done; cat "$WORK/$family"',
		'netstat' => 'cat "$WORK/netstat"'
	];
	foreach($fakes as $name => $body):
		file_put_contents("$work/bin/$name","#!/bin/sh\n$body\n");
		chmod("$work/bin/$name",0700);
	endforeach;
	$script = str_replace(
		['/sbin/ifconfig','/usr/bin/netstat','/usr/local/bin/sipcalc'],
		["$work/bin/ifconfig","$work/bin/netstat",'false'],
		file_get_contents("$root/etc/util.subr")
	);
	file_put_contents("$work/util.subr",$script);
	$process = proc_open(['/bin/sh','-c',". $work/util.subr; $call"],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes,$work,['PATH' => getenv('PATH'),'WORK' => $work]);
	$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	proc_close($process);
	exec('rm -rf ' . escapeshellarg($work));
	return $output;
}
