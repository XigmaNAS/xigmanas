<?php
/*
	webauthn.php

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

use InvalidArgumentException;

/**
 *	WebAuthn (passkeys and security keys): the checks the server has to do.
 *
 *	Supported: ES256 (ECDSA P-256) and RS256 keys, which is what browsers, phones
 *	and security keys create. Ed25519 is not supported (the NAS has no libsodium).
 *	The attestation statement of a new key is not verified, the server only keeps
 *	the public key ("none" attestation). That is enough to protect a login, it only
 *	means the maker of the key is not checked.
 *
 *	The functions do not store anything and do not read the request. The caller
 *	keeps the challenge in the session and passes the origin and the relying party id.
 */
class WebAuthn {

	public const FLAG_USER_PRESENT = 0x01;
	public const FLAG_USER_VERIFIED = 0x04;
	public const FLAG_ATTESTED = 0x40;
	public const ALG_ES256 = -7;
	public const ALG_RS256 = -257;
	private const CHALLENGE_BYTES = 32;
	private const CBOR_MAX_DEPTH = 8;
	private const CBOR_MAX_ITEMS = 64;
	private const MAX_CLIENT_DATA = 4096;
	private const MAX_AUTH_DATA = 8192;
	private const MAX_ATTESTATION = 65536;
	private const MAX_SIGNATURE = 1024;
	private const RSA_MIN_BYTES = 256;
	private const SPKI_P256_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
	private const RSA_ALGORITHM_IDENTIFIER = '300d06092a864886f70d0101010500';

	/**
	 *	Encode binary data as base64url, without padding.
	 *	@param string $data
	 *	@return string
	 */
	public static function base64UrlEncode(string $data): string {
		return rtrim(strtr(base64_encode($data),'+/','-_'),'=');
	}

	/**
	 *	Decode base64url text, without padding.
	 *	@param string $text
	 *	@return string|null null if the text is not valid base64url.
	 */
	public static function base64UrlDecode(string $text): ?string {
		if($text === '' || preg_match('/^[A-Za-z0-9_-]+$/',$text) !== 1):
			return null;
		endif;
		$data = base64_decode(strtr($text,'-_','+/'),true);
		return ($data === false) ? null : $data;
	}

	/**
	 *	Create a new random challenge.
	 *	@return string The challenge as base64url text.
	 */
	public static function newChallenge(): string {
		return self::base64UrlEncode(random_bytes(self::CHALLENGE_BYTES));
	}

	/**
	 *	A relying party id has to be a host name. Browsers refuse IP addresses.
	 *	@param string $host Host name of the page, without port.
	 *	@return bool
	 */
	public static function isUsableHost(string $host): bool {
		if($host === '' || strlen($host) > 253):
			return false;
		endif;
		if(filter_var(trim($host,'[]'),FILTER_VALIDATE_IP) !== false):
			return false;
		endif;
		return preg_match('/^(?=.{1,253}$)[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/',$host) === 1;
	}

	/**
	 *	Origin and relying party id of the page that is being served.
	 *	@param string|null $https Value of $_SERVER['HTTPS'].
	 *	@param string|null $hostHeader Value of $_SERVER['HTTP_HOST'], with the port if there is one.
	 *	@return array|null origin and rpId, or null if passkeys cannot be used here
	 *		(page not served over HTTPS, or the address is an IP number).
	 */
	public static function requestContext(?string $https,?string $hostHeader): ?array {
		if($https === null || $https === '' || strtolower($https) === 'off' || $hostHeader === null):
			return null;
		endif;
		if(preg_match('/^([^:\/?#@\s]+)(?::([0-9]{1,5}))?$/',strtolower($hostHeader),$match) !== 1):
			return null;
		endif;
		$host = rtrim($match[1],'.');
		$port = isset($match[2]) ? (int)$match[2] : 443;
		if(!self::isUsableHost($host) || $port < 1 || $port > 65535):
			return null;
		endif;
		return [
			'origin' => 'https://' . $host . (($port === 443) ? '' : ':' . $port),
			'rpId' => $host
		];
	}

