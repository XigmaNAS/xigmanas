<?php
/*
	MenuTest.php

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

require_once __DIR__ . '/../../support/Console/Menu.php';

//	etc/rc.initial
it('numbers the entries without gaps',function() {
	$numbers = array_keys(console_menu([])['entries']);
	sort($numbers);
	expect($numbers)->toBe([1,2,3,4,5,6,7,8,10,11,12,13,14]);
});

it('opens the keyboard map with 13',function() {
	$r = console_menu(['13']);
	expect($r['entries'][13])->toBe('Console Keyboard Map')
		->and($r['called'])->toBe(['rc.initial.keymap']);
});

it('opens the reset of two-factor authentication with 14',function() {
	$r = console_menu(['14']);
	expect($r['entries'][14])->toBe('Reset Two-Factor Authentication')
		->and($r['called'])->toBe(['rc.initial.totp']);
});

it('does not reset two-factor authentication on a LiveCD with little memory',function() {
	expect(console_menu(['14'],'x64-liveCD',true)['called'])->toBe([]);
});

it('does not know the old number any more',function() {
	expect(console_menu(['20'])['called'])->toBe([]);
});

it('offers only the standard keyboard map on a LiveCD with little memory',function() {
	$r = console_menu(['13'],'x64-liveCD',true);
	expect($r['entries'][13])->toBe('Console Keyboard Map')
		->and($r['called'])->toBe(['kbdmap']);
});
