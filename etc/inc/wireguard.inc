<?php
/*
	wireguard.inc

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

/**
 *	Helper functions for the WireGuard service.
 *	Keys are created with wg(8) from the FreeBSD base system. A key is passed to wg(8) through
 *	its standard input, never as a command line argument, so it does not show up in the process list.
 */
const WIREGUARD_WG = '/usr/bin/wg';
const WIREGUARD_IF = 'wg0';
//	one value of a peer in the status text
const WIREGUARD_INFO_LINE = '  %s: %s';

/**
 *	Run wg(8) with the given arguments, optionally feeding it a string on standard input.
 *	@param string $args Arguments, already escaped.
 *	@param string $input Data for standard input.
 *	@return string|null The first line of the output, or null on failure.
 */
function wireguard_run(string $args,string $input = ''): ?string {
	if(!is_executable(WIREGUARD_WG)):
		return null;
	endif;
	$process = proc_open(WIREGUARD_WG . ' ' . $args,[0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']],$pipes);
	if(!is_resource($process)):
		return null;
	endif;
	fwrite($pipes[0],$input);
	fclose($pipes[0]);
	$output = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$status = proc_close($process);
	if($status !== 0):
		return null;
	endif;
	$key = trim($output);
	return ($key === '') ? null : $key;
}
/**
 *	Check a WireGuard key: 32 bytes in base64, which is 43 characters and a final '='.
 */
function wireguard_key_is_valid($key): bool {
	return is_string($key) && (preg_match('/^[A-Za-z0-9+\/]{43}=$/D',$key) === 1);
}
/**
 *	@return string|null A new private key.
 */
function wireguard_genkey(): ?string {
	return wireguard_run('genkey');
}
/**
 *	@return string|null A new pre-shared key.
 */
function wireguard_genpsk(): ?string {
	return wireguard_run('genpsk');
}
/**
 *	@return string|null The public key that belongs to a private key.
 */
function wireguard_pubkey($privatekey): ?string {
	if(!wireguard_key_is_valid($privatekey)):
		return null;
	endif;
	return wireguard_run('pubkey',$privatekey . "\n");
}
/**
 *	Check one address with prefix length, for example 10.99.0.1/24 or fd00::1/64.
 */
function wireguard_cidr_is_valid($cidr): bool {
	if(!is_string($cidr) || (substr_count($cidr,'/') !== 1)):
		return false;
	endif;
	[$ip,$prefix] = explode('/',$cidr);
	if(preg_match('/^[0-9]{1,3}$/D',$prefix) !== 1):
		return false;
	endif;
	if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) !== false):
		return ((int)$prefix >= 0) && ((int)$prefix <= 32);
	endif;
	if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV6) !== false):
		return ((int)$prefix >= 0) && ((int)$prefix <= 128);
	endif;
	return false;
}
/**
 *	Check a comma separated list of addresses with prefix length.
 */
function wireguard_cidr_list_is_valid($list): bool {
	if(!is_string($list) || (trim($list) === '')):
		return false;
	endif;
	foreach(explode(',',$list) as $cidr):
		if(!wireguard_cidr_is_valid(trim($cidr))):
			return false;
		endif;
	endforeach;
	return true;
}
/**
 *	Check an endpoint: host name or IP address, a colon and a UDP port. IPv6 addresses go in square brackets.
 */
function wireguard_endpoint_is_valid($endpoint): bool {
	if(!is_string($endpoint)):
		return false;
	endif;
	if(preg_match('/^(\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9.-]+):([0-9]{1,5})$/D',$endpoint,$m) !== 1):
		return false;
	endif;
	$port = (int)$m[2];
	if(($port < 1) || ($port > 65535)):
		return false;
	endif;
	if($m[1][0] === '['):
		return filter_var(substr($m[1],1,-1),FILTER_VALIDATE_IP,FILTER_FLAG_IPV6) !== false;
	endif;
	return true;
}
/**
 *	Remove the characters that must never reach the configuration file (line breaks).
 */
function wireguard_clean($value): string {
	return trim(str_replace(["\r","\n"],'',is_string($value) ? $value : ''));
}
/**
 *	One value per peer of the running interface. Only used with values which are not secret,
 *	such as latest-handshakes, transfer and endpoints.
 *	@return array Public key of the peer => list of the values.
 */
function wireguard_show(string $what): array {
	$peers = [];
	$output = wireguard_run('show ' . WIREGUARD_IF . ' ' . escapeshellarg($what));
	foreach(explode("\n",$output ?? '') as $line):
		$fields = explode("\t",trim($line));
		$key = array_shift($fields);
		if(wireguard_key_is_valid($key)):
			$peers[$key] = $fields;
		endif;
	endforeach;
	return $peers;
}
/**
 *	A number of bytes with its unit.
 */
function wireguard_bytes(int $bytes): string {
	$units = ['B','KiB','MiB','GiB','TiB'];
	$value = $bytes;
	$unit = 0;
	while($value >= 1024 && $unit < count($units) - 1):
		$value /= 1024;
		$unit++;
	endwhile;
	return ($unit === 0) ? sprintf('%d B',$value) : sprintf('%.1f %s',$value,$units[$unit]);
}
/**
 *	Time since the latest handshake.
 */
function wireguard_age(int $seconds): string {
	$seconds = max(0,$seconds);
	if($seconds < 60):
		return sprintf(gettext('%d s ago'),$seconds);
	endif;
	if($seconds < 3600):
		return sprintf(gettext('%d min %d s ago'),intdiv($seconds,60),$seconds % 60);
	endif;
	if($seconds < 86400):
		return sprintf(gettext('%d h %d min ago'),intdiv($seconds,3600),intdiv($seconds % 3600,60));
	endif;
	return sprintf(gettext('%d d ago'),intdiv($seconds,86400));
}
/**
 *	The state of each configured peer as text.
 *	@param array $peers Peers of the configuration.
 */
function wireguard_info_text(array $peers,array $handshakes,array $transfers,array $endpoints,int $now): string {
	if($peers === []):
		return gettext('No peers are configured.');
	endif;
	$blocks = [];
	foreach($peers as $peer):
		$key = $peer['publickey'] ?? '';
		$lines = [sprintf('%s: %s',gettext('Peer'),$peer['name'] ?? '')];
		$lines[] = sprintf(WIREGUARD_INFO_LINE,gettext('Public Key'),$key);
		if(empty($peer['enable'])):
			$lines[] = '  ' . gettext('Disabled.');
		elseif(!array_key_exists($key,$handshakes)):
			$lines[] = '  ' . gettext('Not active. Apply the changes or restart the service.');
		else:
			$handshake = (int)($handshakes[$key][0] ?? 0);
			$endpoint = $endpoints[$key][0] ?? '(none)';
			$lines[] = sprintf(WIREGUARD_INFO_LINE,gettext('Latest Handshake'),($handshake > 0) ? wireguard_age($now - $handshake) : gettext('Never'));
			$lines[] = sprintf(WIREGUARD_INFO_LINE,gettext('Connects From'),($endpoint === '(none)') ? gettext('Unknown') : $endpoint);
			$lines[] = sprintf(WIREGUARD_INFO_LINE,gettext('Received'),wireguard_bytes((int)($transfers[$key][0] ?? 0)));
			$lines[] = sprintf(WIREGUARD_INFO_LINE,gettext('Sent'),wireguard_bytes((int)($transfers[$key][1] ?? 0)));
		endif;
		$blocks[] = implode("\n",$lines);
	endforeach;
	return implode("\n\n",$blocks);
}
