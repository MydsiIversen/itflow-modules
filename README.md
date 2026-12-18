# Modules for ITFlow

Free add-ons and fixes for a self-hosted [ITFlow](https://github.com/itflow-org/itflow), installed with one command. See what there is on **https://mydsiiversen.github.io/itflow-modules/**.

Every module has a live demo there, and a place to ask for changes to it.

Unofficial: not made or endorsed by the ITFlow project. Please report problems [here](https://github.com/MydsiIversen/itflow-modules/issues), not to them.

## Install one

On the server, in ITFlow's folder, as the user that owns its files:

```
cd /var/www/itflow.example.com
curl -fsSL https://mydsiiversen.github.io/itflow-modules/modules.php | sudo -u www-data php -- install wallboard
```

Rather read it first? Download `modules.php`, look through it, and run `sudo -u www-data php modules.php install wallboard`.

The installer keeps itself in `scripts/custom/modules.php`:

| Command | Does |
|---|---|
| `list` | What there is, and what is installed |
| `install <name>` | Installs a module or a fix |
| `update` | Newest versions, and puts back anything missing |
| `restore` | The same, after restoring an ITFlow backup |
| `remove <name>` | Takes it out and keeps its data. Add `--delete-data` to delete that too |
| `fixes` | Puts back fixes that an ITFlow update took out |

## How it stays safe

- The catalogue is signed, and every package has to match it. A changed package, a changed catalogue and an older catalogue are refused.
- A module can only write to `agent|admin|client|guest/custom/<name>/`, to tables named `mod_<name>__...` and to the menus. The installer enforces it, whatever the package says.
- An install that fails is undone. It never runs as root.
- ITFlow's updates leave `custom/` folders alone, so modules stay.

Nothing calls home. Each version is also a GitHub release, and the number of downloads on the site is GitHub's count of those.

A module runs inside ITFlow with the access of whoever opens it. Read the source first; they are kept short for that reason.

## Fixes

A fix is a patch to ITFlow's own files, for the ITFlow versions it was tested on. ITFlow's updates put their own files back, so `install` prints a line for cron that puts the fix in again. When ITFlow has the fix itself, it is dropped.

## Make a module

```
modules/<name>/
    module.json        name, version, category, added (its first day), itflow_min, menu links, demo (the page
                       the demo link opens) and what its page says: summary, description, features (three to
                       six points), steps (once it is installed), changes (by version), maybe questions and images
    agent/             becomes agent/custom/<name>/   (also admin/, client/, guest/)
    sql/1.0.0.sql      its tables, if any; later versions get a file each with one statement
    icon.svg           square, for the list
    screenshot.png     16 by 9 - and, if you have one, a short recording: preview.mp4 with its first frame, preview.jpg
    test.php           more to check than that its demo page opens, if any
```

`modules/wallboard` is a small one to start from. ITFlow's own [CONTRIBUTING.md](https://github.com/itflow-org/itflow/blob/master/CONTRIBUTING.md) has the security rules; they apply to modules too.

Tests, in a throwaway ITFlow and as the user that owns it: `tests/run.php` for the installer, `tests/pages.php` opens every module's page with nothing in ITFlow.

## License

AGPL-3.0, like ITFlow.
