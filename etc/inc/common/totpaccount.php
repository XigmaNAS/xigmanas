<?php
/*
	totpaccount.php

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
 *	Two-factor settings of the WebGUI accounts.
 *
 *	The data is kept in its own part of the configuration, $config['access']['totp'],
 *	one entry per account (tag u<uid>), and not inside the user records. The page
 *	Access > Users rewrites those records and would silently drop the entry.
 *
 *	An entry holds: name (the login name, so an entry is not inherited by a new user
 *	that reuses the id), enable ('1'), secret (encrypted, see TotpVault) and
 *	recovery (hashes of the unused recovery codes, separated by commas).
 *
 *	The built-in administrator has the user id 0.
 */
class TotpAccount {

	public const MAX_KEYS = 10;
	private const MAX_LABEL = 40;

	private array $config;
	private string $keyFile;
	private TotpState $state;
	private $persist;
	private $mountRw;
	private $mountRo;

	/**
	 *	@param array $config The configuration array, kept by reference.
	 *	@param string $key_file Path of the key file.
	 *	@param TotpState $state Runtime state (last accepted counter).
	 *	@param callable $persist Saves the configuration (write_config).
	 *	@param callable|null $mount_rw Makes the key file location writable.
	 *	@param callable|null $mount_ro Makes it read-only again.
	 */
	public function __construct(array &$config,string $key_file,TotpState $state,callable $persist,?callable $mount_rw = null,?callable $mount_ro = null) {
		$this->config = &$config;
		$this->keyFile = $key_file;
		$this->state = $state;
		$this->persist = $persist;
		$this->mountRw = $mount_rw;
		$this->mountRo = $mount_ro;
	}

	/**
	 *	Create the object for the running WebGUI, with the global configuration and
	 *	the standard locations of the key file and the state file.
	 *	@return self
	 */
	public static function fromGlobals(): self {
		global $config,$g;

		return new self(
			$config,
			$g['cf_conf_path'] . DIRECTORY_SEPARATOR . 'totp.key',
			TotpState::fromConfig($g['varrun_path'] . DIRECTORY_SEPARATOR . 'totp_state.json',$config),
			'write_config',
			'conf_mount_rw',
			'conf_mount_ro'
		);
	}

	private static function entryKey(string $uid): ?string {
		return ctype_digit($uid) ? 'u' . $uid : null;
	}

	private static function context(string $uid,string $name): string {
		return 'totp|' . $uid . '|' . $name;
	}

	private function save(): void {
		($this->persist)();
	}

	/**
	 *	The stored entry of an account.
	 *	@return array|null null if there is none, or if it belongs to another login name.
	 */
	public function getEntry(string $uid,string $name): ?array {
		$key = self::entryKey($uid);
		if($key === null):
			return null;
		endif;
		$entry = $this->config['access']['totp'][$key] ?? null;
		if(!is_array($entry) || ($entry['name'] ?? null) !== $name):
			return null;
		endif;
		return $entry;
	}

	public function isEnabled(string $uid,string $name): bool {
		$entry = $this->getEntry($uid,$name);
		return $entry !== null && ($entry['enable'] ?? '') === '1';
	}

	private function recoveryHashes(?array $entry): array {
		$text = $entry['recovery'] ?? '';
		if(!is_string($text) || $text === ''):
			return [];
		endif;
		return explode(',',$text);
	}

	public function recoveryCount(string $uid,string $name): int {
		return count($this->recoveryHashes($this->getEntry($uid,$name)));
	}

	/**
	 *	Can the secret of the account be decrypted? False if the key file is missing
	 *	or does not match, for example after a configuration was restored on another system.
	 */
	public function isReadable(string $uid,string $name): bool {
		return $this->readSecret($uid,$name) !== null;
	}

