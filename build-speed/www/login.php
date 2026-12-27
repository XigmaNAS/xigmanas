<?php
/*
	login.php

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

use common\arr;
use common\session;
use common\TotpAccount;
use common\TotpState;
use common\WebAuthn;

session::start();

require_once 'guiconfig.inc';

unset($input_errors);
$remote_addr = (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) ? $_SERVER['REMOTE_ADDR'] : '';
//	failed attempts are counted per IP address, by default 5 failures block the address for 15 minutes
//	(the limits can be changed on the two-factor authentication page by an administrator)
$state = TotpState::fromConfig($g['varrun_path'] . DIRECTORY_SEPARATOR . 'totp_state.json',$config);
$ip_key = 'ip:' . $remote_addr;
$totp_account = TotpAccount::fromGlobals();
//	second step of the login: the password was correct and a code from the authentication app is needed
$totp_pending = $_SESSION['totp_pending'] ?? null;
if(!is_array($totp_pending) || !is_string($totp_pending['uid'] ?? null) || !is_string($totp_pending['name'] ?? null) || !is_int($totp_pending['ts'] ?? null) || (time() - $totp_pending['ts']) > 300):
	unset($_SESSION['totp_pending']);
	$totp_pending = null;
endif;
$totp_step = is_array($totp_pending);
$login_expired = false;
/**
 *	Finish a login: start the session of the user and go to the start page.
 */
$login_finish = function(string $uid,string $name,bool $admin,?string $timezone,bool $load_language,?string $language) use ($remote_addr): void {
	write_log(sprintf('AUTH: %s logged in from IP address %s',$name,$remote_addr));
	unset($_SESSION['totp_pending']);
	session::init($uid,$name,$admin,$timezone);
	if($load_language):
		system_language_load($language);
	endif;
	header('Location: index.php');
	exit;
};
/**
 *	The password is correct. Log in, or ask for the second factor if the user has turned it on.
 */
//	two-factor authentication has to be allowed in System > Advanced
$totp_allowed = isset($config['system']['enabletotp']);
$passkeys_allowed = isset($config['system']['enablewebauthn']);
//	passkeys need HTTPS and a host name (browsers refuse an IP address)
$webauthn_context = $passkeys_allowed ? WebAuthn::requestContext($_SERVER['HTTPS'] ?? null,$_SERVER['HTTP_HOST'] ?? null) : null;
$login_password_ok = function(string $uid,string $name,bool $admin,?string $timezone,bool $load_language,?string $language) use ($login_finish,$totp_account,$totp_allowed,$passkeys_allowed,&$totp_step): void {
	if(($totp_allowed && $totp_account->hasTotp($uid,$name)) || ($passkeys_allowed && $totp_account->hasKeys($uid,$name))):
//		new session id for the step that waits for the code
		session_regenerate_id(true);
		$_SESSION['totp_pending'] = [
			'uid' => $uid,
			'name' => $name,
			'admin' => $admin,
			'timezone' => $timezone,
			'load_language' => $load_language,
			'language' => $language,
			'ts' => time(),
			'tries' => 0
		];
		$totp_step = true;
		return;
	endif;
	$login_finish($uid,$name,$admin,$timezone,$load_language,$language);
};
//	passkey login, first part: the browser asks for a challenge, the answer is JSON
if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['webauthn_begin'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	$reply = ['error' => gettext('Passkeys cannot be used on this page.')];
	if(!$totp_step):
		$reply = ['error' => gettext('The login has expired. Please log in again.')];
	elseif($webauthn_context !== null):
		$credential_ids = $totp_account->credentialIds($totp_pending['uid'],$totp_pending['name'],$webauthn_context['rpId']);
		$wait = $state->lockedFor('u:' . $totp_pending['uid']);
		if($wait > 0):
			$reply = ['error' => sprintf(gettext('Too many failed attempts. Try again in %d minutes.'),(int)ceil($wait / 60))];
		elseif($credential_ids !== []):
			$challenge = WebAuthn::newChallenge();
			$_SESSION['totp_pending']['challenge'] = $challenge;
			$_SESSION['totp_pending']['challenge_ts'] = time();
			$reply = [
				'challenge' => $challenge,
				'rpId' => $webauthn_context['rpId'],
				'allowCredentials' => array_map(static fn(string $id): array => ['type' => 'public-key','id' => $id],$credential_ids),
				'timeout' => 60000,
				'userVerification' => 'preferred'
			];
		endif;
	endif;
	echo json_encode($reply);
	exit;
endif;
//	handle the second step
if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['totp_cancel'])):
	unset($_SESSION['totp_pending']);
	$totp_pending = null;
	$totp_step = false;
	$skip_password_check = true;
