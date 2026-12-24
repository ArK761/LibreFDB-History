# Changelog

## [Unreleased]
### Added
- Plugin skeleton: composer package, LibreNMS menu entry, settings hook.
- Own database connection `librefdb` (database `librefdb_history`); LibreNMS DB is read-only.
- Migrations: `fdb_entries`, `fdb_segments` (timeline), `sync_runs`, `settings`.
- `lnms librefdb:install`: creates the database (or prints SQL for the DB admin) and runs migrations; migration log stays in the plugin DB.
- Web UI with tabs: Overview, Search, Synchronization, Updates, Settings (single URL, tabs via `?tab=`).
- English and Slovak translations; language selectable in plugin settings.
- Plugin's own settings stored in `librefdb_history.settings`.
- Updates tab: checks GitHub (latest release, or latest commit on main) and updates the plugin from the web
  in the background (download, DB migrations, LibreNMS route cache refresh) with a live log.

- FDB synchronization (`lnms librefdb:sync`): reads ports_fdb/devices/ports/vlans/vendor_ouis from LibreNMS
  (SELECT only) and writes entries, online/offline state and timeline segments into the plugin DB.
  Runs automatically via the LibreNMS scheduler (interval from plugin settings) and can be started from the web.
- Overview tab: counters (total / online / offline / new today) and list of all FDB entries from the plugin DB.
- Synchronization tab: last runs with statistics, "Run now" button with live log.
- Automatic plugin DB schema update (no manual `librefdb:install` after updates).

- Synchronization schedule like cron: interval + start minute (e.g. 5 min from :04 -> :04, :09, :14 ...),
  run times shown in Settings and Synchronization tabs.
- Overview shows last synchronization with duration and statistics.
- Update history: every update keeps its own log; expandable list (date, from -> to version, OK/failed).
- Copy button on every log (updates, manual synchronization).

- Header on every tab: next synchronization time (and in how many minutes) + last synchronization.

- Web update clears the Composer cache first (stale metadata caused "Nothing to modify").
- Search tab: MAC (any format), vendor, switch, port, VLAN include/exclude lists and ranges (100, 200-210),
  state, new in N days, not seen for N days; all combinable; quick buttons; 100 results per page.
- Statistics tab: VLANs with most online MACs now; biggest movers (MACs seen in most places) for a quick period
  (1/7/30/90/365 days, all time) or a calendar date range; VLAN filters apply.
- Switches and ports are identified by LibreNMS ID: a renamed switch/port keeps its FDB history (no fake moves).
  New plugin DB tables `devices`, `device_names`, `ports`, `port_names` keep every former name with validity time;
  switches deleted in LibreNMS stay (deleted_at). Tables show "deleted in LibreNMS" and "formerly: ...".
- Search by former switch/port names.
- Predictive search (suggestions while typing) for Switch, Port and Vendor; vendors from the plugin DB first,
  (only values present in the plugin DB).
- Dropdown arrow and full list on every search field (MAC, vendor, switch, port, VLAN include/exclude, also on
  the Statistics tab); typing narrows the list. VLAN suggestions show name and MAC count and append to the list.
- Setting "Ignore MACs without VLAN": FDB rows with VLAN 0 / empty are not imported (existing ones stay unchanged).
- Search checkbox "Hide MACs without VLAN" (works with quick buttons and other criteria).
- Settings: "Delete MACs without VLAN" button - deletes them (with timeline) ONLY from the plugin database.
- Dynamic page (no F5): live countdown to the next synchronization; after every synchronization the data
  (header, overview, sync history, statistics, search results) refresh silently; typed form values are kept.
  Also refreshes when entries are deleted/added (e.g. "Delete MACs without VLAN" in another browser tab).
- Statistics: click the switch count of a VLAN to expand the list of switches in that VLAN (online MAC count each);
  a switch links to the search for that VLAN + switch.
- Statistics rebuilt: one period for the whole page (default whole history; 365/90/30/7 days, 24 h, now, or calendar),
  narrowing by switch (with suggestions) and VLAN include/exclude; totals line; per VLAN and per switch:
  MACs in period, online, offline (all clickable to search); click a switch = statistics of that switch only.
- Setting "Offline after (minutes)" - free value 1-10080, default 20: a MAC is offline when LibreNMS has not
  seen it for longer than this (FDB collected every 10 min => 20 min = 2 missed collections).
