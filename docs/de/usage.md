# Bestandsabgleich

AssetMatch vergleicht, was GLPI über jedes Gerät sagt (zugewiesener Benutzer, Standort, Status), mit dem, was der Inventar-Agent tatsächlich sieht (angemeldete Person, letztes Inventar), und verknüpft SIM-Karten, Leitungen und Personen. Jede Abweichung wird zu einer Anomalie, mit Grund und vorgeschlagener Lösung.

Das Plugin ändert nichts in GLPI ohne einen Klick eines Administrators und eine Bestätigung.

## Die Seiten

| Seite | Inhalt |
| --- | --- |
| Dashboard | Geprüfte Geräte, Anteil vollständiger Geräte, offene Anomalien nach Schweregrad, zurückzuholende Ausrüstung, stumme Geräte, innerhalb von 90 Tagen auslaufende Garantien; Entwicklung über 30 Tage, 6 Monate oder 12 Monate; Verteilung nach Regel, Standort und Alter; Datenqualität (Anteil der Geräte mit Benutzer, Standort, verwertbarer Seriennummer, Status, aktuellem Inventar und aktuellem Agenten; jede Zeile öffnet die Liste der betroffenen Geräte); je Entität die Anomalien an Geräten und die bei Personen. Kacheln, Standorte und Entitäten öffnen mit einem Klick die gefilterte Liste. Ein Hinweis erinnert daran, die Status der Geräte in Betrieb zu wählen, solange das nicht geschehen ist; ein weiterer zeigt die zu prüfenden Abgleichsvorschläge. Die Schaltfläche „PDF-Bericht“ lädt den Bericht der Geräte der aktiven Einheiten herunter. |
| Personen | Für jede Person: Computer, Telefone, SIM-Karten, Leitungen und Anomalien. Die Seite einer Person unterscheidet die ihr **zugewiesenen** Geräte von denen, auf denen der Agent sie **angemeldet** sieht. |
| Geräte | Alle Computer und Telefone mit zugewiesenem Benutzer, vom Agenten gesehenem Benutzer, Standort, Status, letztem Inventar und Inventar-Agent (GLPI Agent oder FusionInventory, mit Version). Filter: Anomalien (ohne Benutzer, von jemand anderem genutzt, stumm, generische Sitzung), Datenqualität (vollständig, ohne Standort, ohne verwertbare Seriennummer, ohne Status, veralteter Agent, FusionInventory), Entität, Standort, Status. Sortierung nach Spalte. |
| Anomalien | Liste mit Filtern (Zustand, Regel, Schweregrad, Typ) und den Aktionen. |
| Vorschläge | Drei Reiter: zuzuweisende Benutzer (Geräte ohne Benutzer oder auf eine ausgeschiedene Person, mit der Person, die sie am wahrscheinlichsten hat, und den gefundenen Hinweisen), zu setzende Standorte (Geräte ohne Standort, nach dem Netzwerk ihrer Adresse oder dem Standort ihres Benutzers) und zu setzende Status (kürzlich inventarisierte Geräte ohne Status, seit über einem Jahr stumme Geräte). Zu übernehmen oder abzulehnen. |
| Verlauf | Protokoll der Aktionen (wer, wann, vorher und nachher), korrigierte oder gelöste Anomalien, Ausnahmen. |
| Konfiguration | Regeln und Schwellenwerte pro Einheit, Zugriffe nach Person, dieser Leitfaden, Lizenz. |

Eine Registerkarte **Abgleich** kommt außerdem auf die Formulare der Benutzer, Computer, Telefone und Leitungen.

## Die Analyse

Die automatische Aktion „Analyse der Geräte (Abgleich)“ läuft jede Nacht zwischen 1 und 6 Uhr. Sie kann auch über das Dashboard gestartet werden („Analyse jetzt starten“). Jede Analyse speichert die Zähler des Tages: Die Diagramme füllen sich Tag für Tag.

