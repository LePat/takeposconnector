# TAKEPOSCONNECTOR FÜR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Funktionen

Das Modul TakePOSConnector ermöglicht TakePOS die Nutzung der Kassenhardware:
- Waage
- Thermo-Belegdrucker
- Kundendisplay
- Kassenschublade

über die [Webapp-Hardware-Bridge](https://github.com/LePat/webapp-hardware-bridge) (WHB), ein kleines
Programm auf dem Kassenrechner, das der Browser über WebSockets erreicht.

### Waage

- **Kontinuierliche Gewichtsübertragung** (die Waage sendet ihr Gewicht ständig, z. B. Dibal, AWH): das
  erste stabile Gewicht ungleich null wird verwendet, beim Klick auf ein nach Gewicht verkauftes Produkt
  wie auch mit der TakePOS-Schaltfläche „Gewicht" auf einer ausgewählten Zeile. Ein negatives, null oder
  instabiles Gewicht wird mit einer Meldung an den Kassierer abgelehnt.
- **Protokoll Checkout-Dialog 02/04** (Bizerba, an der Waage über die serielle Geschwindigkeit
  gewählt): der Einzelpreis wird an die Waage gesendet, die das Gewicht zurückgibt. In der Konfiguration
  als „Checkout-Dialog 02/04 (Bizerba)" angezeigt (gespeicherter Wert `diag06`). Dialog 06 selbst
  (periodische Prüfsumme) wird nicht unterstützt: eine auf Dialog 06 eingestellte Waage erhält eine klare
  Meldung.
- **Produkte mit freiem Preis**: ein Klick auf ein Produkt mit Preis 0 öffnet ein Fenster, das den Preis
  abfragt (pro kg bei einem nach Gewicht verkauften Produkt); die Zeile wird zu diesem Preis hinzugefügt
  und sofort gewogen.

### Belegdrucker und Kassenschublade

- Von Dolibarr erzeugte ESC/POS-Belege, an die WHB gesendet, entweder an einen im Betriebssystem
  installierten Drucker (`/printer`) oder an einen Drucker an einer seriellen Schnittstelle
  (`/serial/<TYPE>`).
- Wahl der Belegvorlage (Vorlagen des Core-Moduls Quittungsdrucker), der Belegbreite (Zeichen pro Zeile)
  und der Länge des Produktnamens, pro Terminal.
- Produktzeilen auf einer Zeile (Name, Menge, Einzelpreis, Summe) oder auf zwei Zeilen: Stückartikel
  bleiben auf einer Zeile mit mehr Platz für den Namen, gewogene Artikel erhalten eine Detailzeile
  „0,452 Kg x 24,90/Kg". Mengen und Beträge werden nie abgeschnitten.
- Druckfehler werden dem Kassierer angezeigt (Drucker nicht verbunden, Drucker von der WHB nicht
  gefunden, Sitzung abgelaufen, Serverfehler); ein fehlgeschlagener Druck wird weder gezählt
  (Duplikatzähler) noch protokolliert.

### Kundendisplay

- Serielles zweizeiliges Kundendisplay: Produkt, Preis und Summe, Akzente transliteriert.

### Konfiguration

- **Konfiguration pro Terminal mit Vererbung**: jede Einstellung hat einen gemeinsamen Wert für alle
  Terminals, der pro Terminal auf einer Konfigurationsseite mit Reitern überschrieben werden kann.
- **Schaltfläche „Mit dem WHB prüfen"**: zeigt im Browser der Kasse für Drucker, Waage und Kundendisplay
  an, ob der konfigurierte Kanal in der laufenden WHB existiert, ob ein Port oder Drucker gewählt und
  angeschlossen ist, oder warum die WHB nicht erreichbar ist.
- **WHB-Token** (gemeinsam, pro Terminal überschreibbar), für eine WHB mit aktivierter
  Authentifizierung.
- **Verbindungsstatus-Anzeigen** in der oberen Leiste von TakePOS (Waage, Kundendisplay, Drucker,
  Kassenschublade), mit automatischer Wiederverbindung der WebSockets.
![Statusanzeige](img/state_panel-de_DE.png "Verbindungsstatus")

## Kompatibilität

- **Dolibarr >= 24.0.1** (vom Modul verlangt): TakePOS leitet Waage und Kundendisplay erst seit 24.0.1
  über die WHB (`TAKEPOS_CONNECTOR_TO_WHB_SCALE` / `TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY`).
- **Webapp-Hardware-Bridge >= 1.0.3** ([LePat/webapp-hardware-bridge](https://github.com/LePat/webapp-hardware-bridge)),
  deren neue Konfiguration bereits die von diesem Modul standardmäßig verwendeten Typen enthält. Die
  ursprüngliche Version von [imTigger](https://github.com/imTigger/webapp-hardware-bridge) wird nicht
  mehr gepflegt.
- PHP >= 7.2.

## Konfiguration

### 1. Webapp-Hardware-Bridge, auf jedem Kassenrechner

Installieren Sie die WHB aus ihren [Releases](https://github.com/LePat/webapp-hardware-bridge/releases)
und öffnen Sie ihre Weboberfläche (`http://127.0.0.1:12212`). Eine neue Konfiguration enthält:

| Typ | WebSocket | In der WHB zu wählendes Gerät |
|---|---|---|
| `INVOICE` | `/printer` | im Betriebssystem installierter Belegdrucker |
| `WEIGH` | `/serial/WEIGH` | serielle Schnittstelle der Waage |
| `DISPLAY` | `/serial/DISPLAY` | serielle Schnittstelle des Kundendisplays |
| `TICKET` | `/serial/TICKET` | serielle Schnittstelle eines seriellen Belegdruckers |

Wählen Sie den Drucker und die tatsächlich verwendeten seriellen Schnittstellen; die anderen können leer
bleiben.

### 2. TakePOS

TakePOS bietet diese Druckmethode auf seinen Konfigurationsseiten nicht an: fügen Sie diese Konstanten
unter Einstellungen > Erweiterte Einstellungen hinzu:

- `TAKEPOS_PRINT_METHOD` = `takeposconnector`
- `TAKEPOS_PRINT_SERVER` = `http://127.0.0.1:12212` (eine vollständige URL)

Aktivieren Sie das Core-Modul **Quittungsdrucker**: seine Belegvorlagen werden von diesem Modul
verwendet.

Aktivieren Sie dann in der Konfiguration von TakePOS, Reiter „globale Druckeinstellungen", **Waage**
und/oder **Kundendisplay**, falls die Kasse sie hat (beide Optionen erscheinen erst, wenn die beiden
Konstanten oben gesetzt sind).

### 3. Dieses Modul (Einstellungen > Module > TakePOSConnector)

Aktivieren Sie das Modul, dann auf seiner Konfigurationsseite (gemeinsamer Reiter, und ein Reiter pro
Terminal für Abweichungen):

- **Waage**: „Waage über WHB routen" aktiviert, WebSocket `ws://127.0.0.1:12212/serial/WEIGH`,
  Protokoll („NONE" = kontinuierliche Gewichtsübertragung, oder Checkout-Dialog 02/04).
  „Produkteinheiten aktivieren" muss aktiviert sein, und nach Gewicht verkaufte Produkte müssen die
  Einheit KG haben.
- **Kundendisplay**: „Kundendisplay über WHB routen" aktiviert, WebSocket
  `ws://127.0.0.1:12212/serial/DISPLAY`.
- **Drucker**: Host `127.0.0.1`, Port `12212`, WebSocket-Name je nach Anschluss des Druckers:
  - `/printer` (Standard): im Betriebssystem installierter Drucker (USB, Netzwerk...). Der Beleg wird als
    JSON `{type, raw_content}` gesendet und die WHB druckt ihn auf dem dem Typ zugeordneten
    Systemdrucker (standardmäßig `INVOICE`);
  - `/serial/<TYPE>`: Drucker an einer in der WHB deklarierten seriellen Schnittstelle, die rohen
    ESC/POS-Bytes werden unverändert gesendet;
  - `/posprinter`: Tests in der whb-console der WHB (Beleg als HTML dargestellt).
- Belegvorlage, Belegbreite, Länge des Produktnamens und Produktzeilen auf zwei Zeilen.
- WHB-Token, nur wenn die Authentifizierung in der WHB aktiviert ist.

Klicken Sie dann im Browser der Kasse auf **Mit dem WHB prüfen**.

Mit Dolibarr in HTTPS akzeptieren Browser normalerweise WebSockets `ws://127.0.0.1`. Läuft die WHB auf
einem anderen Rechner (gemeinsamer Drucker...), verwenden Sie WSS, ein Token und die erlaubten
Ursprünge der WHB: siehe ihre
[Konfiguration](https://github.com/LePat/webapp-hardware-bridge/blob/master/CONFIGURATION.md).

### Screenshot der Konfiguration des Moduls TakePOSConnector

![Screenshot takeposconnector](img/setup-de_DE.png "TakeposConnector")

> Hinweis: dieser Screenshot stammt aus der Zeit vor der Konfigurationsseite mit Reitern pro Terminal
> und muss erneuert werden.

## Aktualisierung des Moduls

Nach der Installation einer neuen Version **deaktivieren und reaktivieren Sie das Modul**
(Einstellungen > Module): eine neue Version kann sich in neue Seiten von TakePOS einhängen, die nur bei der Aktivierung
registriert werden. Die Konfigurationsseite zeigt eine Warnung, solange einige fehlen. Die Einstellungen
bleiben erhalten.

## Fehlerbehebung

- **Gerät in der oberen Leiste von TakePOS als getrennt angezeigt**: klicken Sie in der
  Modulkonfiguration im Browser der Kasse auf „Mit dem WHB prüfen". Ein serieller Kanal ohne in der WHB
  gewählten Port bleibt geschlossen.
- **„Beleg nicht gedruckt: ..."**: die Meldung nennt den Grund (Drucker nicht mit der WHB verbunden, kein
  Drucker für den Typ, leere Belegvorlage, Sitzung abgelaufen).
- **Wiegen bewirkt nichts**: prüfen Sie, ob das Produkt die Einheit KG hat („Produkteinheiten
  aktivieren"), und die Option „Waage" von TakePOS.
- **Nach einer Aktualisierung passiert nichts**: deaktivieren und reaktivieren Sie das Modul.

## Andere Konnektoren

Das Modul kann auch die älteren Konnektoren ansteuern, die HTTP-Anfragen statt WebSockets empfangen:

- [New TakePOS Connector PHP](https://github.com/andreubisquerra/TakePOS-connector-PHP) (Port 12212,
  Waagenprotokoll „$", Drucker, Kassenschublade, Kundendisplay): hängt `/print/index.php`,
  `/print/drawer.php`, `/display/index.php` und `/scale/index.php` an `TAKEPOS_PRINT_SERVER` an.
  Verwendet, wenn „... über WHB routen" deaktiviert ist.
- [TakePOS Connector Java](https://github.com/andreubisquerra/TakePOS-Connector-Java) (Port 8111, nur
  Drucker): setzen Sie `TAKEPOS_PRINT_SERVER` auf `localhost` oder `127.0.0.1`; ein Wert, der keine
  vollständige URL ist, wird zu `http://<TAKEPOS_PRINT_SERVER>:8111/print`.

## Danksagung

Dieses Modul ist ein Fork des ursprünglichen Dolibarr-Moduls
[TakePOS-Connector](https://github.com/andreubisquerra/TakePOS-Connector) von Andreu Bisquerra und wird
nun unabhängig gepflegt. Die ursprünglichen Copyright-Hinweise bleiben in den betreffenden Quelldateien
erhalten.

## Änderungsprotokoll

Siehe [ChangeLog.md](ChangeLog.md).

## Übersetzungen

Das Modul ist auf Englisch, Französisch, Deutsch, Spanisch und Italienisch übersetzt. Die Übersetzungen
können durch Bearbeiten der Dateien im Verzeichnis *langs* ergänzt werden. Weitere Informationen in der
[Dokumentation für Übersetzer](https://wiki.dolibarr.org/index.php/Translator_documentation).

## Installation

### Aus der ZIP-Datei und der grafischen Oberfläche

- Wenn Sie das Modul als ZIP-Datei erhalten haben (z. B. beim Herunterladen aus dem
  Marktplatz [Dolistore](https://www.dolistore.com)), gehen Sie zum Menü
  `Start - Konfiguration - Module - Externes Modul bereitstellen` und laden Sie die ZIP-Datei
  hoch.

Hinweis: Wenn diese Ansicht angibt, dass kein Verzeichnis custom vorhanden ist, prüfen Sie,
ob Ihre Konfiguration korrekt ist:

- Bearbeiten Sie in Ihrem Dolibarr-Installationsverzeichnis die Datei
  `htdocs/conf/conf.php` und prüfen Sie, dass die folgenden Zeilen nicht auskommentiert sind:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Kommentieren Sie sie bei Bedarf ein (löschen Sie das führende `//`) und weisen Sie ihnen
  einen zu Ihrer Dolibarr-Installation passenden Wert zu

    Zum Beispiel:

    - UNIX:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = '/var/www/Dolibarr/htdocs/custom';
        ```

    - Windows:
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = 'C:/My Web Sites/Dolibarr/htdocs/custom';
        ```

### Aus einem GIT-Repository

- Das Repository nach `$dolibarr_main_document_root_alt/takeposconnector` klonen

```sh
cd ....../custom
git clone https://github.com/LePat/takeposconnector.git takeposconnector
```

### <a name="final_steps"></a>Letzte Schritte

In Ihrem Browser:

  - Melden Sie sich bei Dolibarr als Super-Administrator an
  - Gehen Sie zu "Konfiguration" -> "Module"
  - Sie sollten das Modul nun finden und aktivieren können


## Lizenzen

### Hauptcode

GPLv3 oder (nach Ihrer Wahl) jede spätere Version. Weitere Informationen finden Sie in der
Datei COPYING.

### Dokumentation

Alle Texte und Readme-Dateien stehen unter der GFDL-Lizenz.
