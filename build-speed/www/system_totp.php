<?php
/*
	system_totp.php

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

//	configure page permission, every user can manage the second factor of the own account
$pgperm['allowuser'] = true;

require_once 'autoload.php';
require_once 'auth.inc';
require_once 'guiconfig.inc';

use common\arr;
use common\session;
use common\QrCode;
use common\Totp;
use common\TotpAccount;
use common\TotpState;
use common\WebAuthn;

$sphere_scriptname = basename(__FILE__);
$sphere_header = 'Location: ' . $sphere_scriptname;
//	the account of the running session. The built-in administrator has the user id 0.
$uid = (string)($_SESSION['uid'] ?? '');
$name = (string)($_SESSION['uname'] ?? '');
if($name === '' || !ctype_digit($uid)):
	header('Location: logout.php');
	exit;
endif;
//	the authenticator app and the passkeys are allowed on their own in System > Advanced
$app_allowed = isset($config['system']['enabletotp']);
$pk_allowed = isset($config['system']['enablewebauthn']);
if(!$app_allowed && !$pk_allowed):
//	not allowed in System > Advanced
	header('Location: index.php');
	exit;
endif;
$remote_addr = (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) ? $_SERVER['REMOTE_ADDR'] : '';
$lock_key = 'pw:' . $uid;
$state = TotpState::fromConfig($g['varrun_path'] . DIRECTORY_SEPARATOR . 'totp_state.json',$config);
$is_admin_session = session::is_admin();
[$limit_failures,$limit_minutes] = TotpState::limitsFromConfig($config);
$account = TotpAccount::fromGlobals();
//	passkeys need HTTPS and a host name (browsers refuse an IP address)
$webauthn_context = !$pk_allowed ? null : WebAuthn::requestContext($_SERVER['HTTPS'] ?? null,$_SERVER['HTTP_HOST'] ?? null);
/**
 *	The round symbol of the XigmaNAS logo (the left part of the login logo) as a data URI,
 *	to put in the middle of the QR code.
 *	@return string|null Null if the image cannot be made, the code is then shown without it.
 */
function totpLogoDataUri(): ?string {
	$side = 68; // the symbol takes the first 68 x 68 pixels of the image
	$file = __DIR__ . '/images/login_logo.png';
	$source = (function_exists('imagecreatefrompng') && is_readable($file)) ? @imagecreatefrompng($file) : false;
	if($source === false || imagesx($source) < $side || imagesy($source) < $side):
		return null;
	endif;
	$symbol = imagecreatetruecolor($side,$side);
	imagealphablending($symbol,false);
	imagesavealpha($symbol,true);
	imagefill($symbol,0,0,imagecolorallocatealpha($symbol,255,255,255,127));
	imagecopy($symbol,$source,0,0,0,0,$side,$side);
	ob_start();
	imagepng($symbol);
	$png = ob_get_clean();
	return ($png === false || $png === '') ? null : 'data:image/png;base64,' . base64_encode($png);
}
/**
 *	Check the password of the logged in account, the same way as the login page does.
 */
const TOTP_UNLOCK_SECONDS = 600;
function totpQrHtml(string $secret,string $name): string {
//	the QR code of the set up as html; error correction level Q, so that the logo in the middle does not matter
	$uri = Totp::otpauthUri($secret,$name,system_get_hostname());
	$logo = null;
	$matrix = QrCode::encode($uri,QrCode::LEVEL_Q);
	if($matrix !== null):
		$logo = totpLogoDataUri();
	else:
		$matrix = QrCode::encode($uri);
	endif;
	if($matrix === null):
		return '';
	endif;
	return '<div style="text-align:center;padding:8px 0;"><div style="background:#fff;display:inline-block;padding:10px;line-height:0;border-radius:18px;box-shadow:0 4px 16px rgba(0,0,0,0.28);">' . QrCode::toSvg($matrix,5,4,$logo,true) . '</div></div>';
}
function totpKeyText(string $secret): string {
	return trim(chunk_split($secret,4,' '));
}
function totpCheckPassword(string $uid,string $name,string $password): bool {
	global $config;

	if($uid === '0' && isset($config['system']['username']) && $name === $config['system']['username']):
		return isset($config['system']['password']) && is_string($config['system']['password']) && password_verify($password,$config['system']['password']);
	endif;
	$users = system_get_user_list();
	$row = arr::search_ex($name,$users,'name');
	if($row === false):
		return false;
	endif;
	$hash = $users[$row]['password'] ?? null;
	return is_string($hash) && password_verify($password,$hash);
}
/**
 *	Ask for the current password, with a limit on wrong attempts.
 *	@return bool True if the password is correct.
 */
