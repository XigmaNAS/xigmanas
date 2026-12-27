<?php
/*
	diag_infos_nfs.php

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

require_once 'autoload.php';
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once 'diag_infos.inc';

function diagInfosNfsNoInformation(): string {
	return gettext('No information available.');
}
function diagInfosNfsEnabled(): bool {
	global $config;

	$test = $config['nfsd']['enable'] ?? false;
	return is_bool($test) ? $test : true;
}
function diagInfosNfsRun(string $cmd): array {
	$rawdata = [];
	mwexec2(sprintf('/bin/timeout 5 /usr/bin/env LC_ALL=en_US.UTF-8 %s 2>/dev/null',$cmd),$rawdata);
	return $rawdata;
}
//	without mountd showmount waits for an answer which never comes
function diagInfosNfsMountdRunning(): bool {
	return !empty(diagInfosNfsRun('/bin/pgrep -x mountd'));
}
/**
 *	The last thing mountd said about this line of the exports file.
 *	mountd cuts the line in its message at the option which it could not read.
 */
function diagInfosNfsReason(string $line,array $paths): string {
	$log = diagInfosNfsRun('/usr/bin/grep -a mountd /var/log/system.log | /usr/bin/tail -n 500');
	$reason = '';
	$previous = '';
	foreach($log as $entry):
		$message = preg_replace('/^.*?mountd\S*\s+(\d+\s+)?(-\s+-\s+)?/','',$entry);
		if(preg_match("/^bad exports list line '([^']*)'/",$message,$matches) && $matches[1] !== '' && str_starts_with($line,$matches[1])):
//			the message before it tells which option is wrong
			$isDetail = preg_match('/^(bad (net|mask|opt)|= after op|network\/host conflict)/',$previous) === 1;
			$reason = $isDetail ? $previous : $message;
		else:
			foreach($paths as $path):
				if(str_contains($message,sprintf('for %s:',$path))):
					$reason = $message;
				endif;
			endforeach;
		endif;
		$previous = $message;
	endforeach;
	return $reason;
}
/**
 *	Split a line of the exports file.
 *	@return array [directories, network address or an empty string]
 */
function diagInfosNfsParseLine(string $line): array {
	$paths = [];
	foreach(preg_split('/\s+/',$line) as $field):
//		the directories come first, options and hosts follow
		if(!str_starts_with($field,'/')):
			break;
		endif;
		$paths[] = rtrim($field,'/') ?: '/';
	endforeach;
	$network = preg_match('/(?:\s-|,)(?:network|n)(?:=|\s+)([^\s,\/]+)/',$line,$matches) === 1 ? $matches[1] : '';
	return [$paths,$network];
}
/**
 *	Directories which mountd has loaded and the networks and hosts of each one.
 */
function diagInfosNfsLoaded(): array {
	$loaded = [];
	foreach(diagInfosNfsRun('/usr/bin/showmount -e') as $row):
		$fields = preg_split('/\s+/',trim($row));
		$path = array_shift($fields);
		if(str_starts_with($path,'/')):
			$loaded[$path] = array_merge($loaded[$path] ?? [],$fields);
		endif;
	endforeach;
	return $loaded;
}
function diagInfosNfsIsLoaded(array $paths,string $network,array $loaded): bool {
	$address = filter_var($network,FILTER_VALIDATE_IP) === false ? false : inet_pton($network);
//	mountd never loads an address such as 10.0.0.300
	if($address === false && preg_match('/^\d+(\.\d+){3}$/',$network) === 1):
		return false;
	endif;
	foreach($paths as $path):
		if(!array_key_exists($path,$loaded)):
			return false;
		endif;
//		showmount hides the networks of a directory which is open to everyone,
//		network names cannot be compared either
		if($address === false || in_array('Everyone',$loaded[$path],true)):
			continue;
		endif;
		$isFound = false;
		foreach($loaded[$path] as $client):
			if(filter_var($client,FILTER_VALIDATE_IP) !== false && inet_pton($client) === $address):
				$isFound = true;
				break;
			endif;
		endforeach;
		if(!$isFound):
			return false;
		endif;
	endforeach;
	return !empty($paths);
}
/**
 *	Compare the lines of the exports file with what mountd has loaded.
 *	@return array [active shares, rejected shares]
 */
