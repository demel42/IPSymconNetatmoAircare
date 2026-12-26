# IPSymconNetatmoAircare

[![IPS-Version](https://img.shields.io/badge/Symcon_Version-8.2+-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
![Code](https://img.shields.io/badge/Code-PHP-blue.svg)
[![License](https://img.shields.io/badge/License-CC%20BY--NC--SA%204.0-green.svg)](https://creativecommons.org/licenses/by-nc-sa/4.0/)

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Funktionsreferenz](#4-funktionsreferenz)
5. [Konfiguration](#5-konfiguration)
6. [Anhang](#6-anhang)
7. [Versions-Historie](#7-versions-historie)

## 1. Funktionsumfang

Anschluss der Geräte, die von Netatmo unter dem Beriff _Aircare_ zusammengefasst sind:
- Raumluftsensor

## 2. Voraussetzungen

 - Symcon ab Version 8.2
 - ein Netatmo Aircare-Modul
 - den "normalen" Benutzer-Account, der bei der Anmeldung der Geräte bei Netatmo erzeugt wird (https://my.netatmo.com)
 - Symcon Connect<br>
   **oder**<br>
 - einen Account sowie eine "App" bei Netatmo Connect, um die Werte abrufen zu können (https://dev.netatmo.com)<br>
   Achtung: diese App ist nur für den Zugriff auf Netatmo-Aircare-Produkte gedacht; das Modul benutzt den Scope _read_homecoach_.<br>
   Eine gleichzeitige Benutzung der gleichen Netatmo-App für andere Bereiche (z.B. Weather) stört sich gegenseitig.<br>
   Die Angabe des WebHook in der App-Definition ist nicht erforderlich, das führt das IO-Modul selbst durch.

Hinweis: Die Statusvariablen werden ausschließlich vom Modul beschrieben; ein `SetValue()` aus eigenen Skripten auf diese Variablen ist nicht möglich (ab Version 2.0).

## 3. Installation

### a. Laden des Moduls

**Installieren über den Module-Store**

Die Webconsole von IP-Symcon mit http://<IP-Symcon IP>:3777/console/ öffnen.

Anschließend oben rechts auf das Symbol für den Modulstore (IP-Symcon > 5.1) klicken

Im Suchfeld nun NetatmoAircare eingeben, das Modul auswählen und auf Installieren drücken.

**Installieren über die Modules-Instanz**

Die Konsole von IP-Symcon öffnen. Im Objektbaum unter Kerninstanzen die Instanz __*Modules*__ durch einen doppelten Mausklick öffnen.

In der _Modules_ Instanz rechts oben auf den Button __*Hinzufügen*__ drücken.

In dem sich öffnenden Fenster folgende URL hinzufügen:

`https://github.com/demel42/IPSymconNetatmoAircare.git`

und mit _OK_ bestätigen. Ggfs. auf anderen Branch wechseln (Modul-Eintrag editieren, _Zweig_ auswählen).

Anschließend erscheint ein Eintrag für das Modul in der Liste der Instanz _Modules_

### b. Einrichtung in IPS

#### NetatmoAircareIO

In IP-Symcon nun unterhalb von _I/O Instanzen_ die Funktion _Instanz hinzufügen_ (_CTRL+1_) auswählen, als Hersteller _Netatmo_ und als Gerät _NetatmoAircare I/O_ auswählen.

In dem Konfigurationsformular nun den gewünschten Zugang wählen, entweder als Nutzer über Symcon Connect oder als Entwickler mit eigenem Entwicklerschlüssel.

**Zugriff mit Netatmo-Benutzerdaten über Symcon Connect**

Hierzu _bei Netatmo anmelden_ auswählen. Es öffnet sich ein Browserfenster mit der Anmeldeseite von Netatmo; hier bitte anmelden. Dann erscheint ein weiteres Fenster

![OAUTH1](docs/netatmo_login_1.png?raw=true "oauth 1")

Hier bitte den Zugriff des _IP-Symcon Netatmo Connector_ akzeptieren; es erscheint 

![OAUTH1](docs/netatmo_login_2.png?raw=true "oauth 2")

Das Browserfenster schliessen.

Anmerkung: auch wenn hier alle möglichen Netamo-Produkte aufgelistet sind, bezieht sich das Login nur auf die Produkte dieses Moduls.

**Zugriff als Entwickler mit eigenem Entwicklerschlüssel**

In dem Konfigurationsdialog die Netatmo-Zugangsdaten eintragen.

#### NetatmoAircareConfig

Dann unter _Konfigurator Instanzen_ analog den Konfigurator _NetatmoAircare Konfigurator_ hinzufügen.

Hier werden alle Aircare-Produkte, die mit dem, in der I/O-Instanz angegebenen, Netatmo-Konto verknüpft sind, angeboten; aus denen wählt man ein Produkt aus.

Mit den Schaltflächen _Erstellen_ bzw. _Alle erstellen_ werden das/die gewählte Produkt anlegt.

Der Aufruf des Konfigurators kann jederzeit wiederholt werden.

Die Produkte werden aufgrund der _Produkt-ID_ identifiziert.

Zu den Geräte-Instanzen werden im Rahmen der Konfiguration Produkttyp-abhängig Variablen angelegt. Zusätzlich kann man in dem Modultyp-spezifischen Konfigurationsdialog weitere Variablen aktivieren.

Die Instanzen können dann in gewohnter Weise im Objektbaum frei positioniert werden.

## 4. Funktionsreferenz

### NetatmoAircareIO

`IPS_RequestAction(int $InstanzID, 'UpdateData', '')`<br>
ruft die Daten der Netatmo-Aircare-Produkte ab. Wird automatisch zyklisch durch die Instanz durchgeführt im Abstand wie in der Konfiguration angegeben.

## 5. Konfiguration

### NetatmoAircareIO

#### Properties

| Eigenschaft               | Typ      | Standardwert | Beschreibung |
| :------------------------ | :------  | :----------- | :----------- |
| Verbindungstyp            | integer  | 0            | _Netatmo über Symcon Connect_ oder _Netatmo Entwickler-Schlüssel_ |
|                           |          |              | |
| Netatmo-Zugangsdaten      | string   |              | Client-ID und -Secret von https://dev.netatmo.com; das Client-Secret wird verdeckt angezeigt und lässt sich mit _einblenden_ lesen |
|                           |          |              | |
| Aktualisiere Daten ...    | integer  | 5            | Aktualisierungsintervall, Angabe in Minuten |
|                           |          |              | |
| Webhook registrieren      | boolean  | false        | Webhook bei Netatmo registrieren (nur mit Entwickler-Schlüssel), siehe unten |
| Basis-URL                 | string   |              | Basis-URL des Webhooks; leer = Connect-URL. Der Webhook ist `<Basis-URL>/hook/NetatmoAircareIO/event` |
|                           |          |              | |
| API-Aufrufe sammeln       | boolean  | true         | Daten zu den API-Aufrufen in einem Medienobjekt sammeln _[1]_ |

_[1]_: Panel _Protokollierung und Debug_: hier stehen auch die Schaltflächen zum Anzeigen bzw. Löschen der API-Aufruf-Statistik (sofern aktiviert) sowie zum befristeten unmaskierten Anzeigen von Geheimnissen im Debug (Fehlersuche).

**Webhook (noch unvollständig)**: Netatmo kann Ereignisse per Webhook senden. Die Meldungen werden geprüft (Signatur mit dem Client-Secret) und im Debug der I/O-Instanz ausgegeben, aber noch **nicht ausgewertet**, da der Aufbau der Meldungen für Aircare-Geräte noch unbekannt ist. Wer ein Gerät hat und Meldungen empfängt: bitte den Debug (bzw. _Registrierte Webhooks anzeigen_ mit den zuletzt empfangenen Daten) an den Autor schicken. Nachrichten über 64 KB werden abgewiesen.
Da _Webhook löschen_ alle Webhooks einer Netatmo-App entfernt, sollte für dieses Modul eine eigene App verwendet werden (nicht dieselbe wie z. B. für NetatmoWeather oder NetatmoSecurity).
Ist der WebHook nicht registriert oder einer anderen Instanz zugeordnet, weist ein Hinweis oben im Formular darauf hin.

#### Schaltflächen

| Bezeichnung                  | Beschreibung |
| :--------------------------- | :----------- |
| bei Netatmo anmelden         | Anmeldung bei Netatmo; der Login-Link ist eine Stunde gültig und nur einmal verwendbar (danach die Instanz-Konfiguration neu laden) |
| Aktualisiere Daten           | führt eine sofortige Aktualisierung durch |
| Experten-Bereich             | Webhook registrieren/löschen, registrierte Webhooks und zuletzt empfangene Daten anzeigen, Token löschen, Refresh-Token manuell setzen (Modul-Informationen und Ressourcenverbrauch im Panel _Protokollierung und Debug_) |

Client-Secret, Token und Codes erscheinen im Debug normalerweise maskiert (`***`). Im Panel „Protokollierung und Debug“ lassen sie sich für eine einstellbare Zeit im Klartext anzeigen.

### NetatmoAircareConfig

#### Properties

| Eigenschaft               | Typ     | Standardwert | Beschreibung |
| :------------------------ | :------ | :----------- | :----------- |
| Kategorie                 | integer | 0            | Kategorie im Objektbaum, unter dem die Instanzen angelegt werden _[2]_ |
| Produkte                  | list    |              | Liste der verfügbaren Produkte |

_[2]_: nur bis IPS-Version 7 vorhanden, danach ist eine Einstellmöglichkeit Bestandteil des Standard-Konfigurators

#### Schaltflächen

| Bezeichnung                  | Beschreibung |
| :--------------------------- | :----------- |
| Modul-Informationen, Ressourcenverbrauch | Panel _Protokollierung und Debug_ |

### NetatmoAircareSensor

#### Properties

werden vom Konfigurator beim Anlegen der Instanz gesetzt.

| Eigenschaft              | Typ      | Standardwert | Beschreibung |
| :----------------------- | :--------| :----------- | :----------- |
| product_type             | integer  |              | Typ des Produktes |
| product_id               | string   |              | ID des Produktes |
|                          |          |              | |
| with_last_contact        | boolean  | Nein         | letzte Kommunikation mit dem Netatmo-Server |
| with_last_measure        | boolean  | Nein         | letzte Messung des Sensors |
| with_wifi_strength       | boolean  | Nein         | Ausgabe des Signal in den Abstufungen: _schlecht_, _mittel_, _gut_|
|                          |          |              | |
| with_absolute_humidity   | boolean  | false        | absolute Luftfeuchtigkeit |
| with_absolute_pressure   | boolean  | false        | absoluter Luftdruck |
| with_dewpoint            | boolean  | false        | Taupunkt |
| with_heatindex           | boolean  | false        | Hitzeindex |
| with_minmax              | boolean  | false        | Ausgabe von Min/Max-Wert (Temperatur) |
|                          |          |              | |
| minutes2fail             | integer  | 30           | Dauer, bis die Kommunikation als gestört gilt |
|                          |          |              | |
| use_presentation         | boolean  | _[3]_        | Darstellungen statt Variablenprofilen verwenden (ab Symcon 9.0) _[3]_ |

_[3]_: Darstellungen statt Variablenprofilen<br>
Variablen erhalten statt der Variablenprofile eine Darstellung (_Wertanzeige_, bei Auswahlwerten mit Texten und Farben, negative Werte in roter Schrift), ebenso die Variablen mit Standardprofilen (`~Alert.Reversed`, `~UnixTimestamp`, `~UnixTimestampTime`).
Bei Darstellungen legt das Modul keine Variablenprofile an; vorhandene bleiben erhalten und lassen sich im Experten-Bereich mit „Nicht mehr benutzte Variablenprofile löschen“ entfernen (nur Profile, die keine Variable mehr verwendet; Verwendung z. B. in Skripten wird nicht geprüft).
Voreinstellung: bei einer neu angelegten Instanz Darstellungen, bei bestehenden Instanzen weiterhin Variablenprofile. Eine eigene Darstellung bzw. ein eigenes Profil an einer Variable hat Vorrang.

#### Schaltflächen

| Bezeichnung                  | Beschreibung |
| :--------------------------- | :----------- |
| Experten-Bereich             | Variablenprofile erneut einrichten bzw. nicht mehr benutzte löschen |
| Modul-Informationen, Ressourcenverbrauch | Panel _Protokollierung und Debug_ |

### Variablenprofile

Es werden folgende Variablenprofile angelegt (nur ohne Darstellungen, s. _[3]_):
* Integer<br>
NetatmoAircare.CO2, NetatmoAircare.Index, NetatmoAircare.Noise, NetatmoAircare.WifiStrength

* Float<br>
NetatmoAircare.absHumidity, NetatmoAircare.Dewpoint, NetatmoAircare.Heatindex, NetatmoAircare.Humidity, NetatmoAircare.Pressure, NetatmoAircare.Temperatur

## 6. Anhang

GUIDs
- Modul: `{FEE67CA6-D938-284B-181D-20496B7411C2}`
- Instanzen:
  - NetatmoAircareIO: `{070C93FD-9D19-D670-2C73-20104B87F034}`
  - NetatmoAircareConfig: `{F031A9F9-D196-4852-D287-E46A93256F22}`
  - NetatmoAircareSensor: `{F3940032-CC4B-9E69-383A-6FFAD13C5438}`
- Nachrichten:
  - `{076043C4-997E-6AB3-9978-DA212D50A9F5}`: an NetatmoAircareIO
  - `{53264646-2842-AA77-59F7-3722D44C2100}`: an NetatmoAircareSensor

## 7. Versions-Historie

Siehe [CHANGELOG.md](CHANGELOG.md).