Der vom Agenten gesehene Benutzer stammt aus dem vom Inventar gemeldeten Feld „Kontakt“ (`login`, `DOMÄNE\login`, `login@domäne` oder eine E-Mail-Adresse) und wird mit dem Login oder der E-Mail-Adresse eines GLPI-Benutzers abgeglichen. Eine Sitzung auf den Namen der Person (`Vorname Nachname@RECHNER`, `V.Nachname@RECHNER`) wird auch über Vor- und Nachnamen abgeglichen, ohne Akzente und Groß-/Kleinschreibung, nur wenn eine einzige aktive Person diesen Namen trägt.

Das Datum des letzten Inventars und des letzten Agentenkontakts stammen aus dem nativen Inventar von GLPI: Rechner, die von GLPI Agent wie von FusionInventory inventarisiert werden, werden berücksichtigt.

Jede Analyse speichert außerdem Tag für Tag das auf jedem Gerät gesehene Windows-Konto (Verlauf von 120 Tagen): die über 30 Tage am häufigsten gesehene Person wird ein Hinweis für die Vorschläge, auch wenn die Sitzung des Tages auf einem anderen Konto läuft. Wo die automatische Übernahme aktiv ist, übernimmt die nächtliche Analyse danach die sicheren Vorschläge und läuft erneut.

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
| Name entspricht nicht der Benennungsregel | Computer, Telefone | Niedrig | In den erwarteten Namen umbenennen |
| Konten geschlossen, Ausrüstung noch zugewiesen | Personen (mit AccessLife) | Hoch | — (Rückhol-Checkliste) |
| Gerät im MDM, fehlt in GLPI | MDM-Geräte | Mittel | Telefonformular anlegen |
| Telefon aus GLPI fehlt im MDM | Telefone (von einem MDM abgedeckte Einheiten) | Mittel | — |
| Veralteter Inventar-Agent | Computer, Telefone in Betrieb | Niedrig | — |
| Sitzung mit einem generischen Konto | Computer, Telefone in Betrieb | Niedrig | — |
| Gerät ohne Status | Computer, Telefone | Niedrig | Den für Geräte ohne Status gewählten Status setzen |
| Standort weicht von dem seines Netzwerks ab | Computer, Telefone im Einsatz (Netzwerke festgelegt) | Niedrig | Dem Gerät den Standort seines Netzwerks geben |
| Doppelt angelegter Standort | Standorte | Niedrig | — (Standorte in GLPI zusammenführen) |
| Windows ohne Support | Computer | Mittel | — (auf Windows 11 aktualisieren oder ersetzen) |
| Zu ersetzender Computer | Computer | Niedrig | — (Ersatz planen) |
| Außer Betrieb, aber inventarisiert | Computer, Telefone | Mittel | Wieder in Betrieb nehmen |
| Zwei Inventaragenten auf dem Computer | Computer im Einsatz | Mittel | — (FusionInventory Agent deinstallieren) |
| Agent ohne Verteilung | Computer im Einsatz | Mittel | — (GLPI Agent mit Verteilung neu installieren) |
| Agent mit dem Namen eines anderen Computers (standardmäßig aus) | Computer im Einsatz | Niedrig | — |

„Tatsächlicher Benutzer weicht ab“ bleibt während des eingestellten Schwellenwerts (standardmäßig 30 Tage) **unter Beobachtung**, bevor die Anomalie geöffnet wird: Eine Leihe von einigen Tagen löst nichts aus.

Eine „ausgeschiedene“ Person ist ein deaktivierter oder gelöschter GLPI-Benutzer.

„Veralteter Inventar-Agent“ zeigt Geräte, die von FusionInventory inventarisiert werden, das nicht mehr gepflegt wird, oder von einem GLPI Agent, der älter als die gewählte Mindestversion ist. „Sitzung mit einem generischen Konto“ zeigt eine Sitzung mit einem geteilten Windows-Konto (Utilisateur, Admin …): niemand kann als Benutzer des Rechners erkannt werden.

