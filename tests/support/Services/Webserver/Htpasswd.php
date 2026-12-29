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
 *	Runs etc/rc.d/websrv_htpasswd with sh. rc.subr, configxml.subr, chown and xml are replaced.
 *	$former is the content of a file which is already there. Returns the content of the file
 *	afterwards, null when there is none.
 */
function websrv_htpasswd(bool $server,bool $authentication,?string $former = null) : ?string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	$work = sys_get_temp_dir() . '/websrv-htpasswd-' . bin2hex(random_bytes(6));
	mkdir("$work/bin",0700,true);
	$file = "$work/.websrv_htpasswd";
	if(!is_null($former)):
		file_put_contents($file,$former);
	endif;
	$fakes = [
		'chown' => ':',
		'xml' => '[ "$1" = unesc ] && exec cat; echo "ana:hash"'
	];
	foreach($fakes as $name => $body):
		file_put_contents("$work/bin/$name","#!/bin/sh\n$body\n");
		chmod("$work/bin/$name",0700);
	endforeach;
	$isset = array_filter([$server ? '//websrv/enable' : null,$authentication ? '//websrv/authentication/enable' : null]);
	file_put_contents("$work/rc.subr",'');
	file_put_contents("$work/configxml.subr",'configxml_isset() { case "$1" in ' .
		implode('',array_map(fn(string $path) => "$path) return 0 ;; ",$isset)) . '*) return 1 ;; esac; }
configxml_get() { echo "' . $work . '"; }
');
	$script = str_replace(
		['/etc/rc.subr','/etc/configxml.subr','/usr/sbin/chown','/usr/local/bin/xml'],
		["$work/rc.subr","$work/configxml.subr","$work/bin/chown","$work/bin/xml"],
		file_get_contents("$root/etc/rc.d/websrv_htpasswd")
	);
	file_put_contents("$work/script",$script);
	exec('sh ' . escapeshellarg("$work/script") . ' start 2>&1',$output,$status);
	$content = is_file($file) ? file_get_contents($file) : null;
	exec('rm -rf ' . escapeshellarg($work));
	expect($status)->toBe(0);
	return $content;
}
