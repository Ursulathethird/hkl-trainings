# HKL Trainings – Trainingskalender mit Anmeldung

Kleines WordPress-Plugin für die Historische Kampfkunst Luzern. Keine externen Dienste, keine Kosten, alle Daten bleiben in der eigenen WordPress-Datenbank.

## Neu in Version 2.38

- **Jahresrechnung einzeln verschicken:** Unter «Jahresrechnung», Schritt 3, gibt es neben der Testmail neu «Echte Mail an ein einzelnes Mitglied». Sie geht mit echtem Anmelde- und Austrittslink an dieses eine Mitglied und wird als verschickt markiert, sodass der spätere Versand an alle es auslässt. Praktisch zum Testen mit einem Testmitglied oder für Nachzügler. Alle anderen Mitglieder bleiben unberührt.

## Neu in Version 2.37

- **Austrittslink in der Jahresrechnung:** Neuer Platzhalter {abmeldelink} mit einem persönlichen Link zum Austritt aus dem Verein. Er funktioniert ohne Login, auch bei schon aktivierten Konten, und macht den Anmeldelink nicht ungültig.
- Der Link öffnet nur eine Bestätigungsseite, weil Mailprogramme Links teils automatisch aufrufen. Erst nach Häkchen und Klick auf «Austritt bestätigen» wird das Benutzerkonto gelöscht.
- Beim Austritt werden unbezahlte Beitragsrechnungen des laufenden und des kommenden Jahres storniert. Rechnungen aus früheren Jahren, teilweise bezahlte oder von Hand geänderte Beiträge und andere offene Posten (z. B. Shop) bleiben stehen und werden in der Mail an den Kassier aufgeführt. Bezahlte Posten bleiben in der Buchhaltung. Kassier und Vorstandsadresse bekommen bei jedem Austritt eine Mail.
- Konten von Vorstand, Kassier und Administratoren lassen sich so nicht löschen.
- Beim Löschen eines Kontos wird auch eine hochgeladene Einwilligung der Eltern gelöscht.

## Neu in Version 2.36

- **Ehrenmitglieder und 100 % Ermässigung:** Wer nichts bezahlt, erhält trotzdem eine Beitragsrechnung über CHF 0. Sie gilt sofort als erledigt, wird also nie fällig, nie gemahnt und zeigt kein TWINT und keine QR-Rechnung.
- Diese Mitglieder bekommen auch die Jahresrechnungs-Mail samt persönlichem Anmeldelink, mit demselben Text wie alle anderen. Der Zahlungsteil fällt automatisch weg: Sätze mit {rhythmus} und Absätze mit {link}, {betrag}, {faellig}, {summe}, TWINT, QR-Rechnung oder Raten. In der Rechnungsliste steht «CHF 0.00, nichts zu bezahlen».
- Eine Rechnung über CHF 0 sperrt spätere Anpassungen nicht (Ermässigung oder Rhythmus ändern).

## Neu in Version 2.35

- **Zahlungsrhythmus nachträglich ändern**: Wechselt ein Mitglied (oder der Kassier) den Rhythmus, wird die noch offene Beitragsrechnung des laufenden und des nächsten Jahres automatisch neu aufgeteilt. Der Jahresbeitrag bleibt gleich, die Jahresrechnungs-Mail wird nicht nochmals verschickt. Unverändert bleibt eine Rechnung, wenn sie bezahlt ist, ihr Betrag geändert wurde (z.B. Teilzahlung) oder das Mitglied schon «Mit TWINT bezahlen» angetippt bzw. die QR-Rechnung geöffnet hat. Dann gilt der neue Rhythmus ab der nächsten Rechnung.

## Neu in Version 2.34: Anmeldelink in der Jahresrechnung

- Neuer Platzhalter **{anmeldelink}** im Mailtext der Jahresrechnung: persönlicher Link zum Anmeldebogen für Mitglieder, deren Konto noch nicht aktiviert ist. Bei Mitgliedern mit aktiviertem Konto fällt der ganze Absatz mit dem Platzhalter weg.
- Der Link wird erst beim echten Versand erzeugt. Die Testmail zeigt nur einen Platzhalter, damit kein Link ungültig wird (jeder neue Link ersetzt den vorherigen).

## Neu in Version 2.33: Ganzer Anmeldebogen über den persönlichen Link

- Der persönliche Link aus der Jahresrechnung führt jetzt zum **ganzen Anmeldebogen**: Personalien, Notfallkontakt, medizinische Hinweise, Passwort, Ausrüstung und Teilnahmebedingungen (bei unter 18 mit Einverständnis der erziehungsberechtigten Person). Erst danach ist das Konto aktiv.
- Was schon bekannt ist (Name, E-Mail und optional Adresse, Geburtsdatum, Telefon, Notfallkontakt aus dem Import), ist **vorausgefüllt** und kann vom Mitglied korrigiert werden.
- Der Import unter **Benutzer › Mitglieder einladen** versteht mit Kopfzeile zusätzliche Spalten: *Strasse, PLZ, Ort, Geburtsdatum, Telefon, Notfallkontakt, Notfalltelefon*. Bei bestehenden Konten werden nur leere Felder ergänzt.
- Der Vorstand erhält nach jeder abgeschlossenen Anmeldung eine Mail «Anmeldung abgeschlossen» mit der vCard. Bestehende Mitglieder (Häkchen beim Import) erhalten weiterhin keine Willkommensmail.
- Bereits verschickte Links funktionieren weiter und führen ebenfalls zum ganzen Bogen.
- **Vereinsstatuten**: Unter *Benutzer › Beitrittslink* lässt sich die Adresse des Statuten-PDFs eintragen. Dann zeigt der Anmeldebogen (Beitrittslink und persönlicher Link) einen Abschnitt «Vereinsstatuten» mit Link und dem Pflicht-Häkchen «gelesen und akzeptiert». Datum der Zustimmung steht im Benutzerprofil. Feld leer = kein Statuten-Häkchen.
- **Einwilligung der Eltern (unter 18, Statuten Art. 5)**: Der Anmeldebogen verlinkt bei unter 18 ein Formular zum Ausdrucken (vorausgefüllt, wenn eingeloggt). Das unterschriebene Formular lädt das Mitglied unter «Mein Konto» als PDF oder Foto hoch (der Vorstand erhält eine Mail), oder der Vorstand lädt es im Benutzerprofil hoch (Benutzer › bearbeiten › «Einwilligung der Eltern»). Die Dateien liegen geschützt in `wp-content/uploads/hkl-privat/` (nicht in der Mediathek) und sind nur für das Mitglied selbst und den Vorstand abrufbar. Die Anmeldung wird dadurch nicht blockiert.

## Neu in Version 2.32

- In der Bibliothek steht der Reiter **«📖 Compendium»** jetzt zuerst und öffnet sich als Startansicht. «📚 Bücher & Dokumente» ist der zweite Reiter.
- Die beiden Reiter sehen jetzt aus wie die Reiter im Trainingsforum.

## Neu in Version 2.31: Compendium in der Bibliothek

- Compendium und Bibliothek sind jetzt **eine Seite** mit einem Menüpunkt «Bibliothek». Oben wechselt man zwischen den Reitern **«📚 Bücher & Dokumente»** und **«📖 Compendium»**.
- Alle Bücher, Dokumente und Begriffe bleiben unverändert erhalten.
- Alte Links auf die frühere Compendium-Seite (auch mit Sprungmarke auf einen Begriff) leiten automatisch auf den Compendium-Reiter der Bibliothek weiter.

## Neu in Version 2.30: Compendium-Erklärung als Fenster im Trainingsforum

- Der 📖-Knopf neben einem Thema öffnet die Erklärung aus dem Compendium jetzt in einem kleinen Fenster auf derselben Seite (mit Bild und Video-Link, falls vorhanden). Über «📖 Im Compendium öffnen» geht es bei Bedarf zur ganzen Seite.
- Der Knopf erscheint auch, wenn das Thema nur ähnlich heisst oder nur ein Teil übereinstimmt, z. B. «Hände drücken» → Hende drücken, «Zwerch» → Zwerchhau, «Winden am Schwert» → Winden, «Vom Dach» → Vom Tag.