function diagInfosNfsShares(): array {
//	two areas show the result, run the commands once per request
	static $shares = null;

	if(is_null($shares)):
		$shares = diagInfosNfsReadShares();
	endif;
	return $shares;
}
function diagInfosNfsReadShares(): array {
	$loaded = diagInfosNfsLoaded();
	$exports = is_readable('/var/etc/exports') ? file_get_contents('/var/etc/exports') : '';
//	a backslash at the end continues the line, mountd joins them with a space
	$lines = explode("\n",preg_replace('/[ \t]*\\\\[ \t]*\n/',' ',$exports));
	$active = [];
	$rejected = [];
	foreach($lines as $line):
		$line = trim($line);
//		the NFSv4 root is not a share, comments are not exports
		if($line === '' || $line[0] === '#'):
			continue;
		endif;
		if(str_starts_with($line,'V4:')):
			$active[] = $line;
			continue;
		endif;
		[$paths,$network] = diagInfosNfsParseLine($line);
		if(diagInfosNfsIsLoaded($paths,$network,$loaded)):
			$active[] = $line;
		else:
			$rejected[] = $line;
			$reason = diagInfosNfsReason($line,$paths);
			if($reason !== ''):
				$rejected[] = '    ' . $reason;
			endif;
		endif;
	endforeach;
	return [$active,$rejected];
}
function diagInfosNfsActiveAjax(): string {
	if(!diagInfosNfsEnabled()):
		return gettext('NFS is disabled.');
	endif;
	if(!diagInfosNfsMountdRunning()):
		return gettext('mountd is not running.');
	endif;
	[$active] = diagInfosNfsShares();
	return empty($active) ? diagInfosNfsNoInformation() : implode("\n",$active);
}
function diagInfosNfsRejectedAjax(): string {
	if(!diagInfosNfsEnabled() || !diagInfosNfsMountdRunning()):
		return diagInfosNfsNoInformation();
	endif;
	[,$rejected] = diagInfosNfsShares();
	return empty($rejected) ? gettext('None.') : implode("\n",$rejected);
}
function diagInfosNfsClientsAjax(): string {
	if(!diagInfosNfsEnabled()):
		return diagInfosNfsNoInformation();
	endif;
//	the server runs in the kernel, its connections are only visible with netstat
	$connections = preg_grep('/^tcp\S*\s+\S+\s+\S+\s+\S+[.:]2049\s+\S+\s+ESTABLISHED/',diagInfosNfsRun('/usr/bin/netstat -a -n -p tcp'));
	$output = [gettext('Connections') . ':'];
	foreach($connections as $connection):
//		netstat appends the port to the address, leave it out
		$output[] = '  ' . preg_replace('/\.\d+$/','',preg_split('/\s+/',trim($connection))[4]);
	endforeach;
	if(empty($connections)):
		$output[] = '  ' . gettext('None.');
	endif;
	$mounts = diagInfosNfsMountdRunning() ? diagInfosNfsRun('/usr/bin/showmount -a') : [];
//	the first line is a header
	if(count($mounts) > 1):
		$output[] = '';
		$output[] = 'NFSv3:';
		$output = array_merge($output,$mounts);
	endif;
	if(is_executable('/usr/sbin/nfsdumpstate')):
		$state = diagInfosNfsRun('/usr/sbin/nfsdumpstate -o');
		if(!empty($state)):
			$output[] = '';
			$output[] = 'NFSv4:';
			$output = array_merge($output,$state);
		endif;
	endif;
	return implode("\n",$output);
}
function diagInfosNfsStatsAjax(): string {
	if(!diagInfosNfsEnabled()):
		return diagInfosNfsNoInformation();
	endif;
	return implode("\n",diagInfosNfsRun('/usr/bin/nfsstat -e -s'));
}
if(is_ajax()):
	$status['area_refresh_1'] = diagInfosNfsActiveAjax();
	$status['area_refresh_2'] = diagInfosNfsRejectedAjax();
	$status['area_refresh_3'] = diagInfosNfsClientsAjax();
	$status['area_refresh_4'] = diagInfosNfsStatsAjax();
	render_ajax($status);
endif;
$pgtitle = [gettext('Diagnostics'),gettext('Information'),gettext('NFS')];
$document = new_page($pgtitle);
//	get areas
$body = $document->getElementById('main');
$pagecontent = $document->getElementById('pagecontent');
//	add tab navigation
diagInfosAddTabs($document,'diag_infos_nfs.php');
$pagecontent->
	add_area_data()->
		push()->
		add_table_data_settings()->
			push()->
			ins_colgroup_data_settings()->
			addTHEAD()->
				c2_titleline(gettext('Active NFS Shares'))->
			pop()->
			addTBODY()->
				addTR()->
					insTDwC('celltag',gettext('Information'))->
					addTDwC('celldata')->
						addElement('pre',['class' => 'cmdoutput'])->
							addElement('span',['id' => 'area_refresh_1'],diagInfosNfsActiveAjax())->
		last()->
		add_table_data_settings()->
			push()->
			ins_colgroup_data_settings()->
			addTHEAD()->
				c2_titleline(gettext('Rejected Shares'))->
			pop()->
			addTBODY()->
				addTR()->
					insTDwC('celltag',gettext('Information'))->
					addTDwC('celldata')->
						addElement('pre',['class' => 'cmdoutput','style' => 'color: #c00000;'])->
							addElement('span',['id' => 'area_refresh_2'],diagInfosNfsRejectedAjax())->
		last()->
		add_table_data_settings()->
			push()->
			ins_colgroup_data_settings()->
			addTHEAD()->
				c2_titleline(gettext('Connected Clients'))->
			pop()->
			addTBODY()->
				addTR()->
					insTDwC('celltag',gettext('Information'))->
					addTDwC('celldata')->
						addElement('pre',['class' => 'cmdoutput'])->
							addElement('span',['id' => 'area_refresh_3'],diagInfosNfsClientsAjax())->
		last()->
		add_table_data_settings()->
			push()->
			ins_colgroup_data_settings()->
			addTHEAD()->
				c2_titleline(gettext('Server Statistics'))->
			pop()->
			addTBODY()->
				addTR()->
					insTDwC('celltag',gettext('Information'))->
					addTDwC('celldata')->
						addElement('pre',['class' => 'cmdoutput'])->
							addElement('span',['id' => 'area_refresh_4'],diagInfosNfsStatsAjax());
//	add additional javascript code
$js_document_ready = <<<'EOJ'
	var gui = new GUI;
	gui.recall(5000,5000,'diag_infos_nfs.php',null,function(data) {
		if($('#area_refresh_1').length) {
			$('#area_refresh_1').text(data.area_refresh_1);
		}
		if($('#area_refresh_2').length) {
			$('#area_refresh_2').text(data.area_refresh_2);
		}
		if($('#area_refresh_3').length) {
			$('#area_refresh_3').text(data.area_refresh_3);
		}
		if($('#area_refresh_4').length) {
			$('#area_refresh_4').text(data.area_refresh_4);
		}
	});
EOJ;
$body->add_js_document_ready($js_document_ready);
$document->render();
