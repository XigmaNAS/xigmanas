# Two-factor authentication (TOTP)

:::{note}
Available in XigmaNAS 15.2.0.5 from revision 10764 and in 14.5.0.5 from revision 10772. The settings are
the same in both.
:::

With two-factor authentication the WebGUI asks for a second proof after the password: a 6 digit code from
an app on your phone or computer. Somebody who only knows your password cannot log in.

This page is about codes from an app (TOTP). You can also use [passkeys and security keys](webauthn.md),
alone or together with the app.

Two-factor authentication protects the login of the **WebGUI only**. SSH, the console and the file sharing
services do not ask for a code.

## Before you start

You need:

- An **authentication app**, for example FreeOTP, Aegis, Google Authenticator or Microsoft Authenticator.
- The **correct time** on the NAS and on your device. Codes change every 30 seconds, a clock which is wrong
  locks you out. Enable the time server (NTP) in **System > General**.

## Allow it on the NAS

It is off by default. As administrator:

1. Open **System > Advanced**.
2. Select **Two-factor authentication**.
3. Click **Save**.

![The two settings in System > Advanced](images/totp/advanced.png)

The menu now has **System > Two-factor authentication**. Every user who can log in to the WebGUI sets up
their own account there, the administrator and portal users alike.

## Set up your account

1. Open **System > Two-factor authentication**.
2. **Your password**: enter the password you log in with and click **Confirm**. Changes are possible for
   10 minutes, **Lock** ends this earlier.
3. Click **Enable authenticator app**. A QR image and a **Setup key** appear.
4. Scan the image with your app. If you cannot, type the setup key into the app (type: time based).
5. **Code**: enter the 6 digits the app shows now and click **Enable**.
6. **Keep the recovery codes.** They are shown only now. Then click **I have saved the codes**.

![The QR image, the setup key and the field for the code](images/totp/setup.png)

**Randomize** makes another key before you have confirmed it. After 5 wrong codes you have to start again.

## Recovery codes

You get 10 codes like `abcde-fghij`. Each one works **once**, instead of the code of the app, for example
when the phone is lost. Print them or keep them in a password manager, not only on the phone.

![The recovery codes, shown once](images/totp/recovery-codes.png)

The page shows how many are left. **New recovery codes** replaces all of them.

![The authentication app enabled, with 10 unused recovery codes](images/totp/enabled.png)

## Log in

1. Enter user name and password as usual.
2. **Authentication code or recovery code**: enter the code of the app and click **Login**.

![The login asks for the code](images/totp/login.png)

You have 5 minutes for the second step. A code which was already used is not accepted again: wait for the
next one.

## Login limits

Guessing is slowed down. The administrator changes the limits in **System > Two-factor authentication**,
section **Login limits**:

| Setting | Default | Range |
|---|---|---|
| Failed attempts | 5 | 3 to 20 |
| Blocking time | 15 minutes | 5 to 1440 minutes |

Wrong passwords block the address they come from, wrong codes block the account. A restart of the NAS
forgets the blocks.

![The section Login limits](images/totp/limits.png)

## Turn it off

Confirm your password on the page and click **Disable authenticator app**. Your passkeys, if you have any,
keep working.

If the administrator clears **Two-factor authentication** in **System > Advanced**, accounts which only use
the app log in with the password alone. Their settings are kept and work again when it is selected again.

## Lost your phone?

Log in with a **recovery code**, then disable the authenticator app and set it up again.

Without phone and recovery codes the second factor has to be reset at the **console** of the NAS (screen and
keyboard), see below. This also works for a portal user.

## Reset at the console

![The console menu with the option 14](images/totp/console-menu.png)

1. In the console menu choose **14) Reset Two-Factor Authentication**.
2. Select the account, or **All accounts**.
3. Confirm with **Yes**.

![The question before the reset, with No selected](images/totp/console-reset.png)

The authentication app, the passkeys and the recovery codes of the account are removed, and blocks after
failed logins are forgotten. **The password is not changed.** Log in and set up two-factor authentication
again.

If you also forgot the administrator password, use **3) Reset WebGUI Password**: it sets the default password
and turns off two-factor authentication of the administrator.

## Backup and restore

The secrets in the configuration are encrypted with a key which stays on the NAS
(`totp.key`, not part of a configuration backup). A backup file alone does not give away your codes.

So when you restore a configuration **on another system**, the authenticator app of the accounts is turned
off and has to be set up again. Passkeys are kept.