	/**
	 *	Decode one CBOR value (RFC 8949). Only what WebAuthn uses is accepted:
	 *	integers, byte and text strings, arrays, maps, booleans and null,
	 *	all with a definite length.
	 *	@param string $data
	 *	@param int $offset Position to start at, moved behind the value.
	 *	@param int $depth
	 *	@return mixed
	 *	@throws InvalidArgumentException If the data is not valid or not supported.
	 */
	public static function cborDecode(string $data,int &$offset = 0,int $depth = 0): mixed {
		if($depth > self::CBOR_MAX_DEPTH || $offset >= strlen($data)):
			throw new InvalidArgumentException('CBOR: too deep or too short');
		endif;
		$initial = ord($data[$offset++]);
		$major = $initial >> 5;
		$info = $initial & 0x1f;
		if($major === 7):
			return match($info) {
				20 => false,
				21 => true,
				22 => null,
				default => throw new InvalidArgumentException('CBOR: unsupported simple value'),
			};
		endif;
		$value = self::cborLength($data,$offset,$info);
		switch($major):
			case 0:
				return $value;
			case 1:
				return -1 - $value;
			case 2:
			case 3:
				if($value > strlen($data) - $offset):
					throw new InvalidArgumentException('CBOR: string longer than the data');
				endif;
				$text = substr($data,$offset,$value);
				$offset += $value;
				return $text;
			case 4:
				return self::cborItems($data,$offset,$value,$depth,false);
			case 5:
				return self::cborItems($data,$offset,$value,$depth,true);
			default:
//				tags (major 6) are not used by WebAuthn
				throw new InvalidArgumentException('CBOR: unsupported type');
		endswitch;
	}

	/**
	 *	Read the length or value that follows the initial byte of a CBOR item.
	 */
	private static function cborLength(string $data,int &$offset,int $info): int {
		if($info < 24):
			return $info;
		endif;
		$size = match($info) {
			24 => 1,
			25 => 2,
			26 => 4,
			27 => 8,
			default => throw new InvalidArgumentException('CBOR: unsupported length'),
		};
		if($size > strlen($data) - $offset):
			throw new InvalidArgumentException('CBOR: truncated');
		endif;
		$value = 0;
		for($i = 0;$i < $size;$i++):
			$byte = ord($data[$offset + $i]);
			if($value > (PHP_INT_MAX >> 8)):
				throw new InvalidArgumentException('CBOR: number too big');
			endif;
			$value = ($value << 8) | $byte;
		endfor;
		$offset += $size;
		return $value;
	}

	/**
	 *	Read the items of a CBOR array or map.
	 */
	private static function cborItems(string $data,int &$offset,int $count,int $depth,bool $isMap): array {
		if($count > self::CBOR_MAX_ITEMS):
			throw new InvalidArgumentException('CBOR: too many items');
		endif;
		$result = [];
		for($i = 0;$i < $count;$i++):
			if($isMap):
				$key = self::cborDecode($data,$offset,$depth + 1);
				if(!is_int($key) && !is_string($key)):
					throw new InvalidArgumentException('CBOR: unsupported map key');
				endif;
				if(array_key_exists($key,$result)):
					throw new InvalidArgumentException('CBOR: duplicate map key');
				endif;
				$result[$key] = self::cborDecode($data,$offset,$depth + 1);
			else:
				$result[] = self::cborDecode($data,$offset,$depth + 1);
			endif;
		endfor;
		return $result;
	}

	/**
	 *	Split the authenticator data (WebAuthn 6.1).
	 *	@param string $data
	 *	@return array|null rpIdHash, flags, signCount and, for a new key,
	 *		credentialId and coseKey. null if the data is malformed.
	 */
	public static function parseAuthData(string $data): ?array {
		if(strlen($data) < 37 || strlen($data) > self::MAX_AUTH_DATA):
			return null;
		endif;
		$flags = ord($data[32]);
		$result = [
			'rpIdHash' => substr($data,0,32),
			'flags' => $flags,
			'signCount' => unpack('N',substr($data,33,4))[1],
		];
		if(($flags & self::FLAG_ATTESTED) === 0):
			return $result;
		endif;
//		attested credential data: aaguid (16), id length (2), id, public key in COSE format
		if(strlen($data) < 55):
			return null;
		endif;
		$length = unpack('n',substr($data,53,2))[1];
		if($length === 0 || $length > 1023 || strlen($data) < 55 + $length):
			return null;
		endif;
		$result['credentialId'] = substr($data,55,$length);
		$offset = 55 + $length;
		try {
			$key = self::cborDecode($data,$offset);
		} catch(InvalidArgumentException $e) {
			return null;
		}
		if(!is_array($key)):
			return null;
		endif;
		$result['coseKey'] = $key;
		return $result;
	}

