<?php
/*
	Interfaces.php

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
 *	get_interface_info() of etc/inc/util.inc with a fake system. The function is
 *	evaluated in a namespace, so its calls to exec() and get_ifname() reach these
 *	stubs first. $GLOBALS['ifconfig'] holds the lines "ifconfig em0" answers.
 */
namespace Tests\Interfaces {
	function get_ifname($if) { return $if; }
	function exec($command,&$output = null) {
		$lines = match(true) {
			str_contains($command,'netstat') => ['Name Mtu Network Address','em0 1500 <Link#1> 00:00:5e:00:53:01 10 0 0 1000 20 0 2000 0'],
			str_contains($command,'-m') => ['	media: Ethernet autoselect (1000baseT <full-duplex>)','	status: active'],
			default => $GLOBALS['ifconfig']
		};
		foreach($lines as $line) $output[] = $line;
	}

	function load(string $name) : void {
		if(function_exists(__NAMESPACE__ . '\\' . $name)) return;
		$source = file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3)) . '/etc/inc/util.inc');
		if(preg_match('/^function ' . $name . '\(.*?^\}\r?\n/ms',$source,$m)) eval('namespace Tests\Interfaces; ' . $m[0]);
	}
}

namespace {
	function interface_info(array $ifconfig) : array {
		$GLOBALS['ifconfig'] = $ifconfig;
		\Tests\Interfaces\load('get_ipv6_addresses');
		\Tests\Interfaces\load('get_interface_info');
		return \Tests\Interfaces\get_interface_info('em0');
	}
}

namespace Tests\Interfaces {
	//	a part of a file of the repository
	function part(string $file,string $pattern) : string {
		preg_match($pattern,file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3)) . $file),$m);
		return str_replace("\r",'',$m[0]);
	}

	//	the IPv6 lines rc.banner prints for the LAN interface, without colors
	function banner_ipv6(array $ifconfig,bool $enabled = true) : array {
		$GLOBALS['ifconfig'] = $ifconfig;
		load('get_ipv6_addresses');
		$config = ['interfaces' => ['lan' => $enabled ? ['ipv6_enable' => true] : []]];
		$if = 'em0';
		$esc = fn($code) => '';
		$spc8 = '';
		ob_start();
		eval('namespace Tests\Interfaces; ' . part('/etc/rc.banner','/^if\(isset\(\$config\[\'interfaces\'\]\[\'lan\'\]\[\'ipv6_enable\'\]\)\):.*?^endif;/ms'));
		return preg_split('/\n/',ob_get_clean(),-1,PREG_SPLIT_NO_EMPTY);
	}

	//	the IPv6 rows of Status, Interfaces as [id, title, value]
	function status_rows(array $sphere_record) : array {
		if(!function_exists(__NAMESPACE__ . '\gettext')):
			eval('namespace Tests\Interfaces; function gettext($text) { return $text; }');
		endif;
		$tbody = new class {
			public array $rows = [];
			public function c2_textinfo(string $id,string $title,string $value) : void { $this->rows[] = [$id,$title,$value]; }
		};
		eval('namespace Tests\Interfaces; ' . part('/www/status_interfaces.php','/^\t+foreach\(\$sphere_record\[\'ipv6addresses\'\].*?^\t+endforeach;/ms'));
		return $tbody->rows;
	}
}
