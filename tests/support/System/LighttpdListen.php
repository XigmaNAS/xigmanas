<?php
/*
	LighttpdListen.php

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
 *	Runs lighttpd_mkconf of etc/rc.d/lighttpd with sh. The configuration, the interface
 *	functions and the bind probe are replaced.
 */
function lighttpd_listen_conf(array $xml,string $unusable = '',bool $force_http = false) : string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	$script = file_get_contents("$root/etc/rc.d/lighttpd");
	// the heredocs have lines with "}", so a function ends where the next one starts
	preg_match('/^sslconfig\(\) \{.*?^\}/ms',$script,$ssl);
	$start = strpos($script,"\nlighttpd_mkconf()") + 1;
	$mkconf = substr($script,$start,strpos($script,"\nlighttpd_check()") - $start);
	$work = sys_get_temp_dir() . '/lighttpd-listen-' . bin2hex(random_bytes(6));
	mkdir($work,0700);
	$values = '';
	foreach($xml as $path => $value) {
		$values .= escapeshellarg($path) . ') echo ' . escapeshellarg($value) . ';;' . "\n";
	}
	$shell = implode("\n",[
		"configxml_get() { case \"\$1\" in\n$values esac; }",
		'configxml_isset() { [ -n "$( configxml_get "$1" )" ]; }',
		'configxml_get_count() { echo 0; }',
		'get_if() { echo "$1"; }',
		'get_ipaddr() { echo 0.0.0.0; }',
		'get_network() { :; }',
		'get_ipv6addr_nll() { :; }',
		'get_ipv6network_nll() { :; }',
		'lighttpd_can_bind() { [ "$1" != "$UNUSABLE" ]; }',
		"lighttpd_conf='$work/conf' lighttpd_forcehttpfile='$work/force'",
		$ssl[0],
		$mkconf,
		'lighttpd_mkconf'
	]);
	file_put_contents("$work/run.sh",$shell);
	if($force_http) {
		touch("$work/force");
	}
	exec('cd ' . escapeshellarg($work) . ' && UNUSABLE=' . escapeshellarg($unusable) . ' sh run.sh >/dev/null 2>&1');
	$conf = is_file("$work/conf") ? file_get_contents("$work/conf") : '';
	exec('rm -rf ' . escapeshellarg($work));
	return $conf;
}
