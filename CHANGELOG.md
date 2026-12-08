# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/)
and the project uses [Semantic Versioning](https://semver.org/).
A short public summary of each version, in French and English, is kept in
`whatsnew.yml` and shown on www.pharweb.fr.

## [Unreleased]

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
