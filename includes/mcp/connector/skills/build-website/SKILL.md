---
name: build-website
description: Use when the user wants to build, redesign or edit a page or website on their connected WordPress site (landing page, home page, pricing section, convert an HTML design, edit a widget). Builds native, editable Elementor pages through the lc-wordpress MCP tools.
---

# Build pages on the connected WordPress site

You are connected to the user's WordPress site through the `lc-wordpress` MCP server. Build **native Elementor** pages, never one big HTML blob.

If no site is connected yet (the tools only show `connect-site`), ask the user for the website address and a connection token (WordPress admin, LC Kit, MCP, Connection tokens), then call `connect-site`. It checks the token and saves it.

A whole website also needs a header and a footer: call `create-header-footer` (type header, then footer) and fill each with `save-page` using the returned `header_footer_id`. It uses LC Kit's own Header / Footer post type, so Elementor Pro is not needed.

## Order of preference
1. LC Addons Kit widgets (use `search-widgets` / `map-design-to-lc-widgets`).
2. Elementor core widgets when no LC widget fits.
3. The HTML widget only as a last resort.

## Steps
1. Check the site first: `check-requirements` (what is installed, what is missing).
2. Ask the user ONE short question only if it changes the result: which form plugin to use for a contact form, and the page title. Otherwise decide yourself.
3. Look up widgets with `search-widgets`, then `get-widget-details` for the ones you use. Never guess setting names.
4. Check the plan with `validate-elementor-tree` before saving.
5. Save with `create-page` then `save-page`. Everything is saved as a **draft**.
6. Give the user the edit link and the preview link.

## From a design or HTML
Use `convert-html-to-elementor`. It handles gradients, SVG, video and icons. Forms come back as empty slots: ask which form plugin, then `create-form` and `insert-form`.

## Safety
- Never publish or delete without the user clearly saying yes. Publishing also needs "Let AI Publish" turned on in the site's MCP settings.
- Deleting only moves items to the trash.
- If a tool says it is not allowed, tell the user which setting to change. Do not look for a workaround.