## Neu in Version 2.28.1

- Unter «Mein Konto» steht das Häkchen «💬 WhatsApp im Menü ausblenden» jetzt direkt unter dem Kasten mit der WhatsApp-Einladung.

## Neu in Version 2.28: Wissensstand Langschwert und Langes Messer

- Der Reiter «Mein Wissensstand» heisst neu **«⚔️ Wissensstand Langschwert»**. Daneben gibt es den Reiter **«🗡️ Wissensstand Langes Messer»** mit eigener Themenliste und eigenem Notizfeld.
- Die Messer-Liste ist zu Beginn leer. Der Vorstand legt dort mit «➕ Neues Kapitel» die ersten Kapitel und Themen an, genau wie beim Langschwert.
- In der Trainerübersicht steht bei jedem Thema, zu welcher Waffe es gehört. Das alte Textfeld «Themenliste bearbeiten» ist entfallen, Themen werden nur noch direkt in den Wissensstand-Reitern verwaltet.

## Neu in Version 2.27: WhatsApp im Menü ausblenden

- Unter **«Mein Konto»** gibt es den Abschnitt **Menü** mit dem Häkchen «💬 WhatsApp im Menü ausblenden». Es ist standardmässig nicht gesetzt. Wer es setzt, sieht den WhatsApp-Eintrag nicht mehr im Menü des Mitgliederbereichs. Der Kasten mit dem Gruppenlink unter «Mein Konto» bleibt.

## Neu in Version 2.26: Compendium-Links im Trainingsforum

- Hat ein Thema im Wissensstand einen gleichnamigen Begriff im Compendium, steht daneben ein 📖-Knopf, der direkt zur Erklärung springt. Das gilt auch für das Thema bei Vorschlägen und Fragen.
- Neue Themen **Hende drücken** und **Fühlen** im Kapitel Stücke und Handarbeit.

## Neu in Version 2.25: Stücke im Wissensstand

- Neues Kapitel **Stücke und Handarbeit** im Wissensstand mit Versetzen, Absetzen, Ansetzen, Duplieren und Mutieren. Bereits selbst erfasste Themen bleiben erhalten.

## Neu in Version 2.24: Themen im Wissensstand selbst verwalten

- Die Themenliste unter **«🎯 Mein Wissensstand»** wurde aufgeräumt. Sie enthält zum Start nur noch das Kapitel **Meisterhäue** mit Zornhau, Krumphau, Zwerchhau, Schielhau und Scheitelhau.
- Der Vorstand (Trainingsverwaltung, Kassier, Shop) verwaltet Themen direkt auf der Seite: **➕ Thema zu «…» hinzufügen** unter jedem Kapitel, **➕ Neues Kapitel** am Schluss, ✏️ neben einem Thema zum Umbenennen, Verschieben in ein anderes Kapitel oder Löschen, ✏️ neben einer Kapitelüberschrift zum Umbenennen.
- Beim Umbenennen bleiben die Einschätzungen der Mitglieder erhalten.

## Neu in Version 2.23.1: Anonym posten im Trainingsforum

- Vorschläge, Fragen und Antworten lassen sich mit dem Häkchen **«🕶️ Anonym»** veröffentlichen. Statt des Namens steht dann «Anonym», für alle inklusive Trainerteam. Wer selbst gepostet hat, sieht «Anonym (du)» und kann den Beitrag weiterhin löschen.

## Neu in Version 2.23: Trainingsforum und Wissensstand

Neue Seite **«🗣️ Trainingsforum»** im Mitgliederbereich (nur für eingeloggte Mitglieder), wird beim Update automatisch angelegt.

- **💬 Vorschläge & Fragen:** Mitglieder schlagen Trainingsinhalte vor oder stellen Fragen, optional mit Thema. Andere geben mit 👍 «Will ich auch» ihre Stimme und können antworten. Fragen lassen sich als «🔒 Nur Trainerteam» markieren. Das Trainerteam setzt den Status (Offen, Geplant, Erledigt), Antworten vom Trainerteam sind hervorgehoben. Eigene Beiträge und Antworten kann man löschen.
- **🎯 Mein Wissensstand:** Jedes Mitglied schätzt sich pro Thema ein (Noch nie gemacht, Kenne ich, Klappt im Drill, Klappt im Freifechten), markiert mit ⭐, was es als Nächstes lernen möchte, und kann Notizen und Fragen ans Trainerteam festhalten. Nur das Mitglied selbst und das Trainerteam sehen diese Angaben.
- **📊 Trainerübersicht** (Trainingsverwaltung und Administrator): Pro Thema Ø Stand, Nachholbedarf (wie viele höchstens «Kenne ich») und wie gefragt es ist (⭐ plus Stimmen für offene Vorschläge), sortierbar. Darunter offene Fragen und eine farbige Tabelle mit dem Stand jedes Mitglieds inkl. Notizen (📝).
- Die Themenliste (rund 25 Themen von Grundlagen über Meisterhäue bis Freifechten) lässt sich in der Trainerübersicht unter **⚙️ Themenliste bearbeiten** anpassen, eine Zeile pro Thema im Format `Gruppe | Thema`.

## Neu in Version 2.22: Moderne Begriffe im Compendium

- Neue Kategorie **«Moderne Begriffe»** mit 22 Einträgen aus der heutigen HEMA-Trainingssprache, u. a. Inside, Outside, Shallow Target, Deep Target, Measure, Tempo, Afterblow, Fechtschritt, Kreuzschritt, Passier- und Nachstellschritt.
- Bereits gespeicherte oder geänderte Begriffe bleiben unverändert, die neuen werden einmalig ergänzt.

## Neu in Version 2.21: Bilder und Links im Compendium

- Der Vorstand kann bei jedem Begriff ein Bild (Link oder Upload) und einen Link, z. B. zu einem Video, hinterlegen.
- Neben dem Begriff erscheint dann ein kleiner Knopf: 🖼️ öffnet das Bild in einem Fenster, ▶️ öffnet das Video, 🔗 einen anderen Link. Bilder werden nie direkt eingeblendet.
- Ohne Bild oder Link erscheint auch kein Knopf.

## Neu in Version 2.20: Compendium

- Neue Seite **«📖 Compendium»** im Mitgliederbereich (nur für eingeloggte Mitglieder): rund 60 Begriffe aus der Fechtlehre Johannes Liechtenauers mit kurzer Erklärung, gegliedert in Grundbegriffe, Huten, Meisterhäue, Häue und Schnitte, Stücke und Handarbeit sowie Fechtarten.
- Suchfeld und Filter nach Kategorie.
- Vorstandsmitglieder (Trainingsverwaltung, Kassier, Shop) können Begriffe direkt auf der Seite erfassen, bearbeiten und löschen. Neue Kategorien entstehen, sobald man einen neuen Namen einträgt.
- Die Seite wird beim Update automatisch angelegt und erscheint im Menü.

## Neu in Version 2.19.1: Keine Willkommensmail für bestehende Mitglieder

- Unter **Benutzer › Mitglieder einladen** ist beim Import das Häkchen **«Bestehende Mitglieder»** standardmässig gesetzt. So importierte Mitglieder erhalten keine Willkommensmail, auch wenn sie ihr Konto später über den Link in der Jahresrechnung aktivieren.
- Alle Konten, die schon vor der Willkommensmail existierten, erhalten sie ebenfalls nie.
- Die Willkommensmail geht nur an wirklich neue Mitglieder (Beitrittsformular oder Import ohne Häkchen).
- Der Import selbst verschickt weiterhin keine E-Mails. Die Jahresrechnung löst du wie bisher selbst aus.

## Neu in Version 2.19: Ausverkaufte Artikel werden archiviert

