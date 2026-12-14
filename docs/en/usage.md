# Asset reconciliation

AssetMatch compares what GLPI says about each asset (assigned user, location, status) with what the inventory agent really sees (person logged on, last inventory), and links SIM cards, lines and people. Each gap becomes an anomaly, with its reason and the solution offered.

The plugin changes nothing in GLPI without a click from an administrator and a confirmation.

## The pages

| Page | What it shows |
| --- | --- |
| Dashboard | Assets checked, share of complete assets, open anomalies by severity, equipment to recover, silent assets, warranties ending within 90 days; evolution over 30 days, 6 months or 12 months; distribution by rule, location and age; quality of the data (share of the assets with a user, a location, a usable serial number, a status, a recent inventory, an agent up to date, each line opening the list of the assets concerned); by entity, the anomalies on assets and those on people. The tiles, the locations and the entities open the filtered list in one click. A banner reminds you to choose the statuses of the assets in use until it is done, another one shows the reconciliation proposals to check. The button “PDF report” downloads the report of the assets of the active entities. |
| People | For each person: computers, phones, SIM cards, lines and anomalies. The page of a person separates the assets **assigned** to them from those where the agent sees them **logged on**. |
| Assets | All the computers and phones with the assigned user, the user seen by the agent, the location, the status, the last inventory and the inventory agent (GLPI Agent or FusionInventory, with its version). Filters: anomalies (without a user, used by someone else, silent, generic session), quality of the data (complete, without a location, without a usable serial number, without a status, agent out of date, FusionInventory), entity, location, status. Sorting by column. |
| Anomalies | List with filters (state, rule, severity, type) and the actions. |
| Proposals | Three tabs: users to assign (assets without a user or in the name of a person who left, with the person who most probably has them and the clues found), locations to set (assets without a location, from the network of their address or the location of their user) and statuses to set (assets without a status inventoried recently, assets silent for more than a year). To accept or turn down. |
| Follow-up | Journal of the actions (who, when, before and after), corrected or resolved anomalies, exceptions. |
| Configuration | Rules and thresholds by entity, accesses by person, this guide, licence. |

A **Reconciliation** tab is also added on the forms of the users, computers, phones and lines.

## The analysis

The automatic action “Analysis of the assets (reconciliation)” runs every night, between 1 am and 6 am. It can also be run from the dashboard (“Run the analysis now”). Each analysis keeps the counters of the day: the graphs fill in day after day.

The user seen by the agent comes from the “Contact” field sent by the inventory (`login`, `DOMAIN\login`, `login@domain` or an e-mail address), matched with the login or the e-mail address of a GLPI user. A session in the name of the person (`First Last@COMPUTER`, `F.Last@COMPUTER`) is also matched by the first and last name, ignoring accents and case, only when a single active person has this name.

The date of the last inventory and of the last contact of the agent come from the native inventory of GLPI: computers inventoried by GLPI Agent as well as by FusionInventory are taken into account.

Each analysis also keeps, day by day, the Windows account seen on each asset (history of 120 days): the person seen most often over 30 days becomes a clue of the proposals, even when the session of the day is on another account. Where the automatic acceptance is on, the nightly analysis then accepts the safe proposals and runs again.

## The rules

