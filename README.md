# LoxBerry-Plugin: ACTi Kamera

Version 1.9.54 · LoxBerry ab 3.0 · PHP 7.4 und 8.x

Holt Bilder von einer **ACTi-Netzwerkkamera** (E-Serie und alle Modelle mit der
klassischen CGI-Schnittstelle) und stellt sie Loxone bereit — **ohne dass
Benutzername und Passwort in der Loxone-Projektdatei stehen müssen**.

Genau das ist der eigentliche Zweck: Bindet man eine Kamera direkt in Loxone ein,
landet die Adresse samt `USER=…&PWD=…` im Klartext in der Projektdatei — und damit
in jedem Backup und jeder Kopie, die man weitergibt. Mit diesem Plugin ruft Loxone
nur noch `cam.php?foto=1&token=…` auf; die Zugangsdaten bleiben auf dem LoxBerry.

Kompatibel mit LoxBerry 3.x und **LoxBerry 4** (reines PHP, PHP 7.4 und 8.x).

## Neu in 1.9.54

**Aufnahmen im Plugin ansehen**

- **Betrachter im Reiter Aufnahmen:** Ein Klick öffnet die Aufnahme groß, mit Anlass, Zeit und Dateigröße. Vor und zurück geht es mit den Knöpfen, den Pfeiltasten oder durch Wischen.
- **Bildserie wie ein Film:** Eine Serie läuft in der Geschwindigkeit, in der sie aufgenommen wurde, mit Pause, Einzelschritt und Schieber.
- **Livebild kurz einblenden:** je Kamera; es endet nach zwei Minuten von selbst. Der Zeitraffer-Film lässt sich auf derselben Seite abspielen.
- **Filter** nach Anlass und Kamera, dazu 12, 48 oder 200 Aufnahmen. Farbige Schilder zeigen den Anlass.
- **Ohne Kennwort in der Adresse:** Die Oberfläche holt Bilder, Serien, Filme und Livebild über die LoxBerry-Anmeldung. Ein eingestelltes Stromkennwort steht dort in keiner Adresse mehr. Die Adressen für Loxone ändern sich nicht.
- **Film in Teilstücken:** `cam.php?video=1` beantwortet Teilabrufe. Damit lässt sich spulen, und der Film läuft auch auf iPhone und iPad.

**Schaubild**

- **Sieben Tage nach Anlass:** Balken je Tag, aufgeteilt nach Klingel, Bewegung, Alarm, Tür, von Hand und anderem. Derselbe Anlass hat überall dieselbe Farbe; einige Farben der Zeitleiste sind deshalb neu, und die Karten der letzten Aufnahmen tragen keine eigene mehr.
- **Ringe:** Archivgröße gegen die eingestellte Grenze, die vollste Reihe gegen die Höchstzahl und die Erreichbarkeit jeder Kamera in den letzten 48 Stunden.
- Bilder erscheinen im Schaubild auch mit Stromkennwort. Das Nachladen alle zehn Sekunden liest das Archiv nicht mehr jedes Mal neu ein.

**Reiter Test**

- Aufnahme, Zeitrafferbild und Ansichten gelten für die gewählte Kamera; die Zustandstabelle zeigt alle. Bisher ging das nur für die erste.
- Neue Prüfzeilen: Sprachausgabe, SignalBot, unbrauchbare Einstellungen, Zugriff auf die Aufnahmen und Zeitraffer je Kamera.
- Der Test-Push sagt jetzt, wenn er Loxone gar nicht erreichen kann, weil weder MQTT noch der HTTP-Eingang eingeschaltet ist.

**Berichtigt**

- **Klingelbild zuerst:** Bei vollem Archiv räumte das Plugin auf, bevor es die Aufnahme an Loxone meldete. Jetzt kommen Bild und Push zuerst.
- **Umgestellte Uhr:** Wurde die Uhr des LoxBerry zurückgestellt, prüfte das Plugin die Kamera nicht mehr, und Livebild, Bildserie, Mindestpause, Push und Testmeldung hingen fest, bis die alte Uhrzeit wieder erreicht war. Lagen mehr Aufnahmen in der Zukunft, als die Höchstzahl erlaubt, löschte das Aufräumen das neue Bild. Jetzt läuft alles weiter.
- **Halbe Einstellungsdatei:** War `cam.json` nach einem Stromausfall nur halb geschrieben und keine Zweitschrift da, ersetzte das Öffnen der Oberfläche sie durch eine fast leere. Jetzt bleibt die beschädigte Datei als `cam.json.kaputt` liegen, und die Seite sagt es.
- **Unbrauchbare Einstellungen:** Steht ein Wert in der Datei, mit dem das Plugin nicht arbeiten kann, nennt ihn ein Kasten auf der Seite. Bisher galt still die Vorgabe.
- **Aufnahme aus dem Schaubild:** Auf manchen Anlagen meldete der Knopf „gestartet“, es entstand aber kein Bild.
- **Zwei Serien in derselben Sekunde** überschrieben sich gegenseitig. Jede bekommt jetzt einen eigenen Ordner. Die neueste Serie jeder Kamera bleibt bei der Altersgrenze liegen, wie bisher schon das neueste Bild.
- **Zeitraffer:** Antwortet die Kamera zur eingestellten Zeit nicht, versucht es das Plugin alle zehn Minuten erneut, höchstens sechsmal. Bisher fehlte der Tag.
- **Geänderte Kameraangaben:** Den gemerkten Anmeldeweg verwirft das Plugin, sobald Adresse, Benutzer, Anmeldeart, Auflösung oder Abrufbefehl der Kamera geändert werden.
- **Kennwörter:** Meldungen und Diagnose zeigen sie auch dann nicht, wenn die Kamera sie in ihrer Fehlerantwort zurückschickt oder wenn sie in einer vollständigen Adresse stehen. Texte von SignalBot erscheinen als Text und nicht als Seiteninhalt.
- **Ausfallprüfung:** Dauert eine Prüfung länger als eine Minute, läuft keine zweite daneben. Fehlversuche zählten sonst doppelt.
- **Kamera mit vollständiger Bildadresse:** Ist nur sie eingetragen und keine Kamera-Adresse, lassen sich Bild und Serie jetzt auch aus dem Schaubild und über MQTT auslösen.
- **Weitere Kamera eintragen:** Ist ein Platz zwischen zwei Kameras frei, bietet die Seite diesen an. Bisher bot sie bei Kamera 1 und 4 eine fünfte an, deren Angaben verloren gingen.
- **Kamera ausgetragen:** Ihre Aufnahmen bleiben liegen wie bisher; der Reiter Aufnahmen nennt sie jetzt.
- **Zu langer Anlass:** Bei mehr als 200 Zeichen nimmt `cam.php` nichts auf und antwortet mit HTTP 400 und `ACTI;OK=0;ERR=ANLASS`. Bisher scheiterte erst das Speichern des Bildes.
- **Adressen zum Abschreiben** tragen den Anschluss, auf dem der LoxBerry ohne Verschlüsselung antwortet, auch wenn die Oberfläche über https geöffnet ist.
- **Sprachansage:** Abgewiesene Eingaben stehen nur noch direkt nach dem Speichern im Formular, nicht mehr Tage später.
- **Erkennungsdienst:** Antwortet CodeProject.AI oder DeepStack mit einem Fehler, steht der Grund im Protokoll.
- **Archivgrenzen:** Der Satz im Reiter Aufnahmen nennt die Höchstzahl je Kamera und Art (Bildserien über alle Kameras zusammen) und die Größe der Zeitraffer-Filme.
- **Deinstallation:** Dateien mit Zugangsdaten werden überschrieben, bevor sie gelöscht werden. Die Installationsskripte arbeiten nur noch in einem echten LoxBerry-Ordner.
- **Dunkles Thema:** Felder, Tabellenköpfe und Hinweiskästen sind unter dem LoxBerry-Thema „glass“ lesbar.
- **Texte:** falscher Feldname der erkannten Objekte in den englischen Einstellungen, falsche Schrittnummer und deutsche Reste in der englischen Oberfläche berichtigt; die Hilfe nennt alle Reiter und Adressen.
- **Gemeinsame Module:** Sprachausgabe 1.5.4, Sicherung 1.3.1 und Befehlsbrücke 1.0.8. Ist ein einzelner Eintrag der Sprachausgabe ungültig, bleiben die übrigen samt Sprechtoken erhalten. Beanstandungen beim Lesen der Einstellungen zeigen ein Kennwort innerhalb einer Adresse nur noch als `***`. Die Befehlsbrücke nimmt nach einer zurückgestellten Uhr weiter Befehle über MQTT an und wird auch dann neu gestartet, wenn sie hängt.

## Neu in 1.9.53

- **Überholte Ausfallmeldung wird zurückgezogen:** Kam eine Kamera zurück, während die Meldung „antwortet nicht mehr“ noch auf den Versand wartete, ging nur diese Meldung an SignalBot hinaus und die Entwarnung fehlte. Jetzt entfallen in diesem Fall beide, auch bei der Ansage.
- Fällt ein Ereignis an, während gerade eine Ansage oder Meldung hinausgeht, folgt es jetzt unmittelbar danach. Bisher blieb es liegen, bis das nächste Ereignis kam, und verfiel nach zehn Minuten.
- **Kein Fehlalarm nach dem Einschalten:** In den ersten zehn Minuten nach dem Start des LoxBerry zählt eine fehlende Antwort nicht als Ausfall, und Fehlversuche von vor einer Pause werden nicht mitgezählt. Gemeldet wird erst nach drei Prüfungen in Folge danach. Bisher konnte nach einem Stromausfall schon eine einzige misslungene Prüfung die Meldung auslösen.
- Wird die Adresse einer Kamera entfernt oder geändert, während sie als ausgefallen gilt, kommt später keine Entwarnung mehr dafür; antwortet die neue Adresse nicht, kommt eine neue Meldung. Der Healthcheck urteilt nach derselben Regel.
- **Prüfung ausgeschaltet und wieder eingeschaltet:** Mit dem Takt 0 vergisst das Plugin, welche Kamera es als ausgefallen gemeldet hat. Antwortet sie nach dem Wiedereinschalten nicht, kommt eine neue Meldung; antwortet sie, kommt keine Entwarnung. Bisher war es umgekehrt.
- **Dieselbe Meldung nicht mehr bei jeder Prüfung:** War der Archivordner voll oder nur lesbar, kam die Ausfallmeldung bei jeder Prüfung und die Entwarnung jede Minute wieder. Jetzt kommen beide einmal.
- **Ansagen und SignalBot:** Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wer die Ansage ausschaltet, während eine Meldung noch auf das Ende der Sperre wartet, bekommt sie über SignalBot, sofern das eingeschaltet ist.
- **Healthcheck bei vollem Archivordner:** Er meldete „Letzter Lauf im Hintergrund vor 60 min“, obwohl der Lauf jede Minute durchging. Jetzt nennt er den Archivordner als Grund, und eine Kamera ohne Antwort steht weiter daneben.
- **SignalBot ohne Broker:** Ist der MQTT-Broker gerade nicht erreichbar, holt das Plugin die Meldung nach, sobald er wieder da ist, auch die Entwarnung. Bisher ging sie verloren.
- **Kamera auf einem anderen Platz:** Steht eine Kamera nach dem Speichern unter einer anderen Nummer, geht ihr Zustand mit: Ein schon gemeldeter Ausfall wird nicht noch einmal gemeldet.
- **LoxBerry-Benachrichtigung geht nicht mehr verloren:** Nimmt der Webserver des LoxBerry sie gerade nicht an, etwa kurz nach einem Stromausfall, versucht es das Plugin später erneut. Sie zählt im LoxBerry jetzt als Meldung dieses Plugins; bisher zählte sie als Meldung des Systems. Danach richtet sich, ob der LoxBerry dazu eine E-Mail schickt.

