# NTP server

The NAS can give the time to the other computers and devices of your network with NTP, the Network Time
Protocol. This is useful when the devices have no access to the internet, or when you want all of them to
use the same clock.

Available in XigmaNAS 15.2.0.5 from revision 10931.

The older **SAMBA time server** is a different thing and NTP clients cannot use it.

## Before you start

Open **System > General** and check the settings of the NAS's own clock:

1. Select **Enable NTP**.
2. **NTP Time Server**: the servers the NAS takes the time from, separated by a space.
3. If you use a host name, set at least one DNS server.

A NAS without internet access does not need these settings, see [Without internet access](#without-internet-access).

## Set up the NAS

1. Open **Services > NTP Server** and click **Edit**.
2. Select **Enable**.
3. Click **Apply**.
4. Click **Apply changes**.

**Service Active** shows **Yes**. The server also appears in **Status > Services**.

![The running NTP server](images/ntp-server/ntp-server-settings.png)

| Setting | Meaning |
|---|---|
| Time Servers | The servers of **System > General**. You change them there |
| Local Clock | Serve the clock of the NAS when no time server can be reached |
| Allowed Networks | Who may ask for the time. Empty: every client |
| Additional Parameters | Lines added to `ntp.conf`, for experts |

The clients can only ask for the time. They cannot query or change the server.

While the NTP server runs, the NAS keeps its clock synchronized all the time. The setting **Time
Synchronization** of **System > General** is not used.

## See if the server is synchronized

Open **Diagnostics > Information > NTP Server**. The page shows the time servers the NAS talks to, as the
command `ntpq -p` prints them, and it updates every few seconds.

![The time servers of the NAS, the one marked with * sets its clock](images/ntp-server/ntp-server-status.png)

| Column | Meaning |
|---|---|
| remote | The time server. A `*` in front marks the one which sets the clock of the NAS |
| st | Stratum, the distance to a reference clock. `16` means not usable |
| reach | `0` means no answer yet |
| offset | Difference to the clock of that server, in milliseconds |

A line with `.POOL.` stands for a pool of servers, its stratum `16` is normal. A `*` appears some seconds
after the start.

## Limit the clients

In **Allowed Networks** write IP addresses or networks with prefix length, separated by a space:

```
192.168.1.0/24 fd00::/64
```

The server does not answer the other clients.

If you use a firewall, allow incoming UDP port 123.

## Without internet access

Select **Local Clock**. The NAS then gives its own time to the clients, right or wrong, so set it first in
**System > General**, field **System Time**.

After the start the server needs a few minutes before the clients accept it.

## Set up the clients

Use the IP address or the host name of the NAS. These examples use `192.168.1.10`.

**Windows**, in a terminal opened as administrator:

```
w32tm /config /manualpeerlist:"192.168.1.10" /syncfromflags:manual /update
w32tm /resync
```

A computer which is member of a domain takes the time from the domain, do not change it.

**Linux with systemd**, in `/etc/systemd/timesyncd.conf`:

```
[Time]
NTP=192.168.1.10
```

Then run `sudo systemctl restart systemd-timesyncd` and check with `timedatectl timesync-status`.

**macOS**: **System Settings > General > Date & Time**, set the server next to **Set time and date
automatically**.

## If a client gets no time

- **Just started?** After the start, or after a large correction of the clock, the server can need some
  minutes until it is synchronized. Clients do not use it before.
- **Service Active** shows **No**: look at **Diagnostics > Log** for lines of `ntpd`.
- **Diagnostics > Information > NTP Server** shows no line with a `*`: the NAS has no time from its
  servers. Check DNS and the internet connection.
- Check **Allowed Networks** and the firewall.
- **No time server can be reached** and **Local Clock** is off: the server has no time to give.