elseif(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (isset($_POST['totp_code']) || isset($_POST['webauthn_finish']))):
	$skip_password_check = true;
	if(!$totp_step):
		$login_expired = true;
	else:
		$wait = max($state->lockedFor($ip_key),$state->lockedFor('u:' . $totp_pending['uid']));
		if($wait > 0):
			write_log(sprintf('AUTH: Too many failed attempts for username %s from IP address %s',$totp_pending['name'],$remote_addr));
			$input_errors = sprintf(gettext('Too many failed attempts. Try again in %d minutes.'),(int)ceil($wait / 60));
			unset($_SESSION['totp_pending']);
			$totp_step = false;
		else:
			if(isset($_POST['webauthn_finish'])):
//				passkey login, second part: check the signature of the browser, the challenge can be used only once
				$result = null;
				$challenge = $totp_pending['challenge'] ?? null;
				unset($_SESSION['totp_pending']['challenge']);
				$passkey_id = is_string($_POST['webauthn_id'] ?? null) ? $_POST['webauthn_id'] : '';
				$passkey_client = is_string($_POST['webauthn_client'] ?? null) ? WebAuthn::base64UrlDecode($_POST['webauthn_client']) : null;
				$passkey_auth = is_string($_POST['webauthn_auth'] ?? null) ? WebAuthn::base64UrlDecode($_POST['webauthn_auth']) : null;
				$passkey_sig = is_string($_POST['webauthn_sig'] ?? null) ? WebAuthn::base64UrlDecode($_POST['webauthn_sig']) : null;
				if($webauthn_context !== null && is_string($challenge) && (time() - (int)($totp_pending['challenge_ts'] ?? 0)) <= 120 && $passkey_client !== null && $passkey_auth !== null && $passkey_sig !== null):
					$passkey_ok = $totp_account->checkPasskey($totp_pending['uid'],$totp_pending['name'],$passkey_id,$passkey_client,$passkey_auth,$passkey_sig,$challenge,$webauthn_context['origin'],$webauthn_context['rpId']);
					$result = $passkey_ok ? 'passkey' : null;
				endif;
			else:
				$code = (is_string($_POST['totp_code'] ?? null)) ? $_POST['totp_code'] : '';
				$result = $totp_account->checkCode($totp_pending['uid'],$totp_pending['name'],$code,null,$totp_allowed);
			endif;
			if($result !== null):
				if($result === 'recovery'):
					write_log(sprintf('AUTH: Recovery code used by username %s from IP address %s',$totp_pending['name'],$remote_addr));
				endif;
				$state->clearFailures('u:' . $totp_pending['uid']);
				$login_finish($totp_pending['uid'],$totp_pending['name'],(bool)$totp_pending['admin'],$totp_pending['timezone'] ?? null,(bool)$totp_pending['load_language'],$totp_pending['language'] ?? null);
			endif;
//			wrong codes only count against the account: other users behind the same address are not locked out
			$state->addFailure('u:' . $totp_pending['uid']);
			write_log(sprintf('AUTH: Invalid two-factor code for username %s from IP address %s',$totp_pending['name'],$remote_addr));
			$_SESSION['totp_pending']['tries'] = (int)($totp_pending['tries'] ?? 0) + 1;
			if($_SESSION['totp_pending']['tries'] >= 5):
				unset($_SESSION['totp_pending']);
				$totp_step = false;
				$input_errors = gettext('Invalid login credentials.');
			else:
				$input_errors = isset($_POST['webauthn_finish']) ? gettext('The passkey was not accepted.') : gettext('Invalid code.');
			endif;
		endif;
	endif;
else:
	$skip_password_check = false;