„Windows ohne Support“ zeigt einen Computer mit Windows 7, 8.1 oder 10: Microsoft hat den Support von Windows 7 am 14. Januar 2020, von Windows 8.1 am 10. Januar 2023 und von Windows 10 am 14. Oktober 2025 beendet (Quelle: microsoft.com/windows/end-of-support). Ein Windows 10 mit erweiterten Sicherheitsupdates (ESU) wird bis zum in der Konfiguration eingetragenen Enddatum nicht angezeigt. Die Version stammt aus dem Namen des Systems im Inventar, sonst aus seiner Version, sonst aus seinem Kernel (10.0.22000 und höher: Windows 11). Windows Server, macOS und Linux werden nicht bewertet. „Zu ersetzender Computer“ zeigt einen Computer, der älter als das gewählte Alter ist (standardmäßig 6 Jahre, nach dem Kaufdatum, sonst dem Datum der Inbetriebnahme, sonst der Erstellung des Eintrags) oder weniger Arbeitsspeicher als das gewählte Minimum hat (standardmäßig 8 GB). Das Dashboard gruppiert sie nach Standort für die Budgetplanung. Bei einem Windows ohne Support zeigt der Prozessor, ob ein Wechsel auf Windows 11 möglich ist, nach den von Microsoft veröffentlichten Listen (learn.microsoft.com, „Windows 11 supported Intel / AMD processors“): Intel Core ab der 8. Generation, AMD Ryzen 2000 (Desktop) und neuer (außer Ryzen 2000 mit integrierter Grafik). Das TPM 2.0 ist nicht im Inventar. Ein Windows-Computer mit nicht akzeptiertem Prozessor gilt auch als „zu ersetzen“ (Option der Konfiguration). Diese beiden Regeln machen ein Gerät nicht unvollständig: Sie betreffen sein Alter, nicht seine Daten. Die Schaltfläche „Erneuerungsplan (CSV)“ exportiert diese Computer mit Alter, Arbeitsspeicher, System, Prozessor, Entität, Standort und Benutzer. „Außer Betrieb, aber inventarisiert“ zeigt ein Gerät, dessen Status nicht im Einsatz ist (inaktiv, auf Lager …), das aber innerhalb der Frist der stillen Geräte ein Inventar gesendet hat: Es wird benutzt und fällt aus allen Prüfungen. Die Korrektur gibt ihm den Status der Geräte ohne Status, sonst den ersten Status im Einsatz. In der Konfiguration listet „Konten der Techniker“ die GLPI-Anmeldenamen, deren Sitzungen (Wartung) nie für einen Benutzervorschlag verwendet werden, und „Ein zugewiesenes Gerät hat den Standort seines Benutzers“ dient Personen, die zwischen Standorten wechseln: Das Netzwerk gibt dann nur den Standort der Geräte ohne Benutzer an. Ist unter Abweichungen eine Regel gewählt, erscheint ihre Erklärung einmal über der Liste. Unter Verlauf › Zurückzuholen zeigt jedes Gerät sein letztes Inventar und, wenn eine andere anwesende Person es benutzt, dass es eher ihr zuzuweisen als zurückzuholen ist. Das Dashboard gruppiert auch die zu aktualisierenden Inventar-Agenten, mit einem Link zu DeskPolicy, wenn es installiert ist. Unter Abweichungen zeigt die Ansicht „Nach Gerät“ eine Zeile pro Gerät mit allen seinen Abweichungen, die schwersten zuerst. „Zwei Inventaragenten auf dem Computer“ zeigt einen Computer, dessen Programmliste sowohl FusionInventory Agent als auch GLPI Agent enthält: GLPI behält einen Agenten pro Formular, jedes Inventar des einen entfernt den anderen, und die Aufgaben von GLPI Inventory, die auf den entfernten Agenten warteten, werden abgebrochen. „Agent ohne Verteilung“ zeigt einen GLPI Agent, der innerhalb der Frist der stillen Geräte inventarisiert wurde und kein Verteilungsmodul meldet (GLPI übernimmt diese Einstellung bei jedem Kontakt des Agenten): Kein Paket von GLPI Inventory kann ihn erreichen. „Agent mit dem Namen eines anderen Computers“, standardmäßig aus, vergleicht den bei der Installation festgelegten Namen des Agenten (NAME-JJJJ-MM-TT-hh-mm-ss) mit dem Namen des Formulars: umbenannter, neu zugewiesener oder aus einem kopierten Image stammender Computer. Sie macht ein Gerät nicht unvollständig.

