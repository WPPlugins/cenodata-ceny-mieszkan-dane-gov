=== Cenodata Ceny mieszkań dla dane.gov.pl ===
Contributors: asymetria
Tags: real estate, open data, compliance, developers, reporting
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Daily price reporting for Polish housing developers to the national open data portal, in the structure required by law since 11 November 2026.

== Description ==

This plugin helps a Polish housing developer meet the obligation introduced by the Act of 20 May 2021 on the protection of buyers of residential premises (art. 19b), as amended, and the Regulation of the Minister of Digital Affairs of 10 November 2026 on the structure of data concerning the sale of residential premises and single-family houses (Journal of Laws 2026, item 1489).

It provides a single admin panel for developments, units, ancillary rooms, rights and other monetary considerations, keeps a price change history with date and time, and builds the required data file every day. The file is published together with a harvester feed, so the national open data portal can collect it automatically.

The field map is generated directly from the model electronic documents published by the Minister of Digital Affairs, and automated tests compare the generated file against them.

Everything runs on the site owner's own server. No licence keys, no subscriptions, no connections to any third-party service: the portal collects the file by itself.

= Main features =

* Central panel for multiple developments and their units
* All 48 fields in groups A to H required by the regulation
* WGS-84 coordinates and stable unit identifiers
* Price history with date and time, recorded automatically
* Four interchangeable output formats: XLSX, CSV, XML and JSON
* Validation with clear messages in the log and by e-mail
* Daily generation with a manual fallback
* Watchdog: a stale file is flagged in the panel, reported by e-mail and regenerated on demand
* Harvester feed and MD5 checksum endpoints
* Optional front-end price table via shortcode, disabled by default
* Guided submission to the portal: a pre-flight checklist and a ready-to-send e-mail to the portal administrator
* Diagnostics block to copy into a support request: the plugin builds it on screen, you decide where it goes
* Price list import from CSV and XLSX, with a preview of every change before anything is saved

= Requirements =

Advanced Custom Fields (the free version from the WordPress plugin directory) must be active. For the XLSX format the PHP zip extension is required.

== Installation ==

1. Upload the plugin and activate it.
2. Install and activate Advanced Custom Fields if it is not already active.
3. Go to Jawność cen, fill in the company details, then add developments and units.
4. Open the Reporting screen and report the feed address to the portal administrator.

Every screen of the plugin explains the step it is on, and the Reporting screen says in plain
words what still blocks the submission to the portal. The full technical documentation, in Polish
- the daily job on a hosting panel, the field map against the regulation, what is covered for
compliance and what stays with the developer - is kept at
https://asymetria.com.pl/dokumentacja-wtyczki-jawnosc-cen.html rather than
inside the plugin, so it can follow a changing regulation without waiting for a plugin release.

== Frequently Asked Questions ==

= Does the plugin send price data anywhere? =

No. It writes files on your own server and exposes public addresses; the portal downloads them
on its own schedule. There are no licence keys, no subscriptions and no calls to any third-party
service.

The one message the plugin does send is an e-mail to an address on this site: when the daily file
fails to build, or has not been refreshed for 26 hours, it warns the person responsible, at most
once a day. It carries the reason for the failure, never the prices. The recipient defaults to the
site administrator and can be changed on the Reporting screen, and the message is sent with
WordPress own wp_mail().

= Which file format should I choose? =

The regulation defines the data structure, not the file format. The ministry published model documents in four formats and the plugin supports all of them. XLSX is the default.

= Does it work without Advanced Custom Fields? =

No. Without ACF the plugin shows a notice and registers nothing, but no data is lost and the plugin's own addresses answer with status 503 instead of redirecting.

= What happens if the daily schedule stops running? =

WordPress cron depends on site traffic, so it can stop silently. The plugin treats a file that has not been refreshed for 26 hours as stale: it shows a warning on every admin screen, sends one e-mail a day, and regenerates the file when someone requests one of its public addresses, so the portal is not served last week prices.

= Where do I get help? =

The Reporting screen ends with a "Dane diagnostyczne" block: copy it into your report and the answer comes one round faster, because it already says which versions, which format, and what state the file and the addresses are in. It carries no prices, no tax number and no company address, and the plugin sends it nowhere - you paste it yourself.

Questions about the plugin itself belong in the support forum here; I read it and answer when I can, but this is a one-person operation, so please do not count on a reply the same day. Setting the plugin up on an existing site, mapping a price list you already keep elsewhere, migrating data and looking after the daily transfer are paid work - there is a contact form at https://asymetria.com.pl/.

== Screenshots ==