- Fällt die Stückzahl eines Artikels auf 0 (z. B. durch eine bestätigte Reservation), sehen die Mitglieder ihn nicht mehr.
- Der Vorstand findet ihn unten im Shop unter **📦 Archiv: ausverkaufte Artikel**. Neue Stückzahl eintragen und «↩ Wieder in den Shop» klicken, schon ist er wieder sichtbar. Bearbeiten (Preis, Bild usw.) geht dort ebenfalls.
- Artikel ohne gezählte Stückzahl (Lager leer) und Artikel «Auf Bestellung» werden nie archiviert.

## Neu in Version 2.18: Shop direkt auf der Website verwalten

- Im Shop (Vorstand) gibt es oben drei Knöpfe: **➕ Artikel erfassen**, **💲 Preise & Lager** und **📝 Hinweistext & Mail**. Alles öffnet sich direkt auf der Shop-Seite, das WordPress-Dashboard braucht es nicht mehr.
- Jede Artikelkarte hat unten **✏️ Artikel bearbeiten**: Name, Preis, Grössen, Lager, Verfügbarkeit, Beschreibung, Bild, Reihenfolge und Löschen (Papierkorb).
- **💲 Preise & Lager** zeigt alle Artikel in einer Liste, alle Preise und Stückzahlen lassen sich auf einmal speichern. Preise wie «15» oder «17,5» werden automatisch zu 15.00 bzw. 17.50.
- **Bild-Link:** Statt ein Foto hochzuladen, kann man die Bildadresse oder einfach den Link zur Produktseite des Herstellers einfügen. Das Plugin sucht dort das Produktbild. Das Bild bleibt beim Hersteller und wird nur angezeigt. Ändert der Hersteller seine Seite, kann das Bild verschwinden, dann einfach einen neuen Link eintragen oder ein Foto hochladen.

## Neu in Version 2.17: Willkommensmail und WhatsApp-Gruppe

- Neuer Reiter **«✉️ Willkommensmail»** unter Mitglieder & Beiträge (auch im Backend unter Einstellungen › Willkommensmail): Betreff und Text bearbeiten, Vorschau mit dem eigenen Namen, Testmail an sich selbst.
- Die Willkommensmail geht automatisch an jedes neue Mitglied, sobald das Konto aktiv ist (Beitrittsformular oder Einladungslink). Jede Person erhält sie nur einmal. Abschaltbar mit einem Häkchen.
- Platzhalter: {vorname}, {nachname}, {email}, {login}, {kalender}, {konto}, {whatsapp}.
- Link zur WhatsApp-Gruppe im selben Reiter. Er erscheint nur eingeloggten Mitgliedern: als «💬 WhatsApp» im Menü des Mitgliederbereichs und als Kasten unter «Mein Konto». Öffentlich ist er nirgends sichtbar.

## Neu in Version 2.16.3

- Das Info-Fenster unten am Kalender öffnet sich jetzt direkt unter dem Knopf im Seitenfluss und wird nicht mehr abgeschnitten. Alle Turnhallen, Ausrüstungs-Icons und Hinweise sind vollständig sichtbar.
- Shop-Bilder und alle anderen Bilder im Mitgliederbereich werden direkt von der eigenen Website geladen. Autoptimize und ShortPixel bauen diese Seiten nicht mehr um, die Bilder erscheinen also auch ohne ShortPixel-Guthaben.

## Neu in Version 2.16: Zahlungsabgleich

Neuer Reiter **«💳 Zahlungseingänge»** unter Mitglieder & Beiträge (nur Kassier). Es wird nie Geld bewegt, das Plugin liest nur Zahlungseingänge und markiert Rechnungen als bezahlt.

- **Automatisch aus dem Vereins-Gmail:** Ein kleines Google-Apps-Script (Vorlage im Reiter unter «Automatik im Gmail einrichten», mit Adresse und Schlüssel schon ausgefüllt) liest alle 15 Minuten die TWINT- und LUKB-Benachrichtigungen und meldet sie der Website. Bearbeitete Mails bekommen im Gmail das Label «HKL-abgeglichen».
- **Zuordnung:** Steht die Rechnungsnummer in der Zahlung (TWINT-Nachricht «HKL123 …», QR-Referenz oder RF-Referenz) und stimmt der Betrag, wird die Rechnung automatisch als bezahlt markiert. Sonst schlägt das Plugin eine Rechnung vor (gleicher Betrag, wenn möglich gleicher Name), und du bestätigst mit «Verbuchen» oder wählst «Ignorieren». «Rückgängig» setzt eine Rechnung wieder auf offen.
- **camt.054 / camt.053:** Kontoauszug-Dateien aus dem LUKB E-Banking (XML oder ZIP) lassen sich hochladen. Bereits bekannte Zahlungen werden übersprungen.

## Neu in Version 2.15

- **Titelvorschläge:** Beim Erfassen oder Bearbeiten eines Termins erscheinen «Langes Messer» und «Langschwert» als Vorschlag, sobald man etwas Ähnliches tippt (z.B. «mes», «lang», «schwert»). Danach folgen bisher verwendete Titel. Auswahl per Klick oder Pfeiltasten und Enter.
- **Spezielle Termine** heben sich stärker ab: goldener Rahmen mit zusätzlichem schwarzem Rand, der Stern ist grösser, schwarz umrandet und ragt über die Ecke hinaus. So ist er auch auf gelben Terminen gut sichtbar.

## Neu in Version 2.14.2

- Produktbilder im Shop (und andere Bilder im Mitgliederbereich) werden wieder angezeigt, auch wenn ein Bildoptimierer wie ShortPixel die Bilder verzögert lädt.

## Neu in Version 2.14.1

- Das Diagramm «Erwartete Beitragszahlungen» zeigt unter jedem Monat zusätzlich den erwarteten Betrag in Franken.

## Neu in Version 2.14

- Ermässigungen gibt es nur noch in Prozent. Bisherige fixe Beträge wurden beim Update automatisch in die gleichwertige Prozent-Ermässigung umgerechnet. Prozentbeträge werden auf 5 Rappen gerundet.
- Das Jahr wird unter Mitglieder & Beiträge nur noch oben auf der Seite gewählt. Diese Auswahl gilt für alle Reiter, auch für «🧾 Jahresrechnung» und das Diagramm. Für die Jahresrechnung 2027 also oben 2027 wählen.
- In der Tabelle der Jahresrechnung steht neben der Ermässigung neu der Grund.

## Neu in Version 2.13.1

- Das Diagramm «Erwartete Beitragszahlungen» zeigt ab Juli das kommende Jahr (das Jahr der nächsten Jahresrechnung) und weist Mitglieder mit Eintritt unter dem Jahr aus, die nur anteilig zahlen.

## Neu in Version 2.13: Jahresrechnung, Zahlungsvorschau und Gutschriften

**Reiter «🧾 Jahresrechnung»** unter Mitglieder & Beiträge (nur Kassier), in vier Schritten:

1. **Prüfen und anpassen:** Alle aktiven Mitglieder des Jahres mit Jahresbeitrag, Zahlungsart (und ob das Mitglied sie selbst gewählt hat) sowie Ermässigung in Prozent. Alles direkt in der Tabelle änderbar.
2. **Rechnungen erzeugen:** Legt die erste Beitragsrechnung je nach Zahlungsart in den Zahlungen der Mitglieder an (ganzes Jahr, 1. Semester oder 1. Quartal). Die Ampel zeigt, ob bei allen eine Rechnung eingetragen ist. Änderungen in Schritt 1 führen bereits erzeugte, noch nicht verschickte Rechnungen automatisch nach.
3. **Text und Versandzeitpunkt:** Betreff und Text mit Platzhaltern ({vorname}, {jahresbeitrag}, {rechnungen}, {link} usw.), Datum und Uhrzeit. «Testmail an mich» zeigt, wie die Mail bei einem bestimmten Mitglied aussieht.
4. **Scharf stellen:** Erst danach verschickt die Website die Mails automatisch zum gewählten Zeitpunkt (Standard 1. Januar, 08:00). Scharf stellen geht nur, wenn bei allen Rechnungen eingetragen sind und keine Testrechnung mehr vorhanden ist. «Versand stoppen» ist bis zum Versand möglich.

