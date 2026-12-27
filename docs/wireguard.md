# WireGuard VPN

:::{note}
Available in XigmaNAS 15.2.0.5 from revision 10784 and in 14.5.0.5 from revision 10785. The settings are
the same in both.
:::

WireGuard gives your phone, your laptop or another NAS an encrypted way to the NAS from outside. The WebGUI
does not have to be reachable from the internet.

## Before you start

You need:

- A **public address or host name** of your network, for example `vpn.example.com`. If your provider changes
  the address, use a dynamic DNS name.
- A router that can **forward one UDP port** to the NAS. This does not work behind a provider that gives you
  no public address (CGNAT).
- A **private network for the tunnel** that is not used anywhere else. This page uses `10.99.0.0/24`.

## Set up the NAS

1. Open **Services > WireGuard**, tab **Settings**, and click **Edit**.
2. Select **Enable**.
3. **Interface Address**: the address of the NAS inside the tunnel, with prefix length: `10.99.0.1/24`.
4. **UDP Port**: `51820` is the default.
5. Click **Apply**. A key pair is created and the **Public Key** is shown. You need it for every device.
6. Forward this UDP port in your router to the NAS.

![The WireGuard settings with Enable selected](images/wireguard/settings.png)

After **Apply** the page shows that the service is running, and the public key of the NAS:

![The WireGuard service running](images/wireguard/status.png)

| Setting | Meaning |
|---|---|
| Interface Address | One or more addresses, separated by commas, IPv4 or IPv6 |
| UDP Port | The port the NAS listens on |
| Public Key | Give it to the other side. It is not secret |
| New Key Pair | Creates a new private key. All peers then need the new public key |

The private key is stored in the configuration of the NAS and is never shown. A backup of the
configuration contains it, so keep the backup in a safe place.

## Add a phone or a laptop

