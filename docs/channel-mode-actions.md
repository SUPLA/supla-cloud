# Channel mode actions

The channel action API accepts the following parameters for individual channels.
Mode names are case-sensitive and are also the names stored in scene and
schedule action JSON.

* `SET_AT_PARAMETERS` (236): required `mode` is `NOT_SET`, `LOCKED`,
  `LOCKED_TEMPORARY_UNLOCK_ALLOWED`, or `CMD_TEMPORARY_UNLOCK`. The latter
  optionally accepts integer `durationSec` from 0 to 64800; zero or omission
  uses the device's effective duration. Other modes must not include it.
* `SET_RELAY_PARAMETERS` (237): required `mode` is `NOT_SET`, `START_ON`,
  `START_OFF`, `FORCED_ON`, `FORCED_OFF`, or `AUTOMATIC`. A duration is not
  accepted.

Each mode is subject to the channel's advertised capability flags. Temporary
unlock is a one-shot command, not a persistent button mode. The server checks
the current mode and the device may reject the request; an accepted command
does not confirm that unlocking actually happened.

Switching to a weekly schedule or to manual operation uses the separate actions
`SWITCH_TO_PROGRAM_MODE` (231) and `SWITCH_TO_MANUAL_MODE` (232), and requires
the weekly schedule capability on AT and relay channels. These commands are not
mode parameters for actions 236 or 237.

The backend supports channel API execution, scene operations and action trigger
reactions. Schedules support persistent modes but not temporary unlock: the
current Core scheduler cannot confirm completion of that one-shot command.
Relay actions can also be used in Direct Links; existing Direct Link creation
does not support Action Trigger channels. Existing action forms offer mode
selection when the subject is available there; broader channel discovery and
standalone mode management remain outside this change. Channel groups are not
exposed for these new parameter actions.

Core v29 support and the corresponding channel flags are both required.
Older servers may not recognize the IPC commands; Cloud reports that failure.
