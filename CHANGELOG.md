# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).
A short public summary of each version, in French and English, is kept in
`whatsnew.yml` and shown on www.pharweb.fr.

## [Unreleased]

## [0.11.1]

### Fixed

- GLPI 12: the HTTP calls (check of the licence key and calls to outside
  services) used Toolbox::callCurl(), removed in GLPI 12. They now go
  through Glpi\Toolbox\HttpClient under GLPI 12 and stay on
  Toolbox::callCurl() under GLPI 11 (src/Compat/Curl.php), with the same
  results and the proxy of GLPI.

## [0.11.0]

### Added

- Rule "Two inventory agents on the computer": FusionInventory Agent and GLPI
  Agent both in the list of the programs. GLPI keeps one agent per form: each
  inventory of one removes the other, and the tasks of GLPI Inventory waiting
  for the removed one are cancelled.
- Rule "Agent without deployment": a GLPI Agent, inventoried recently, that
  says it has no deployment module (field use_module_package_deployment of
  the agent, copied by GLPI at each contact): no package can reach it.
- Rule "Agent named after another computer" (off by default): the name of the
  agent, set at its installation (NAME-YYYY-MM-DD-hh-mm-ss), starts with
  another name than the one of the form. It does not make an asset
  incomplete.
- A rule of the catalogue can now be off by default.

## [0.10.2]

### Added

- Configuration › Statuses: "Statuses of the loan assets". A loan asset moves:
  its network does not give its location, and the check "Location different
  from the one of its network" no longer applies to it. A reservable asset is
  handled as a loan asset.
- Locations to set: shared assets (room, reception desk, technical computer)
  get a proposal too; a loan asset gets its lending location, the location
  named in its name ("PC-Loan-Lyon2" -> "Lyon").

## [0.10.1]

### Fixed

- Export (CSV) of the statuses to set: the "Why" column gives "Out of service,
  no inventory for N years" for the scrap proposals, as on the page.

## [0.10.0]

### Added

- Statuses to set: a "status of the assets out of the inventory" (scrap, for
  instance) is proposed for an asset already out of service that has sent no
  inventory for a chosen number of years (3 by default). Configuration ›
  Statuses; no status chosen = no proposal (default).

## [0.9.1]

### Fixed

- Anomalies, sorting screen: "Correct the N" (all at once) only for the rules
  whose correction is a status (silent asset, asset without status, out of
  service but inventoried). The other rules show "Handle", to decide row by
  row (a departed person, a location).

## [0.9.0]

### Changed

- Anomalies: without a filter, the page starts with a sorting screen, one card
  per rule (count, new these last 7 days, severity colour) with a single main
  action: "Correct the N" when every anomaly has an automatic correction (with
  a confirmation), "Handle" when only some have one, "See" otherwise.
- Anomalies: one visible action per row ("Correct"); ignore, exception and
  ticket are in a "more" menu. Rows are shorter: the rule is not repeated when
  a rule is chosen, the severity is a colour bar.
- After an action, the message says where to check it (Follow-up › Actions).

### Added

- Anomalies: line "last 7 days" (anomalies settled, actions taken, new
  anomalies) and a "New" switch (anomalies found these last 7 days).

## [0.8.1]

### Fixed

- Follow-up › To recover: "Used by X" no longer names a technician (accounts
  of the technicians of the configuration), as for the proposals.

## [0.8.0]

### Added

- New rule "Out of service but inventoried" (medium): status not in service
  (inactive, in stock...) but an inventory within the delay of the silent
  assets; correction: back to the status of the assets without a status,
  else the first status in service.
- Configuration: "Accounts of the technicians" (GLPI logins never used as a
  clue for the proposals) and option "An assigned asset has the location of
  its user" (people who move between sites: no network location for an
  assigned asset, no anomaly "Location different from its network").
- Follow-up › To recover: last inventory of each asset, and "Used by X: to
  give to this person rather than to get back".

### Changed

- Anomalies: with a rule chosen, its explanation and correction are shown
  once above the list instead of on every row.
- Locations to set: the user of the asset is shown, marked when they left.
- Assets "With anomalies": switch back to the view by anomaly.

## [0.7.0]

### Added

- Windows 11 from the processor, after the lists published by Microsoft
  (Intel Core 8th generation and later, Core Ultra, Pentium Gold/Silver and
  recent Celeron; AMD Ryzen 2000 desktop and later, apart from the Ryzen
  2000 with graphics): shown on "Windows out of support", on the dashboard
  (can go to Windows 11 / to replace / to check) and as filters of the
  assets. The TPM 2.0 is not in the inventory.
- "Computer to renew": new reason "processor not accepted by Windows 11"
  (option of the configuration, on by default).
- Export "Renewal plan (CSV)": computers to renew or with a Windows out of
  support, with age, memory, system, processor, entity, location, user.
- Anomalies: view "By asset" (one line per asset, all its anomalies, most
  severe first); the list of the assets shows the anomalies of each asset.
- Dashboard: card "Inventory agents to update", by family, with a link to
  DeskPolicy when it is installed.

