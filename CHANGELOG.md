# Versions-Historie

- 2.1.4 @ 26.12.2026 14:45
  - Neu: Hinweis im Formular, wenn der WebHook nicht registriert oder einer anderen Instanz zugeordnet ist
  - Änderung: Konfigurator: Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_ im neuen Panel „Protokollierung und Debug“ statt im Experten-Bereich; Liste 5 bis 20 Zeilen hoch
  - Änderung: Sensor: Schaltflächen _Modul-Informationen_ und _Ressourcenverbrauch_ im neuen Panel „Protokollierung und Debug“ statt im Experten-Bereich
  - Fix: Übersetzung „absolute Luftfeuchtigkeit“ doppelt
  - interne Änderungen
    - `curl_close()` entfernt (ohne Wirkung seit PHP 8.0)
    - Antwort-Header über `http_get_last_response_headers()` mit Weiche über die PHP-Version
    - Übersetzungsdateien: eindeutige Gliederungs-Marker (gültiges JSON)
  - update submodule CommonStubs
    - Zuordnung des WebHooks prüfbar, Listen im Formular (Referenzen, Ressourcenverbrauch) 5 bis 20 Zeilen hoch

- 2.1.3 @ 23.12.2026 14:46
  - Fix: Größe der Daten im Netatmo-Webhook begrenzt

- 2.1.2 @ 22.12.2026 11:32
  - Änderung: IO – eine Webhook-Meldung mit falscher Signatur wird nur noch im Debug vermerkt, nicht mehr im Log
  - Änderung: IO – Debug-Ausgabe der Webhook-Meldungen maskiert Zugangsdaten

- 2.1.1 @ 22.12.2026 11:15
  - Fix: IO – ein Aufruf der OAuth-Rückmeldung ohne oder mit ungültigem Code verwirft eine bestehende Anmeldung nicht mehr
  - interne Änderungen: Altcode der früheren Anmeldung per Benutzername/Passwort entfernt

- 2.1 @ 21.12.2026 10:55
  - Änderung: Konfigurationsformular
    - Client-Secret (und ggf. Passwort) verdeckt, mit Schaltfläche _einblenden_/_ausblenden_ lesbar
    - Felder für Zugangsdaten einheitlich breit
    - ohne Symcon Connect wird statt des Refresh-Tokens nur noch angezeigt, ob einer vorhanden ist
    - „Modul-Informationen“ und „Ressourcenverbrauch“ jetzt im Panel „Protokollierung und Debug“
  - Änderung: „IP-Symcon Connect“ heißt jetzt „Symcon Connect“
  - update submodule CommonStubs
    - Formular: verdecktes Feld mit _einblenden_/_ausblenden_
    - Formular: Modul-Informationen und Ressourcenverbrauch im Panel „Protokollierung und Debug“
    - Formular: Beschriftung „Geheimnisse wieder ausblenden“

- 2.0 @ 20.12.2026 13:33
  - Änderung: Umstellung auf die Basisklasse `IPSModuleStrict`
    - die Statusvariablen sind schreibgeschützt, `SetValue()` aus eigenen Skripten ist nicht mehr möglich
    - WebHook und OAuth werden direkt bei Symcon registriert; die bisherigen Einträge in der WebHook- bzw. OAuth-Control werden automatisch entfernt
    - die übergeordnete Instanz wird beim Anlegen über die Konsole vorgeschlagen
  - Änderung: Mindestversion Symcon 8.2
  - interne Änderungen
  - update submodule CommonStubs
    - Unterstützung von `IPSModuleStrict`
    - Hilfsfunktionen für den Datenfluss (HEX-Kodierung bei `IPSModuleStrict`)

- 1.20.1 @ 18.12.2026 11:16
  - Fix: Text des WLAN-Signals fehlte bei Darstellungen (ohne Variablenprofil)
  - update submodule CommonStubs
    - Darstellungen: Dauer, Datenrate
    - AdjustAction() stellt die Darstellung passend zur Aktion um
    - CheckVarProfile4Value(): Texte auch ohne angelegtes Variablenprofil (Darstellungen)
    - bestehende Instanzen behalten beim Update die Variablenprofile (über `Migrate()`)