- Tooltips on every green/red indicator explain online/offline with the configured "Offline after" minutes.
- "≠" checkbox at MAC, vendor, switch, port and VLAN fields (search and statistics): everything EXCEPT the value.
  Rows with empty values (e.g. unknown vendor) are kept when negating.
- NetBox integration (READ ONLY, GET requests only): settings (URL, token - v2 "nbt_..." Bearer or legacy,
  pasted "Bearer ..." is accepted; custom field(s) with MAC; endpoints; interface MACs; SSL verify; connection test).
  NetBox column (device · tenant) in tables filled with one batch request per page, cached 60 min in the plugin DB;
  magnifier button at every MAC = live lookup with detail (tenant, site, role, type, status, link to NetBox).
- NetBox settings: custom fields and endpoints as rows with add / remove buttons; "Save and test connection"
  button directly in the NetBox section.
- NetBox index (historical, read only): all pages of the selected objects are downloaded and the MAC value is
  found ANYWHERE in an object (any custom field, description, comments... any case, formats aa:bb.., aa-bb.., aabb.ccdd..);
  only changes are written: renamed/changed objects keep their former state (history), objects deleted in NetBox
  stay with "deleted in NetBox". Refresh interval in settings (default 60 min) + "Refresh NetBox index now".
- NetBox detail shows everything about the object: status, role, type, platform, serial, asset tag, site, location,
  rack/position, IPs, cluster, tags, custom fields, former names.
- "Load from NetBox" button: lists the API endpoints of your NetBox to tick which objects to search.
- NetBox token is stored encrypted (LibreNMS APP_KEY).
- NetBox: "Fields whose name contains" (default "mac", any case): the MAC is searched only in fields whose name
  contains the text (mac_address, MAC_PC, wifi_mac...); empty = whole object.

- NetBox live lookup button at the MAC is a refresh icon.

- Search filter "NetBox": all / in NetBox / not in NetBox (devices unknown to NetBox); combinable with all criteria.

- Search "New (days)" mode: new at this place (switch/port/VLAN, may have been elsewhere before) or completely new MAC (never seen anywhere before).
- Search "New (first seen)" with a calendar from - to (one day: from = to), shortcuts today / 7 / 30 only fill the
  dates; mode "new at this place" / "completely new MAC". The duplicate quick button "New today" was removed.
- Every table (overview, search, statistics, synchronization history): click a header to sort (asc / desc, arrow),
  drag a header left / right to move the column; the column order is remembered in the browser.

- Statistics period is a dropdown; new calendar periods: this week, last week (Monday - Sunday), this month, last month (shown with the exact date range).

- Statistics: period dropdown next to the calendar; the calendar shows the dates of the chosen period (e.g. last month = 01.11. - 30.11.). Changing a date = custom range.

- NetBox column content is configurable: "Load fields" lists every attribute found in your NetBox objects (tenant, site, role, type, status, serial, IPs, rack, tags, all custom fields...), tick what to show.

- NetBox column field picker is a tree: one collapsible branch per object (dcim/devices, tenancy/tenants...) with its own fields; custom fields marked "cf"; chosen fields apply to that object only.

- NetBox column fields are chosen directly under each object in "Objects to search" (collapsible list per object with the number of chosen fields).

- Chosen NetBox fields are shown in the expanded detail at the MAC (always in the same order, "—" when a device does not have the field) with "show all fields" for the rest; the NetBox column shows the device name only.

- NetBox field ticks are saved immediately (only the field selection, no Save button needed), with a short "saved" note.
- Two buttons at the MAC: arrow = NetBox data stored in the plugin DB (with the time they were stored),
  circle = live from NetBox: the current state of the object is downloaded and the plugin DB is updated (changes -> history).
- The detail at the MAC shows ONLY the chosen fields (no "all fields", no change history).
- NetBox fields: names exactly as in NetBox (Site, Location, Primary IPv4...), listed in the NetBox order;
  Region and Site group are added from the device's site (NetBox shows them, the device API does not return them);
  chosen fields stay visible in the collapsed list line.
- MAC story (timeline): history icon at every MAC opens a page with every place the MAC was seen
  (switch + port + VLAN, also deleted switches) and a left-to-right bar: green online, red offline, grey not there yet;
  range 24 h / 7 / 30 / 90 / 365 days / all; hover a bar for from - to and duration. Plugin DB only.
- MAC story events: lane above the bars + list below (exact time, newest first): first seen, move (switch / port /
  VLAN change: from -> to), NetBox changes (name, tenant, site, role, status, found / deleted in NetBox),
  switch / port renamed in LibreNMS. Close markers are merged with a count; hover shows all. Plugin DB only.