### Changed

- "Windows out of support" and "Computer to renew" no longer make an asset
  incomplete: they are about its age, not its data.

## [0.6.0]

### Added

- New rule "Windows out of support" (medium): computers running Windows 7,
  8.1, or Windows 10 after its end of support on 14 October 2025 (dates
  given by Microsoft). The version comes from the name of the system, else
  its version, else its kernel (10.0.22000 and later: Windows 11). Windows 10
  under Extended Security Updates is not shown until the end date set in the
  configuration. Windows Server, macOS and Linux are not judged.
- New rule "Computer to renew" (low): older than the age set (6 years by
  default) or with less memory than the minimum set (8 GB by default).
- Configuration: new card "Life cycle of the computers" (end of the
  Extended Security Updates, age, minimum memory).
- Dashboard: card "Life cycle of the computers", with the computers to
  renew by location; the card of the complete assets says what is missing
  the most.
- Assets: filters "Windows out of support" and "Computer to renew".
- Anomalies: the action on a selection can apply to every anomaly of the
  filter (2,000 at most at once), not only those of the page.

### Changed

- The filters of the lists (assets, anomalies, people, proposals) apply as
  soon as a choice changes, and half a second after the last key in the
  search field, without reloading the page. The Filter button stays only
  without JavaScript.
- Assets: the list of locations has a search box; two locations with the
  same name show their entity.
- Warranties ending: "—" and "Not written in GLPI" when no asset has a
  warranty in GLPI, instead of 0.
- People: on a shared account, the button to undo it is a small icon.
- Age of the assets: whole years from the date, as for the computers to
  renew.

## [0.5.1]

### Added

- Link with the Addressing plugin (Configuration > Integrations): its
  address ranges are read as networks of the locations, in addition to
  those of the configuration. The location is the one of the range, or else
  the location of GLPI with the name of the range (seen from the entity of
  the range). The configuration lists the ranges read, and those without a
  location found.
- New rule "Location created twice" (low): locations of GLPI with the same
  full name, often in two entities, shown with their entity.

### Changed

- Two locations of GLPI with the same full name count as one place in the
  rules "Location different from the user's" and "Location different from
  its network", in the proposals of a location and on the page of a person.
- The networks of the locations only use the addresses of the assets
  inventoried recently (delay of the silent assets): an old address no
  longer gives a location.
- Networks of the locations: a range of addresses (from Addressing) is
  supported next to the CIDR notation; the smallest range wins.

## [0.5.0]

### Added

- Monthly report in PDF by entity (and its sub-entities): key figures,
  quality of the data, evolution over six months, open anomalies by check,
  most recent high anomalies, proposals. Button "PDF report" on the
  dashboard; automatic action "Monthly report of the assets" (daily, sends
  on the 1st of the month to the addresses set in the configuration, once
  per month, a sub-entity keeping the addresses of its parent left out).
- Networks of the locations (configuration): address ranges tied to a
  location, the most precise one wins. Proposals of a location from the
  network of the address of the asset (glpi_ipaddresses, else the last
  address of the agent), and new rule "Location different from its network"
  (low, correction "Give the asset the location of its network").
- History of the sessions (table glpi_plugin_assetmatch_sessions, one line
  per asset, account and day, kept 120 days): new clue "Person seen most
  often over 30 days" (50 from 10 days, 30 from 3 days).
- AccessLife: the accounts of AccessLife (login, e-mail) are a clue of the
  proposals ("Session on an account of the person", 60).
- Microsoft Intune as an MDM, read through a Microsoft 365 connection of
  AccessLife (permission DeviceManagementManagedDevices.Read.All); computers
  matched by serial number, the user of the MDM is a clue for the computers
  too (55).
- Tab "Statuses to set" in the proposals: status of the assets without a
  status for the assets inventoried recently, status of the silent assets
  for those silent for more than a year; turned down statuses kept.
- Automatic acceptance of the proposals, by entity (off by default): users
  with a high confidence, without an old clue nor another person close;
  locations when the network and the user do not disagree. Done by the
  nightly analysis, journal "Proposal accepted automatically", summary to
  the address of the alerts.
- CSV export of the statuses to set; source, address and location of the
  user in the export of the locations.

### Changed

- The proposals of a location also cover the assets whose user has no
  location, when their network is known.
- The rule "Device in the MDM, missing in GLPI" leaves out the computers
  read from Intune (they are matched with the computers of GLPI, not
  created as phones).

## [0.4.1]

### Added

- Proposals of a location (tab "Locations to set"): assets without a
  location whose user has one.
- When accepting a proposal of a person, switch "Also give the asset the
  location of the person"; after an acceptance, link to the handover form.
- Shared accounts: "Mark as shared" on the People page and the page of a
  person, filters "Shared accounts" and "Probably shared accounts" (no first
  name, generic name, name of an entity). Kept in glpi_configs
  (plugin:assetmatch, shared_users). Left out of the proposals and of the
  rule "Several assets of the same type".
