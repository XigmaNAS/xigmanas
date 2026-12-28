<?php
/*
	PageTest.php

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

//	no PHP warning while running the request
expect()->extend('toBeClean',function() {
	expect($this->value->warnings)->toBe([]);
	return $this;
});

const STORED = ['enable' => true,'address' => '10.99.0.1/24','port' => 51820,'privatekey' => PRIVATE_KEY];
const PHONE = ['uuid' => 'u1','enable' => true,'name' => 'phone','publickey' => PEER_KEY,'allowedips' => '10.99.0.2/32','endpoint' => '','keepalive' => '','presharedkey' => ''];
const SAVE = ['submit' => 'save','enable' => 'yes','address' => '10.99.0.1/24','port' => '51820'];
const NEW_PEER = ['Submit' => 'Add','uuid' => 'u9','enable' => 'yes','name' => 'laptop','publickey' => OTHER_KEY,'allowedips' => '10.99.0.3/32','endpoint' => '','keepalive' => '25','psk' => ''];

describe('settings, view',function() {
	it('shows the defaults before the first save',function() {
		$r = wireguard_request('settings');
		expect($r)->toBeClean()
			->and($r->arg('info.address','text'))->toBe('10.99.0.1/24')
			->and($r->arg('info.port','text'))->toBe('51820')
			->and($r->arg('info.publickey','text'))->toBe('Not created yet.')
			->and($r->buttons())->toBe(['edit','enable']);
	});
	it('shows the public key and never the private one',function() {
		$r = wireguard_request('settings',wireguard: STORED);
		expect($r->arg('info.publickey','text'))->toBe(PUBLIC_KEY)
			->and(json_encode([$r->calls,$r->html]))->not->toContain(PRIVATE_KEY)
			->and(wireguard_wg_log('args'))->not->toContain(PRIVATE_KEY)
			->and(wireguard_wg_log('stdin'))->toBe(PRIVATE_KEY . "\n");
	});
	it('warns only when enabled and stopped',function(bool $enable,bool $running,int $warnings) {
		$stored = STORED;
		if(!$enable) unset($stored['enable']);
		expect(wireguard_request('settings',wireguard: $stored,running: $running)->times('warning_box'))->toBe($warnings);
	})->with([
		'enabled and stopped' => [true,false,1],
		'enabled and running' => [true,true,0],
		'disabled and stopped' => [false,false,0]
	]);
});

describe('settings, save',function() {
	it('creates the private key on the first save',function() {
		$r = wireguard_request('settings',SAVE);
		expect($r)->toBeClean()
			->and($r->settings()['privatekey'])->toBe(PRIVATE_KEY)
			->and($r->times('write_config'))->toBe(1)
			->and($r->arg('rc_update_service','name'))->toBe('wireguard')
			->and($r->location)->toBe('Location: services_wireguard.php')
			->and($r->arg('validate_type','types'))->toBe(['string','port']);
	});
	it('replaces the key only on request',function(array $post,string $key) {
		$r = wireguard_request('settings',SAVE + $post,wireguard: ['privatekey' => OTHER_KEY] + STORED);
		expect($r->settings()['privatekey'])->toBe($key);
	})->with([
		'keep' => [[],OTHER_KEY],
		'new key pair' => [['newkey' => 'yes'],PRIVATE_KEY]
	]);
	it('saves nothing when an address is not valid',function(string $address) {
		$r = wireguard_request('settings',['address' => $address] + SAVE);
		expect($r->errors())->toHaveCount(1)
			->and($r->times('write_config'))->toBe(0)
			->and($r->times('rc_update_service'))->toBe(0)
			->and($r->arg('input.address','value'))->toBe($address);
	})->with(['10.99.0.1','10.99.0.1/33','nas/24','10.99.0.1/24,']);
	it('saves nothing when the port check of the system fails',function() {
		$r = wireguard_request('settings',SAVE,failing: ['validate_type']);
		expect($r->errors())->toBe(['invalid type'])->and($r->times('write_config'))->toBe(0);
	});
	it('saves nothing when wg(8) does not create a key',function() {
		$r = wireguard_request('settings',SAVE,wg: false);
		expect($r->errors())->toHaveCount(1)->and($r->times('write_config'))->toBe(0);
	});
});

describe('settings, buttons',function() {
	it('enables after the full validation',function() {
		$stored = STORED;
		unset($stored['enable']);
		$r = wireguard_request('settings',['submit' => 'enable'],wireguard: $stored);
		expect($r->settings()['enable'])->toBeTrue()->and($r->times('rc_update_service'))->toBe(1);
	});
	it('disables and keeps the rest',function() {
		$r = wireguard_request('settings',['submit' => 'disable'],wireguard: STORED);
		expect($r->settings()['enable'])->toBeFalse()
			->and($r->settings()['privatekey'])->toBe(PRIVATE_KEY)
			->and($r->times('rc_update_service'))->toBe(1);
	});
	it('does nothing on a button that does not apply',function(array $stored,string $button) {
		$r = wireguard_request('settings',['submit' => $button],wireguard: $stored);
		expect($r)->toBeClean()->and($r->times('write_config'))->toBe(0);
	})->with([
		'enable when enabled' => [STORED,'enable'],
		'disable when disabled' => [[],'disable'],
		'unknown' => [STORED,'x']
	]);
	it('opens the form on edit',function() {
		$r = wireguard_request('settings',['submit' => 'edit'],wireguard: STORED);
		expect($r->arg('input.address','value'))->toBe('10.99.0.1/24')
			->and($r->arg('checkbox.newkey','checked'))->toBeFalse()
			->and($r->buttons())->toBe(['save','cancel']);
	});
});

describe('peers',function() {
	$two = ['peer' => [PHONE,['uuid' => 'u2','name' => 'laptop','publickey' => OTHER_KEY,'allowedips' => '10.99.0.3/32']]];

	it('lists them by name, with a short key',function() use ($two) {
		$r = wireguard_request('peers',wireguard: $two);
		expect($r)->toBeClean()
			->and(strpos($r->html,'laptop'))->toBeLessThan(strpos($r->html,'phone'))
			->and($r->html)->toContain(substr(PEER_KEY,0,12) . '…')->not->toContain(PEER_KEY);
	});
	it('escapes what it shows',function() {
		$r = wireguard_request('peers',wireguard: ['peer' => [['name' => '<b>x'] + PHONE]]);
		expect($r->html)->toContain('&lt;b&gt;x')->not->toContain('<b>x');
	});
	it('enables, disables and toggles the selected ones',function(string $button,array $enabled) use ($two) {
		$r = wireguard_request('peers',['submit' => $button,'cbm' => ['u1','u2']],wireguard: $two);
		expect(array_column($r->peers(),'uuid'))->toBe(['u1','u2'])
			->and(array_map(fn($p) => isset($p['enable']),$r->peers()))->toBe($enabled)
			->and($r->times('write_config'))->toBe(1);
	})->with([
		'enable' => ['enable',[true,true]],
		'disable' => ['disable',[false,false]],
		'toggle' => ['toggle',[false,true]]
	]);
	it('marks a peer for deletion, without removing it yet',function(array $notify,int $mode) use ($two) {
		$r = wireguard_request('peers',['submit' => 'delete','cbm' => ['u1']],wireguard: $two,notify: $notify);
		expect($r->notify['u1'])->toBe($mode)->and($r->peers())->toHaveCount(2);
	})->with([
		'saved peer' => [[],UPDATENOTIFY_MODE_DIRTY],
		'changed peer' => [['u1' => UPDATENOTIFY_MODE_MODIFIED],UPDATENOTIFY_MODE_DIRTY],
		'peer not applied yet' => [['u1' => UPDATENOTIFY_MODE_NEW],UPDATENOTIFY_MODE_DIRTY_CONFIG]
	]);
	it('removes the marked peers and restarts the service on apply',function() use ($two) {
		$r = wireguard_request('peers',['apply' => 'Apply'],wireguard: $two,notify: ['u1' => UPDATENOTIFY_MODE_DIRTY]);
		expect(array_column($r->peers(),'uuid'))->toBe(['u2'])
			->and($r->arg('rc_update_service','name'))->toBe('wireguard')
			->and($r->notify)->toBe([]);
	});
});

describe('peer, form',function() {
	it('offers an enabled peer with a keepalive of 25',function() {
		$r = wireguard_request('peer');
		expect($r)->toBeClean()
			->and($r->arg('checkbox.enable','checked'))->toBeTrue()
			->and($r->arg('input.keepalive','value'))->toBe('25')
			->and($r->times('info.presharedkey'))->toBe(0)
			->and($r->times('checkbox.removepsk'))->toBe(0);
	});
	it('shows the stored peer and its pre-shared key',function() {
		$r = wireguard_request('peer',get: ['uuid' => 'u1'],wireguard: ['peer' => [['presharedkey' => PSK] + PHONE]]);
		expect($r->arg('input.name','value'))->toBe('phone')
			->and($r->arg('info.presharedkey','text'))->toBe(PSK)
			->and($r->times('checkbox.removepsk'))->toBe(1);
	});
	it('escapes the identifier that comes back from the browser',function() {
		//	an empty name keeps the form on screen
		$r = wireguard_request('peer',['uuid' => '"><script>x</script>','name' => ''] + NEW_PEER);
		expect($r->html)->toContain('value="&quot;&gt;&lt;script&gt;x&lt;/script&gt;"')->not->toContain('<script>x');
	});
	it('goes back to the list on cancel',function() {
		$r = wireguard_request('peer',['Cancel' => 'Cancel'] + NEW_PEER);
		expect($r->location)->toBe('Location: services_wireguard_peer.php')->and($r->times('write_config'))->toBe(0);
	});
});

describe('peer, save',function() {
	it('adds a peer and waits for apply',function() {
		$r = wireguard_request('peer',['allowedips' => '10.99.0.3/32, fd00::3/128'] + NEW_PEER,wireguard: ['peer' => [PHONE]]);
		expect($r)->toBeClean()
			->and($r->peers())->toHaveCount(2)
			->and($r->peers()[1]['allowedips'])->toBe('10.99.0.3/32,fd00::3/128')
			->and($r->peers()[1]['enable'])->toBeTrue()
			->and($r->notify)->toBe(['u9' => UPDATENOTIFY_MODE_NEW])
			->and($r->times('rc_update_service'))->toBe(0);
	});
	it('changes a peer, which may keep its own key',function() {
		$post = ['uuid' => 'u1','name' => 'new name','publickey' => PEER_KEY] + NEW_PEER;
		unset($post['enable']);
		$r = wireguard_request('peer',$post,wireguard: ['peer' => [PHONE]]);
		expect($r->peers())->toHaveCount(1)
			->and($r->peers()[0]['name'])->toBe('new name')
			->and($r->peers()[0])->not->toHaveKey('enable')
			->and($r->notify)->toBe(['u1' => UPDATENOTIFY_MODE_MODIFIED]);
	});
	it('removes line breaks, they would add lines to wg0.conf',function() {
		$r = wireguard_request('peer',['name' => "a\r\nb"] + NEW_PEER);
		expect($r->peers()[0]['name'])->toBe('ab');
	});
	it('saves nothing when a field is not valid',function(string $field,string $value) {
		$r = wireguard_request('peer',[$field => $value] + NEW_PEER,wireguard: ['peer' => [PHONE]]);
		expect($r->errors())->toHaveCount(1)
			->and($r->times('write_config'))->toBe(0)
			->and($r->peers())->toHaveCount(1);
	})->with([
		'no name' => ['name',' '],
		'short key' => ['publickey','abc='],
		'key of another peer' => ['publickey',PEER_KEY],
		'allowed IPs without prefix' => ['allowedips','10.99.0.3'],
		'no allowed IPs' => ['allowedips',''],
		'endpoint without port' => ['endpoint','vpn.example.com'],
		'keepalive too big' => ['keepalive','65536'],
		'keepalive not a number' => ['keepalive','x']
	]);
});

describe('peer, pre-shared key',function() {
	it('keeps, takes, creates or removes it',function(array $post,string $psk) {
		$post += ['uuid' => 'u1','publickey' => PEER_KEY];
		$r = wireguard_request('peer',$post + NEW_PEER,wireguard: ['peer' => [['presharedkey' => OTHER_KEY] + PHONE]]);
		expect($r)->toBeClean()->and($r->peers()[0]['presharedkey'])->toBe($psk);
	})->with([
		'keep' => [[],OTHER_KEY],
		'typed in' => [['psk' => PSK],PSK],
		'create' => [['newpsk' => 'yes'],PSK],
		'remove' => [['removepsk' => 'yes'],'']
	]);
	it('saves nothing on a wrong or double choice',function(array $post,bool $wg) {
		$r = wireguard_request('peer',$post + NEW_PEER,wg: $wg);
		expect($r->errors())->toHaveCount(1)->and($r->times('write_config'))->toBe(0);
	})->with([
		'not a key' => [['psk' => 'secret'],true],
		'typed in and create' => [['psk' => PSK,'newpsk' => 'yes'],true],
		'typed in and remove' => [['psk' => PSK,'removepsk' => 'yes'],true],
		'wg(8) fails' => [['newpsk' => 'yes'],false]
	]);
});
