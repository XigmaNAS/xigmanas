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

namespace common;

/**
 *	Interactive terminals of the WebGUI.
 *
 *	A terminal is a ttyd process which listens on a socket in the file system, no network port
 *	is opened. The web server forwards /terminal/<slot>/ to it. ttyd only knows the path with a
 *	random secret, which is given to an administrator with a valid session. Each connection needs
 *	a token that can be used once.
 *	The shell runs in tmux: it goes on when the page is loaded again, and the browser connects to
 *	it again. The script /etc/webterminal ends the terminal when the user closes it or logs out,
 *	and when it has not been used for a long time.
 */
class WebTerminal {
	public const DIRECTORY = '/var/run/webterminal';
	public const RUNNER = '/etc/webterminal';
	public const SERVER = '/usr/local/bin/ttyd';
	public const KEEPER = '/bin/tmux';
//	the same number as in /etc/webterminal and /etc/rc.d/lighttpd
	public const SLOTS = 64;

	/**
	 *	@return bool True if the current user can open a terminal.
	 */
	public static function available(): bool {
		return session::is_admin() && is_executable(self::SERVER) && is_executable(self::KEEPER);
	}

	/**
	 *	Settings for js/webterminal.js.
	 */
	public static function settings(): string {
		return json_encode([
			'token' => session::get_authtoken(),
			'text' => [
				'terminal' => gettext('Terminal'),
				'newtab' => gettext('New terminal'),
				'search' => gettext('Search'),
				'previous' => gettext('Previous'),
				'next' => gettext('Next'),
				'minimize' => gettext('Minimize'),
				'maximize' => gettext('Maximize'),
				'restore' => gettext('Restore'),
				'float' => gettext('Floating window'),
				'dock' => gettext('Dock window'),
				'fullscreen' => gettext('Full screen'),
				'leavefullscreen' => gettext('Exit full screen'),
				'stop' => gettext('Stop'),
				'copy' => gettext('Copy'),
				'download' => gettext('Download as text'),
				'close' => gettext('Close'),
				'confirm' => gettext('Close the terminal? Anything still running in it will be stopped.'),
				'error' => gettext('Unable to open the terminal.'),
				'shortcut' => gettext('Keyboard shortcut to open or minimize the terminal.'),
				'change' => gettext('Click here, then press the keys you want. Esc keeps the current shortcut, Del removes it.'),
				'press' => gettext('Press the new shortcut'),
				'noshortcut' => gettext('No shortcut'),
				'keys' => gettext('Keyboard shortcut'),
				'settings' => gettext('Terminal settings'),
				'font' => gettext('Font'),
				'devicefont' => gettext('Font of this device'),
				'size' => gettext('Font size'),
				'defaultsize' => gettext('Reset to default size'),
				'wheel' => gettext('You can also hold Ctrl and scroll to change it.'),
				'theme' => gettext('Theme'),
				'auto' => gettext('Match system'),
				'light' => gettext('Light'),
				'dark' => gettext('Dark'),
				'colours' => gettext('Colors'),
				'readonly' => gettext('Read only'),
				'readonlyhint' => gettext('The terminal ignores anything you type or paste. This helps prevent accidents; it is not a security feature.'),
				'ctrl' => gettext('Ctrl'),
				'shift' => gettext('Shift'),
				'many' => gettext('There are already too many terminals open.')
			]
		],JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
	}

	/**
	 *	@return string[] Names of the running jails.
	 */
	public static function jails(): array {
		exec('/usr/sbin/jls -q name 2> /dev/null',$names);
		return $names;
	}

	/**
	 *	Open a terminal.
	 *	@param string $jail Name of a running jail, empty for the server itself.
	 *	@return array url and id, or error
	 */
	public static function open(string $jail = ''): array {
		if($jail !== '' && !in_array($jail,self::jails(),true)):
			return ['error' => 'jail'];
		endif;
		$session = self::session_file();
		foreach(glob(self::DIRECTORY . '/[0-9]*') ?: [] as $directory):
			if(self::belongs($directory,$session) && @file_get_contents($directory . '/jail') === $jail && !self::connected($directory)):
				return self::connection($directory);
			endif;
		endforeach;
		$old_umask = umask(0077);
		if(!is_dir(self::DIRECTORY)):
			@mkdir(self::DIRECTORY,0700);
		endif;
		$slot = self::reserve();
		if($slot === 0):
			umask($old_umask);
			return ['error' => 'many'];
		endif;
		$directory = self::DIRECTORY . '/' . $slot;
		$secret = bin2hex(random_bytes(16));
		foreach(['secret' => $secret,'jail' => $jail,'session' => $session] as $name => $value):
			file_put_contents($directory . '/' . $name,$value);
		endforeach;
		umask($old_umask);
//		it must not inherit the FastCGI socket of the web server
		exec(sprintf('/usr/sbin/daemon -f /bin/sh %s run %d < /dev/null > /dev/null 2>&1',self::RUNNER,$slot));
		for($i = 0;$i < 60 && !file_exists($directory . '/ttyd.sock');$i++):
			usleep(50000);
			clearstatcache();
		endfor;
		if(!file_exists($directory . '/ttyd.sock')):
			self::close($slot . '-' . $secret);
			return ['error' => 'start'];
		endif;
		return self::connection($directory);
	}

	/**
	 *	Connect again to a terminal of this session.
	 *	@param mixed $id
	 *	@return array url and id, or error
	 */
	public static function resume(mixed $id): array {
		$directory = self::directory($id);
		if($directory === '' || !self::belongs($directory,self::session_file())):
			return ['error' => 'gone'];
		endif;
		return self::connection($directory);
	}

	/**
	 *	A new token for one connection.
	 */
	private static function connection(string $directory): array {
		$slot = basename($directory);
		$secret = file_get_contents($directory . '/secret');
		$token = bin2hex(random_bytes(16));
		$old_umask = umask(0077);
		file_put_contents($directory . '/token',$token);
		umask($old_umask);
		return [
			'id' => $slot . '-' . $secret,
			'url' => sprintf('/terminal/%s/%s/',$slot,$secret),
			'argument' => $token,
			'jail' => file_get_contents($directory . '/jail')
		];
	}

	private static function session_file(): string {
		return sprintf('%s/sess_%s',rtrim(preg_replace('/^.*;/','',session_save_path()) ?: sys_get_temp_dir(),'/'),session_id());
	}

	private static function belongs(string $directory,string $session): bool {
		return @file_get_contents($directory . '/session') === $session && file_exists($directory . '/ttyd.sock') && !file_exists($directory . '/stop');
	}

	/**
	 *	@return bool True if a browser shows the terminal, or is about to do it.
	 */
	private static function connected(string $directory): bool {
		if(file_exists($directory . '/token')):
			return time() - (int)@filemtime($directory . '/token') < 30;
		endif;
		exec(sprintf('%s -S %s list-clients 2> /dev/null',self::KEEPER,escapeshellarg($directory . '/tmux')),$clients,$exitcode);
		return $exitcode !== 0 || $clients !== [];
	}

	/**
	 *	@param mixed $id
	 *	@return string Empty if there is no such terminal.
	 */
	private static function directory(mixed $id): string {
		if(!is_string($id) || preg_match('/\A([1-9]\d?)-([0-9a-f]{32})\z/',$id,$part) !== 1):
			return '';
		endif;
		$directory = self::DIRECTORY . '/' . $part[1];
		return hash_equals((string)@file_get_contents($directory . '/secret'),$part[2]) ? $directory : '';
	}

	/**
	 *	Close a terminal.
	 *	@param mixed $id
	 */
	public static function close(mixed $id): void {
		$directory = self::directory($id);
		if($directory !== ''):
			touch($directory . '/stop');
		endif;
	}

	/**
	 *	Write a command in a terminal of the server, without running it.
	 *	@param mixed $id
	 *	@param string $text One line.
	 *	@return bool False if no shell waits for a command: the running program would take the letters as its own.
	 */
	public static function write(mixed $id,string $text): bool {
		$directory = self::directory($id);
		if($directory === '' || !self::belongs($directory,self::session_file()) || file_get_contents($directory . '/jail') !== '' || preg_match('/[[:cntrl:]]/',$text) === 1):
			return false;
		endif;
		$tmux = self::KEEPER . ' -S ' . escapeshellarg($directory . '/tmux');
		if(preg_match('/\A-?(sh|csh|tcsh|bash|zsh|fish|ksh)\z/',trim((string)exec($tmux . " display-message -p '#{pane_current_command}' 2> /dev/null"))) !== 1):
			return false;
		endif;
		$process = proc_open([self::KEEPER,'-u','-S',$directory . '/tmux','send-keys','-l','--',$text],[['file','/dev/null','r'],['file','/dev/null','w'],['file','/dev/null','w']],$pipes);
		return is_resource($process) && proc_close($process) === 0;
	}

	/**
	 *	Creating the directory reserves the slot.
	 *	@return int 0 if all slots are in use.
	 */
	private static function reserve(): int {
		for($slot = 1;$slot <= self::SLOTS;$slot++):
			$directory = self::DIRECTORY . '/' . $slot;
			if(@mkdir($directory,0700)):
				return $slot;
			endif;
//			left behind, for example after a power failure
			$pid = (int)trim((string)@file_get_contents($directory . '/pid'));
			if($pid > 1):
				exec(sprintf('/bin/kill -0 %d 2> /dev/null',$pid),$output,$exitcode);
				$in_use = $exitcode === 0;
			else:
				$in_use = time() - (int)@filemtime($directory) < 30;
			endif;
			if(!$in_use):
				array_map('unlink',glob($directory . '/*') ?: []);
				if(@rmdir($directory) && @mkdir($directory,0700)):
					return $slot;
				endif;
			endif;
		endfor;
		return 0;
	}
}