Versendet wird über den Mailversand von WordPress. Damit die Mails über euren Gmail-Account gehen, das Plugin «WP Mail SMTP» mit Gmail einrichten und mit «Testmail an mich» prüfen.

**Diagramm «Erwartete Beitragszahlungen»** oben in Mitglieder & Beiträge: zeigt pro Monat, wie viel Prozent der Beiträge erwartet werden. Es rechnet bei jedem Aufruf neu, passt sich also an, wenn Mitglieder ihren Zahlungsrhythmus ändern, pausieren oder austreten.

**Gutschriften:** Im Reiter «➕ Posten / Gutschrift» «Gutschrift» wählen, z. B. für Rückzahlungen oder Entlohnungen. Das Mitglied sieht sie unter «Meine Zahlungen» als «Deine Gutschriften». Mit «✓ Ausbezahlt / verrechnet» abschliessen. In der Jahresrechnung erscheinen ausbezahlte Gutschriften als Aufwand «Gutschriften an Mitglieder».

## Neu in Version 2.12: Kalender neu bedienen

- **Monat oder Liste:** Oben rechts wechselst du mit «📅 Monat» und «☰ Liste» zwischen den Ansichten.
- **Termin anklicken öffnet die Details** direkt unter dem Kalender. Angemeldet wird erst dort mit dem grünen Knopf «Anmelden», ebenso «Abmelden», wenn du schon angemeldet bist. Ein Klick aufs Kästchen meldet nicht mehr sofort an.
- **Tag anklicken:** Mitglieder sehen alle Termine dieses Tages unter dem Kalender. Der Vorstand erfasst auf einem leeren Tag direkt einen neuen Termin (Datum ist schon ausgefüllt), auf einem Tag mit einem Termin öffnet sich gleich das Bearbeiten-Formular, bei mehreren Terminen erscheinen alle zur Auswahl.
- **Listenansicht schlicht:** Eine Zeile pro Termin (Datum, Zeit, Titel, Anzahl). Erst ein Klick hebt den Termin hervor und zeigt die Details.
- **Namen beim Darüberfahren:** Wer mit der Maus über die Ausrüstungs-Icons fährt, sieht die Namen der Angemeldeten. Wie bei «Wer kommt?» sehen die Namen nur Mitglieder, die selbst für diesen Termin angemeldet sind, und der Vorstand. Im öffentlichen Kalender bleiben es nur Zahlen und Icons.

## Neu in Version 2.11: Serien und spezielle Termine

- **Vorschau beim Erstellen einer Serie:** Sobald «Jede Woche» oder «Alle 2 Wochen» und ein Enddatum gewählt sind, erscheint die Liste aller Termine, die erstellt werden. Häkchen entfernen lässt einzelne Daten aus (Feiertage, Ferien). Dasselbe gilt im Backend unter Kalender › Serie erstellen.
- **Status «⭐ Speziell»:** Beim Erfassen und Bearbeiten ankreuzbar. Der Termin erscheint im Kalender gold eingerahmt mit einem Stern oben rechts.
- **Serientermine bearbeiten:** Beim Bearbeiten eines Serientermins wählst du, ob die Änderung nur für diesen Termin, für diesen und alle folgenden oder für alle Termine der Serie gilt. Wird das Datum verschoben, verschieben sich die anderen Termine um gleich viele Tage. Anmeldungen und Absagen einzelner Termine bleiben erhalten.
- **Serie löschen:** Bei jedem Serientermin gibt es «Ab hier löschen» und «Ganze Serie löschen». Gelöschte Termine landen im Papierkorb und lassen sich wiederherstellen.
- Bestehende Termine mit gleichem Titel, Wochentag, Beginn und Ort werden beim Update automatisch zu Serien zusammengefasst.

## Neu in Version 2.10.3

- Kalender › Serie erstellen › «Termine umbenennen»: gibt allen Terminen mit demselben Titel auf einmal einen neuen Namen. Anmeldungen bleiben erhalten.

## Neu in Version 2.10.2

- Der Info-Knopf steht im Monatskalender jetzt unten rechts, direkt unter dem Kalender.
- Helle Hallenfarben (z. B. Gelb) bekommen automatisch dunkle Schrift, damit die Termine lesbar bleiben.
- Buch-Leser: Knopf «⛶ Vollbild». Auf dem iPhone, wo der Browser kein echtes Vollbild erlaubt, öffnet sich das Buch über die ganze Seite ohne Werkzeugleiste; «✕ Vollbild beenden» führt zurück.

## Neu in Version 2.10.1

- «Login» steht jetzt auch im Handy-Menü, wenn man eingeloggt ist, und führt direkt in den Mitgliederbereich.

## Neu in Version 2.10

**App aufs Handy (repariert)**
- Der Knopf «📲 App» erscheint nur noch, wenn man eingeloggt im Mitgliederbereich ist.
- Bisher hat Chrome die Installation verweigert, weil das Website-Symbol nur 50 × 50 Pixel gross ist. Das Plugin erzeugt jetzt passende App-Symbole (180, 192 und 512 px) aus dem Vereinslogo. Auf Android öffnet der Knopf damit direkt den Dialog «App installieren», danach liegt das HKL-Symbol auf dem Startbildschirm.
- iPhone: Apple lässt Webseiten keine Symbole selbst ablegen. Der Knopf zeigt dort die Anleitung «Teilen › Zum Home-Bildschirm».

**«Mitglieder & Beiträge» neu gestaltet**
- Oben: Jahr wählen und Jahresrechnung öffnen. Darunter vier Kennzahlen: Mitgliederbeiträge (bezahlt von erwartet, mit Balken), Mitglieder (aktiv, pausiert, ehemalig), Überfällig und Ergebnis.
- Reiter: Mitglieder · Überfällig · Einnahmen & Ausgaben · Posten erfassen · Einstellungen.
- Mitgliederliste wie in «Finanzen»: pro Jahr gruppiert nach Aktiv, Pausiert/inaktiv, Ehemalig, mit den Spalten Erwartet, Bezahlt und Offen total.
- **Status pro Jahr:** Beim Mitglied für das gewählte Jahr Aktiv, Pausiert, Ehemalig oder Kein Mitglied wählen. Der Status gilt ab diesem Jahr, bis er wieder geändert wird; frühere Jahre bleiben unverändert. Nur aktive Mitglieder erhalten Beitragsrechnungen.
- Die Jahresrechnung zeigt zusätzlich die erwarteten und die bezahlten Mitgliederbeiträge des Jahres.

## Neu in Version 2.9: Kassier, Raten und Jahresrechnung

**Rolle «Kassier»**
- Neue Rolle «Kassier» (Benutzer › Profil › Rolle). Der Kassier hat alle Rechte des Vorstands und dazu als Einziger Zugang zu «Mitglieder & Beiträge» und den Zahlungen. Der übrige Vorstand sieht diese Seite nicht mehr. Administratoren behalten den Zugang.

**Zahlungsrhythmus**
- Unter «Meine Zahlungen» wählt jedes aktive Mitglied: jährlich, halbjährlich (Januar und Juli) oder vierteljährlich (Januar, April, Juli, Oktober). Der Jahresbeitrag bleibt gleich und wird aufgeteilt (auf 5 Rappen gerundet, die letzte Rate gleicht aus).
- Der Kassier sieht den Rhythmus als Abzeichen beim Mitglied und kann ihn unter «⚙️ Mitgliedschaft & Beitrag» ändern. Ein Wechsel passt eine noch offene Beitragsrechnung automatisch an (siehe Version 2.35).

