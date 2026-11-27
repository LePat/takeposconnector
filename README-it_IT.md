# TAKEPOSCONNECTOR PER [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Funzionalità

Il modulo TakePOSConnector permette a TakePOS di usare l'hardware della cassa:
- bilancia
- stampante termica per scontrini
- display cliente
- cassetto portamonete

tramite il [Webapp-Hardware-Bridge](https://github.com/LePat/webapp-hardware-bridge) (WHB), un piccolo
programma in esecuzione sul computer della cassa, raggiunto dal browser tramite WebSocket.

### Bilancia

- **Trasmissione continua del peso** (la bilancia invia il suo peso in permanenza, ad es. Dibal, AWH):
  viene usato il primo peso stabile e non nullo, al clic su un prodotto venduto a peso come con il
  pulsante «Peso» di TakePOS su una riga selezionata. Un peso negativo, nullo o instabile viene rifiutato
  con un messaggio al cassiere.
- **Protocollo Checkout-Dialog 02/04** (Bizerba, scelto sulla bilancia tramite la velocità della porta
  seriale): il prezzo unitario viene inviato alla bilancia, che restituisce il peso. Mostrato come
  «Checkout-Dialog 02/04 (Bizerba)» nella configurazione (valore salvato `diag06`). Dialog 06 vero e
  proprio (checksum periodico) non è supportato: una bilancia impostata su Dialog 06 riceve un messaggio
  chiaro.
- **Prodotti a prezzo libero**: il clic su un prodotto con prezzo 0 apre una finestra che chiede il prezzo
  (al kg per un prodotto venduto a peso); la riga viene aggiunta a quel prezzo e pesata subito.

### Stampante per scontrini e cassetto

- Scontrini ESC/POS generati da Dolibarr e inviati al WHB, a una stampante installata nel sistema
  operativo (`/printer`) o a una stampante su porta seriale (`/serial/<TYPE>`).
- Scelta del modello di scontrino (modelli del modulo Receipt printers del core), della larghezza dello
  scontrino (caratteri per riga) e della lunghezza del nome del prodotto, per terminale.
- Righe prodotto su una riga (nome, quantità, prezzo unitario, totale) o su due righe: gli articoli a
  pezzo restano su una riga con più spazio per il nome, gli articoli pesati hanno una riga di dettaglio
  «0,452 Kg x 24,90/Kg». Quantità e importi non vengono mai tagliati.
- Gli errori di stampa vengono mostrati al cassiere (stampante non collegata, stampante non trovata dal
  WHB, sessione scaduta, errore del server); una stampa fallita non viene contata (contatore dei
  duplicati) né registrata.

### Display cliente

- Display cliente seriale a due righe: prodotto, prezzo e totale, accenti traslitterati.

### Configurazione

- **Configurazione per terminale con ereditarietà**: ogni impostazione ha un valore comune a tutti i
  terminali, modificabile per terminale da una pagina di configurazione a schede.
- **Pulsante «Verifica con il WHB»**: dal browser della cassa, indica per la stampante, la bilancia e il
  display cliente se il canale configurato esiste nel WHB in esecuzione, se una porta o una stampante è
  scelta e collegata, o perché il WHB non è raggiungibile.
- **Token del WHB** (comune, modificabile per terminale), per un WHB con autenticazione attivata.
- **Indicatori di stato delle connessioni** nella barra superiore di TakePOS (bilancia, display cliente,
  stampante, cassetto), con riconnessione automatica dei WebSocket.
![Pannello di stato](img/state_panel-it_IT.png "Stati delle connessioni")

## Compatibilità

- **Dolibarr >= 24.0.1** (richiesto dal modulo): TakePOS instrada la bilancia e il display cliente
  tramite il WHB solo dalla 24.0.1 (`TAKEPOS_CONNECTOR_TO_WHB_SCALE` /
  `TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY`).
- **Webapp-Hardware-Bridge >= 1.0.3** ([LePat/webapp-hardware-bridge](https://github.com/LePat/webapp-hardware-bridge)),
  la cui configurazione nuova dichiara già i tipi usati per impostazione predefinita da questo modulo. La
  versione originale di [imTigger](https://github.com/imTigger/webapp-hardware-bridge) non è più
  mantenuta.
- PHP >= 7.2.

## Configurazione del modulo

### 1. Webapp-Hardware-Bridge, su ogni computer di cassa

Installare il WHB dalle sue [versioni pubblicate](https://github.com/LePat/webapp-hardware-bridge/releases)
e aprire la sua interfaccia web (`http://127.0.0.1:12212`). Una configurazione nuova dichiara:

| Tipo | WebSocket | Dispositivo da scegliere nel WHB |
|---|---|---|
| `INVOICE` | `/printer` | stampante per scontrini installata nel sistema |
| `WEIGH` | `/serial/WEIGH` | porta seriale della bilancia |
| `DISPLAY` | `/serial/DISPLAY` | porta seriale del display cliente |
| `TICKET` | `/serial/TICKET` | porta seriale di una stampante per scontrini seriale |

Scegliere la stampante e le porte seriali effettivamente usate; le altre possono restare vuote.

### 2. TakePOS

TakePOS non propone questo metodo di stampa nelle sue pagine di configurazione: aggiungere queste
costanti in Impostazioni > Altre impostazioni:

- `TAKEPOS_PRINT_METHOD` = `takeposconnector`
- `TAKEPOS_PRINT_SERVER` = `http://127.0.0.1:12212` (un URL completo)

Attivare il modulo **Receipt printers** del core: i suoi modelli di scontrino sono usati da questo
modulo.

Poi, nella configurazione di TakePOS, scheda «Ricevuta», attivare **Bilancia** e/o **Esposizione del
cliente** se la cassa li ha (entrambe le opzioni compaiono solo dopo aver aggiunto le due costanti
qui sopra).

### 3. Questo modulo (Impostazioni > Moduli > TakePOSConnector)

Attivare il modulo, poi nella sua pagina di configurazione (scheda comune, e una scheda per terminale
per ciò che differisce):

- **Bilancia**: «Instrada la bilancia tramite WHB» attivato, WebSocket
  `ws://127.0.0.1:12212/serial/WEIGH`, protocollo («NONE» = trasmissione continua del peso, o
  Checkout-Dialog 02/04). «Attiva le unità di prodotto» deve essere attivato, e i prodotti venduti a
  peso devono avere l'unità KG.
- **Display cliente**: «Instrada l'esposizione del cliente tramite WHB» attivato, WebSocket
  `ws://127.0.0.1:12212/serial/DISPLAY`.
- **Stampante**: host `127.0.0.1`, porta `12212`, nome del WebSocket secondo il collegamento della
  stampante:
  - `/printer` (predefinito): stampante installata nel sistema (USB, rete...). Lo scontrino viene
    inviato in JSON `{type, raw_content}` e il WHB lo stampa sulla stampante di sistema associata al tipo
    (`INVOICE` per impostazione predefinita);
  - `/serial/<TYPE>`: stampante su una porta seriale dichiarata nel WHB, i byte ESC/POS grezzi vengono
    inviati così come sono;
  - `/posprinter`: test nella whb-console del WHB (scontrino mostrato in HTML).
- Modello di scontrino, larghezza dello scontrino, lunghezza del nome del prodotto e righe prodotto su
  due righe.
- Token del WHB, solo se l'autenticazione è attivata nel WHB.

Fare poi clic su **Verifica con il WHB** dal browser della cassa.

Con Dolibarr in HTTPS, i browser accettano normalmente i WebSocket `ws://127.0.0.1`. Se il WHB gira su
un altro computer (stampante condivisa...), usare WSS, un token e le origini consentite del WHB: vedere
la sua [configurazione](https://github.com/LePat/webapp-hardware-bridge/blob/master/CONFIGURATION.md).

### Screenshot della configurazione del modulo TakePOSConnector

![Screenshot takeposconnector](img/setup-it_IT.png "TakeposConnector")

> Nota: questo screenshot è precedente alla pagina di configurazione a schede per terminale e deve
> essere rifatto.

## Aggiornamento del modulo

Dopo l'installazione di una nuova versione, **disattivare e riattivare il modulo** (Impostazioni >
Moduli): una nuova versione può agganciarsi a nuove pagine di TakePOS, registrate solo all'attivazione.
La pagina di configurazione mostra un avviso finché alcune mancano. Le impostazioni vengono conservate.

## Risoluzione dei problemi

- **Dispositivo mostrato come scollegato nella barra superiore di TakePOS**: fare clic su «Verifica con
  il WHB» nella configurazione del modulo, dal browser della cassa. Un canale seriale senza porta scelta
  nel WHB resta chiuso.
- **«Scontrino non stampato: ...»**: il messaggio indica il motivo (stampante non collegata al WHB,
  nessuna stampante per il tipo, modello di scontrino vuoto, sessione scaduta).
- **La pesatura non fa nulla**: verificare che il prodotto abbia l'unità KG («Attiva le unità di
  prodotto»), e l'opzione «Bilancia» di TakePOS.
- **Nulla cambia dopo un aggiornamento**: disattivare e riattivare il modulo.

## Altri connettori

Il modulo può anche usare i connettori più vecchi, che ricevono richieste HTTP invece di WebSocket:

- [New TakePOS Connector PHP](https://github.com/andreubisquerra/TakePOS-connector-PHP) (porta 12212,
  protocollo bilancia «$», stampante, cassetto, display cliente): aggiunge `/print/index.php`,
  `/print/drawer.php`, `/display/index.php` e `/scale/index.php` a `TAKEPOS_PRINT_SERVER`. Usato quando
  «Instrada ... tramite WHB» è disattivato.
- [TakePOS Connector Java](https://github.com/andreubisquerra/TakePOS-Connector-Java) (porta 8111, solo
  stampante): impostare `TAKEPOS_PRINT_SERVER` a `localhost` o `127.0.0.1`; un valore che non è un URL
  completo diventa `http://<TAKEPOS_PRINT_SERVER>:8111/print`.

## Crediti

Questo modulo è un fork del modulo Dolibarr originale
[TakePOS-Connector](https://github.com/andreubisquerra/TakePOS-Connector) di Andreu Bisquerra, ora
mantenuto in modo indipendente. Le note di copyright originali sono conservate nei file sorgente
interessati.

## Registro delle modifiche

Vedere [ChangeLog.md](ChangeLog.md).

## Traduzioni

Il modulo è tradotto in inglese, francese, tedesco, spagnolo e italiano. Le traduzioni possono essere
completate modificando i file della cartella *langs*. Per maggiori informazioni, vedere la
[documentazione per i traduttori](https://wiki.dolibarr.org/index.php/Translator_documentation).

## Installazione

### Dal file ZIP e dall'interfaccia grafica

- Se si dispone del modulo come file zip (ad esempio scaricandolo dal marketplace
  [Dolistore](https://www.dolistore.com)), andare nel menu
  `Home - Configurazione - Moduli - Distribuisci un modulo esterno` e caricare il file zip.

Nota: se questa schermata indica che non esiste una directory custom, verificare che la
configurazione sia corretta:

- Nella directory di installazione di Dolibarr, modificare il file `htdocs/conf/conf.php` e
  verificare che le seguenti righe non siano commentate:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Decommentarle se necessario (eliminare il `//` iniziale) e assegnare loro un valore
  coerente con la propria installazione di Dolibarr

    Ad esempio:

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

### Da un repository GIT

- Clonare il repository in `$dolibarr_main_document_root_alt/takeposconnector`

```sh
cd ....../custom
git clone https://github.com/LePat/takeposconnector.git takeposconnector
```

### <a name="final_steps"></a>Passaggi finali

Dal proprio browser:

  - Accedere a Dolibarr come super-amministratore
  - Andare in "Configurazione" -> "Moduli"
  - Ora dovrebbe essere possibile trovare e attivare il modulo


## Licenze

### Codice principale

GPLv3 o (a propria scelta) qualsiasi versione successiva. Consultare il file COPYING per
maggiori informazioni.

### Documentazione

Tutti i testi e i file readme sono concessi in licenza GFDL.
