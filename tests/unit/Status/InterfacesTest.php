<?php
/*
	InterfacesTest.php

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

require_once __DIR__ . '/../../support/Status/Interfaces.php';

const IFCONFIG_LLA = "	inet6 fe80::5eff:fe00:5301%em0 prefixlen 64 scopeid 0x1";
const IFCONFIG_GUA = "	inet6 2001:db8::2 prefixlen 56";
const IFCONFIG_ULA = "	inet6 fd00:db8::2 prefixlen 64";
const IFCONFIG_IPV4 = "	inet 192.0.2.2 netmask 0xffffff00 broadcast 192.0.2.255";

describe('Status, Interfaces',function() {
	it('reads the IPv4 address and netmask',function() {
		$info = interface_info([IFCONFIG_IPV4]);
		expect($info)->toMatchArray(['ipaddr' => '192.0.2.2','subnet' => '255.255.255.0','status' => 'up'])
			->not->toHaveKey('ipv6addr');
	});

	it('reads the link-local IPv6 address without its zone',function() {
		expect(interface_info([IFCONFIG_IPV4,IFCONFIG_LLA]))->toMatchArray(['ipv6addr' => 'fe80::5eff:fe00:5301','ipv6subnet' => '64']);
	});

	it('shows a global address before the link-local one',function() {
		expect(interface_info([IFCONFIG_LLA,IFCONFIG_GUA]))->toMatchArray(['ipv6addr' => '2001:db8::2','ipv6subnet' => '56']);
	});

	it('lists every address with its prefix, global ones first',function() {
		$a_ipv6 = interface_info([IFCONFIG_LLA,IFCONFIG_ULA,IFCONFIG_GUA])['ipv6addresses'];
		expect(array_column($a_ipv6,'address'))->toBe(['2001:db8::2','fd00:db8::2','fe80::5eff:fe00:5301'])
			->and(array_column($a_ipv6,'prefixlen'))->toBe(['56','64','64'])
			->and(array_column($a_ipv6,'scope'))->toBe(['global','unique-local','link-local']);
	});

	it('leaves out addresses which cannot be used',function(string $line) {
		expect(array_column(interface_info([$line,IFCONFIG_LLA])['ipv6addresses'],'scope'))->toBe(['link-local']);
	})->with([
		'tentative' => ['	inet6 2001:db8::3 prefixlen 64 tentative'],
		'duplicated' => ['	inet6 2001:db8::3 prefixlen 64 duplicated'],
		'loopback' => ['	inet6 ::1 prefixlen 128']
	]);

	it('reads the address of a tunnel',function() {
		expect(interface_info(['	inet6 2001:db8::5 --> 2001:db8::6 prefixlen 128']))->toMatchArray(['ipv6addr' => '2001:db8::5','ipv6subnet' => '128']);
	});
});

describe('Console banner',function() {
	$label = 'LAN Network IPv6 Address: ';
	$indent = str_repeat(' ',strlen($label));

	it('shows every address which reaches beyond the link',function() use ($label,$indent) {
		expect(\Tests\Interfaces\banner_ipv6([IFCONFIG_LLA,IFCONFIG_ULA,IFCONFIG_GUA]))
			->toBe([$label . '2001:db8::2',$indent . 'fd00:db8::2']);
	});

	it('shows the link-local address only if there is no other',function() use ($label) {
		expect(\Tests\Interfaces\banner_ipv6([IFCONFIG_LLA]))->toBe([$label . 'fe80::5eff:fe00:5301']);
	});

	it('keeps the label without an address',function() use ($label) {
		expect(\Tests\Interfaces\banner_ipv6([IFCONFIG_IPV4]))->toBe([$label]);
	});

	it('prints nothing with IPv6 disabled',function() {
		expect(\Tests\Interfaces\banner_ipv6([IFCONFIG_GUA],false))->toBe([]);
	});
});

describe('Status, Interfaces page',function() {
	it('has a row with the prefix for every address',function() {
		$rows = \Tests\Interfaces\status_rows(interface_info([IFCONFIG_LLA,IFCONFIG_ULA,IFCONFIG_GUA]));
		expect($rows)->toBe([
			['ipv6addr','IPv6 Address','2001:db8::2/56'],
			['ipv6addr1','IPv6 Address','fd00:db8::2/64'],
			['ipv6addr2','IPv6 Link-Local Address','fe80::5eff:fe00:5301/64']
		]);
	});

	it('has no row without IPv6',function() {
		expect(\Tests\Interfaces\status_rows(interface_info([IFCONFIG_IPV4])))->toBe([]);
	});
});