**Seite «Mitglieder & Beiträge»**
- Oben wählt der Kassier das **Jahr**. Es gilt für die Zahlen, die Posten der Mitglieder (offene Posten werden immer gezeigt), Einnahmen/Ausgaben und die Jahresrechnung.
- **⚠️ Überfällige Rechnungen:** Liste aller offenen Rechnungen nach Fälligkeit, mit Tagen Verzug. Darunter aufklappbar: Rechnungen, die im gewählten Jahr zu spät bezahlt wurden.
- **📒 Einnahmen und Ausgaben:** Datum, Art, Kategorie, Betrag und Beschreibung erfassen (Kategorien wie in der bisherigen Jahresrechnung: Hallenmiete, Beschaffung Vereinsmaterial, Workshop usw.). Bezahlte Mitgliederbeiträge und andere Zahlungen von Mitgliedern zählen automatisch als Einnahmen (nach Zahlungsdatum).
- **🏦 Bilanz:** Kontostand des Vereinskontos per 31.12. (und Vorjahr) sowie Schulden eintragen. Das Plugin prüft, ob die Kontoveränderung zum Jahresergebnis passt.

**📄 Jahresrechnung für die Steuer**
- Pro Jahr eine Druckansicht im Aufbau der bisherigen Jahresrechnungen: Ertrag, Aufwand, Jahresgewinn/-verlust, Bilanz, Zusatzangaben und Unterschriftszeilen. «Drucken / als PDF speichern» erzeugt das PDF. Dazu gibt es die Buchungen des Jahres als CSV.

## Neu in Version 2.8

**2.8.5: Vorstand meldet Mitglieder an und ab**
- Bei jedem Training gibt es für den Vorstand neu «➕ Mitglied anmelden»: Mitglied auswählen (nur wer noch nicht angemeldet ist), Ausrüstung wählen oder «wie im Profil» lassen, «Anmelden».
- In «Wer kommt?» steht beim Vorstand neben jedem Mitglied ein ✕. Damit wird das Mitglied nach einer Rückfrage abgemeldet.
- Das geht auch bei vergangenen Trainings (zum Nachtragen), aber nicht bei abgesagten.


**2.8.1 bis 2.8.4: Geschützte PDFs in der Bibliothek**
- PDFs, die auf «📖 Nur zum Lesen» stehen, werden beim Update und bei jedem Speichern in den Ordner `uploads/hkl-geschuetzt/` verschoben (mit zufälligem Namenszusatz). Dieser Ordner ist für direkte Aufrufe gesperrt; die alten Datei-Adressen funktionieren nicht mehr.
- «📖 Lesen» öffnet einen eigenen Leser (PDF.js), der die Seiten als Bild zeigt. Es gibt keinen Download- und keinen Druckknopf, Rechtsklick und Drucken sind gesperrt, unten steht «Nur für Mitglieder · nicht weitergeben».
- Die PDF-Daten gibt es nur für eingeloggte Mitglieder, mit einem Schlüssel, der nur im Leser gilt.
- Steht der PDF-Link nur in der Beschreibung, übernimmt das Plugin ihn ins Feld «Adresse» und entfernt den offenen Link aus dem Text (ab 2.8.2).
- **Suche im Leser (ab 2.8.4):** Oben im Leser gibt es das Feld «🔍 Im Buch suchen». Es listet alle Treffer mit Seitenzahl und Textausschnitt; ein Tipp springt zur Stelle und markiert sie gelb, mit ‹ › oder Enter geht es zum nächsten Treffer. Gescannte Seiten ohne Textebene (z.B. ein Titelbild) lassen sich nicht durchsuchen.
- Ehrlich gesagt: Wer es unbedingt will, kann den Bildschirm abfotografieren. Weitergeben per Link oder Datei ist aber nicht mehr möglich.


- **Mitglieder-App aufs Handy:** Im Mitgliederbereich gibt es oben den Knopf «📲 App». Damit landet ein HKL-Symbol auf dem Startbildschirm, das direkt den Trainingskalender öffnet (falls nötig zuerst das Login).
- **Android (Chrome, Edge, Samsung Internet):** Ein Tipp auf «📲 App» installiert die App direkt, nach einer Bestätigung.
- **iPhone/iPad:** Apple erlaubt keine direkte Installation aus einer Webseite. Der Knopf zeigt deshalb eine kurze Anleitung: in Safari auf «Teilen» tippen, dann «Zum Home-Bildschirm».
- Die App öffnet sich ohne Browserleiste wie eine eigene App. Es werden keine Mitgliederdaten auf dem Handy zwischengespeichert, alles wird immer frisch vom Server geladen.
- Als App-Symbol wird das Website-Icon verwendet (Design › Customizer › Website-Informationen), sonst ein HKL-Ersatzsymbol.

## Neu in Version 2.7

- **TWINT** (2.7.2): Unter Zahlungen › QR-Rechnung kann der TWINT-Zahlungslink eingetragen werden. Mitglieder sehen dann bei jedem offenen Posten «Mit TWINT bezahlen». Ab 2.7.3 sind Betrag und Zahlungszweck schon ausgefüllt (z.B. «HKL14 Jahresbeitrag 2027», ohne Namen, wie TWINT es verlangt). Am Zweck im TWINT-Portal erkennst du den Posten; als bezahlt markieren musst du ihn von Hand.

- **Gäste**: Bei jedem Termin gibt es für den Vorstand «➕ Gast hinzufügen» (Name und Auswahl: Schnuppertraining (braucht Leihmaterial), Komplette Schutzausrüstung, Nur Maske und Handschuhe oder Keine Ausrüstung (braucht Leihmaterial)). Schnuppertraining erscheint mit der blauen Feder, besuchende Gäste mit dem Icon ihrer Ausrüstung. In «Wer kommt?» stehen sie mit dem Vermerk «Gast»; das ✕ entfernt einen Gast wieder.
- **Bibliothek**: Oben steht ein Hinweis, dass die Dokumente nur für Mitglieder sind und nicht weitergegeben werden dürfen. Neu ist jedes Dokument standardmässig «📖 Nur zum Lesen»: PDFs aus der Mediathek öffnen sich im Mitgliederbereich zum Lesen, ohne «Öffnen»-Link und ohne dass die Datei-Adresse sichtbar ist; nur eingeloggte Mitglieder bekommen die Datei. Abschaltbar pro Dokument.
  Ehrlich: Ganz verhindern lässt sich das Speichern nicht. Wer ein PDF lesen kann, kann es auch abfotografieren, drucken oder über Umwege speichern. Der Schutz hält Gelegenheits-Weitergabe ab, nicht Absicht.
- **Termine importieren (iCal)**: Trainings › «Import (iCal)». Abo-Adresse eines Kalenders einfügen (z.B. SpielerPlus), Vorschau mit Titel und Turnhalle pro Terminart prüfen, importieren. Doppelte werden übersprungen.
- **Kalender** und Monatsauswahl stehen jetzt genau in der Mitte. Die drei Ausrüstungs-Icons sind gleich gross. Der Menüpunkt heisst nur noch «Login».

- **Teilnahmebedingungen** (2.7.4): «Verhaltensregeln», «Materialregelungen» und «Rechtliches» erscheinen als Zwischentitel, Aufzählungen als Liste. Im Haftungssatz steht neu «Der Verein Historische Kampfkunst Luzern». Die geänderte Fassung erhält automatisch eine neue Fassungsnummer; bisherige Zustimmungen bleiben mit ihrer alten Fassung gespeichert.

- **Gesamtzahl im Kalender** (2.7.6): Jedes Training zeigt vor den Icons ein weisses Feld mit Personen-Symbol und der Gesamtzahl aller Angemeldeten inklusive Gäste (auch «0»).

## Automatische Updates (ab 2.6.1)

Das Plugin holt neue Versionen selbst von GitHub (Repository «Ursulathethird/hkl-trainings», Zweig «main»). Unter Plugins erscheint dann «Neue Version verfügbar» wie bei jedem anderen Plugin. Klicke einmal bei «HKL Trainings» auf «Automatische Aktualisierungen aktivieren», dann installiert WordPress neue Versionen von selbst. Es werden nur Programmdateien geladen, keine Daten verschickt.

## Neu in Version 2.6

