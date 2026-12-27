<?php
/*
	HostTargetTest.php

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

//	get_host_target_kind() of etc/inc/util.inc and hostTargetKind() of www/js/gui.js
function host_target_source(string $file,string $pattern) : string {
	preg_match($pattern,file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3)) . $file),$m);
	return str_replace("\r",'',$m[0]);
}

function host_targets() : array {
	return json_decode(file_get_contents(__DIR__ . '/../../support/Diagnostics/targets.json'),true);
}

describe('target of ping and traceroute',function() {
	it('is recognised by the server',function(string $host,?int $kind) {
		if(!function_exists('get_host_target_kind')):
			eval(host_target_source('/etc/inc/util.inc','/^function get_host_target_kind\(.*?^\}\r?\n/ms'));
		endif;
		expect(get_host_target_kind($host))->toBe($kind);
	})->with(host_targets());

	it('is recognised the same way by the browser',function() {
		$script = host_target_source('/www/js/gui.js','/^function hostTargetKind\(.*?^\}\r?\n/ms')
			. 'process.stdout.write(JSON.stringify(' . json_encode(host_targets()) . '.map(c => [c[0],hostTargetKind(c[0])])));';
		$answer = shell_exec('node -e ' . escapeshellarg($script));
		expect(json_decode((string)$answer,true))->toBe(host_targets());
	})->skip(fn() => trim((string)shell_exec('command -v node')) === '','needs node');
});

//	the POST block of a page with fake helpers, evaluated in the namespace of the stubs
function submit_target(string $page,array $post) : array {
	if(!function_exists('Tests\HostForm\gtext')):
		eval('namespace Tests\HostForm; function gtext($s) { return $s; } function do_input_validation($data,$fields,$names,&$errors) { $errors ??= []; } function get_interface_addr() { return null; }'
			. ' function get_host_ipversion($host,$choice) { return $choice ? (int)$choice : 4; }');
		eval('namespace Tests\HostForm; ' . host_target_source('/etc/inc/util.inc','/^function get_host_target_kind\(.*?^\}\r?\n/ms'));
	endif;
	$block = host_target_source("/www/diag_$page.php","/^\\\$do_$page = false;.*?(?=^\\\$pgtitle)/ms");
	$run = static function(array $_post,string $_block,string $_name) : array {
		$_POST = $_post;
		$input_errors = [];
		$do_ping = $do_traceroute = false;
		eval('namespace Tests\HostForm; ' . $_block);
		return ['errors' => $input_errors ?? [],'sent' => ${"do_$_name"},'target' => $target,'cmd' => $cmd ?? ''];
	};
	try {
		return $run($post,$block,$page);
	} finally {
		$_POST = [];
	}
}

describe('form of ping and traceroute',function() {
	it('runs the command for a valid target and trims it',function(string $page) {
		$result = submit_target($page,['target' => '  nas.example ','ipversion' => '','count' => '3','max_ttl' => '3','interface' => 'lan']);
		expect($result['sent'])->toBeTrue()
			->and($result['target'])->toBe('nas.example')
			->and($result['cmd'])->toContain("'nas.example'");
	})->with(['ping','traceroute']);

	it('keeps the target and runs nothing',function(string $page,string $target,string $ipversion,string $error) {
		$result = submit_target($page,['target' => $target,'ipversion' => $ipversion,'count' => '3','max_ttl' => '3','interface' => 'lan']);
		expect($result['sent'])->toBeFalse()
			->and($result['target'])->toBe($target)
			->and($result['errors'])->toBe([$error]);
	})->with(['ping','traceroute'])->with([
		'mistyped address' => ['999.999.1.1','','The target is not a valid IP address or host name.'],
		'looks like an option' => ['-f','','The target is not a valid IP address or host name.'],
		'IPv4 with IPv6 selected' => ['192.0.2.1','6','The target address does not match the selected IP version.']
	]);
});
