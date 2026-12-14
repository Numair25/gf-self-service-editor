# EntryPass – Self-Service Entry Editor for Gravity Forms

A lightweight, multi-form WordPress plugin that lets users look up their existing **Gravity Forms** entry using admin-selected verification fields, preview their submitted data, edit allowed fields, re-trigger notifications, and optionally download an updated **Gravity PDF** document.

---

## Features

- **Unlimited Form Profiles (`Forms → Self-Service Edit`)**: Configure independent self-service edit profiles for any number of Gravity Forms, each with its own generated shortcode.
- **Configurable Verification / Match Fields**: Require users to match any combination of fields (e.g., Email + Phone, Date of Birth + Reference ID) to unlock their entry.
- **Strict Editable Field Allowlist**: Only admin-checked fields can be modified. Unchecked fields (such as Unique IDs or internal fields) remain locked and cannot be altered via POST tampering.
- **Read-Only Preview & Direct PDF Download**: Optionally show a read-only summary of the user's current submission first, with a direct **Download PDF** button for users who do not need to edit anything.
- **Chained Selects & Conditional Logic**: Full support for Gravity Forms Chained Selects cascading dropdowns and dynamic Conditional Logic (automatically clearing hidden conditional fields on save).
- **Duplicate Match Handling**: Choose to either auto-load the most recent matching entry or let the user pick from matching entries.
- **Notification Re-Triggering**: Re-send selected Gravity Forms notifications (including inactive ones selected in the profile, plus any attached Gravity PDFs) on update, and log an entry note.
- **Theme-Friendly CSS Variables**: Clean, responsive UI using CSS custom properties so you can match your site's palette with a few lines of CSS.

---

## Requirements

- WordPress **6.0+**
- PHP **7.4+**
- [Gravity Forms](https://www.gravityforms.com/) (required)
- [Gravity PDF](https://gravitypdf.com/) (optional — required only for PDF downloads)
- [Gravity Forms Chained Selects](https://www.gravityforms.com/add-ons/chained-selects/) (optional — supported automatically when present)

---

## Installation

### Via WordPress Admin
1. Download or build `gf-self-service-editor.zip`.
2. Go to **WordPress Admin → Plugins → Add New → Upload Plugin**.
3. Upload the `.zip` file, click **Install Now**, and **Activate**.

### Via Git / Manual Upload
1. Clone or copy the `gf-self-service-editor` folder into `wp-content/plugins/`.
2. Activate **GF Self-Service Entry Editor** in **WordPress Admin → Plugins** (or via WP-CLI: `wp plugin activate gf-self-service-editor`).

---

## Configuration & Usage

1. In WordPress Admin, go to **Forms → Self-Service Edit**.
2. Click **Add New Form Profile**.
3. Give the profile a **Title** and select the **Target Gravity Form**.
4. Select **Verification / Match Fields** (all checked fields must match to unlock an entry).
5. Select **Editable Fields** (only checked fields are editable; all others stay locked).
6. Configure **Duplicate Match Handling**, **Notifications on Update**, **Gravity PDF for Direct Download**, and **Preview & Direct Download** options.
7. Customize the frontend heading, intro text, button labels, and success message as needed.
8. Save the profile and copy the generated shortcode:
   ```text
   [gf_entry_self_edit id="1"]
   ```
   You can also target the first active profile for a specific form ID:
   ```text
   [gf_entry_self_edit form_id="12"]
   ```
9. Paste the shortcode into any WordPress page or post.

---

## Security Architecture

- **Verification Matching**: Queries active entries via `GFAPI::get_entries()` and performs strict post-filtering (normalized `Y-m-d` dates, last-10-digit phone comparison, case-insensitive text/email matching).
- **Rate Limiting**: Limits failed lookup attempts to 15 per 5 minutes per client IP (`gf_sse_rl_*` transients).
- **Signed Edit Sessions**: Issues a random 32-character transient token (`gf_sse_tok_*`, 30-minute TTL) bound to the profile ID, form ID, entry ID, and client IP hash.
- **Signed PDF Downloads**: Issues a random 32-character transient token (`gf_sse_pdf_*`, 1-hour TTL) served through `admin-ajax.php?action=gf_sse_download_pdf`.
- **Nonce & Sanitization**: Every lookup, selection, edit-transition, and save form uses WordPress nonces and capability/input sanitization.

---

## Styling Customization

The frontend wrapper `.gf-sse-wrap` exposes CSS custom properties you can override in your theme or **Appearance → Customize → Additional CSS**:

```css
.gf-sse-wrap {
	--gf-sse-primary: #2563eb;
	--gf-sse-primary-hover: #1d4ed8;
	--gf-sse-secondary: #0f766e;
	--gf-sse-secondary-hover: #115e59;
	--gf-sse-heading: #0f172a;
	--gf-sse-text: #1e293b;
	--gf-sse-radius: 10px;
}
```

---

## Plugin Structure

```text
gf-self-service-editor/
├── gf-self-service-editor.php        # Plugin bootstrap & GF dependency check
├── uninstall.php                     # Cleans up plugin options on uninstall
├── README.md                         # GitHub documentation
├── readme.txt                        # WordPress plugin directory readme
├── assets/
│   ├── css/
│   │   ├── gf-sse-admin.css          # Admin profile builder styles
│   │   └── gf-sse-frontend.css       # Frontend wizard styles (CSS variables)
│   └── js/
│       ├── gf-sse-admin.js           # Dynamic form field/notification/PDF loader
│       └── gf-sse-frontend.js        # Chained Selects & Conditional Logic engine
└── includes/
    ├── class-gf-sse-storage.php      # wp_options profile CRUD & defaults
    ├── class-gf-sse-admin.php        # Forms -> Self-Service Edit admin UI & AJAX
    └── class-gf-sse-frontend.php     # Shortcode, lookup, preview, save & PDF handler
```

---

## License

GPL-2.0-or-later — see [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html).
