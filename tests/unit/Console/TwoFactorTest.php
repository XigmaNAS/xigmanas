<?php
/*
	TwoFactorTest.php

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

require_once __DIR__ . '/../../support/Console/TwoFactor.php';

//	etc/rc.initial.totp
function two_accounts() : array {
	return [
		'u0' => ['name' => 'admin','enable' => '1','secret' => 'v1:a','recovery' => 'x,y','keys' => ['c1' => ['id' => 'i','key' => 'k']]],
		'u1001' => ['name' => 'maria','enable' => '1','keys' => ['c2' => ['id' => 'j','key' => 'l']]]
	];
}

it('only says so when no account uses it',function(mixed $entries) {
	$r = two_factor_reset($entries);
	expect($r['status'])->toBe(0)
		->and(calls_of($r,'message'))->toBe([['No account uses two-factor authentication.']])
		->and(calls_of($r,'menu'))->toBe([])
		->and(calls_of($r,'write_config'))->toBe([]);
})->with(['no entry' => [[]],'empty tag' => ['']]);

it('lists the accounts, and all of them if there are several',function() {
	$menu = calls_of(two_factor_reset(two_accounts()),'menu')[0];
	expect(array_column($menu,'item','tag'))->toBe([0 => 'admin',1001 => 'maria','all' => 'All accounts']);
	$one = array_slice(two_accounts(),0,1,true);
	expect(array_column(calls_of(two_factor_reset($one),'menu')[0],'tag'))->toBe(['0']);
});

it('removes app, passkeys and recovery codes of the selected account only',function() {
	$r = two_factor_reset(two_accounts(),'0');
	expect($r['config']['access']['totp'])->toBe(['u1001' => two_accounts()['u1001']])
		->and($r['config']['system']['password'])->toBe('hash')
		->and(calls_of($r,'write_config'))->toHaveCount(1)
		->and(calls_of($r,'log'))->toBe([['TOTP: Two-factor authentication of user admin reset from the console']])
		->and($r['blocked'])->toBeFalse();
});

it('reaches a portal user',function() {
	expect(array_keys(two_factor_reset(two_accounts(),'1001')['config']['access']['totp']))->toBe(['u0']);
});

it('can reset all accounts at once',function() {
	$r = two_factor_reset(two_accounts(),'all');
	expect($r['config']['access']['totp'])->toBe([])
		->and(calls_of($r,'log'))->toHaveCount(2)
		->and(calls_of($r,'write_config'))->toHaveCount(1);
});

it('changes nothing when it is cancelled',function(?string $choice,int $yesno) {
	$r = two_factor_reset(two_accounts(),$choice,$yesno);
	expect($r['config']['access']['totp'])->toBe(two_accounts())
		->and(calls_of($r,'write_config'))->toBe([])
		->and($r['blocked'])->toBeTrue();
})->with(['menu' => [null,0],'question answered no' => ['0',1],'question left with ESC' => ['0',255]]);

it('asks first, with No selected',function() {
	$question = calls_of(two_factor_reset(two_accounts(),'all'),'yesno')[0];
	expect($question[0])->toContain('admin, maria','The password is not changed.')
		->and($question[1])->toBeFalse();
});

it('escapes a name for the shell of the dialog',function() {
	$entries = ['u0' => ['name' => 'a"b$(id)`','enable' => '1']];
	$r = two_factor_reset($entries,'0');
	expect(calls_of($r,'menu')[0][0]['item'])->toBe('a\\"b\\$(id)\\`')
		->and(calls_of($r,'yesno')[0][0])->toContain('a\\"b\\$(id)\\`');
});
