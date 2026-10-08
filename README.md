# 🚀 Quick Demo Importer

[![License: GPLv2 or later](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-orange.svg)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-8.0%2B-purple.svg)](https://php.net/)

**Quick Demo Importer** helps you apply prepared demo profiles on a normal WordPress site (not only WordPress Playground).

Each profile is driven by a `config.json` **pipeline**: an ordered list of steps.

---

## 📖 Documentation & Usage

Detailed installation steps, pipeline definitions, custom profile creation, and advanced guides can be found in our **[USAGE.md](USAGE.md)** file.

---

## ✨ Supported Step Types

- **Themes:** Install and optionally activate a theme (WordPress.org slug or ZIP URL).
- **Plugins:** Install and optionally activate plugins (slug or ZIP URL).
- **Media:** Import images from a profile `images/` folder into the Media Library.
- **Content:** Import WXR/XML content via the official WordPress Importer.
- **Setup:** Apply site settings (front page, menus, site icon, logo, theme mods, options).
- **Tasks:** Run profile-specific PHP tasks from `tasks.php`.

---

## 📋 Requirements

- WordPress 6.0 or higher
- PHP 8.0 or higher
- Official **WordPress Importer** plugin

---

## 📦 Installation

1. Upload the `quick-demo-importer` folder to `/wp-content/plugins/`, or install the ZIP via **Plugins → Add New**.
2. Activate the plugin through the **Plugins** screen.
3. Open **Tools → Demo Importer**.
4. Follow the guide in [USAGE.md](USAGE.md) for custom pipeline configuration.

---

## 📄 License

GPLv2 or later. See [License URI](https://www.gnu.org/licenses/gpl-2.0.html).