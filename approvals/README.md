# Persönliche Freigaben

## Was brauche ich wann?

| Anlass | Was zu tun ist |
| --- | --- |
| Erstes vertrauenswürdiges Konto in einem neuen CMS-Projekt | Beim Anlegen des ersten Kontos die private Datei `activate.fluxo` herunterladen. Sie gilt nur für den ersten Browser (Abschnitt 1). |
| Weiterer Redakteur mit Freigaberechten | Unter **Profil → Sign-in & Security → Trusted people and devices → Open approvals → Trusted people** einladen. Browserkennung gemeinsam prüfen und bestätigen (Abschnitt 3). |
| Neuer Browser oder neues Telefon | In diesem Browser **Trusted people and devices** öffnen und registrieren. Die Kennung auf einem bereits freigegebenen Gerät prüfen und bestätigen. |
| Neuer PLAYER oder SERVER im bestehenden Projekt | Unter **Open approvals → Public project key → Download public key** den öffentlichen Projektschlüssel laden und vor der Installation abgleichen. |
| Inhalte als Entwurf bearbeiten | Für das reine Bearbeiten genügt der normale CMS-Zugang mit den passenden Rechten. |

**Browseranfrage ablehnen.** Das X rechts neben **Approve device** oder **Verify and approve** lehnt nach der Passkey-Bestätigung nur diese Anfrage ab. Andere Browser und die Einladung bleiben gültig. Im anfragenden Browser zeigt **Check status** die Ablehnung an. Über **Start over** lässt sich eine neue Anfrage stellen.

**Anmeldung und Freigabe.** Die Anmeldung öffnet das CMS. Bei der Registrierung lässt sich ein vorhandener Anmelde-Passkey für dieselbe Domain und dasselbe Projekt verwenden. Der Browser erzeugt zusätzlich im Hintergrund einen eigenen lokalen Schlüssel. Touch ID oder die Geräteentsperrung kann für beide Vorgänge verwendet werden. Ein neuer Anmelde-Passkey verleiht keine Freigaberechte.

**Was geschützt ist.** Der Dienst prüft die Signatur der Personen, Browser und Rechte unabhängig von der CMS-Datenbank. Einträge in der CMS-Datenbank allein können keinen Browser freischalten. Die Freigabe gilt nur für die angebundenen Aktionen in einem dafür eingerichteten Projekt. Direkte Änderungen an Inhalten in der Datenbank bleiben möglich. Wer den Host samt privatem Signierschlüssel kontrolliert, kann diesen Schutz umgehen.

**Wo die Freigabe läuft.** Bei lokaler Einrichtung öffnet sich die Freigabe direkt im CMS-Profil mit getrennter Sitzung. Der lokale Betrieb benötigt keinen zusätzlichen SERVER. Der Browser speichert seinen privaten P-256-Schlüssel per IndexedDB als nicht exportierbaren WebCrypto-Schlüssel. Das ist keine Hardwareattestierung. Ein synchronisierter Passkey allein reicht auf einem neuen Gerät nicht aus.

**Vor der ersten Freigabe testen.** Solange die vorbereitete Einrichtung offen ist, funktioniert die Anmeldung. In Signage einen Kopplungslink anfordern. Die Aktion muss mit einem Hinweis auf die ausstehende Einrichtung stoppen. Es entsteht kein Link und kein vorgemerkter Auftrag. Auch nach Ablauf der Aktivierungsdatei bleiben geschützte Aktionen gesperrt. Nach der Einrichtung den Vorgang neu starten.

**Wenn ein Gerät verloren geht.** Unter **Manage approvals → Open approvals → Browsers** den Zugriff des Browsers widerrufen. Den Anmelde-Passkey bei Bedarf zusätzlich unter **Passkeys** entfernen. Änderungen der Anmeldedaten ändern keine bestätigten Freigabeschlüssel. Bei Verlust aller bestätigten Browser ist eine Wiederherstellung durch den Betreiber erforderlich.

## Änderungen bestätigen

Bei einem lokal eingerichteten Projekt genügen die üblichen CMS-Rechte für die Website-Redaktion. Das gilt auch für das Veröffentlichen und Planen von Seiten, das Verschieben in den Papierkorb und das Ändern oder Löschen von Medien. Für Signage-Veröffentlichungen, Gerätebefehle, Konten, Rechte, geschützte Einstellungen und endgültiges Löschen von Seiten ist eine persönliche Freigabe erforderlich. Wer auch Website-Veröffentlichungen wie bisher absichern möchte, setzt vor dem Update `FLUXO_APPROVAL_STRICT=1`. Für den Standard die Variable ganz entfernen. Ein externer Dienst behält die strengere Regelung bei.

