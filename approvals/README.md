# Persönliche Freigaben

## Was brauche ich wann?

| Anlass | Was zu tun ist |
| --- | --- |
| Erstes vertrauenswürdiges Konto in einem neuen CMS-Projekt | Die Installation bereitet zwei Dateien nach Abschnitt 1 vor. Nur die erste Person braucht `activate.fluxo`. |
| Weiterer Redakteur mit Freigaberechten | Unter **Profil → Sign-in & Security → Trusted people and devices → Open approvals → Trusted people** einladen. Browserkennung gemeinsam prüfen und bestätigen (Abschnitt 3). |
| Neuer Browser oder neues Telefon | In diesem Browser **Trusted people and devices** öffnen und registrieren. Die Kennung auf einem bereits freigegebenen Gerät prüfen und bestätigen. |
| Neuer PLAYER oder SERVER im bestehenden Projekt | Den geprüften öffentlichen Projektschlüssel verwenden. Die CMS-Ersteinrichtung bleibt bestehen. |
| Inhalte als Entwurf bearbeiten | Für das reine Bearbeiten genügt der normale CMS-Zugang mit den passenden Rechten. |

**Anmeldung und Freigabe.** Die Anmeldung öffnet das CMS. Bei der Registrierung lässt sich ein vorhandener Anmelde-Passkey für dieselbe Domain und dasselbe Projekt verwenden. Der Browser erzeugt zusätzlich im Hintergrund einen eigenen lokalen Schlüssel. Touch ID oder die Geräteentsperrung kann für beide Vorgänge verwendet werden. Ein neuer Anmelde-Passkey verleiht keine Freigaberechte.

**Was geschützt ist.** Der Dienst prüft die Signatur der Personen, Browser und Rechte unabhängig von der CMS-Datenbank. Einträge in der CMS-Datenbank allein können keinen Browser freischalten. Die Freigabe gilt nur für die angebundenen Aktionen in einem dafür eingerichteten Projekt. Direkte Änderungen an Inhalten in der Datenbank bleiben möglich. Wer den Host samt privatem Signierschlüssel kontrolliert, kann diesen Schutz umgehen.

**Wo die Freigabe läuft.** Bei lokaler Einrichtung öffnet sich die Freigabe direkt im CMS-Profil mit getrennter Sitzung. Der lokale Betrieb benötigt keinen zusätzlichen Server. Der Browser speichert seinen privaten P-256-Schlüssel per IndexedDB als nicht exportierbaren WebCrypto-Schlüssel. Das ist keine Hardwareattestierung. Ein synchronisierter Passkey allein reicht auf einem neuen Gerät nicht aus.

**Vor der ersten Freigabe testen.** Solange die vorbereitete Einrichtung offen ist, funktioniert die Anmeldung. In Signage einen Kopplungslink anfordern. Die Aktion muss mit einem Hinweis auf die ausstehende Einrichtung stoppen. Es entsteht kein Link und kein vorgemerkter Auftrag. Auch nach Ablauf der Aktivierungsdatei bleiben geschützte Aktionen gesperrt. Nach der Einrichtung den Vorgang neu starten.

**Wenn ein Gerät verloren geht.** Unter **Manage approvals → Open approvals → Browsers** den Zugriff des Browsers widerrufen. Den Anmelde-Passkey bei Bedarf zusätzlich unter **Passkeys** entfernen. Änderungen der Anmeldedaten ändern keine bestätigten Freigabeschlüssel. Bei Verlust aller bestätigten Browser ist eine Wiederherstellung durch den Betreiber erforderlich.

## Änderungen bestätigen

1. Den Entwurf wie gewohnt bearbeiten. Bei **Not saved yet** das Formular offen lassen und **Open approvals** wählen. Alternativ über **Profil → Sign-in & Security → Trusted people and devices** öffnen.
2. Vorgang, Projekt und Ziel prüfen. Nur die eigene Anforderung mit dem registrierten Browser bestätigen. Eine unerwartete Anfrage ablehnen.
3. Im ursprünglichen Tab dieselbe CMS-Aktion mit unveränderten Werten erneut auslösen, solange der Zähler läuft. Bei einer automatischen Feldspeicherung den unveränderten Inhalt erneut zum Speichern senden. Nur eine erfolgreiche Speichermeldung oder der erneut geladene Wert bestätigt die Änderung. Für einen geänderten Wert oder eine andere Seitenfassung neu anfordern.