1. The list of units: the stable identifier, the investment, the total price and how many ancillary rooms, rights and payments each unit carries - a whole investment at a glance.
2. The reporting screen: today's file, when it was generated, how many records it covers, what the validator refused, when the next run is due, and the public addresses the portal reads.
3. A unit's price data - group E of the regulation: area, price per square metre, total price and the date from which each price applies. Left empty, the plugin fills them in itself.
4. Ancillary rooms, rights and monetary payments of a single unit - groups F, G and H - each with its own amount and the date it applies from.
5. The price history of one unit. Entries are written by the plugin on every change of price, status or any amount in groups F, G and H, and each one says where the change came from: the unit screen, a price list import, or a manual entry.
6. The developer's own data - groups A to C: the company, the registered address and the address where the units are sold. The same values open every record in the file.
7. The price table on the public website, with areas, prices, status and the extra amounts of each unit. Its colours come from CSS variables, so a theme restyles it with one rule.
8. An investment - group D: the address shared by every unit in it.
9. The end of the Reporting screen: the diagnostics block, ready to be copied into a support request - versions, the state of the file, the schedule and the public addresses, and the tail of the log, with no prices, no tax number and no company address, and the plugin sends it nowhere. Under it, the help block: the support forum for questions about the plugin itself, and what the paid work covers.

== Upgrade Notice ==

= 1.2.2 =
Adds a "Where from" column to the price history. Coming from 1.1.x: the plugin now has its own
capability. Administrators need to do nothing, but an editor who enters prices needs the new
"Price list operator" role (Users -> edit user -> Role).

= 1.2.1 =
Fixes the 403 on "Add new unit". Coming from 1.1.x: the plugin now has its own capability.
Administrators need to do nothing, but an editor who enters prices needs the new "Price list
operator" role (Users -> edit user -> Role).

= 1.2.0 =
Administrators keep access and need to do nothing. An editor of the site no longer reaches
investments and units: if someone enters prices from an editor account, give that account the
new "Price list operator" role (Users -> edit user -> Role) before you update.

== Changelog ==

= 1.4.3 =
* Fixed: on a fresh installation the activation now really does record the data version, so
  the first request has no upgrade work left. Until now the first log entry written during
  activation itself looked like a trace of an earlier installation, which kept the check from
  closing: measured on live hosting, the first request ran 47 database queries instead of 9.
* Changed: the name suffix of the log file is no longer treated as a trace of an earlier
  installation. A trace has to say something about stored data, not about code having run.

= 1.4.2 =
* Fixed: the upgrade routine no longer touches anything on a fresh installation. It now looks
  for traces of an earlier installation of this plugin first, and the activation records the
  data version straight away, so the first request has nothing to do.
* Fixed: when moving the settings to their own prefix, the routine only moves values that ACF
  describes with a field key from this plugin. A value stored under a name such as
  options_firma_nazwa by another plugin is left alone.
* Changed: the upgrade step that renames the fields on investments and units no longer uses a
  database query of its own. It reads and writes the meta through the WordPress functions, for
  the plugin own entries only.

= 1.4.1 =
* Changed: the plugin name now opens with Cenodata. The directory review could not confirm
  that the previous leading word belongs to this submission, because it appears in a
  registered mark held by another entity in related fields. Nothing else changed: the public
  addresses the open data portal harvests are the same, and no data has to be re-entered.

= 1.4.0 =
* Changed: the plugin is now called "Cenodata Ceny mieszkan dla dane.gov.pl". The directory
  review asked for a name that stands apart from other housing price products, so the author's
  name now opens it and the portal it feeds closes it.
* Changed: the stylesheet and the two scripts no longer go into the page as style and script
  blocks. They are attached to registered handles through wp_add_inline_style() and
  wp_add_inline_script(), so caching and optimisation plugins can see them.
* Changed: the two custom post types moved from the jc_ prefix to jawcen_, which is long enough
  to be distinctive. Existing investments and units are carried over on upgrade - the plugin
  rewrites their post type once, on the first admin request after the update, and writes a line
  about it in the log. Nothing has to be re-entered.
* Changed: the settings are no longer stored under names like options_firma_nazwa. They live
  under the plugin own prefix, as jawnosc_cen_ustawienia_firma_nazwa and so on, so another
  plugin with a field of the same name on its own settings page cannot overwrite them.
  Existing values are moved on upgrade.
* Changed: the fields on investments and units carry the jawcen_ prefix too, so their meta keys
  are no longer common words such as cena_m2, powierzchnia or pokoje. The upgrade rewrites the
  meta keys of existing entries once, for the plugin own post types only, and writes a line
  about it in the log. Nothing has to be re-entered.
* Changed: the log file name now carries a random suffix generated once per site. The directory
  deny rule stays; this is a second lock for servers that ignore it, where the old predictable
  name could be read from outside.