- Dashboard: card "Quality of the data" (user, location, usable serial
  number, status, recent inventory, agent up to date), each line opening the
  list; tiles, locations and entities open the filtered list.
- Assets: filters entity, location (with "without a location"), status
  (with "without a status"), complete, without a location, without a usable
  serial number, agent out of date; sorting by column.
- People: sorting by column, entity column.
- Page of a person: proposals that give them an asset, inventory agent of
  the computers.
- CSV export of the assets, the anomalies and the proposals, with the
  filters in use.

### Changed

- Proposals: accounts whose last name is the name of an entity are no
  longer proposed; an asset named exactly after the last name counts 40
  points (30 when the name only contains it); a clue from an inventory older
  than the threshold of silent assets caps the confidence at medium (badge
  "Old clue"); a clue pointing to another person makes it low and is shown
  ("Contradicting clue").
- Table glpi_plugin_assetmatch_rejections: column `kind` (user or location).

## [0.4.0]

### Added

- Reconciliation proposals (new page Proposals): for each asset in use
  without a user, or still in the name of a person who left, the person who
  most probably has it, scored from clues (session seen by the agent by
  login, e-mail or name; user in the MDM; last name in the name of the
  asset; former user in the history; same location; no other asset of the
  type), with a level of confidence and a close second guess shown.
  Accepting assigns the asset (GLPI rights checked, history kept) and closes
  its anomalies on the user; a proposal turned down is not made again
  (new table glpi_plugin_assetmatch_rejections). Both written in the journal.
- Rule "Inventory agent out of date": FusionInventory (setting, on by
  default) or GLPI Agent older than a minimum version.
- Rule "Session on a generic account" (Utilisateur, Admin...; list set by
  entity).
- Rule "Asset without a status", with a correction that sets the status
  chosen for these assets.
- Inventory agent (family and version) on the Assets page and on the tab of
  the assets; filters FusionInventory, generic session, without a status.
- Dashboard: reminder while the statuses in use are not chosen; count of the
  proposals; by entity, anomalies on assets and on people apart.

### Changed

- The session seen by the agent is also matched by the name of the person
  ("First Last@COMPUTER", "F.Last@COMPUTER"), without accents, only when a
  single active person has this name.
- "(Without a status)" can be chosen in the statuses in use and shared.

## [0.3.0]

### Added

- MDM connections (Configuration > MDM): Samsung Knox Manage read by its
  Open API (OAuth 2.0 client credentials, list of the devices; region or
  own https address; password kept encrypted with the key of GLPI; test
  showing the fields sent by the server), or a CSV file exported from any
  MDM (columns found by their names). Knox read every night before the
  analysis, or on demand.
- Devices matched with the phones of GLPI by IMEI or serial number; the user
  of the MDM counts as the user seen on the phone.
- Rules "Device in the MDM, missing in GLPI" (correction: create the phone
  form) and "Phone of GLPI missing in the MDM"; badge MDM on the phones.

## [0.2.0]

### Added

- Handover and return forms (PDF) of the equipment of a person: items ticked
  one by one, date, remarks, signatures; logo, name, address, colour, titles,
  texts and footer set by entity (Configuration > Handover forms, with a
  preview); the PDF can be kept in the documents of the user, and a return
  can remove the user of the items given back.
- Naming rules by type of asset, written with variables ({LASTNAME},
  {Firstname}, {F}, {LOGIN}, {LOCATION}, {N}, {*}, French aliases {NOM}...):
  rule "Name not following the naming rule", rename in one click when the
  expected name is a single one and free.
- Equipment to recover (Follow-up): people who left or whose accounts are
  all closed, with what is still in their name; "Recovered" removes the user
  and sets the status chosen; printable checklist.
- Links with the other plugins, read only and each optional
  (Configuration > Integrations): accounts of the person (AccessLife) and
  rule "Accounts closed, equipment still assigned"; services (Annuaire);
  place on the plan (PlaceMap); compliance of the computers (DeskPolicy).
- Assets open to reservations (GLPI, ResaPlanner) are treated as shared.

## [0.1.0]

### Added

- Reconciliation of the computers, phones, SIM cards and lines of GLPI with
  the people and the locations: analysis every night (automatic action) or
  from the dashboard.
- 11 rules: real user different from the assigned one (under watch for a
  threshold), asset in use without a user, equipment of a person who left,
  location different from the user's, SIM card without a line, line without
  a SIM card, line and phone in the names of two people, SIM card with a
  line but in no device, silent asset, several assets of the same type, same
  serial number on several forms.
- Actions on the anomalies: correction in GLPI after a confirmation, ignore
  while the situation stays the same, exception for good, ticket on demand;
  one by one or on a selection. Journal of the actions.
- Pages: dashboard (tiles, evolution, distributions, entities), people,
  assets, anomalies, follow-up; tab Reconciliation on the users, computers,
  phones and lines.
- Settings by entity with inheritance; e-mail of the new high anomalies.
- Right of the plugin on the profiles, accesses by person, licence key,
  guide in the configuration; French, English, Spanish and German.
