# Quick Demo Importer — Usage Guide

Admin UI: **Tools → Demo Importer**  
Capability required: `manage_options`

The plugin runs **demo profiles**. Each profile is a folder with a `config.json` that defines an ordered **pipeline** of steps. Steps run one by one over AJAX; if a step fails, later steps do not run.

---

## Profile locations

| Source | Path |
|--------|------|
| Bundled | `wp-content/plugins/quick-demo-importer/demos/{slug}/` |
| Custom | `wp-content/uploads/quick-demo-importer/profiles/{slug}/` |

Resolution order for a slug: **custom first**, then bundled.

### Typical profile files

```text
{slug}/
  config.json          # required
  content.xml          # optional (WXR)
  images/              # optional (local media)
  tasks.php            # optional (PHP tasks)
```

---

## `config.json` root

| Field | Required | Description |
|-------|----------|-------------|
| `name` | yes | Display name (string) |
| `description` | no | Short description (string) |
| `pipeline` | yes | Non-empty array of step objects |

Unknown `step` types are ignored during parse. If no valid steps remain, the profile is invalid.

### Minimal example

```json
{
  "name": "My Demo",
  "description": "Theme only",
  "pipeline": [
    { "step": "install_theme", "slug": "twentytwentyfour" }
  ]
}
```

---

## Pipeline steps

Every step is an object with `"step": "<type>"` plus type-specific fields.  
Order in `pipeline` = execution order.

### 1. `install_theme`

Installs a theme; activates by default.

| Field | Required | Default | Description |
|-------|----------|---------|-------------|
| `slug` | one of slug/zip_url | — | Theme stylesheet folder / wordpress.org slug |
| `zip_url` | one of slug/zip_url | — | HTTP(S) ZIP URL |
| `activate` | no | `true` | If `false`, install only (do not switch theme) |

```json
{ "step": "install_theme", "slug": "twentytwentythree" }
```

```json
{
  "step": "install_theme",
  "slug": "my-theme",
  "zip_url": "https://example.com/my-theme.zip",
  "activate": true
}
```

Notes:

- Already installed + `activate: true` → switches theme if needed.
- Already installed + `activate: false` → left as-is (not forced inactive if already active).

---

### 2. `install_plugin`

Installs a plugin; activates by default.

| Field | Required | Default | Description |
|-------|----------|---------|-------------|
| `slug` | one of slug/zip_url | — | Plugin slug (folder name / wordpress.org) |
| `zip_url` | one of slug/zip_url | — | HTTP(S) ZIP URL |
| `activate` | no | `true` | If `false`, install only |

```json
{ "step": "install_plugin", "slug": "classic-editor" }
```

```json
{
  "step": "install_plugin",
  "slug": "hello-dolly",
  "activate": false
}
```

```json
{
  "step": "install_plugin",
  "slug": "debug-bar",
  "zip_url": "https://downloads.wordpress.org/plugin/debug-bar.latest-stable.zip"
}
```

Notes:

- If `zip_url` is set, it is used (wordpress.org API is skipped).
- `slug` should still match the installed plugin folder when possible (needed to find/activate the plugin).

---

### 3. `import_media`

Imports image files from a profile subdirectory into the Media Library.

| Field | Required | Default | Description |
|-------|----------|---------|-------------|
| `directory` | no | `"images"` | Subfolder under the profile dir |

Allowed extensions: `jpg`, `jpeg`, `png`, `gif`, `webp`, `ico`.

```json
{ "step": "import_media", "directory": "images" }
```

Behavior:

- Attachment `post_name` = sanitized file name without extension (e.g. `demo-three-icon.png` → `demo-three-icon`).
- If an attachment with that slug already exists → skipped (idempotent).
- Use those slugs later in `site_icon`, `custom_logo`, or `theme_mods_attachments`.

---

### 4. `import_content`

Imports WXR/XML via the official **WordPress Importer** (`WP_Import`).

| Field | Required | Default | Description |
|-------|----------|---------|-------------|
| `content_url` | no* | `""` | Remote HTTP(S) WXR URL (preferred when set) |
| `content_file` | no* | `"content.xml"` | Relative path under profile dir |
| `fetch_attachments` | no | `true` | Download remote attachments listed in WXR |
| `rewrite_urls` | no | `true` | Passed through to importer options |

\* One source is enough: non-empty `content_url` wins; otherwise local `content_file`.

```json
{
  "step": "import_content",
  "content_file": "content.xml",
  "fetch_attachments": true,
  "rewrite_urls": true
}
```

```json
{
  "step": "import_content",
  "content_url": "https://example.com/exports/demo.xml",
  "fetch_attachments": true,
  "rewrite_urls": true
}
```

Prerequisite: WordPress Importer must be active (admin UI can install it).

---

### 5. `apply_setup`

Applies generic site configuration. Demo-specific logic should use `run_task` instead.

#### Reading / front page

| Field | Description |
|-------|-------------|
| `show_on_front` | `"page"` or `"posts"` |
| `page_on_front` | Page slug or title |
| `page_for_posts` | Page slug or title |

#### Branding

| Field | Description |
|-------|-------------|
| `site_icon` | Attachment slug (from media library / `import_media`) |
| `custom_logo` | Attachment slug → theme mod `custom_logo` |