endif;
$rm_name = 'REQUEST_METHOD';
$rm_activities = ['POST' => 'POST'];
if(array_key_exists($rm_name,$_SERVER)):
	$rm_value = filter_var($_SERVER[$rm_name],FILTER_CALLBACK,['options' =>
		function(string $value) use ($rm_activities) { return array_key_exists($value,$rm_activities) ? $value : null; }
	]);
else:
	$rm_value = null;
endif;
if(isset($rm_value) && !$skip_password_check):
	switch($rm_value):
		case 'POST':
//			too many failed attempts from this address: do not even look at the password
			$wait = $state->lockedFor($ip_key);
			if($wait > 0):
				write_log(sprintf('AUTH: Too many failed attempts from IP address %s',$remote_addr));
				$input_errors = sprintf(gettext('Too many failed attempts. Try again in %d minutes.'),(int)ceil($wait / 60));
				break;
			endif;
//			FreeBSD reference for regular expression: usr.sbin/pw/pw_user.c -> pw_checkname
			$regexp = '/^[0-9A-Za-z\.;\[\]_\{\}][0-9A-Za-z\-\.;\[\]_\{\}]*\$?$/';
			$username = filter_input(INPUT_POST,'username',FILTER_VALIDATE_REGEXP,['flags' => FILTER_REQUIRE_SCALAR,'options' => ['default' => null,'regexp' => $regexp]]);
			if(isset($username)):
				arr::make_branch($config,'system');
				$authentication_successful = false;
				$continue_checking = true;
				if(isset($config['system']['username']) && is_string($config['system']['username']) && ($username === $config['system']['username'])):
					if($continue_checking):
						$continue_checking = false;
						$password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : null;
						if(isset($password)):
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: No password provided for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
						if(isset($config['system']['password']) && is_string($config['system']['password'])):
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: No password configured for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						verify password
						if(password_verify($password,$config['system']['password'])):
							$authentication_successful = true;
						else:
							write_log(sprintf('AUTH: Invalid password entererd for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($authentication_successful):
						$login_password_ok('0',$username,true,null,false,null);
						break;
					endif;
				else:
					if($continue_checking):
						$continue_checking = false;
//						check if username is listed as a system user
						$users = system_get_user_list();
						$system_user_row_id = arr::search_ex($username,$users,'name');
						if($system_user_row_id !== false):
							$system_user = $users[$system_user_row_id];
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: Username %s not found from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						check if UID column exists
						if(array_key_exists('uid',$system_user)):
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: UID for username %s not found from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						check if it is a local user
						arr::make_branch($config,'access','user');
						$portal_user_row_id = arr::search_ex($system_user['uid'],$config['access']['user'],'id');
						if($portal_user_row_id !== false):
							$portal_user = $config['access']['user'][$portal_user_row_id];
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: Username %s not found in portal configuration from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						check if a password has been received
						$password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : null;
						if(isset($password)):
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: No password provided for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						check if password has been configured for user
						if(isset($system_user['password']) && is_string($system_user['password'])):
							$continue_checking = true;
						else:
							write_log(sprintf('AUTH: No password configured for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($continue_checking):
						$continue_checking = false;
//						verify password
						if(password_verify($password,$system_user['password'])):
							$authentication_successful = true;
						else:
							write_log(sprintf('AUTH: Invalid password entererd for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
					if($authentication_successful):
						if(isset($portal_user['userportal']) && is_string($portal_user['userportal'])):
							switch($portal_user['userportal']):
								case 'admin':
								case '1':
//									'admin': user has admin access permission, '1': user has user portal permission
									$language = $portal_user['language'] ?? null;
									$timezone = $portal_user['timezone'] ?? $config['system']['timezone'] ?? 'UTC';
									$login_password_ok((string)$system_user['uid'],(string)$system_user['name'],$portal_user['userportal'] === 'admin',$timezone,true,$language);
									break 2;
								default:
									write_log(sprintf('AUTH: No portal access for username %s from IP address %s',$username,$remote_addr));
									$language = null;
									break;
							endswitch;
						else:
							write_log(sprintf('AUTH: No portal access configured for username %s from IP address %s',$username,$remote_addr));
						endif;
					endif;
				endif;
				if(!$totp_step):
					$state->addFailure($ip_key);
					$input_errors = gettext('Invalid login credentials.');
				endif;
			else:
				write_log(sprintf('AUTH: Empty or invalid username %s from IP address %s',$username,$remote_addr));
				$state->addFailure($ip_key);
				$input_errors = gettext('Invalid login credentials.');
			endif;
			break;
	endswitch;
endif;
$document = new_page([],'login.php','login');
$pagecontent = $document->getElementById('pagecontent');
$loginpagedata = $pagecontent->
	addDIV(['class' => 'loginpage-workspace'])->
		addDIV(['class' => 'loginpage-frame'])->
			addDIV(['class' => 'loginpage-data']);
$loginpagedata->
	addElement('header',['class' => 'loginpage-header'])->
		push()->
		addDIV(['class' => 'loginpage-header-logo'])->
			push()->
			addDIV(['class' => 'loginpage-header-logo-left'])->
				insIMG(['src' => '/images/lock.png','alt' => ''])->
			pop()->
			addDIV(['class' => 'loginpage-header-logo-right'])->
				addA(['title' => sprintf('www.%s',get_product_url()),'href' => sprintf('https://www.%s',get_product_url()),'target' => '_blank','rel' => "noreferrer"])->
					insIMG(['src' => '/images/login_logo.png','alt' => 'logo'])->
		pop()->
		addDIV(['class' => 'loginpage-header-hostname'])->
			insDIV(['class' => 'loginpage-hostname'],system_get_hostname());
if($totp_step):
//	the second step may have been prepared in this very request, read it from the session
	$login_uid = (string)($_SESSION['totp_pending']['uid'] ?? '');
	$login_name = (string)($_SESSION['totp_pending']['name'] ?? '');
	$login_has_totp = $totp_allowed && $totp_account->hasTotp($login_uid,$login_name);
	$login_has_keys = $passkeys_allowed && $totp_account->hasKeys($login_uid,$login_name);
//	a passkey only works with the host name it was added with
	$login_keys_here = $login_has_keys && $webauthn_context !== null && $totp_account->credentialIds($login_uid,$login_name,$webauthn_context['rpId']) !== [];
	$login_body = $loginpagedata->addDIV(['class' => 'loginpage-body']);
	if($login_keys_here):
		$login_body->
			insINPUT(['type' => 'button','id' => 'passkey_login','class' => 'loginpage-body-item','value' => gettext('Use passkey or security key')])->
			insINPUT(['type' => 'hidden','name' => 'webauthn_id','value' => ''])->
			insINPUT(['type' => 'hidden','name' => 'webauthn_client','value' => ''])->
			insINPUT(['type' => 'hidden','name' => 'webauthn_auth','value' => ''])->
			insINPUT(['type' => 'hidden','name' => 'webauthn_sig','value' => ''])->
			insDIV(['id' => 'passkey_message']);
		$passkey_texts = [
			'failed' => gettext('The passkey could not be used.'),
			'unsupported' => gettext('This browser does not support passkeys.'),
			'certificate' => gettext('The browser refuses passkeys because it does not trust the certificate of this system.')
		];
		$document->add_js_document_ready(str_replace('__TEXTS__',json_encode($passkey_texts),<<<'JS'
(function(){
	var texts = __TEXTS__;
	var button = document.getElementById('passkey_login');
	var message = document.getElementById('passkey_message');
	var form = button.form;
	function decode(text) {
		text = text.replace(/-/g,'+').replace(/_/g,'/');
		while(text.length % 4) { text += '='; }
		var raw = atob(text), bytes = new Uint8Array(raw.length);
		for(var i = 0;i < raw.length;i++) { bytes[i] = raw.charCodeAt(i); }
		return bytes.buffer;
	}
	function encode(buffer) {
		var bytes = new Uint8Array(buffer), text = '';
		for(var i = 0;i < bytes.length;i++) { text += String.fromCharCode(bytes[i]); }
		return btoa(text).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
	}
	function field(name,value) { form.elements[name].value = value; }
	function show(text) {
		message.textContent = text;
		message.className = text ? 'loginpage-error' : '';
	}
	if(!window.PublicKeyCredential || !navigator.credentials) {
		show(texts.unsupported);
		button.disabled = true;
		return;
	}
	button.addEventListener('click',function() {
		show('');
		button.disabled = true;
		fetch('login.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'webauthn_begin=1'})
		.then(function(response) { return response.json(); })
		.then(function(options) {
			if(options.error) { throw new Error(options.error); }
			options.challenge = decode(options.challenge);
			options.allowCredentials = options.allowCredentials.map(function(item) { return {type:item.type,id:decode(item.id)}; });
			return navigator.credentials.get({publicKey:options});
		})
		.then(function(credential) {
			field('webauthn_id',encode(credential.rawId));
			field('webauthn_client',encode(credential.response.clientDataJSON));
			field('webauthn_auth',encode(credential.response.authenticatorData));
			field('webauthn_sig',encode(credential.response.signature));
			var finish = document.createElement('input');
			finish.type = 'hidden'; finish.name = 'webauthn_finish'; finish.value = '1';
			form.appendChild(finish);
			form.submit();
		})
		.catch(function(error) {
			button.disabled = false;
			show((error && error.message && error.name === 'Error') ? error.message : (error && /certificate/i.test(error.message || '')) ? texts.certificate : texts.failed);
		});
	});
})();
JS));
	elseif($login_has_keys && $webauthn_context !== null):
		$login_body->insDIV(['class' => 'loginpage-error'],sprintf(gettext('Your passkeys were added with another host name (%s). Open this page with that host name, or use a code.'),implode(', ',$totp_account->keyHosts($login_uid,$login_name))));
	elseif($login_has_keys && !$login_has_totp):
		$login_body->insDIV(['class' => 'loginpage-error'],gettext('Passkeys need HTTPS with a certificate the browser trusts and a host name, not an IP address. Open this page with its host name, or use a recovery code.'));
	endif;
	$login_body->
		insINPUT(['type' => 'text','id' => 'totp_code','class' => 'loginpage-body-item','name' => 'totp_code','placeholder' => $login_has_totp ? gettext('Authentication code or recovery code') : gettext('Recovery code'),'autofocus' => 'autofocus','autocomplete' => 'one-time-code'])->
		insINPUT(['type' => 'submit','value' => gettext('Login')])->
		insINPUT(['type' => 'submit','name' => 'totp_cancel','value' => gettext('Cancel'),'formnovalidate' => 'formnovalidate']);
	$focus_id = 'totp_code';
else:
	$loginpagedata->
		addDIV(['class' => 'loginpage-body'])->
			insINPUT(['type' => 'text','id' => 'username','class' => 'loginpage-body-item','name' => 'username','placeholder' => gettext('Username'),'autofocus' => 'autofocus','autocomplete' => 'username'])->
			insINPUT(['type' => 'password','id' => 'password','class' => 'loginpage-body-item','name' => 'password','placeholder' => gettext('Password'),'autocomplete' => 'current-password'])->
			insINPUT(['type' => 'submit','value' => gettext('Login')]);
	$focus_id = 'username';
endif;
$loginpagedata->
	addElement('footer',['class' => 'loginpage-footer'])->
		push()->addDIV(['class' => 'loginpage-footer-item'])->
			insA(['target' => '_blank','rel' => 'noreferrer','href' => 'https://www.xigmanas.com/forums/'],gettext('Forum'))->
		last()->addDIV(['class' => 'loginpage-footer-item'])->
			insA(['target' => '_blank','rel' => 'noreferrer','href' => 'https://www.xigmanas.com/wiki/doku.php'],gettext('Information & Manuals'))->
		last()->addDIV(['class' => 'loginpage-footer-item'])->
			insA(['target' => '_blank','rel' => 'noreferrer','href' => 'https://web.libera.chat/#xigmanas'],gettext('IRC XigmaNAS'))->
		pop()->addDIV(['class' => 'loginpage-footer-item'])->
			insA(['target' => '_blank','rel' => 'noreferrer','href' => 'https://www.paypal.com/cgi-bin/webscr?cmd=_donations&business=info%40xigmanas%2ecom&lc=US&item_name=XigmaNAS&currency_code=USD&bn=PP%2dDonationsBF%3abtn_donateCC_LG%2egif%3aNonHosted'],gettext('Donate'));
if($login_expired):
	$input_errors = gettext('The login has expired. Please log in again.');
endif;
if(!empty($input_errors)):
	$loginpagedata->
		insDIV(['class' => 'loginpage-error'],$input_errors);
endif;
$document->add_js_document_ready(sprintf('document.getElementById("%s").focus();',$focus_id));
$document->render();
