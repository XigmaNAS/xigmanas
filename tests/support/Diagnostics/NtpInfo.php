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

/*
 *	Runs diagInfosNtpdText of www/diag_infos_ntpd.php. The service check and ntpq are
 *	replaced, the commands which would run are recorded in $GLOBALS['ntp_commands'].
 */
function ntp_info(array $ntpd,bool $running = true,array $peers = []) : string {
	if(!function_exists('ntp_info_test\\diagInfosNtpdText')):
		$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
		preg_match('/^function diagInfosNtpdText\(.*?^}/ms',file_get_contents("$root/www/diag_infos_ntpd.php"),$function);
		eval('namespace ntp_info_test;
		function gettext($text) { return $text; }
		function mwexec($command) { $GLOBALS["ntp_commands"][] = $command; return $GLOBALS["ntp_running"] ? 0 : 1; }
		function exec($command,&$output) { $GLOBALS["ntp_commands"][] = $command; $output = $GLOBALS["ntp_peers"]; }
		' . $function[0]);
	endif;
	$GLOBALS['config'] = ['ntpd' => $ntpd];
	$GLOBALS['ntp_commands'] = [];
	$GLOBALS['ntp_running'] = $running;
	$GLOBALS['ntp_peers'] = $peers;
	return \ntp_info_test\diagInfosNtpdText();
}
