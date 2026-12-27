<?php
/*
	totpstate.php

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

namespace common;

/**
 *	Short-lived state for the login: failed attempts and the last accepted TOTP counter.
 *
 *	The data is kept in a small file in a runtime directory (/var/run), so it is
 *	gone after a reboot. That is intended: it only has to cover the few minutes of
 *	a lockout and the 90 seconds in which a TOTP code could be replayed.
 *	Nothing here is written to config.xml, so a login never rotates the configuration backups.
 */
class TotpState {

	public const MAX_FAILURES = 5;
	public const WINDOW_SECONDS = 900;
	public const MIN_FAILURES = 3;
	public const MAX_FAILURES_LIMIT = 20;
	public const MIN_LOCK_MINUTES = 5;
	public const MAX_LOCK_MINUTES = 1440;
	private string $file;
	private int $maxFailures;
	private int $windowSeconds;

	/**
	 *	@param string $file Path of the state file.
	 *	@param int $max_failures Failed attempts that lock a key.
	 *	@param int $window_seconds Time in which the failures are counted and the key stays locked.
	 */
	public function __construct(string $file,int $max_failures = self::MAX_FAILURES,int $window_seconds = self::WINDOW_SECONDS) {
		$this->file = $file;
		$this->maxFailures = max(1,$max_failures);
		$this->windowSeconds = max(1,$window_seconds);
	}

	/**
	 *	Limits stored in the configuration, kept inside the allowed range.
	 *	@param array $config
	 *	@return array [failures,minutes]
	 */
	public static function limitsFromConfig(array $config): array {
		$failures = filter_var($config['system']['totp_maxfail'] ?? null,FILTER_VALIDATE_INT);
		$minutes = filter_var($config['system']['totp_lockminutes'] ?? null,FILTER_VALIDATE_INT);
		if($failures === false || $failures < self::MIN_FAILURES || $failures > self::MAX_FAILURES_LIMIT):
			$failures = self::MAX_FAILURES;
		endif;
		if($minutes === false || $minutes < self::MIN_LOCK_MINUTES || $minutes > self::MAX_LOCK_MINUTES):
			$minutes = intdiv(self::WINDOW_SECONDS,60);
		endif;
		return [$failures,$minutes];
	}

	/**
	 *	State object that uses the limits of the configuration.
	 */
	public static function fromConfig(string $file,array $config): self {
		[$failures,$minutes] = self::limitsFromConfig($config);
		return new self($file,$failures,$minutes * 60);
	}

	/**
	 *	Run a change on the stored data while holding an exclusive lock.
	 *	@param callable $change Receives the data array by reference.
	 *	@return bool True if the data was saved.
	 */
	private function update(callable $change): bool {
		$old_umask = umask(0077);
		$handle = @fopen($this->file,'c+b');
		umask($old_umask);
		if($handle === false):
			return false;
		endif;
		$saved = false;
		if(flock($handle,LOCK_EX)):
			$raw = stream_get_contents($handle);
			$data = ($raw !== false && $raw !== '') ? json_decode($raw,true) : [];
			if(!is_array($data)):
				$data = [];
			endif;
			$change($data);
			ftruncate($handle,0);
			rewind($handle);
			$saved = fwrite($handle,json_encode($data)) !== false;
			fflush($handle);
			flock($handle,LOCK_UN);
		endif;
		fclose($handle);
		return $saved;
	}

	private function read(): array {
		$raw = @file_get_contents($this->file);
		$data = ($raw !== false && $raw !== '') ? json_decode($raw,true) : [];
		return is_array($data) ? $data : [];
	}

	/**
	 *	Failure times of a key that are still inside the window.
	 */
	private function recent(array $data,string $key,int $now): array {
		$list = $data['fail'][$key] ?? [];
		if(!is_array($list)):
			return [];
		endif;
		return array_values(array_filter($list,fn($t) => is_int($t) && $t > $now - $this->windowSeconds));
	}

	/**
	 *	Is the key (for example an IP address or a user) locked out?
	 *	@param string $key
	 *	@param int|null $now
	 *	@return int Seconds until it is allowed again, 0 if it is not locked.
	 */
	public function lockedFor(string $key,?int $now = null): int {
		$now ??= time();
		$list = $this->recent($this->read(),$key,$now);
		if(count($list) < $this->maxFailures):
			return 0;
		endif;
		return max(1,min($list) + $this->windowSeconds - $now);
	}

	/**
	 *	Count a failed attempt.
	 *	@param string $key
	 *	@param int|null $now
	 */
	public function addFailure(string $key,?int $now = null): void {
		$now ??= time();
		$this->update(function(array &$data) use ($key,$now) {
			$list = $this->recent($data,$key,$now);
			$list[] = $now;
			$data['fail'][$key] = $list;
//			forget keys that have no recent failures left, so the file stays small
			foreach(array_keys($data['fail']) as $other):
				if($other !== $key && count($this->recent($data,$other,$now)) === 0):
					unset($data['fail'][$other]);
				endif;
			endforeach;
		});
	}

	/**
	 *	Forget the failures of a key after a successful login.
	 *	@param string $key
	 */
	public function clearFailures(string $key): void {
		$this->update(function(array &$data) use ($key) {
			unset($data['fail'][$key]);
		});
	}

	/**
	 *	Forget everything: failed attempts, lockouts and the last accepted counters.
	 *	Used when the password is reset from the console.
	 */
	public function reset(): void {
		@unlink($this->file);
	}

	/**
	 *	Counter of the last accepted TOTP code of an account, null if none.
	 *	@param string $account
	 *	@return int|null
	 */
	public function lastCounter(string $account): ?int {
		$value = $this->read()['counter'][$account] ?? null;
		return is_int($value) ? $value : null;
	}

	/**
	 *	Remember the counter of an accepted code, so the same code is not accepted twice.
	 *	Never lowers the stored value.
	 *	@param string $account
	 *	@param int $counter
	 */
	public function setLastCounter(string $account,int $counter): void {
		$this->update(function(array &$data) use ($account,$counter) {
			$old = $data['counter'][$account] ?? null;
			if(!is_int($old) || $counter > $old):
				$data['counter'][$account] = $counter;
			endif;
		});
	}
}
