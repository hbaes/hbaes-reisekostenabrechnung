=== hbaes Reisekostenabrechnung ===
Contributors: hbaes
Tags: travel expenses, expense report, reimbursement, approval workflow, clubs
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Requires Plugins: members
Stable tag: 3.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Travel expense reports for clubs and companies: record trips, approve, reimburse and archive them, with German per diem rules and PDF output.

== Description ==

Reisekostenabrechnung lets members or employees record their business trips in WordPress and takes each trip through a
clear workflow: draft, submitted, approved or rejected, reimbursed, archived. The user interface is in German and the
per diem rules follow German tax law (configurable).

= Recording trips =

* Purpose, destination, travelling companions, start and end; the duration is calculated
* Mileage allowance for private cars and motorcycles, other means of transport by receipt
* Meal allowances are created automatically from the travel period; provided meals reduce them (percentage or fixed amount)
* Accommodation and other expenses, including predefined expense types with a unit price
* Receipts as PDF, JPG or PNG up to 10 MB, stored under random names outside the media library

= Approval and reimbursement =

* Work lists for approvers and accounting with counters in the admin menu
* Four-eyes principle: nobody approves or reimburses their own trip (except the optional supervisor role)
* Rejection only with a reason, reimbursement with the payment method
* E-mail notifications to the next step, optionally with the PDF of the report

= Reports and archive =

* Dashboard with key figures, reimbursements per month and per cost type
* Overview with filters by status, year and applicant, CSV export for Excel
* PDF of the report with all receipts attached
* Year-end closing: archived trips are read-only
* Deleted trips stay in a trash for 30 days and can be restored

= Clients (tenants) =

* Several clubs, departments or companies in one installation, strictly separated
* Own settings, roles, receipts, backups and log per client
* Clients and role assignments can be taken over from WordPress roles, taxonomies, a list or Azure groups

= Interface =

* Modern admin interface built with the React components that ship with WordPress (no build step); the classic pages stay available as a fallback
* Seven blocks for the front end: record trips, my trips, approval, accounting, overview, archive and dashboard
* REST API `hbaes-reisekosten/v1` with the same permission checks as the forms

= Privacy and security =

* Receipts can be stored outside the web root (constant `HBAES_REISEKOSTEN_BELEGE_DIR` in `wp-config.php`) and are only delivered after a permission check
* Every activity is logged with old and new values
* A backup is written before uninstalling and restored on reactivation

The plugin does not contact any external service.

== Installation ==

1. Install and activate the required plugin "Members".
2. Upload the folder `hbaes-reisekostenabrechnung` to `/wp-content/plugins/` or install the ZIP file under Plugins → Add New → Upload Plugin.
3. Activate the plugin. The menu "Reisekosten" appears in the admin area.
4. Optionally define `HBAES_REISEKOSTEN_BELEGE_DIR` (and `HBAES_REISEKOSTEN_BACKUP_DIR`) in `wp-config.php` with a folder outside the web root.
5. Assign the roles (user, approver, accounting, admin) under Reisekosten → Mandanten.
6. Check the per diem rates and mileage rates under Reisekosten → Einstellungen.

== Frequently Asked Questions ==

= Which databases are supported? =

MariaDB and MySQL, as well as SQLite through the official SQLite Database Integration plugin. The plugin creates its own tables with the prefix `{prefix}hbaes_rk_`.

= Where are the receipts stored? =

In the folder from the constant `HBAES_REISEKOSTEN_BELEGE_DIR`, otherwise in `wp-content/uploads/hbaes-reisekosten-belege/`, protected by an `.htaccess` file (Apache only). A folder outside the web root is recommended.

= Can I use the classic admin pages? =

Yes. Every user can switch with the link "Klassische Ansicht", and the new interface can be turned off per client in the settings. Without JavaScript the classic pages are used automatically.

= Is the interface available in English? =

Not yet. All texts are translatable (text domain `hbaes-reisekostenabrechnung`), the source language is German.

== Changelog ==

= 3.0.2 =
* Display name changed to "hbaes Reisekostenabrechnung" (slug unchanged)
* Backup folders get an unguessable random part in their name
* Translations are loaded by WordPress itself (no `load_plugin_textdomain()`)
* Admin notice about restore warnings only on the plugin's own pages
* Additional capability checks directly after the nonce in the trash, archive and view switch handlers

= 3.0.1 =
* Receipts are uploaded through `wp_handle_upload()` instead of `move_uploaded_file()`
* `readme.txt` for WordPress.org, `composer.json` included in the package
* Plugin Check: notes on false positives (prepared SQL fragments, template variables, hook name)

= 3.0.0 =
* New admin interface as a React app without a build step: dashboard, my trips, new trip, detail page, approval, reimbursement, overview and archive
* REST API extended for lists, details, trip data, dashboard and year-end closing
* Classic pages remain as a fallback (without JavaScript, per user or per client)

== Upgrade Notice ==

= 3.0.2 =
Review feedback from WordPress.org: new display name, unguessable backup folders, notices limited to the plugin's pages.

= 3.0.1 =
Maintenance release for WordPress.org: upload handling via WordPress functions, readme.txt.