- MAC story: time scale with grid lines (hours / days / weeks / months by period), one-line summary (online / offline time,
  places, moves, disconnections, first seen), default period 30 days, durations in the plugin language; NetBox events
  reduced to device renamed and deleted in NetBox.
- MAC story redesigned: big MAC with copy button, vendor and NetBox name under it; timeline across the page with events
  on the axis; period (24 h / 7 / 30 / 90 days / 1 year / all + calendar from - to) under the timeline; expandable
  sections ONLINE and OFFLINE (total time + every period with day, from, to, duration), moves port -> port,
  moves switch -> switch, other changes (new VLAN on port, renamed port / switch, NetBox rename / delete).

- MAC story move texts: "from switch A (port 16 · VLAN 959) → to switch B (port 3 · VLAN 1161)", "on switch X: from port 1 (VLAN ..) → to port 7 (VLAN ..)", "on switch X, port 1: VLAN 422 was added"; sections "MAC moves switch ⇄ switch / port ⇄ port".

- MAC story: VLAN change on the same port is a "VLAN move" (own section, "from VLAN A → to VLAN B"); clicking a marker on the timeline opens its section below, scrolls to it and highlights it.

### Changed
- Synchronization ~8x faster for regular runs (only changed rows are written, keyset pagination):
  87 000 FDB rows 24 s -> 3 s in tests.

### Fixed
- MAC story: a place the MAC left was fully red ("offline"). Red is now shown only while the MAC is online nowhere; while it is online at another place the bar is hatched grey "online elsewhere". Places without online time in the period are folded ("+ N places without activity").
- False NetBox "changes" after plugin upgrades (choice fields stored as {"value","label"} by older versions, fields not stored before) are no longer history: they are ignored when comparing and hidden in existing history.
- MAC story: VLAN numbers were cut off (VLAN is now first and highlighted); another VLAN on the same port (e.g. an AP with several SSIDs) is "new VLAN on port", not a "move"; NetBox events list the changed fields instead of "other attributes changed".
- Field list under a NetBox object collapsed after every tick; it stays open now (expanded objects are remembered). Settings show "Unsaved changes" after any change until saved.
- Fields that were empty on the sample objects were not offered for the NetBox column; now every attribute the object has is offered.
- Field lists under the NetBox objects were built only from the index (old data until the next refresh). Now sample objects are always read from NetBox too, so all fields are offered immediately.
- NetBox: only a fixed list of attributes was stored, many fields were missing (comments, device type, airflow, coordinates, config template, counts...). Now ALL attributes of an object and all custom fields (also empty) are stored; created/last_updated changes and newly stored fields do not create history entries.
- "Load fields" showed nothing while the NetBox index was still empty; fields are now read from sample objects directly from NetBox, and a clear message is shown when nothing can be found.
- NetBox column showed "formerly: <same name>" when only another attribute changed. Former names are shown only when the name really changed; the detail shows "History of changes" with what changed (e.g. tenant: A -> B). Details are compared order-independent.
- Settings page opened slowly (cleanup counts were computed before showing the page). The counts are now loaded in the background.
- Own port MACs of network devices (e.g. MikroTik reports its local port MAC in the FDB) were imported as clients.
  New setting "Ignore own port MACs" (default yes; list read from LibreNMS ports.ifPhysAddress) and cleanup button
  "Delete own port MACs" (plugin DB only).