## Aktionen auf einer Anomalie

Ohne Filter beginnt die Seite Anomalien mit einer Sortieransicht: eine Karte pro Regel, mit der Zahl der offenen Anomalien, den in den letzten 7 Tagen gefundenen und einer einzigen Schaltfläche. „Die N korrigieren“, wenn alle eine automatische Korrektur haben, die nur einen Status ändert (stummes Gerät, ohne Status, außer Betrieb aber inventarisiert; mit Bestätigung), „Bearbeiten“ für die anderen Korrekturen (ausgeschiedene Person, Standort…), Zeile für Zeile zu entscheiden, „Ansehen“, wenn die Regel keine Korrektur hat. Darüber fasst eine Zeile die letzten 7 Tage zusammen: behobene Anomalien, ausgeführte Aktionen, neue Anomalien. Der Schalter „Neu“ zeigt nur die in den letzten 7 Tagen gefundenen Anomalien. In der Liste hat jede Zeile eine einzige sichtbare Schaltfläche, „Korrigieren“; die anderen Aktionen sind im Menü „⋯“.

- **Korrigieren**: wendet die Korrektur nach einer Bestätigung in GLPI an. Die GLPI-Rechte der Person werden geprüft, und die Änderung erscheint im Verlauf des Elements.
- **⋯ › Ignorieren**: Die Anomalie wird zurückgestellt, solange die Lage gleich bleibt. Ändert sie sich (anderer erkannter Benutzer, anderer Standort), öffnet sich eine neue Anomalie.
- **⋯ › Ausnahme**: Die Regel gilt für dieses Element nicht mehr, unabhängig von der Lage (gemeinsam genutzter Computer, Person mit zwei erlaubten Telefonen). Ausnahmen werden unter Verlauf › Ausnahmen entfernt.
- **⋯ › Ticket erstellen**: erstellt ein GLPI-Ticket mit Grund und Lösung, verknüpft mit dem Gerät. Es wird kein Ticket automatisch erstellt.

Mit den Kontrollkästchen lassen sich mehrere Anomalien auf einmal korrigieren, ignorieren oder als Ausnahme setzen. Zum Zurückstellen ist ein Grund nötig. Zählt der Filter mehr Anomalien als die Seite, wendet das Kästchen „Alle N Abweichungen des Filters“ die Aktion auf alle an (höchstens 2.000 auf einmal). Die Filter der Listen greifen, sobald sich eine Auswahl ändert, und eine halbe Sekunde nach der letzten Taste im Suchfeld.

Eine Anomalie, die die Analyse nicht mehr findet, wird „Gelöst“.

## Konfiguration

Die Einstellungen erfolgen **pro Einheit** (ein Kunde pro Einheit). Eine Einheit ohne eigene Einstellungen folgt dem nächsten übergeordneten Element, dann den Standardwerten. „Wieder dem übergeordneten Element folgen“ entfernt die Einstellungen der Einheit.

