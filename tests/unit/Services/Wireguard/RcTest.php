<?php
/*
	RcTest.php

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

require_once __DIR__ . '/../../../support/Services/Wireguard/Rc.php';

//	etc/rc.d/wireguard
it('starts the interface in order, with a file only root can read',function() {
	$r = wireguard_rc('start');
	expect($r['status'])->toBe(0)
		->and($r['log'])->toBe("ifconfig wg0\nkldload -n if_wg\nifconfig wg0 create\nwg setconf wg0 DIR/wg0.conf\nifconfig wg0 inet 10.99.0.1/24 alias\nifconfig wg0 up\nlogger -t wireguard -p daemon.notice Started WireGuard VPN on wg0.\n")
		->and($r['config_mode'])->toBe(0600)
		->and($r['dir_mode'])->toBe(0700);
});

it('sets every address, IPv4 and IPv6',function() {
	$r = wireguard_rc('start',['address' => '10.99.0.1/24,10.98.0.1/24,fd00::1/64']);
	expect($r['log'])->toContain("inet 10.99.0.1/24 alias\n","inet 10.98.0.1/24 alias\n","inet6 fd00::1/64\n");
});

it('adds a route for every allowed IP, never a default route',function() {
	$r = wireguard_rc('start',['allowed' => '10.99.0.2/32,fd00::2/128 0.0.0.0/0,::/0']);
	preg_match_all('/^route .*$/m',$r['log'],$routes);
	expect($routes[0])->toBe(['route -q add -inet -net 10.99.0.2/32 -interface wg0','route -q add -inet6 -net fd00::2/128 -interface wg0'])
		->and($r['output'])->toContain('no route added for 0.0.0.0/0','no route added for ::/0');
});

it('removes the interface again when wg(8) rejects the configuration',function() {
	$r = wireguard_rc('start',['setconf_fails' => true]);
	expect($r['status'])->toBe(1)->and($r['up'])->toBeFalse()->and($r['log'])->not->toContain('alias')
		->and($r['log'])->toContain('logger -t wireguard -p daemon.err wg(8) rejected the configuration');
});

it('does nothing when it is already running',function() {
	$r = wireguard_rc('start',['up' => true]);
	expect($r['log'])->toBe("ifconfig wg0\n")->and($r['output'])->toContain('already running');
});

it('stops the interface and removes the configuration file',function() {
	$r = wireguard_rc('stop',['up' => true]);
	expect($r['log'])->toContain('ifconfig wg0 destroy','daemon.notice Stopped WireGuard VPN on wg0.')->and($r['up'])->toBeFalse()->and($r['config'])->toBeFalse();
});

it('reports the state',function(bool $up,int $status) {
	expect(wireguard_rc('status',['up' => $up])['status'])->toBe($status);
})->with([[true,0],[false,1]]);

//	Diagnostics > Log > WireGuard
it('writes its events with date and time to its own log',function() {
	expect(wireguard_rc('start')['events'])->toMatch('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d Started WireGuard VPN on wg0\.\n$/')
		->and(wireguard_rc('stop',['up' => true])['events'])->toContain('Stopped WireGuard VPN on wg0.')
		->and(wireguard_rc('start',['setconf_fails' => true])['events'])->toContain('rejected the configuration');
});