function totpRequirePassword(array &$input_errors): bool {
	global $uid,$name,$state,$lock_key,$remote_addr;

	$wait = $state->lockedFor($lock_key);
	if($wait > 0):
		$input_errors[] = sprintf(gtext('Too many wrong passwords. Try again in %d minutes.'),(int)ceil($wait / 60));
		return false;
	endif;
	$password = (isset($_POST['password_current']) && is_string($_POST['password_current'])) ? $_POST['password_current'] : '';
	if($password === '' || !totpCheckPassword($uid,$name,$password)):
		$state->addFailure($lock_key);
		write_log(sprintf('TOTP: Wrong password for user %s on the two-factor page from IP address %s',$name,$remote_addr));
		$input_errors[] = gtext('The current password is not correct.');
		return false;
	endif;
	$state->clearFailures($lock_key);
	return true;
}
/**
 *	The password has to be confirmed once, this opens both sections of the page for a while.
 */
function totpUnlockedUntil(): int {
	global $uid;

	$unlock = $_SESSION['totp_unlocked'] ?? null;
	if(!is_array($unlock) || ($unlock['uid'] ?? null) !== $uid):
		return 0;
	endif;
	$until = (int)($unlock['ts'] ?? 0) + TOTP_UNLOCK_SECONDS;
	return ($until > time()) ? $until : 0;
}
function totpRequireUnlocked(array &$input_errors): bool {
	if(totpUnlockedUntil() > 0):
		return true;
	endif;
	$input_errors[] = gtext('Confirm your password first.');
	return false;
}
/**
 *	A button that is greyed out until the password has been confirmed.
 */
