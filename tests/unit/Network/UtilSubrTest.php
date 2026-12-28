<?php
/*
	UtilSubrTest.php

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

require_once __DIR__ . '/../../support/Network/UtilSubr.php';

//	etc/util.subr, used by rc.d/lighttpd, hosts and syslogd when the LAN uses DHCP
const LAN_ADDRESS = '10.0.2.15 netmask 0xffffff00 broadcast 10.0.2.255';
const ALIAS_ADDRESS = '10.0.2.52 netmask 0xffffffff broadcast 10.0.2.52';

it('returns the address of the interface',function() {
	expect(util_subr('get_ipaddr inet em0',[LAN_ADDRESS]))->toBe("10.0.2.15\n");
});

it('returns only the first address when the interface has an alias',function() {
	expect(util_subr('get_ipaddr inet em0',[LAN_ADDRESS,ALIAS_ADDRESS]))->toBe("10.0.2.15\n");
});

it('returns only the network of the first address when the interface has an alias',function() {
	expect(util_subr('get_network inet em0',['10.0.2.15/24 broadcast 10.0.2.255','10.0.2.52/32 broadcast 10.0.2.52']))->toBe("10.0.2.15/24\n");
});

it('skips CARP addresses',function() {
	expect(util_subr('get_ipaddr inet em0',['10.0.2.90 netmask 0xffffff00 vhid 1',LAN_ADDRESS,ALIAS_ADDRESS]))->toBe("10.0.2.15\n");
});

it('returns the first IPv6 address',function() {
	expect(util_subr('get_ipaddr inet6 em0',[],['fd00::15 prefixlen 64','fd00::52 prefixlen 128']))->toBe("fd00::15\n");
});

it('asks netstat when ifconfig shows no address',function() {
	expect(util_subr('get_ipaddr inet em0',[],[],"em0 1500 10.0.2.0/24 10.0.2.15 1 0\n"))->toBe("10.0.2.15\n");
});
