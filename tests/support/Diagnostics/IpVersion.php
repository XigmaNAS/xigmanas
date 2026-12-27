<?php
/*
	IpVersion.php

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

/*
 *	get_host_ipversion() of etc/inc/util.inc with a fake name resolver. The
 *	function is evaluated in a namespace, so its calls reach these stubs first.
 *	$GLOBALS['ip_hosts'] maps a name to its addresses, in the order of the system.
 */
namespace Tests\IpVersion {
	function addresses(string $host) : array {
		if(filter_var(explode('%',$host)[0],FILTER_VALIDATE_IP) !== false) return [$host];
		return $GLOBALS['ip_hosts'][$host] ?? [];
	}
	function is_v6(string $address) : bool { return str_contains($address,':'); }
	function gethostbynamel($host) {
		$v4 = array_values(array_filter(addresses($host),fn($a) => !is_v6($a)));
		return $v4 ?: false;
	}
	function dns_get_record($host,$type) { return array_filter(addresses($host),fn($a) => is_v6($a)); }
	function socket_addrinfo_lookup($host,$service = null,$hints = []) { return addresses($host) ?: false; }
	function socket_addrinfo_explain($address) { return ['ai_family' => is_v6($address) ? AF_INET6 : AF_INET]; }

	$source = file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3)) . '/etc/inc/util.inc');
	preg_match('/^function get_host_ipversion\(.*?^\}\n/ms',$source,$m);
	eval('namespace Tests\IpVersion; ' . $m[0]);
}