- **Termine absagen**: Vorstandsmitglieder klicken bei einem Termin auf «Absagen» (mit Rückfrage). Der Termin erscheint dann grau und durchgestrichen im Kalender, Icons und die Liste «Wer kommt?» verschwinden, und niemand kann sich mehr anmelden. Mit «Wieder ansetzen» lässt sich das rückgängig machen. Die Angemeldeten werden nicht automatisch benachrichtigt.
- **Knöpfe mit mehr Kontrast**: Anmelden grün, Abmelden und Löschen rot umrandet, Absagen orange, Bearbeiten blau umrandet, Monatspfeile blau. Die Farben gelten unabhängig vom Theme.
- **Mitglieder-Login immer im Menü**: Der Eintrag «Mitglieder-Login» bleibt auf der öffentlichen Website sichtbar. Wer schon eingeloggt ist, kommt damit direkt zum Trainingskalender im Mitgliederbereich.

## Neu in Version 2.5

- **Vorstands-Leiste in Bibliothek und Shop**: Vorstand und Administratoren sehen oben «➕ Dokument / Link erfassen» bzw. «➕ Artikel erfassen», dazu «Alle … verwalten», Rubriken bzw. Hinweistext. Bei jedem Eintrag steht «✏️ bearbeiten». Mitglieder sehen davon nichts.
- **«Dashboard ↗»** im Mitglieder-Menü (nur Vorstand und Administratoren) führt direkt ins WordPress-Dashboard.

## Neu in Version 2.4

- **Icons direkt im Kalender**: Jedes Kalenderkästchen zeigt die Ausrüstung der Angemeldeten als Icons (pro Ausrüstungsart ein Icon mit Anzahl davor, z.B. «2×», immer in der Reihenfolge Vollmontur, Maske + Handschuhe, Leihausrüstung).
- **Info-Knopf «ⓘ Info»** über dem Kalender: Popup mit Turnhallen-Farben (mit Adresse), Ausrüstungs-Icons und, im Mitgliederbereich, der Anleitung zur Ein-Klick-Anmeldung.
- **Neue Icons** im einheitlichen Stil: weisses Objekt im farbigen Kreis – Brustharnisch (grün, nach deiner Vorlage), Fechtmaske (gelb), Kleiderbügel (rot).

## Neu in Version 2.3

- **Nach dem Login** landet man direkt im Kalender «Trainings & Anmeldung».
- **Ein-Klick-Anmeldung**: Im Monatsraster ein Training anklicken = sofort angemeldet mit der eigenen Standardausrüstung. Angemeldete Trainings tragen einen grünen Haken. Ein Klick auf ein angemeldetes Training öffnet die Details (andere Ausrüstung für diesen Tag oder Abmelden). Ohne festgelegte Standardausrüstung führt der Klick zu den Details.
- **Mein Konto** enthält nur noch: Standardausrüstung, E-Mail-Adresse ändern (mit Passwort bestätigen; offene Posten wandern mit, WordPress informiert die alte Adresse) und Passwort ändern.
- **Roter Punkt** beim Menüpunkt «Zahlungen», solange etwas offen ist.
- **Shop**: Kein Platzhalter-Icon mehr bei Produkten ohne Bild. Mitglieder bestätigen mit «✓ Artikel erhalten», alternativ markiert der Vorstand «Als erhalten markieren». Erledigte und abgelehnte Anfragen stehen beim Vorstand unter «📜 Vergangene Transaktionen anzeigen», mit Betrag und Zahlungsstand.

## Eigenes Layout für den Mitgliederbereich (ab 2.1)

Alle Seiten «Nur für Mitglieder» und die Login-Seite erscheinen in einem eigenen, schlichten Layout ohne Kopf, Menü und Fuss des Themes. Oben steht der Vereinsname (mit Website-Icon, falls unter Design › Customizer gesetzt) und rechts ein gut sichtbarer Knopf **Abmelden**. Darunter liegt ein eigenes Menü nur mit den Mitgliederbereichen: Trainings, Zahlungen, Bibliothek, Shop, für den Vorstand «Mitglieder & Beiträge», weitere eigene Mitgliederseiten und Mein Konto. Auf dem Handy lässt sich das Menü seitlich wischen. Die öffentliche Website bleibt unverändert. Abschalten lässt sich das Layout unter **Einstellungen › Allgemein › Mitgliederbereich**.

## Neu in Version 2.0

- **Zwei Kalender**: Die öffentliche Seite (z.B. «Trainingszeiten», `[hkl_kalender]`) zeigt Termine und die Ausrüstungs-Icons, aber keine Namen, keine Anmeldeknöpfe und keinen Login-Link. Angemeldet wird im Mitgliederbereich auf der neuen Seite **«Trainings & Anmeldung»** (`/mitglieder-kalender/`, `[hkl_kalender bereich="mitglieder"]`). Dort ist auch «➕ Termin erfassen» für den Vorstand. Der Kalender nutzt die ganze Bildschirmbreite (bis 1400 px, auch wenn das Theme eine schmale Inhaltsspalte hat) und ist zentriert.
- **Wer kommt?** Die Namen sieht nur, wer selbst für diesen Termin angemeldet ist, dazu der Vorstand.
- **Login im Menü**: Besucher sehen im Hauptmenü «Mitglieder-Login» (wird automatisch ergänzt, falls er fehlt). Eingeloggte sehen auf der öffentlichen Website keinen Mitglieder-Reiter; Mitgliederseiten erscheinen nie im öffentlichen Menü.
- **Neue Turnhalle** direkt beim Termin erfassen: Turnhalle «➕ Neue Turnhalle erfassen …» wählen, Name, Adresse und Farbe eintragen.
- **Bibliothek** mit Suche, Anzahl Dokumente und eingeblendeter Vorschau («👁 Vorschau») für PDFs, Bilder und Google-Drive/Docs-Links.
- **Shop mit Reservation**: Stückzahl pro Produkt, Mitglieder reservieren mit Menge, Grösse und Nachricht. Die Anfrage geht per E-Mail an schwertkampf.luzern@gmail.com (änderbar unter Shop › Hinweistext). Der Vorstand sieht die Anfragen oben im Shop: «Bestätigen» reduziert die Stückzahl und erstellt die Rechnung beim Mitglied (fällig in 30 Tagen), «Ablehnen» schliesst die Anfrage. Mitglieder sehen den Stand unter «Meine Anfragen». Es wird keine automatische Mail an das Mitglied geschickt.
- **QR-Rechnung** pro offenem Posten unter «Meine Zahlungen» (Swiss QR, mit Drucken-Knopf). Einmalig unter **Zahlungen › QR-Rechnung** IBAN (oder QR-IBAN) und Vereinsadresse eintragen, vorher bleibt die Funktion ausgeblendet. Die Referenz (RF… bzw. QR-Referenz) erscheint auf dem Kontoauszug und zeigt, welcher Posten bezahlt wurde.
- **Mitglieder & Beiträge**: Die Liste zeigt nur Name, Ermässigung und offenen Betrag. Kontakt und Posten erscheinen per Klick. Neu ist die Ermässigung in Prozent (z.B. 50%), und Bestellungen sind standardmässig in 30 Tagen fällig.

## Was es kann

- **Monatsansicht**: `[hkl_kalender]` zeigt jeweils einen ganzen Monat als Raster (Mo–So) mit ‹ › zum Blättern und «Heute». Jeder Termin erscheint als farbiges Kästchen (Farbe der Halle, Events violett). Ein Klick darauf springt zur Detailkarte unter dem Raster, wo sich Mitglieder anmelden. Eigene Anmeldungen sind umrandet, die Zahl im Kästchen zeigt (nur für Mitglieder) die Anzahl Angemeldeter. Auf dem Handy zeigt das Raster nur die Uhrzeiten. Die frühere Listenansicht gibt es weiterhin mit `[hkl_kalender ansicht="liste"]`.
- **Öffentlicher Kalender** (Shortcode `[hkl_kalender]`): Termine mit Datum, Zeit, Ort, Hinweis und Ausrüstungs-Icons (nur Anzahlen). Ohne Icons: `[hkl_kalender icons_oeffentlich="nein"]`.
- **Anmeldung für Mitglieder**: auf der Seite «Trainings & Anmeldung» im Mitgliederbereich. Pro Termin lässt sich die Ausrüstung für diesen Tag wählen, der eigene Standard ist vorausgewählt.
- **Ausrüstungsstatus**: Jedes Mitglied legt seinen Standard fest
  - weisser Brustharnisch im grünen Kreis: volle Schutzausrüstung
  - weisse Fechtmaske im gelben Kreis: nur Maske und Handschuhe
  - weisser Kleiderbügel im roten Kreis: keine Ausrüstung, braucht Leihausrüstung

  Der Standard ist bei jeder Anmeldung vorausgewählt und lässt sich pro Training überschreiben (z.B. «diesmal brauche ich Leihhandschuhe»).