Die Frist für diese CMS-Aktionen beträgt höchstens zwei Minuten ab Anforderung. Die Freigabe ist an Konto, Sitzung, Ziel und Änderung gebunden. Geheime Einstellungswerte und der HTML-Inhalt werden für den Abgleich im CMS verarbeitet und nicht in die Freigabeansicht übertragen. Signage-Wartungsaufträge laufen separat höchstens 40 Sekunden.

Bei eingerichteter oder vorbereiteter Freigabe prüfen unter anderem Seitenmenü und Seitenleiste die Veröffentlichung, Zeitplanung und direkte Feldänderungen an veröffentlichten Seiten. Weitere Prüfungen betreffen Seiten- und Medienzugriff, Medienquelle und Löschen, Domains, Weiterleitungen, Projekteinstellungen und automatische Bereinigung. Das ist keine pauschale Sperre aller Schreibzugriffe von Erweiterungen. Für bestehende Installationen vor dem Update die benötigten Rechte je Person prüfen. Neu hinzugekommene Rechte wie pages.live, pages.schedule, access.content oder settings.change werden bestehenden Konten nicht automatisch zugeteilt. Änderungen über die Vertrauensverwaltung oder den unten beschriebenen signierten Büroprozess vornehmen.

## 1. Im eigenen CMS einrichten

Die lokale Freigabe befindet sich direkt im Profil unter **Sign-in & Security → Trusted people and devices**. Nur bei einem externen Freigabedienst öffnet **Manage approvals** ein separates Fenster.

Voraussetzungen sind HTTPS, PHP 8.4 mit PDO SQLite, Sodium, OpenSSL und der Composer-Abhängigkeit lbuchs/webauthn. Das Projektverzeichnis oberhalb von public und config müssen für die Einrichtung durch PHP beschreibbar sein. Nur public im Web freigeben. Anwendungen unterschiedlicher Vertrauensstufen auf getrennten Origins betreiben. Der Freigabepfad trennt Projekte organisatorisch. JavaScript auf demselben Origin hat Zugriff auf denselben Browserspeicher.

1. Ein aktives persönliches CMS-Konto prüfen. Ohne Gruppenliste ist die Rolle cmsAdmin erforderlich. Alternativ die zulässigen Schreibgruppen in FLUXO_APPROVAL_GROUPS als kommagetrennte IDs eintragen. Das erste Konto verwaltet den Vertrauenskreis und erhält alle Freigaberechte dieses Projekts. CMS-Rechte gelten zusätzlich.
2. Im Büro in einem leeren privaten Ordner außerhalb von Projekt und Git ausführen. Pfad zum SYSTEM-Paket, öffentliche Basisadresse inklusive Unterverzeichnis, Konto-ID und E-Mail anpassen.

   ```sh
   php /pfad/system/approvals/office.php prepare https://cms.example.org/public 5 admin@example.org
   ```

3. Nur `approvals.setup.json` über den geschützten Installationszugang in `config/` des Zielprojekts übertragen. Die Datei enthält die Zuordnung und einen Prüfwert. `activate.fluxo` privat für die erste Person behalten. Beide Dateien gelten höchstens 24 Stunden. Bis zur Aktivierung sperrt das CMS die geschützten Aktionen. Bei Ablauf neue Dateien vorbereiten und nur die noch ungenutzte Einrichtung ersetzen.
4. Mit dem vorgesehenen Konto **Profil → Sign-in & Security → Trusted people and devices → Set up approvals** öffnen. Wer noch keinen Anmelde-Passkey hat und denselben für beides verwenden möchte, richtet ihn zuerst unter **Passkeys** ein und öffnet das Profil erneut. Innerhalb von fünf Minuten die lokale Datei `activate.fluxo` wählen, Browser benennen und **Activate this browser** per Passkey bestätigen. Bei Bedarf **Create a separate passkey instead** wählen. Bei abgelaufenem Link **Sign-in & Security** neu öffnen. Der Browser sendet den einmaligen Dateiinhalt per HTTPS zur Prüfung an das Projekt. Die Datei gehört weder in den öffentlichen Webordner noch in den Chat. Der Host erzeugt das Schlüsselpaar. Den öffentlichen Schlüssel für die Geräteinstallation sichern. Er steht auch in `.authority.approvals/public.key`. Die Aktivierungsdatei danach löschen.
5. Unter **Security → Trusted people and devices → Open approvals** den Zugang prüfen und einen zweiten Browser freigeben. `.authority.approvals/` und `config/approvals.required` konsistent und verschlüsselt sichern. Das private Verzeichnis, temporäre Ordner `.authority.init-*` und die Aktivierungsdateien aus Versionsverwaltung und allgemeinem Sync ausschließen. Nach einer Wiederherstellung Sperren und Protokoll abgleichen. Pflichtmarker erhalten und optional zusätzlich FLUXO_APPROVAL_REQUIRED=1 setzen. Ein fehlender Schlüssel muss geschützte Aktionen blockieren.