- **Regeln**: Jede Regel wird ein- oder ausgeschaltet, und ihr Schweregrad wird eingestellt.
- **Schwellenwerte**: geprüfte Gerätetypen, Frist vor der Warnung „tatsächlicher Benutzer weicht ab“, Frist vor „stummes Gerät“, erlaubte Anzahl Computer und Telefone pro Person, Unterstandorte als derselbe Standort.
- **Status von GLPI**: Status der Geräte in Betrieb (keiner: alle), Status der gemeinsam genutzten Geräte (ihr Benutzer wird nicht geprüft), Status für zurückzuholende Ausrüstung, Status für stumme Geräte, Status für Geräte ohne Status. Beide Listen bieten „(Ohne Status)“: wählen Sie es mit Ihren Status in Betrieb, wenn das Inventar Formulare ohne Status anlegt, sonst fallen diese Geräte aus den Prüfungen.
- **Inventar-Agenten und Sitzungen**: FusionInventory als veraltet gezählt (standardmäßig ja), Mindestversion von GLPI Agent (leer: alle), generische Windows-Konten (eines pro Zeile).
- **Lebenszyklus der Computer**: Enddatum der erweiterten Sicherheitsupdates von Windows 10 (leer: kein Abonnement), Alter, ab dem ein Computer zu ersetzen ist, Mindestarbeitsspeicher. 0: Das Kriterium wird nicht geprüft.
- **Warnungen**: Adresse, die nach jeder Analyse die neuen Anomalien mit hohem Schweregrad erhält. Leer: keine E-Mail.
- **Netzwerke der Standorte**: Adressbereiche (`192.168.10.0/24` oder eine einzelne Adresse) und der jeweilige Standort. Das genaueste Netzwerk gilt. Sie dienen den Standortvorschlägen und der Regel „Standort weicht von dem seines Netzwerks ab“. Die Adresse stammt von den Netzwerkkarten des Inventars oder von der letzten Adresse des Agenten. Mit dem Plugin Addressing werden dessen Bereiche zusätzlich gelesen (Konfiguration › Integrationen): der Standort ist der des Bereichs, sonst der GLPI-Standort mit dem Namen des Bereichs; die Liste zeigt die gelesenen Bereiche und die ohne gefundenen Standort. Nur die Adressen kürzlich inventarisierter Geräte (Frist für stumme Geräte) zählen. Zwei GLPI-Standorte mit demselben vollständigen Namen gelten als ein Standort.
- **Monatsbericht**: Adressen (durch Kommas getrennt), die am 1. jedes Monats den PDF-Bericht der Einheit und ihrer Untereinheiten erhalten. Leer: kein Versand.
- **Automatische Übernahme der Vorschläge**: mit hoher Sicherheit vorgeschlagene Benutzer zuweisen (nur ohne alten Hinweis und ohne andere nahe Person) und vorgeschlagene Standorte setzen (nur wenn Netzwerk und Benutzer sich nicht widersprechen). Ein bereits eingetragener Standort wird nie automatisch geändert. Standardmäßig aus. Jede Änderung wird unter Verfolgung › Aktionen („Vorschlag automatisch übernommen“) und im Verlauf des Geräts vermerkt; eine Zusammenfassung geht an die Adresse der Warnungen.

## Abgleichsvorschläge

Die Seite Vorschläge sucht für jedes Gerät in Betrieb ohne Benutzer oder noch auf eine ausgeschiedene Person die Person, die es am wahrscheinlichsten hat. Sie stützt sich auf Hinweise mit je einem Gewicht:

| Hinweis | Gewicht |
| --- | --- |
| Vom Agenten gesehene Sitzung, per Login oder E-Mail | 60 |
| Sitzung mit einem Konto der Person in AccessLife (Login oder E-Mail von Microsoft 365, Google…) | 60 |
| Benutzer des Telefons oder Computers im MDM (Knox, Intune…) | 55 |
| Über 30 Tage am häufigsten gesehene Person (mindestens 10 Tage) | 50 |
| Über 30 Tage am häufigsten gesehene Person (3 bis 9 Tage) | 30 |
| Sitzung auf den Namen der Person | 45 |
| Gerät genau nach dem Nachnamen benannt (eine einzige Person trägt ihn) | 40 |
| Nachname im Gerätenamen (eine einzige Person trägt ihn) | 30 |
| Früherer Benutzer im Verlauf des Geräts | 20 |
| Gleicher Standort wie das Gerät (zusätzlich zu einem anderen Hinweis) | 10 |
| Kein anderes Gerät dieses Typs (zusätzlich zu einem anderen Hinweis) | 10 |

Ein Vorschlag erscheint ab 30 Punkten. Das Vertrauen ist hoch ab 70, mittel ab 45, niedrig darunter. Es ist auch niedrig, wenn eine zweite Person weniger als 10 Punkte dahinter liegt oder ein Hinweis auf eine andere Person zeigt („Widersprüchlicher Hinweis“, mit dem betreffenden Hinweis). Ist das letzte Inventar älter als die Schwelle für stumme Geräte, bleibt das Vertrauen höchstens „mittel“ und ein Abzeichen „Alter Hinweis“ zeigt es an.