Install the [WireGuard app](https://www.wireguard.com/install/) on the device and create an empty tunnel.
The app creates a key pair and shows its public key.

On the NAS open the tab **Peers** and add a peer:

![The form to add a peer, filled in for a phone](images/wireguard/peer-add.png)

| Field | Value |
|---|---|
| Name | For example `phone` |
| Public Key | The public key shown by the app |
| Allowed IPs | The address of this device: `10.99.0.2/32` |
| Endpoint | Empty, a phone has no fixed address |
| Keepalive | Empty, the device sends it. The form comes with `25`: delete it |

Click **Add**, then **Apply changes**. The peer is in the list:

![The list of peers](images/wireguard/peers.png)

Then complete the tunnel on the device:

```ini
[Interface]
PrivateKey = <created by the app>
Address = 10.99.0.2/32

[Peer]
PublicKey = <public key of the NAS>
AllowedIPs = 10.99.0.1/32, 192.168.1.105/32
Endpoint = vpn.example.com:51820
PersistentKeepalive = 25
```

Each device needs its own key and its own address: `10.99.0.3/32` for the next one, and so on.

`192.168.1.105` stands for the address of the NAS in your home network. Use your own. It is needed for the
WebGUI, which listens only on that address and not on the address inside the tunnel.

## Open the WebGUI from outside

The WebGUI accepts only the addresses in **System > General Setup > Hosts Allow**. When the field is empty,
that is the home network. Add the network of the tunnel, and keep your home network in the list:

```text
192.168.1.0/24 10.99.0.0/24
```

```{warning}
The field replaces the default, it does not add to it. With only `10.99.0.0/24` in it, the WebGUI no longer
opens from your home network.
```

The entries are separated by spaces. Save, and restart the WebGUI if the page still answers with error 403:
option **Restart WebGUI** in the console menu.

Then activate the tunnel on the device, with mobile data or another network, and open
`http://192.168.1.105`, the address of the NAS in your home network.

## Example: test it from a mobile network

This is a setup that was tested with a phone on mobile data and a router with pfSense.

**1. Forward the port in pfSense.** In **Firewall > NAT > Port Forward** click **Add**:

| Field | Value |
|---|---|
| Interface | WAN |
| Protocol | UDP |
| Destination | WAN address |
| Destination port range | `51821` to `51821` |
| Redirect target IP | `192.168.1.105`, the NAS |
| Redirect target port | `51820`, the **UDP Port** of the NAS |

Keep **Add associated filter rule**, click **Save** and then **Apply Changes**. The outside port can be the
same `51820`. Here it is another one, so it does not collide with other VPNs on the router.

![The port forward rule in pfSense](images/wireguard/pfsense-rule.png)

**2. Set up the phone.** The **Endpoint** is the public address of your router, or a name that points to it,
with the outside port. pfSense shows the address in **Status > Interfaces > WAN**. The app of this example is
in Spanish:

![The tunnel in the WireGuard app](images/wireguard/phone-tunnel.png)

**3. Test it.** Turn off Wi-Fi, activate the tunnel and open `http://192.168.1.105`. The login page of the
NAS appears, and the app shows the received and sent data and the time of the last handshake.

![The login page of the NAS on the phone](images/wireguard/phone-login.png)

## Connect two NAS

One NAS must be reachable from the internet, here **NAS A**. **NAS B** connects to it.

Set up both as described above, with different addresses, and add each one as a peer of the other:

| | On NAS A | On NAS B |
|---|---|---|
| Interface Address | `10.99.0.1/24` | `10.99.0.2/24` |
| Peer: Public Key | Public key of NAS B | Public key of NAS A |
| Peer: Allowed IPs | `10.99.0.2/32` | `10.99.0.1/32` |
| Peer: Endpoint | Empty | `vpn.example.com:51820` |
| Peer: Keepalive | Empty | `25` |

Only NAS A needs the port forwarded in its router.

## Pre-shared key (optional)

A pre-shared key is an extra secret for one peer. It must be the same on both sides. In the peer:

- **Create a pre-shared key** creates one on the NAS. Save, then copy the **Current Pre-shared Key** to the
  other side.
- **Enter Pre-shared Key** takes a key that the other side already has.

In the configuration of a device it goes in the `[Peer]` section:

```ini
PresharedKey = <the key>
```

## Disable or remove a peer

In the tab **Peers** you can disable or delete a peer, then click **Apply changes**. A disabled peer can no
longer connect. If a phone is lost, delete its peer.

## Routes

The NAS adds a route for every address in **Allowed IPs**. It never adds a default route, so `0.0.0.0/0`
and `::/0` have no effect on the NAS.

This page covers access to the NAS itself. Reaching other devices of your home network through the tunnel
needs more setup and is not covered here.

## Is a device connected?

:::{note}
The status page and the log are not in the revisions named at the top of this page. They come in a later one.
:::

Open **Diagnostics > Information > WireGuard**. For every peer it shows:

| Line | Meaning |
|---|---|
| Latest Handshake | How long ago the device and the NAS agreed on a key. `Never`: it has not connected since the service started |
| Connects From | The address and port the device connects from |
| Received, Sent | The data which went through the tunnel since the service started |

![The status of a connected phone](images/wireguard/information.png)

The page refreshes every 5 seconds, **Updated** shows the time. A connected device renews its handshake
about every two minutes while it sends data. If the time stops changing, reload the page.

## Log

**Diagnostics > Log**, entry **WireGuard**, lists when the service was started and stopped, and its errors,
for example a configuration which was not accepted.

![The WireGuard log](images/wireguard/log.png)

The log does not list the connections of the devices, use the status page for that.

## It does not work

Open a shell on the NAS and run:

```sh
wg show
```

A working connection has a recent **latest handshake** and counts received and sent data.

| Problem | What to check |
|---|---|
| The settings page says WireGuard is enabled but not running | Run `/etc/rc.d/wireguard start` to see the reason |
| No latest handshake | The port forwarding in the router, the **Endpoint**, and the public keys on both sides |
| Handshake, but no answer | **Allowed IPs** on both sides |
| The WebGUI refuses the connection on `10.99.0.1` | Open it with the home network address of the NAS, and add that address to **AllowedIPs** of the device |
| The WebGUI answers with error 403 | **Hosts Allow**, see [Open the WebGUI from outside](#open-the-webgui-from-outside) |
| After a restart of one NAS the tunnel is silent | A side without **Endpoint** waits until the other side connects again. This can take two minutes |

The state of the service is also shown in **Status > Services**.