Alternativ aus dem Projektstamm als Dienstkonto `php vendor/systopic/system/approvals/office.php setup https://cms.example.org/public 5 admin@example.org` und nach Registrierung `php vendor/systopic/system/approvals/office.php first 5 VOLLSTÄNDIGE_BROWSER_ID` ausführen. Die beiden Einrichtungswege schließen sich aus. Änderungen der Bürorechte in rights.json nach Prüfung mit `office.php sign-rights` signieren.

## Optionaler getrennter Betrieb durch Fluxo

- Je Projekt eine isolierte Instanz mit eigener HTTPS-Adresse, unabhängigem Systemkonto und eigener Administration betreiben. Keine gemeinsamen Schreibrechte, Sitzungen, Schlüssel, Deployment-Zugänge oder CMS-Skripte. Nur approvals/public als Webroot freigeben. Auf PHP 8.4+ mit pdo_sqlite, sodium, openssl und lbuchs/webauthn aus dem System-Paket ausführen. FLUXO_WEBAUTHN_AUTOLOAD kann auf den Composer-Autoloader der unabhängigen Installation zeigen. Request-Limits und Rate-Limits insbesondere für die Registrierung am vorgeschalteten Webserver setzen. Authorization an PHP durchreichen.
- FLUXO_AUTHORITY_ORIGIN auf die genaue Adresse ohne abschließenden Schrägstrich setzen. FLUXO_AUTHORITY_DIR auf ein privates Verzeichnis außerhalb des Webroots mit Modus 0700 setzen. Dort rights.json als unabhängige Obergrenze pflegen. Beispiel für Benutzer 5 mit zwei Wartungsaktionen
  ```json
  {"5":["reload","play"]}
  ```
- Im Dienst als Dienstkonto `php office.php init` einmalig aufrufen. Den ausgegebenen öffentlichen Schlüssel unabhängig übertragen. Signierschlüssel, Gerätespeicher und Protokoll verschlüsselt sichern. Den geheimen Schlüssel niemals ins CMS kopieren.
- FLUXO_APPROVAL_TOKEN auf beiden Seiten auf denselben zufällig erzeugten 32-Byte-Wert in Hex setzen. Das Token erlaubt nur das Einstellen und Abholen von Anfragen. Im CMS FLUXO_APPROVAL_ORIGIN auf die Dienstadresse setzen, FLUXO_APPROVAL_PUBLIC_KEY auf den öffentlichen Schlüssel und FLUXO_APPROVAL_GROUPS auf die zugelassenen Schreibgruppen-IDs, durch Kommas getrennt. Ohne Gruppenliste gilt cmsAdmin. Das Modul muss seine eigenen Berechtigungen zusätzlich prüfen.
- Erstes Browserprofil über Sicherheit registrieren. Die Identität außerhalb des CMS prüfen und die vollständige Geräte-ID mit dem Anwender vergleichen. Innerhalb von fünf Minuten im getrennten Dienst `php office.php first BENUTZER_ID GERÄTE_ID` ausführen. Danach zur Sicherheit ein zweites Browserprofil registrieren und auf dem ersten unter Open approvals freigeben. Diese Ansicht fragt im geöffneten Zustand alle vier Sekunden nach. Kein Hintergrund-Push.
- Für weitere Geräte die angezeigte ID vollständig vergleichen. Widerruf von einem anderen autorisierten Browser aus durchführen. Bei Verlust aller Geräte zuerst Rechte in rights.json entziehen. Kein Zurücksetzen durch CMS-Administratoren. Mit `php office.php audit` die letzten 100 Vorgänge prüfen. Das Protokoll extern sichern und eine Aufbewahrungsfrist festlegen.

## Grenzen