**Ausnahme für die PLAYER-Wartung.** Im integrierten Standardbetrieb kann der freigegebene Browser bei offenem Wartungsfenster einen Screenshot oder eine Drehung mit unverändertem Ausgabemodus direkt signieren. Erforderlich sind die aktive CMS-Administration und das jeweilige Freigaberecht. Der Browser weist seinen Schlüssel für jeden Auftrag neu nach. Im Protokoll steht dafür `browser.proof`. Eine Person mit Zugriff auf den entsperrten Browser kann diese beiden Aktionen während des Wartungsfensters auslösen. Bei externer Freigabe oder `FLUXO_APPROVAL_STRICT=1` bleibt die Passkey-Abfrage auch dafür aktiv.

1. Im freigegebenen Browser die Aktion ausführen. Wenn der Bestätigungsdialog erscheint, Vorgang, Projekt und Ziel prüfen. Nur die eigene Anforderung mit dem Passkey bestätigen.
2. Das CMS sendet den bestätigten Vorgang einmal mit denselben Werten erneut. Bereits vorgemerkte Signage-Aufträge holt der SERVER selbst ab. Das Ergebnis im CMS bzw. in Signage prüfen.
3. Bei **Not saved yet** das Formular offen lassen. **Open approvals** in einem zweiten Tab öffnen, die Anforderung prüfen und bestätigen. Nur bei diesem manuellen Ablauf dieselbe CMS-Aktion im ursprünglichen Tab unverändert wiederholen. Das kann etwa bei Dateiübertragungen oder externen Freigaben nötig sein.

Die Bestätigung gilt für Konto, Sitzung, Ziel und die angeforderten Werte. Bei geänderten Werten neu anfordern. Für CMS-Aktionen und Signage-Veröffentlichungen bleiben höchstens zwei Minuten, für Signage-Wartungsaufträge höchstens 40 Sekunden. Eine einzelne Bestätigung öffnet die Verwaltung der Freigaben nicht.

### Zentrale Prüfung und Protokoll

`ApprovalPolicy` entscheidet über die zusätzliche Bestätigung der angebundenen Aktionen. Paketentwickler können pro Panel mit `public const APPROVALS = ['rotate' => 'settings.change'];` eine geschützte Aktion vor dem Aufruf anmelden. Dafür ist eine eingerichtete Freigabe erforderlich. Bei Dateiübertragungen muss die Anwendung die zu prüfenden Inhalte selbst binden. Bei Änderungen innerhalb eines Ablaufs `Approval::change` vor dem ersten Schreibzugriff mit Ziel und Werten aufrufen. Neue Aktionen von Erweiterungen werden nicht automatisch klassifiziert. Bestehende Konten erhalten neue Freigaberechte nicht automatisch.

Im Projektstamm zeigt `php vendor/systopic/system/approvals/office.php audit` die letzten 100 Einträge. Anfragen und Entscheidungen über die Referenz zuordnen. Das lokale Protokoll liegt in `.authority.approvals/authority.db`. Ist es noch nicht verfügbar, schreibt das CMS die Prüfentscheidung ins PHP-Fehlerprotokoll. Die Freigabe allein belegt keine erfolgreiche Ausführung. Dazu das Ergebnis im Zielsystem prüfen.

## 1. Im eigenen CMS einrichten

Die lokale Freigabe befindet sich direkt im Profil unter **Sign-in & Security → Trusted people and devices**. Nur bei einem externen Freigabedienst öffnet **Manage approvals** ein separates Fenster.

Voraussetzungen sind HTTPS, PHP 8.4 mit PDO SQLite, Sodium, OpenSSL und der Composer-Abhängigkeit lbuchs/webauthn. Das Projektverzeichnis oberhalb von public und config müssen für die Einrichtung durch PHP beschreibbar sein. Nur public im Web freigeben. Anwendungen unterschiedlicher Vertrauensstufen auf getrennten Origins betreiben. Der Freigabepfad trennt Projekte organisatorisch. JavaScript auf demselben Origin hat Zugriff auf denselben Browserspeicher.

### Neue Installation

