<?php
/*
	AdInfo.php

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
 *	Runs the part of www/diag_infos_ad.php which asks for the Active Directory status, in
 *	a namespace with a fake exec(). The result are the commands which the page runs.
 */
namespace Tests\AdInfo {
	function exec($command,&$output = null) { $GLOBALS['ad_info_commands'][] = $command; $output = []; }
	function gettext($text) { return $text; }
}

namespace {
	function ad_info_commands() : array {
		$GLOBALS['ad_info_commands'] = [];
		$source = file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3)) . '/www/diag_infos_ad.php');
		preg_match('/^if\(is_bool\(\$test.*?^endif;/ms',$source,$m);
		$config = ['ad' => ['enable' => true,'domaincontrollername' => 'dc','username' => 'admin','password_encoded' => 'c2VjcmV0']];
		//	every method of the page elements returns the element itself
		$element = new class { public function __call($name,$arguments) { return $this; } };
		$tbody = $thead = $table = $area_data = $element;
		eval('namespace Tests\AdInfo; ' . str_replace("\r",'',$m[0]));
		return $GLOBALS['ad_info_commands'];
	}
}