Nur ausdrücklich angebundene Aktionen verwenden die Freigabe. Die Registrierung ersetzt weder die CMS-Anmeldung noch die Rechteprüfung. Im integrierten Betrieb haben CMS und Signierung denselben Betreiber und Host. Bei einer vollständigen Übernahme des Hosts können Angreifer auch Prüfungen und Schlüssel beeinflussen. Unabhängige Kontrolle setzt eine getrennte Freigabestelle und Prüfung am ausführenden Ziel voraus.

## 2. Aktivierung und Bedienung

Bei getrenntem Betrieb im CMS zusätzlich `FLUXO_APPROVAL_REQUIRED=1` setzen und unabhängig von der Dienstadresse verwalten. Sonst bleibt bei fehlender Variable `FLUXO_APPROVAL_ORIGIN` für bestehende Installationen der bisherige CMS-Ablauf aktiv. Mit gesetzter Adresse oder gesetzter Pflicht scheitern geschützte CMS-Aktionen ohne funktionierende Freigabe. Für die angesprochenen Aktionen müssen Benutzer zur Freigabegruppe gehören. Redaktionelle Arbeit außerhalb dieser Aktionen braucht kein zusätzliches Gerät.

Im Benutzerprofil unter **Security → Trusted people and devices** die Dienstadresse prüfen, **Open approvals** öffnen und Aktion, Ziel und Parameter vergleichen. Unbekannte Aufträge ablehnen. Eine bestätigte CMS-Aktion innerhalb von zwei Minuten im selben CMS-Fenster mit unveränderten Parametern wiederholen. Die Freigabe bindet die übertragenen Parameter. Eine Seiten-ID allein garantiert keinen unveränderten Seiteninhalt. Bei Signage holt der SERVER die Freigabe automatisch ab.

Die Ansicht bleibt knapp fünf Minuten offen. **Lock** beendet den Zugriff sofort. Zum Fortsetzen **Open approvals** wählen und den Passkey bestätigen. Für jede Entscheidung wird der Passkey erneut abgefragt. **Decline** verwirft den Auftrag. Nach Ablehnung oder Ablauf die Aktion nur bei Bedarf neu im CMS starten. Für eine neue Anfrage ist eine neue Freigabe nötig.

In rights.json nur benötigte Aktionen je Benutzer eintragen. Folgende Namen werden in den angebundenen Abläufen verwendet.

- Seiten und Papierkorb verwenden `pages.publish`, `pages.unpublish`, `pages.publishAll`, `pages.unPublishAll`, `pages.deletePage`, `pages.removeSite`, `pages.deleteNode` und `pages.emptyTrash`.
- Für Anmeldecodes fremder Konten gelten zusätzlich `users.createDeviceCode`, `users.approveDeviceCode` und `users.inviteMail`. Bestehende Kontorechte gelten weiterhin.
- Konten verwenden `users.addUser`, `users.hijackUser`, `users.updateUserEmail`, `users.revokeDevice`, `users.clearSignIns`, `users.makeSuperuser`, `users.revokeSuperuser`, `users.blockUser`, `users.unblockUser`, `users.removeUser`, `users.addRoleToUser` und `users.removeRoleFromUser`.
- Rollen und Gruppen verwenden `access.panel`, `roles.addRole`, `groups.addGroup`, `roles.updateRoleKey`, `roles.removeRole`, `groups.removeGroup`, `groups.addReadRoleToGroup`, `groups.removeReadRoleFromGroup`, `groups.addWriteRoleToGroup` und `groups.removeWriteRoleFromGroup`.
- Für Geräteverwaltung und Entfernen gelten `signage.manage` und `signage.remove`. Signage verwendet je nach Betriebsart `signage.command` oder die Einzelaktionen `reload`, `play`, `screenshot`, `startDemo`, `endDemo`, `scrollOn`, `scrollOff`, `label`, `display`, `deliver` und `publish`. Für die projektspezifische Geräteprüfung die Signage-Einrichtungsanleitung beachten.

Auch Backup und Wiederherstellung, Kontowechsel sowie ausgewählte Schema-, Medien- und Zugriffsänderungen fordern eine Freigabe an. Für Backups ist nur die bestätigte Auswahl in der laufenden Sitzung für höchstens 30 Minuten gültig. Die vollständige Liste steht in Authority::PERMISSIONS. Weitere Verwaltungswege separat prüfen. Das Protokoll dokumentiert Entscheidungen des Dienstes. Für den Nachweis der Ausführung zusätzlich die Ergebnisse des Zielsystems prüfen.