function totpButton(string $value,string $content,?string $id = null): string {
	$button = html_button($value,$content,$id);
	return (totpUnlockedUntil() > 0) ? $button : str_replace('<button ','<button disabled="disabled" ',$button);
}
//	enabled: the account has a second factor, has_totp: it has an authenticator app (it can have passkeys instead of, or next to, the app)
$enabled = $account->isEnabled($uid,$name);
$has_totp = $account->hasTotp($uid,$name);
$input_errors = [];
$savemsg = '';
$new_codes = null;
//	adding a passkey, first part: the browser asks for the challenge, the answer is JSON
if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['webauthn_register_begin'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	$reply = ['error' => gtext('Passkeys cannot be used on this page.')];
	if($webauthn_context !== null):
		$begin_errors = [];
		if(!totpRequireUnlocked($begin_errors)):
			$reply = ['error' => implode(' ',$begin_errors)];
		elseif(count($account->keys($uid,$name)) >= TotpAccount::MAX_KEYS):
			$reply = ['error' => gtext('The maximum number of passkeys has been reached.')];
		else:
			$challenge = WebAuthn::newChallenge();
			$_SESSION['webauthn_register'] = ['challenge' => $challenge,'ts' => time()];
			$reply = [
				'challenge' => $challenge,
				'rp' => ['name' => system_get_hostname(),'id' => $webauthn_context['rpId']],
				'user' => ['id' => WebAuthn::base64UrlEncode(hash('sha256','xigmanas-user-' . $uid,true)),'name' => $name,'displayName' => $name],
				'pubKeyCredParams' => [['type' => 'public-key','alg' => WebAuthn::ALG_ES256],['type' => 'public-key','alg' => WebAuthn::ALG_RS256]],
				'timeout' => 180000,
				'attestation' => 'none',
				'authenticatorSelection' => ['residentKey' => 'preferred','userVerification' => 'preferred'],
				'excludeCredentials' => array_map(static fn(string $id): array => ['type' => 'public-key','id' => $id],$account->credentialIds($uid,$name,$webauthn_context['rpId']))
			];
		endif;
	endif;
	echo json_encode($reply);
	exit;
endif;
if($_SERVER['REQUEST_METHOD'] === 'POST'):
	$action = (isset($_POST['submit']) && is_string($_POST['submit'])) ? $_POST['submit'] : '';
//	the remove button of a passkey carries the name of the key
	$remove_handle = '';
	if(strncmp($action,'passkey_remove:',15) === 0):
		$remove_handle = substr($action,15);
		$action = 'passkey_remove';
	endif;
//	an action of a method that is not allowed (any more) is ignored
	if((in_array($action,['setup','randomize','confirm','regenerate','disable'],true) && !$app_allowed) || (in_array($action,['passkey_add','passkey_remove'],true) && !$pk_allowed)):
		header($sphere_header);
		exit;
	endif;
	switch($action):
		case 'unlock':
			if(totpRequirePassword($input_errors)):
				$_SESSION['totp_unlocked'] = ['uid' => $uid,'ts' => time()];
				header($sphere_header);
				exit;
			endif;
			break;
		case 'lock':
			unset($_SESSION['totp_unlocked'],$_SESSION['totp_setup'],$_SESSION['webauthn_register']);
			header($sphere_header);
			exit;
		case 'limits':
//			only administrators, the limits are valid for the whole system
			if(!$is_admin_session):
				header($sphere_header);
				exit;
			endif;
			$failures = filter_var($_POST['totp_maxfail'] ?? null,FILTER_VALIDATE_INT);
			$minutes = filter_var($_POST['totp_lockminutes'] ?? null,FILTER_VALIDATE_INT);
			if($failures === false || $failures < TotpState::MIN_FAILURES || $failures > TotpState::MAX_FAILURES_LIMIT):
				$input_errors[] = sprintf(gtext('The number of failed attempts must be between %d and %d.'),TotpState::MIN_FAILURES,TotpState::MAX_FAILURES_LIMIT);
			endif;
			if($minutes === false || $minutes < TotpState::MIN_LOCK_MINUTES || $minutes > TotpState::MAX_LOCK_MINUTES):
				$input_errors[] = sprintf(gtext('The blocking time must be between %d and %d minutes.'),TotpState::MIN_LOCK_MINUTES,TotpState::MAX_LOCK_MINUTES);
			endif;
			if(empty($input_errors)):
				$config['system']['totp_maxfail'] = (string)$failures;
				$config['system']['totp_lockminutes'] = (string)$minutes;
				write_config();
				write_log(sprintf('TOTP: Login limits changed to %d failed attempts and %d minutes by user %s from IP address %s',$failures,$minutes,$name,$remote_addr));
				header($sphere_header);
				exit;
			endif;
			break;
		case 'done':
//			back to the status page after the recovery codes were shown
			header($sphere_header);
			exit;
		case 'cancel':
			unset($_SESSION['totp_setup']);
			header($sphere_header);
			exit;
		case 'setup':
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
			if(!$has_totp):
				$_SESSION['totp_setup'] = ['secret' => Totp::generateSecret(),'tries' => 0];
			endif;
			header($sphere_header);
			exit;
		case 'randomize':
//			another secret (and QR code) for the same set up; the count of wrong codes is kept
			$setup = $_SESSION['totp_setup'] ?? null;
			$may_randomize = !$has_totp && totpUnlockedUntil() > 0;
			if($may_randomize && is_array($setup)):
				$_SESSION['totp_setup'] = ['secret' => Totp::generateSecret(),'tries' => (int)($setup['tries'] ?? 0)];
			endif;
			if(($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'):
//				the page asks in the background: send only the new image and key
				header('Content-Type: application/json');
				if($may_randomize && is_array($_SESSION['totp_setup'] ?? null)):
					echo json_encode(['qr' => totpQrHtml($_SESSION['totp_setup']['secret'],$name),'key' => totpKeyText($_SESSION['totp_setup']['secret'])]);
				else:
					http_response_code(409);
					echo '{}';
				endif;
				exit;
			endif;
			header($sphere_header);
			exit;
		case 'confirm':
			$setup = $_SESSION['totp_setup'] ?? null;
			if($has_totp || !is_array($setup) || !is_string($setup['secret'] ?? null)):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
			$code = (isset($_POST['code']) && is_string($_POST['code'])) ? $_POST['code'] : '';
			if(Totp::verify($setup['secret'],$code) === null):
				$_SESSION['totp_setup']['tries'] = (int)($setup['tries'] ?? 0) + 1;
				$input_errors[] = gtext('The code is not correct. Check that the clock of this system and of your device are right.');
				if($_SESSION['totp_setup']['tries'] >= 5):
//					too many wrong codes, a new secret has to be made
					unset($_SESSION['totp_setup']);
					$input_errors[] = gtext('Too many wrong codes. Start again.');
				endif;
				break;
			endif;
			$new_codes = $account->activate($uid,$name,$setup['secret']);
			unset($_SESSION['totp_setup']);
			if($new_codes === null):
				$input_errors[] = gtext('Two-factor authentication could not be saved.');
			else:
				$enabled = true;
				$has_totp = true;
				write_log(sprintf('TOTP: Authenticator app enabled for user %s from IP address %s',$name,$remote_addr));
			endif;
			break;
		case 'regenerate':
			if(!$enabled):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
			$new_codes = $account->regenerateRecovery($uid,$name);
			if($new_codes !== null):
				write_log(sprintf('TOTP: New recovery codes created for user %s from IP address %s',$name,$remote_addr));
			endif;
			break;
		case 'disable':
			if(!$has_totp):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
//			the passkeys of the account stay
			$account->deactivateTotp($uid,$name);
			$has_totp = false;
			$enabled = $account->isEnabled($uid,$name);
			write_log(sprintf('TOTP: Authenticator app disabled for user %s from IP address %s',$name,$remote_addr));
			$savemsg = $enabled ? gtext('The authenticator app has been disabled. Your passkeys still work.') : gtext('Two-factor authentication has been disabled.');
			break;
		case 'passkey_add':
//			adding a passkey, second part: the browser sent the new key, the challenge can be used only once
			$register = $_SESSION['webauthn_register'] ?? null;
			unset($_SESSION['webauthn_register']);
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
			$passkey_client = is_string($_POST['webauthn_client'] ?? null) ? WebAuthn::base64UrlDecode($_POST['webauthn_client']) : null;
			$passkey_object = is_string($_POST['webauthn_attestation'] ?? null) ? WebAuthn::base64UrlDecode($_POST['webauthn_attestation']) : null;
			if($webauthn_context === null || !is_array($register) || !is_string($register['challenge'] ?? null) || (time() - (int)($register['ts'] ?? 0)) > 200 || $passkey_client === null || $passkey_object === null):
				$input_errors[] = gtext('The passkey could not be added. Please try again.');
				break;
			endif;
			$registration = WebAuthn::verifyRegistration($passkey_client,$passkey_object,$register['challenge'],$webauthn_context['origin'],$webauthn_context['rpId']);
			if($registration === null):
				$input_errors[] = gtext('The passkey was not accepted.');
				break;
			endif;
			$passkey_label = is_string($_POST['passkey_label'] ?? null) ? $_POST['passkey_label'] : '';
			$created_codes = $account->addKey($uid,$name,$registration,$passkey_label);
			if($created_codes === null):
				$input_errors[] = gtext('The passkey could not be saved. It may be registered already, or the maximum number of passkeys has been reached.');
				break;
			endif;
			$enabled = true;
			write_log(sprintf('TOTP: Passkey added for user %s from IP address %s',$name,$remote_addr));
			if($created_codes !== []):
				$new_codes = $created_codes;
			else:
				$savemsg = gtext('The passkey has been added.');
			endif;
			break;
		case 'passkey_remove':
			if(preg_match('/^c[0-9a-f]{16}$/',$remove_handle) !== 1):
				break;
			endif;
			if(!totpRequireUnlocked($input_errors)):
				break;
			endif;
			if($account->removeKey($uid,$name,$remove_handle)):
				$enabled = $account->isEnabled($uid,$name);
				write_log(sprintf('TOTP: Passkey removed for user %s from IP address %s',$name,$remote_addr));
				$savemsg = gtext('The passkey has been removed.');
			endif;
			break;
		default:
//			unknown button, show the page again
			break;
	endswitch;
//	errors and messages are shown after a redirect, so that F5 does not send the form again
//	(and does not count one more wrong password); the recovery codes are shown at once, only this time
	if(!is_array($new_codes) && (!empty($input_errors) || $savemsg !== '')):
		$_SESSION['totp_flash'] = ['errors' => $input_errors,'message' => $savemsg];
		header($sphere_header);
		exit;
	endif;
endif;
$flash = $_SESSION['totp_flash'] ?? null;
unset($_SESSION['totp_flash']);
if(is_array($flash)):
	$input_errors = array_values(array_filter(is_array($flash['errors'] ?? null) ? $flash['errors'] : [],'is_string'));
	$savemsg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
endif;
$setup = $_SESSION['totp_setup'] ?? null;
$unlocked_until = totpUnlockedUntil();
$ntp_enabled = !empty($config['system']['ntp']['enable']);
$pgtitle = [gtext('System'),gtext('Two-factor authentication')];
$pglocalheader = sprintf('<script src="%s"></script>',\gui\asset::url('js/totp.js'));
include_once 'fbegin.inc';
?>
<script>
//<![CDATA[
$(window).on("load",function() {
<?php // Init spinner.?>
	$("#iform").submit(function() { spinner(); });
	$(".spin").click(function() { spinner(); });
});
//]]>
</script>
<?php
if($webauthn_context !== null):
	$passkey_texts = [
		'failed' => gtext('The passkey could not be created.'),
		'unsupported' => gtext('This browser does not support passkeys.'),
		'exists' => gtext('This device already has a passkey for this account, possibly synced from another of your devices. You can log in with it, there is no need to add it again.'),
		'certificate' => gtext('The browser refuses passkeys because it does not trust the certificate of this system.')
	];
?>
<script>
//<![CDATA[
(function() {
	var texts = <?=json_encode($passkey_texts);?>;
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
//	the content of the form is replaced in the background (totp.js): look everything up at the click
	document.addEventListener('click',function(event) {
		var button = event.target;
		if(!button || button.id !== 'passkey_add_button') { return; }
		var form = document.getElementById('iform');
		var message = document.getElementById('passkey_message');
		function show(text) {
			message.textContent = text;
			message.style.color = text ? '#c00' : '';
		}
		if(!window.PublicKeyCredential || !navigator.credentials) {
			show(texts.unsupported);
			return;
		}
		show('');
		button.disabled = true;
		fetch(form.getAttribute('action'),{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'webauthn_register_begin=1&authtoken=' + encodeURIComponent(form.elements['authtoken'].value)})
		.then(function(response) { return response.json(); })
		.then(function(options) {
			if(options.error) { throw new Error(options.error); }
			options.challenge = decode(options.challenge);
			options.user.id = decode(options.user.id);
			options.excludeCredentials = options.excludeCredentials.map(function(item) { return {type:item.type,id:decode(item.id)}; });
			return navigator.credentials.create({publicKey:options});
		})
		.then(function(credential) {
			form.elements['webauthn_client'].value = encode(credential.response.clientDataJSON);
			form.elements['webauthn_attestation'].value = encode(credential.response.attestationObject);
			var action = document.createElement('input');
			action.type = 'hidden'; action.name = 'submit'; action.value = 'passkey_add';
			form.appendChild(action);
//			the buttons of this form are named "submit", they hide form.submit()
			HTMLFormElement.prototype.submit.call(form);
		})
		.catch(function(error) {
			button.disabled = false;
//			errors of the server have the name Error, the others come from the browser
			var name = (error && error.name) ? error.name : '';
			if(name === 'Error' && error.message) { show(error.message); }
			else if(name === 'InvalidStateError') { show(texts.exists); }
			else if(error && /certificate/i.test(error.message || '')) { show(texts.certificate); }
			else { show(texts.failed + (name ? ' (' + name + ')' : '')); }
		});
	});
})();
//]]>
</script>
<?php
endif;
?>
<form action="<?=$sphere_scriptname;?>" method="post" name="iform" id="iform" class="pagecontent" autocomplete="off"><div class="area_data_top"></div><div id="area_data_frame">
<?php
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
	if(!empty($savemsg)):
		print_info_box($savemsg);
	endif;
//	Enter in a field presses the first button of the form: that must not be "Lock"
	if($unlocked_until > 0 && !is_array($new_codes)):
		echo '<button name="submit" type="submit" value="',is_array($setup) ? 'confirm' : 'done','" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;"></button>';
	endif;
	if($app_allowed && !$ntp_enabled):
		print_warning_box(
			gtext('The time server (NTP) is not enabled. Two-factor codes depend on the correct time, a clock that is wrong will lock users out.')
			. ' '
			. sprintf(gtext('Enable it in %s.'),'<a href="system.php#ntp_enable_tr">' . gtext('System > General') . '</a>')
		);
	endif;
//	the password is confirmed once, for the authenticator app and for the passkeys
	if(!is_array($new_codes)):
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Confirm with your password'));
?>
		</thead>
		<tbody>
<?php
			if($unlocked_until > 0):
?>
			<tr>
				<td class="celltag"><?=gtext('Status');?></td>
				<td class="celldata"><?=htmlspecialchars(sprintf(gtext('Confirmed. Changes are possible until %s.'),date('H:i',$unlocked_until)));?> <?=html_button('lock',gtext('Lock'));?></td>
			</tr>
<?php
			else:
				html_passwordbox2('password_current',gtext('Your password'),'',gtext('The password you use to log in to the WebGUI. Confirm it to change anything below.'),false);
?>
			<tr>
				<td class="celltag"></td>
				<td class="celldata"><?=html_button('unlock',gtext('Confirm'));?></td>
			</tr>
<?php
			endif;
?>
		</tbody>
	</table>
<?php
	endif;
	if($app_allowed):
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Authenticator app (TOTP)'));
?>
		</thead>
		<tbody>
<?php
			html_text2('account',gtext('Account'),htmlspecialchars($name));
			html_text2('servertime',gtext('Time of this system'),htmlspecialchars(date('Y-m-d H:i:s T')));
			if(is_array($setup)):
				html_text2('status',gtext('Status'),gtext('Setting up.'));
			elseif($has_totp):
				$status = gtext('Enabled.');
				if(!$account->isReadable($uid,$name)):
					$status .= ' ' . gtext('The secret cannot be read on this system. Disable the authenticator app and set it up again.');
				endif;
				html_text2('status',gtext('Status'),htmlspecialchars($status));
			else:
				html_text2('status',gtext('Status'),gtext('Disabled.'));
			endif;
			if($enabled && !is_array($setup)):
				html_text2('recovery',gtext('Recovery codes'),htmlspecialchars(sprintf(gtext('Unused recovery codes: %d.'),$account->recoveryCount($uid,$name))));
			endif;
			if(is_array($setup) && !is_array($new_codes)):
?>
			<tr>
				<td class="celltag"><?=gtext('Authentication app');?></td>
				<td class="celldata">
					<p><?=gtext('Scan this image with an authentication app (for example FreeOTP, Aegis, Google Authenticator or Microsoft Authenticator), then enter the code that the app shows.');?></p>
<?php
				echo '<div id="totp_qr">',totpQrHtml($setup['secret'],$name),'</div>';
?>
				</td>
			</tr>
			<tr>
				<td class="celltag"><?=gtext('Setup key');?></td>
				<td class="celldata">
					<code id="totp_key" style="font-size:1.2em;"><?=htmlspecialchars(totpKeyText($setup['secret']));?></code><br/>
					<?=gtext('If you cannot scan the image, enter this key in the app (type: time based).');?>
				</td>
			</tr>
<?php
				html_inputbox2('code',gtext('Code'),'',gtext('The 6 digits that the app shows now.'),true,10,false,false,7);
			endif;
			if(!is_array($setup) && !is_array($new_codes)):
?>
			<tr>
				<td class="celltag"></td>
				<td class="celldata"><?=($enabled ? totpButton('regenerate',gtext('New recovery codes')) . ' ' : '') . ($has_totp ? totpButton('disable',gtext('Disable authenticator app')) : totpButton('setup',gtext('Enable authenticator app')));?></td>
			</tr>
<?php
			endif;
?>
		</tbody>
	</table>
<?php
	endif;
	if($pk_allowed && !is_array($setup) && !is_array($new_codes)):
		$passkeys = $account->keys($uid,$name);
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Passkeys and security keys'));
?>
		</thead>
		<tbody>
<?php
			if(!$app_allowed):
				html_text2('account',gtext('Account'),htmlspecialchars($name));
			endif;
			if($webauthn_context === null):
				html_text2('passkey_unavailable',gtext('Status'),gtext('Passkeys need HTTPS with a certificate the browser trusts and a host name, not an IP address. Open this page as https://host-name/ to add a passkey.'));
			endif;
			if($passkeys === []):
				html_text2('passkey_none',gtext('Registered keys'),gtext('None.'));
			endif;
			foreach($passkeys as $handle => $passkey):
				$passkey_info = sprintf(gtext('Added %s'),($passkey['added'] > 0) ? date('Y-m-d H:i',$passkey['added']) : '-');
				if($passkey['host'] !== ''):
					$passkey_info .= ', ' . sprintf(gtext('for %s'),$passkey['host']);
					if($webauthn_context !== null && $passkey['host'] !== $webauthn_context['rpId']):
						$passkey_info .= ' (' . gtext('does not work with the host name of this page') . ')';
					endif;
				endif;
?>
			<tr>
				<td class="celltag"><?=htmlspecialchars($passkey['label']);?></td>
				<td class="celldata"><?=htmlspecialchars($passkey_info);?> <?=totpButton('passkey_remove:' . $handle,gtext('Remove'),'button_passkey_remove_' . $handle);?></td>
			</tr>
<?php
			endforeach;
			if($webauthn_context !== null):
				html_inputbox2('passkey_label',gtext('Name'),'',gtext('A name to recognize the key, for example the device. Used when adding a key.'),false,30,$unlocked_until === 0,false,40);
?>
			<tr>
				<td class="celltag"></td>
				<td class="celldata">
					<input type="hidden" name="webauthn_client" value="">
					<input type="hidden" name="webauthn_attestation" value="">
					<input type="button" id="passkey_add_button" class="formbtn"<?=($unlocked_until > 0) ? '' : ' disabled="disabled"';?> value="<?=htmlspecialchars(gtext('Add passkey'));?>">
					<div id="passkey_message"></div>
				</td>
			</tr>
<?php
			endif;
?>
		</tbody>
	</table>
<?php
	endif;
	if(is_array($new_codes)):
?>
	<div id="totp_codes">
		<p><strong><?=gtext('Recovery codes');?></strong></p>
		<p><?=gtext('Keep these codes in a safe place. Each code can be used once instead of the code of the app, for example when the device is lost. They are shown only now.');?></p>
		<pre style="font-size:1.2em;line-height:1.6;"><?=htmlspecialchars(implode("\n",$new_codes));?></pre>
	</div>
	<div id="submit">
<?php
		echo html_button('done',gtext('I have saved the codes'));
?>
	</div>
<?php
	elseif(is_array($setup)):
?>
	<div id="submit">
<?php
		echo totpButton('confirm',gtext('Enable'));
//		same look as html_button(), but without the browser check of the required fields
		echo '<button name="submit" type="submit" class="formbtn" value="randomize" id="button_randomize" formnovalidate="formnovalidate"' . (($unlocked_until > 0) ? '' : ' disabled="disabled"') . '>' . htmlspecialchars(gtext('Randomize')) . '</button>';
		echo html_button('cancel',gtext('Cancel'));
?>
	</div>
<?php
	endif;
	if($is_admin_session && !is_array($setup) && !is_array($new_codes)):
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Login limits'));
?>
		</thead>
		<tbody>
<?php
			html_inputbox2('totp_maxfail',gtext('Failed attempts'),$_POST['totp_maxfail'] ?? (string)$limit_failures,sprintf(gtext('Default: 5 attempts. Failed attempts before an address or an account is blocked (%d to %d). Also counts wrong passwords at the login.'),TotpState::MIN_FAILURES,TotpState::MAX_FAILURES_LIMIT),true,5);
			html_inputbox2('totp_lockminutes',gtext('Blocking time'),$_POST['totp_lockminutes'] ?? (string)$limit_minutes,sprintf(gtext('Default: 15 minutes. Time an address or an account stays blocked (%d to %d minutes). The block is forgotten when the system restarts.'),TotpState::MIN_LOCK_MINUTES,TotpState::MAX_LOCK_MINUTES),true,5);
?>
			<tr>
				<td class="celltag"></td>
				<td class="celldata"><?=html_button('limits',gtext('Save limits'));?></td>
			</tr>
		</tbody>
	</table>
<?php
	endif;
?>
	<div id="remarks">
<?php
		$helpinghand = '<div id="enumeration"><ul>' .
			'<li>' . gtext('After the password, the login asks for a code from an authentication app on your device, or for a passkey or security key.') . '</li>' .
			'<li>' . gtext('You can use the app, passkeys, or both. Passkeys work only over HTTPS with a certificate the browser trusts, and with a host name, not with an IP address.') . '</li>' .
			'<li>' . gtext('A passkey only works with the host name it was added with. Keep the recovery codes in case the name changes.') . '</li>' .
			'<li>' . gtext('The login also accepts a recovery code, which works only once.') . '</li>' .
			'<li>' . gtext('If you lose your phone and your recovery codes, choose "Reset WebGUI Password" in the console menu: it sets the default password and turns off two-factor authentication for the administrator account. For a portal user, the administrator has to disable it.') . '</li>' .
			'<li>' . sprintf(gtext('Failed attempts are limited: after %d wrong passwords the address is blocked, and after %d wrong codes the account is blocked, for %d minutes.'),$limit_failures,$limit_failures,$limit_minutes) . '</li>' .
			'</ul></div>';
		html_remark2('note',gtext('Note'),$helpinghand);
?>
	</div>
<?php
	include_once 'formend.inc';
?>
</div><div class="area_data_pot"></div></form>
<?php
include_once 'fend.inc';