| Rule | Checks | Default severity | Correction offered |
| --- | --- | --- | --- |
| Real user different from the assigned one | Computers, phones | Medium | Assign to the detected user |
| Asset in use without a user | Computers, phones | Medium | Assign to the detected user |
| Equipment of a person who left | Computers, phones, SIM cards, lines | High | Remove the assignment (status “to recover”) |
| Location different from the user’s | Computers, phones | Low | Give the asset the location of its user |
| SIM card without a line | SIM cards | Medium | — |
| Line without a SIM card | Lines | Medium | — |
| Line and phone in the names of two people | Lines | High | Give the line the user of the phone |
| SIM card with a line but in no device | SIM cards | Low | — |
| Silent asset | Computers, phones sent by the agent | Medium | Set the status chosen for silent assets |
| Several assets of the same type | People | Low | — |
| Same serial number on several forms | Computers, phones | High | — |
| Name not following the naming rule | Computers, phones | Low | Rename to the expected name |
| Accounts closed, equipment still assigned | People (with AccessLife) | High | — (recovery checklist) |
| Device in the MDM, missing in GLPI | MDM devices | Medium | Create the phone form |
| Phone of GLPI missing in the MDM | Phones (entities covered by an MDM) | Medium | — |
| Inventory agent out of date | Computers, phones in use | Low | — |
| Session on a generic account | Computers, phones in use | Low | — |
| Asset without a status | Computers, phones | Low | Set the status chosen for assets without a status |
| Location different from its network | Computers, phones in use (networks set) | Low | Give the asset the location of its network |
| Location created twice | Locations | Low | — (merge the locations in GLPI) |
| Windows out of support | Computers | Medium | — (upgrade to Windows 11 or replace) |
| Computer to renew | Computers | Low | — (plan the replacement) |
| Out of service but inventoried | Computers, phones | Medium | Put back in service |
| Two inventory agents on the computer | Computers in use | Medium | — (uninstall FusionInventory Agent) |
| Agent without deployment | Computers in use | Medium | — (install GLPI Agent again with the deployment) |
| Agent named after another computer (off by default) | Computers in use | Low | — |

“Real user different” stays **under watch** for the threshold set (30 days by default) before it opens: a loan of a few days raises nothing.

A person who “left” is a GLPI user disabled or deleted.

“Inventory agent out of date” shows the assets inventoried by FusionInventory, no longer maintained, or by a GLPI Agent older than the minimum version chosen. “Session on a generic account” shows a session on a shared Windows account (Utilisateur, Admin…): nobody can be identified as the user of the computer.

“Windows out of support” shows a computer running Windows 7, 8.1 or 10: Microsoft ended the support of Windows 7 on 14 January 2020, of Windows 8.1 on 10 January 2023 and of Windows 10 on 14 October 2025 (source: microsoft.com/windows/end-of-support). A Windows 10 under Extended Security Updates (ESU) is not shown until the end date written in the configuration. The version comes from the name of the system in the inventory, else its version, else its kernel (10.0.22000 and later: Windows 11). Windows Server, macOS and Linux are not judged. “Computer to renew” shows a computer older than the age chosen (6 years by default, from the purchase date, else the date in service, else the creation of the form) or with less memory than the minimum chosen (8 GB by default). The dashboard groups them by location to prepare the budget. For a Windows out of support, the processor tells whether it can go to Windows 11, from the lists published by Microsoft (learn.microsoft.com, “Windows 11 supported Intel / AMD processors”): Intel Core of the 8th generation and later, AMD Ryzen 2000 desktop and later (apart from the Ryzen 2000 with graphics). The TPM 2.0 is not in the inventory. A Windows computer whose processor is not accepted also counts as “to renew” (option of the configuration). These two rules do not make an asset incomplete: they are about its age, not its data. The button “Renewal plan (CSV)” exports these computers with the age, the memory, the system, the processor, the entity, the location and the user. “Out of service but inventoried” shows an asset whose status is not in service (inactive, in stock…) but which sent an inventory within the delay of the silent assets: it is in use and out of every check. The correction gives it the status of the assets without a status, else the first status in service. In the configuration, “Accounts of the technicians” lists the GLPI logins whose sessions (maintenance) are never used to propose a user, and “An assigned asset has the location of its user” is for people who move between sites: the network then only gives the location of the assets without a user. When a rule is chosen in Anomalies, its explanation is shown once above the list. In Follow-up › To recover, each asset shows its last inventory and, when another person who is there uses it, that it is to give to that person rather than to get back. The dashboard also groups the inventory agents to update, with a link to DeskPolicy when it is installed. In Anomalies, the view “By asset” shows one line per asset, with all its anomalies, the most severe first. “Two inventory agents on the computer” shows a computer whose list of programs holds both FusionInventory Agent and GLPI Agent: GLPI keeps one agent per form, each inventory of one removes the other and the tasks of GLPI Inventory waiting for the removed agent are cancelled. “Agent without deployment” shows a GLPI Agent, inventoried within the delay of the silent assets, that says it has no deployment module (GLPI copies this setting at each contact of the agent): no package of GLPI Inventory can reach it. “Agent named after another computer”, off by default, compares the name of the agent, set at its installation (NAME-YYYY-MM-DD-hh-mm-ss), with the name of the form: computer renamed, given to someone else or coming from a copied image. It does not make an asset incomplete.