## 3. Vertrauenspersonen nachträglich hinzufügen

Eine Instanz pro Projekt verwenden. Die konfigurierte Freigabeadresse kennzeichnet das Projekt. Das Büro vergibt in `rights.json` das Recht `trust.manage` an mindestens eine persönlich geprüfte Person. Beispiel für Konto 5 mit dem Recht zur Veröffentlichung und Personenverwaltung

```json
{"5":["trust.manage","deliver","publish","pages.publish"]}
```

In `contacts.json` im selben privaten Verzeichnis die zugehörigen Benachrichtigungsadressen als Zuordnung von Konto-ID zu E-Mail-Adresse hinterlegen, etwa `{"5":"team@example.invalid"}`. Für weitere Personen gilt die beim Einladen geprüfte Adresse. Den lokalen Mailtransport konfigurieren und `php office.php notify` jede Minute als Dienstkonto ausführen. Ohne den Auftrag verbleiben Benachrichtigungen in der Warteschlange. Die Benachrichtigungen enthalten keine Freigabelinks. Eine Freigabe erfordert einen registrierten Browser und einen Passkey. Der Code für die CMS-Anmeldung berechtigt zu keiner dieser Entscheidungen.

1. Im CMS ein Konto anlegen oder auswählen und die nötige Schreibgruppe zuordnen. In der Kontoverwaltung **Manage trust** öffnen. Alternativ im eigenen Profil **Security → Trusted people and devices** wählen und die Konto-ID eingeben.
2. Auf der bekannten Freigabeseite **Open approvals → Trusted people → Invite a person** wählen. Konto-ID, E-Mail und Projekt prüfen. Nur die benötigten Rechte auswählen, **Create invitation** wählen und mit Passkey bestätigen. Die Einladung ist 24 Stunden gültig. Personenverwaltung ist ein eigenes Recht. Niemand kann sich selbst einladen oder mehr Rechte vergeben als selbst vorhanden.
3. Die eingeladene Person öffnet aus ihrem Profil die Freigabeseite und registriert einen Browser. Die Kennung ist fünf Minuten gültig. Die berechtigte Person prüft Konto und Rechte. Nur der neue Browser zeigt die vollständige Kennung. Persönlich oder über eine bekannte Telefonnummer die ersten 24 Zeichen vergleichen. Unter **Verify and approve** die letzten acht Zeichen von der Person erfragen, eingeben und mit dem eigenen Passkey bestätigen. Bei Abweichung abbrechen. Nach Ablauf zuerst **Open approvals** versuchen, falls die Freigabe schon erfolgt ist. Sonst mit **Start over** neu registrieren.
4. Über **Cancel invitation** abbrechen oder über **Revoke access** die Person samt Browsern und offenen Aufträgen sperren. Nur Personen mit allen betroffenen Rechten können die Einladung bestätigen, zurückziehen oder den Zugriff entziehen. Bei geänderten Rechten erst entziehen und neu einladen. Eine Sperre im CMS allein ersetzt den Entzug im Freigabedienst nicht. Bereits abgeholte Signaturen können bis zum Ablauf gültig bleiben. Das gilt bei Wartung bis zu 40 Sekunden und bei Veröffentlichungen bis zu zwei Minuten.
5. Bei Verlust aller Browser einer delegierten Person den Zugang entziehen und neu einladen. Für ein vom Büro verwaltetes Konto zuerst die Identität unabhängig prüfen. Im Projektstamm bzw. auf dem getrennten System über `php office.php reset BENUTZER_ID --revoke-all-devices` alle Browser des Kontos sperren. Anschließend den ersten Browser neu registrieren und mit `first` bestätigen. Eine neue Bürozuordnung nie durch Wiederverwendung einer alten Konto-ID herstellen.

Der Versandauftrag und die Protokolle enthalten personenbezogene Daten. Den Zugriff beschränken. Status, antragstellendes Konto, entscheidender Browser und Referenz stehen im Audit. Das Protokoll des Freigabedienstes belegt keine Ausführung auf dem Endgerät. Die Prüfung schützt nur angebundene Aktionen. Eine Übernahme des Freigabedienstes oder eines bereits entsperrten Endgeräts bleibt ein separates Risiko.
