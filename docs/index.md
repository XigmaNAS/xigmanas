# XigmaNAS documentation

:::{note}
This is a **sample** to decide about the future of the documentation. The
[current wiki](https://www.xigmanas.com/wiki/) stays the reference until then.
:::

XigmaNAS is a network-attached storage system based on FreeBSD, with ZFS and a web interface (WebGUI).

| I want to... | Page |
|---|---|
| install XigmaNAS on a new machine | [](installation.md) |
| move to a newer version | [](upgrade.md) |
| create a pool and datasets | [](zfs.md) |
| reach the NAS from outside | [](wireguard.md) |
| copy my data to another NAS | [](replication.md) |
| give the time to your network | [](ntp-server.md) |
| protect the login with a code or a passkey | [](totp.md), [](webauthn.md) |

```{toctree}
:hidden:

installation
upgrade
zfs
ntp-server
wireguard
replication
totp
webauthn
contributing
```
