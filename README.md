# AssetMatch for GLPI

AssetMatch reconciles the assets of GLPI: who really uses which computer,
phone, SIM card and line, in which location, and whether GLPI says the same.
Each gap becomes an anomaly with its reason and its solution, corrected in
one click after a confirmation.

- **Dashboard**: assets checked, share of complete assets (user, location and
  serial number consistent, no anomaly), open anomalies by severity,
  equipment to recover, silent assets, warranties ending; evolution over 30
  days, 6 or 12 months; distribution by rule, location and age; comparison
  of the entities.
- **People**: for each person, the computers, phones, SIM cards and lines
  assigned to them and those where the inventory agent sees them logged on,
  with their anomalies.
- **Assets**: the assigned user next to the user seen by the agent, the
  location, the status, the last inventory and the inventory agent (GLPI
  Agent or FusionInventory, with its version).
- **Anomalies**: 20 rules (real user different from the assigned one, asset
  without a user, equipment of a person who left, location different from
  the user's, SIM card without a line, line without a SIM card, line and
  phone in the names of two people, SIM card in no device, silent asset,
  several assets of the same type, same serial number on several forms,
  name not following the naming rule, accounts closed with equipment still
  assigned, device in the MDM missing in GLPI, phone missing in the MDM,
  inventory agent out of date, session on a generic account, asset without
  a status, location different from its network, location created twice).
  Each one can be corrected (GLPI rights checked, history of the item kept),
  ignored while the situation stays the same, set as an exception for good,
  or turned into a ticket; one by one or on a selection.
- **Reconciliation proposals**: for an asset in use without a user, or
  still in the name of a person who left, the person who most probably has
  it, from the clues found in GLPI (session seen by the agent, by login or
  by name, accounts of AccessLife, person seen most often over 30 days,
  MDM, name of the asset, history, location), with a level of confidence,
  old or contradicting clues shown; accepted or turned down one by one or
  on a selection; locations to set for the assets without one (from the
  network of their address or their user); statuses to set; optional
  automatic acceptance of the safe proposals, by entity.
- **Quality of the data** on the dashboard (user, location, serial number,
  status, recent inventory, agent up to date), each line opening the list.
- **Shared accounts** (ANIMATION, ATELIER, Accueil...) marked in one click,
  left out of the proposals and of the rule on several assets.
- **CSV export** of the assets, the anomalies and the proposals.
- **Monthly report** (PDF) by entity: quality of the data, evolution over
  six months, anomalies, proposals; downloaded from the dashboard or sent by
  e-mail on the 1st of each month.
- **Networks of the locations**: address ranges tied to a location, typed
  in the configuration or read from the Addressing plugin.
- **MDM**: Samsung Knox Manage (Open API, read only), Microsoft Intune
  (through a Microsoft 365 connection of AccessLife, read only) or a CSV
  exported from any MDM; devices matched with the phones (IMEI or serial
  number) and computers (serial number) of GLPI, phone form created in one
  click.
- **Naming rules** by type, with variables (`{LASTNAME}`, `PC-{LASTNAME}-{N}`…),
  rename in one click.
- **Handover and return forms** (PDF) to sign, with the logo, texts and
  signatures of each entity, kept in the documents of the user.
- **Equipment to recover**: checklist of the people who left, printable.
- **Links with the other plugins** (AccessLife, Annuaire, PlaceMap,
  DeskPolicy, reservations, Addressing), read only, each one optional.
- **Follow-up**: journal of the actions with the values before and after,
  closed anomalies, exceptions.
- **In the forms of GLPI**: tab **Reconciliation** on the users, computers,
  phones and lines.
- **Settings by entity**: rules on or off, severities, thresholds, statuses
  of GLPI (in use, shared, to recover, silent, without a status), inventory
  agents and generic Windows accounts, networks of the locations, e-mail
  of the alerts and of the monthly report, automatic acceptance; an
  entity without its own settings follows its parent.
- **Analysis** every night (automatic action) or on demand; counters kept
  each day for the graphs, sessions kept 120 days.
- **Accesses by person**, guide in the configuration, interface and guide in
  French, English, Spanish and German.

## Licence

The plugin works with a licence key, typed in Configuration > Licence of the
plugin and checked with the licence server of PharWeb (at once, then once a
day). Without a valid key the plugin does not work: only the page of the
licence opens. An expired licence keeps working. Details:
[docs/en/usage.md](docs/en/usage.md).

## Requirements

- GLPI 11.0 or 12.0
- PHP 8.2 or later

## Install

1. Put the folder in `plugins/assetmatch` of GLPI.
2. Setup > Plugins: install, then enable **AssetMatch**.
3. Configuration > Licence of the plugin (Setup > Plugins): type the key.
4. Assets > Asset reconciliation: run the first analysis from the dashboard.

## Licence of the code

GPL-3.0-or-later. Author: [PharWeb](https://www.pharweb.fr/).
