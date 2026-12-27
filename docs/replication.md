# ZFS replication

:::{note}
New in 15.2 and 14.5.0.5.
:::

Replication copies a dataset with its snapshots to another pool of the same NAS, or to another NAS over
SSH. The first run sends everything, the next ones only the changes.

You find it in **Disks > ZFS > Scheduler > Replicate Snapshot**. Each row of the list is one *task*.

In the pictures, the red numbers are the same numbers as in the table below each picture.

## Prepare the other NAS

Skip this for a copy on the same NAS.

1. Enable SSH on the destination NAS in **Services > SSH**. Select **Public Key Authentication** and
   **Root Login**.
2. Create the dataset that will receive the copies, for example `tank/backup/nas1`.
3. On the source NAS, open **Disks > ZFS > Scheduler > Replicate Snapshot > Add**, choose
   **Another NAS (SSH)** and copy the **Public Key of this NAS**.
4. On the destination NAS, add this key to the user `root` in **Access > Public Keys**.

## Create a task

Click **+** in the list. The form has these sections: Source, Destination, Retention on the Destination,
Options and Schedule. The **Enable** box at the top switches the automatic runs of the task on and off.

### Source: what to copy

![The Source section](images/replication/form-source.png)

| No. | Field | Meaning |
|---|---|---|
| 1 | Path | The pool, filesystem or volume to copy |
| 2 | Recursive | Also copy the datasets below it |
| 3 | Excluded Datasets | Datasets to leave out. The names are relative to the path and separated by commas, for example `tmp, jails/cache`. The field only appears with **Recursive** |

### Destination: where to keep the copy

The copy is always created **below** the destination, with the name of the source. **Copy Location** shows
the result before you save: `tank/photos` copied to `tank/copies` arrives as `tank/copies/photos`.

#### On this NAS

![The Destination section for a copy on this NAS](images/replication/form-destination-local.png)

| No. | Field | Meaning |
|---|---|---|
| 1 | Copy To | **This NAS** |
| 2 | Destination | An existing dataset that receives the copy. Best on another pool |
| 3 | Copy Location | Where the copy will be |

The form does not accept a destination inside the source, or one where the copy would be the source itself.

#### On another NAS

![The Destination section for a copy on another NAS](images/replication/form-destination-remote.png)

| No. | Field | Meaning |
|---|---|---|
| 1 | Copy To | **Another NAS (SSH)** |
| 2 | Public Key of this NAS | Add it on the destination NAS, see above. All tasks use the same key |
| 3 | Remote Host | Name or IP address of the destination NAS |
| 4 | Remote User | `root`, or another user with permission to receive ZFS datasets |
| 5 | Remote Port | The SSH port of the destination, normally `22` |
| 6 | Remote Destination | An existing dataset on the destination NAS |
| 7 | Remote Host Key | Leave it empty. It is fetched when you save |
| 8 | Host Key Fingerprint | Shown after saving. Compare it with the destination NAS |
| 9 | Copy Location | Where the copy will be |

The host key protects you from sending your data to the wrong machine. If the destination is installed
again and has a new key, clear **Remote Host Key** and save.

### Retention: how long the copies are kept

![The Retention on the Destination section](images/replication/form-retention.png)

| No. | Field | Example | Keeps on the destination |
|---|---|---|---|
| 1 | Snapshots to keep | `7` | The 7 newest ones |
| 2 | Daily snapshots to keep | `14` | The last one of each of 14 days |
| 3 | Weekly snapshots to keep | `8` | The last one of each of 8 weeks |
| 4 | Monthly snapshots to keep | `12` | The last one of each of 12 months |

The four rules add up: a snapshot stays if at least one rule keeps it. Days and weeks use UTC, and a week
starts on Monday. With all four at `0` nothing is deleted. The newest snapshot is never deleted.

On the source, only the newest snapshot of the task stays. The next run needs it.

### Options

![The Options section](images/replication/form-options.png)

| No. | Field | Meaning |
|---|---|---|
| 1 | Speed Limit | KiB per second, `0` for no limit. It requires `mbuffer` |
| 2 | Description | A text for you, shown in the list |

### Schedule: when it runs

![The Schedule section](images/replication/form-schedule.png)

| No. | Field | Meaning |
|---|---|---|
| 1 | Schedule Time | Choose a preset, for example **Daily**, or **Custom Setting** for your own times |

Click **Add**, then **Apply Changes**.

## Test and run the task

![The list of tasks](images/replication/task-list.png)

Select the task in the list.

| No. | Part | Meaning |
|---|---|---|
| 1 | Run now | Runs the task without waiting for the schedule |
| 2 | Test connection | Checks source and destination. It changes nothing |
| 3 | Last run | When the task ran last, and whether it was OK |
| 4 | Status | Whether the task is enabled |

Always use **Test connection** first. It says what the next run will find, and which datasets are left out:

![The result of Test connection](images/replication/test-connection.png)

## When something fails

A problem that can go away by itself, for example a broken network, is tried again: up to 5 attempts, after
30, 60, 120 and 240 seconds. An interrupted transfer continues where it stopped. It is not sent again from
the beginning, also in a recursive task.

The messages of all runs are in **Diagnostics > Log**, filter **ZFS Replication**. This is a run during
which the network cable of the destination was unplugged:

![The log of a run with a network failure](images/replication/log.png)

| No. | Message |
|---|---|
| 1 | The transfer failed: the destination did not answer |
| 2 | The NAS waits and tries again |
| 3 | The interrupted transfer is resumed |

A failed run also sends an email, if email is configured. Other problems need you, for example a key that
was refused, or a destination that was changed by hand. These are reported at once.

## Good to know

- The copy is read-only.
- The destination is never rolled back or overwritten. If it was changed, the run stops and says so.
- Encrypted datasets are sent encrypted. The destination does not need the key, but you do to read the copy.
- Snapshots of a task are named `repl-…`. Do not delete the newest one, the next run needs it.
- Replication is not the only backup you need. Check from time to time that you can read your files on the
  destination.
