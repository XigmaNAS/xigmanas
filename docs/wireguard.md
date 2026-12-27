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
AllowedIPs = 10.99.0.1/32
Endpoint = vpn.example.com:51820
PersistentKeepalive = 25
```

Each device needs its own key and its own address: `10.99.0.3/32` for the next one, and so on.

Activate the tunnel and open the WebGUI with the address of the NAS inside the tunnel, `10.99.0.1`.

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
| The WebGUI answers with error 403 | Add `10.99.0.0/24` to **System > General Setup > Hosts Allow** |
| After a restart of one NAS the tunnel is silent | A side without **Endpoint** waits until the other side connects again. This can take two minutes |

The state of the service is also shown in **Status > Services**.