	/**
	 *	Encode the length of a DER element.
	 */
	private static function derLength(int $length): string {
		if($length < 128):
			return chr($length);
		endif;
		$bytes = ltrim(pack('N',$length),"\0");
		return chr(0x80 | strlen($bytes)) . $bytes;
	}

	/**
	 *	Encode a DER element.
	 */
	private static function derElement(int $tag,string $content): string {
		return chr($tag) . self::derLength(strlen($content)) . $content;
	}

	/**
	 *	Encode an unsigned big endian number as a DER INTEGER.
	 */
	private static function derInteger(string $number): string {
		$number = ltrim($number,"\0");
		if($number === ''):
			$number = "\0";
		endif;
		if((ord($number[0]) & 0x80) !== 0):
			$number = "\0" . $number;
		endif;
		return self::derElement(0x02,$number);
	}

	/**
	 *	Make a PEM public key from a DER SubjectPublicKeyInfo.
	 */
	private static function derToPem(string $der): string {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der),64,"\n") . "-----END PUBLIC KEY-----\n";
	}

	/**
	 *	The public key of a PEM as one line of base64 text, to keep it in the configuration.
	 *	@param string $pem
	 *	@return string|null null if the PEM is not a public key.
	 */
	public static function compactKey(string $pem): ?string {
		if(openssl_pkey_get_public($pem) === false):
			return null;
		endif;
		$body = preg_replace('/-----(BEGIN|END) PUBLIC KEY-----|\s+/','',$pem);
		return (is_string($body) && $body !== '') ? $body : null;
	}

	/**
	 *	Make the PEM of a key that was kept with compactKey().
	 *	@param string $compact
	 *	@return string|null null if the text is not a valid public key.
	 */
	public static function expandKey(string $compact): ?string {
		if(preg_match('/^[A-Za-z0-9+\/]+={0,2}$/',$compact) !== 1):
			return null;
		endif;
		$der = base64_decode($compact,true);
		if($der === false):
			return null;
		endif;
		$pem = self::derToPem($der);
		return (openssl_pkey_get_public($pem) === false) ? null : $pem;
	}

	/**
	 *	Convert the public key of a new credential (COSE_Key, RFC 9052) to PEM.
	 *	@param array $key The decoded COSE key.
	 *	@return array|null pem and alg, null if the key is not supported or not valid.
	 */
	public static function coseToPem(array $key): ?array {
		$type = $key[1] ?? null;
		$alg = $key[3] ?? null;
		$der = null;
		if($type === 2 && $alg === self::ALG_ES256 && ($key[-1] ?? null) === 1):
			$x = $key[-2] ?? null;
			$y = $key[-3] ?? null;
			if(is_string($x) && is_string($y) && strlen($x) === 32 && strlen($y) === 32):
				$der = hex2bin(self::SPKI_P256_PREFIX) . "\x04" . $x . $y;
			endif;
		elseif($type === 3 && $alg === self::ALG_RS256):
			$n = $key[-1] ?? null;
			$e = $key[-2] ?? null;
			if(is_string($n) && is_string($e) && strlen(ltrim($n,"\0")) >= self::RSA_MIN_BYTES && $e !== ''):
				$rsa = self::derElement(0x30,self::derInteger($n) . self::derInteger($e));
				$der = self::derElement(0x30,hex2bin(self::RSA_ALGORITHM_IDENTIFIER) . self::derElement(0x03,"\0" . $rsa));
			endif;
		endif;
		if($der === null):
			return null;
		endif;
		$pem = self::derToPem($der);
//		openssl refuses points that are not on the curve
		$handle = openssl_pkey_get_public($pem);
		if($handle === false):
			return null;
		endif;
		return ['pem' => $pem,'alg' => $alg];
	}

	/**
	 *	Check the client data of a registration or a login.
	 *	@param string $json The clientDataJSON sent by the browser.
	 *	@param string $type 'webauthn.create' or 'webauthn.get'.
	 *	@param string $challenge The challenge that was given to the browser (base64url).
	 *	@param string $origin Origin of the page, for example https://nas.example.com
	 *	@return bool
	 */
	private static function checkClientData(string $json,string $type,string $challenge,string $origin): bool {
		if(strlen($json) > self::MAX_CLIENT_DATA):
			return false;
		endif;
		$client = json_decode($json,true);
		if(!is_array($client)):
			return false;
		endif;
		return ($client['type'] ?? null) === $type
			&& is_string($client['challenge'] ?? null) && hash_equals($challenge,$client['challenge'])
			&& is_string($client['origin'] ?? null) && hash_equals($origin,$client['origin'])
			&& ($client['crossOrigin'] ?? false) === false;
	}

	/**
	 *	Check the part of the authenticator data both steps share.
	 *	@return array|null The parsed data, null if it is not for this site or the user was not present.
	 */
	private static function checkAuthData(string $authData,string $rpId): ?array {
		$parsed = self::parseAuthData($authData);
		if($parsed === null || !hash_equals(hash('sha256',$rpId,true),$parsed['rpIdHash'])):
			return null;
		endif;
		if(($parsed['flags'] & self::FLAG_USER_PRESENT) === 0):
			return null;
		endif;
		return $parsed;
	}

	/**
	 *	Check the answer of the browser when a new key is registered.
	 *	@param string $clientDataJson
	 *	@param string $attestationObject
	 *	@param string $challenge The challenge that was given to the browser (base64url).
	 *	@param string $origin
	 *	@param string $rpId
	 *	@return array|null credentialId, rpId, pem, alg, signCount, userVerified. null if anything is wrong.
	 */
	public static function verifyRegistration(string $clientDataJson,string $attestationObject,string $challenge,string $origin,string $rpId): ?array {
		if(strlen($attestationObject) > self::MAX_ATTESTATION || !self::checkClientData($clientDataJson,'webauthn.create',$challenge,$origin)):
			return null;
		endif;
		try {
			$object = self::cborDecode($attestationObject);
		} catch(InvalidArgumentException $e) {
			return null;
		}
		if(!is_array($object) || !is_string($object['authData'] ?? null)):
			return null;
		endif;
		$parsed = self::checkAuthData($object['authData'],$rpId);
		if($parsed === null || !isset($parsed['credentialId'],$parsed['coseKey'])):
			return null;
		endif;
		$key = self::coseToPem($parsed['coseKey']);
		if($key === null):
			return null;
		endif;
		return [
			'credentialId' => $parsed['credentialId'],
			'rpId' => $rpId,
			'pem' => $key['pem'],
			'alg' => $key['alg'],
			'signCount' => $parsed['signCount'],
			'userVerified' => ($parsed['flags'] & self::FLAG_USER_VERIFIED) !== 0,
		];
	}

	/**
	 *	Check the answer of the browser at a login.
	 *	@param string $pem Public key stored when the key was registered.
	 *	@param string $clientDataJson
	 *	@param string $authenticatorData
	 *	@param string $signature
	 *	@param string $challenge The challenge that was given to the browser (base64url).
	 *	@param string $origin
	 *	@param string $rpId
	 *	@return array|null signCount and userVerified, null if the answer is not valid.
	 */
	public static function verifyAssertion(string $pem,string $clientDataJson,string $authenticatorData,string $signature,string $challenge,string $origin,string $rpId): ?array {
		if($signature === '' || strlen($signature) > self::MAX_SIGNATURE || !self::checkClientData($clientDataJson,'webauthn.get',$challenge,$origin)):
			return null;
		endif;
		$parsed = self::checkAuthData($authenticatorData,$rpId);
		if($parsed === null):
			return null;
		endif;
		$key = openssl_pkey_get_public($pem);
		if($key === false):
			return null;
		endif;
		$signed = $authenticatorData . hash('sha256',$clientDataJson,true);
		if(openssl_verify($signed,$signature,$key,OPENSSL_ALGO_SHA256) !== 1):
			return null;
		endif;
		return [
			'signCount' => $parsed['signCount'],
			'userVerified' => ($parsed['flags'] & self::FLAG_USER_VERIFIED) !== 0,
		];
	}
}