- An expanded NetBox detail or VLAN switch list closed by itself after a background synchronization (live refresh replaced the table). The refresh now waits until the detail is closed.
- After an update LibreNMS could keep showing old plugin pages (compiled view cache looked newer than the files extracted by Composer). The update now runs "artisan view:clear".
- NetBox token rejected as "invalid value" when copied with invisible characters (non-breaking space, zero-width, BOM) - they are removed now; a masked copy ("****") is rejected with a clear explanation.
- NetBox connection errors show NetBox's own explanation (e.g. "Invalid token") plus how the token was sent (scheme, first characters, length).
- NetBox token could be overwritten by the browser password auto-fill when saving other settings ("invalid token"). The token field is now sent only after clicking "Change token" and is not a password field.
- Settings error now names the invalid field(s) and highlights them; NetBox token accepts any visible characters (spaces, line breaks and quotes from copy & paste are removed).
- Missing English text for "Hide MACs without VLAN" (showed translation key).
- Predictive search suggests only values that have FDB entries in the plugin DB (no vendors from the LibreNMS OUI list, no switches/ports without entries).
- Quick search buttons (Online, Offline, New today...) keep the other criteria (vendor, switch, VLAN...); active button highlighted, click again to turn it off.
- Switch search also matches the LibreNMS display name (new plugin DB field `device_display`, filled by sync); port search matches description (ifAlias) and ifDescr; search is always case-insensitive.
- No page flicker while an update or manual synchronization runs: silent background polling, one reload at the end, log hidden while running.
- Update check no longer uses api.github.com (60 requests/hour limit, "GitHub HTTP 403"); uses public Atom feeds.
- Updates tab kept showing "Update is running" after updating from 0.0.3 (different done marker in the log).
- Menu entry no longer uses a named route (stale LibreNMS route cache crashed every page).
- 0.0.66 MAC story: first / last seen and online-now state in the header (no longer an "other change");
  time before the first plugin sync shown as "no data" (not offline, not counted); when the MAC is offline
  everywhere only the place where it was seen last is red; ONLINE/OFFLINE with percentages; empty sections greyed;
  section counts aligned.