- **Icons in der Anzahl der Anmeldungen**: 3 Leute mit Leihbedarf = 3 rote Icons. Ab 16 pro Kategorie wird auf «Icon + Zahl» verkürzt.
- **Backend für den Vorstand**: Menüpunkt «Kalender» mit Liste (Datum, Art, Ort, Anmeldungen), Namensliste pro Termin, Absagen per Häkchen und «Serie erstellen» (z.B. jeden Donnerstag 19:30–21:30 von Januar bis Juni).
- **Turnhallen mit Farbe**: Unter **Kalender › Turnhallen** jede Halle mit Farbe und Adresse erfassen. Trainings erhalten im Kalender einen farbigen Rand in der Farbe ihrer Halle, oben steht eine Farblegende.
- **Events und Turniere**: Beim Termin «Art: Event / Turnier» wählen. Events sind violett markiert, können mehrtägig sein (Datum bis) und zeigen einen Link «Website des Veranstalters». Mitglieder können mit «Ich nehme teil» ihre Teilnahme angeben. Events werden 52 Wochen im Voraus angezeigt, Trainings 8 Wochen.

- **Vereins-News** (Shortcode `[hkl_news]`): Der Vorstand schreibt unter **News › News schreiben** Mitteilungen. Pro News wählbar: 🔒 nur für eingeloggte Mitglieder (Standard) oder 🌐 öffentlich, plus 📌 «oben anheften». Besucher sehen nur öffentliche News. Es werden 5 News pro Seite angezeigt (`[hkl_news anzahl="10"]`), ältere sind über «Ältere News» erreichbar. Tipp: `[hkl_news anzahl="3"]` über `[hkl_kalender]` auf dieselbe Seite setzen.

- **Termine direkt im Kalender verwalten (Vorstand)**: Eingeloggte Vorstandsmitglieder sehen oberhalb des Kalenders «➕ Termin erfassen». Dort erfassen sie Trainings oder Events. Ein Training kann man **jede Woche oder alle 2 Wochen bis zu einem Datum** wiederholen lassen (max. 1 Jahr), dann entstehen alle Termine auf einmal. Unter jedem Termin stehen für den Vorstand die Knöpfe «Bearbeiten», «Absagen» bzw. «Wieder ansetzen» und «Löschen» (landet im Papierkorb und lässt sich im Backend wiederherstellen), dazu die aufklappbare Liste der Teilnehmenden. Ins WordPress-Backend muss der Vorstand dafür nicht.

- **Mitglieder-Login** (Shortcode `[hkl_login]`): Das Plugin legt die Seite «Mitglieder-Login» (Adresse `/login/`) automatisch an. Login mit E-Mail und Passwort im Design der Website, «Angemeldet bleiben» ist vorausgewählt, dazu «Passwort vergessen?». Nach 10 Fehlversuchen ist das Login für 15 Minuten gesperrt. Eingeloggte sehen dort «Mein Konto»: Link zum Kalender, Ausrüstung ändern, Passwort ändern, Abmelden. Alle Login-Links im Kalender und in den News führen auf diese Seite. Die Seite kannst du ins Menü aufnehmen.
- **Keine öffentliche Registrierung**: Das Plugin schaltet die WordPress-Registrierung ab. Neue Konten entstehen nur über «Mitglieder einladen».

## Beitritt über privaten Link

Unter **Benutzer › Beitrittslink** steht ein geheimer Link (Seite «Beitritt», nirgends verlinkt, für Suchmaschinen gesperrt). Wer ihn hat, füllt aus: Vorname, Name, Adresse, Geburtsdatum, Telefon, freiwillig medizinische Hinweise, Notfallkontakt, E-Mail, Passwort und Ausrüstung. Die Teilnahmebedingungen (aus der Vorlage «Haftungsausschluss v3») müssen akzeptiert werden. Unter 18 braucht es den Namen und die Zustimmung einer erziehungsberechtigten Person, unter 14 ist kein Beitritt möglich.

Danach ist die Person sofort Mitglied und eingeloggt. Du erhältst eine E-Mail mit den Angaben und dem Kontakt als vCard (Telefon im Format +41) zum Speichern und für die WhatsApp-Einladung. Medizinische Angaben und Notfallkontakt stehen nur im Benutzerprofil (für Administratoren), nicht in der Mail. Gespeichert wird, wann welche Fassung der Teilnahmebedingungen akzeptiert wurde.

Auf derselben Seite: Link deaktivieren, neuen Link erzeugen (alter wird ungültig), Empfänger der Benachrichtigung ändern, Teilnahmebedingungen bearbeiten.

Hinweis: Damit die Mail ankommt, muss WordPress E-Mails verschicken können (bei den meisten Hostern Standard, sonst ein SMTP-Plugin wie «WP Mail SMTP»).

## Mitgliederbereich

Beim Update legt das Plugin automatisch drei Seiten an, alle **nur für Mitglieder**: «Meine Zahlungen» (`/zahlungen/`), «Bibliothek» (`/bibliothek/`) und «Shop» (`/shop/`). Besucher werden zum Login geschickt und sehen die Seiten nicht im Menü. Auf der Login-Seite finden eingeloggte Mitglieder Kacheln zu allen Bereichen, inkl. offenem Betrag.

- **Eigene Seiten schützen**: Beim Bearbeiten jeder Seite gibt es rechts das Feld «🔒 Nur für eingeloggte Mitglieder». Einzelne Abschnitte einer öffentlichen Seite: `[hkl_nur_mitglieder] … [/hkl_nur_mitglieder]`.
- **Zahlungen**: Alltag läuft über «Mitglieder & Beiträge» (siehe unten). Im Backend-Menü «Zahlungen» gibt es zusätzlich den Import: Jahresbeiträge direkt aus dem Jahresblatt in «Finanzen» kopieren (Kopfzeile + Mitgliederzeilen), Bezeichnung «Jahresbeitrag 2027» und Fälligkeit im Formular angeben. Erkannt werden «E-mail», «Res Jahresbeitrag» und «Bezahlt» (Betrag; Teilzahlung = Restbetrag offen). Weitere Posten (Sammelbestellungen) mit den Spalten *E-Mail; Bezeichnung; Betrag; Fällig; Bezahlt; Referenz*. Ein Posten ist durch E-Mail + Bezeichnung eindeutig, ein erneuter Import aktualisiert ihn (z.B. nach dem Abgleich der Kontoauszüge). Einzelne Posten lassen sich auch per Klick auf bezahlt setzen. Mitglieder sehen nur ihre eigenen Posten, offene zuerst, mit Hinweistext zur Bezahlung (einstellbar).
- **Bibliothek** (Menü «Bibliothek», Vorstand): Pro Eintrag Titel, Link oder hochgeladene Datei, optionale Beschreibung und Rubrik (z.B. Fechtbücher, Verein). Achtung: Hochgeladene Dateien sind über ihre direkte Adresse technisch erreichbar, auch ohne Login (die Adresse ist aber nirgends öffentlich verlinkt). Wirklich Vertrauliches besser nicht hochladen.
- **Shop** (Menü «Shop», Vorstand): Pro Produkt Name, Beschreibung, Produktbild, Preis, Grössen und Verfügbarkeit (an Lager / auf Bestellung / nicht erhältlich). Kein Warenkorb, oben steht ein Hinweistext (Shop › Hinweistext).