- 1.20 @ 16.12.2026 14:43
  - Neu: optional Darstellungen statt Variablenprofilen (ab Symcon 9.0; Voreinstellung bei neuen Instanzen); bei Darstellungen werden keine Variablenprofile mehr angelegt, nicht mehr benutzte lassen sich im Experten-Bereich löschen
  - Änderung: Konfigurationsformular: Panel „Protokollierung und Debug“ (API-Aufrufe sammeln, Geheimnisse im Debug anzeigen), Modul-Informationen und Ressourcenverbrauch im Experten-Bereich, Version in der Kopfzeile
  - Änderung: Variablenprofile werden nur noch von der Sensor-Instanz und erst beim Übernehmen der Konfiguration angelegt
  - Änderung: Mindestversion Symcon 8.0
  - update submodule CommonStubs
    - Darstellungen statt Variablenprofilen
    - Formular: Panel „Protokollierung und Debug“, Modul-Informationen als Dialog und auch im Debug
    - Darstellungen: negative Werte in roter Schrift, Wertanzeige mit Abstufung der Einheit
    - ApiCallCollect(): wechselnde Zahlen im Fehlertext von curl vereinheitlicht

- 1.19.2 @ 07.12.2026 13:14
  - Fix: nach einem Neustart konnte die Anmeldung bei Netatmo parallel erneuert werden (Datenabruf und Webhook-Registrierung gleichzeitig); dadurch wurde der zuerst geholte Access-Token ungültig und Abruf bzw. Webhook-Registrierung schlugen mit „http-code 403 (forbidden)“ fehl
  - interne Änderungen
    - Erneuerung des Access-Token per Semaphore abgesichert
    - Webhook wird nach dem Neustart nur noch über den ersten Datenabruf registriert, nicht mehr zusätzlich über eine parallele Aktion

- 1.19.1 @ 07.12.2026 12:46
  - interne Änderungen
    - Bezeichner mit falschem Zeichen korrigiert

- 1.19 @ 05.12.2026 18:17
  - Fix: bei IPS-Neustart wird der Aktualisierungs-Timer für deaktivierte Instanzen nicht mehr gestartet
  - Fix: Mindestversion im README auf 6.2 korrigiert (wie in library.json)
  - Fix: Prüfung des OAuth-state bei der Anmeldung mit Entwickler-Schlüssel; nach erfolgreicher Anmeldung startet die Datenabfrage sofort
  - Fix: fehlende Übersetzungen
  - Fix: Fehler bei unvollständigen Antworten von Netatmo (Token, Daten) sowie im Konfigurator bei unbekanntem Gerätetyp
  - Neu: Vorbereitung für den Empfang von Ereignissen per Webhook (wie NetatmoWeather): Registrierung, Prüfung der Signatur, Ausgabe im Debug; noch keine Auswertung
  - Neu: Client-Secret, Token und Codes werden im Debug maskiert; Schalter „Geheimnisse im Debug anzeigen“ unter „Information“
  - README: Funktionsreferenz korrigiert, Schaltflächen ergänzt
  - Änderung: Versions-Historie aus dem README in CHANGELOG.md verschoben
  - interne Änderungen
    - GitHub-Action (Style-Check) entfernt
    - Code-Bereinigung
  - update submodule CommonStubs
    - Neu: MaskSecrets() zum Ausblenden von Geheimnissen im Debug
    - Neu: GetOAuthState(), CheckOAuthState(), ClearOAuthState()
    - Fix: UnregisterHook(); Tippfehler im Funktionsnamen UnregisterOAuth()
    - GitHub-Action und Submodul .style entfernt

- 1.18 @ 10.05.2026 11:48
  - Fix: Änderung von deprecated php code
  - Verbesserung: Verbindungstyp "über IP-Symcon" wird als "derzeit nicht funktionsfähig" ausgewiesen
  - Verbesserung: beim Löschen einer Instanz werden die zugehörigen WebHook- und WebOAuth-Einträge ebenfalls gelöscht
  - update submodule CommonStubs

- 1.17.1 @ 20.04.2026 17:25
  - Fix: map_wifi_strength(): undefinierte Abstufung "WIFI_MEDIUM"

- 1.17 @ 27.03.2026 14:41
  - Fix: Anpassung für IPS 9
  - interne Änderung
  - update submodule CommonStubs

- 1.16.1 @ 02.09.2025 17:21
  - Korrektur: Änderung zu 1.16

- 1.16 @ 22.08.2025 10:30
  - Korrektur: API-Aufrufe an aktuelle Dokumentation angepasst

- 1.15 @ 17.07.2025 11:11
  - Änderung: API-Server wurden geändert (api.netatmo.net -> api.netatmo.com)

- 1.14 @ 03.01.2025 14:17
  - update submodule CommonStubs