1. Das Setup unter der endgültigen HTTPS-Adresse auf Port 443 öffnen. Das erste persönliche Administratorkonto mit E-Mail-Adresse anlegen. Das Setup bindet die Aktivierung an dieses Konto und speichert in `config/approvals.setup.json` die Zuordnung mit einem Prüfwert.
2. **Download activate.fluxo** wählen, bevor die Seite verlassen wird. Der Download ist nur auf diesem Bildschirm verfügbar. Die Datei privat aufbewahren. Bei Verlust oder Ablauf die noch ungenutzte Einrichtung wie im nächsten Abschnitt neu vorbereiten.
3. Innerhalb von 24 Stunden mit diesem Konto anmelden und **Profil → Sign-in & Security → Trusted people and devices** öffnen. Die Datei aus Finder oder Explorer auf den Einrichtungsbereich ziehen oder über **Choose activation file** wählen. Den Browsernamen prüfen und **Activate this browser** per Passkey bestätigen. Anschließend die verbrauchte Datei löschen.
4. Der öffentliche Projektschlüssel bleibt erhalten. Unter **Open approvals → Public project key → Download public key** lässt er sich später erneut als `fluxo-project-public.key` herunterladen. Für weitere Browser die Anleitung in Abschnitt 3 verwenden. Den privaten Signierschlüssel ausschließlich im geschützten Projektverzeichnis und dessen verschlüsselter Sicherung aufbewahren.

Die automatische Vorbereitung gilt für neue lokale Einrichtungen. Eine Wiederherstellung, eine bereits vorbereitete oder aktive Freigabe und ein konfigurierter externer Dienst behalten ihren eigenen Ablauf.

### Bestehendes Projekt oder abgelaufene Erstaktivierung

Eine aktive Installation samt `.authority.approvals/` und Pflichtmarker niemals durch eine neue Erstaktivierung ersetzen.

1. Ein aktives persönliches CMS-Konto prüfen. Ohne Gruppenliste ist die Rolle cmsAdmin erforderlich. Alternativ die zulässigen Schreibgruppen in FLUXO_APPROVAL_GROUPS als kommagetrennte IDs eintragen. Das erste Konto verwaltet den Vertrauenskreis und erhält alle Freigaberechte dieses Projekts. CMS-Rechte gelten zusätzlich.
2. Im Büro in einem leeren privaten Ordner außerhalb von Projekt und Git ausführen. Pfad zum SYSTEM-Paket, öffentliche Basisadresse inklusive Unterverzeichnis, Konto-ID und E-Mail anpassen.

   ```sh
   php /pfad/system/approvals/office.php prepare https://cms.example.org/public 5 admin@example.org
   ```

3. Nur `approvals.setup.json` über den geschützten Installationszugang in `config/` des Zielprojekts übertragen. Die Datei enthält die Zuordnung und einen Prüfwert. `activate.fluxo` privat für die erste Person behalten. Beide Dateien gelten höchstens 24 Stunden. Bis zur Aktivierung sperrt das CMS die geschützten Aktionen. Bei Ablauf neue Dateien vorbereiten und nur die noch ungenutzte Einrichtung ersetzen.
4. Mit dem vorgesehenen Konto **Profil → Sign-in & Security → Trusted people and devices → Set up approvals** öffnen. Wer noch keinen Anmelde-Passkey hat und denselben für beides verwenden möchte, richtet ihn zuerst unter **Passkeys** ein und öffnet das Profil erneut. Innerhalb von fünf Minuten die lokale Datei `activate.fluxo` wählen, Browser benennen und **Activate this browser** per Passkey bestätigen. Bei Bedarf **Create a separate passkey instead** wählen. Bei abgelaufenem Link **Sign-in & Security** neu öffnen. Der Browser sendet den einmaligen Dateiinhalt per HTTPS zur Prüfung an das Projekt. Die Datei gehört weder in den öffentlichen Webordner noch in den Chat. Der Host erzeugt das Schlüsselpaar. Den öffentlichen Schlüssel für die Geräteinstallation sichern. Er steht auch in `.authority.approvals/public.key`. Die Aktivierungsdatei danach löschen.
5. Unter **Security → Trusted people and devices → Open approvals** den Zugang prüfen und einen zweiten Browser freigeben. `.authority.approvals/` und `config/approvals.required` konsistent und verschlüsselt sichern. Das private Verzeichnis, temporäre Ordner `.authority.init-*` und die Aktivierungsdateien aus Versionsverwaltung und allgemeinem Sync ausschließen. Nach einer Wiederherstellung Sperren und Protokoll abgleichen. Pflichtmarker erhalten und optional zusätzlich FLUXO_APPROVAL_REQUIRED=1 setzen. Ein fehlender Schlüssel muss geschützte Aktionen blockieren.