## Mitglieder & Beiträge (Vorstand) – ohne jährliche Handarbeit

Die Seite **«Mitglieder & Beiträge»** (`/mitgliederverwaltung/`, auch als Kachel auf der Login-Seite) sehen nur Vorstand und Administratoren. Sie zeigt alle Mitglieder mit Telefon, E-Mail und offenem Betrag, mit Suchfeld und Filter «nur mit offenen Beträgen». Ein Klick auf ein Mitglied klappt seine Posten auf.

- **Jahresbeiträge entstehen automatisch**: Am 1. Januar erhält jedes *aktive* Mitglied den Posten «Jahresbeitrag JJJJ» (Standard CHF 360, fällig 31.01.). Wer unter dem Jahr beitritt, erhält ihn sofort beim Beitritt, anteilig nach Tagen (z.B. Eintritt 14.10. = CHF 77). Pausierte, ausgetretene Mitglieder und solche mit Beitrag 0 erhalten keinen. Es muss nichts generiert werden, auch kein neues Sheet.
- **Ermässigung dauerhaft**: Beim Mitglied «⚙️ Mitgliedschaft & Beitrag» öffnen, z.B. Jahresbeitrag 180 und Grund «Student» eintragen. Gilt ab sofort für jedes Jahr, der offene Beitrag des laufenden Jahres wird gleich angepasst.
- **Ermässigung einmalig**: Beim Posten «Ändern / Erlassen»: neuen Betrag mit Notiz speichern oder «Ganz erlassen» (bleibt als erlassen dokumentiert).
- **Bezahlt** per Klick, versehentlich? «Auf offen».
- **Bestellungen**: Unten «Bestellung oder anderer Posten erfassen», Betrag pro Person, beliebig viele Mitglieder ankreuzen (Sammelbestellung).
- **Status**: aktiv, pausiert (kein Beitrag), ausgetreten. Ehemalige sind ausgeblendet (Häkchen «Ehemalige zeigen»).
- **Offene Beträge aus früheren Jahren** bleiben einfach stehen, bis sie bezahlt sind. Das Mitglied sieht unter «Meine Zahlungen» alles zusammen.
- **Export**: «Alle Posten (CSV)» und «Mitgliederliste (CSV)», z.B. für die Revision oder als Ablage in Google Sheets (Datei › Importieren).
- **Einstellungen** (unten auf der Seite): Standardbeitrag, Fälligkeit, anteilige Berechnung und «Automatik ab Jahr». Voreingestellt ist **2027**, das laufende Jahr 2026 wird also nicht automatisch erzeugt.

**Einmalig: offene Beträge 2026 übernehmen.** Nach dem Einladungsimport im Januar im Backend unter **Zahlungen › Posten importieren** das Blatt 2026 aus «Finanzen» einfügen (Kopfzeile + Mitgliederzeilen), Bezeichnung «Jahresbeitrag 2026». Bezahlte Zeilen werden als bezahlt übernommen, Teilzahlungen als Restbetrag. Danach wird «Finanzen» nicht mehr gebraucht. Posten mit einer E-Mail ohne Konto stehen unten unter «Posten ohne Benutzerkonto», bis das Konto existiert.

## Rollen

| Rolle | Darf |
|---|---|
| **Mitglied** | sich für Trainings und Events anmelden, Ausrüstung setzen |
| **Vorstand** | zusätzlich News schreiben, Bibliothek und Shop pflegen, Termine erfassen, bearbeiten, absagen und löschen, «Mitglieder & Beiträge» führen (Zahlungen, Ermässigungen, Bestellungen), Serien erstellen, Turnhallen verwalten, Namenslisten sehen. Kein Zugriff auf Seiten, Design, Plugins oder Einstellungen der Website |
| **Administrator** | alles, inkl. «Mitglieder einladen», Beitrittslink und Website-Einstellungen |

Vorstandsmitglieder: unter **Benutzer** die Rolle auf «Vorstand» setzen. Wer Vorstand ist, kann sich auch für Trainings anmelden.

## Installation (ca. 10 Minuten)

1. In WordPress: **Plugins › Installieren › Plugin hochladen**, die Datei `hkl-trainings.zip` wählen, installieren und **aktivieren**.
2. **Kalender › Turnhallen**: Hallen mit Farbe und Adresse erfassen. Dann **Kalender › Serie erstellen** für die regelmässigen Trainings. Einzeltermine und Turniere über **Kalender › Termin erfassen**.
3. Eine Seite «Trainings» anlegen (oder bestehende Seite bearbeiten) und einen Shortcode-Block mit folgendem Inhalt einfügen:
   `[hkl_kalender]`
   Standard ist die Monatsansicht. Für die Listenansicht: `[hkl_kalender ansicht="liste"]` (Trainings 8 Wochen, Events 52 Wochen im Voraus, anpassbar mit `wochen="12" event_wochen="26"`).
4. Optional eine Seite «Meine Ausrüstung» mit `[hkl_ausruestung]`. Nötig ist das nicht: Der Status lässt sich auch direkt im Kalender setzen, und die erste Anmeldung speichert ihn automatisch als Standard.
5. **Mitglieder-Konten**: siehe nächster Abschnitt. Nur Konten mit der Rolle **«Mitglied»** (und Administratoren) dürfen sich anmelden. Mitglieder sehen keine WordPress-Admin-Leiste.

## Mitglieder einladen (mit dem Beitragsversand)

1. **Benutzer › Mitglieder einladen › Einstellungen**: als «Seite nach der Aktivierung» die Adresse der Kalenderseite eintragen. Gültigkeit der Links: Standard 90 Tage.
2. Aus der Tabelle «Finanzen» die Spalten **Vorname, Nachname, E-Mail** kopieren und ins Feld einfügen (Kopfzeile erlaubt, Trennzeichen Semikolon, Tab oder Komma). Optional mit Kopfzeile auch *Strasse, PLZ, Ort, Geburtsdatum, Telefon, Notfallkontakt, Notfalltelefon*: Diese Angaben sind im Anmeldebogen dann vorausgefüllt.
3. Für bestehende Mitglieder das Häkchen **«Bestehende Mitglieder»** gesetzt lassen (Standard), dann erhalten sie keine Willkommensmail.
4. **«Importieren und Links herunterladen»**: Die Konten werden angelegt (Login = E-Mail-Adresse), es geht **keine E-Mail** raus. Der Browser lädt eine CSV mit dem persönlichen Link pro Mitglied herunter.
5. Den Link in die Beitragsmail des jeweiligen Mitglieds einsetzen. **Jeder Link ist persönlich** und darf nicht in eine Sammelmail oder in den WhatsApp-Chat.
6. Das Mitglied klickt den Link, prüft und ergänzt im Anmeldebogen seine Angaben, wählt Passwort und Ausrüstung, akzeptiert die Teilnahmebedingungen und ist danach eingeloggt (bleibt ein Jahr lang angemeldet).
7. Unter **Benutzer › Mitglieder einladen** siehst du, wer schon aktiviert hat. Für eine Erinnerung «Neue Links für alle nicht aktivierten Mitglieder herunterladen» (die alten Links werden dabei ungültig).

Wer sein Passwort vergisst, nutzt «Passwort vergessen?» auf der Login-Seite.

## Gut zu wissen

- Anmelden kann man sich bis zum Trainingsbeginn. Vergangene und abgesagte Trainings sind gesperrt.
- Wird ein Training gelöscht, werden seine Anmeldungen mitgelöscht. Wird ein Benutzer gelöscht, ebenso.
- Die Daten liegen in der Tabelle `wp_hkl_anmeldungen` (Präfix je nach Installation). Beim Deaktivieren bleibt alles erhalten.
- Datum und Monatsnamen sind fix auf Deutsch, unabhängig von der Spracheinstellung.
- Getestet mit WordPress 6.5 und PHP 8.3 (Version 2.22.1). Ein Update ist einfach: ZIP erneut hochladen und «Vorhandenes ersetzen» wählen, alle Daten bleiben erhalten. Benötigt mindestens WordPress 6.0 und PHP 7.4.
