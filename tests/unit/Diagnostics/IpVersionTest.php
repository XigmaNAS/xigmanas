<?php
/*
	IpVersionTest.php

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

require_once __DIR__ . '/../../support/Diagnostics/IpVersion.php';

//	the addresses of a name in the order the system prefers them
function ip_version(string $host,string $choice = '',array $addresses = []) : int {
	$GLOBALS['ip_hosts'] = [$host => $addresses];
	return \Tests\IpVersion\get_host_ipversion($host,$choice);
}

describe('IP version of ping and traceroute',function() {
	it('takes the selected version',function(string $choice,int $version) {
		expect(ip_version('nas.example',$choice,['192.0.2.1','2001:db8::1']))->toBe($version);
	})->with([['4',4],['6',6]]);

	it('takes the version of an address',function(string $host,int $version) {
		expect(ip_version($host))->toBe($version);
	})->with([
		'IPv4' => ['192.0.2.1',4],
		'IPv6' => ['2001:db8::1',6],
		'IPv6 with zone' => ['fe80::1%em0',6]
	]);

	it('takes the version the system prefers for a name',function(array $addresses,int $version) {
		expect(ip_version('host.example','',$addresses))->toBe($version);
	})->with([
		'only IPv4' => [['192.0.2.1'],4],
		'only IPv6' => [['2001:db8::1'],6],
		'both, IPv4 first' => [['192.0.2.1','2001:db8::1'],4],
		'both, IPv6 first' => [['2001:db8::1','192.0.2.1'],6],
		'unknown name' => [[],4]
	]);
});
