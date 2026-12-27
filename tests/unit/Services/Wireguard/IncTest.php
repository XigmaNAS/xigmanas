<?php
/*
	IncTest.php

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

require_once __DIR__ . '/../../../support/Services/Wireguard/Page.php';

//	the real functions of etc/inc/wireguard.inc
beforeAll(function() { wireguard_stub_dir(); });

it('accepts only 32 bytes in base64 as a key',function(mixed $key,bool $valid) {
	expect(wireguard_key_is_valid($key))->toBe($valid);
})->with([
	[str_repeat('a',43) . '=',true],[str_repeat('+',21) . str_repeat('/',22) . '=',true],
	[str_repeat('a',44),false],[str_repeat('a',42) . '=',false],[null,false]
]);

it('accepts addresses with a prefix length',function(mixed $cidr,bool $valid) {
	expect(wireguard_cidr_is_valid($cidr))->toBe($valid);
})->with([
	['10.99.0.1/24',true],['0.0.0.0/0',true],['fd00::1/128',true],
	['10.99.0.1',false],['10.99.0.1/33',false],['fd00::1/129',false],['10.99.0.256/24',false],
	['10.99.0.1/24/8',false],['10.99.0.1/-1',false],['host/24',false],[null,false]
]);

it('accepts lists of addresses',function(mixed $list,bool $valid) {
	expect(wireguard_cidr_list_is_valid($list))->toBe($valid);
})->with([
	['10.99.0.2/32, fd00::2/128',true],['',false],['10.99.0.2/32,',false],['10.99.0.2/32,x',false],[null,false]
]);

it('accepts a host and a port as endpoint',function(mixed $endpoint,bool $valid) {
	expect(wireguard_endpoint_is_valid($endpoint))->toBe($valid);
})->with([
	['vpn.example.com:51820',true],['192.0.2.1:1',true],['[2001:db8::1]:65535',true],
	['vpn.example.com',false],['vpn.example.com:0',false],['vpn.example.com:65536',false],
	['2001:db8::1:51820',false],['[nas]:51820',false],['a b:51820',false],[null,false]
]);

//	"$" in a regular expression also matches before a final line break
it('rejects a final line break',function(string $check,string $value) {
	expect($check($value))->toBeFalse();
})->with([
	'key' => ['wireguard_key_is_valid',str_repeat('a',43) . "=\n"],
	'address' => ['wireguard_cidr_is_valid',"10.99.0.1/24\n"],
	'endpoint' => ['wireguard_endpoint_is_valid',"vpn.example.com:51820\n"]
]);

it('takes the line breaks out of a value',function() {
	expect(wireguard_clean(" a\r\nb "))->toBe('ab')->and(wireguard_clean(['x']))->toBe('');
});

it('asks wg(8) for no public key of something that is not a key',function() {
	expect(wireguard_pubkey('nonsense'))->toBeNull();
});

//	Diagnostics > Information > WireGuard
it('reads one value per peer of the running interface',function() {
	expect(wireguard_show('transfer'))->toBe([PEER_KEY => ['2048','5242880'],OTHER_KEY => ['0','0']])
		->and(wireguard_wg_log('args'))->toContain('show wg0 transfer');
});

it('writes bytes with their unit',function(int $bytes,string $text) {
	expect(wireguard_bytes($bytes))->toBe($text);
})->with([[0,'0 B'],[1023,'1023 B'],[1024,'1.0 KiB'],[5242880,'5.0 MiB']]);

it('writes the time since a handshake',function(int $seconds,string $text) {
	expect(wireguard_age($seconds))->toBe($text);
})->with([[-3,'0 s ago'],[59,'59 s ago'],[60,'1 min 0 s ago'],[108,'1 min 48 s ago'],[3660,'1 h 1 min ago'],[86400,'1 d ago']]);

it('shows the state of each peer',function() {
	$peers = [
		['enable' => true,'name' => 'phone','publickey' => PEER_KEY],
		['enable' => true,'name' => 'laptop','publickey' => OTHER_KEY],
		['name' => 'old','publickey' => PUBLIC_KEY],
		['enable' => true,'name' => 'new','publickey' => PSK]
	];
	$text = wireguard_info_text($peers,wireguard_show('latest-handshakes'),wireguard_show('transfer'),wireguard_show('endpoints'),1090);
	[$phone,$laptop,$old,$new] = explode("\n\n",$text);
	expect($phone)->toContain('Peer: phone','Latest Handshake: 1 min 30 s ago','Connects From: 192.0.2.7:40000','Received: 2.0 KiB','Sent: 5.0 MiB')
		->and($laptop)->toContain('Latest Handshake: Never','Connects From: Unknown')
		->and($old)->toContain('Disabled.')
		->and($new)->toContain('Not active.');
});

it('says when there are no peers',function() {
	expect(wireguard_info_text([],[],[],[],0))->toBe('No peers are configured.');
});
