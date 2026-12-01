# Evergreen

Turns on auto-updates for every plugin you install or activate. Decisions, not options.

## Why it exists

WordPress has supported plugin auto-updates since 5.5, and every new plugin still shows up with the toggle switched off. So you install a plugin, go back to the Plugins screen, and flip the switch. Every time, on every site.

One plugin? Fine. Ten plugins across a dozen client sites? That's an afternoon of busywork, and the plugin you forget keeps running whatever version you installed until somebody notices.

Evergreen flips the switch for you the moment a plugin lands or activates.

The idea came from Jos Velasco's [Trac ticket #58389](https://core.trac.wordpress.org/ticket/58389) and an offhand comment on the fedi from Andy Fragen.

## How it works

Evergreen hooks two WordPress actions:

- **`upgrader_process_complete`** fires after `Plugin_Upgrader` installs a plugin, whether that happens in wp-admin, WP-CLI, or your own code.
- **`activate_plugin`** fires on every activation, including network activations on multisite.

Either one adds the plugin to `auto_update_plugins`, the same network-wide site option the core toggle writes to. Evergreen records the plugins it enrolled in `evergreen_managed_plugins`, so uninstall knows what it's allowed to undo.

Evergreen decides once per plugin. Every plugin it handles goes into `evergreen_seen_plugins`, and Evergreen never enrolls anything on that list again.

The rest of the rules:

- **Your settings stay yours.** If you turned auto-updates on for a plugin before Evergreen got to it, Evergreen leaves it off the managed list. Same goes for a plugin you switch off and later switch back on.
- **Existing plugins stay put.** Activating Evergreen leaves everything already installed alone. Evergreen enrolls an inactive plugin the first time you activate it.
- **Deleted plugins get forgotten.** Core leaves deleted plugins in `auto_update_plugins`. Evergreen removes the entries it added and drops the plugin from its own lists, so a reinstall counts as a fresh install.

## Requirements

- WordPress 6.0 or later
- PHP 8.3 or later

## Installation

1. Upload the `evergreen` directory to `/wp-content/plugins/`.
2. Activate it from the Plugins screen. On multisite, network activate it so Evergreen sees installs from the network admin.

Evergreen supports [Git Updater](https://git-updater.com/), so you'll get update notices when new versions ship. And yes, Evergreen enrolls itself.

## Usage

There's no settings page. Evergreen makes one decision per plugin, so there's nothing to configure.

To see it work, install a plugin with WP-CLI and check its auto-update status:

```bash
wp plugin install query-monitor --activate
wp plugin auto-updates status query-monitor
```

## FAQ

**Will it turn on auto-updates for plugins I already have?**

Nope. Active plugins stay the way you left them. An inactive plugin gets auto-updates the first time you activate it.

**I turned auto-updates off for a plugin. Will Evergreen turn them back on?**

Nope. Evergreen makes its call once, and whatever you do after that wins.

**Does it work on multisite?**

Yep. WordPress keeps one plugin auto-update setting for the whole network, and Evergreen writes to that same setting. Network activate it.

**What happens when I uninstall it?**

Evergreen turns off auto-updates for the plugins it enrolled that you haven't touched since, then deletes its tracking options. Anything you turned on yourself stays on.

## About the name

Like the plants. An evergreen stays green all year, and a plugin with auto-updates on stays current without you checking on it.

## License

GPL-3.0-or-later. Built by [Jason Cosper](https://github.com/boogah) at [Little Room](https://littleroom.studio).
