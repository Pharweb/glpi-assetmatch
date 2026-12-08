# Asset reconciliation

AssetMatch compares what GLPI says about each asset (assigned user, location, status) with what the inventory agent really sees (person logged on, last inventory), and links SIM cards, lines and people. Each gap becomes an anomaly, with its reason and the solution offered.

The plugin changes nothing in GLPI without a click from an administrator and a confirmation.

## The pages

| Page | What it shows |
| --- | --- |
| Dashboard | Assets checked, share of complete assets, open anomalies by severity, equipment to recover, silent assets, warranties ending within 90 days; evolution over 30 days, 6 months or 12 months; distribution by rule, location and age. |
| People | For each person: computers, phones, SIM cards, lines and anomalies. The page of a person separates the assets **assigned** to them from those where the agent sees them **logged on**. |
| Assets | All the computers and phones with the assigned user, the user seen by the agent, the location, the status and the last inventory. |
| Anomalies | List with filters (state, rule, severity, type) and the actions. |
| Follow-up | Journal of the actions (who, when, before and after), corrected or resolved anomalies, exceptions. |
| Configuration | Rules and thresholds by entity, accesses by person, this guide, licence. |

A **Reconciliation** tab is also added on the forms of the users, computers, phones and lines.

## The analysis

The automatic action “Analysis of the assets (reconciliation)” runs every night, between 1 am and 6 am. It can also be run from the dashboard (“Run the analysis now”). Each analysis keeps the counters of the day: the graphs fill in day after day.

The user seen by the agent comes from the “Contact” field sent by the inventory (`login`, `DOMAIN\login`, `login@domain` or an e-mail address), matched with the login or the e-mail address of a GLPI user.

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

“Real user different” stays **under watch** for the threshold set (30 days by default) before it opens: a loan of a few days raises nothing.

A person who “left” is a GLPI user disabled or deleted.

## Actions on an anomaly

- **Correct**: applies the correction in GLPI, after a confirmation. The GLPI rights of the person are checked and the change shows in the history of the item.
- **Set aside › Ignore**: the anomaly is set aside while the situation stays the same. If it changes (another user detected, another location), a new anomaly opens.
- **Set aside › Exception**: the rule no longer applies to this item, whatever the situation (shared computer, person allowed two phones). Exceptions are removed in Follow-up › Exceptions.
- **Create a ticket**: creates a GLPI ticket with the reason and the solution, linked to the asset. No ticket is created automatically.

The check boxes correct, ignore or set as exceptions several anomalies at once. A reason is required to set aside.

An anomaly no longer found by the analysis becomes “Resolved”.

## Configuration

Settings are made **by entity** (one customer per entity). An entity without its own settings follows its nearest parent, then the default values. “Follow the parent again” removes the settings of the entity.

- **Rules**: each rule is turned on or off, and its severity is set.
- **Thresholds**: types of assets checked, delay before the “real user different” alert, delay before “silent asset”, number of computers and phones allowed per person, sub-locations counted as the same location.
- **Statuses of GLPI**: statuses of the assets in use (none: all), statuses of the shared assets (their user is not checked), status set on the equipment to recover, status set on the silent assets.
- **Alerts**: address that receives, after each analysis, the new anomalies of high severity. Empty: no e-mail.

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
| DeskPolicy | Compliance of each computer with the workstation policies. |
| Reservations (GLPI, ResaPlanner) | Assets open to reservations are treated as shared: no “without a user” anomaly. |

## MDM (Samsung Knox Manage, exported file)

Configuration › MDM links a tool that manages the phones. AssetMatch reads it and never writes in it, then matches each device with a phone of GLPI by its IMEI or serial number (in the serial or inventory number of the form). The user known by the MDM counts as the user seen on the phone: the rules “Real user different” and “Asset in use without a user” use it.

- **Samsung Knox Manage**: create an API client in Knox Manage (Setting › Open API), then type the region of the server (eu01 to eu07, us01, us02, ap01, ap02, or another https address), the client ID followed by @ and the name of the tenant, and the password (kept encrypted with the key of GLPI). “Test the connection” shows the number of devices and the fields sent by your server, to check that IMEI, serial number and user are read. The devices are read again every night before the analysis, or on demand.
- **File exported from an MDM** (Headwind, TinyMDM or another): import a CSV (separator ; or ,). The columns are found by their names: IMEI, serial number, model, user (login or e-mail), phone number, last synchronisation. A new import replaces the list.

A connection belongs to the active entity and can cover its sub-entities. On the Assets page and the page of a person, a badge “MDM” shows the managed phones.

## Rights

The “Asset reconciliation” right is set on the GLPI profiles (Administration › Profiles):

- **Read**: dashboard, people, assets, anomalies, follow-up and tabs of the forms;
- **Write**: in addition, correct, set aside, create tickets, run the analysis, configure and manage the accesses by person.

**Accesses by person** (Configuration › Accesses by person) give one person a level that replaces the one of their profile.

## Licence

The plugin works with a licence key, typed in Configuration › Licence. Without a valid key, only this page opens.
