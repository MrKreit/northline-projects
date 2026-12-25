# Northline Projects

Northline Projects is a WordPress plugin built for the Northline Renovation Studio demo by WebAICraft. It gives a renovation company a filterable project catalog and a quote request form with photo uploads.

A site owner publishes a project with a district, project status, and before-and-after photos. A homeowner can find a similar renovation in the catalog and submit a quote request with photos of their own space. The owner reviews the request and its photos in WordPress.

## Features

- A Projects post type with fields registered through Advanced Custom Fields (ACF).
- A project archive with district and status filters, plus individual project pages.
- A shortcode for the three latest projects and a separate shortcode for the quote request form.
- Up to three optional JPG, PNG, or WebP attachments per request, limited to 5 MiB per file.
- A Quote requests section in WordPress. Attachment access is checked when a photo is opened.

## Run the demo

1. Set up a local WordPress site. Install and activate Advanced Custom Fields. Use a PHP runtime with Fileinfo and Mbstring enabled.
2. Place the `northline-projects` folder in `wp-content/plugins` and activate **Northline Projects** under **Plugins**. Use human-readable permalinks.
3. Add a page at `/request-a-quote/` with the shortcode `[northline_quote_form]`. To show three recent projects on another page, use `[northline_selected_projects]`.
4. Go to **Projects → Add project**, add a district and status, upload the before and after images, then publish. Open `/projects/` and find the project through the filters.
5. Open **Request a Quote**, submit sample details and a demo image, then check **Quote requests** in the WordPress admin area.

The demo header uses the theme's `menu-1` location and replaces the standard Hello Elementor header and footer. Configure the menu for that location when using the demo theme. The plugin works with ACF fields and WordPress templates. The Elementor homepage layout is managed separately.

## Upload storage

Before enabling uploads, confirm that the configured storage directory is writable by PHP and inaccessible from the public web. The default puts `northline-private` next to the WordPress installation directory, which keeps it outside the web root on the original LocalWP layout. If the WordPress installation directory is inside the web root, explicitly set `NL_PRIVATE_DIR` in the local WordPress configuration to an absolute path outside the served tree. Confirm that the folder cannot be accessed over HTTP and verify attachment access while signed out before using the demo on any publicly reachable host. Configure PHP upload limits to accommodate the intended attachments.

Quote requests stay in WordPress. The demo sends no email and generates no estimates. Permanently deleting a quote request through WordPress removes its stored attachments while the plugin is active. Include private storage separately in backups if you need to restore attachments.

## Bundled fonts

Adobe Source Sans 3 and Source Serif 4 are distributed under the SIL Open Font License 1.1. Notices are in [licenses](licenses/).