- 0.0.67 MAC story: moves shown as from → to cards (switch, port, VLAN, VLAN name, port description), changed part highlighted.
- 0.0.68 MAC story: move cards start under the date (date + type on one line, cards below).
- 0.0.69 MAC story: online/offline % for the shown period under the header (with bar); move labels "presun MAC switch ⇄ switch / port ⇄ port / VLAN ⇄ VLAN"; range "všetko" renamed to "celá história".
- 0.0.70 Switch and port in result tables link to the device / port page in LibreNMS (new tab; not for deleted switches).
- 0.0.71 NetBox: when an object still exists but its MAC changed, the old MAC shows "MAC no longer on this object" + the MAC it has now (was wrongly "deleted in NetBox"); fixed for old rows on the next NetBox sync.
- 0.0.72 NetBox detail always shows the object (endpoint #id), the field the MAC was found in and since when.
- 0.0.73 NetBox index: MACs found in fields the current setting does not search (e.g. "comments" from an earlier all-fields scan) are removed from the index completely instead of showing as "deleted in NetBox".
- 0.0.74 Settings: "NetBox index is being refreshed" message now updates itself to the result (objects, MACs, new/changed/gone) or the error when done.
- 0.0.75 NetBox index refresh much faster: 1000 objects per page and without config_context (NetBox computes it per device); finished message shows the duration.
- 0.0.76 NetBox index: new rows written in bulk; Settings show how long the last refresh took (total, NetBox API download, DB write).
- 0.0.77 Every MAC in the plugin shown as AA:BB:CC:DD:EE:FF (upper case, colons) with a copy button; search suggestions too.
- 0.0.78 MAC story: place label on three lines (switch / port + description / VLAN + name).
- 0.0.79 Optional VLAN names + VLAN groups from NetBox (Settings → NetBox): downloaded into memory with the NetBox refresh, stored historically in the plugin DB (netbox_vlans), VLAN ID matched per switch by its NetBox site (location → site → site group → region → global; ambiguous = LibreNMS name + ⚠). Shown in tables, stats, MAC story and VLAN suggestions (search by NetBox name/group too); LibreNMS name in the tooltip.
- 0.0.80 MAC story: predictive MAC search with dropdown arrow in both MAC fields; picking a MAC opens its story.
- 0.0.81 MAC story: switch "Time axis | Circular" (remembered). Circular = 24-hour dial (share of time online in every hour of the day in the chosen period) + pie of online time per place.
- 0.0.82 Circular view: colour per 10 % (0 % red … 100 % green) with legend, ◀ ▶ day by day (middle button = whole period), dial and pie the same size.
- 0.0.83 Tab "MAC story" renamed to "MAC time statistics" and always shown in the menu.
- 0.0.84 "Check now" finds a new version on the first click: newest commit read from git refs (always current) besides the GitHub Atom feed, which GitHub caches for a while.
- 0.0.85 Circular view: "whole period" shows its real date range; place list centred next to the pie; click an hour of the dial = panel below with online/offline pieces of that hour (one day, with place) or that hour on every day (whole period).
- 0.0.86 Clicked hour detail shows the exact online / offline pieces inside that hour (times, minutes, place) for every day, with the share per day and for the whole period.
- 0.0.87 Hour detail: no switch/VLAN, exact online and offline time (min, s) per day and for the whole period, pieces with exact times.
- 0.0.88 Clicked hour: the middle of the dial shows the % of that hour only (× returns to the whole view).
- 0.0.89 Clicked hour on a day = only that hour of that day (whole period = only the total of that hour). Fixed: hours of the dial and times in the MAC statistics were in UTC instead of the server time zone (Carbon 3).
- 0.0.90 Dial is always one day (default the last one), ◀ ▶ move day by day and keep the clicked hour; click an hour = exact online/offline pieces of that hour on that day.
- 0.0.91 Search "New (first seen)": quick choice (today, yesterday, this/last week, this/last month, last 7/30/90 days, no limit) applies immediately; ◀ ▶ move the period by its length (empty = today).
- 0.0.92 Search: "New (first seen)" date fields are today by default when the search is opened.
- 0.0.93 Settings "Ignore ports by description": keywords one per line (e.g. LINK IN, LINK <<); MACs on ports whose description contains one are not collected and are deleted from the plugin DB with their history on every synchronization.
- 0.0.94 "Ignore ports by description" is fool-proof: spaces / invisible characters at the ends removed, lines with only spaces, shorter than 3 characters or without a letter/digit are not used; Settings show which keywords are used and which are ignored.
- 0.0.95 A bad line in "Ignore ports by description" (only spaces, < 3 characters, no letter/digit) is NOT saved: red message with the wrong lines, the typed text stays in the field.
- 0.0.96 Search: "Reset (defaults)" button (clears all criteria, new = today); quick "Online"/"Offline" clear "not seen for X days"; "nothing found" warns when Online + not seen for X days are combined and offers Reset.
- 0.0.97 Search period: third choice "all (online in that period)" = every MAC that was online at some moment of the chosen day(s), besides "new at the place" and "completely new MAC".
- 0.0.98 "NetBox name" field (predictive, ≠, * wildcard, also older names) in Search and in MAC time statistics (one MAC = opens directly, several = choose). Hidden when NetBox is not configured.
- 0.0.99 Search: "NetBox name" smaller, right next to "NetBox"; the rest of the form as before.
- 0.0.100 MAC time statistics by NetBox name: always the full list of the object's MACs, each marked "has data" (link) or "no data" (grey, not clickable).
- 0.0.101 Statistics: rankings for the chosen period (Top 10/20/50/100, filters apply): biggest movers (all or switch ⇄ switch only), never off, most switched off/on, most / least online %, most VLANs per MAC, busiest ports, busiest switches, gone; "ignore outages shorter than X min". Fixed: English translation file had a syntax error since 0.0.79.
- 0.0.102 NetBox quick check after an FDB change (Settings → NetBox: interval off/1/2/5/10/15 min, triggers: switch move, port move, VLAN change, port name, switch name): NetBox objects of the changed MAC (only those in NetBox, by ID, GET only) are re-read until the next full NetBox refresh; status in Settings. NetBox renames shown in the MAC header (before → now, when), on the dial (◆ at the hour + list) and in the hour detail.
- 0.0.103 Circular view: places listed in the order they happened (with the time the MAC appeared there), port renames shown under the place and in the day list on the dial.
- 0.0.104 Circular view: places as a time-ordered tree (switch → port + description → VLAN) with ▲ switch / port moves, + VLAN changes and ✎ port description changes; double pie (inner ring switches, outer ring VLANs in shades of their switch), click a slice = highlight in the tree.
- 0.0.105 Under the dial only NetBox changes (port description changes stay in the place tree).
- 0.0.106 NetBox quick check can also search BY MAC (MACs not in NetBox yet, incl. completely new MACs) with excluded VLANs (e.g. hotspot); only objects really containing the MAC are taken; found ones continue by ID. MAC page shows the NetBox state (refresh running / watched / up to date, last check, index time, next refresh). NetBox changes under the dial on one line.
- 0.0.107 Settings: "Also search by MAC" is a checkbox; "also completely new MACs" and "except VLANs" are under it and active only when it is ticked.
- 0.0.108 VLAN list fields (everywhere): the dropdown arrow on a filled field ("422") offers the next VLAN ("422, …"); VLANs already in the list are not offered again.
- 0.0.109 New tab "NetBox watch" (only with NetBox): objects checked by ID and MACs searched by MAC in the background, with reason, since, last check and result (no change / changed / gone / found / not found), log of the last checks; page refreshes by itself.
- 0.0.110 NetBox quick check: "Watch until" (next full NetBox refresh / 1, 4, 8, 24 h after the change / end of the day); a new change of the same MAC extends it; the NetBox watch tab shows "watched until".
- 0.0.111 "Watch until": number of cycles (cycles × interval) with live info and warnings (past midnight / shorter than 1 h); all choices end at midnight at the latest. NetBox watch tab: per-MAC log of every check by day (calendar, ◀ ▶), kept 30 days.
- 0.0.112 NetBox watch tab: ⚙ per watched MAC – own interval (1–60 min) and own end (cycles, hours, end of day, 24 h, stop), at most 24 h; shown in the "Settings" column; a new FDB change does not overwrite individual settings.
- 0.0.113 New tab "Installation ports": mark switch ports (e.g. where PCs are set up); every completely new MAC there (serviced PCs not counted) must show up elsewhere in the network (also via a sibling MAC of the same NetBox object, e.g. notebook Wi-Fi) and be in NetBox within the deadline (one for all ports). States: deployed without NetBox / deadline passed / waiting / done; red count next to the tab. Unmarking only closes the period, nothing is deleted (watched now / previously watched). Port cards with 30-day chart, detail by day / week / month / from–to, daily chart, life cycle per MAC, PDF audit download (dompdf).
- 0.0.114 Installation ports: pick a switch → all its ports are listed (port, description, MAC count, already watched) with a filter → tick the ports to watch (several at once). Fixed: picking a port by its description did not find it.
- 0.0.115 NetBox quick check split into KNOWN MACs (in NetBox, by ID; light: interval + until the next full NetBox refresh or N full refresh cycles) and UNKNOWN MACs (search by MAC; own interval, until, cycles, new MACs, excluded VLANs). "Cycles" = full NetBox refresh cycles, computed when watching starts (a later refresh interval change does not affect MACs already watched); never past midnight.
- 0.0.116 Fixed: NetBox quick check was started by old, stale LibreNMS FDB rows (MAC offline, "moved" long ago). Now only real changes start it: the MAC is online and the new place is fresh (since the previous synchronization).
- 0.0.117 After the update the watch list cleans itself: watches started by stale FDB rows are removed automatically (individually set ones are kept).
- 0.0.118 Quick check log: "changed" shows what changed (name, tenant, site, status and all other attributes, e.g. "Site: A → B"); after the update the log drops "no change" / "not found" rows of watches started by stale FDB rows and fills in the changes of older "changed" rows.
- 0.0.119 A move starts the quick check only if the MAC really came ONLINE at the new place (timeline), not because of an old LibreNMS row with a recent date; after the update the watch list and the log are cleaned again by this rule (hand-set watches and real changes stay).
- 0.0.120 NetBox history keeps only REAL changes: the name, the field with the MAC and the fields chosen in the settings; everything else (e.g. a date a script writes into the tenant every day, counters) is refreshed in place without a new state. After the update the history is merged (states differing only in other fields) and "changed" in the quick check log is recomputed.
- 0.0.121 Installation ports: a case is also a KNOWN MAC that is not in NetBox (serviced PC without a NetBox record), with the reason (new MAC / known MAC not in NetBox) and what NetBox knew before (deleted / MAC removed, date) or "never in NetBox"; serviced PCs that are in NetBox are listed separately ("Serviced PCs", not counted, also in the PDF); NetBox check of open cases every 5–60 min or only with the full refresh (default 15 min), last check shown. NetBox watch tab: header shows known / unknown MAC settings separately.
- 0.0.122 Installation ports: choose for "PC in for repair" (known MAC in NetBox) and for "known MAC not in NetBox": case (counted in the audit, reason shown) or information only (list below the cases, also in the PDF); "Serviced PCs" renamed to "PC in for repair"; the own NetBox check interval of the tab removed (the global quick check does it).
- 0.0.123 Fixed: search by MAC did not find a MAC in NetBox custom fields (the case-insensitive "__ie" filter is not supported there by every NetBox) – now exact match with every usual way of writing the MAC (AA:BB…, aa:bb…, AA-BB…, aabb.ccdd…, plain); NetBox errors of the search are shown in the quick check log instead of a silent "not found".
- 0.0.124 Installation ports: clearer settings panel – explanation of what is watched, each option with a heading and a description of both choices ("watch" / "only record" instead of "case" / "information"), reason "not in NetBox when it arrived".
- 0.0.125 Installation ports: options as two buttons (watch / only record) with the description of the chosen one only, duplicate help text removed; if the NetBox record of a case disappears later (tenant deleted / MAC removed), step ③ goes back to "not in NetBox" with "before in NetBox: … (deleted date)" and the case becomes a problem again (cases of the last 90 days, checked with every synchronization).
- 0.0.126 Installation ports: layout fixed – "Add a port to watch" (switch + its port list) at the top left, "Watching settings" at the top right, both aligned to the top.
- 0.0.127 Installation ports: settings compacted to three rows (deadline, PC in for repair, known MAC not in NetBox) next to the port picker – no empty half page.
- 0.0.128 Circular view: the place tree is one time axis from top to bottom – places, ▲ switch / port moves, + VLAN changes, ✎ port description changes and ◆ NetBox changes in the order they happened.
- 0.0.129 Fixed: a place where the MAC was seen at a single FDB read (0 s online, e.g. a VLAN between two reads every 10 min) disappeared from the place tree and the move was shown later; it is shown now ("seen at a single FDB read at 14:14").
- 0.0.130 Place tree: when the MAC moved on without going offline (the next place started within "offline after" by the LibreNMS FDB times), the old place counts until the new one started – e.g. VLAN 1171 seen at 14:14, VLAN 1175 at 14:24 = "14:14–14:24 ~10 min" instead of "< 1 min".
- 0.0.131 NetBox search by MAC fixed everywhere: the live check (circle ⟳ "online from NetBox") now searches by MAC too (a new tenant with the MAC in a custom field was "not found" until the full refresh); the search covers every field whose name matches the MAC field setting on each configured endpoint (e.g. TenantMAC2 / TenantMAC3 used for the first time), not only fields where a MAC was found before.
- 0.0.132 Rankings: Top 20/50/100 buttons no longer fall back to Top 10 (a duplicate hidden field won). Circular view tree: the port name links to the port page in LibreNMS (new window).
- 0.0.133 Installation ports page: cards show serviced / not-in-NetBox counts and a LibreNMS port link, 30-day totals bar, tooltips on the mini graph, filters by status/reason, red cases first, service list as a tree (by previous place), copy buttons, "Stop" button with text.
- 0.0.134 LibreNMS port links use the proper URL (device=ID/tab=port/port=ID) in the circular tree and installation ports; installation port cards tidied (status chips in one row, servis chips in their own row).
- 0.0.135 Search, mode "completely new MAC": one row per MAC (its very first place); later places of the same MAC in the period (e.g. another VLAN on the same port) are no longer listed again.
- 0.0.136 Circular view tree, VLAN labels on a port: "→ VLAN changed" when the only VLAN was replaced, "+ VLAN added" when another VLAN came while the previous one still ran, "↺ VLAN back" when the VLAN had already been on that port.
- 0.0.137 Circular view tree: a VLAN that was already on the port before the shown day/period gets no "VLAN added" label (it only starts at 00:00 because the view is cut there).
- 0.0.138 Circular view: a single day without any change (no new place, VLAN, move, port rename or NetBox change that day) shows no place tree; days with a change and the whole period show it as before.
- 0.0.139 Circular view: on a day without change the tree is replaced by "Last change: date time · what" - clicking it jumps to that day.
- 0.0.140 Circular view tree: port changes are labelled properly - "port description: old → new" and "port name: old → new" (before only the new value with the label "port renamed").
- 0.0.141 Circular view: "Last change" and the empty-day rule only count port changes (new place, VLAN, port description/name); NetBox changes no longer count (they are shown above the chart).
- 0.0.142 Circular view, click on an hour: every online piece shows where the MAC was detected (switch · port · VLAN); several places in the hour (another switch, concurrent VLANs) are listed under each other with their times.
- 0.0.143 Circular view, click on an hour: pieces grouped by switch - heading "switch · port" with its online/offline pieces and VLANs in a frame; several switches/ports under each other separated by "moved to switch/port".
- 0.0.144 Hour detail: each switch is one closed frame (2 px line, rounded corners, header strip with "switch · port", pieces in aligned columns inside).
- 0.0.145 Circular view: refresh button reloads just that block without F5 and keeps the chosen day and hour.
- 0.0.146 Installation ports: cards in 2 columns with chips that no longer overflow; PC in service is one frame per PC (in service → back on the network / not on the network yet).
- 0.0.147 Circular view: the hour that is not over yet (today) is split into four 15-minute quarters (past coloured, running dotted, future grey).
- 0.0.148 Circular view: the running hour is split into four rings (15 min each, inner = :00) instead of thin slices.
- 0.0.149 Installation audit PDF: button only for a chosen port; PDF list of PCs in service has a "Now" column (back on the network / not yet).
- 0.0.150 Installation ports: a move between marked (setup) ports is no deployment ("elsewhere" ignores marked ports, shown as "moved to another setup port"); setup > normal port > setup again = PC in service.
- 0.0.151 Installation ports: "moved to another setup port" lists the target ports as links (opens that port in the plugin + LibreNMS port icon) with times; one case per MAC when it shows up on two marked ports at once (duplicates cleaned up).
- 0.0.152 Installation ports: a port card lists MACs that arrived from another setup port (with a link back); fixed stray "@else" text in the "where it is now" cell.
- 0.0.153 A day that has not come yet cannot be chosen anywhere (dates are clamped to today, date pickers have max, ▶ is disabled); a port card always shows the "moves from other setup ports" section.
- 0.0.154 Installation ports: cards show chips "⇄ N came from another setup port" / "went to another setup port" (last 30 days, tooltip lists MAC and ports).
- 0.0.155 Installation ports: day picker above the cards (default today); a port with completely new MACs on that day gets a red border and a red "NEW: N MAC" chip, plus a "NEW: N MAC" total next to the picker.
- 0.0.156 Settings: hotspot VLAN cleanup (preview first, then delete after typing the first VLAN): removes old records of MACs that were only ever on the chosen VLANs; MACs seen elsewhere, in installation cases or watched in NetBox are never touched; plugin DB only.
- 0.0.157 Hotspot cleanup preview: shows how many hotspot-only MACs disappear completely (before it wrongly showed all hotspot-only MACs).
- 0.0.158 Hotspot cleanup: the Delete button only asks "Really delete?" (no VLAN number to type).
- 0.0.159 Circular view: coming back online on the same switch + port + VLAN as the last place before the day is no change (no tree, "Last change" link instead).
- 0.0.160 New tab "SOHO detection": ports with link up but no MAC (chosen speeds, since when), ports where several MACs were online at once (from stored history), MultiPort ports (keyword in the port description) with NEW MACs; ports can be marked "in order"; red number next to the tab. LibreNMS is only read.
- 0.0.161 SOHO tab: "do not watch ports with description" (several words, e.g. Wi-Fi), summary tiles (click filters: only MultiPort, only warnings), MAC addresses hidden behind an expand arrow.
- 0.0.162 SOHO tab: removed the "in order" button and the hiding of ports (ports are always reported).
- 0.0.163 SOHO tab: "link up, no MAC" now reads the FDB of LibreNMS itself (the plugin skips own MACs of switches / routers and ignored ports, so a port with a MAC could wrongly look empty).
- 0.0.164 SOHO tab: a port counts as having a MAC when LibreNMS has any FDB row on it (updated_at of unchanged rows is not refreshed, so the 20-minute age test wrongly flagged static MACs).
- 0.0.165 Reverts 0.0.164 (LibreNMS keeps vanished FDB rows as history and refreshes updated_at as last-seen, so the age test of 0.0.163 is the right one).
- 0.0.166 SOHO tab: a port has an active MAC when LibreNMS saw one within 2x "offline after" (a late FDB poll no longer makes an active MAC look missing).
- 0.0.167 SOHO tab: new setting "do not watch switches named ..." (e.g. AGG); the detection settings are laid out side by side.
- 0.0.168 SOHO tab: port links open the FDB view of the port directly (?view=fdb).
- 0.0.169 SOHO tab: setting "Installation ports" yes/no - ports marked as installation ports are not checked in the SOHO tab (default no).
- 0.0.170 SOHO tab: "Re-check" button in each list window - reads only the ports of that window from LibreNMS again (name, description, link, MAC) and recalculates it at once; "several MACs" list uses the current port name / description from LibreNMS.
- 0.0.171 NetBox: where a MAC has no NetBox object, a small clock next to "—" (and the tooltip of the live-lookup icon) shows when NetBox was read last and when it is read next.
- 0.0.172 NetBox tooltip: also says whether this MAC is searched by MAC, when next and until when.
- 0.0.173 NetBox settings, unknown MACs: two clear steps (quick search for 2 / 4 / 8 h or to the end of day, every 1-60 min incl. 20 and 25; then the normal NetBox refresh) with a small time bar.
- 0.0.174 Fixes: MultiPort no longer reports a known MAC as NEW when it appears in another VLAN; "watched since" survives a temporary filter; NetBox watch tab shows the unknown-MAC global interval and offers 20 / 25 min; "not searched separately" only for MACs without a NetBox object.