	private function readSecret(string $uid,string $name): ?string {
		$entry = $this->getEntry($uid,$name);
		if($entry === null || !is_string($entry['secret'] ?? null)):
			return null;
		endif;
		$key = TotpVault::loadKey($this->keyFile,false);
		if($key === null):
			return null;
		endif;
		return TotpVault::decrypt($entry['secret'],$key,self::context($uid,$name));
	}

	/**
	 *	Turn two-factor on for an account.
	 *	@param string $uid
	 *	@param string $name Login name.
	 *	@param string $secret Base32 secret that the user has already confirmed with a valid code.
	 *	@return array|null The recovery codes in clear text (show them once), or null on failure.
	 */
	private function loadKeyForWrite(): ?string {
		if($this->mountRw !== null):
			($this->mountRw)();
		endif;
		$key = TotpVault::loadKey($this->keyFile,true);
		if($this->mountRo !== null):
			($this->mountRo)();
		endif;
		return $key;
	}

	public function activate(string $uid,string $name,string $secret): ?array {
		$key_name = self::entryKey($uid);
		$key = ($key_name === null) ? null : $this->loadKeyForWrite();
		$encrypted = ($key === null) ? null : TotpVault::encrypt($secret,$key,self::context($uid,$name));
		if($encrypted === null):
			return null;
		endif;
		$codes = TotpVault::createRecoveryCodes();
//		the 'access' branch can be an empty tag (a string) in a configuration, make sure it is an array
		$branch = &arr::make_branch($this->config,'access','totp');
		$entry = [
			'name' => $name,
			'enable' => '1',
			'secret' => $encrypted,
			'recovery' => implode(',',$codes['hashes'])
		];
//		the passkeys of the account stay
		$keys = $this->keysOf($this->getEntry($uid,$name));
		if($keys !== []):
			$entry['keys'] = $keys;
		endif;
		$branch[$key_name] = $entry;
		unset($branch);
		$this->save();
		return $codes['plain'];
	}

	/**
	 *	The accounts which have two-factor settings, also the ones that are switched off.
	 *	@return array User id => login name.
	 */
	public function accounts(): array {
		$entries = $this->config['access']['totp'] ?? null;
		if(!is_array($entries)):
			return [];
		endif;
		$result = [];
		foreach($entries as $key => $entry):
			if(is_array($entry) && is_string($entry['name'] ?? null) && preg_match('/^u(\d+)$/',(string)$key,$match) === 1):
				$result[$match[1]] = $entry['name'];
			endif;
		endforeach;
		return $result;
	}

	/**
	 *	Remove the two-factor entry of an account from the configuration array.
	 *	The caller saves the configuration.
	 *	@return bool True if there was an entry.
	 */
	public function removeEntry(string $uid): bool {
		$key = self::entryKey($uid);
		if($key !== null && isset($this->config['access']['totp'][$key])):
			unset($this->config['access']['totp'][$key]);
			return true;
		endif;
		return false;
	}

	/**
	 *	Keep the two-factor entry of an account when its login name is changed.
	 *	The secret is bound to the login name, so it is encrypted again for the new name.
	 *	If it cannot be read, the entry is still moved: the login keeps asking for the second
	 *	factor (a recovery code works) and two-factor is never turned off by a new name.
	 *	The caller saves the configuration.
	 *	@return bool True if there was an entry for the old name.
	 */
	public function renameEntry(string $uid,string $old_name,string $new_name): bool {
		$entry = $this->getEntry($uid,$old_name);
		if($entry === null):
			return false;
		endif;
		$secret = $this->readSecret($uid,$old_name);
		$key = ($secret === null) ? null : TotpVault::loadKey($this->keyFile,false);
		$encrypted = ($key === null) ? null : TotpVault::encrypt($secret,$key,self::context($uid,$new_name));
		if($encrypted !== null):
			$entry['secret'] = $encrypted;
		endif;
		$entry['name'] = $new_name;
		$this->config['access']['totp'][self::entryKey($uid)] = $entry;
		return true;
	}

