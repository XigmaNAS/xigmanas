<?php
/*
	exec.php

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
require_once 'guiconfig.inc';

use common\session;
use gui\asset;

function exec_get_sphere() {
//	global $config;

//	sphere structure
	$sphere = new stdClass;
//	sphere content
	$sphere->basename = 'exec';
	$sphere->extension = '.php';
	$sphere->scriptname = $sphere->basename . $sphere->extension;
	$sphere->header = 'Location: ' . $sphere->scriptname;
	return $sphere;
}
//	send an answer to the script of the page
function exec_send_json(array $data,int $status = 200) {
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	echo json_encode($data,JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}
//	The requests of the script. The session is released at once, other pages do not have to wait.
if(isset($_POST['action'])):
	session::commit();
	if($_POST['action'] === 'upload'):
		$file = $_FILES['script'] ?? null;
		$name = is_string($file['name'] ?? null) ? basename($file['name']) : '';
		$destination = '/tmp/' . $name;
		if($name === '' || $name === '.' || $name === '..' || !is_uploaded_file($file['tmp_name']) || is_dir($destination)):
			exec_send_json(['error' => 'upload'],400);
		endif;
//		a script names its interpreter or is a text file with the extension sh, anything else is not kept
		$start = (string)file_get_contents($file['tmp_name'],false,null,0,8192);
		$executable = str_starts_with($start,'#!');
		if(!$executable && (strtolower(pathinfo($name,PATHINFO_EXTENSION)) !== 'sh' || str_contains($start,"\0"))):
			exec_send_json(['rejected' => $name]);
		endif;
		if(!move_uploaded_file($file['tmp_name'],$destination)):
			exec_send_json(['error' => 'upload'],400);
		endif;
//		propose how to run it, a script which names its interpreter is run directly
		if($executable):
			chmod($destination,0700);
		endif;
		$path = preg_match('~\A[A-Za-z0-9_./-]+\z~',$destination) === 1 ? $destination : escapeshellarg($destination);
		exec_send_json(['file' => $destination,'command' => $executable ? $path : 'sh ' . $path]);
	endif;
	exec_send_json(['error' => 'action'],400);
endif;
//	get environment
$sphere = exec_get_sphere();
//	local variables
$panel = 'panel_terminal';
$php_command = is_string($_POST['txtPHPCommand'] ?? null) ? $_POST['txtPHPCommand'] : '';
$run_php = preg_match('/\S/',$php_command) === 1;
if($run_php):
	$panel = 'panel_php';
endif;
$script_text = [
	'error' => gettext('Something went wrong. Please try again.'),
	'uploaded' => gettext('Script has been uploaded.'),
	'toolarge' => gettext('This file is too large to upload.'),
	'notscript' => gettext('Only scripts are accepted here: .sh files, or files that start with #!')
];
//	images of the WebGUI, the others are in images/svg
$images = [
	'upload' => 'fm_img/smallicons/drive-upload.png',
	'code' => 'fm_img/smallicons/blue-document-code.png'
];
$icon = static fn(string $name): string => isset($images[$name]) ?
	sprintf('<img class="command-icon" src="/images/%s" width="16" height="16" alt="">',$images[$name]) :
	sprintf('<span class="svgicon svgicon-%s" aria-hidden="true"></span>',$name);
$pgtitle = [gtext('Tools'),gtext('Execute Command')];
$pglocalheader = [
	sprintf('<link href="%s" rel="stylesheet" type="text/css">',asset::url('css/command.css')),
	sprintf('<script src="%s"></script>',asset::url('js/command.js'))
];
include 'fbegin.inc';
?>
<script>
//<![CDATA[
$(window).on("load", function() {
	$("#frmExecPlus").submit(function() { spinner(); });
});
//]]>
</script>
<form action="<?=$sphere->scriptname;?>" method="post" enctype="multipart/form-data" name="frmExecPlus" id="frmExecPlus" class="pagecontent">
	<div class="area_data_top"></div>
	<div id="area_data_frame">
		<div id="command_box" class="command-ide" data-panel="<?=$panel;?>" data-upload-max="<?=min(ini_parse_quantity(ini_get('upload_max_filesize')),ini_parse_quantity(ini_get('post_max_size')));?>" data-text="<?=htmlspecialchars(json_encode($script_text));?>">
			<div class="command-side">
				<ul aria-label="<?=gtext('Tools');?>">
					<li><button type="button" class="command-item" data-panel="panel_terminal"><?=$icon('terminal');?><span><?=gtext('Terminal');?></span></button></li>
					<li class="command-dropzone"><button type="button" class="command-item" id="command_upload" title="<?=gtext('Drag and drop a script here to upload it.');?>"><?=$icon('upload');?><span><?=gtext('Upload Script');?></span></button><input type="file" id="command_file" aria-label="<?=gtext('Upload Script');?>" multiple="multiple" hidden="hidden"></li>
					<li><button type="button" class="command-item" data-panel="panel_php"><?=$icon('code');?><span><?=gtext('PHP Command');?></span></button></li>
				</ul>
			</div>
			<div class="command-drop" id="command_drop" hidden="hidden"><?=$icon('upload');?><span><?=gtext('Drop your script here');?></span></div>
			<div class="command-main">
				<div class="command-bar">
					<button type="button" class="command-tool" id="command_sidebar" title="<?=gtext('Show or hide the sidebar');?>" aria-label="<?=gtext('Show or hide the sidebar');?>"><?=$icon('sidebar');?></button>
					<span id="command_state" role="status"></span>
					<span class="command-gap"></span>
					<div id="command_terminal_bar"></div>
				</div>
				<div class="command-console" id="panel_terminal" data-webterminal="command_terminal_bar"></div>
				<div class="command-console" id="panel_closed" hidden="hidden">
					<p><?=gtext('This is a very powerful tool. Use at your own risk!');?></p>
					<p><?=gtext('Drag and drop a script here to upload it.');?></p>
				</div>
				<div class="command-panel" id="panel_php" hidden="hidden">
					<textarea id="txtPHPCommand" class="formpre" name="txtPHPCommand" rows="6" spellcheck="false" aria-label="<?=gtext('PHP Command');?>"><?=htmlspecialchars($php_command);?></textarea>
					<p><input type="submit" class="formbtn" value="<?=gtext('Execute');?>"></p>
<?php
					if($run_php):
						echo '<pre class="cmdoutput">';
						require_once 'config.inc';
						require_once 'functions.inc';
						require_once 'util.inc';
						require_once 'rc.inc';
						require_once 'email.inc';
						require_once 'tui.inc';
						require_once 'services.inc';
						require_once 'zfs.inc';
//						do not block the other pages while the code runs
						session::commit();
						try {
							echo eval($php_command);
						} catch (Throwable $t) {
							echo "\n",'Parser Error:',"\n",$t->getMessage() ?? '';
						}
						echo '</pre>';
					endif;
?>
				</div>
			</div>
		</div>
	</div>
	<div class="area_data_pot"></div>
<?php
	include 'formend.inc';
?>
</form>
<?php
include 'fend.inc';