#### Menus

| Field | Description |
|-------|-------------|
| `menus` | Object: `{ "location_slug": "Menu Name" }` |

Menu must already exist (usually from WXR). Location must be registered by the active theme.

#### Theme mods

| Field | Description |
|-------|-------------|
| `theme_mods` | Object of scalar values (`string` / `int` / `float` / `bool`) |
| `theme_mods_attachments` | Object: theme mod key → attachment slug → stored as attachment URL |

#### Options

| Field | Description |
|-------|-------------|
| `options` | Object of WordPress options (scalars only) |

Special handling:

- `permalink_structure` → sets structure and flushes rewrite rules.
- After setup, rewrite rules are always refreshed (important on nginx).

```json
{
  "step": "apply_setup",
  "show_on_front": "page",
  "page_on_front": "welcome",
  "page_for_posts": "notes",
  "site_icon": "demo-three-icon",
  "custom_logo": "demo-three-logo",
  "menus": {
    "primary": "Main Menu"
  },
  "theme_mods": {
    "my_setting": "value"
  },
  "theme_mods_attachments": {
    "hero_image": "hero-banner"
  },
  "options": {
    "blogname": "Demo Site",
    "blogdescription": "Imported demo",
    "permalink_structure": "/%postname%/",
    "posts_per_page": 5,
    "blog_public": 0
  }
}
```

---

### 6. `run_task`

Runs a method on the profile’s `tasks.php` class.

| Field | Required | Description |
|-------|----------|-------------|
| `name` | yes | Method name (sanitized key) |
| `tasks_class` | no | Explicit class name; must start with `QDIMP_Tasks_` |

```json
{ "step": "run_task", "name": "setup_primary_menu" }
```

```json
{
  "step": "run_task",
  "name": "pin_welcome_note",
  "tasks_class": "QDIMP_Tasks_demo_three"
}
```

#### `tasks.php` contract

```php
<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QDIMP_Tasks_{slug_with_underscores} {
	/**
	 * @return string|WP_Error  Success message or error
	 */
	public function my_method() {
		// ...
		return 'Done.';
	}
}
```

Class resolution order:

1. `tasks_class` on the step (if valid `QDIMP_Tasks_*`)
2. `QDIMP_Tasks_{demo_slug}` with `-` → `_`
3. First newly loaded / any `QDIMP_Tasks_*` class that has the method

Custom profiles imported via UI: **`run_task` steps are stripped** (no remote PHP). Bundled demos may ship `tasks.php`.

---

## Full pipeline example

```json
{
  "name": "Starter Shop",
  "description": "Theme, WooCommerce, media, content, setup, menu task",
  "pipeline": [
    { "step": "install_theme", "slug": "twentytwentyfour" },
    { "step": "install_plugin", "slug": "woocommerce" },
    { "step": "import_media", "directory": "images" },
    {
      "step": "import_content",
      "content_file": "content.xml",
      "fetch_attachments": true,
      "rewrite_urls": true
    },
    {
      "step": "apply_setup",
      "show_on_front": "page",
      "page_on_front": "home",
      "page_for_posts": "blog",
      "site_icon": "site-icon",
      "options": {
        "blogname": "Starter Shop",
        "permalink_structure": "/%postname%/"
      }
    },
    { "step": "run_task", "name": "setup_primary_menu" }
  ]
}
```

---

## Admin UI workflows

### Run a bundled demo

1. Tools → Demo Importer  
2. Ensure WordPress Importer is ready  
3. Select a demo → review steps → **Start Import**

### Import a custom profile

1. Paste a full `config.json` (or choose a `.json` file; read in the browser, not multipart-uploaded as a file body)  
2. **Import profile**  
3. Profile appears with a **Custom** badge  
4. Select and run like a bundled demo  

Rules for custom import:

- Max JSON size ~512 KB  
- Only known step types kept  
- All `run_task` steps removed for security  
- Stored under uploads; can be deleted from the UI  

---

## Practical tips

1. **Order matters:** install theme/plugins before content that depends on them; `import_media` before `apply_setup` if you reference image slugs.  
2. **Idempotency:** theme/plugin steps skip reinstall when present; media skips existing attachment slugs; tasks should be written to be re-runnable.  
3. **Nginx / pretty permalinks:** prefer setting `permalink_structure` inside `apply_setup` → `options` so rules are flushed.  
4. **Keep core setup generic:** put one-off logic (delete sample content, rebuild menus, sticky posts) in `tasks.php`.  
5. **Do not put empty `zip_url": ""`**—omit the key when unused.

---

## Error model

Steps return a success string or `WP_Error`. The admin UI shows the error message and stops the pipeline. Common causes: missing page slug in `apply_setup`, inactive WordPress Importer, invalid ZIP URL, missing `images/` directory, missing `tasks.php` method.

---

## Security notes (for agents building profiles)

- Only administrators (`manage_options`) can run imports.  
- Remote URLs must be `http`/`https` and pass `wp_http_validate_url`.  
- Profile path traversal is blocked for `content_file` / media directories.  
- Never ship arbitrary PHP via custom profile import; use bundled `tasks.php` only for trusted demos.