	/**
	 *	Turn two-factor off for an account and forget its secret.
	 */
	public function deactivate(string $uid): void {
		if($this->removeEntry($uid)):
			$this->save();
		endif;
	}

	/**
	 *	Replace all recovery codes of an account with new ones.
	 *	@return array|null The new codes in clear text, or null if two-factor is not enabled.
	 */
	public function regenerateRecovery(string $uid,string $name): ?array {
		if(!$this->isEnabled($uid,$name)):
			return null;
		endif;
		$codes = TotpVault::createRecoveryCodes();
		$this->config['access']['totp'][self::entryKey($uid)]['recovery'] = implode(',',$codes['hashes']);
		$this->save();
		return $codes['plain'];
	}

	/**
	 *	Check the second factor of a login.
	 *	@param string $uid
	 *	@param string $name Login name.
	 *	@param string $input A TOTP code or a recovery code.
	 *	@param int|null $time Unix time, null for now.
	 *	@return string|null 'totp', 'recovery' (that code is now used up), or null if the input is not valid.
	 */
	public function checkCode(string $uid,string $name,string $input,?int $time = null,bool $appAllowed = true): ?string {
		$entry = $this->getEntry($uid,$name);
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			return null;
		endif;
		if($appAllowed && $this->checkTotp($uid,$name,$input,$time)):
			return 'totp';
		endif;
//		recovery codes still work when the secret cannot be read
		return $this->useRecoveryCode($uid,$entry,$input) ? 'recovery' : null;
	}

	/**
	 *	Check a TOTP code. A code that was already accepted is refused.
	 */
	private function checkTotp(string $uid,string $name,string $input,?int $time): bool {
		$secret = $this->readSecret($uid,$name);
		if($secret === null):
			return false;
		endif;
		$account = 'u' . $uid;
		$counter = Totp::verify($secret,$input,$this->state->lastCounter($account),1,$time);
		if($counter !== null):
			$this->state->setLastCounter($account,$counter);
		endif;
		return $counter !== null;
	}

	/**
	 *	Check a recovery code. The code is used up and the configuration is saved.
	 */
	private function useRecoveryCode(string $uid,array $entry,string $input): bool {
		$hashes = $this->recoveryHashes($entry);
		$index = TotpVault::findRecoveryCode($input,$hashes);
		if($index === null):
			return false;
		endif;
		unset($hashes[$index]);
		$this->config['access']['totp'][self::entryKey($uid)]['recovery'] = implode(',',$hashes);
		$this->save();
		return true;
	}

	/**
	 *	Does the account have an authenticator app (a TOTP secret)?
	 */
	public function hasTotp(string $uid,string $name): bool {
		$entry = $this->getEntry($uid,$name);
		return $entry !== null && ($entry['enable'] ?? '') === '1' && is_string($entry['secret'] ?? null) && $entry['secret'] !== '';
	}

	/**
	 *	The passkeys of an entry, by their handle.
	 */
	private function keysOf(?array $entry): array {
		$keys = $entry['keys'] ?? null;
		if(!is_array($keys)):
			return [];
		endif;
		return array_filter($keys,static fn($key): bool => is_array($key) && is_string($key['id'] ?? null) && is_string($key['key'] ?? null));
	}

	/**
	 *	Name of a passkey in the configuration, made from its credential id.
	 */
	private static function keyHandle(string $credentialId): string {
		return 'c' . substr(hash('sha256',$credentialId),0,16);
	}

	private static function cleanLabel(string $label): string {
		$label = trim((string)preg_replace('/[\x00-\x1f\x7f<>&"\']+/u','',$label));
		return mb_substr($label,0,self::MAX_LABEL) ?: 'Passkey';
	}

	/**
	 *	Host name (relying party id) a passkey was added with.
	 *	@return string Empty if it is not known, keys of the first version do not have it.
	 */
	private static function keyHost(array $key): string {
		$host = $key['rpid'] ?? null;
		return (is_string($host) && WebAuthn::isUsableHost($host)) ? $host : '';
	}