* Changed: the two warnings about a stale or incomplete file now appear on the dashboard, the
  plugins screen and the plugin's own screens, instead of every screen in the admin area. The
  person responsible still sees them; the rest of the admin area is left alone.
* Changed: values read from an imported spreadsheet are sanitised as they are read, before the
  import plan is stored, instead of only when the plan is saved.
* Fixed: the readme said the plugin sends nothing anywhere while also describing e-mail alerts.
  The FAQ now separates the two: price data never leaves the site on its own, and the only
  message sent is a failure warning to an address on this site.

= 1.3.2 =
* Changed: the two links that point at the technical documentation - the one under the daily job
  on the Reporting screen and the sentence in this readme - now open the documentation page
  itself instead of the author's home page. The documentation covers the cron job on a hosting
  panel, the field map against the regulation, what the plugin covers for compliance and what
  stays with the developer, and the emergency steps when a day's file is missing.
* The address lives in its own constant, kept in step with the Plugin URI header by a test. The
  link about paid work is a separate one and still goes to the contact page, so the two cannot
  drift into each other.

= 1.3.1 =
* Changed: the Reporting screen ends with its own "Pomoc i wdrozenie" block - two buttons, one to
  the support forum for questions about the plugin itself, one for the paid work: deployment on an
  existing site, moving a price list in from a spreadsheet or another system, fitting the public
  table to a theme, and setting up the daily run on hosting whose cron does not fire. It used to be
  one sentence in the small print under the diagnostics block, where it read as part of the legend.
* The paragraph above the diagnostics block now says only what the block contains and that nothing
  leaves the site on its own. No behaviour changed anywhere else in the plugin.

= 1.3.0 =
* Added: a "Dane diagnostyczne" section at the end of the Reporting screen - one block of text
  with a copy button, meant to be pasted into a support request. It carries the plugin, WordPress
  and PHP versions, whether the zip extension and ACF are there, the permalink structure, the state
  of the file and of the daily schedule, the state of the rewrite rules, the public addresses, how
  many developments and units are published, and the last ten log entries. A report that arrives
  with this block saves a round of questions about versions and settings.
* The block deliberately carries no price, no amount, no tax number, no company address and no unit
  identifier: for telling what broke, counts and states are enough, and the rest belongs to the site
  owner. When the file is incomplete the block gives the number of units left out, not their labels,
  and a test keeps it that way.
* Nothing is sent anywhere. The block is built on the screen, on request, and leaves the site only
  when someone copies it. There is not a single network call in the class, and a test checks that
  against its code.
* Changed: the plugin no longer ships its own documentation directory. Nobody reads markdown
  files over FTP, and a document inside a package freezes - correcting one sentence would mean
  releasing a new version. The documentation now lives on the author's site, where it can follow
  a changing regulation the same day, and readme.txt points there.
* Added: above the block, a warning listing what the plugin can see is wrong - ACF missing, the zip
  extension missing while XLSX is selected, no file yet, no daily event scheduled or its time
  already past, a stale or incomplete file, addresses needing attention. Each of those already
  has its own explanation higher up the same screen.
* A daily event whose time has already passed is now named as such, in the block and in that
  warning. WordPress cron runs on site traffic, so a date left behind means the job is standing
  still - the single most common reason the file stops being refreshed. Until now the screen
  printed the date and left the reader to compare it with today.

= 1.2.2 =
* Added: the price history table now has a "Where from" column. The plugin had been recording
  what caused every entry - the unit screen, a price list import, a change of an amount in
  groups F, G and H, or a manual entry - and showing it nowhere. After importing a price list
  it is now possible to see at a glance which units the file actually changed. Entries written
  before this release carry no source and show a dash: the plugin does not guess backwards in
  a record the Act requires to be published.
* Changed: the plugin is now called "Jawność cen mieszkań".

= 1.2.1 =
* Fixed: "Add new unit" answered with 403 "Sorry, you are not allowed to access this page" for
  every user, administrators included, although they held the capability. Units live in the
  investments menu, and for a post type whose show_in_menu is an address WordPress registers
  only the list screen; post-new.php was in no menu, and WordPress refuses any admin screen that
  is not. The plugin now registers that screen itself. Investments were never affected, because
  their menu is their own. Adding units from the "Add new" button above the list works again.

= 1.2.0 =
* Changed: the plugin no longer runs on the site administrator capability. It registers its own
  capability and its own capabilities for investments and units, and adds a "Price list operator"
  role that can reach the plugin, the investments, the units and the price list import, and nothing
  else - no plugins, no theme, no site settings, no ordinary posts. Prices can now be entered by
  someone who is not an administrator of the site.
* Changed: both content types have their own capability map instead of inheriting the post
  capabilities. Until now anyone who could edit posts could also reach investments and units
  through the ordinary post editing screens.
