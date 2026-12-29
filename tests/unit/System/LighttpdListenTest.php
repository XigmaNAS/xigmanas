<?php
/*
	LighttpdListenTest.php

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

require_once __DIR__ . '/../../support/System/LighttpdListen.php';

const LISTEN_XML = [
	'//interfaces/lan/if' => 'em0','//interfaces/lan/ipaddr' => '192.168.1.250','//interfaces/lan/subnet' => '24',
	'//interfaces/opt1/enable' => '1','//interfaces/opt1/if' => 'em1','//interfaces/opt1/ipaddr' => '10.0.0.5','//interfaces/opt1/subnet' => '24'
];

it('listens only on the LAN by default',function() {
	$conf = lighttpd_listen_conf(LISTEN_XML);
	expect($conf)->toContain('server.bind = "192.168.1.250"')->not->toContain('10.0.0.5');
});

it('adds a socket and the allowed network for a selected interface',function() {
	$conf = lighttpd_listen_conf(LISTEN_XML + ['//system/webgui/listeninterfaces' => 'opt1']);
	expect($conf)->toContain('$SERVER["socket"] == "10.0.0.5:80" { }','"10.0.0.5/24"');
});

it('leaves out an address which cannot be used',function() {
	$conf = lighttpd_listen_conf(LISTEN_XML + ['//system/webgui/listeninterfaces' => 'opt1'],'10.0.0.5');
	expect($conf)->toContain('server.bind = "192.168.1.250"')->not->toContain('10.0.0.5');
});

const LISTEN_OPT1 = LISTEN_XML + ['//system/webgui/listeninterfaces' => 'opt1'];
const LISTEN_OPT1_IPV6 = LISTEN_OPT1 + ['//interfaces/opt1/ipv6_enable' => '1','//interfaces/opt1/ipv6addr' => 'fd00::5','//interfaces/opt1/ipv6subnet' => '64'];

it('uses TLS on the sockets with HTTPS',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1 + ['//system/webgui/protocol' => 'https']);
	expect($conf)->toContain("\$SERVER[\"socket\"] == \"10.0.0.5:443\" {\nssl.engine = \"enable\"");
});

it('uses the configured port',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1 + ['//system/webgui/port' => '8080']);
	expect($conf)->toContain('$SERVER["socket"] == "10.0.0.5:8080" { }');
});

it('adds the IPv6 address and network of an interface',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1_IPV6);
	expect($conf)->toContain('$SERVER["socket"] == "10.0.0.5:80" { }','$SERVER["socket"] == "[fd00::5]:80" { }','"fd00::5/64"');
});

it('keeps IPv4 when the IPv6 address cannot be used',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1_IPV6,'[fd00::5]');
	expect($conf)->toContain('"10.0.0.5:80"')->not->toContain('fd00::5');
});

it('ignores a selected interface which is disabled',function() {
	$xml = LISTEN_OPT1;
	unset($xml['//interfaces/opt1/enable']);
	expect(lighttpd_listen_conf($xml))->not->toContain('10.0.0.5');
});

it('listens only on the LAN when HTTP is forced from the console',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1,'',true);
	expect($conf)->toContain('server.bind = "192.168.1.250"')->not->toContain('10.0.0.5');
});

it('does not add the interface networks to an own Hosts Allow list',function() {
	$conf = lighttpd_listen_conf(LISTEN_OPT1 + ['//system/webgui/hostsallow' => '172.16.0.0/16']);
	expect($conf)->toContain('"172.16.0.0/16"')->not->toContain('"10.0.0.5/24"');
});
