=== EntryPass – Self-Service Entry Editor for Gravity Forms ===
Contributors: numair25
Tags: gravity forms, entry editor, self service, gravity pdf, frontend edit
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Allow users to look up their Gravity Forms entry via verification fields, preview data, edit allowed fields, re-trigger notifications, and download Gravity PDFs.

== Description ==

**EntryPass – Self-Service Entry Editor for Gravity Forms** lets site administrators expose a secure, multi-step self-service portal for any Gravity Form using a simple shortcode.

= Key Features =
* **Unlimited Form Profiles:** Manage profiles under **Forms → Self-Service Edit**, each with its own `[gf_entry_self_edit id="..."]` shortcode.
* **Custom Verification Fields:** Require users to match any combination of fields (e.g., Email, Phone, Date of Birth, Reference ID) to unlock their entry.
* **Editable Field Allowlist:** Choose exactly which fields users can edit; all other fields remain locked.
* **Read-Only Preview & Direct PDF Download:** Optionally show a summary of the user's existing submission first with a direct Gravity PDF download button.
* **Chained Selects & Conditional Logic:** Supports Gravity Forms Chained Selects and evaluates Conditional Logic dynamically on both the frontend and server.
* **Notification Re-Triggering:** Automatically re-sends selected Gravity Forms notifications upon entry update and records an entry note.

== Installation ==

1. Upload the `gf-self-service-editor` folder to `/wp-content/plugins/` or upload the `.zip` file via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Ensure **Gravity Forms** is installed and active.
4. Go to **Forms → Self-Service Edit** to create your first form profile and copy its shortcode.

== Frequently Asked Questions ==

= Does this require Gravity PDF? =
No. Gravity PDF is optional. If Gravity PDF is active and a template is selected in the profile, users can download their PDF directly from the preview screen and after saving updates.

= Can I restrict which fields users are allowed to edit? =
Yes. Each profile has separate checkboxes for **Verification / Match Fields** and **Editable Fields**. Only checked editable fields are rendered in the edit form and accepted on save.

= How can I match my theme colors? =
Override the CSS custom properties on `.gf-sse-wrap` (such as `--gf-sse-primary` and `--gf-sse-secondary`) in your theme stylesheet or Additional CSS.

== Changelog ==

= 1.2.0 =
* Normalized branding, default labels, placeholders, and documentation for general reusable deployment.
* Added CSS custom properties on `.gf-sse-wrap` for easy theme customization.
* Added `README.md`, `readme.txt`, and `uninstall.php`.

= 1.1.0 =
* Added read-only submission preview step and optional direct PDF download before editing.
* Added step progress indicator and customizable button labels.

= 1.0.0 =
* Initial release with multi-profile support, verification lookup, Chained Selects, Conditional Logic, notification re-triggering, and signed PDF downloads.
