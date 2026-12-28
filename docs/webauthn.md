# Passkeys and security keys (WebAuthn)

:::{note}
Available in XigmaNAS 15.2.0.5 from revision 10771 and in 14.5.0.5 from revision 10773. The settings are
the same in both.
:::

Instead of typing a code, you can confirm the login with your fingerprint, face or device PIN, or by
touching a USB security key. The password is still asked first.

## Before you start

Browsers only allow passkeys when **all** of this is true:

- The WebGUI is opened with **HTTPS** and the browser **trusts the certificate**. A certificate which the
  browser warns about is not enough.
- You open it with a **host name**, for example `https://nas.example.com/`, not with an IP address.

Set the protocol, the certificate and the private key of the WebGUI in **System > General**.

You also need a device which has passkeys (phone, laptop, password manager) or a FIDO2 security key. Keys
of the types ES256 and RS256 work, which is what these devices create. Ed25519 is not supported.

## Allow it on the NAS

It is off by default. As administrator:

1. Open **System > Advanced**.
2. Select **WebAuthn**.
3. Click **Save**.

## Add a passkey

1. Open the WebGUI with its host name and go to **System > Two-factor authentication**.
2. **Your password**: enter your password and click **Confirm**.
3. Section **Passkeys and security keys**, **Name**: a name to recognise the key, for example `laptop`.
4. Click **Add passkey** and follow the browser.
5. If it is your first second factor, **recovery codes** are shown. Keep them, see
   [recovery codes](totp.md#recovery-codes).

An account can have up to 10 keys. Add a second one, or keep the recovery codes, so that one lost device
does not lock you out.

![A passkey added with the name laptop](images/webauthn/passkeys.png)

## Log in

1. Enter user name and password.
2. Click **Use passkey or security key** and follow the browser.

![The login with the button to use a passkey](images/webauthn/login.png)

A recovery code, or the code of the [authentication app](totp.md) if you use one, works too.

## The host name matters

A passkey belongs to the host name it was added with. If you open the WebGUI with another name, the login
says with which names your keys work. The list on the settings page shows the name of every key.

If the name of the NAS changes, log in with a recovery code, remove the old keys and add new ones.

## Remove a key

Confirm your password on the page and click **Remove** next to the key. When the last key is removed and
there is no authentication app, the account logs in with the password alone.

## Lost your key?

Log in with another key or a recovery code and remove the lost one.

Without any of them you need the **console** of the NAS, see [Lost your phone?](totp.md#lost-your-phone).
