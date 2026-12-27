<?php
/*
	totpvault.php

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
 *	Protects TOTP secrets and recovery codes before they are written to config.xml.
 *
 *	A TOTP secret cannot be stored as a hash because the server needs the
 *	original value to compute the codes. Instead the secret is encrypted with
 *	AES-256-GCM. The key lives in a separate file (mode 0600) and is therefore
 *	not part of a configuration backup, which only contains config.xml.
 *
 *	This protects exported or leaked copies of config.xml. It does not protect
 *	against someone who can read the key file on the running system.
 *
 *	Recovery codes are only ever compared, so they are stored as password hashes.
 */
class TotpVault {

	public const KEY_BYTES = 32;
	public const RECOVERY_CODES = 10;
	private const PREFIX = 'v1:';
	private const CIPHER = 'aes-256-gcm';
	private const IV_BYTES = 12;
	private const TAG_BYTES = 16;
	private const RECOVERY_ALPHABET = '23456789abcdefghjkmnpqrstuvwxyz';

	/**
	 *	Read the key file. The file is created when it does not exist and $create is true.
	 *	@param string $key_file Path of the key file.
	 *	@param bool $create
	 *	@return string|null The raw key, or null if it is missing, unreadable or has the wrong size.
	 */
	public static function loadKey(string $key_file,bool $create = false): ?string {
		if(is_file($key_file)):
			return self::readKeyFile($key_file);
		endif;
		return $create ? self::createKeyFile($key_file) : null;
	}

	/**
	 *	Read an existing key file.
	 *	@return string|null The raw key, or null if it is unreadable or has the wrong size.
	 */
	private static function readKeyFile(string $key_file): ?string {
		$key = @file_get_contents($key_file);
		return (is_string($key) && strlen($key) === self::KEY_BYTES) ? $key : null;
	}

	/**
	 *	Create a new key file with restrictive permissions from the start.
	 *	@return string|null The raw key, or null if it could not be written.
	 */
	private static function createKeyFile(string $key_file): ?string {
		$key = random_bytes(self::KEY_BYTES);
//		fail if the file appeared meanwhile
		$old_umask = umask(0077);
		$handle = @fopen($key_file,'xb');
		umask($old_umask);
		if($handle === false):
//			somebody else created it just now, read it
			return self::loadKey($key_file,false);
		endif;
		$written = fwrite($handle,$key);
		fflush($handle);
		fclose($handle);
		if($written !== self::KEY_BYTES):
			@unlink($key_file);
			return null;
		endif;
		@chmod($key_file,0600);
		return $key;
	}

	/**
	 *	Encrypt a secret.
	 *	@param string $plain
	 *	@param string $key Raw key from loadKey().
	 *	@param string $context Binds the ciphertext to its owner (e.g. the user id), so it cannot be moved to another account.
	 *	@return string|null Text that is safe to store in config.xml, or null on failure.
	 */
	public static function encrypt(string $plain,string $key,string $context): ?string {
		if(strlen($key) !== self::KEY_BYTES):
			return null;
		endif;
		$iv = random_bytes(self::IV_BYTES);
		$tag = '';
		$cipher = openssl_encrypt($plain,self::CIPHER,$key,OPENSSL_RAW_DATA,$iv,$tag,$context,self::TAG_BYTES);
		if($cipher === false || strlen($tag) !== self::TAG_BYTES):
			return null;
		endif;
		return self::PREFIX . base64_encode($iv . $tag . $cipher);
	}

	/**
	 *	Decrypt a secret.
	 *	@param string $stored Value from encrypt().
	 *	@param string $key Raw key from loadKey().
	 *	@param string $context Must be the same text that was given to encrypt().
	 *	@return string|null The secret, or null if the key or context is wrong or the data was altered.
	 */
	public static function decrypt(string $stored,string $key,string $context): ?string {
		if(strlen($key) !== self::KEY_BYTES || strncmp($stored,self::PREFIX,strlen(self::PREFIX)) !== 0):
			return null;
		endif;
		$raw = base64_decode(substr($stored,strlen(self::PREFIX)),true);
		if($raw === false || strlen($raw) <= self::IV_BYTES + self::TAG_BYTES):
			return null;
		endif;
		$iv = substr($raw,0,self::IV_BYTES);
		$tag = substr($raw,self::IV_BYTES,self::TAG_BYTES);
		$cipher = substr($raw,self::IV_BYTES + self::TAG_BYTES);
		$plain = openssl_decrypt($cipher,self::CIPHER,$key,OPENSSL_RAW_DATA,$iv,$tag,$context);
		return ($plain === false) ? null : $plain;
	}

	/**
	 *	Create a set of one-time recovery codes.
	 *	@param int $count
	 *	@return array The codes in clear text (show them once) and the hashes to store.
	 */
	public static function createRecoveryCodes(int $count = self::RECOVERY_CODES): array {
		$plain = [];
		$hashes = [];
		$max = strlen(self::RECOVERY_ALPHABET) - 1;
		for($i = 0;$i < $count;$i++):
			$code = '';
			for($j = 0;$j < 10;$j++):
				$code .= self::RECOVERY_ALPHABET[random_int(0,$max)];
			endfor;
			$plain[] = substr($code,0,5) . '-' . substr($code,5);
			$hashes[] = password_hash($code,PASSWORD_DEFAULT);
		endfor;
		return ['plain' => $plain,'hashes' => $hashes];
	}

	/**
	 *	Check a recovery code and tell which stored hash it matches.
	 *	All hashes are checked so the time does not reveal which one matched.
	 *	@param string $input Code typed by the user, with or without the hyphen.
	 *	@param array $hashes Stored hashes.
	 *	@return int|null Index of the matching hash (remove it so the code works only once), or null.
	 */
	public static function findRecoveryCode(string $input,array $hashes): ?int {
		$input = strtolower(str_replace(['-',' '],'',$input));
		if(strlen($input) !== 10):
			return null;
		endif;
		$found = null;
		foreach($hashes as $index => $hash):
			if(is_string($hash) && password_verify($input,$hash) && $found === null):
				$found = $index;
			endif;
		endforeach;
		return $found;
	}
}