Nie vorgeschlagen werden: ausgeschiedene Personen, als geteilt markierte Konten und Konten, deren Nachname auch der Name einer Entität ist (zum Beispiel „Accueil“ + Name des Kunden).

- **Annehmen** weist das Gerät in GLPI der Person zu (Rechte geprüft, Verlauf des Elements behalten) und schließt die Anomalien „ohne Benutzer“, „ausgeschiedene Person“ und „anderer tatsächlicher Benutzer“ dieses Geräts. Mit dem Schalter „Dem Gerät auch den Standort der Person geben“ erhält das Gerät gleichzeitig den Standort der Person. Nach einer Annahme führt ein Link zum Übergabeprotokoll der Person.
- Der Reiter **Zu setzende Standorte** schlägt für Geräte ohne Standort den Standort des Netzwerks ihrer Adresse vor (Konfiguration › Netzwerke der Standorte), sonst den Standort ihres Benutzers. Weicht der Standort des Benutzers ab, wird das angezeigt. Gemeinsam genutzte Geräte (Rechner eines Raums, eines Empfangs, technischer Rechner) erhalten ebenfalls einen Vorschlag. Leihgeräte (Konfiguration › Status der Leihgeräte) wandern: ihr Netz wird nicht verwendet, sie erhalten ihren Verleihstandort, also den in ihrem Namen genannten Standort („PC-Leih-Lyon2“ → Standort „Lyon“); ohne Standort im Namen wird nichts vorgeschlagen. Die Prüfung „Standort weicht vom Netzwerk ab“ gilt nicht für Leihgeräte. Ein reservierbares Gerät wird wie ein Leihgerät behandelt.
- Der Reiter **Zu setzende Status** schlägt den für Geräte ohne Status gewählten Status (kürzlich inventarisierte Geräte) und den für stumme Geräte gewählten Status (seit über einem Jahr kein Inventar) vor. Er schlägt außerdem den „Status der aus dem Bestand genommenen Geräte“ (z. B. Ausmusterung) für ein bereits außer Betrieb befindliches Gerät vor, das seit der gewählten Zahl von Jahren (standardmäßig 3) kein Inventar gesendet hat; ohne gewählten Status wird nichts vorgeschlagen. Übernehmen setzt den Status und schließt die passende Anomalie. Ein ausgemusterter Eintrag behält seinen Verlauf; Papierkorb und endgültiges Löschen bleiben besser doppelten oder versehentlich angelegten Einträgen vorbehalten.
- **Ablehnen**: diese Person wird für dieses Gerät nicht mehr vorgeschlagen. Ein Link unten auf der Seite macht die abgelehnten Vorschläge wieder.
- Die Kontrollkästchen nehmen mehrere Vorschläge auf einmal an oder lehnen sie ab. Jede Entscheidung steht in Verlauf › Aktionen.

In GLPI ändert sich nichts, solange kein Vorschlag angenommen ist. Die Seite einer Person zeigt auch die Vorschläge, die sie betreffen, mit denselben Schaltflächen.

## Geteilte Konten

Manche GLPI-Konten sind keine Personen (ANIMATION, ATELIER, Accueil …, Gewerkschaften, Administrator). Auf der Seite Personen listet der Filter „Wahrscheinlich geteilte Konten“ Konten ohne Vornamen, mit generischem Namen oder dem Namen einer Entität; „Als geteilt markieren“ (auch auf der Seite der Person) nimmt sie aus den Vorschlägen und der Regel „Mehrere Geräte desselben Typs“. „Nicht geteilt“ macht es rückgängig.

## Export

Die Seiten Geräte, Anomalien und Vorschläge lassen sich als CSV exportieren (Semikolon, UTF-8), mit den aktiven Filtern.

## Zurückzuholende Ausrüstung