* The capabilities are granted on activation, and on an existing installation at the first visit
  to the admin area - the activation hook does not run when files are replaced over FTP.

= 1.1.1 =
* Fixed: a cell ending with a backslash collapsed the whole CSV row into one value, because PHP reads a backslash as an escape character by default. The unit identifier became the whole row and its price and status were lost, with no error - the row looked correctly loaded. Files are now read and written without an escape character, as RFC 4180 and Excel do.
* Fixed: an XLSX cell with no address attribute was placed in the first column, overwriting the unit identifier with a price. The position is now taken from the cell order, as the format specifies.
* Fixed: row numbers in rejection messages followed the order of rows in the file, while Excel does not store empty rows - so "row 3 rejected" could mean row 5 on screen. The number now comes from the sheet.
* Added: a negative amount is rejected during the preview, naming the column and the cell. The validator already refused it, but only when the daily file was generated - by then the price was saved, visible on the website, and the unit silently dropped out of the file for the portal.
* Added: a column limit for XLSX. A single cell in a far column made the reader rebuild a row of over sixteen thousand positions, out of a file that looks empty on screen.
* Fixed: the message shown after an import was shared by all administrators, so two people importing in the same minute saw each other file names and rejected rows.
* The downloaded price list template now takes its column names from the importer itself, so the file the plugin writes and the file it reads can no longer drift apart.

= 1.1.0 =
* Price list import from CSV and XLSX (Inwestycje → Import cennika). An empty cell changes nothing, so a three-column price list cannot wipe statuses or areas; nothing is written before a preview that lists every row, what changes and from what to what, and why a row was rejected.
* Import writes through the same path as the admin panel, so a price changed by import lands in the price history with its date, exactly as a price changed by hand. A direct write to the database would have left the history empty - which is the data art. 19a of the Polish developer act requires.
* Rows are matched to units by the stable identifier, the identifier field and the post title, so re-importing the same file never creates duplicates even when units carry a development prefix.
* CSV separator and encoding are detected from the file itself, including Windows-1250 as saved by Polish Excel; XLSX is read directly, without a library.
* New button: download the current price list as CSV, edit it in Excel, load it back.

= 1.0.6 =
* New "Zgloszenie do portalu" section on the Reporting screen: a checklist of what must be true before the data source is reported, and the full text of the e-mail to the portal administrator, prefilled with both addresses in the variant that works on this site.
* The checklist is built from state the plugin already knows (company details, file and its completeness, freshness, daily schedule, rewrite rules) and names what blocks the submission. Conditions the plugin cannot see, such as the provider profile in the portal, are listed as reminders.
* Addresses and the e-mail now sit in read-only fields with a Copy button, so an address can no longer lose its last character to a mouse selection. The button is the only JavaScript in the plugin and nothing depends on it.

= 1.0.5 =
* Info bar wording corrected: the table shows current prices, and a previous price is not removed but kept in the history under the unit together with the date of the change. The earlier sentence could be read as if the starting price had to stay in the main row.

= 1.0.4 =
* Screen readers now get the full description of the history toggle ("Pokaż historię zmian ceny lokalu X (5)") instead of a bare "Pokaż (5)" checkbox.

= 1.0.3 =
* Visual pass on the public table: numbers right-aligned with tabular figures, status pills with a colour dot, fixed info icon, horizontal scrolling instead of squeezed columns.
* Mobile layout below 820px turns every unit into a card with label/value pairs, including the price history.
* Stylesheet moved to a public css() method and covered by tests, so a rule cannot vanish unnoticed.

= 1.0.2 =
* Info bar above the table: legal basis, data freshness timestamp taken from the file modification time, status legend.
* Documents bar below the table: prospectus, price file, dataset on dane.gov.pl, freshness timestamp.
* History rows now show only what actually changed - unchanged values read "bez zmian" instead of repeating the same figure twice.
* New setting: dataset URL on dane.gov.pl.
* Table layout reworked after the reference design: dark header, attachments (unit card and prospectus) in one column, history behind a Show/Hide button in its own column - still without JavaScript.
* Unit status choices narrowed to three: "w sprzedaży", "zarezerwowany", "sprzedany". Dot colour is matched by word stem, so other wordings still get the right colour.

= 1.0.1 =
* Price change history on the public table (art. 19a ust. 2 of the Polish developer act): a collapsible sub-row with price before and after, date and status, rendered without JavaScript.
* Admin warning when the generated file is incomplete - records rejected by validation or units left out of the dataset, listed by name.
* Optional sales columns outside the regulation: floor, number of rooms, unit PDF card, project prospectus link, "ask about this unit" contact link built from field C10, status legend and colour dots.
* New unit status: "w umowie".

= 1.0.0 =
* First release.
