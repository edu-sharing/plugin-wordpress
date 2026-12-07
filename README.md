=== edu-sharing ===
Contributors: edusharing
Donate link: https://edu-sharing.com/
Tags: edu-sharing, OER, Gutenberg
Requires at least: 6.6
Tested up to: 5.8.1
Requires PHP: 8.3
Stable tag: 2.1.4
License: GPLv3 or later
License URI: http://www.gnu.org/licenses/gpl-3.0.html

The edu-sharing plugin adds a new block to the Gutenberg-Editor. 
Using the edu-sharing resource allows you to either pick content from the repository or upload it to a folder of the 
repository.

## Requirements
This version of the plugin requires wordpress 6.6 or later.

### Installation

After activating the plugin connect it to an edu-sharing repository (settings -> Edusharing).
Then register your wordpress-site in your edu-sharing repository (admin-tools -> applications).

f this fails, you can manually register it in the repository by registering the url `https://example.com/wp-content/plugins/edusharing/metadata.php`

The guest option only applies to visitors who are not logged in: they access the repository with the configured guest ID (default `esguest`). Logged-in users always use their own account. This differs from the Moodle plugin, where the guest option maps all users to the guest account.

Please note that this module requires special wp-json routes and for this, your permalink setting should not be "plain". Please refer to https://stackoverflow.com/questions/67516056/wordpress-rest-api-add-action-rest-api-init-callback-does-not-call-the-cal.

For a full documentation with screenshots of the post installation steps for the edu-sharing plugin visit the [documentation pages](http://docs.edu-sharing.com/confluence/edp/en).
Note that PHP SOAP extension must be installed on your webserver.

## Frequently Asked Questions

More information can be found on the [homepage](http://www.edu-sharing.com).

## Where can I get the latest release?

You find our latest releases on our [github repository](https://github.com/edu-sharing/plugin-wordpress).

## Contributing

If you plan to contribute on a regular basis, please visit our [community site](http://edu-sharing-network.org/?lang=en).

## Development

The compiled block assets (`build/`) are not part of the repository. After cloning (with `git clone --recurse-submodules`, or `git submodule update --init` afterwards), run `npm run deps && npm run build` (or `npm run start` while developing) before using the plugin from the checkout.

Releases are built by the GitLab pipeline: bump the version in `edusharing.php`, `package.json` and `Stable tag` above, add a changelog section for it below, merge to `master` and push a tag with the version number (e.g. `2.1.4`). The pipeline builds the plugin zip and publishes it as a GitLab release.

## License

Code is under the [GNU GENERAL PUBLIC LICENSE v3](./LICENSE).

== Screenshots ==
1. Adding a picture from an edu-sharing repository

== Changelog ==

= 1.0 =
This is the first release of this plugin.

= 1.1 =
Getting the repoTicket correctly.

= 2.1.1 =
Bug fixes: serve rendered preview images as raw bytes instead of JSON-serialized data, correct the signing-algorithm selection, fix preview request parameter casing (containerId/usageId), reflect the repo ticket into the editor so blocks render, and add null-safety around object version and HTTP response handling.

= 2.1.3 =
Bug fixes: fall back to `esguest` when the guest ID is empty (previously caused "Not Found" on connection test), and apply the guest option only to visitors who are not logged in. Now requires WordPress 6.6 or later and PHP 8.3 or later; build tooling updated.

= 2.1.4 =
Security fixes: the editor's repository ticket is no longer stored in post meta (it was publicly readable via the REST API) and previously stored tickets are removed; the metadata import and repository registration forms are protected against CSRF and escape their output; the frontend script only loads objects from the site's own proxy endpoint; the block's `align` attribute is restricted to known values. Hardening: node IDs from block attributes must have the form of a node ID; the preview route only passes on image types; the service worker proxy caches the repository's file, accepts only JavaScript and fetches it over https when the site uses https; the settings pages escape all values and the settings are sanitized.