## Actions on an anomaly

Without a filter, the Anomalies page starts with a sorting screen: one card per rule, with the number of open anomalies, those found these last 7 days, and a single button. “Correct the N” when all have an automatic correction that only changes a status (silent asset, without status, out of service but inventoried; a confirmation is asked), “Handle” for the other corrections (departed person, location…), to decide row by row, “See” when the rule has no correction. Above, one line sums up the last 7 days: anomalies settled, actions taken, new anomalies. The “New” switch keeps only the anomalies found these last 7 days. In the list, each row has a single visible button, “Correct”; the other actions are in the “⋯” menu.

- **Correct**: applies the correction in GLPI, after a confirmation. The GLPI rights of the person are checked and the change shows in the history of the item.
- **⋯ › Ignore**: the anomaly is set aside while the situation stays the same. If it changes (another user detected, another location), a new anomaly opens.
- **⋯ › Exception**: the rule no longer applies to this item, whatever the situation (shared computer, person allowed two phones). Exceptions are removed in Follow-up › Exceptions.
- **⋯ › Create a ticket**: creates a GLPI ticket with the reason and the solution, linked to the asset. No ticket is created automatically.

The check boxes correct, ignore or set as exceptions several anomalies at once. A reason is required to set aside. When the filter counts more anomalies than the page, the box “All the N anomalies of the filter” applies the action to all of them (2,000 at most at once). The filters of the lists apply as soon as a choice changes, and half a second after the last key in the search field.

An anomaly no longer found by the analysis becomes “Resolved”.

## Configuration

Settings are made **by entity** (one customer per entity). An entity without its own settings follows its nearest parent, then the default values. “Follow the parent again” removes the settings of the entity.

- **Rules**: each rule is turned on or off, and its severity is set.
- **Thresholds**: types of assets checked, delay before the “real user different” alert, delay before “silent asset”, number of computers and phones allowed per person, sub-locations counted as the same location.
- **Statuses of GLPI**: statuses of the assets in use (none: all), statuses of the shared assets (their user is not checked), status set on the equipment to recover, status set on the silent assets, status set on the assets without a status. Both lists offer “(Without a status)”: choose it with your statuses in use if the inventory creates forms without a status, otherwise these assets are left out of the checks.
- **Inventory agents and sessions**: FusionInventory counted as out of date (yes by default), minimum version of GLPI Agent (empty: all), generic Windows accounts (one per line).
- **Life cycle of the computers**: end date of the Extended Security Updates of Windows 10 (empty: no subscription), age from which a computer is to renew, minimum memory. 0: the criterion is not checked.
- **Alerts**: address that receives, after each analysis, the new anomalies of high severity. Empty: no e-mail.
- **Networks of the locations**: address ranges (`192.168.10.0/24`, or a single address) and the location of each. The most precise network wins. They are used by the proposals of a location and the rule “Location different from its network”. The address comes from the network cards of the inventory, or from the last address of the agent. With the Addressing plugin, its ranges are read too (Configuration › Integrations): the location is the one of the range, or else the location of GLPI with the name of the range; the list shows the ranges read and those without a location found. Only the addresses of assets inventoried recently (delay of the silent assets) count. Two locations of GLPI with the same full name are treated as one location.
- **Monthly report**: addresses (separated by commas) that receive on the 1st of each month the PDF report of the entity and its sub-entities. Empty: nothing sent.
- **Automatic acceptance of the proposals**: assign the users proposed with a high confidence (only without an old clue nor another person close) and set the proposed locations (only when the network and the user do not disagree). A location already written is never changed automatically. Off by default. Each change is written in Follow-up › Actions (“Proposal accepted automatically”) and in the history of the asset; a summary goes to the address of the alerts.

## Reconciliation proposals

The Proposals page looks, for each asset in use without a user or still in the name of a person who left, for the person who most probably has it. It relies on clues, each with a weight:

