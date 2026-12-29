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

$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
spl_autoload_register(function(string $class) use ($root) {
	$file = "$root/etc/inc/" . str_replace('\\','/',$class) . '.php';
	if((str_starts_with($class,'common\\properties\\') || str_starts_with($class,'services\\ntpd\\')) && is_file($file)) require_once $file;
});

use services\ntpd\setting_properties;

it('accepts addresses and networks and removes extra spaces',function() {
	expect(setting_properties::filter_networks(' 192.168.1.0/24   10.0.0.1 fd00::/64 '))->toBe('192.168.1.0/24 10.0.0.1 fd00::/64')
		->and(setting_properties::filter_networks(''))->toBe('');
});

it('rejects anything else',function(string $value) {
	expect(setting_properties::filter_networks($value))->toBeNull();
})->with(['host.example.com','192.168.1.0/33','fd00::/129','192.168.1.0/','192.168.1.0/-1','192.168.1.0/24/1','10.0.0.1;reboot','300.0.0.1']);

it('filters the form field with the callback',function() {
	$allow = (new setting_properties())->get_allow();
	expect($allow->validate_value('  10.0.0.1   fd00::/64 '))->toBe('10.0.0.1 fd00::/64')
		->and($allow->validate_value(''))->toBe('')
		->and($allow->validate_value('192.168.1.0/33'))->toBeNull();
});
