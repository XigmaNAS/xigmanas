<?php
/*
	webterminal.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Exec+ v1.02-000 - Copyright 2001-2003, All rights reserved
	Created by technologEase (http://www.technologEase.com).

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

require_once 'autoload.php';
require_once 'auth.inc';

use common\session;
use common\WebTerminal;

//	Opens and closes the terminals for js/webterminal.js. POST requests are checked by auth.inc.
header('Content-Type: application/json');
header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD'] !== 'POST' || !WebTerminal::available()):
	http_response_code(404);
	exit;
endif;
session::commit();
$jail = $_POST['jail'] ?? '';
switch($_POST['action'] ?? ''):
	case 'open':
		$answer = WebTerminal::open(is_string($jail) ? $jail : '');
		break;
	case 'resume':
		$answer = WebTerminal::resume($_POST['id'] ?? null);
		break;
	case 'close':
		WebTerminal::close($_POST['id'] ?? null);
		$answer = [];
		break;
	case 'write':
		$text = $_POST['text'] ?? null;
		$answer = is_string($text) && WebTerminal::write($_POST['id'] ?? null,$text) ? [] : ['error' => 'write'];
		break;
	default:
		$answer = ['error' => 'action'];
		break;
endswitch;
if(isset($answer['error'])):
	http_response_code(409);
endif;
echo json_encode($answer,JSON_FORCE_OBJECT);
