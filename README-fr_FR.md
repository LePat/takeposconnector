# TAKEPOSCONNECTOR pour [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Fonctionnalités

Le module TakePOSConnector permet à TakePOS d'utiliser le matériel de la caisse :
- balance
- imprimante ticket thermique
- afficheur client
- tiroir-caisse

par l'intermédiaire du [Webapp-Hardware-Bridge](https://github.com/LePat/webapp-hardware-bridge) (WHB),
un petit programme qui tourne sur l'ordinateur de la caisse et que le navigateur joint par WebSockets.

### Balance

- **Transmission continue du poids** (la balance envoie son poids en permanence, ex. Dibal, AWH) : le
  premier poids stable et non nul est utilisé, au clic sur un produit vendu au poids comme avec le
  bouton « Poids » de TakePOS sur une ligne sélectionnée. Un poids négatif, nul ou instable est refusé
  avec un message au caissier.
- **Protocole Checkout-Dialog 02/04** (Bizerba, choisi sur la balance par le débit du port série) : le
  prix unitaire est envoyé à la balance, qui renvoie le poids. Affiché « Checkout-Dialog 02/04 (Bizerba) »
  dans la configuration (valeur enregistrée `diag06`). Dialog 06 lui-même (somme de contrôle
  périodique) n'est pas géré : une balance réglée en Dialog 06 reçoit un message clair.
- **Produits à prix libre** : un clic sur un produit dont le prix est 0 ouvre une fenêtre qui demande le
  prix (au kg pour un produit vendu au poids) ; la ligne est ajoutée à ce prix et pesée aussitôt.

### Imprimante ticket et tiroir-caisse

- Tickets ESC/POS générés par Dolibarr et envoyés au WHB, soit vers une imprimante installée dans le
  système (`/printer`), soit vers une imprimante sur port série (`/serial/<TYPE>`).
- Choix du modèle de ticket (modèles du module Imprimantes Tickets du core), de la largeur du ticket
  (caractères par ligne) et de la longueur du nom des produits, par terminal.
- Lignes produit sur une ligne (nom, quantité, prix unitaire, total) ou sur deux lignes : les articles
  à l'unité restent sur une ligne avec plus de place pour le nom, les articles pesés ont une ligne de
  détail « 0,452 Kg x 24,90/Kg ». Les quantités et les montants ne sont jamais coupés.
- Les erreurs d'impression sont affichées au caissier (imprimante non connectée, imprimante introuvable
  pour le WHB, session expirée, erreur serveur) ; une impression ratée n'est ni comptée (compteur de
  duplicata) ni enregistrée.

### Afficheur client

- Afficheur client série deux lignes : produit, prix et total, accents translittérés.

### Configuration

- **Configuration par terminal avec héritage** : chaque réglage a une valeur commune à tous les
  terminaux, modifiable par terminal depuis une page de configuration à onglets.
- **Bouton « Vérifier avec le WHB »** : depuis le navigateur de la caisse, indique pour l'imprimante, la
  balance et l'afficheur client si le canal configuré existe dans le WHB lancé, si un port ou une
  imprimante est choisi et branché, ou pourquoi le WHB est injoignable.
- **Jeton du WHB** (commun, modifiable par terminal), pour un WHB dont l'authentification est activée.
- **Indicateurs d'état des connexions** dans la barre du haut de TakePOS (balance, afficheur client,
  imprimante, tiroir-caisse), avec reconnexion automatique des WebSockets.