## Neu in 1.9.52

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: Lauf im Hintergrund, Zugangsangaben und Antwort der Kameras, Ordner für die Bilder, MQTT-Gateway und Befehlsbrücke. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.9.51

- **Reiter „Schaubild“:** Er zeigt den heutigen Tag als Ereignisleiste (Bilder und Bildserien nach Anlass, dazu die Zeiten, in denen die Kamera nicht antwortete), die sechs jüngsten Aufnahmen mit Bild aus dem vorhandenen Archiv und je Kamera den Stand der Erreichbarkeitsprüfung. Bild, Bildserie und Test-Push lassen sich dort auslösen; ab Werk ist nur das Ansehen und Probieren an, gesendet wird erst mit dem Haken im Reiter. Ist für den Bildabruf ein Kennwort gesetzt, stehen die Bilder nur im Reiter „Aufnahmen“, damit das Kennwort nicht in die Seite gelangt. Der Minutentakt merkt sich dafür in seiner Zustandsdatei, wann die Kamera ausfiel und wiederkam; er fragt sie nicht öfter als bisher.
- Das Protokoll nennt bei Aufnahme und Test-Push aus dem Schaubild diesen Reiter als Weg.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.9.50

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- Interne Verweise in Kommentaren vereinheitlicht; am Verhalten ändert sich nichts.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 1.9.48

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php`; die Befehlsbrücke 1.0.4 nennt ein solches Präfix in ihrer Einrichtungsprüfung.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.
- Gemeinsames Sicherungsmodul auf 1.3.0 nachgezogen (Einheitlichkeit, wie in der Welle Lade-Beanstandungen); am Verhalten von „Einstellungen sichern“ und „Einstellungen zurückspielen“ ändert sich nichts.

## Neu in 1.9.47

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 1.9.46

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 1.9.45

- **Geändert – Takt ruht während des Updates schon in der Schale:** Der Minutentakt endet bei laufender Aktualisierung jetzt, bevor ein Programm startet. Bis 1.9.44 hielt erst das aufgerufene Skript an; Daten gingen dabei nicht verloren. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.9.44

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.9.43

- **Stromkennwort auch in der Kopfzeile:** `cam_stream.php` und der Bildabruf über `cam.php` (`?letztes=1`, `?bild=`, `?serie=`, `?zeitraffer=`, `?video=1`) nehmen das Stromkennwort jetzt auch in der Kopfzeile `X-Token` an, nicht nur als `t=` in der Adresse. Wer selbst Kopfzeilen setzen kann (ein Skript, ein anderes Plugin), gibt es dort mit; dann steht es in keinem Protokoll, das Adressen aufzeichnet. Beispiel: `curl -H "X-Token: <Kennwort>" "http://<LoxBerry>/plugins/actikamera/cam_stream.php?einzeln=1"`.
  - Die Adressen mit `t=` bleiben unverändert gültig. Loxone kann keine Kopfzeilen senden; für die App und den Intercom-Baustein ändert sich nichts.
  - Stehen `t=` und `X-Token` beide in einer Anfrage und sind verschieden, wird mit HTTP 403 abgewiesen, auch wenn einer der beiden Werte stimmt.
  - Ohne gesetztes Stromkennwort bleibt alles frei abrufbar wie bisher.
- **Einstellungen sichern und zurückspielen: gemeinsames Sicherungsmodul 1.2.9 statt 1.2.3.** Für den Anwender ändert sich:
  - Einträge in `cam.json`, die dieses Plugin nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 1.9.42 fielen sie still weg.
  - Jeder unbekannte Name wird genau einmal genannt.
  - Sicherungen aller früheren Fassungen mit Kopf (1.9.23 bis 1.9.42) werden weiter angenommen; gemessen mit allen Vorfassungen unter PHP 7.4 und 8.4.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit dem GitHub-Repository; LoxBerry zeigt die Adresse bei der Installation als Knopf.
- **Darstellung:** Die Felder der gemeinsamen Module (Sicherung, Sprachansagen) bekommen die Klasse `.sm-feld` aus der Hausvorlage; bis 1.9.42 war sie in der Oberfläche nicht definiert.

## Neu in 1.9.42

- **Verhalten geändert – Einstellungen sichern und zurückspielen über das gemeinsame Sicherungsmodul (Fassung 1.2.3):** Die Knöpfe im Reiter *Einstellungen* arbeiten jetzt mit dem gemeinsamen Sicherungsmodul. Für den Anwender ändert sich:
  - Die Sicherungsdatei trägt im Kopf das Kennzeichen `_plugin` = `LoxBerry-Plugin-ACTiKamera` und die Fassung (`_fassung`). Bis 1.9.41 stand dort „ACTi Kamera (<Ordner>), Fassung …“; solche Sicherungen (1.9.23 bis 1.9.41) werden weiter angenommen. Eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen werden als Ganzes abgewiesen; bis 1.9.41 wurden sie gelesen wie eine eigene. Sicherungen von 1.9.14 bis 1.9.22 hatten keinen Kopf; sie lassen sich von einer fremden Datei nicht sicher unterscheiden und werden seit dieser Fassung abgewiesen.
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei und in den Blöcken (Benachrichtigung, Sprachansagen, Ansageregeln, Ansageanlässe). Die übrigen Einstellungen werden zurückgespielt. Bis 1.9.41 wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bis 1.9.41 galt das nur für die Token; ein anderer leerer Wert, der nicht leer sein darf, wies die ganze Datei ab.
  - Einträge in `cam.json`, die dieses Plugin nicht kennt (etwa aus einer Bearbeitung von Hand), bleiben beim Zurückspielen nicht mehr stehen; bis 1.9.41 blieben sie erhalten.
  - Fehlt einer Sicherung eine Einstellung, die ihre Fassung noch nicht kannte (die Felder einer Kamera, `endpunkt_ein`, `befehle_mqtt_ein`, die Sprachansagen), behält sie wie bisher ihren geltenden Wert; die Meldung nennt sie jetzt. Fehlt eine Einstellung, die jede Fassung mit Kopf geschrieben hat, wird die Datei wie bisher mit ihrem Namen abgewiesen.
  - Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es.
  - Nach dem Zurückspielen sagt die Meldung, dass der Minutentakt ab seinem nächsten Lauf mit den zurückgespielten Einstellungen arbeitet.
  - Unverändert: Jeder Wert wird geprüft wie bisher; eine Datei mit einem unzulässigen Wert ändert gar nichts, und alle Beanstandungen werden genannt. Kamerakennwort, Aktionstoken, Auslöse- und Stromtoken gehören in die Datei, die Sprechtoken nicht; eine Datei mit Sprechtoken wird abgewiesen, die geltenden bleiben. Die Datei darf höchstens 256 KB groß sein. Nach dem Zurückspielen wird zurückgelesen, die Zweitschrift zieht mit, und wie beim Speichern im Reiter MQTT wird bei einem Präfixwechsel abgeräumt und die Befehlsbrücke geschaltet. Würde das Zurückspielen die eigene Sicherung abweisen, sagen das der Reiter und der Kopf der Datei mit den Namen der Einstellungen.
- **Der Datenordner übersteht ein Update:** Bei jedem Update löscht LoxBerry den Datenordner des Plugins (`data/plugins/actikamera/`, darin unter anderem die Merker der Retain-Abräumung, das Ergebnis der RTSP-Prüfung und der Merker der Selbstheilung). Das Bildarchiv liegt daneben (`data/plugins/actikamera.archiv`) und ist davon nicht betroffen. Jetzt sichert `preupgrade.sh` über den gemeinsamen Baustein `upgrade_daten.sh` (Fassung 1.0.0) den ganzen Datenordner mit Unterordnern, Rechten und Zeitstempeln neben den Ordner (`data/plugins/actikamera.upgrade_daten/`, Ordner 0700) – ohne Sperr- und PID-Dateien und Sockets – und zählt die Kopie Datei für Datei gegen. `postinstall.sh` spielt als Erstes jede Datei zurück, die nach dem Update fehlt; was die neue Fassung schon angelegt hat, wird nicht überschrieben, und was davon nicht aus dem Archiv stammt, nennt das Installationsprotokoll mit Namen. Danach wird die Sicherung entfernt. Eine Sicherung, die älter als eine Stunde ist, wird nicht eingespielt und bleibt liegen; die Deinstallation räumt sie mit ab. Die bisherigen eigenen Sicherungen in `preupgrade.sh` bleiben, wie sie sind.
- **Verhalten geändert – lieber kein Update als ein leerer Datenordner:** Lässt sich der Datenordner nicht vollständig sichern (zu wenig Platz, fehlende Rechte, eine unlesbare Datei), meldet `preupgrade.sh` das mit `<FAIL>` und bricht die Aktualisierung ab; die bisherige Fassung bleibt mit ihrem Datenordner installiert.
- Am Gerät nicht gemessen; geprüft mit einem Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, der über einen Webserver die echten Knöpfe drückt.

## Neu in 1.9.41

- **Konfiguration wird nach einem Update vervollständigt:** Fehlen in `cam.json` Einstellungen, die eine neuere Fassung mitbringt, trägt der Minutentakt (`bin/cam_cron.php`) sie jetzt einmal in die Datei ein, vor dem ersten Lesen der Konfiguration; das Protokoll `cam.log` nennt die ergänzten Namen, keine Werte. Bisher ergänzte das Plugin fehlende Einstellungen nur beim Lesen; in die Datei kamen sie erst beim nächsten Speichern im Formular. Für `endpunkt_ein` und `mqtt_enabled` gilt dabei wie bisher die Regel für Bestandsdateien (1 bzw. 0), nicht die Vorgabe einer Neuinstallation.
- Geschrieben werden die Werte aus der Datei, wie sie dort stehen, plus die fehlenden Vorgaben; Schlüssel, die das Plugin nicht kennt, bleiben stehen. Leere Objekte (`{}`) bleiben dabei leere Objekte, oben wie verschachtelt, und werden nicht zu einer leeren Liste (`[]`). Die Zweitschrift zieht mit, der Merker der Selbstheilung im Reiter Test bleibt stehen. Nicht angefasst werden eine fehlende oder unlesbare `cam.json`, eine ohne Aktionstoken, eine, in der außer den selbst erzeugten Token noch nichts gespeichert wurde, und jede Datei während einer Aktualisierung. Gemessen im Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4; am Gerät ist es noch nicht gemessen.

## Neu in 1.9.40

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.9.39

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.9.38

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 1.9.37

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 1.9.36

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Berichtigt:** Auf einem englischen LoxBerry steht in den Testzeilen nicht mehr das deutsche „keine Antwort“.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.9.35

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** die Kamera antwortet seit drei Prüfungen nicht, und sie ist wieder da.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist. Meldungen im LoxBerry-Benachrichtigungszentrum gingen aus dem regelmäßigen Lauf verloren, das ist behoben.


## Neu in 1.9.34

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung am Verhalten:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung). Die Vorlage der MQTT-Befehle (`VQ_actikamera.xml`) baut das Plugin selbst; sie hatte schon
  Windows-Zeilenenden (CRLF). Ein Neuimport ist nicht nötig.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste (Reiter MQTT),
  der dort nicht angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt (`OK` und `ERREICHBAR` brauchen es, die übrigen nicht).
  Unter Gateway V1 und bei ausgeschalteter MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.

## Neu in 1.9.33

Nachbesserung nach dem Gerätetest von 1.9.32 (1.9.32 wurde nicht veröffentlicht).

* **Livebild startet rund 24 s schneller:** ohne eingetragene RTSP-Adresse fragte das Plugin die Kamera bisher
  per `GET_STREAM` – sie antwortet darauf aber mit dem Videostrom selbst, nicht mit einer Adresse (drei
  Versuche, 24 s). Jetzt wird die Adresse sofort aus Kamera-Adresse, RTSP-Port und Strom gebildet; ebenso in
  der RTSP-Prüfung. Die Kamera-Auskunft im Reiter Test fragt `GET_STREAM` nicht mehr ab.
* **Livebild über RTSP mit Startfrist:** kommt nach 12 s kein erstes Bild, wird ffmpeg beendet. Bei der
  Bildquelle „Automatisch“ geht es mit den Schnappschüssen weiter, bei „Nur RTSP“ kommt ein Fehlerbild. Bisher
  wartete `cam_stream.php` bis zu 15 Minuten stumm, und je Versuch hingen ffmpeg und ein Webserver-Prozess.
* **Grund im Protokoll**, laienverständlich und ohne Adresse oder Kennwort – z. B. „MJPEG über 2040 Pixel – das
  lässt sich über RTSP nicht übertragen; stream2 wählen“, „Anmeldung abgelehnt (401)“, „Connection refused“.
* **Schließen ohne Bild wird bemerkt:** solange noch kein Bild da ist, geht jede Sekunde ein unsichtbares
  Lebenszeichen hinaus (Präambel vor der ersten Trennmarke) – ffmpeg endet 1–2 s nach dem Schließen.
* **Hinweis „MJPEG über 2040 Pixel – stream2 wählen“** im Reiter Einstellungen bei „Welcher Strom“ und in der
  RTSP-Prüfung im Reiter Test. Hintergrund: Stream 1 vieler ACTi-Kameras ist MJPEG 2048×1536; RTP/JPEG
  (RFC 2435) trägt höchstens 2040 Pixel, ffmpeg meldet dann „Picture size 0x0“. Stream 2 (H.264) geht.

## Neu in 1.9.32

Hausform: Werte über das MQTT-Gateway, Befehle über die Befehlsbrücke, dazu Korrekturen der Fremdprüfung.

* **MQTT ab Werk an** für neue Anlagen; bestehende bleiben, wie sie sind (preupgrade sagt es, wenn MQTT aus ist).
  Jede Minute das Lebenszeichen `zaehler` sowie `OK` und `ERREICHBAR` (nie retained; unter Gateway V2
  „Noncached“). **`online` und `ts` entfallen.** `ALTER` geht wieder über MQTT (flüchtig), neu `zeit_unix`
  (retained, -1 ohne Bild). Aufnahmen und Test-Push senden **sofort**, nicht erst im nächsten Minutentakt.
  Eine ausgetragene Kamera bekommt für Zahlen -1, für Texte „-“.
* **Namenstabelle** im Reiter Einbindung (Gateway-Namen wie `acti_OK`, Kopierknopf), **V2-Hakenliste** im Reiter
  MQTT. Das Musterprojekt nimmt Virtuelle Eingänge statt des HTTP-Eingangs.
* **Befehlsbrücke 1.0.1**: `acti/befehl/foto|clip[/kamera]` mit dem Anlass als Wert und `acti/befehl/testpush`,
  Haken „Befehle über MQTT annehmen“ (ab Werk aus). Die Aufnahme läuft abgekoppelt; die Mindestpause gilt für
  alle Wege. Vorlage **VQ_actikamera.xml** ist jetzt die Brückenvorlage; die HTTP-Vorlage heißt
  VQ_actikamera_HTTP.xml.
* **HTTP-Lesezweig** (Statuszeile, `?json=1`) nur mit dem Haken `endpunkt_ein` – bei einem Update an, bei einer
  Neuinstallation aus. Bilder, Livebild, `e.php` und Aktionen mit Token bleiben offen.
* **Livebild über RTSP ohne Kennwort auf der Kommandozeile** (ffconcat-Datei 0600, ohne Schale, ffmpeg wird
  sauber beendet). Der Warnkasten dazu ist weg.
* **Zeitraffer-Video im Archiv**, abrufbar über `cam.php?video=1` (Stromkennwort); die alte Adresse
  `/plugins/actikamera/zeitraffer.mp4` gibt es nicht mehr. Erzeugung atomar, höchstens 300 s, eine je Kamera.
* Test-Push als Formular; „Verbindung prüfen“, „Diagnose“, „Kamera-Auskunft“ ohne Token in der Adresse;
  `cron.err` im Reiter Logdateien; Zurückspielen räumt bei Präfixwechsel ab; Deinstallation mit Präfix-Wache;
  Protokollkürzung unteilbar; eine Legende oben je Reiter.

## Neu in 1.9.31

Pflege ohne neues Verhalten: Oberfläche, Vorlagen, Endpunkte, MQTT und Minutentakt sind unverändert.

* **Kein Neuimport nötig** – die Importdateien sind bytegleich mit 1.9.30, im eigenen Loxone-Projekt ändert
  sich nichts.
* Aufgeräumt: die Funktion `cam_anlass_beispiel()` ist entfernt. Sie lieferte das Beispiel `anlass=klingel`
  für die Baustein-Liste bis 1.9.29 und wurde seit 1.9.30 nicht mehr aufgerufen. Den Teil `anlass=…` der
  Adresse erklärt weiter ein Hinweis auf der Seite „ACTi-Kamera Aufnahmen“.
* Aufgeräumt: vier Texte der alten Baustein-Liste (Schwellwertschalter S1/S2, „Schwellwertschalter an
  PTEST“, „Statusbaustein“) sind aus den Sprachdateien entfernt; keine Seite hat sie mehr gezeigt.
* Gerendert unter PHP 7.4, 8.4 und 8.5 (Seiten unverändert), nicht am Gerät angesehen.

## Neu in 1.9.30

Einbindung in Loxone in Vollausstattung: zwei Seiten aus dem gemeinsamen Musterprojekt mit Bildern und
Schritt-für-Schritt-Anleitung; neues Lebenszeichen `ZAEHLER`.

* **Wer nach der Baustein-Liste bis 1.9.29 gebaut hat: die drei Schwellwertschalter („Aufnahme erfolgt“,
  „Push freigegeben“, „Test-Push läuft“) entfernen und `ACTI_PUSHAKTIV` bzw. `ACTI_PTEST` direkt anschließen.**
  Die alte Liste hängte sie an abgefragte Ein/Aus-Werte vor die Benachrichtigungen; hinter einem abgefragten
  Eingang gibt ein Schwellwertschalter bei jeder Abfrage einen kurzen Impuls – „Besuch an der Tür“ und
  „Test-Push“ sind dann jede Minute zu erwarten (an anderer Linie gemessen, an dieser nicht). `ACTI_PUSHAKTIV`
  enthält die Push-Freigabe schon; das UND mit `ACTI_PUSH` und das ODER „Push-Sammler“ entfallen ebenfalls.
* **Reiter „Einbindung in Loxone“, Schritt 4:** Statt der bisherigen Liste mit 28 Zeilen stehen dort die zwei
  Seiten des [LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt), je mit
  Kasten „So übernehmen Sie diese Seite“, Tabelle, Hinweisen und Bild: „ACTi-Kamera“ (17 Zeilen: alle Werte,
  Ausfallerkennung über `ERREICHBAR` und das neue Lebenszeichen `ZAEHLER` mit einer Analogwertvalidierung,
  Störmeldung nach 10 Minuten, Status „Zustand“ und „Archiv“) und „ACTi-Kamera Aufnahmen“ (22 Zeilen: Klingel
  → 3 s → Einzelbild, bei Abwesenheit Bildserie statt Einzelbild, Türtaster und Bewegungsmelder je ein Bild,
  Meldung „Aufnahme bei Abwesenheit“, eigener Test-Push, „Person vor der Kamera“ als Schaltausgang, Status
  „Aufnahmen“). Behälter und Befehlsnamen kommen aus denselben Funktionen wie die Importdateien.
* **Neues Feld `ZAEHLER`** (Lebenszeichen des Minutentakts, 0 bis 999, eins weiter je Lauf, -1 ohne Lauf):
  steht in der Statuszeile direkt hinter `HERZ` (`…;HERZ=…;ZAEHLER=…`, bei einer Kamera ganz hinten), nur
  einmal (wie `HERZ`), nicht über MQTT (dort sind
  `online`/`ts` das Lebenszeichen). Es ändert sich bei jeder Abfrage; bleibt es stehen, steht der LoxBerry oder
  der Minutentakt. `HERZ` taugt dafür nicht: bei laufendem Takt steht es dauerhaft auf 0 oder 1. Kein
  bestehender Suchtext ändert sich, bestehende Importe laufen weiter. **Wer `ZAEHLER` nutzen will,** legt im
  Behälter „ACTi Kamera“ einen Befehl `ACTI_ZAEHLER` mit dem Suchtext `\i;ZAEHLER=\i\v` von Hand an (Minimum
  -1, Maximum 999) – ein neuer Import legt alle Eingänge doppelt an.
* **Texte berichtigt:** Schritt 1 nennt den Ausgang „ACTi Kamera senden“ (wie die Importdatei), Typnamen wie in
  Loxone Config, Reiter MQTT nennt, warum das Musterprojekt den virtuellen HTTP-Eingang nimmt. Der Kommentar
  beider Importdateien kommt aus der Sprachdatei und trägt kein Erzeugungsdatum mehr (betrifft nur neu
  eingelesene Vorlagen).
* Aufnahme, Endpunkt-Aktionen, MQTT-Themen und JSON unverändert. Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am
  Gerät angesehen.

## Neu in 1.9.29

Baustein-Liste in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: `Ausgang von ACTI_PUSHAKTIV (#10)` statt „Eingang = #10 (PUSHAKTIV)“,
  `Ausgang der einzigen Quelle (#24)` statt „Eingang = #24 (einzige Quelle)“, an der Kamera-Kachel
  `V1 = Ausgang von ACTI_ALTER (#3)`. Was aus der eigenen Anlage kommt (Klingeltaster, Türtaster,
  Bewegungsmelder), bleibt in Worten. Gleiche Bausteine, gleiche Verbindungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.9.28

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Statusübersicht über den Reitern:** Minutentakt (das Plugin hat keinen eigenen Dienst), Zahl der
  eingerichteten Kameras, ob die erste Kamera antwortet, und das Alter des letzten Bildes – aus den Dateien,
  die die Seite schon liest, ohne Anfrage an die Kamera.
* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.9.27

Baustein-Liste zum Nachbauen (Nachzug B: X-8, Hausregel A4).
Gemessen mit der gerenderten Oberfläche unter PHP 7.4 und 8.5 gegen die mitgelieferten Vorlagen; nicht am Gerät.

* **Baustein-Liste zum Nachbauen:** Schritt 4 im Reiter „Einbindung in Loxone“ ist jetzt eine nummerierte Liste
  (# | Baustein | Name | Parameter | Eingänge verbinden mit) statt der alten Tabelle ohne Nummern. Sie nennt beide
  Importvorlagen mit ihrem Titel – den virtuellen HTTP-Eingang „ACTi Kamera“ mit allen Befehlen (Befehlserkennung,
  Min/Max, Einheit) und den virtuellen Ausgang „ACTi Kamera senden“ mit den vier Sendebefehlen samt Adresse und
  Aktionstoken –, danach die Klingel-Entprellung und die Push-Logik (Schwellwertschalter, UND, ODER als einzige Quelle
  des Benachrichtigungs-Bausteins, eigener Test-Push, Status-Kachel). Mit mehreren Kameras stehen deren Befehle von
  selbst mit in der Liste.
* Titel, Adressen und Befehle der Liste kommen aus denselben Funktionen wie die Importdateien; die Importdateien selbst
  sind unverändert.
* **In Loxone:** nichts zu tun. Wer die Logik nachbauen will, arbeitet die Liste von oben nach unten ab.

## Neu in 1.9.26

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidungen 16 und 19).
Gemessen an einer Kamera-Attrappe unter PHP 7.4, 8.3 und 8.5; nicht an der Kamera.

* **Neuinstallation:** Reste einer früheren Installation werden schon in
  `preinstall.sh` beiseitegelegt. Kamerakennwort und altes Token kommen nicht mehr
  über die Selbstheilung zurück, und eine saubere Neuinstallation warnt nicht mehr
  fälschlich.
* **Nach einer Beanstandung wird nichts gespeichert:** Schnappschuss-URL ohne
  `http://`/`https://` (bisher wurde still `http://` vorgesetzt, auch vor
  `ftp://` oder `rtsp://`), Leerzeichen oder Anführungszeichen in Adressen, ein
  geleerter Benutzer (gelöscht wird über den Haken) und geleerte Zahlenfelder
  werden beanstandet; das Feld ist markiert und die Eingabe steht wieder da.
* Dieselbe Adressregel gilt beim Zurückspielen einer Sicherung und bei
  „Einstellungen sichern“ (gelbe Warnung).
* Die Loxone-Vorlage gibt Bildern, Bildserien, Zeitraffer, Objekten und Fehlern
  eine Einheit; wer sie nutzt, importiert sie neu.

## Neu in 1.9.25

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an Attrappen
unter PHP 7.4, 8.3 und 8.5; der RTSP-Prüfweg zusätzlich am LoxBerry mit echtem
ffmpeg 7.1 gegen die echte Kamera (nur lesend).

* **Reiter Test: neuer Knopf „RTSP-Weg prüfen“** mit Prüfzeile: ffmpeg holt
  einmal höchstens 8 s lang ein Bild, gespeichert wird nichts. Das Kennwort geht
  über eine Datei (0600, danach gelöscht) an ffmpeg, nie über die
  Kommandozeile. Scheitert es, steht die aussagekräftigste Meldung von ffmpeg da.
  Am Gerät gemessen: die Kamera antwortet, ihr RTSP-Strom (MJPEG) ist für ffmpeg
  aber nicht lesbar („Picture size 0x0 / Invalid data“) – dann die Kodierung in
  der Kamera prüfen, z. B. H.264 statt MJPEG.
* **Eine ausgetragene Kamera wird auch nach Neustart oder Update erkannt.** Ihre
  retained Themen gehen einmal als `-` hinaus (Merker `mqtt_kameras.json` im
  Archivordner; bei Neuinstallation nach `.alt`). Bis 1.9.24 blieben die
  Altwerte nach einem Neustart im Broker stehen.
* Der rote Abo-Hinweis im Reiter MQTT erscheint nur noch, wenn
  `mqtt_subscriptions.cfg` fehlt.
* **Nach einer Beanstandung wird nichts gespeichert** – auch die übrigen Felder
  nicht (bis 1.9.24 wurden sie übernommen). Die eingetippten Werte stehen wieder
  im Formular, das beanstandete Feld ist rot umrandet; Kennwörter kommen nie
  zurück.
* „Einstellungen sichern“ warnt gelb und schreibt `_warnung` in die Datei, wenn
  das Zurückspielen sie abweisen würde; die Datei kommt trotzdem.

## Neu in 1.9.24

Sammelnachzug vom 30.09.2026, sonst keine Änderung: `curl_close()` wird nur
noch unter PHP 7 aufgerufen. Ab PHP 8.0 wirkt der Aufruf nicht mehr, und
PHP 8.5 meldet ihn zur Laufzeit als veraltet. Bei eingeschalteter
Fehleranzeige konnte diese Meldung vor einer Antwort an Loxone landen. Am
LoxBerry mit PHP 7.4 ändert sich nichts.

## Neu in 1.9.23

Die Durchsicht vom 29.09.2026 hatte vier Prüfer (Code, Oberfläche, Installer, MQTT). Jeder Punkt ist gemessen. Zu
jedem gibt es eine Gegenprobe, die an 1.9.22 rot und an 1.9.23 grün ist. Gemessen wurde in WSL mit Attrappen für
Kamera und Broker; der Videoweg zusätzlich am LoxBerry.

**Der Videoweg über RTSP lief nie.**
- `cam_stream.php` rief ffmpeg mit `-stimeout` auf. ffmpeg 7.1.5 auf dem LoxBerry kennt diese Option nicht mehr und
  brach sofort ab. Das Plugin fiel still auf Einzelbilder zurück.
- Jetzt heißt die Option `-timeout`. Am Gerät gemessen: Gegen eine Adresse, die nicht antwortet, endet der Aufruf
  nach 5,4 s mit „Connection timed out“.

**Ausfall wird erkannt.** Steht der Minutentakt, geht `ERREICHBAR` auf 0, sobald die letzte Prüfung älter ist als
der dreifache Prüftakt. `OK` heißt weiter „Adresse eingetragen“.

**Einstellungen und Sicherung.**
- Ein Zurückspielen wurde bisher still rückgängig gemacht:
  - Hatte die Sicherung kein Aktionstoken, stellte die nächste Selbstheilung den alten Stand wieder her.
  - Ein Speichern auf der Seite danach löschte das Kennwort des Bildstroms.
- Jetzt bleiben die zurückgespielten Werte stehen, und die Seite zeigt sie gleich an.
- Formular und Sicherung haben dieselben Grenzen. Die eigene Sicherung ist nach jedem Wert, den das Formular annimmt,
  zurückspielbar, auch mit einem Thema wie `haus/acti`.
- Eingaben werden beanstandet, statt still zurechtgebogen zu werden.
- Das Kamera-Kennwort steht nicht mehr im HTML, auch nicht in Schnappschuss- oder RTSP-Adresse.
- Benutzer und Kennwort lassen sich mit einem Haken löschen.
- Bei voller Speicherkarte bleibt die Konfiguration heil, und im Archiv bleiben keine halben Bilder.
- Nach jedem Absenden wird umgeleitet. F5 löst keine zweite Aufnahme mehr aus.
- Der Knopf „Letztes Bild öffnen“ funktioniert jetzt auch mit gesetztem Stromkennwort.
- Der Reiter Test hat neue Prüfzeilen für das Formularmerkmal, den eigenen Endpunkt und eine heile Konfiguration.
- PHP 8.5 meldet keine Verfallswarnung mehr.

**MQTT.**
- `objekte` ohne erkannte Objekte geht als `-` hinaus, nie leer.
- Die zurückbehaltenen Themen werden geleert und beim Broker nachgelesen. Das gilt beim Wechsel des Themas, beim
  Ausschalten von MQTT und für eine ausgetragene Kamera. Bisher blieben sie für immer stehen.
- Zwischen den Datagrammen liegen 5 ms.
- Die Prüfzeile „Themen“ prüft in beide Richtungen.
- `mqtt_subscriptions.cfg` wird geschrieben.

**Installation.**
- Eine Neuinstallation spielt keine Zugangsdaten einer früheren Installation mehr ein. Sie werden als `.alt`
  beiseitegelegt und einmal genannt. Betroffen war jede Anlage, die eine Fassung bis 1.9.19 deinstalliert hatte,
  denn deren Deinstallation lief nie.
- Im Archivordner bleiben die Bilder. Betriebsdateien einer früheren Installation gehen nach `.alt`.
- Die Deinstallation lässt keine Upgrade-Sicherung mit Klartextkennwort mehr liegen und meldet erst nach dem
  Nachzählen.
- Ein alter Sicherungsbestand wird vor dem neuen Sichern geräumt.
- Eine abgeschnittene Sicherung bleibt als `.kaputt.<Zeit>` erhalten.
- Fehler des Minutentakts stehen in `cron.err`.

## Neu in 1.9.18

- **Das Auswahlfeld hatte gar keinen Pfeil.** Die eigene Feldregel dieser
  Seite setzte `background: #fff` — die Kurzform löscht das
  Hintergrundbild, mit dem die LoxBerry-Oberfläche den Pfeil zeichnet.
  Übrig blieb ein Feld, das aussieht wie ein Textfeld; wer nicht
  hineinklickt, erfährt nicht, dass eine Auswahl dahintersteht. Am
  05.09.2026 im Browser gegen die Rahmen-CSS des Geräts gemessen (LoxBerry 4.0.0.15)
  und behoben: die Seite zeichnet den Pfeil jetzt selbst
  (`Regeln/04`). Sonst ist an dieser Fassung nichts geändert.

## Funktionen

- **Schnappschuss auf Zuruf** — ausgelöst von Loxone: Klingel, Türtaster,
  Bewegungsmelder; der Anlass wird mitgespeichert
- **Bildserie** („Clip") über mehrere Sekunden, ohne ffmpeg oder Zusatzpakete —
  sie setzt danach dieselben Werte wie ein Einzelbild, also auch `PUSHAKTIV`
- **Letztes Bild unter fester Adresse** (`letztesbild.jpg`) für Kamera-Kachel,
  Webseiten-Baustein oder Push-Anhang — ohne Zugangsdaten in der URL. Seit
  1.9.19 abschaltbar: dann gibt es das Bild nur über `cam.php?letztes=1`, und
  mit gesetztem Stromkennwort nur mit Token
- **Ausfallerkennung**: das Plugin fragt die Kamera in einstellbarem Takt, ob sie
  antwortet, und meldet `ERREICHBAR` sowie `FEHLER` (fehlgeschlagene Prüfungen in
  Folge) an Loxone. Seit 1.9.30 zählt das Lebenszeichen `ZAEHLER` je Minutentakt
  eins weiter. Bleibt der Minutentakt selbst stehen, wächst `HERZ`, und
  seit 1.9.23 steht `ERREICHBAR` auf 0, sobald die letzte Prüfung älter ist als
  das Dreifache des Prüftakts (`OK` heißt weiter nur „Adresse eingetragen“)
- **Push-Auslöser für Loxone**: `PUSHAKTIV=1` für ein einstellbares Zeitfenster
  nach jeder Aufnahme
- **Zeitraffer**: täglich zur eingestellten Uhrzeit ein Bild in den Unterordner
  `timelapse` (Dateiname = Datum); ist `ffmpeg` vorhanden, wird daraus
  `zeitraffer.mp4` neu erzeugt (seit 1.9.32 im Archiv, `cam.php?video=1`)
- **Archiv-Bereinigung** täglich um 03:35 Uhr, nach **Alter, Anzahl und Größe**
  (jeweils 0 = unbegrenzt) über Bilder, Bildserien und Zeitraffer. Bei Alter
  und Anzahl bleibt je Kamera und Art das Neueste liegen, bei der Größe nur
  die neueste Aufnahme überhaupt
- **KI-Objekterkennung** (optional) über CodeProject.AI oder DeepStack:
  erkannte Objekte erscheinen im JSON, in den Webhooks, per MQTT und als
  `ERKANNT=` in der Loxone-Ausgabe; `PERSON=1` ist der fertige Schalter
- **Webhooks**: Webhook 1 als POST mit JSON, Webhook 2 als GET mit Parametern
- **MQTT** über das LoxBerry MQTT Gateway, mit Lebenszeichen (`zaehler` je Minute), damit
  ein toter Dienst nicht wie ein ruhiges Haus aussieht; **JSON** für Drittsoftware
- **Befehle aus Loxone** über die Befehlsbrücke (MQTT) und weiter über HTTP mit Aktionstoken
- **Fertige Importdateien für Loxone Config** — Befehle über das Gateway (VQ_actikamera.xml),
  für bestehende Anlagen der HTTP-Eingang und die HTTP-Ausgänge samt Aktionstoken
- **Aufnahmen ansehen** in der Oberfläche: Bilder und Serien groß, Zeitraffer-Film,
  kurzes Livebild, Filter nach Anlass und Kamera
- **Schaubild**: der heutige Tag, sieben Tage nach Anlass, Ringe für Archiv und
  Erreichbarkeit
- Reiter: Einstellungen, Schaubild, MQTT, Einbindung in Loxone (Schritt für Schritt, mit zwei
  Baustein-Seiten aus dem Musterprojekt), Aufnahmen, Test, Logdateien

## Einbindung in Loxone

Der Reiter *Einbindung in Loxone* führt Schritt für Schritt durch beide Richtungen, mit den fertigen
Importdateien (virtueller HTTP-Eingang „ACTi Kamera“, virtueller Ausgang „ACTi Kamera senden“) und in Schritt 4
den **Baustein-Listen** der zwei Seiten zum Nachbauen. Fertig verbunden stehen die Bausteine auf den Seiten
„ACTi-Kamera“ und „ACTi-Kamera Aufnahmen“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) – die ganze
Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Mehrere Kameras

Das Plugin führt bis zu **vier** Kameras. Die erste behält dabei alles, was sie
vorher hatte — die Konfigurationsschlüssel (`host`, `user`, `pass`), den
Ablageordner `bilder/` und die Feldnamen `OK`, `ALTER`, `PUSHAKTIV`. Jede
weitere trägt ihre Nummer:

| | Kamera 1 | Kamera 2 |
|---|---|---|
| Konfiguration | `host`, `user`, `pass` | `host2`, `user2`, `pass2` |
| Ablage | `bilder/`, `clips/`, `timelapse/` | `bilder2/`, `clips2/`, `timelapse2/` |
| Werte in Loxone | `OK`, `ALTER`, `PUSHAKTIV` … | `OK2`, `ALTER2`, `PUSHAKTIV2` … |
| Befehl | `?foto=1&anlass=klingel&token=…` | `?foto=1&anlass=klingel&kamera=2&token=…` |
| MQTT | `acti/OK` | `acti/OK2` |

**Wer eine zweite Kamera ergänzt, muss an der ersten in Loxone nichts
anfassen.** Beide Importdateien wachsen einfach um die neuen Bausteine; Loxone
Config legt beim Import neu an und überschreibt nichts.

`PUSH`, `PTEST`, `HERZ` und `ZAEHLER` gibt es genau einmal — ein Test-Push und ein
Minutentakt gehören zum Plugin, nicht zu einer Kamera. Stünden sie je Kamera
da, sähe man auf einer Anlage mit vier Kameras viermal denselben Wert und
hielte ihn für vier Messungen.

Eingerichtet wird eine weitere Kamera im Reiter *Einstellungen*: dort steht
unter der letzten Kamera immer ein leerer Abschnitt. Sobald eine Adresse
eingetragen und gespeichert ist, führt das Plugin die Kamera mit.

Ausgetragen wird sie, indem man ihre Adresse leert und speichert. Ihre
zurückbehaltenen MQTT-Themen (`BILDER2`, `letztes_bild2` …) gehen dann im
nächsten Minutentakt einmal als `-` hinaus, auch wenn der LoxBerry dazwischen
neu gestartet wurde. Welche Kameras zuletzt gesendet wurden, merkt sich das
Plugin in `data/plugins/actikamera.archiv/mqtt_kameras.json`.

## Auslösung durch die Kamera selbst

Viele ACTi-Kameras können bei eigener Bewegungserkennung eine Adresse
aufrufen. Dann braucht es keinen Bewegungsmelder an Loxone. Eingerichtet
wird das im Web-Konfigurator an **drei** Stellen — und die Adresse verteilt
sich dabei auf zwei Felder:

| Wo | Was hinein gehört | Grenze |
|---|---|---|
| *Ereignis → Ereignis-Server → HTTP-Server 1* | nur der Rechner: `192.0.2.14` | 64 Zeichen |
| *Ereignis → Ereignis-Setup → URL-Befehle senden → [+] bei Befehl 1* | Pfad und Anhang | 255 Zeichen |
| *Ereignis → Ereignis-Liste → 1* | die Regel: Bewegung → URL-Befehl 1 | — |

In das zweite Feld gehört nur der Pfad, ohne Rechner und ohne `http://`:

    /plugins/actikamera/e.php?t=<12 Zeichen>

Die fertige Adresse samt Zeichenzahl steht im Reiter *Einbindung in Loxone*.
Anhängen lässt sich `&a=klingel` für einen anderen Anlass und `&c=1` für eine
Bildserie. Das untere Feld *Befehl als Ereignis wird inaktiv* bleibt leer —
sonst kommt am Ende jeder Bewegung ein zweites Bild.

### Max. Verbindungszeit darf nicht 0 sein

**Der wichtigste Satz dieses Abschnitts.** Im Dialog *HTTP-Server 1* steht
ab Werk eine **Max. Verbindungszeit von 0 Sekunden**. Dabei bricht die Kamera
jeden ausgehenden Aufruf ab, bevor er das Gerät verlässt — und zwar lautlos:
ihr eigenes Protokoll verzeichnet ausschließlich eingehende Zugriffe, ein
gescheiterter Anruf hinterlässt dort keine Spur.

Solange dort 0 steht, bleibt alles wirkungslos: der Testknopf, die
Bewegungsregel, auch nach einem Neustart. Gemessen: mit 0 kam über drei
Stunden lang kein einziger Aufruf an, drei Sekunden nach der Umstellung auf
10 der erste.

Steht dort ein Wert und es passiert trotzdem nichts, hilft das Protokoll des
Plugins weiter — `e.php` schreibt **jeden** Aufruf mit, auch den abgewiesenen,
samt Adresse des Anrufers. Steht dort die Adresse der Kamera, kommt sie durch.

### Die übrigen Felder

Der ACTi-Konfigurator verlangt im HTTP-Server-Dialog **Benutzername**,
**Benutzerpasswort** und einen **Netzwerkport**; ohne sie lässt er das Formular
nicht speichern. Der Port ist `80`, die Anmeldedaten sind beliebig — der
Endpunkt wertet sie nicht aus (gemessen mit und ohne Basic-Kopf, als GET und
als POST). Ein echtes Kennwort gehört trotzdem nicht hinein: die Kamera schickt
es bei jedem Auslösen als HTTP-Basic über das Netz, und das ist nur Base64.

In der Regel selbst (*Ereignis-Liste → 1*) gehören **Dauer 24:00** und alle
sieben Wochentage; eine Dauer von 01:00 lässt die Regel nur zwischen
Mitternacht und ein Uhr greifen. Unter *Antwort an* genügt **URL-Befehl
senden → URL-Befehl 1**; alles andere bleibt leer.

### Warum ein eigenes Token

Nicht wegen der Länge — die gewöhnliche Adresse über `cam.php` bräuchte mit
dem 32-stelligen Aktionstoken 89 Zeichen und passt in die 255 mühelos.

**Dieses Token darf ausschließlich aufnehmen.** Es kann das Archiv nicht
aufräumen und keine Diagnose lesen — wer ein Token in ein fremdes Gerät legt,
gibt ihm nur, was es braucht. Und jede Kamera hat ihr eigenes: das Token sagt
dem Plugin selbst, welche gemeint ist, ohne dass ein `&kamera=` in der Adresse
steht.

### Mindestpause

Der ACTi-Konfigurator schlägt ein *Auslösungsintervall* von einer Sekunde vor.
Bleibt es dabei, ruft die Kamera bei Regen oder Laub im Sekundentakt an —
3600 Bilder je Stunde. Die **Mindestpause** in den Einstellungen fängt das ab;
weitere Aufrufe innerhalb der Pause werden abgewiesen und **gemeldet**
(`ACTI;OK=0;ERR=PAUSE;REST=…`), nicht stillschweigend verworfen.

Ab Werk steht sie auf 0, also aus: eine Bremse, die niemand bestellt hat,
verschluckt sonst nach einem Update eine Klingelaufnahme, und das fällt erst
auf, wenn jemand vor der Tür stand. Wer die Kamera selbst auslösen lässt,
sollte 20–30 Sekunden eintragen.

## Aktionstoken

Jeder Aufruf, der **etwas auslöst**, verlangt seit 1.9.8 ein Token. Es wird beim
ersten Öffnen der Oberfläche erzeugt und steht im Reiter *Einbindung in Loxone*
samt den vollständigen Adressen zum Abschreiben; einfacher ist der Knopf, der die
Importdatei für die virtuellen Ausgänge erzeugt.

Ob eine in Loxone eingetragene Adresse noch stimmt, beantwortet

    /plugins/actikamera/cam.php?selftest=1&token=<TOKEN>

ohne dass etwas ausgelöst wird — Antwort `SELFTEST;OK=1;TOKEN=OK`, bei falschem
Token HTTP 403 und `SELFTEST;OK=0;ERR=TOKEN`.

> **Beim Update von 1.9.7 oder älter:** die bisher in Loxone eingetragenen
> Adressen ohne Token werden ab 1.9.8 mit HTTP 403 abgewiesen. Ein virtueller
> Ausgang wertet die Antwort nicht aus — der Ausfall bliebe still. Die Ausgänge
> müssen deshalb einmal nachgezogen werden.

## Endpunkte

| Aufruf | Token | Zweck |
|---|---|---|
| `/plugins/actikamera/cam.php` | nein³ | Loxone-Zeile `ACTI;OK=..;ALTER=..;PUSHAKTIV=..;…` |
| `…/cam.php?json=1` | nein³ | Zustand als JSON |
| `…/cam.php?video=1` | nein¹ | Zeitraffer-Video (seit 1.9.32) |
| `…/cam.php?letztes=1` | nein¹ | letztes Bild als JPEG (seit 1.9.19) |
| `…/cam.php?bild=<Datei>` | nein¹ | eine bestimmte gespeicherte Aufnahme |
| `…&kamera=<n>` | — | an jedem Aufruf: welche Kamera gemeint ist (ohne Angabe die erste) |
| `…/cam.php?serie=<Ordner>&nr=<n>` | nein¹ | ein Bild aus einer Bildserie |
| `…/cam.php?zeitraffer=<Datei>` | nein¹ | ein Zeitrafferbild |
| `…/cam_stream.php` | nein¹ | fortlaufender MJPEG-Strom (`IntVideoUrl`) |
| `…/cam_stream.php?einzeln=1` | nein¹ | Einzelbild (`IntAlertImage`) |
| `…/cam.php?selftest=1&token=…` | **ja** | prüft nur das Token, löst nichts aus |
| `…/cam.php?foto=1&anlass=…&token=…` | **ja** | Bild aufnehmen |
| `…/cam.php?clip=1&anlass=…&token=…` | **ja** | Bildserie aufnehmen |
| `…/cam.php?timelapse=1&token=…` | **ja** | Zeitrafferbild jetzt aufnehmen |
| `…/cam.php?cleanup=1&token=…` | **ja** | Archiv jetzt aufräumen |
| `…/cam.php?ptest=1&token=…` | **ja** | Test-Pushnachricht auslösen |
| `…/cam.php?test=1&token=…` | **ja** | Verbindungstest im Klartext |
| `…/cam.php?diag=1&token=…` | **ja** | Diagnose: alle Befehls- und Anmeldevarianten |
| `…/cam.php?sys=1&token=…` | **ja** | Auskunft der System-Schnittstelle |
| `…/e.php?t=<Auslöse-Token>` | **ja²** | kurzer Auslöser für Geräte mit knappem Adressfeld |

¹ Lesend, deshalb ohne Aktionstoken. Ist in den Einstellungen ein **Stromkennwort**
hinterlegt, verlangen diese Aufrufe zusätzlich `&t=<Kennwort>` oder seit 1.9.43 die
Kopfzeile `X-Token: <Kennwort>` (beide zugleich nur mit demselben Wert). Bis 1.9.18 galt das
für `?letztes=1` **nicht** — am 06.09.2026 an der Anlage gemessen: `?bild=…`
antwortete mit HTTP 403, `?letztes=1` mit HTTP 200 und dem aktuellen Bild.

² Eigenes, kurzes Token je Kamera — es darf **nur** aufnehmen, nicht aufräumen
und nicht die Diagnose lesen.

Ein Anlass darf höchstens 200 Zeichen lang sein, sonst antwortet `cam.php` mit HTTP 400 und
`ACTI;OK=0;ERR=ANLASS`.

³ Seit 1.9.32 nur mit dem Haken `endpunkt_ein` (Reiter Einbindung, „Bestehende Anlagen“; nach einem Update
an, nach einer Neuinstallation aus). Sonst `403` mit `ACTI;OK=0;ERR=ENDPUNKT_AUS`.

## Sicherheit und Datenschutz

- Zugangsdaten stehen in `config/plugins/actikamera/cam.json` **und** in der
  Zweitschrift `config/plugins/actikamera.backup.json`, die ein Update
  überlebt; beide werden auf `chmod 600` gesetzt (nur für den Besitzer
  lesbar). Wer den LoxBerry weitergibt, denkt an beide Dateien.
- Das Passwort wird in der Oberfläche nie angezeigt und im Protokoll
  maskiert — seit 1.9.17 die Kennwörter **aller** Kameras sowie Aktions-
  und Stromtoken, vorher nur das der ersten Kamera
- Auch auf dem RTSP-Weg steht das Kennwort nicht auf der Kommandozeile:
  ffmpeg bekommt die Adresse über eine ffconcat-Datei (`chmod 600`, danach
  gelöscht), im Livebild ebenso wie beim Knopf *RTSP-Weg prüfen* im Reiter
  Test. Meldet die Prüfzeile „Picture size 0x0“ oder
  „Invalid data“, antwortet die Kamera, aber ihr RTSP-Strom ist für ffmpeg
  nicht lesbar – Kodierung in der Kamera prüfen (z. B. H.264 statt MJPEG).
- `?diag=1` nennt Länge sowie erstes und letztes Zeichen des Passworts und ist
  deshalb seit 1.9.8 tokenpflichtig
- Die Formulare der Oberfläche tragen ein Merkmal gegen fremde Absender
- Die Deinstallation überschreibt und löscht die Zweitschrift mit den
  Zugangsdaten, räumt die Marke `data/plugins/actikamera.upgrade_laeuft`
  weg und leert seit 1.9.22 die zurückbehaltenen MQTT-Themen des Plugins;
  die Aufnahmen bleiben absichtlich stehen. Das Skript liegt als
  `uninstall/uninstall` im Archiv — nur diesen Ort führt LoxBerry aus. Die
  frühere Wurzeldatei `uninstall.sh` lief nie und ist seit 1.9.23 entfernt
- Musste die Konfiguration aus der Zweitschrift geheilt werden, bleibt der
  verdrängte Stand als `config/plugins/actikamera/cam.json.kaputt` mit
  `chmod 600` liegen — er kann Zugangsdaten tragen. Der Installer räumt ihn
  beim nächsten Update und bei der Deinstallation mit dem Ordner ab
- Im Plugin sind **keine persönlichen Daten** enthalten
- Aufnahmen liegen lokal auf dem LoxBerry und werden nach der eingestellten
  Aufbewahrungszeit gelöscht

### Wo die Aufnahmen liegen

Unter `data/plugins/actikamera.archiv/` — also **neben** dem
Datenverzeichnis, nicht darin. Grund: der LoxBerry-Installer räumt
`data/plugins/actikamera/` vor jedem `postinstall.sh` vollständig ab; gemessen
mit einem Prüfstand, der genau diesen Schritt nachbildet, waren nach einem
Update sieben von sieben Aufnahmen weg. Am neuen Ort überstehen sie das Update,
so wie die Zweitschrift der Konfiguration es seit jeher tut. Ein eigener Ort
(USB-Platte, Netzlaufwerk) lässt sich in den Einstellungen eintragen.

> **Beim Update von 1.9.7 oder älter:** `preupgrade.sh` holt die Aufnahmen an
> den neuen Ort, bevor der Installer aufräumt. Ob LoxBerry dabei das
> `preupgrade.sh` der alten oder der neuen Fassung ausführt, ist nicht
> gemessen — läuft das alte, kennt es den neuen Ort noch nicht. Sicher ist der
> Handgriff vorher, auf dem LoxBerry:
>
>     mv /opt/loxberry/data/plugins/actikamera /opt/loxberry/data/plugins/actikamera.archiv

## Fassung 1.9.22 — Nachlese: Retain, Archiv, Wurzel, Zweitschrift (25.09.2026)

**Nicht mehr zurückbehalten: `OK`, `ERREICHBAR`, `FEHLER`, `PUSHAKTIV`, `PTEST`**
(je Kamera, `PTEST` nur einmal). `OK` heißt hier „Adresse eingerichtet" und
wird vom Plugin aus seiner Konfiguration gebildet, `ERREICHBAR` und `FEHLER`
aus dem Erfolg seiner eigenen Abfrage — keiner der drei Werte kommt von der
Kamera. `PUSHAKTIV` und `PTEST` werden allein durch die Uhr falsch. Stand ein
solcher Wert zurückbehalten im Broker, las Loxone nach einem Neustart von
Broker oder Gateway den letzten Stand eines Minutentakts, der vielleicht längst
steht. `ok` und jede andere Aussage des Plugins über sich selbst gehen deshalb
nie retained hinaus, ebenso nichts, was allein durch die Uhr veraltet. Zurückbehalten
bleiben die Zustände der Kamera und des Archivs: `BILDER`, `CLIPS`,
`ZEITRAFFER`, `PERSON`, `OBJEKTE`, `PUSH`, `letztes_bild`, `anlass`, `zeit`.

**Die Altwerte aus 1.9.19 bis 1.9.21 werden abgeräumt.** Der Minutentakt fragt
den Broker selbst (MQTT 3.1.1, mit `Brokeruser`/`Brokerpass` aus der
`general.json`, ohne Zusatzbibliothek), welche der alten Themen dort noch
stehen, und schickt für genau diese eine leere `retain`-Nachricht über den
UDP-Eingang des Gateways — unmittelbar vor dem gültigen Wert. Erst wenn der
Broker meldet, dass nichts mehr steht, legt er den Merker
`data/plugins/actikamera/retain_altlast_bestaetigt` (Kennung mit Präfix und
Themenliste); ein Senden allein zählt nicht, denn der UDP-Eingang verwirft
unter Last Datagramme, ohne dass der Absender es merkt. Eine abgewiesene
Anmeldung (CONNACK ≠ 0) oder ein abgelehnter Filter (SUBACK 0x80) heißt „nicht
zu fragen", nie „nichts da".

**Grenze:** Ist der Broker nicht zu fragen, gibt es keinen Beleg und damit
keinen Merker. Dann geht seit 1.9.23 **höchstens einmal je Stunde** vor jedem
der alten Themen ein leeres `retain` hinaus, dazu der Wert selbst (bis 1.9.22
in jedem Minutentakt: bei einer Kamera zehn Datagramme mehr je Minute), und am
Miniserver kann dabei kurz ein leerer Wert ankommen, unmittelbar gefolgt
vom gültigen. Das Protokoll sagt das einmal am Tag. Was stehen bleibt, lässt
sich mit `mosquitto_pub -r -n -t <thema>` von Hand löschen.

**Der volle Satz geht wieder hinaus** — einmal nach dem Update und nach jedem
Wechsel des Themenpräfixes, danach spätestens alle 30 Minuten. Bis 1.9.21
merkte sich der Doppelt-senden-Filter unter `/tmp/actikamera` nur Werte; ein
Wert, der sich nie änderte, ging nach einem Update nie wieder hinaus (am Gerät
10.09.2026 für 1.9.19 gemessen: 5 von 14 zurückbehaltenen Themen im Broker).
Ohne diesen Satz käme ein flüchtiges Thema wie `OK` nach einem Neustart des
Miniservers erst bei der nächsten Änderung wieder.

**Die Deinstallation leert die zurückbehaltenen Themen** des Plugins — für
alle vier Kameraplätze, auch bei ausgeschaltetem MQTT. Sie fragt vorher und
nach jeder Runde den Broker, schickt nur, was noch steht, höchstens drei
Runden, und sagt am Ende, ob der Broker leer ist oder welche Themen von Hand
zu löschen bleiben.

**Ein ausgepacktes Archiv wirkt nicht mehr auf die Anlage.** Die Pfade der
Anlage gelten nur, wenn das Plugin dort installiert liegt oder `LBHOMEDIR`
**und** `LBPPLUGINDIR` ausdrücklich gesetzt sind; sonst bleibt alles im
Archivordner. Bis 1.9.21 schrieb `bin/cam_cron.php` aus einem Archiv den
Herzschlag der Anlage und sendete deren MQTT-Werte, `cam.php` nahm das
Aktionstoken der Anlage an und legte `PTEST` in deren Zwischenspeicher, die
Oberfläche schrieb deren Konfiguration. `cam_cron.php` aus einem Archiv endet
jetzt mit Rückgabewert 1 und nennt die gefundene Installation.

**Keine Pfade ab `/` mehr.** Die Installationsskripte (`preupgrade.sh`,
`postinstall.sh`, `postupgrade.sh`, `uninstall/uninstall`) nehmen die Wurzel
aus dem fünften Argument oder `LBHOMEDIR`, sonst nur ein Verzeichnis mit
`config/system/general.json`; ohne Wurzel warnen sie und tun nichts. Bis 1.9.21
lagen dann alle Pfade ab `/`. Die Bibliothek erkennt die Wurzel ebenfalls nur
an `general.json`, die Sprachdateien kommen ohne Wurzel aus dem Plugin selbst
(nicht mehr aus `/templates/…` oder dem festen Heimpfad des Geräts), und
`htmlauth/index.php` und `bin/cam_cron.php` suchen die Bibliothek nur dann im
installierten Baum, wenn sie selbst dort liegen.

**Zweitschrift und Upgrade-Sicherung nach Inhalt.** Inhalt heißt: lesbares
JSON und für mindestens eine Kamera eine Adresse oder ein Aktionstoken. Die
Zweitschrift `actikamera.backup.json` wird nur noch eingespielt, wenn sie
Inhalt trägt und `cam.json` keinen; ein verdrängter Stand bleibt als
`cam.json.kaputt` (0600) liegen. Die Upgrade-Sicherung wird nur mit Inhalt
zurückgeholt und erst gelöscht, wenn sie byteweise in `cam.json` angekommen
ist — bis 1.9.21 genügte dafür irgendein Inhalt in `cam.json`, auch der
ältere aus der Zweitschrift. Meldungen wie „wiederhergestellt" oder
„zurückgeholt" stehen nur noch da, wenn es geschehen ist.

Der Reiter **Test** prüft neu, dass keine dieser Aussagen wieder retained
geriete.

Nachgestellt in WSL mit Attrappen für UDP-Eingang und Broker, PHP 7.4.33 und
8.4.24, nicht am Gerät (`Pruefung-ACTiKamera-1.9.22/`: 71 Fälle, vorher 49
rot, nachher 0; Eichung 20 Rückbauten, jeder an seinen Fällen rot).

## Fassung 1.9.21 — Schlusswort nach dem Update, Digest, Bildnamen (24.09.2026)

**Nach einem Update fordert die Installation nicht mehr zur Ersteinrichtung
auf.** Bis 1.9.20 endete `postinstall.sh` immer mit dem Rat, Adresse,
Benutzer und Passwort der Kamera einzutragen — auch wenn die Einstellungen
gerade übernommen worden waren. Jetzt steht dort „die Einstellungen der
Kamera sind übernommen", sobald für mindestens eine Kamera eine Adresse
eingetragen ist; die Anleitung erscheint nur noch bei der Erstinstallation,
wenn keine Kamera eingetragen ist, oder als Warnung aus `postupgrade.sh`,
wenn die Rückholung gescheitert ist.

**Digest-Anmeldung mit leerem `opaque=""`.** Ein leerer Wert in
Anführungszeichen kam bis 1.9.20 als NULL an (PHP 8: Warnung „Undefined
array key 3"), und `opaque` fehlte in der Antwort an die Kamera. Er wird
jetzt als leerer Wert übernommen und zurückgeschickt.

**Millisekunden im Bildnamen unabhängig von der Locale.** Der Name wurde
mit `%.3f` gebildet; unter einer Locale mit Dezimalkomma fielen die
Millisekunden auf `000`, und zwei Aufnahmen derselben Sekunde mit gleichem
Anlass überschrieben sich. Jetzt `%.3F`.

**Die Upgrade-Sicherung bleibt liegen, wenn die Rückholung scheitert.**
`postupgrade.sh` räumte sie ab, sobald `cam.json` nicht leer war — das traf
auch den Platzhalter `{}`, und nach einer gescheiterten Rückholung gab es
weder Konfiguration noch Sicherung. Jetzt wird sie nur gelöscht, wenn die
Konfiguration danach eine Adresse oder ein Aktionstoken trägt; sonst nennt
eine Warnung ihren Pfad.

Nachgestellt in WSL und mit PHP 7.4.33 und 8.4.24, nicht am Gerät
(`Pruefung-ACTiKamera-1.9.21/`).

## Fassung 1.9.20 — die Minute mitten im Update (17.09.2026)

Beim Update legt LoxBerry die Cron-Datei fast eine Minute vor
`postinstall.sh` an; der Minutentakt läuft in dieser Lücke schon mit den
neuen Dateien, aber ohne Konfiguration. Nachgestellt in WSL, nicht am Gerät.
Sieben Punkte sind behoben:

**Das Protokoll verliert beim Update keine Zeilen mehr.** `preupgrade.sh`
sicherte `cam.log`, `postupgrade.sh` kopierte es zurück — obwohl der
Installer den Protokollordner gar nicht abräumt. Die Kopie von vorher
überschrieb damit alles, was während des Updates geschrieben wurde
(gemessen: die Zeile „antwortet nicht" aus der Lücke war danach weg). Das
Protokoll wird jetzt weder gesichert noch zurückkopiert.

**Die Archiv-Bereinigung löscht nie mehr nach Vorgabewerten.** Fehlte die
Zweitschrift der Konfiguration, lief die tägliche Bereinigung in der Lücke
mit 90 Tagen Aufbewahrung statt mit dem eingestellten Wert (gemessen: eine
200 Tage alte Aufnahme bei eingestellten 3650 Tagen gelöscht) und galt für
den Tag als erledigt. Jetzt wird sie ausgelassen, solange `cam.json` fehlt,
leer ist oder nur `{}` enthält, und am selben Tag nachgeholt, sobald die
Konfiguration wieder da ist; das Protokoll sagt es einmal am Tag. Dasselbe
gilt nach einer Neuinstallation: bis die Einstellungen einmal gespeichert
sind, räumt das Plugin nichts auf — auch keine Aufnahmen, die eine frühere
Installation im Archiv zurückgelassen hat.

**Während der Aktualisierung ruhen Plugin-Seite und Minutentakt.**
`preupgrade.sh` legt als Erstes die Marke
`data/plugins/<ordner>.upgrade_laeuft` neben den Datenordner, `postupgrade.sh`
entfernt sie als Letztes, die Deinstallation räumt sie weg, und älter als eine
Stunde gilt sie nicht — eine abgebrochene Installation legt das Plugin nicht
für immer still. Solange sie gilt, zeigt die Plugin-Seite nur einen Hinweis
und speichert nichts, und der Minutentakt beendet sich sofort. Gemessen war
vorher: die in dieser Minute geöffnete Seite schrieb alle 87 Einstellungen
samt einem frischen Aktionstoken nach `cam.json` **und** in die Zweitschrift —
danach galt die Konfiguration als eingerichtet, und die Zweitschrift trug
Vorgabewerte mit einem Token, das in Loxone nirgends steht. Der Takt
überschrieb in derselben Minute den Betriebszustand im Archiv mit dem Ergebnis
eines Abrufs ohne Kameraadresse.

**Das bloße Öffnen der Plugin-Seite legt keine Aufbewahrungsgrenze mehr
fest.** Bisher schrieb die Seite beim ersten Aufruf die vollständige
Vorgabenliste — darunter 90 Tage Aufbewahrung — in `cam.json`. Wer das Plugin
neu installierte und ein Archiv einer früheren Installation liegen hatte,
verlor beim nächsten nächtlichen Lauf Aufnahmen, ohne je eine Grenze gewählt
zu haben. In `cam.json` landen beim Öffnen jetzt nur noch die beiden Token,
die das Plugin selbst würfelt; alles andere kommt erst beim ausdrücklichen
Speichern hinein. Die Token zählen dabei nicht als „eingerichtet". Solange
nichts gespeichert ist, sagt der Reiter *Aufnahmen* ausdrücklich, dass die
angezeigten Grenzen Vorschläge sind und nichts gelöscht wird.

**Die Selbstheilung entscheidet nach Inhalt, nicht nach Form.** Eine
`cam.json`, die zwar Inhalt hat, aber kein Aktionstoken — etwa nach einem
abgebrochenen Schreibvorgang —, wurde bisher nicht aus der Zweitschrift
geheilt: Die Seite würfelte ein neues Token und kopierte es über die
Zweitschrift, womit das alte Token endgültig weg war und jede Loxone-Adresse
ins Leere lief. Jetzt wird zuerst geheilt; der verdrängte Stand bleibt als
`cam.json.kaputt` mit den Rechten 0600 daneben liegen.

**Die Zweitschrift wird nie durch einen Stand ohne Aktionstoken ersetzt.**
Sie ist der einzige Rückweg nach einem Update; ohne Token ist sie wertlos.
Trägt der zu speichernde Stand kein Token, die Zweitschrift aber eines, bleibt
sie unangetastet, und das Protokoll sagt es.

**Die Deinstallation liegt jetzt auch dort, wo LoxBerry sie wirklich sucht.**
Das Skript, das die Zweitschrift mit Benutzername und Kamerapasswort
überschreibt und löscht, lag nur als `uninstall.sh` an der Archivwurzel.
Gemessen ist aber (`Regeln/06`, Abschnitt *Deinstallation*, am Gerät am
17.09.2026 in `sbin/plugininstall.pl` nachgesehen): der Installer kopiert
`uninstall/uninstall` nach `data/system/uninstall/<ordner>` und ruft **diese**
Datei auf. Von 306 Plugin-Ordnern im Arbeitsordner führen 304 genau diese
Form; die sechs Ausnahmen waren alle Fassungen dieser Linie. Die
Wurzeldatei lief nie: der Installer sucht nur `uninstall/uninstall*`
(`plugininstall.pl:1152`, Prüfung vom 29.09.2026) und hat `uninstall.sh`
weder kopiert noch ausgeführt. Seit 1.9.23 ist sie entfernt.

## Fassung 1.9.19 — am Gerät nachgemessen (06.09.2026)

Seit dem 05.09.2026 lässt sich am laufenden LoxBerry messen statt zu vermuten.
Acht Punkte kamen dabei heraus; sieben sind hier behoben, der achte ist eine
Einstellung.

**Das aktuelle Bild hängt jetzt am Stromkennwort.** Gemessen an der Anlage:
`cam.php?bild=…` antwortete ohne Token mit **HTTP 403**, `cam.php?letztes=1`
dagegen mit **HTTP 200** und 704 137 Byte — dem aktuellen Bild der Haustür, von
jedem Gerät im Heimnetz. Der Grund: das Tor in `cam.php` prüfte `bild`, `serie`
und `zeitraffer`, `letztes` stand dahinter. Jetzt steht es mit darin. **Das gilt
nur, wenn ein Stromkennwort gesetzt ist** — ohne eines ändert sich nichts.

**Der Webordner lässt sich nicht mehr auflisten.** Ein Aufruf von
`/plugins/actikamera/` lieferte eine „Index of“-Liste, weil LoxBerry den
`html`-Baum mit `Options +Indexes` fährt. Ein `index.php`, das mit 403
antwortet, beendet das — dasselbe Muster wie im Intercom-Plugin.

**Das letzte Bild liegt jetzt maßgeblich im Archiv**, das ein Update überlebt;
die feste Adresse im Webordner wird zusätzlich bedient. Der neue Schalter
*Letztes Bild unter der festen Adresse anbieten* steht ab Werk **an** — für jede
bestehende Anlage ändert sich also nichts. Wer ihn herausnimmt, bekommt das
Bild nur noch über `cam.php?letztes=1`, eine dort liegengebliebene Datei wird
einmal entfernt und gemeldet. Der Reiter *Test* sagt, wenn ein Stromkennwort
gesetzt ist und die feste Adresse trotzdem offensteht.

**MQTT: Zustände gehen jetzt zurückbehalten (retained) hinaus.** Dass der
UDP-Eingang des MQTT-Gateways `retain <thema> <wert>` genauso versteht wie
`publish`, ist am laufenden Gateway belegt — an der Quelle
(`mqttgateway.pl`, `sub udpin`) und mit einer Probe, bei der die
`publish`-Zeile nicht stehenblieb und die `retain`-Zeile schon. Damit steht
der Zustand der Kamera nach einem Neustart des Brokers sofort wieder an.

**Das Lebenszeichen geht nie retained hinaus** und trägt nur noch `online` und
`ts`. Bis 1.9.18 hingen `erreichbar`, `fehler` und `name` in Kleinschreibung
mit darin — drei Themen, die in keiner Themenliste standen. Dieselben Werte
liefert der Zustandsweg unter ihren dokumentierten Namen `ERREICHBAR` und
`FEHLER`.

**`ALTER` geht nicht mehr über MQTT.** Der Wert ändert sich jede Minute und kam
damit an dem Filter vorbei, der nur Änderungen sendet (gemessen: `acti/ALTER`
47, eine Minute später 48). Wie alt die letzte Aufnahme ist, sagt das
zurückbehaltene Thema `zeit` — ein Zeitstempel, aus dem der Miniserver das
Alter selbst rechnet. **Wer in Loxone einen virtuellen Eingang auf `acti/ALTER`
gebaut hat, stellt ihn auf `acti/zeit` um.** In der Antwortzeile des virtuellen
HTTP-Eingangs steht `ALTER` unverändert.

**Die Themenliste im Reiter *Einbindung in Loxone* ist vollständig** — sie
kommt aus einer Funktion, nennt zu jedem Thema, ob es retained ist, und der
Reiter *Test* hält sie gegen die `cam_mqtt()`-Aufrufe im Quelltext.

**Nicht geändert, weil es eine Einstellung ist:** Auf der gemessenen Anlage
liegen 2 804 Bilder mit 1,8 GB im Archiv, weil die Kamera sich alle 20–25
Sekunden selbst auslöst und die **Mindestpause auf dem Vorgabewert 0** steht.
Wer das nicht will, setzt sie auf den Auslösetakt der Kamera und dazu eine
Größengrenze (`keep_mb`).

## Fassung 1.9.17 — die Durchsicht vom 04.09.2026

Eine vollständige Gegenlesung der Fassung 1.9.16 hat 36 Punkte ergeben; 35
davon sind hier behoben. Was ein Anwender merkt:

**Die Sicherung ist wieder ein Paar.** „Einstellungen sichern" schrieb alle
86 Schlüssel, „zurückspielen" kannte aber nur 22 — die eigene Datei wurde
mit 64 Beanstandungen abgelehnt, der Umzug auf einen zweiten LoxBerry ging
auf keiner Anlage. Schlimmer: eine Datei mit wenigen Schlüsseln wurde
**angenommen** und löschte alles Übrige — Aktionstoken, Kameraadresse,
Benutzer, Kennwort und alle vier Auslöse-Token —, während die Oberfläche
grün „übernommen" meldete. Seit 1.9.17 wird gegen die vollständige
Schlüsselliste geprüft, jeder **Wert** gegen seine Grenzen, und was nicht in
der Datei steht, behält seinen bisherigen Wert.

**`cam_cron.php` liegt jetzt unter `bin/`.** Bis 1.9.16 lag der Minutentakt
im unangemeldeten Webordner und prüfte kein Token: ein beliebiges Gerät im
Heimnetz konnte den Herzschlag frisch halten — genau den Wert, an dem Loxone
einen toten Cron erkennt — und Aufnahme wie Archiv-Bereinigung auslösen.
Der Cron-Eintrag zeigt auf den neuen Ort; wer ihn von Hand angepasst hatte,
prüft ihn nach dem Update.

**Das Update verliert `letztesbild.jpg` nicht mehr.** Der Installer räumt
beide `webfrontend/`-Ordner ab; die Datei unter der festen Adresse war nach
jedem Update weg, während `letztesbild.json` im Archiv weiter ein Bild
meldete und `ALTER` in Loxone auf eine Datei zeigte, die es nicht gab.
`preupgrade.sh` sichert sie jetzt zusammen mit `zeitraffer.mp4` in einen
Geschwisterordner neben dem Datenordner, `postupgrade.sh` holt sie zurück.

**Weiter behoben:** `cam.php` schreibt jetzt auf jedem Weg eine
Protokollzeile mit der Adresse des Anrufers (bis 1.9.16 auf keinem — vier
abgewiesene Aufrufe hinterließen nicht einmal eine Datei); Warn- und
Hinweiskästen haben ihre CSS-Klassen zurück (die Warnung, dass die
Sicherungsdatei ein Geheimnis trägt, stand als nackter Fließtext da);
Rückweisungen erscheinen rot statt grün und zeigen keine HTML-Tags mehr als
Text; die englische Oberfläche nennt die Parameter, die es wirklich gibt
(`anlass=` statt `trigger=`); `?kamera=2` schreibt den Zustand nicht mehr in
die Felder der ersten Kamera; ein Aufruf ohne Token legt keine Konfiguration
mehr an; ein Uhrensprung sperrt die Mindestpause höchstens noch für ihre
eigene Dauer statt für Stunden; die eingestellte Zeitgrenze gilt jetzt auch
für Erreichbarkeitsprüfung und Diagnose; die Webhooks melden Erfolg nur noch
nach einem gelesenen Rückgabewert; die Selbstprüfung im Reiter *Test*
vergleicht die Reiternamen statt sie nur zu zählen und findet damit einen
umbenannten Bereich; `cam_stream.php` kennt `&kamera=`.

**Nicht angefasst:** Retain für die MQTT-Zustandsthemen. Die Voraussetzung ist
inzwischen geklärt — der UDP-Eingang des Gateways kennt `retain my/topic data`
als eine seiner dokumentierten Zeilenformen (`sbin/mqttgateway.pl`, Zeile 227,
am 04.09.2026 am Quelltext gemessen), und ein unbekannter Befehl fiele auf
`publish` zurück. Der Umbau selbst steht noch aus und kommt mit einer eigenen
Fassung.

## Fassung 1.9.15 — der Stat-Zwischenspeicher
Die Protokollkappung (512 000 Byte) stand in
`webfrontend/html/cam_lib.php:477`. PHP merkt sich aber die Antworten von
`stat()`: innerhalb **eines** Prozesses sieht `filesize()` die erste Größe
und danach nie wieder eine neue — `file_put_contents(…, FILE_APPEND)` macht
den Eintrag nicht ungültig. Die Kappung fällt dann still aus.

Gemessen am 29.08.2026, 20 000 Zeilen im selben Prozess:

| | ohne `clearstatcache` | mit |
|---|---|---|
| PHP 7.4.33 | 1 220 000 Byte, **nicht gekappt** | 220 332 Byte, gekappt |
| PHP 8.4.24 | 220 332 Byte, gekappt | 220 332 Byte, gekappt |

Die beiden PHP-Fassungen verhalten sich also verschieden — und LoxBerry 3.x
fährt 7.4. Wer nur unter 8.4 misst, sieht den Fehler nie. Folgen hatte das
hier nicht: die Aufrufer sind kurzlebig, und ein **frischer** Prozess kappt
richtig. Eine Funktion darf aber nicht davon abhängen, wer sie wie oft ruft.

Abhilfe: `clearstatcache(true, …)` **vor** dem Tor; der zweite Parameter
beschränkt das Leeren auf diese eine Datei. Dasselbe Muster tragen Robonect,
Saugroboter, SignalBot, Octopus, Sprachsteuerung und WärmepumpeCloud schon
länger — es ist am 29.08.2026 im ganzen Bestand nachgezogen worden.

## Lizenz

MIT — siehe [LICENSE](LICENSE).

## Fehlerbehebung: „ERROR: not authorized"

Die ACTi-CGI **dekodiert ihre Parameter nicht prozentweise**. Ein vollständiges
`rawurlencode()` des Passworts macht daraus einen anderen String, und die Kamera
lehnt ab — auch wenn dieselben Zugangsdaten im Browser funktionieren. Seit
v1.1.0 werden nur noch die Zeichen ersetzt, die die Abfragezeichenkette
zerreißen würden (`% & = # +` und Leerzeichen).

Zweite häufige Ursache: Manche Modelle verlangen HTTP-Basic oder Digest und
lehnen ab, wenn zusätzlich `USER`/`PWD` in der URL stehen. Deshalb gibt es in
den Einstellungen das **Anmeldeverfahren**; auf „Automatisch" probiert das
Plugin der Reihe nach URL-Parameter, Basic und Digest durch und merkt sich den
Weg, der funktioniert hat. Der Knopf **Verbindung prüfen** geht seit 1.9.8
denselben Weg wie der Ernstfall und nennt die Kombination, die getragen hat.