Alternativ aus dem Projektstamm als Dienstkonto `php vendor/systopic/system/approvals/office.php setup https://cms.example.org/public 5 admin@example.org` und nach Registrierung `php vendor/systopic/system/approvals/office.php first 5 VOLLSTÄNDIGE_BROWSER_ID` ausführen. Die beiden Einrichtungswege schließen sich aus. Änderungen der Bürorechte in rights.json nach Prüfung mit `office.php sign-rights` signieren.

## Optionaler getrennter Betrieb durch fluxo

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

Bei manueller Freigabe im Benutzerprofil unter **Security → Trusted people and devices** die Dienstadresse prüfen, **Open approvals** öffnen und Aktion, Ziel und Parameter vergleichen. Unbekannte Aufträge ablehnen. Eine bestätigte CMS-Aktion innerhalb von zwei Minuten im selben CMS-Fenster mit unveränderten Parametern wiederholen. Die Freigabe bindet die übertragenen Parameter. Eine Seiten-ID allein garantiert keinen unveränderten Seiteninhalt. Bei Signage holt der SERVER die Freigabe automatisch ab.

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

1. In **Access → Users** ein aktives persönliches Konto mit gültiger E-Mail-Adresse auswählen. Standardmäßig braucht dieses Konto die Rolle **cmsAdmin** oder Superuser-Rechte. Wenn **FLUXO_APPROVAL_GROUPS** eingerichtet ist, braucht es Schreibzugriff auf mindestens eine der dort genannten Gruppen.
2. Unter **General → Trusted access → Open approvals** ist diese Person vorausgewählt. Alternativ im eigenen Profil **Sign-in & Security → Trusted people and devices → Open approvals → Invite a person** öffnen und nach Name oder E-Mail suchen. Dafür sind Zugriff auf **Users** und das Freigaberecht **Manage trusted people** erforderlich. Nur benötigte Rechte markieren, **Create invitation** wählen und per Passkey bestätigen. Die Einladung gilt 24 Stunden. Wer **Manage trusted people** erhält, kann selbst Einladungen erstellen. Niemand kann sich selbst einladen oder mehr Rechte vergeben als selbst vorhanden. Der optional getrennt betriebene Freigabedienst hat kein CMS-Verzeichnis. Dort Konto-ID und E-Mail separat prüfen.
3. Die eingeladene Person öffnet aus ihrem Profil die Freigabeseite und registriert einen Browser. Die Kennung ist fünf Minuten gültig. Die berechtigte Person prüft Konto und Rechte. Nur der neue Browser zeigt die vollständige Kennung. Persönlich oder über eine bekannte Telefonnummer die ersten 24 Zeichen vergleichen. Unter **Verify and approve** die letzten acht Zeichen von der Person erfragen, eingeben und mit dem eigenen Passkey bestätigen. Bei Abweichung abbrechen. Nach Ablauf zuerst **Open approvals** versuchen, falls die Freigabe schon erfolgt ist. Sonst mit **Start over** neu registrieren.
4. Über **Cancel invitation** abbrechen oder über **Revoke access** die Person samt Browsern und offenen Aufträgen sperren. Nur Personen mit allen betroffenen Rechten können die Einladung bestätigen, zurückziehen oder den Zugriff entziehen. Bei geänderten Rechten erst entziehen und neu einladen. Eine Sperre im CMS allein ersetzt den Entzug im Freigabedienst nicht. Bereits abgeholte Signaturen können bis zum Ablauf gültig bleiben. Das gilt bei Wartung bis zu 40 Sekunden und bei Veröffentlichungen bis zu zwei Minuten.
5. Bei Verlust aller Browser einer delegierten Person den Zugang entziehen und neu einladen. Für ein vom Büro verwaltetes Konto zuerst die Identität unabhängig prüfen. Im Projektstamm bzw. auf dem getrennten System über `php office.php reset BENUTZER_ID --revoke-all-devices` alle Browser des Kontos sperren. Anschließend den ersten Browser neu registrieren und mit `first` bestätigen. Eine neue Bürozuordnung nie durch Wiederverwendung einer alten Konto-ID herstellen.

Der Versandauftrag und die Protokolle enthalten personenbezogene Daten. Den Zugriff beschränken. Status, antragstellendes Konto, entscheidender Browser und Referenz stehen im Audit. Das Protokoll des Freigabedienstes belegt keine Ausführung auf dem Endgerät. Die Prüfung schützt nur angebundene Aktionen. Eine Übernahme des Freigabedienstes oder eines bereits entsperrten Endgeräts bleibt ein separates Risiko.