	/**
	 *	Can the passkey be used with this host name? A key without a stored host name is
	 *	allowed, the device and the signature check decide.
	 */
	private static function isKeyOfHost(array $key,string $rpId): bool {
		$stored = $key['rpid'] ?? '';
		return $stored === '' || $stored === $rpId;
	}

	/**
	 *	The passkeys and security keys of an account, to show them.
	 *	@return array Handle => label, added (Unix time), alg and host (empty if not known).
	 */
	public function keys(string $uid,string $name): array {
		$entry = $this->getEntry($uid,$name);
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			return [];
		endif;
		$result = [];
		foreach($this->keysOf($entry) as $handle => $key):
			$result[$handle] = [
				'label' => (string)($key['label'] ?? ''),
				'added' => (int)($key['added'] ?? 0),
				'alg' => (int)($key['alg'] ?? 0),
				'host' => self::keyHost($key)
			];
		endforeach;
		return $result;
	}

	public function hasKeys(string $uid,string $name): bool {
		return $this->keys($uid,$name) !== [];
	}

	/**
	 *	The host names the passkeys of an account were added with.
	 *	@return string[]
	 */
	public function keyHosts(string $uid,string $name): array {
		return array_values(array_unique(array_filter(array_column($this->keys($uid,$name),'host'),static fn(string $host): bool => $host !== '')));
	}

	/**
	 *	Credential ids (base64url) the browser may use to log this account in.
	 *	@param string $uid
	 *	@param string $name Login name.
	 *	@param string $rpId Host name of the page, keys of another host name are left out.
	 *	@return string[]
	 */
	public function credentialIds(string $uid,string $name,string $rpId): array {
		$entry = $this->getEntry($uid,$name);
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			return [];
		endif;
		$keys = array_filter($this->keysOf($entry),static fn(array $key): bool => self::isKeyOfHost($key,$rpId));
		return array_values(array_map(static fn(array $key): string => $key['id'],$keys));
	}

	/**
	 *	Add a passkey to an account. If the account had no second factor yet, it is turned on
	 *	and recovery codes are made.
	 *	@param string $uid
	 *	@param string $name Login name.
	 *	@param array $registration Result of WebAuthn::verifyRegistration().
	 *	@param string $label Name the user gives to the key.
	 *	@return array|null The new recovery codes in clear text (empty if the account had them already),
	 *		null if the key could not be added.
	 */
	public function addKey(string $uid,string $name,array $registration,string $label): ?array {
		$key_name = self::entryKey($uid);
		$credential = $registration['credentialId'] ?? null;
		$compact = is_string($registration['pem'] ?? null) ? WebAuthn::compactKey($registration['pem']) : null;
		$host = $registration['rpId'] ?? null;
		if(!is_string($host) || !WebAuthn::isUsableHost($host)):
			return null;
		endif;
		if($key_name === null || !is_string($credential) || $credential === '' || $compact === null || !is_int($registration['alg'] ?? null)):
			return null;
		endif;
		$entry = $this->getEntry($uid,$name);
		$codes = [];
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			$created = TotpVault::createRecoveryCodes();
			$entry = ['name' => $name,'enable' => '1','recovery' => implode(',',$created['hashes'])];
			$codes = $created['plain'];
		endif;
		$keys = $this->keysOf($entry);
		$handle = self::keyHandle($credential);
		if(count($keys) >= self::MAX_KEYS || isset($keys[$handle])):
			return null;
		endif;
		$keys[$handle] = [
			'id' => WebAuthn::base64UrlEncode($credential),
			'rpid' => $host,
			'key' => $compact,
			'alg' => (string)$registration['alg'],
			'label' => self::cleanLabel($label),
			'added' => (string)time()
		];
		$entry['keys'] = $keys;
		$branch = &arr::make_branch($this->config,'access','totp');
		$branch[$key_name] = $entry;
		unset($branch);
		$this->save();
		return $codes;
	}