| Clue | Weight |
| --- | --- |
| Session seen by the agent, by login or e-mail | 60 |
| Session on an account of the person in AccessLife (login or e-mail of Microsoft 365, Google…) | 60 |
| User of the phone or computer in the MDM (Knox, Intune…) | 55 |
| Person seen most often over 30 days (at least 10 days) | 50 |
| Person seen most often over 30 days (3 to 9 days) | 30 |
| Session in the name of the person | 45 |
| Asset named exactly after the last name (a single person has this name) | 40 |
| Last name in the name of the asset (a single person has this name) | 30 |
| Former user in the history of the asset | 20 |
| Same location as the asset (on top of another clue) | 10 |
| No other asset of this type (on top of another clue) | 10 |

A proposal shows from 30 points. The confidence is high from 70, medium from 45, low below. It is also low when a second person comes within 10 points, or when a clue points to another person (“Contradicting clue”, with the clue concerned). When the last inventory is older than the threshold of silent assets, the confidence stays at most “medium” and a badge “Old clue” shows it.

Never proposed: people who left, accounts marked as shared, and accounts whose last name is also the name of an entity (for example “Accueil” + name of the client).

- **Accept** assigns the asset to the person in GLPI (rights checked, history of the item kept) and closes the anomalies “without a user”, “person who left” and “real user different” of this asset. With the switch “Also give the asset the location of the person”, the asset gets the location of the person at the same time. After an acceptance, a link leads to the handover form of the person.
- The tab **Locations to set** proposes, for the assets without a location, the location of the network of their address (Configuration › Networks of the locations), or else the location of their user. When the location of the user is different, it is shown. Shared assets (computer of a room, of a reception desk, technical computer) get a proposal too. Loan assets (Configuration › Statuses of the loan assets) move: their network is not used, they get their lending location, that is the location named in their name (“PC-Loan-Lyon2” → location “Lyon”); without a location in their name, nothing is proposed. The check “Location different from the one of its network” does not apply to loan assets. A reservable asset is handled as a loan asset.
- The tab **Statuses to set** proposes the status chosen for the assets without a status (assets inventoried recently) and the status chosen for the silent assets (no inventory for more than a year). It also proposes the “status of the assets out of the inventory” (scrap, for instance) for an asset already out of service that has sent no inventory for the chosen number of years (3 by default); without a chosen status, nothing is proposed. Accepting sets the status and closes the matching anomaly. A scrapped record keeps its history; the trash and the purge are best kept for duplicate records or records created by mistake.
- **Turn down**: this person is no longer proposed for this asset. A link at the bottom of the page makes the proposals turned down again.
- The check boxes accept or turn down several proposals at once. Each decision is written in Follow-up › Actions.

Nothing changes in GLPI until a proposal is accepted. The page of a person also shows the proposals about them, with the same buttons.

## Shared accounts

Some GLPI accounts are not people (ANIMATION, ATELIER, Accueil…, unions, administrator). On the People page, the filter “Probably shared accounts” lists the accounts without a first name, with a generic name or the name of an entity; “Mark as shared” (also on the page of the person) takes them out of the proposals and of the rule “Several assets of the same type”. “Not shared” cancels it.

## Export

The pages Assets, Anomalies and Proposals export to CSV (semicolon separator, UTF-8), with the filters in use.

## Equipment to recover

Follow-up › To recover lists the people who left (disabled or deleted in GLPI) and those whose AccessLife accounts are all closed, with everything still in their name. “Recovered” removes the user of the item in GLPI and sets the status chosen for the equipment to recover; “All recovered” does the same for the whole person. The checklist can be printed.

## Handover and return forms

From the page of a person (or the Reconciliation tab of their user form, or the recovery checklist), “Handover form” and “Return form” make a PDF to sign with the equipment in their name: computers, phones, SIM cards and lines, with make and model, serial number and inventory number, and a column “Condition / remarks”.

- Items are ticked one by one; the date and a remark are printed on the form.
- The PDF can be kept in the documents of the user in GLPI.
- For a return, a box also removes the user of the items given back.

Configuration › Handover forms sets, by entity: logo (PNG or JPEG), name and address of the organisation, colour, titles and texts of both forms, labels of the signatures and footer. The texts take the variables `{person}`, `{date}`, `{organisation}`, `{entity}`. Two buttons give a preview before saving.

## Naming rules