- 1.13 @ 23.10.2024 17:06
  - Änderung: nach Wegfall des Passwort-basierten Logins (siehe v1.7) ist nun ein Login per OAuth-Login möglich; die manuelle Eingabe des "RefreshToken" entfällt bei aktiven Symcon-Connect.
  - update submodule CommonStubs

- 1.12 @ 01.08.2024 14:38
  - Änderung: nach Wegfall des Passwort-basierten Logins (siehe v1.7) nun die Konfiguration von Benutzerkennung und Passwort bereinigt
  - update submodule CommonStubs

- 1.11 @ 07.02.2024 18:02
  - Fix: Absicherung von Zugriffen auf andere Instanzen in Konfiguratoren
  - Verbesserung: Angleichung interner Bibliotheken anlässlich IPS 7
  - update submodule CommonStubs

- 1.10 @10.12.2023 10:47
  - Neu: ab IPS-Version 7 ist im Konfigurator die Angabe einer Import-Kategorie integriert, daher entfällt die bisher vorhandene separate Einstellmöglichkeit

- 1.9 @ 08.11.2023 08:56
  - Fix: Panel "Experten-Bereich" kann wieder geöffnet werden (Fix zu 1.7)

- 1.8 @ 03.11.2023 11:06
  - Neu: Ermittlung von Speicherbedarf und Laufzeit (aktuell und für 31 Tage) und Anzeige im Panel "Information"
  - update submodule CommonStubs

- 1.7 @ 16.07.2023 11:32
  - Hotfix: Umgehung des Problems, das ein Login mit Entwicklerschlüssel nicht mehr möglich ist

- 1.6 @ 04.07.2023 14:44
  - Fix: Schreibfehler korrigiert
  - Vorbereitung auf IPS 7 / PHP 8.2
  - update submodule CommonStubs
    - Absicherung bei Zugriff auf Objekte und Inhalte

- 1.5.3 @ 12.10.2022 14:44
  - Konfigurator betrachtet nun nur noch Geräte, die entweder noch nicht angelegt wurden oder mit dem gleichen I/O verbunden sind
  - update submodule CommonStubs

- 1.5.2 @ 07.10.2022 13:59
  - update submodule CommonStubs
    Fix: Update-Prüfung wieder funktionsfähig

- 1.5.1 @ 16.08.2022 10:10
  - update submodule CommonStubs
    Fix: in den Konfiguratoren war es nicht möglich, eine Instanz direkt unter dem Wurzelverzeichnis "IP-Symcon" zu erzeugen

- 1.5 @ 08.07.2022 15:32
  - einige Funktionen (GetFormElements, GetFormActions) waren fehlerhafterweise "protected" und nicht "private"
  - interne Funktionen sind nun private und ggfs nur noch via IPS_RequestAction() erreichbar
  - Fix: Angabe der Kompatibilität auf 6.2 korrigiert
  - Verbesserung: IPS-Status wird nur noch gesetzt, wenn er sich ändert
  - update submodule CommonStubs
    Fix: Ausgabe des nächsten Timer-Zeitpunkts
    Fix: keine korrekte Registrierung für OAuth

- 1.4.2 @ 17.05.2022 15:38
  - update submodule CommonStubs
    Fix: Absicherung gegen fehlende Objekte

- 1.4.1 @ 10.05.2022 15:06
  - update submodule CommonStubs
  - SetLocation() -> GetConfiguratorLocation()
  - weitere Absicherung ungültiger ID's

- 1.4 @ 03.05.2022 15:13
  - Anpassungen an IPS 6.2 (Prüfung auf ungültige ID's)
  - IPS-Version ist nun minimal 6.0
  - Anzeige der Referenzen der Instanz incl. Statusvariablen und Instanz-Timer
  - Implememtierung einer Update-Logik
  - diverse interne Änderungen

- 1.3 @ 14.07.2021 18:13
  - PHP_CS_FIXER_IGNORE_ENV=1 in github/workflows/style.yml eingefügt
  - Schalter "Instanz ist deaktiviert" umbenannt in "Instanz deaktivieren"

- 1.2 @ 12.09.2020 12:18
  - LICENSE.md hinzugefügt
  - Nutzung von HasActiveParent(): Anzeige im Konfigurationsformular sowie entsprechende Absicherung von SendDataToParent()
  - lokale Funktionen aus common.php in locale.php verlagert
  - Traits des Moduls haben nun Postfix "Lib"
  - define's durch statische Klassen-Variablen ersetzt

- 1.1 @ 06.07.2020 15:12
  - Einrichtung php-cs-fixer und github-workflows

- 1.0 @ 30.06.2020 18:37
  - Initiale Version