	/**
	 *	Remove a passkey. If it was the last second factor, the account goes back to password only.
	 *	@return bool True if the key existed.
	 */
	public function removeKey(string $uid,string $name,string $handle): bool {
		$entry = $this->getEntry($uid,$name);
		$keys = $this->keysOf($entry);
		if($entry === null || !isset($keys[$handle])):
			return false;
		endif;
		unset($keys[$handle]);
		$key_name = self::entryKey($uid);
		if($keys === [] && !$this->hasTotp($uid,$name)):
			unset($this->config['access']['totp'][$key_name]);
		elseif($keys === []):
			unset($this->config['access']['totp'][$key_name]['keys']);
		else:
			$this->config['access']['totp'][$key_name]['keys'] = $keys;
		endif;
		$this->save();
		return true;
	}

	/**
	 *	Turn the authenticator app off but keep the passkeys. Without passkeys this is the same as deactivate().
	 */
	public function deactivateTotp(string $uid,string $name): void {
		$entry = $this->getEntry($uid,$name);
		if($entry === null):
			return;
		endif;
		if($this->keysOf($entry) === []):
			$this->deactivate($uid);
			return;
		endif;
		unset($this->config['access']['totp'][self::entryKey($uid)]['secret']);
		$this->save();
	}

	/**
	 *	Check the answer of a browser to a login with a passkey.
	 *	@param string $uid
	 *	@param string $name Login name.
	 *	@param string $credentialId Credential id the browser used (base64url).
	 *	@param string $clientDataJson
	 *	@param string $authenticatorData
	 *	@param string $signature
	 *	@param string $challenge The challenge given to the browser (base64url).
	 *	@param string $origin
	 *	@param string $rpId
	 *	@return bool
	 */
	public function checkPasskey(string $uid,string $name,string $credentialId,string $clientDataJson,string $authenticatorData,string $signature,string $challenge,string $origin,string $rpId): bool {
		$entry = $this->getEntry($uid,$name);
		if($entry === null || ($entry['enable'] ?? '') !== '1'):
			return false;
		endif;
		foreach($this->keysOf($entry) as $key):
			if(!hash_equals($key['id'],$credentialId)):
				continue;
			endif;
			if(!self::isKeyOfHost($key,$rpId)):
				return false;
			endif;
			$pem = WebAuthn::expandKey($key['key']);
			return $pem !== null && WebAuthn::verifyAssertion($pem,$clientDataJson,$authenticatorData,$signature,$challenge,$origin,$rpId) !== null;
		endforeach;
		return false;
	}

	/**
	 *	Remove the entries whose secret cannot be decrypted with the key of this system.
	 *	Used after a configuration was restored: entries from another system are useless here.
	 *	The caller saves the configuration.
	 *	@return int Number of entries removed.
	 */
	public function dropUnreadable(): int {
		$removed = 0;
		$entries = $this->config['access']['totp'] ?? null;
		if(!is_array($entries)):
			return 0;
		endif;
		$key = TotpVault::loadKey($this->keyFile,false);
		foreach($entries as $key_name => $entry):
			$uid = substr((string)$key_name,1);
			$readable = false;
			if($key !== null && is_array($entry) && is_string($entry['secret'] ?? null) && is_string($entry['name'] ?? null) && ctype_digit($uid)):
				$readable = TotpVault::decrypt($entry['secret'],$key,self::context($uid,$entry['name'])) !== null;
			endif;
			if(!$readable):
//				the passkeys do not depend on the key of this system, they stay
				if(is_array($entry) && $this->keysOf($entry) !== []):
					unset($this->config['access']['totp'][$key_name]['secret']);
					if(is_string($entry['secret'] ?? null)):
						$removed++;
					endif;
					continue;
				endif;
				unset($this->config['access']['totp'][$key_name]);
				$removed++;
			endif;
		endforeach;
		return $removed;
	}
}