In Configuration › Rules and thresholds, a naming rule sets the expected name of a type of asset with variables: `{LASTNAME}` (last name in capitals), `{Lastname}`, `{lastname}`, `{FIRSTNAME}`, `{Firstname}`, `{firstname}`, `{F}` (initial of the first name), `{LOGIN}`, `{login}`, `{LOCATION}` (location of the asset), `{N}` (a number), `{*}` (anything). French aliases: `{NOM}`, `{Nom}`, `{nom}`, `{PRENOM}`, `{Prenom}`, `{prenom}`, `{P}`, `{p}`, `{IDENTIFIANT}`, `{identifiant}`, `{LIEU}`.

Examples: `{LASTNAME}` gives “DUPONT”; `PC-{LASTNAME}-{N}` accepts “PC-DUPONT-1”, “PC-DUPONT-2”… By default, accents are removed and spaces become hyphens. When the expected name is a single one (no `{N}` or `{*}`) and free, the anomaly offers “Rename to the expected name”.

## Links with the other plugins

AssetMatch works alone. When these plugins are active, it reads their data and never writes in it (Configuration › Integrations turns each link off):

| Plugin | What it brings |
| --- | --- |
| AccessLife | Accounts of the person (Microsoft 365, Google Workspace, servers, Keycloak, GLPI) on their page; rule “Accounts closed, equipment still assigned”. |
| Annuaire | Services of the person on their page. |
| PlaceMap | Badge “On the plan” that opens the plan of the location centred on the asset. |
| Addressing | Address ranges of each location, read as networks of the locations. |
| DeskPolicy | Compliance of each computer with the workstation policies. |
| Reservations (GLPI, ResaPlanner) | Assets open to reservations are treated as shared: no “without a user” anomaly. |

## MDM (Samsung Knox Manage, Microsoft Intune, exported file)

Configuration › MDM links a tool that manages the phones. AssetMatch reads it and never writes in it, then matches each device with a phone of GLPI by its IMEI or serial number (in the serial or inventory number of the form). The user known by the MDM counts as the user seen on the phone: the rules “Real user different” and “Asset in use without a user” use it.

- **Samsung Knox Manage**: create an API client in Knox Manage (Setting › Open API), then type the region of the server (eu01 to eu07, us01, us02, ap01, ap02, or another https address), the client ID followed by @ and the name of the tenant, and the password (kept encrypted with the key of GLPI). “Test the connection” shows the number of devices and the fields sent by your server, to check that IMEI, serial number and user are read. The devices are read again every night before the analysis, or on demand.
- **File exported from an MDM** (Headwind, TinyMDM or another): import a CSV (separator ; or ,). The columns are found by their names: IMEI, serial number, model, user (login or e-mail), phone number, last synchronisation. A new import replaces the list.
- **Microsoft Intune (with AccessLife)**: Intune is read with the application of a Microsoft 365 connection of AccessLife; nothing is stored in AssetMatch. The application needs the permission `DeviceManagementManagedDevices.Read.All` (Microsoft Graph, application, consent of an administrator). Phones are matched by IMEI or serial number, computers by serial number: the user of Intune counts as a clue of the proposals.

A connection belongs to the active entity and can cover its sub-entities. On the Assets page and the page of a person, a badge “MDM” shows the managed phones.

## Monthly report

The PDF report gives, for an entity and its sub-entities: the number of assets, open anomalies and proposals, the quality of the data, the evolution over six months (last analysis of each month), the open anomalies by check and the most recent high anomalies. It takes the logo, colour and name of the organisation of the handover forms.

It can be downloaded at any time from the dashboard (“PDF report”). The automatic action “Monthly report of the assets” also sends it on the 1st of each month to the addresses chosen in the configuration of the entity (sender: the administrator address of GLPI).

## Rights

The “Asset reconciliation” right is set on the GLPI profiles (Administration › Profiles):

- **Read**: dashboard, people, assets, anomalies, follow-up and tabs of the forms;
- **Write**: in addition, correct, set aside, create tickets, run the analysis, configure and manage the accesses by person.

**Accesses by person** (Configuration › Accesses by person) give one person a level that replaces the one of their profile.

## Licence

The plugin works with a licence key, typed in Configuration › Licence. Without a valid key, only this page opens.
