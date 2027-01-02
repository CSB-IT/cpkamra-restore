=== cpKamra Restore ===
Contributors: charlie_hun
Tags: restore, backup, hosting backup, server backup
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.6.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Restores your site from the backups your hosting provider makes with cpKamra. It makes no backups itself.

== Description ==

This plugin needs a cPanel server that runs cpKamra 1.3 or later, and a hosting provider that has turned it on. It makes no backups itself: it is the WordPress side of the backups that cpKamra makes on the server. Without cpKamra it only shows its status screen, which says what is missing and what to ask your hosting provider for.

* **Restore.** Choose a backup of your site and put back everything, only the database, only the files, or single files and folders. Before it starts, the screen says what will be overwritten and what stays, and asks for a confirmation. Restoring the database ends your login; after the next one you see the result.
* **Download.** A file or a folder from a backup, or the database, as an archive.
* **Status screen.** Whether cpKamra answers, when the account was last backed up, and every requirement checked one by one.
* **Backup before automatic updates.** Before WordPress updates itself, a plugin or a theme by itself, the plugin asks cpKamra for a backup and lets the update wait for it, 2 minutes at most. The update goes ahead in any case. Updates that you start yourself, with "Update now" for example, are not covered. You can turn this off in the settings.
* **Back up now.** Ask for a backup of your account from the status screen or the dashboard, as often as your hosting provider allows.
* **Dashboard widget and Site Health test.** The age of the last backup. A server without cpKamra has neither.
* **Quiet.** No notices on other screens, nothing on the public pages of the site, no account to create, no tracking.

cpKamra is source-available backup software for cPanel servers, made by CSB IT Bt. (https://www.csb-it.hu). It is not affiliated with cPanel. The source of this plugin is at https://github.com/CSB-IT/cpkamra-restore.

== External services ==

The plugin contacts no server on the internet. It talks to cpKamra on the same server, through a local unix socket (`/usr/local/cpkamra/run/cpkamrad.sock`). Your hosting provider installs and runs cpKamra, and the provider's own terms and privacy policy apply to the backups. CSB IT Bt., who makes the plugin and cpKamra, receives no data from the plugin.

* **When**: when an administrator opens the plugin's screens, the dashboard or Site Health; when WordPress starts its automatic updates, to see whether a restore waits or runs, and before it installs one, to ask for the backup, unless you turned that off; and once after a restore, when the first request to the site clears its caches. On a server without that socket there is no connection.
* **What is sent**: a question about the account's backups, or your order to back up, restore or download, and the plugin's version. The Restore and Settings screens and a request for a backup also name the site: its folders on the server, the name and the server of its database and the prefix of its tables. The Restore screen adds the files you chose, and for a restore the plugin's own folder and PHP's opcode cache settings. cpKamra recognizes the account by the system user that PHP runs as; no password or key is involved.
* **What comes back**: the name and home directory of the account, the time and result of its last backup, the time of the next one, how many backups you can still start, when the site was backed up before an update, whether the provider has turned the plugin on, the backups of the site with the names, sizes and times of their files, and how a restore is going. A download is put into the folder `cpkamra-downloads` in your home directory and deleted from there after some days.

== Installation ==

1. Install and activate the plugin.
2. Open **cpKamra → Status** in the menu. It shows whether this server has cpKamra and whether it is turned on for your account.
3. If something is missing, send your hosting provider the text under "What to ask your hosting provider".

== Frequently Asked Questions ==

= I am a hosting provider. How do I turn it on? =

Turn on *Let customers restore from the WordPress plugin* on the WordPress page of cpKamra in WHM (`wordpress.enabled` in the agent's configuration). It is off by default. With it on, every account that may use cpKamra may use this plugin. The same page installs this plugin on the WordPress sites of all accounts, when you start it, and on new sites, if you turn that on. For your own scripts and plugin sets the agent's package has it as `/usr/local/cpkamra/share/wordpress/cpkamra-restore.zip`.

= What does a restore not change? =

`wp-config.php`, this plugin, what your hosting provider leaves out of the backups, and other sites below the folder of this one. Everything else that was changed or added after the backup is lost.

= The login after a restore does not work =

The users and passwords are those of the backup: use the password you had then. The backup screen in cPanel shows the restore too.

= Which updates get a backup first? =

Those that WordPress installs by itself: of WordPress, plugins and themes. Not translations, and not updates that somebody starts, with "Update now", on the Updates screen or with WP-CLI: press "Back up now" before those, and wait until the backup has ended.

= What if the backup fails or takes longer? =

The update goes ahead. It waits 2 minutes at most, or less when PHP may not run that long. A backup that ends later is not shown as one from before the update, because it may hold parts of both versions.

= Does WordPress update itself during a restore? =

No. While a restore waits or runs, the plugin tells WordPress to leave out that run of automatic updates, because they would write into the files that the restore puts back. This also holds when the backup before automatic updates is turned off. Updates that you start yourself are not stopped: wait until the restore has ended.

= How many backups can I start? =

Your hosting provider sets that, separately for "Back up now" and for the backups before updates. cpKamra tells the plugin what is left.

= How many restores can I start? =

As many as you need, unless your hosting provider set a limit. Then the page of each backup says how many are left, or from when the next one is possible. Restores that you start in cPanel count too; downloads do not.

= Does it work on a multisite network? =

Only on the main site of the main network, for super admins, because the sites of a network share their files and tables.

= PHP runs as another user on my server. What can I do? =

cpKamra recognizes the account by the system user of PHP, so PHP has to run as the owner of the site's files (PHP-FPM, LSAPI and suPHP do that; mod_php does not). For the same reason the plugin does nothing under `wp --allow-root`.

== Screenshots ==

1. The backups of the site.
2. One backup: restore everything, only the database or only the files.
3. Choosing single files and folders to restore or to download.
4. The result of a restore.
5. The status screen, with every requirement checked one by one.
6. The backup before automatic updates.

== Changelog ==

= 1.6.0 =
* No change in the plugin itself: the version of cpKamra 1.6.0, in which a database server that hangs no longer holds a restore of the site for hours.

= 1.5.1 =
* A restore of all files no longer empties a content folder that you renamed after the backup (`WP_CONTENT_DIR`): it is refused, and nothing changes. It needs cpKamra 1.5.1 on the server.
* Clear messages when a download is refused: when the list of the account's domains cannot be read in full, when too many files are chosen at once, or when too many other sites are in the folders of this one.

= 1.5.0 =
* When the hosting provider had to repair a backup and some files are missing from it, the backup says so, and a restore leaves those files of the site in place.

= 1.4.0 =
* A clear message when the backup is on the storage the server used before it moved to another one.

= 1.3.2 =
* When the hosting provider limits the restores of an account, the page of a backup says how many are left.

= 1.3.1 =
* No change in the plugin itself: the version of cpKamra 1.3.1, with which the hosting provider can install the plugin on the sites of the server.

= 1.3.0 =
* First version: restore a site, its database or single files and folders from the backups of cpKamra, download them, back up now, and a backup before automatic updates.

== Upgrade Notice ==

= 1.6.0 =
No change in the plugin itself.

= 1.5.1 =
Protects a renamed content folder in a restore of all files.

= 1.5.0 =
Shows when a backup had to be repaired and lacks some files.

= 1.4.0 =
A clearer message after the server has moved to another storage.
