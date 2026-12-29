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

require_once __DIR__ . '/../../../support/Services/Ntpd/Rc.php';

$client = ['//system/ntp/enable' => '1','//system/ntp/timeservers' => 'pool.ntp.org time.example.com'];

//	etc/rc.d/ntpd
it('takes the upstream servers from System > General',function() use ($client) {
	expect(ntpd_conf($client))
		->toContain('pool pool.ntp.org iburst')
		->toContain('server time.example.com iburst');
});

it('has no upstream server while NTP is disabled in System > General',function() {
	$config = ntpd_conf(['//system/ntp/timeservers' => 'pool.ntp.org']);
	expect(preg_grep('/^(pool|server) /',$config))->toBeEmpty();
});

it('lets every client ask for the time but not query or change the server',function() {
	expect(ntpd_conf([]))->toContain('restrict default limited kod nomodify notrap nopeer noquery');
});

it('ignores clients outside the allowed networks',function() {
	expect(ntpd_conf(['//ntpd/allow' => '192.168.1.0/24 10.1.2.3 172.16.0.0/12 fd00::/64 fd00::1']))
		->toContain('restrict default ignore')
		->toContain('restrict source nomodify notrap noquery')
		->toContain('restrict 192.168.1.0 mask 255.255.255.0 nomodify notrap nopeer noquery')
		->toContain('restrict 10.1.2.3 mask 255.255.255.255 nomodify notrap nopeer noquery')
		->toContain('restrict 172.16.0.0 mask 255.240.0.0 nomodify notrap nopeer noquery')
		->toContain('restrict fd00:: mask ffff:ffff:ffff:ffff:0:0:0:0 nomodify notrap nopeer noquery')
		->toContain('restrict fd00::1 mask ffff:ffff:ffff:ffff:ffff:ffff:ffff:ffff nomodify notrap nopeer noquery');
});

it('serves the system clock without upstream only on request',function() {
	expect(ntpd_conf([]))->not->toContain('tos orphan 10')
		->and(ntpd_conf(['//ntpd/localclock' => '1']))->toContain('tos orphan 10');
});

it('appends the additional parameters line by line',function() {
	$config = ntpd_conf(['//ntpd/auxparam[1]' => 'leapfile /etc/leap','//ntpd/auxparam[2]' => 'broadcast 192.168.1.255']);
	expect(array_slice($config,-2))->toBe(['leapfile /etc/leap','broadcast 192.168.1.255']);
});

//	etc/rc.d/ntpdate
it('sets the date while the NTP server is not running',function() use ($client) {
	$result = ntp_script('ntpdate','start',$client);
	expect($result['status'])->toBe(0)
		->and($result['ntpdate'])->toContain('pool.ntp.org time.example.com');
});

it('leaves the clock to a running NTP server',function() use ($client) {
	$result = ntp_script('ntpdate','start',$client,['pgrep' => 'true']);
	expect($result['status'])->toBe(0)
		->and($result['ntpdate'])->toBe('');
});

//	etc/rc.d/cron
it('schedules the periodic synchronization only without NTP server',function() {
	expect(ntp_crontab(['//system/ntp/enable']))->toContain('/etc/rc.d/ntpdate restart')
		->and(ntp_crontab(['//system/ntp/enable','//ntpd/enable']))->toBe('')
		->and(ntp_crontab([]))->toBe('');
});