Verlauf › Zurückzuholen listet die ausgeschiedenen Personen (in GLPI deaktiviert oder gelöscht) und jene, deren AccessLife-Konten alle geschlossen sind, mit allem, was noch auf sie läuft. „Zurückgeholt“ entfernt den Benutzer des Elements in GLPI und setzt den für zurückzuholende Ausrüstung gewählten Status; „Alles zurückgeholt“ macht dasselbe für die ganze Person. Die Checkliste lässt sich drucken.

## Übergabe- und Rückgabeprotokolle

Von der Seite einer Person (oder der Registerkarte Abgleich ihres Benutzerformulars oder der Rückhol-Checkliste) erstellen „Übergabeprotokoll“ und „Rückgabeprotokoll“ ein PDF zum Unterschreiben mit der Ausrüstung auf ihren Namen: Computer, Telefone, SIM-Karten und Leitungen, mit Hersteller und Modell, Seriennummer und Inventarnummer sowie einer Spalte „Zustand / Bemerkungen“.

- Die Elemente werden einzeln angehakt; Datum und eine Bemerkung werden auf das Protokoll gedruckt.
- Das PDF kann in den Dokumenten des Benutzers in GLPI behalten werden.
- Bei einer Rückgabe entfernt ein Kästchen gleichzeitig den Benutzer der zurückgegebenen Elemente.

Konfiguration › Übergabeprotokolle stellt pro Einheit ein: Logo (PNG oder JPEG), Name und Adresse der Organisation, Farbe, Titel und Texte beider Protokolle, Beschriftungen der Unterschriften und Fußzeile. Die Texte kennen die Variablen `{person}`, `{date}`, `{organisation}`, `{entity}`. Zwei Schaltflächen zeigen vor dem Speichern eine Vorschau.

## Benennungsregeln

Unter Konfiguration › Regeln und Schwellenwerte legt eine Benennungsregel den erwarteten Namen eines Gerätetyps mit Variablen fest: `{LASTNAME}` (Nachname in Großbuchstaben), `{Lastname}`, `{lastname}`, `{FIRSTNAME}`, `{Firstname}`, `{firstname}`, `{F}` (Initiale des Vornamens), `{LOGIN}`, `{login}`, `{LOCATION}` (Standort des Geräts), `{N}` (eine Zahl), `{*}` (beliebig). Französische Aliase: `{NOM}`, `{Nom}`, `{nom}`, `{PRENOM}`, `{Prenom}`, `{prenom}`, `{P}`, `{p}`, `{IDENTIFIANT}`, `{identifiant}`, `{LIEU}`.

Beispiele: `{LASTNAME}` ergibt „DUPONT“; `PC-{LASTNAME}-{N}` akzeptiert „PC-DUPONT-1“, „PC-DUPONT-2“… Standardmäßig werden Akzente entfernt und Leerzeichen zu Bindestrichen. Ist der erwartete Name eindeutig (ohne `{N}` oder `{*}`) und frei, bietet die Anomalie „In den erwarteten Namen umbenennen“ an.

## Verknüpfungen mit den anderen Plugins

AssetMatch funktioniert allein. Sind diese Plugins aktiv, liest es ihre Daten, ohne je darin zu schreiben (Konfiguration › Integrationen schaltet jede Verknüpfung ab):

| Plugin | Was es bringt |
| --- | --- |
| AccessLife | Konten der Person (Microsoft 365, Google Workspace, Server, Keycloak, GLPI) auf ihrer Seite; Regel „Konten geschlossen, Ausrüstung noch zugewiesen“. |
| Annuaire | Dienste der Person auf ihrer Seite. |
| PlaceMap | Abzeichen „Auf dem Plan“, das den Plan des Standorts auf das Gerät zentriert öffnet. |
| Addressing | Adressbereiche jedes Standorts, gelesen als Netzwerke der Standorte. |
| DeskPolicy | Konformität jedes Computers mit den Arbeitsplatzrichtlinien. |
| Reservierungen (GLPI, ResaPlanner) | Reservierbare Geräte gelten als gemeinsam genutzt: keine Anomalie „ohne Benutzer“. |