![Panneau d'état](img/state_panel-fr_FR.png "États des connexions")

## Compatibilité

- **Dolibarr >= 24.0.1** (exigé par le module) : TakePOS ne fait passer la balance et l'afficheur
  client par le WHB que depuis la 24.0.1 (`TAKEPOS_CONNECTOR_TO_WHB_SCALE` /
  `TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY`).
- **Webapp-Hardware-Bridge >= 1.0.3** ([LePat/webapp-hardware-bridge](https://github.com/LePat/webapp-hardware-bridge)),
  dont la configuration neuve déclare déjà les types utilisés par défaut par ce module. La version
  d'origine d'[imTigger](https://github.com/imTigger/webapp-hardware-bridge) n'est plus maintenue.
- PHP >= 7.2.

## Configuration

### 1. Webapp-Hardware-Bridge, sur chaque ordinateur de caisse

Installez le WHB depuis ses [versions publiées](https://github.com/LePat/webapp-hardware-bridge/releases)
et ouvrez son interface web (`http://127.0.0.1:12212`). Une configuration neuve déclare :

| Type | WebSocket | Matériel à choisir dans le WHB |
|---|---|---|
| `INVOICE` | `/printer` | imprimante ticket installée dans le système |
| `WEIGH` | `/serial/WEIGH` | port série de la balance |
| `DISPLAY` | `/serial/DISPLAY` | port série de l'afficheur client |
| `TICKET` | `/serial/TICKET` | port série d'une imprimante ticket série |

Choisissez l'imprimante et les ports série réellement utilisés ; les autres peuvent rester vides.

### 2. TakePOS

TakePOS ne propose pas cette méthode d'impression dans ses pages de configuration : ajoutez ces
constantes dans Configuration > Divers :

- `TAKEPOS_PRINT_METHOD` = `takeposconnector`
- `TAKEPOS_PRINT_SERVER` = `http://127.0.0.1:12212` (une URL complète)

Activez le module **Imprimantes Tickets** du core : ses modèles de ticket sont utilisés par ce module.

Puis, dans la configuration de TakePOS, onglet Reçu, activez **échelle de poids** (la balance) et/ou
**Affichage client** si la caisse en a (ces deux options n'apparaissent qu'une fois les deux
constantes ci-dessus ajoutées).

### 3. Ce module (Configuration > Modules > TakePOSConnector)

Activez le module, puis dans sa page de configuration (onglet commun, et un onglet par terminal pour ce
qui diffère) :

- **Balance** : « Router la balance via WHB » activé, WebSocket `ws://127.0.0.1:12212/serial/WEIGH`,
  protocole (« NONE » = transmission continue du poids, ou Checkout-Dialog 02/04). « Activer les unités
  de produit » doit être activé, et les produits vendus au poids doivent avoir l'unité KG.
- **Afficheur client** : « Router l'afficheur client via WHB » activé, WebSocket
  `ws://127.0.0.1:12212/serial/DISPLAY`.
- **Imprimante** : hôte `127.0.0.1`, port `12212`, nom de la WebSocket selon le branchement de
  l'imprimante :
  - `/printer` (par défaut) : imprimante installée dans le système (USB, réseau...). Le ticket est
    envoyé en JSON `{type, raw_content}` et le WHB l'imprime sur l'imprimante système associée au type
    (`INVOICE` par défaut) ;
  - `/serial/<TYPE>` : imprimante sur un port série déclaré dans le WHB, les octets ESC/POS bruts sont
    envoyés tels quels ;
  - `/posprinter` : tests dans la whb-console du WHB (ticket affiché en HTML).
- Modèle de ticket, largeur du ticket, longueur du nom des produits et lignes produit sur deux lignes.
- Jeton du WHB, seulement si l'authentification est activée dans le WHB.

Cliquez ensuite sur **Vérifier avec le WHB** depuis le navigateur de la caisse.

Avec Dolibarr en HTTPS, les navigateurs acceptent normalement les WebSockets `ws://127.0.0.1`. Si le WHB
tourne sur un autre ordinateur (imprimante partagée...), utilisez WSS, un jeton et les origines
autorisées du WHB : voir sa
[configuration](https://github.com/LePat/webapp-hardware-bridge/blob/master/CONFIGURATION.md).

### Capture d'écran de la configuration du module TakePOSConnector

![Capture takeposconnector](img/setup-fr_FR.png "TakeposConnector")

> Note : cette capture est antérieure à la page de configuration à onglets par terminal et doit être
> refaite.

## Mise à jour du module

Après l'installation d'une nouvelle version, **désactivez puis réactivez le module** (Configuration >
Modules) : une nouvelle version peut se brancher sur de nouvelles pages de TakePOS, qui ne sont
enregistrées qu'à l'activation. La page de configuration affiche un avertissement tant que certaines
manquent. Les réglages sont conservés.

## Dépannage

- **Matériel affiché déconnecté dans la barre du haut de TakePOS** : cliquez sur « Vérifier avec le
  WHB » dans la configuration du module, depuis le navigateur de la caisse. Un canal série sans port
  choisi dans le WHB reste fermé.
- **« Ticket non imprimé : ... »** : le message donne la raison (imprimante non connectée au WHB, aucune
  imprimante pour le type, modèle de ticket vide, session expirée).
- **La pesée ne fait rien** : vérifiez que le produit a l'unité KG (« Activer les unités de produit »),
  et l'option « Balance » de TakePOS.
- **Rien ne change après une mise à jour** : désactivez puis réactivez le module.

## Autres connecteurs

Le module sait aussi piloter les anciens connecteurs, qui reçoivent des requêtes HTTP au lieu de
WebSockets :

- [New TakePOS Connector PHP](https://github.com/andreubisquerra/TakePOS-connector-PHP) (port 12212,
  protocole balance « $ », imprimante, tiroir-caisse, afficheur client) : il ajoute `/print/index.php`,
  `/print/drawer.php`, `/display/index.php` et `/scale/index.php` à `TAKEPOS_PRINT_SERVER`. Utilisé quand
  « Router ... via WHB » est désactivé.
- [TakePOS Connector Java](https://github.com/andreubisquerra/TakePOS-Connector-Java) (port 8111,
  imprimante seulement) : mettez `TAKEPOS_PRINT_SERVER` à `localhost` ou `127.0.0.1` ; une valeur qui
  n'est pas une URL complète devient `http://<TAKEPOS_PRINT_SERVER>:8111/print`.

## Crédits

Ce module est un fork du module Dolibarr
[TakePOS-Connector](https://github.com/andreubisquerra/TakePOS-Connector) d'origine d'Andreu Bisquerra,
maintenu désormais de façon indépendante. Les mentions de copyright d'origine sont conservées dans les
fichiers sources concernés.

## Historique des versions

Voir [ChangeLog.md](ChangeLog.md).

## Traductions

Le module est traduit en anglais, français, allemand, espagnol et italien. Les traductions peuvent être
complétées en modifiant les fichiers du répertoire *langs*. Pour plus d'informations, voir la
[documentation du traducteur](https://wiki.dolibarr.org/index.php/Translator_documentation).

## Installation

### Depuis le fichier ZIP et l'interface graphique

- Si vous disposez du module sous forme de fichier zip (par exemple téléchargé depuis la
  marketplace [Dolistore](https://www.dolistore.com)), allez dans le menu
  `Accueil - Configuration - Modules - Déployer un module externe` et téléversez le fichier
  zip.

Note : si cet écran indique qu'il n'y a pas de répertoire `custom`, vérifiez votre
configuration :

- Dans votre répertoire d'installation Dolibarr, éditez le fichier `htdocs/conf/conf.php` et
  vérifiez que les lignes suivantes ne sont pas commentées :

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Décommentez-les si nécessaire (supprimez le `//` en début de ligne) et affectez-leur une
  valeur cohérente avec votre installation Dolibarr

    Par exemple :

    - UNIX :
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = '/var/www/Dolibarr/htdocs/custom';
        ```

    - Windows :
        ```php
        $dolibarr_main_url_root_alt = '/custom';
        $dolibarr_main_document_root_alt = 'C:/My Web Sites/Dolibarr/htdocs/custom';
        ```

### Depuis un dépôt GIT

- Clonez le dépôt dans `$dolibarr_main_document_root_alt/takeposconnector`

```sh
cd ....../custom
git clone https://github.com/LePat/takeposconnector.git takeposconnector
```

### <a name="final_steps"></a>Étapes finales

Depuis votre navigateur :

  - Connectez-vous à Dolibarr en tant que super-administrateur
  - Allez dans "Configuration" -> "Modules"
  - Vous devriez maintenant pouvoir trouver et activer le module


## Licences

### Code principal

GPLv3 ou (à votre choix) toute version ultérieure. Voir le fichier COPYING pour plus
d'informations.

### Documentation

Tous les textes et readmes sont sous licence GFDL.
