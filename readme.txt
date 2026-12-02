=== Quick Demo Importer ===
Contributors: atakanau
Donate link: https://buymeacoffee.com/atakanau
Tags: demo import, content import, theme demo, wxr, onboarding
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import demo profiles into WordPress using a flexible step pipeline: themes, plugins, media, WXR content, site setup, and custom tasks.

== Description ==

Quick Demo Importer helps you apply prepared demo profiles on a normal WordPress site (not only WordPress Playground).

Each profile is driven by a `config.json` **pipeline**: an ordered list of steps. Supported step types include:

* Install and optionally activate a theme (WordPress.org slug or ZIP URL)
* Install and optionally activate plugins (WordPress.org slug or ZIP URL)
* Import images from a profile `images/` folder into the Media Library
* Import WXR/XML content via the official WordPress Importer
* Apply site settings (front page, menus, site icon, logo, theme mods, options)
* Run profile-specific PHP tasks from `tasks.php`

You can also import a custom profile by pasting JSON (or choosing a local JSON file in the browser). Custom profiles are stored under the uploads directory.

= Requirements =

* WordPress 6.0 or higher
* PHP 8.0 or higher
* Capability to install themes/plugins when a profile requests that
* Official **WordPress Importer** plugin (the UI can install and activate it when needed)

= Privacy =

The plugin does not send personal data to third parties by itself. Remote ZIP or content URLs defined in a demo profile are fetched only when you run that profile.

== Installation ==

1. Upload the `quick-demo-importer` folder to `/wp-content/plugins/`, or install the ZIP via **Plugins -> Add New**.
2. Activate the plugin through the **Plugins** screen.
3. Open **Tools -> Demo Importer**.
4. If prompted, install and activate **WordPress Importer**.
5. Select a bundled demo profile, or import a custom profile JSON, then run the pipeline.

== Frequently Asked Questions ==

= Where do bundled demos live? =

Under `wp-content/plugins/quick-demo-importer/demos/{profile-slug}/`. Each profile requires a `config.json`. Optional files include `content.xml`, `images/`, and `tasks.php`.

= Where are custom profiles stored? =

Under `wp-content/uploads/quick-demo-importer/profiles/{slug}/config.json`.

= Can I install plugins and themes without activating them? =

Yes. Set `"activate": false` in the pipeline step. Activation is enabled by default.

= Can I use a ZIP URL instead of WordPress.org? =

Yes. Set `zip_url` on `install_theme` or `install_plugin` steps. Leave `zip_url` out when using a WordPress.org slug only.

= Does this replace the WordPress Importer? =

No. Content import uses the official WordPress Importer (`WP_Import`). This plugin orchestrates the overall demo pipeline.

== Screenshots ==

1. Demo profile selection and custom profile import
2. Step-by-step pipeline progress in the admin UI

== Changelog ==

= 1.0.1 =
- Improved theme and plugin installation, including custom ZIP package handling, plugin detection, and archive safety checks.

= 1.0.0 =
* Initial release: pipeline-based demo import, media folder import, custom profiles, setup step, and profile tasks.

== Upgrade Notice ==

= 1.0.1 =
Improved theme and plugin installation reliability.

= 1.0.0 =
Initial public release.

== Arbitrary section ==

Pipeline steps are executed in the order defined in each profile's `config.json`. A failed step stops the remaining steps.
