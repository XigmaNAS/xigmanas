<?php
/*
	totp.php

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
 *	Time-based one-time passwords (RFC 6238, built on RFC 4226).
 *
 *	Only HMAC-SHA1, 6 digits and a 30 second period are used, because these
 *	are the values every authenticator app supports.
 *
 *	The functions do not store anything. The caller is responsible for keeping
 *	the secret safe and for remembering the last accepted counter.
 */
class Totp {

	public const PERIOD = 30;
	public const DIGITS = 6;
	public const SECRET_BYTES = 20;
	private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 *	Encode binary data as base32 (RFC 4648), without padding.
	 *	@param string $data
	 *	@return string
	 */
	public static function base32Encode(string $data): string {
		$bits = '';
		$length = strlen($data);
		for($i = 0;$i < $length;$i++):
			$bits .= str_pad(decbin(ord($data[$i])),8,'0',STR_PAD_LEFT);
		endfor;
		$result = '';
		foreach(str_split($bits,5) as $chunk):
			$result .= self::ALPHABET[bindec(str_pad($chunk,5,'0',STR_PAD_RIGHT))];
		endforeach;
		return $result;
	}

	/**
	 *	Decode base32 (RFC 4648). Case, spaces, hyphens and '=' padding are ignored.
	 *	@param string $text
	 *	@return string|null Binary data, or null if the text contains invalid characters.
	 */
	public static function base32Decode(string $text): ?string {
		$text = strtoupper(str_replace([' ','-','='],'',$text));
		$bits = '';
		$length = strlen($text);
		for($i = 0;$i < $length;$i++):
			$position = strpos(self::ALPHABET,$text[$i]);
			if($position === false):
				return null;
			endif;
			$bits .= str_pad(decbin($position),5,'0',STR_PAD_LEFT);
		endfor;
		$result = '';
		foreach(str_split($bits,8) as $chunk):
			if(strlen($chunk) === 8):
				$result .= chr(bindec($chunk));
			endif;
		endforeach;
		return $result;
	}

	/**
	 *	Create a new random secret.
	 *	@return string The secret as base32 text.
	 */
	public static function generateSecret(): string {
		return self::base32Encode(random_bytes(self::SECRET_BYTES));
	}

	/**
	 *	Time step counter for a point in time.
	 *	@param int|null $time Unix time, null for now.
	 *	@return int
	 */
	public static function counter(?int $time = null): int {
		return intdiv($time ?? time(),self::PERIOD);
	}

	/**
	 *	Compute the code of a counter value (RFC 4226).
	 *	@param string $secret Base32 secret.
	 *	@param int $counter
	 *	@param int $digits
	 *	@return string|null Zero padded code, or null if the secret is invalid.
	 */
	public static function code(string $secret,int $counter,int $digits = self::DIGITS): ?string {
		$key = self::base32Decode($secret);
		if($key === null || $key === '' || $counter < 0):
			return null;
		endif;
		$hash = hash_hmac('sha1',pack('J',$counter),$key,true);
		$offset = ord($hash[19]) & 0x0f;
		$value = ((ord($hash[$offset]) & 0x7f) << 24)
			| (ord($hash[$offset + 1]) << 16)
			| (ord($hash[$offset + 2]) << 8)
			| ord($hash[$offset + 3]);
		return str_pad((string)($value % (10 ** $digits)),$digits,'0',STR_PAD_LEFT);
	}

	/**
	 *	Check a code entered by the user.
	 *
	 *	Counters from ($now - $window) to ($now + $window) are accepted, which
	 *	tolerates a clock that is a little slow or fast. A counter that is not
	 *	greater than $last_counter is refused, so a code cannot be used twice.
	 *	All candidates are compared in constant time and no early exit is taken.
	 *
	 *	@param string $secret Base32 secret.
	 *	@param string $input Code typed by the user (spaces are ignored).
	 *	@param int|null $last_counter Counter of the last accepted code, null if none.
	 *	@param int $window Number of time steps tolerated in each direction.
	 *	@param int|null $time Unix time, null for now.
	 *	@return int|null The counter that matched (store it as new last counter), or null.
	 */
	public static function verify(string $secret,string $input,?int $last_counter = null,int $window = 1,?int $time = null): ?int {
		$input = str_replace(' ','',$input);
		if(preg_match('/^[0-9]{' . self::DIGITS . '}$/',$input) !== 1):
			return null;
		endif;
		$now = self::counter($time);
		$matched = null;
		for($counter = $now - $window;$counter <= $now + $window;$counter++):
			$expected = self::code($secret,$counter);
			if($expected === null):
				return null;
			endif;
			if(hash_equals($expected,$input) && ($last_counter === null || $counter > $last_counter)):
				$matched = $counter;
			endif;
		endfor;
		return $matched;
	}

	/**
	 *	Build the otpauth:// URI that authenticator apps read from a QR code.
	 *	@param string $secret Base32 secret.
	 *	@param string $account User name.
	 *	@param string $issuer Name shown in the app, e.g. the host name.
	 *	@return string
	 */
	public static function otpauthUri(string $secret,string $account,string $issuer): string {
		$label = rawurlencode($issuer) . ':' . rawurlencode($account);
//		algorithm (SHA1), digits (6) and period (30) are left out on purpose: they are the defaults of
//		all authentication apps, and a shorter link makes a smaller QR code that has room for a logo
		$query = http_build_query([
			'secret' => $secret,
			'issuer' => $issuer
		],'','&',PHP_QUERY_RFC3986);
		return 'otpauth://totp/' . $label . '?' . $query;
	}
}
