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

require_once __DIR__ . '/../../support/Diagnostics/NtpInfo.php';

//	www/diag_infos_ntpd.php
it('says that the server is disabled and runs nothing',function() {
	expect(ntp_info([]))->toBe('NTP server is disabled.')
		->and($GLOBALS['ntp_commands'])->toBeEmpty();
});

it('says that an enabled server is not running',function() {
	expect(ntp_info(['enable' => true],false))->toBe('NTP server is enabled but it is not running.')
		->and($GLOBALS['ntp_commands'])->toBe(['/etc/rc.d/ntpd onestatus']);
});

it('shows the peers as ntpq prints them',function() {
	$peers = ['     remote           refid      st','==========','*ntp.example.com .GPS.          1'];
	expect(ntp_info(['enable' => true],true,$peers))
		->toStartWith('Updated: ')
		->toEndWith("\n\n" . implode("\n",$peers))
		->and($GLOBALS['ntp_commands'])->toBe(['/etc/rc.d/ntpd onestatus','/usr/bin/ntpq -p 2>&1']);
});