## MDM (Samsung Knox Manage, Microsoft Intune, exportierte Datei)

Konfiguration › MDM verbindet ein Werkzeug zur Verwaltung der Telefone. AssetMatch liest es, ohne je darin zu schreiben, und gleicht jedes Gerät per IMEI oder Seriennummer (in der Serien- oder Inventarnummer des Formulars) mit einem Telefon in GLPI ab. Der im MDM bekannte Benutzer gilt als der auf dem Telefon gesehene Benutzer: Die Regeln „Tatsächlicher Benutzer weicht ab“ und „Gerät in Betrieb ohne Benutzer“ nutzen ihn.

- **Samsung Knox Manage**: Legen Sie in Knox Manage einen API-Client an (Setting › Open API) und geben Sie die Region des Servers (eu01 bis eu07, us01, us02, ap01, ap02 oder eine andere https-Adresse), die Client-ID gefolgt von @ und dem Namen des Tenants sowie das Passwort ein (mit dem Schlüssel von GLPI verschlüsselt gespeichert). „Verbindung testen“ zeigt die Anzahl der Geräte und die von Ihrem Server gesendeten Felder, um zu prüfen, dass IMEI, Seriennummer und Benutzer gelesen werden. Die Geräte werden jede Nacht vor der Analyse oder auf Anfrage neu gelesen.
- **Aus einem MDM exportierte Datei** (Headwind, TinyMDM oder andere): Importieren Sie eine CSV-Datei (Trennzeichen ; oder ,). Die Spalten werden über ihre Namen erkannt: IMEI, Seriennummer, Modell, Benutzer (Login oder E-Mail), Telefonnummer, letzte Synchronisierung. Ein neuer Import ersetzt die Liste.
- **Microsoft Intune (mit AccessLife)**: Intune wird mit der Anwendung einer Microsoft-365-Verbindung von AccessLife gelesen; in AssetMatch wird nichts gespeichert. Die Anwendung benötigt die Berechtigung `DeviceManagementManagedDevices.Read.All` (Microsoft Graph, Anwendung, Zustimmung eines Administrators). Telefone werden über IMEI oder Seriennummer zugeordnet, Computer über die Seriennummer: der Benutzer in Intune zählt als Hinweis für die Vorschläge.

Eine Verbindung gehört zur aktiven Einheit und kann ihre Untereinheiten abdecken. Auf der Seite Geräte und der Seite einer Person kennzeichnet ein Abzeichen „MDM“ die verwalteten Telefone.

## Monatsbericht

Der PDF-Bericht zeigt für eine Einheit und ihre Untereinheiten: die Zahl der Geräte, offenen Anomalien und Vorschläge, die Datenqualität, die Entwicklung über sechs Monate (letzte Analyse jedes Monats), die offenen Anomalien nach Prüfung und die neuesten hohen Anomalien. Er übernimmt Logo, Farbe und Namen der Organisation aus den Übergabeprotokollen.

Er lässt sich jederzeit über das Dashboard herunterladen („PDF-Bericht“). Die automatische Aktion „Monatsbericht der Geräte“ sendet ihn außerdem am 1. jedes Monats an die in der Konfiguration der Einheit gewählten Adressen (Absender: die Administratoradresse von GLPI).

## Rechte

Das Recht „Bestandsabgleich“ wird in den GLPI-Profilen eingestellt (Verwaltung › Profile):

- **Lesen**: Dashboard, Personen, Geräte, Anomalien, Verlauf und Registerkarten der Formulare;
- **Schreiben**: zusätzlich korrigieren, zurückstellen, Tickets erstellen, die Analyse starten, konfigurieren und die Zugriffe nach Person verwalten.

**Zugriffe nach Person** (Konfiguration › Zugriffe nach Person) geben einer Person eine Stufe, die die ihres Profils ersetzt.

## Lizenz

Das Plugin funktioniert mit einem Lizenzschlüssel, der unter Konfiguration › Lizenz eingegeben wird. Ohne gültigen Schlüssel öffnet sich nur diese Seite.
