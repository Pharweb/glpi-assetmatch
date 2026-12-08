# Bestandsabgleich

AssetMatch vergleicht, was GLPI über jedes Gerät sagt (zugewiesener Benutzer, Standort, Status), mit dem, was der Inventar-Agent tatsächlich sieht (angemeldete Person, letztes Inventar), und verknüpft SIM-Karten, Leitungen und Personen. Jede Abweichung wird zu einer Anomalie, mit Grund und vorgeschlagener Lösung.

Das Plugin ändert nichts in GLPI ohne einen Klick eines Administrators und eine Bestätigung.

## Die Seiten

| Seite | Inhalt |
| --- | --- |
| Dashboard | Geprüfte Geräte, Anteil vollständiger Geräte, offene Anomalien nach Schweregrad, zurückzuholende Ausrüstung, stumme Geräte, innerhalb von 90 Tagen auslaufende Garantien; Entwicklung über 30 Tage, 6 Monate oder 12 Monate; Verteilung nach Regel, Standort und Alter. |
| Personen | Für jede Person: Computer, Telefone, SIM-Karten, Leitungen und Anomalien. Die Seite einer Person unterscheidet die ihr **zugewiesenen** Geräte von denen, auf denen der Agent sie **angemeldet** sieht. |
| Geräte | Alle Computer und Telefone mit zugewiesenem Benutzer, vom Agenten gesehenem Benutzer, Standort, Status und letztem Inventar. |
| Anomalien | Liste mit Filtern (Zustand, Regel, Schweregrad, Typ) und den Aktionen. |
| Verlauf | Protokoll der Aktionen (wer, wann, vorher und nachher), korrigierte oder gelöste Anomalien, Ausnahmen. |
| Konfiguration | Regeln und Schwellenwerte pro Einheit, Zugriffe nach Person, dieser Leitfaden, Lizenz. |

Eine Registerkarte **Abgleich** kommt außerdem auf die Formulare der Benutzer, Computer, Telefone und Leitungen.

## Die Analyse

Die automatische Aktion „Analyse der Geräte (Abgleich)“ läuft jede Nacht zwischen 1 und 6 Uhr. Sie kann auch über das Dashboard gestartet werden („Analyse jetzt starten“). Jede Analyse speichert die Zähler des Tages: Die Diagramme füllen sich Tag für Tag.

Der vom Agenten gesehene Benutzer stammt aus dem vom Inventar gemeldeten Feld „Kontakt“ (`login`, `DOMÄNE\login`, `login@domäne` oder eine E-Mail-Adresse) und wird mit dem Login oder der E-Mail-Adresse eines GLPI-Benutzers abgeglichen.

## Die Regeln

| Regel | Prüft | Standard-Schweregrad | Vorgeschlagene Korrektur |
| --- | --- | --- | --- |
| Tatsächlicher Benutzer weicht vom zugewiesenen ab | Computer, Telefone | Mittel | Dem erkannten Benutzer zuweisen |
| Gerät in Betrieb ohne Benutzer | Computer, Telefone | Mittel | Dem erkannten Benutzer zuweisen |
| Ausrüstung einer ausgeschiedenen Person | Computer, Telefone, SIM-Karten, Leitungen | Hoch | Zuweisung entfernen (Status „zurückzuholen“) |
| Anderer Standort als der des Benutzers | Computer, Telefone | Niedrig | Dem Gerät den Standort seines Benutzers geben |
| SIM-Karte ohne Leitung | SIM-Karten | Mittel | — |
| Leitung ohne SIM-Karte | Leitungen | Mittel | — |
| Leitung und Telefon auf zwei verschiedene Personen | Leitungen | Hoch | Der Leitung den Benutzer des Telefons geben |
| SIM-Karte mit Leitung, aber in keinem Gerät | SIM-Karten | Niedrig | — |
| Stummes Gerät | Vom Agenten gemeldete Computer und Telefone | Mittel | Den für stumme Geräte gewählten Status setzen |
| Mehrere Geräte desselben Typs | Personen | Niedrig | — |
| Gleiche Seriennummer auf mehreren Formularen | Computer, Telefone | Hoch | — |

„Tatsächlicher Benutzer weicht ab“ bleibt während des eingestellten Schwellenwerts (standardmäßig 30 Tage) **unter Beobachtung**, bevor die Anomalie geöffnet wird: Eine Leihe von einigen Tagen löst nichts aus.

Eine „ausgeschiedene“ Person ist ein deaktivierter oder gelöschter GLPI-Benutzer.

## Aktionen auf einer Anomalie

- **Korrigieren**: wendet die Korrektur nach einer Bestätigung in GLPI an. Die GLPI-Rechte der Person werden geprüft, und die Änderung erscheint im Verlauf des Elements.
- **Zurückstellen › Ignorieren**: Die Anomalie wird zurückgestellt, solange die Lage gleich bleibt. Ändert sie sich (anderer erkannter Benutzer, anderer Standort), öffnet sich eine neue Anomalie.
- **Zurückstellen › Ausnahme**: Die Regel gilt für dieses Element nicht mehr, unabhängig von der Lage (gemeinsam genutzter Computer, Person mit zwei erlaubten Telefonen). Ausnahmen werden unter Verlauf › Ausnahmen entfernt.
- **Ticket erstellen**: erstellt ein GLPI-Ticket mit Grund und Lösung, verknüpft mit dem Gerät. Es wird kein Ticket automatisch erstellt.

Mit den Kontrollkästchen lassen sich mehrere Anomalien auf einmal korrigieren, ignorieren oder als Ausnahme setzen. Zum Zurückstellen ist ein Grund nötig.

Eine Anomalie, die die Analyse nicht mehr findet, wird „Gelöst“.

## Konfiguration

Die Einstellungen erfolgen **pro Einheit** (ein Kunde pro Einheit). Eine Einheit ohne eigene Einstellungen folgt dem nächsten übergeordneten Element, dann den Standardwerten. „Wieder dem übergeordneten Element folgen“ entfernt die Einstellungen der Einheit.

- **Regeln**: Jede Regel wird ein- oder ausgeschaltet, und ihr Schweregrad wird eingestellt.
- **Schwellenwerte**: geprüfte Gerätetypen, Frist vor der Warnung „tatsächlicher Benutzer weicht ab“, Frist vor „stummes Gerät“, erlaubte Anzahl Computer und Telefone pro Person, Unterstandorte als derselbe Standort.
- **Status von GLPI**: Status der Geräte in Betrieb (keiner: alle), Status der gemeinsam genutzten Geräte (ihr Benutzer wird nicht geprüft), Status für zurückzuholende Ausrüstung, Status für stumme Geräte.
- **Warnungen**: Adresse, die nach jeder Analyse die neuen Anomalien mit hohem Schweregrad erhält. Leer: keine E-Mail.

## Rechte

Das Recht „Bestandsabgleich“ wird in den GLPI-Profilen eingestellt (Verwaltung › Profile):

- **Lesen**: Dashboard, Personen, Geräte, Anomalien, Verlauf und Registerkarten der Formulare;
- **Schreiben**: zusätzlich korrigieren, zurückstellen, Tickets erstellen, die Analyse starten, konfigurieren und die Zugriffe nach Person verwalten.

**Zugriffe nach Person** (Konfiguration › Zugriffe nach Person) geben einer Person eine Stufe, die die ihres Profils ersetzt.

## Lizenz

Das Plugin funktioniert mit einem Lizenzschlüssel, der unter Konfiguration › Lizenz eingegeben wird. Ohne gültigen Schlüssel öffnet sich nur diese Seite.
