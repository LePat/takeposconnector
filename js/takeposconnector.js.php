<?php
/* Copyright (C) 2022 Catriel Rios <catriel_r@hotmail.com>
 * Copyright (C) 2022 Andreu Bisquerra <jove@bisquerra.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * Library javascript to enable Browser notifications
 */

// No NOLOGIN/NOREQUIREUSER: this script carries the Webapp-Hardware-Bridge token
// (in the WebSocket URLs) and the hardware setup, it must not be readable without a
// session. It is only included in TakePOS pages, where the user is logged in.
//if (!defined('NOREQUIREDB')) {
//	define('NOREQUIREDB', '1');
//}
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
//if (!defined('NOREQUIRETRAN')) {
//	define('NOREQUIRETRAN', '1');
//}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}


// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME']; $tmp2 = realpath(__FILE__); $i = strlen($tmp) - 1; $j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--; $j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/../main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/../main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

// Only for TakePOS users (the token gives access to the till's hardware).
if (!isModEnabled('takepos') || !$user->hasRight('takepos', 'run')) {
	http_response_code(403);
	header('Content-Type: application/javascript');
	print '/* takeposconnector: access denied */';
	exit;
}

// Define js type
header('Content-Type: application/javascript');
// Important: Following code is to cache this file to avoid page request by browser at each Dolibarr page access.
// You can use CTRL+F5 to refresh your browser cache.
// The URL carries the terminal and a stamp of the configuration (see
// ActionsTakeposconnector::addHtmlHeader()), so caching is safe: another terminal or a saved
// setting gives another URL. "private": the content depends on the session's terminal.
if (empty($dolibarr_nocache)) {
	header('Cache-Control: max-age=3600, private, must-revalidate');
} else {
	header('Cache-Control: no-cache');
}

// Terminal whose settings apply: given explicitly by the page that includes this script
// (?term=N). It used to be guessed from the Referer, which failed in two cases: pay.php runs in
// its own iframe (Referer takepos/pay.php, matched by nothing -> terminal 0), and without any
// Referer (no-referrer policy, proxies) the session terminal was reset to 0 right after being
// read. Either way the per-terminal overrides were ignored (e.g. terminal 2's customer display
// /serial/DISPLAYER receiving nothing, the total going to the common /serial/DISPLAY).
// Fallback on the session for a page cached with the former URL (no ?term=).
$terminaltouse = GETPOSTISSET('term') ? GETPOSTINT('term') : (int) (empty($_SESSION["takeposterminal"]) ? 0 : $_SESSION["takeposterminal"]);

global $conf, $langs;

$langs->loadLangs(array('main', 'takeposconnector@takeposconnector'));

dol_include_once('/takeposconnector/lib/takeposconnector.lib.php');

$ws = 'ws://';
if (takeposconnectorGetConf('DIRECTPRINTWHB_SECURE', $terminaltouse) == 'oui') {
	$ws = 'wss://';
}

// Devices configured for this terminal — drives the status indicators shown in the topnav.
// Requires BOTH a WebSocket URL AND the "route through WHB" checkbox: the URL field alone
// can stay filled in (e.g. left over from a past test) while TAKEPOS_CONNECTOR_TO_WHB_SCALE/
// _CUSTOMER_DISPLAY is off, in which case core falls back to the legacy plain-HTTP
// TAKEPOS_PRINT_SERVER path (see TakeposconnHelpWhbScale/TakeposconnHelpWhbDisplay) and this
// module's WHB WebSocket is never actually used for that device — showing its icon/"connected"
// status then would be misleading (and wastes a WebSocket connection for nothing).
$tpcScaleUrl   = takeposconnectorGetConf('WEIGHINGSCALE_WEBSOCKET_URL', $terminaltouse);
$tpcDisplayUrl = takeposconnectorGetConf('CUSTOMERDISPLAY_WEBSOCKET_URL', $terminaltouse);
$tpcHasScale   = !empty($tpcScaleUrl) && getDolGlobalString('TAKEPOS_CONNECTOR_TO_WHB_SCALE');
$tpcHasDisplay = !empty($tpcDisplayUrl) && getDolGlobalString('TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY');
$tpcHasDrawer  = (getDolGlobalInt('TAKEPOS_ADD_BUTTON_OPEN_DRAWER'.$terminaltouse) > 0);
// Core (htdocs/takepos/invoice.php) generates the CustomerDisplay() JS by raw string
// concatenation of the product label/price, without escaping — gates the client-side
// mitigation below regardless of which branch (WHB websocket vs. legacy print-server
// ajax GET) actually forwards the text. See CLAUDE.md, section afficheur client.
$tpcCustomerDisplayEnabled = getDolGlobalString('TAKEPOS_CUSTOMER_DISPLAY');

?>

// ===============================================
// Indicateurs d'état & reconnexion robuste (TPC)
// Aligné sur la console de simulation du webapp-hardware-bridge :
// reconnexion temporisée, anti-empilement, et état exposé à l'UI.
// ===============================================

// Délai de base avant tentative de reconnexion automatique (ms). Le délai réel croît
// exponentiellement à chaque échec consécutif (back-off) jusqu'à un plafond, pour qu'un
// appareil durablement absent ne sature pas la file d'admission WebSocket de Firefox
// (un seul handshake en cours par hôte) et ne bloque pas la (re)connexion des autres.
var TPC_DELAI_RECONNEXION = 1000;
var TPC_DELAI_RECONNEXION_MAX = 30000;

// Dernier état connu par appareil ('connexion' | 'ouvert' | 'ferme'), pour
// pouvoir réafficher les pastilles dès qu'elles sont injectées dans le DOM
// (les sockets se connectent avant l'injection des icônes).
var tpcEtats = {};

// Timers de reconnexion en attente, indexés par clé d'appareil, pour ne jamais
// lancer deux chaînes de reconnexion en parallèle sur un même socket.
var tpcTimersReconnexion = {};

// Nombre d'échecs consécutifs par appareil, pour calculer le back-off. Remis à zéro
// dès qu'une connexion aboutit (voir tpcMajEtat) ou sur reconnexion manuelle.
var tpcTentatives = {};

// Références des wrappers WebSocket, pour la reconnexion forcée au clic.
var tpcAppareils = {};

// Libellés lisibles des appareils.
var tpcLibelles = {
	scale:   <?php echo json_encode($langs->transnoentitiesnoconv('TPCDeviceScale')); ?>,
	display: <?php echo json_encode($langs->transnoentitiesnoconv('TPCDeviceDisplay')); ?>,
	printer: <?php echo json_encode($langs->transnoentitiesnoconv('TPCDevicePrinter')); ?>,
	drawer:  <?php echo json_encode($langs->transnoentitiesnoconv('TPCDeviceDrawer')); ?>
};

function tpcTexteEtat(etat) {
	return {
		'connexion': <?php echo json_encode($langs->transnoentitiesnoconv('TPCStateConnecting')); ?>,
		'ouvert':    <?php echo json_encode($langs->transnoentitiesnoconv('TPCStateConnected')); ?>,
		'ferme':     <?php echo json_encode($langs->transnoentitiesnoconv('TPCStateDisconnected')); ?>
	}[etat] || etat;
}

// Applique l'état (couleur + infobulle) à la pastille d'un appareil, si présente.
function tpcAppliquerEtat(cle, etat) {
	var dot = document.getElementById('tpc-dot-' + cle);
	if (!dot) {
		return;
	}
	dot.className = 'tpc-dot tpc-dot-' + etat;
	if (dot.parentNode) {
		dot.parentNode.title = (tpcLibelles[cle] || cle) + ' — ' + tpcTexteEtat(etat);
	}
}

// Met à jour l'état d'un appareil. Le tiroir-caisse n'a pas de socket propre :
// il passe par l'imprimante, donc son état recopie celui de 'printer'.
function tpcMajEtat(cle, etat) {
	tpcEtats[cle] = etat;
	if (etat === 'ouvert') {
		tpcTentatives[cle] = 0;
	}
	tpcAppliquerEtat(cle, etat);
	if (cle === 'printer') {
		tpcEtats['drawer'] = etat;
		tpcAppliquerEtat('drawer', etat);
	}
}

// Reprogramme une reconnexion après coupure, sans empiler les chaînes parallèles
// (corrige la double reconnexion onerror+onclose de l'ancienne balance).
function tpcReconnecterAvecDelai(cle, connectFn) {
	if (tpcTimersReconnexion[cle]) {
		return;
	}
	var n = tpcTentatives[cle] || 0;
	tpcTentatives[cle] = n + 1;
	var delai = Math.min(TPC_DELAI_RECONNEXION * Math.pow(2, n), TPC_DELAI_RECONNEXION_MAX);
	console.log('[TPC] reconnexion ' + cle + ' #' + (n + 1) + ' programmée dans ' + delai + ' ms');
	tpcTimersReconnexion[cle] = setTimeout(function () {
		tpcTimersReconnexion[cle] = null;
		connectFn();
	}, delai);
}

// Ferme un socket sans déclencher la reconnexion auto (neutralise les handlers).
function tpcFermerProprement(ws) {
	if (ws !== undefined && ws !== null) {
		ws.onclose = null;
		ws.onerror = null;
		try { ws.close(); } catch (e) {}
	}
}

// Reconnexion immédiate déclenchée par l'utilisateur (clic sur la pastille).
function tpcForcerReconnexion(cle) {
	if (cle === 'drawer') {
		cle = 'printer';
	}
	if (tpcTimersReconnexion[cle]) {
		clearTimeout(tpcTimersReconnexion[cle]);
		tpcTimersReconnexion[cle] = null;
	}
	// Clic utilisateur = on repart d'un back-off neuf (reconnexion immédiate).
	tpcTentatives[cle] = 0;
	var appareil = tpcAppareils[cle];
	if (appareil && typeof appareil.reconnecterMaintenant === 'function') {
		appareil.reconnecterMaintenant();
	}
}

// Ferme proprement tous les sockets matériel avant que la page ne soit déchargée
// (rechargement TakePOS, changement de terminal, fermeture d'onglet). Sans ça, le
// WHB ne détecte les connexions mortes qu'au timeout de ping (~5 s, voir Server.java),
// laissant des abonnés fantômes le temps que la nouvelle page se reconnecte.
function tpcFermerTousLesAppareils() {
	// Annule toute reconnexion programmée pour ne pas relancer un socket pendant l'unload.
	for (var cle in tpcTimersReconnexion) {
		if (tpcTimersReconnexion[cle]) {
			clearTimeout(tpcTimersReconnexion[cle]);
			tpcTimersReconnexion[cle] = null;
		}
	}
	for (var cle2 in tpcAppareils) {
		var appareil = tpcAppareils[cle2];
		if (appareil && typeof appareil.fermer === 'function') {
			appareil.fermer();
		}
	}
}

// 'pagehide' couvre rechargement, navigation et fermeture d'onglet (plus fiable que
// 'beforeunload'). Un socket ouvert rend de toute façon la page inéligible au bfcache,
// donc aucun risque de fermer les sockets d'une page qui serait restaurée.
window.addEventListener('pagehide', tpcFermerTousLesAppareils);

// ===============================================
// WebSocketSerial (defaults to CustomerDisplay)
// ===============================================

function WebSocketSerial(options) {
	var defaults = {
		url: 'ws://localhost:12212/serial/DISPLAY',
		cle: 'display',
		onConnect: function () {
		},
		onDisconnect: function () {
		},
		onMessage: function (message) {
		}
	};

	var settings = Object.assign({}, defaults, options);
	var websocket;
	var buffer = '';

	var onMessage = function (evt) {
		var chr = evt.data;
		settings.onMessage(chr);
	};

	var userOnOpen = null;

	var onConnect = function () {
		tpcMajEtat(settings.cle, 'ouvert');
		settings.onConnect();
		if (typeof userOnOpen === 'function') {
			userOnOpen();
		}
	};

	var onDisconnect = function (evt) {
		tpcMajEtat(settings.cle, 'ferme');
		settings.onDisconnect();
		// Fermeture propre par le WHB car le périphérique est absent (code 4001) : on sonde
		// à cadence de base sans escalade du back-off, pour repasser au vert ~1 s après le
		// rebranchage. Les fermetures anormales (WHB injoignable) gardent le back-off.
		if (evt && evt.code === 4001) {
			tpcTentatives[settings.cle] = 0;
		}
		tpcReconnecterAvecDelai(settings.cle, connect);
	};

	var connect = function () {
		tpcMajEtat(settings.cle, 'connexion');
		websocket = new WebSocket(settings.url);
		websocket.onopen = onConnect;
		websocket.onclose = onDisconnect;
		websocket.onmessage = onMessage;
		websocket.onerror = function (evt) { console.log('WebSocket error (' + settings.cle + '): ', evt); };
	};

	this.readyState = function () {
		return websocket ? websocket.readyState : WebSocket.CLOSED;
	};

	// Enregistre un callback persistant rejoué à chaque (re)connexion, y compris
	// après une reconnexion automatique (l'ancien onOpen écrasait websocket.onopen
	// du socket courant et était perdu au reconnect).
	this.onOpen = function(callback) {
		userOnOpen = callback;
		if (websocket && websocket.readyState === WebSocket.OPEN) {
			callback();
		}
	};

	this.send = function (message) {
		websocket.send(message);
	};

	this.reconnecterMaintenant = function () {
		tpcFermerProprement(websocket);
		connect();
	};

	// Ferme le socket sans relance auto (déchargement de page).
	this.fermer = function () {
		tpcFermerProprement(websocket);
	};

	connect();
}

// Make it available — uniquement si un afficheur est configuré pour ce terminal.
// Instancier une socket vers une URL vide/absente faisait échouer son handshake en
// boucle et, via la sérialisation d'admission WebSocket de Firefox (un seul handshake
// en cours par hôte), bloquait ~60 s la (re)connexion des autres appareils au rechargement.
<?php if ($tpcHasDisplay) { ?>
const webSocketCustomerDisplay = new WebSocketSerial({
	cle: 'display',
	url: <?php echo json_encode(takeposconnectorWhbUrl(takeposconnectorGetConf('CUSTOMERDISPLAY_WEBSOCKET_URL', $terminaltouse), $terminaltouse)); ?>
});
tpcAppareils['display'] = webSocketCustomerDisplay;
<?php } else { ?>
// Pas d'afficheur pour ce terminal : le core (invoice.php CustomerDisplay(), pay.php) appelle
// quand même webSocketCustomerDisplay.send()/onOpen() sans vérifier qu'il existe, dès que
// TAKEPOS_CUSTOMER_DISPLAY et TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY sont activés
// (constantes globales) : sans cet objet inerte, ReferenceError qui casse le JS de la page.
const webSocketCustomerDisplay = {
	send: function () {},
	onOpen: function () {},
	readyState: function () { return WebSocket.CLOSED; },
	isConnected: function () { return false; }
};
<?php } ?>

<?php if ($tpcCustomerDisplayEnabled) { ?>
// ===============================================
// Filet de sécurité — afficheur client : caractères non-ASCII / apostrophes
// ===============================================
// htdocs/takepos/invoice.php (core) construit la fonction JS CustomerDisplay() par simple
// concaténation de $prod->label / price() dans une chaîne '...' SANS dol_escape_js() ni
// translittération. Deux conséquences distinctes, corrigées ici en attendant le correctif
// core (PR upstream, voir CLAUDE.md) :
//   1. Un nom de produit avec un caractère accentué (UTF-8 multi-octets, ex: "é") part tel
//      quel sur le port série de l'afficheur, qui est 1 octet = 1 caractère : le caractère
//      se scinde en glyphes parasites une fois affiché (ex: "Mémoire" -> "M?imoire").
//   2. Un nom de produit avec une apostrophe (ex: "Café l'Arabica") casse la syntaxe du
//      <script> généré — pas seulement l'afficheur : TOUT le bloc JS de ~400 lignes réinjecté
//      à chaque rafraîchissement du ticket (#poslines .load(...)) échoue à s'exécuter.
//
// On intercepte donc la réponse ajax brute d'invoice.php avant que jQuery ne l'insère/exécute
// (.load() déclenche un eval des <script> trouvés), et on assainit les deux littéraux
// var line1='...' / var line2='...' généré par le core.
//
// Fragile par nature (dépend du texte exact généré par invoice.php:1999-2003) : à retirer
// dès que le correctif core est mergé et déployé.

function tpcAssainirTexteAfficheur(texte) {
	// Translittère les caractères accentués (é -> e, ç -> c, ...) puis retire tout ce qui
	// reste de non-ASCII imprimable (ex: "€", emojis) ainsi que les caractères qui casseraient
	// la syntaxe du littéral JS ('"\\).
	return texte
		.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
		.replace(/[^\x20-\x7E]/g, '')
		.replace(/['"\\]/g, '');
}

// Regroupement des lignes (TAKEPOS_GROUP_SAME_PRODUCT) : quand le produit ajouté est déjà dans
// le panier, invoice.php (core) fait un updateline() de la ligne existante et ne passe pas par la
// branche qui remplit $CUSTOMER_DISPLAY_line1/2 : CustomerDisplay() envoie alors deux lignes vides
// et l'afficheur n'affiche pas le produit. On complète les littéraux vides à partir de la tuile du
// produit cliqué (libellé et prix TTC posés par le hook completeJSProductDisplay, au niveau de prix
// du client). À retirer avec le reste du filet quand le core remplira ces lignes dans les deux cas.
function tpcCompleterAfficheurRegroupement(donnees, url) {
	if (url.indexOf('action=addline') === -1 || donnees.indexOf("var line1=''.substring(0,20);") === -1) {
		return donnees;
	}
	var m = /[?&]idproduct=(\d+)/.exec(url);
	if (!m) {
		return donnees;
	}
	var $tuile = $('[id^="prodiv"]').filter(function () {
		return String($(this).data('rowid')) === m[1];
	}).first();
	var libelle = $tuile.data('label');
	var prix = parseFloat($tuile.data('price-ttc'));
	if (!libelle) {
		return donnees; // produit hors tuiles affichées (ex. code-barres) : comportement du core
	}
	return donnees
		.replace("var line1=''.substring(0,20);", "var line1='" + tpcAssainirTexteAfficheur(String(libelle)) + "'.substring(0,20);")
		.replace("var line2=''.substring(0,20);", "var line2='" + (isNaN(prix) ? '' : tpcFormaterNombre(prix, 2)) + "'.substring(0,20);");
}

function tpcAssainirReponseInvoice(donnees, url) {
	donnees = tpcCompleterAfficheurRegroupement(donnees, url || '');
	return donnees
		.replace(/var line1='([\s\S]*?)'\.substring\(0,20\);line1=line1\.padEnd\(20\);/,
			function (m, contenu) {
				return "var line1='" + tpcAssainirTexteAfficheur(contenu) + "'.substring(0,20);line1=line1.padEnd(20);";
			})
		.replace(/var line2='([\s\S]*?)'\.substring\(0,20\);line2=line2\.padEnd\(20\);/,
			function (m, contenu) {
				return "var line2='" + tpcAssainirTexteAfficheur(contenu) + "'.substring(0,20);line2=line2.padEnd(20);";
			});
}

$.ajaxSetup({
	dataFilter: function (donnees, type) {
		if (typeof donnees !== 'string' || !this.url || this.url.indexOf('invoice.php') === -1) {
			return donnees;
		}
		return tpcAssainirReponseInvoice(donnees, this.url);
	}
});
<?php } ?>

// ===============================================
// WebSocketWeigh (default protocol)
// ===============================================

// true pour tracer dans la console chaque poids reçu en flux continu (5 fois par seconde
// environ) et les trames non reconnues.
var TPC_DEBUG_BALANCE = false;

function WebSocketWeigh(options) {
	var defaults = {
		url: 'ws://localhost:12212/serial/WEIGH',
		cle: 'scale',
		// Signe facultatif, éventuellement séparé du nombre (« -0.450kg », « -  0.450kg ») :
		// un poids négatif (plateau taré puis vidé) était lu comme positif.
		weightRegex: new RegExp('(-?)\\s*([0-9]{1,3}\\.[0-9]{3})\\s*kg'),
		stableRegex: new RegExp('^ST.*\\s+'),
		onConnect: function () {
		},
		onDisconnect: function () {
		},
		onUpdate: function (weight, stable) {
		}
	};

	var settings = Object.assign({}, defaults, options);
	var websocket;
	var buffer = '';
	
	var onError = function(evt) {
		// Ne PAS reconnecter ici : un onerror est toujours suivi d'un onclose qui
		// se charge de la reconnexion. Reconnecter aux deux endroits empilait les
		// sockets (croissance exponentielle d'instances orphelines) à chaque coupure.
		console.log("Error (scale): ", evt);
	}

	var onMessage = function (evt) {
		<?php if (takeposconnectorGetConf('WEIGHINGSCALE_PROTOCOL', $terminaltouse) == "diag06") { ?>
			console.log("data: " + evt.data);
			var response = CheckoutDialog06.identifyMessage(evt.data);
			if (response.type == 'ACK' && currentStateClient == ClientStates.SENDING_UNITPRICE_BEFORE_WEIGHING) {
				currentStateClient = ClientStates.ACK_RECEIVED_FOR_UNITPRICE;
				console.log(currentStateClient);
				ENQ();
			}
			if (response.type == 'NAK' && currentStateClient == ClientStates.REQUESTED_WEIGHING_SCALE) {
				// Ask the scale why (record 09, handled below).
				webSocketWeight.send(CheckoutDialog06.formatMessage(CheckoutDialog06.createRecord08()));
			}
			if (response.type == 'RECORD_09' && currentStateClient == ClientStates.REQUESTED_WEIGHING_SCALE) {
				// Poids inchangé depuis la dernière pesée
				if (response.data.statusCode == '21') {
					currentStateClient = ClientStates.WAITING_FOR_COMMAND;
					console.log(currentStateClient);
					tpcLivrerPoids(currentWeight, true);
				} else {
					// Signaler l'erreur à l'utilisateur
					// TODO demander de saisir le poids
					currentErrorCallback(response.data.errorMessage);
				}
			}
			if (response.type == 'RECORD_02' && currentStateClient == ClientStates.REQUESTED_WEIGHING_SCALE) {
				currentWeight = response.data.weight;
				tpcPublierPoids(currentWeight, true);
				currentStateClient = ClientStates.WAITING_FOR_COMMAND;
				console.log(currentStateClient);
				tpcLivrerPoids(currentWeight, false);
			}
			// Checksum request (record 11): only sent by a scale in Dialog 06, whose
			// checksum computation is not implemented. Supported: Dialog 02/04 (chosen
			// on the scale, by its serial speed). Tell the cashier instead of answering
			// with a wrong checksum and leaving the weighing pending.
			if (response.type == 'RECORD_11' && currentStateClient == ClientStates.REQUESTED_WEIGHING_SCALE) {
				currentStateClient = ClientStates.WAITING_FOR_COMMAND;
				console.log(currentStateClient);
				currentErrorCallback(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleDialog06NotSupported')); ?>);
			}

		<?php } else { ?>
		// Le WHB envoie un octet par message (readMultipleBytes = false, par défaut) ou un
		// paquet de plusieurs octets (readMultipleBytes = true) : on accumule et on traite
		// chaque ligne complète, quel que soit le découpage. Une trame peut finir par \r\n.
		if (typeof evt.data !== 'string') {
			return;
		}
		buffer += evt.data;
		var lignes = buffer.split('\n');
		buffer = lignes.pop();
		// Garde-fou si la balance n'envoie jamais de fin de ligne.
		if (buffer.length > 256) {
			buffer = buffer.slice(-256);
		}
		for (var i = 0; i < lignes.length; i++) {
			var ligne = lignes[i];
			var weightOutput = settings.weightRegex.exec(ligne);
			if (weightOutput != null) {
				settings.onUpdate(weightOutput[1] + parseFloat(weightOutput[2]).toFixed(3), settings.stableRegex.test(ligne));
			} else if (TPC_DEBUG_BALANCE) {
				console.log("Balance, trame non reconnue : " + JSON.stringify(ligne));
			}
		}
		<?php } ?>
	};

	var onConnect = function () {
		tpcMajEtat(settings.cle, 'ouvert');
		settings.onConnect();
	};

	var onDisconnect = function (evt) {
		tpcMajEtat(settings.cle, 'ferme');
		settings.onDisconnect();
		// Fermeture propre par le WHB car le périphérique est absent (code 4001) : on sonde
		// à cadence de base sans escalade du back-off, pour repasser au vert ~1 s après le
		// rebranchage. Les fermetures anormales (WHB injoignable) gardent le back-off.
		if (evt && evt.code === 4001) {
			tpcTentatives[settings.cle] = 0;
		}
		tpcReconnecterAvecDelai(settings.cle, connect);
	};

	var connect = function () {
		tpcMajEtat(settings.cle, 'connexion');
		websocket = new WebSocket(settings.url);
		websocket.onopen = onConnect;
		websocket.onclose = onDisconnect;
		websocket.onmessage = onMessage;
		websocket.onerror = onError;
	};

	// On expose le wrapper (et non le socket natif) pour que la référence
	// `webSocketWeight` reste valable après une reconnexion : auparavant elle
	// pointait sur le socket mort après la première coupure et la pesée ne
	// repartait plus (readyState restait CLOSED).
	this.readyState = function () {
		return websocket ? websocket.readyState : WebSocket.CLOSED;
	};

	this.send = function (message) {
		websocket.send(message);
	};

	this.reconnecterMaintenant = function () {
		tpcFermerProprement(websocket);
		connect();
	};

	// Ferme le socket sans relance auto (déchargement de page).
	this.fermer = function () {
		tpcFermerProprement(websocket);
	};

	connect();
}

var globalWeight = null;
// Flux continu : stabilité et date (ms) du dernier poids reçu, pesées en attente d'un poids stable.
var globalWeightStable = false;
var globalWeightTime = 0;
var tpcAttentesPoids = [];

// Pesée en cours (askForWeight) : prix au kg reçu de TakePOS, null hors pesée.
var tpcPeseeCourante = null;

/**
 * Publish the weight read on the scale for other modules (e.g. TakePOSCustomerDisplay shows it on
 * the customer screen, like the original software of POS-scales): CustomEvent 'tpc:weight' on
 * window. detail = {weight, stable, weighing, unitPrice, weightText, unitPriceText, priceText};
 * unitPrice and the *Text amounts are only set during a weighing (askForWeight). Formatting uses
 * the user's decimal separator and currency. Sent at every reading: listeners throttle.
 */
function tpcPublierPoids(poids, stable) {
	var w = parseFloat(poids);
	if (isNaN(w)) {
		return;
	}
	var detail = {
		weight: w,
		stable: !!stable,
		weighing: tpcPeseeCourante !== null,
		unitPrice: null,
		weightText: tpcFormaterNombre(w, 3) + ' kg',
		unitPriceText: '',
		priceText: ''
	};
	if (tpcPeseeCourante && tpcPeseeCourante.unitPrice > 0) {
		var prix = tpcPeseeCourante.unitPrice;
		detail.unitPrice = prix;
		detail.unitPriceText = tpcFormaterNombre(prix, 2) + ' ' + TPC_DEVISE + '/kg';
		if (w > 0) {
			// Même arrondi que la balance et que le prix libre (prix TTC x poids).
			detail.priceText = tpcFormaterNombre(Math.round(Number((prix * w * 100).toFixed(6))) / 100, 2) + ' ' + TPC_DEVISE;
		}
	}
	try {
		window.dispatchEvent(new CustomEvent('tpc:weight', { detail: detail }));
	} catch (e) {
		console.log('tpc:weight', e);
	}
}

function tpcDebutPesee(unitPrice) {
	tpcPeseeCourante = { unitPrice: parseFloat(unitPrice) || 0 };
	if (globalWeight !== null) {
		tpcPublierPoids(globalWeight, globalWeightStable);
	}
}

function tpcFinPesee() {
	tpcPeseeCourante = null;
	if (globalWeight !== null) {
		tpcPublierPoids(globalWeight, globalWeightStable);
	}
}

// Réévalue les pesées en attente (askForWeight, flux continu) ; chacune renvoie true une fois conclue.
function tpcSignalerPoids() {
	tpcAttentesPoids = tpcAttentesPoids.filter(function (verifier) {
		return !verifier();
	});
}

// Déclarée même sans balance configurée : le code diag06 plus bas la teste via
// `webSocketWeight !== undefined`. On ne l'instancie que si une balance est configurée
// pour ce terminal, pour ne pas polluer la file d'admission WebSocket de Firefox.
var webSocketWeight;
<?php if ($tpcHasScale) { ?>
webSocketWeight = new WebSocketWeigh({
	cle: 'scale',
	url: <?php echo json_encode(takeposconnectorWhbUrl(takeposconnectorGetConf('WEIGHINGSCALE_WEBSOCKET_URL', $terminaltouse), $terminaltouse)); ?>,
	onUpdate: function (weight, stable) {
		globalWeight = weight;
		globalWeightStable = stable;
		globalWeightTime = Date.now();
		if (TPC_DEBUG_BALANCE) {
			console.log("onUpdate: " + weight + " is stable: " + stable);
		}
		tpcSignalerPoids();
		tpcPublierPoids(weight, stable);
	},
});
tpcAppareils['scale'] = webSocketWeight;
<?php } ?>

<?php if (takeposconnectorGetConf('WEIGHINGSCALE_PROTOCOL', $terminaltouse) == "diag06") { ?>
/**
 * Etats de l'automate à états finis représentant l'utilisation du protocole diaglog-06 par le client.
 */
var ClientStates = {
	'WAITING_FOR_COMMAND' : "En attente d'une commande",
	'SENDING_UNITPRICE_BEFORE_WEIGHING' : "Envoi du prix unitaire",
	'ACK_RECEIVED_FOR_UNITPRICE' : "Acquittement reçu suite à l'envoi du prix unitaire",
	'REQUESTED_WEIGHING_SCALE' : "Pesée demandée",
};

var currentWeight = 0;
var currentCallback = null;
var currentErrorCallback = null;

function askForWeight(unitPrice, callback, errorCallback) {
	currentStateClient = ClientStates.SENDING_UNITPRICE_BEFORE_WEIGHING;
	tpcDebutPesee(unitPrice);
	currentCallback = function (poids) {
		tpcFinPesee();
		callback(poids);
	};
	// Core's callers (WeighingScale) only log the error to the console: the cashier would
	// see nothing happen. Always show it, then hand it to the caller.
	currentErrorCallback = function (errorMessage) {
		tpcFinPesee();
		tpcAvertir(errorMessage);
		if (typeof errorCallback === 'function') {
			errorCallback(errorMessage);
		}
	};
	console.log(currentStateClient);
	startWeighingSequence(unitPrice);
}

function startWeighingSequence(unitPrice) {
	if (webSocketWeight !== undefined && webSocketWeight.readyState() === WebSocket.OPEN) {
		sendUnitPrice(unitPrice);
	} else {
		// No currentCallback() here: called without weight, core's "Poids" button sends
		// updateqty with number=undefined, i.e. 0, and invoice.php deletes the line.
		currentStateClient = ClientStates.WAITING_FOR_COMMAND;
		currentErrorCallback(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleNotConnected')); ?>);
	}
}

/**
 * Hand the weight read on the scale to the caller, unless it is zero: a zero quantity makes
 * invoice.php delete the selected line ("Poids" button) or add an empty one (product click).
 * Zero happens on an empty plate, or with "weight unchanged" (status 21) after a page reload,
 * when the previous weight is no longer remembered.
 */
function tpcLivrerPoids(poids, inchange) {
	if (!(parseFloat(poids) > 0)) {
		currentErrorCallback(inchange
			? <?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleWeightUnchanged')); ?>
			: <?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleWeightZero')); ?>);
		return;
	}
	currentCallback(poids);
}

function sendUnitPrice(price) {
	webSocketWeight.send(
		String.fromCharCode(0x04, 0x02, 0x30, 0x31, 0x1b) +
		CheckoutDialog06.fromPriceAsStringToDialog06(price) +
		String.fromCharCode(0x1b, 0x03)
	);
}

function ENQ() {
	if (webSocketWeight !== undefined) {
		if (currentStateClient == ClientStates.ACK_RECEIVED_FOR_UNITPRICE) {
			currentStateClient = ClientStates.REQUESTED_WEIGHING_SCALE;
			console.log(currentStateClient);
		}
		webSocketWeight.send(CheckoutDialog06.formatMessage(CheckoutDialog06.createENQ()));
	}
}

<?php } else { ?>
// ===============================================
// Pesée en flux continu (protocole par défaut)
// ===============================================
// La balance émet son poids en permanence, sans dialogue (ex. Dibal CS-1100 W via dibal_bridge :
// « ST,GS,  0.450kg » toutes les 200 ms, ST = stable). On retient le premier poids stable, non
// nul et récent, en laissant à la balance TPC_ATTENTE_POIDS_MS pour se stabiliser.
//
// Même signature que la version Dialog-06 : le core (htdocs/takepos/index.php, WeighingScale())
// appelle askForWeight() dès que la constante GLOBALE WEIGHINGSCALE_PROTOCOL vaut diag06, sans
// regarder le réglage du terminal ; sans cette définition : « askForWeight is not defined ».
var TPC_ATTENTE_POIDS_MS = 5000;
var TPC_POIDS_FRAIS_MS = 1000;

function askForWeight(unitPrice, callback, errorCallback) {
	// Comme pour Dialog-06 : le core ne fait que journaliser l'erreur, on l'affiche toujours.
	var erreur = function (message) {
		tpcFinPesee();
		tpcAvertir(message);
		if (typeof errorCallback === 'function') {
			errorCallback(message);
		}
	};
	tpcDebutPesee(unitPrice);
	if (webSocketWeight === undefined || webSocketWeight.readyState() !== WebSocket.OPEN) {
		erreur(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleNotConnected')); ?>);
		return;
	}
	var debut = Date.now();
	var verifier = function () {
		var frais = (Date.now() - globalWeightTime) < TPC_POIDS_FRAIS_MS;
		// Poids nul refusé : invoice.php supprimerait la ligne (bouton "Poids") ou en ajouterait une vide.
		if (frais && globalWeightStable && parseFloat(globalWeight) > 0) {
			tpcFinPesee();
			callback(globalWeight);
			return true;
		}
		if (Date.now() - debut < TPC_ATTENTE_POIDS_MS) {
			return false;
		}
		if (!frais) {
			erreur(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleNotConnected')); ?>);
		} else if (globalWeightStable && parseFloat(globalWeight) < 0) {
			erreur(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleWeightNegative')); ?>);
		} else if (globalWeightStable) {
			erreur(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleWeightZero')); ?>);
		} else {
			erreur(<?php echo json_encode($langs->transnoentitiesnoconv('TPCScaleWeightNotStable')); ?>);
		}
		return true;
	};
	if (verifier()) {
		return;
	}
	tpcAttentesPoids.push(verifier);
	// Conclut à l'échéance même si le flux s'est tu (balance débranchée, pont arrêté).
	setTimeout(tpcSignalerPoids, TPC_ATTENTE_POIDS_MS + 50);
}

<?php } ?>

// ===============================================
// Produits à prix libre (prix catalogue à 0 €)
// ===============================================
// Un clic sur un produit à 0 € (ex: "Légumes pesés", "Légumes pièce") ouvre une popup qui
// demande le prix au caissier — au kg si le produit est pesé, à la pièce sinon. La ligne est
// ajoutée directement à ce prix (hook completeTakePosAddLine, paramètre tpcprice), après
// pesée si le produit est en kg : la balance reçoit le prix saisi, jamais 0 €/kg. Ensuite,
// le bouton "Poids" re-pèse au prix de la ligne (takeposconnectorScaleProductOfLine()).
//
// Le prix et le libellé de la tuile sont posés par le hook completeJSProductDisplay
// (data price-ttc/label/unit). Les produits avec un prix gardent le comportement core.

function tpcAlerte(message) {
	console.log('takeposconnector: ' + message);
	if (typeof $.jnotify === 'function') {
		$.jnotify(message, 'error', true);
	} else {
		alert(message);
	}
}

// Avertissement qui disparaît tout seul (pesée : plateau vide, poids instable, balance
// absente...) : le caissier corrige et recommence, inutile de lui faire fermer une erreur.
function tpcAvertir(message) {
	console.log('takeposconnector: ' + message);
	if (typeof $.jnotify === 'function') {
		$.jnotify(message, 'warning', false);
	} else {
		alert(message);
	}
}

var TPC_SEP_DECIMAL = <?php echo json_encode($langs->transnoentitiesnoconv('SeparatorDecimal')); ?>;
var TPC_DEVISE = <?php echo json_encode($langs->getCurrencySymbol($conf->currency)); ?>;

function tpcFormaterNombre(nombre, decimales) {
	return nombre.toFixed(decimales).replace('.', TPC_SEP_DECIMAL);
}

<?php if ($tpcCustomerDisplayEnabled) { ?>
/**
 * Même routage que le CustomerDisplay() généré par invoice.php (core), qu'on ne peut pas
 * utiliser ici : il affiche le prix catalogue, 0,00.
 */
function tpcEnvoyerAfficheur(ligne1, ligne2) {
	ligne1 = tpcAssainirTexteAfficheur(ligne1).substring(0, 20).padEnd(20);
	ligne2 = tpcAssainirTexteAfficheur(ligne2).substring(0, 20).padEnd(20);
	<?php if (getDolGlobalString('TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY')) { ?>
	if (typeof webSocketCustomerDisplay !== 'undefined') {
		webSocketCustomerDisplay.send(ligne1);
		webSocketCustomerDisplay.send(ligne2);
	}
	<?php } else { ?>
	$.ajax({
		type: 'GET',
		data: { text: ligne1 + ligne2 },
		url: <?php echo json_encode(getDolGlobalString('TAKEPOS_PRINT_SERVER').'/display/index.php'); ?>,
	});
	<?php } ?>
}
<?php } ?>

function tpcAjouterPrixLibre(idproduit, libelle, pese, prix) {
	var ajouterLigne = function (qte) {
		var invoiceid = $("#invoiceid").val();
		$("#poslines").load("invoice.php?action=addline&token=" + encodeURIComponent(tpcPrixLibre.token) + "&place=" + place + "&idproduct=" + idproduit + "&selectedline=" + selectedline + "&qty=" + qte + "&invoiceid=" + invoiceid + "&tpcprice=" + prix, function () {
			<?php if ($tpcCustomerDisplayEnabled) { ?>
			var ligne2 = tpcFormaterNombre(prix, 2);
			if (qte != 1) {
				// Total calculé comme la balance (prix TTC x poids) : c'est ce que le client lit sur la balance.
				var total = tpcFormaterNombre(Math.round(Number((prix * qte * 100).toFixed(6))) / 100, 2);
				var gauche = tpcFormaterNombre(parseFloat(qte), 3) + ' kg';
				ligne2 = gauche + total.padStart(20 - gauche.length);
			}
			tpcEnvoyerAfficheur(libelle, ligne2);
			<?php } ?>
		});
	};

	<?php if (getDolGlobalString('TAKEPOS_WEIGHING_SCALE') && (takeposconnectorGetConf('WEIGHINGSCALE_PROTOCOL', $terminaltouse) == 'diag06' || $tpcHasScale)) { ?>
	if (pese) {
		// Erreurs (balance déconnectée, poids nul...) affichées par askForWeight() : rien n'est ajouté.
		askForWeight(prix, ajouterLigne);
		return;
	}
	<?php } ?>
	ajouterLigne(1);
}

function tpcDemanderPrixLibre(idproduit, libelle, pese) {
	if (!tpcPrixLibre.droitModifierPrix) {
		tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCFreePriceNoRight')); ?>);
		return;
	}

	var saisie = '';
	var touches = ['7', '8', '9', '4', '5', '6', '1', '2', '3', TPC_SEP_DECIMAL, '0', '←'];
	// Contenu complet dès la construction (libellé, saisie) : colorbox calcule la hauteur de la
	// popup à l'ouverture, un texte ajouté après coup repoussait les boutons hors du cadre.
	var html = '<div class="tpc-prixlibre">'
		+ '<div class="tpc-prixlibre-libelle">' + $('<div>').text(libelle).html() + '</div>'
		+ '<div class="tpc-prixlibre-consigne">' + (pese
			? <?php echo json_encode(dol_escape_htmltag($langs->transnoentitiesnoconv('TPCFreePricePerKg'))); ?>
			: <?php echo json_encode(dol_escape_htmltag($langs->transnoentitiesnoconv('TPCFreePricePerUnit'))); ?>) + '</div>'
		+ '<div class="tpc-prixlibre-saisie">0 ' + TPC_DEVISE + '</div>'
		+ '<div class="tpc-prixlibre-pave">';
	touches.forEach(function (touche) {
		html += '<button type="button" class="tpc-prixlibre-touche" data-touche="' + touche + '">' + touche + '</button>';
	});
	html += '</div><div class="tpc-prixlibre-actions">'
		+ '<button type="button" class="tpc-prixlibre-annuler">' + <?php echo json_encode(dol_escape_htmltag($langs->transnoentitiesnoconv('Cancel'))); ?> + '</button>'
		+ '<button type="button" class="tpc-prixlibre-valider">' + <?php echo json_encode(dol_escape_htmltag($langs->transnoentitiesnoconv('Validate'))); ?> + '</button>'
		+ '</div></div>';

	var afficher = function () {
		$('.tpc-prixlibre-saisie').text((saisie === '' ? '0' : saisie) + ' ' + TPC_DEVISE);
	};
	var taper = function (touche) {
		if (touche === '←') {
			saisie = saisie.slice(0, -1);
		} else if (touche === TPC_SEP_DECIMAL) {
			if (saisie.indexOf(TPC_SEP_DECIMAL) === -1) {
				saisie = (saisie === '' ? '0' : saisie) + TPC_SEP_DECIMAL;
			}
		} else {
			var sep = saisie.indexOf(TPC_SEP_DECIMAL);
			if ((sep !== -1 && saisie.length - sep > 2) || saisie.length >= 8) {
				return;
			}
			saisie = (saisie === '0' ? '' : saisie) + touche;
		}
		afficher();
	};
	var termine = false;
	var fermer = function () {
		// Clavier libéré tout de suite, pas à la fin de la fermeture de colorbox : sinon un
		// second Entrée (ou une douchette code-barres) validerait une deuxième fois.
		termine = true;
		$(document).off('keydown.tpcprixlibre');
		$.colorbox.close();
	};
	var valider = function () {
		if (termine) {
			return;
		}
		var prix = parseFloat(saisie.replace(TPC_SEP_DECIMAL, '.'));
		if (!(prix > 0)) {
			$('.tpc-prixlibre-saisie').addClass('tpc-prixlibre-erreur');
			setTimeout(function () { $('.tpc-prixlibre-saisie').removeClass('tpc-prixlibre-erreur'); }, 400);
			return;
		}
		fermer();
		tpcAjouterPrixLibre(idproduit, libelle, pese, prix);
		if (typeof ClearSearch === 'function') {
			ClearSearch(false);
		}
	};

	if (document.activeElement) {
		// Sinon les chiffres tapés au clavier partiraient aussi dans la recherche produit.
		document.activeElement.blur();
	}
	$.colorbox({
		html: html,
		width: '360px',
		maxWidth: '95%',
		maxHeight: '95%',
		transition: 'none',
		fadeOut: 0,
		onComplete: function () {
			// Les styles TakePOS (boutons, polices) peuvent encore changer la taille : recalcul.
			$.colorbox.resize();
			$('.tpc-prixlibre-touche').on('click', function () { taper($(this).data('touche').toString()); });
			$('.tpc-prixlibre-valider').on('click', valider);
			$('.tpc-prixlibre-annuler').on('click', fermer);
			$(document).on('keydown.tpcprixlibre', function (e) {
				if (/^[0-9]$/.test(e.key)) {
					taper(e.key);
				} else if (e.key === ',' || e.key === '.') {
					taper(TPC_SEP_DECIMAL);
				} else if (e.key === 'Backspace') {
					taper('←');
				} else if (e.key === 'Enter') {
					valider();
				} else {
					return; // Escape: géré par colorbox
				}
				e.preventDefault();
				e.stopPropagation();
			});
		},
		onClosed: function () {
			// Fermeture par Échap ou clic hors de la popup
			termine = true;
			$(document).off('keydown.tpcprixlibre');
		}
	});
}

$(document).ready(function () {
	if (!window.location.pathname.includes('/takepos/index.php') || typeof ClickProduct !== 'function' || typeof tpcPrixLibre === 'undefined' || window.tpcClickProductCore) {
		return;
	}
	// Les tuiles appellent ClickProduct() par son nom (onclick="ClickProduct(n)") :
	// remplacer la globale suffit à intercepter le clic.
	window.tpcClickProductCore = ClickProduct;
	ClickProduct = function (position) {
		var $tuile = $('#prodiv' + position);
		var prix = $tuile.data('price-ttc');
		if ($tuile.data('iscat') == 1 || !$tuile.data('rowid') || prix === undefined || prix === null || prix === '' || parseFloat(prix) !== 0) {
			return window.tpcClickProductCore.apply(this, arguments);
		}
		tpcDemanderPrixLibre($tuile.data('rowid'), String($tuile.data('label') || ''), $tuile.data('unit') == 2);
	};
});


// ===============================================
// WebSocketPrinter
// ===============================================

function WebSocketPrinter(options) {
	var defaults = {
		cle: 'printer',
		onConnect: function () {
		},
		onDisconnect: function () {
		},
		onUpdate: function () {
		},
	};

	var settings = Object.assign({}, defaults, options);
	var websocket;
	var connected = false;

	var onMessage = function (evt) {
		settings.onUpdate(evt.data);
	};

	var onConnect = function () {
		connected = true;
		tpcMajEtat(settings.cle, 'ouvert');
		settings.onConnect();
	};

	var onDisconnect = function (evt) {
		connected = false;
		tpcMajEtat(settings.cle, 'ferme');
		settings.onDisconnect();
		// Cf. WebSocketSerial : fermeture 4001 (périphérique absent) -> sondage à cadence
		// de base sans escalade (utile si l'imprimante passe par un canal série).
		if (evt && evt.code === 4001) {
			tpcTentatives[settings.cle] = 0;
		}
		tpcReconnecterAvecDelai(settings.cle, connect);
	};

	var connect = function () {
		tpcMajEtat(settings.cle, 'connexion');
		websocket = new WebSocket(settings.url);
		websocket.onopen = onConnect;
		websocket.onclose = onDisconnect;
		websocket.onmessage = onMessage;
		websocket.onerror = function (evt) { console.log('WebSocket error (' + settings.cle + '): ', evt); };
	};

	this.reconnecterMaintenant = function () {
		tpcFermerProprement(websocket);
		connect();
	};

	// Ferme le socket sans relance auto (déchargement de page).
	this.fermer = function () {
		tpcFermerProprement(websocket);
	};

	this.submit = function (data) {
		if (Array.isArray(data)) {
			data.forEach(function (element) {
				websocket.send(JSON.stringify(element));
			});
		} else {
			websocket.send(JSON.stringify(data));
		}
	};
	
	// ajax.php renvoie du base64 « URL-safe » sans remplissage (dolreceiptprinter :
	// strtr(base64_encode(), '+/', '-_') puis rtrim '='), qu'atob() refuse
	// (InvalidCharacterError « String contains an invalid character ») dès qu'un
	// '-' ou un '_' apparaît, c.-à-d. selon le contenu du ticket. On revient au
	// base64 standard avant de décoder.
	this.submitRaw = function (b64) {
		var std = String(b64).trim().replace(/-/g, '+').replace(/_/g, '/');
		while (std.length % 4) {
			std += '=';
		}
		var bin = atob(std);
		var bytes = new Uint8Array(bin.length);
		for (var i = 0; i < bin.length; i++) {
			bytes[i] = bin.charCodeAt(i);
		}
		websocket.send(bytes);
	};

	this.isConnected = function () {
		return connected;
	};

	connect();
}

// Guards against this file's device-connection/topnav-injection logic running more than once
// on the same page (e.g. if addHtmlHeader ever emits the <script> tag twice): without it, a
// second run opens a second WebSocket to the printer (leaked, never closed) and duplicates the
// topnav hardware icons.
if (!window.tpcTakeposconnectorLoaded) {
window.tpcTakeposconnectorLoaded = true;

var url = window.location.pathname;
if (url.includes('/takepos/index.php') || url.includes('/compta/facture/card.php')) {

	var printService = new WebSocketPrinter({
		cle: 'printer',
		url: <?php
		$ipaddress = takeposconnectorGetConf('DIRECTPRINTWHB_IPADDRESS', $terminaltouse);
		$port = takeposconnectorGetConf('DIRECTPRINTWHB_PORT', $terminaltouse);
		$servicename = takeposconnectorGetConf('DIRECTPRINTWHB_PRINTER_SERVICE_NAME', $terminaltouse);
		echo json_encode(takeposconnectorWhbUrl($ws.($ipaddress ? $ipaddress : "127.0.0.1").":".($port ? $port : "12212").($servicename ? $servicename : "/printer"), $terminaltouse)); ?>,

		onConnect: function () {
			// L'état est désormais visible via la pastille du topnav (tpcMajEtat).
			console.log('Connected');
		},
		onDisconnect: function () {
			console.log('Disconnected');
		},
		// Result of each print job on /printer: {success, message, id, printerName}.
		// A failure (printer not found, offline...) is shown to the cashier; it used
		// to be visible only in the WHB notifications. /serial/<TYPE> sends none.
		onUpdate: function (message) {
			var resultat = null;
			try {
				resultat = JSON.parse(message);
			} catch (e) {
				return;
			}
			if (resultat && resultat.success === false) {
				tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrintFailed', '')); ?> + (resultat.message || ''));
			}
		},
	});
	tpcAppareils['printer'] = printService;

	// Le whb n'accepte pas le même format sur tous ses canaux :
	// - /serial/<TYPE> : octets ESC/POS bruts (message binaire), relayés tels quels au port série ;
	// - /printer       : JSON {type, raw_content: base64}, imprimé sur l'imprimante système (CUPS,
	//                    spouleur Windows) associée au type dans la config du whb. Un message binaire
	//                    y est refusé.
	var TPC_PRINTER_IS_SERIAL = <?php echo json_encode(strpos($servicename ? $servicename : '/printer', '/serial/') === 0); ?>;
	var TPC_PRINTER_TYPE = <?php $tpcPrinterType = takeposconnectorGetConf('DIRECTPRINTWHB_TPPRINTERID', $terminaltouse); echo json_encode($tpcPrinterType ? $tpcPrinterType : 'INVOICE'); ?>;


	//TAKEPOS Action button
	if (url.includes('/takepos/index.php')) {

		idproduct = "";

		// --- Indicateurs d'état des connexions matériel dans le topnav ---
		$(document).ready(function () {
			var $hote = $('#topnav-left');
			if (!$hote.length) {
				return;
			}

			function tpcIcone(cle, classeFa) {
				return '<span class="tpc-hw" data-cle="' + cle + '" title="' + (tpcLibelles[cle] || cle) + '">' +
					'<span class="' + classeFa + '"></span>' +
					'<span class="tpc-dot tpc-dot-ferme" id="tpc-dot-' + cle + '"></span>' +
					'</span>';
			}

			// On n'affiche que les appareils réellement configurés sur ce terminal.
			var html = '<div class="inline-block valignmiddle tpc-hwstatus">';
			<?php if ($tpcHasScale) { ?>
			html += tpcIcone('scale', 'fa fa-balance-scale');
			<?php } ?>
			<?php if ($tpcHasDisplay) { ?>
			html += tpcIcone('display', 'fa fa-desktop');
			<?php } ?>
			html += tpcIcone('printer', 'fa fa-print');
			<?php if ($tpcHasDrawer) { ?>
			html += tpcIcone('drawer', 'fa fa-cash-register');
			<?php } ?>
			html += '</div>';

			// Inséré juste après le bloc entrepôt s'il existe, sinon en fin de topnav-left.
			var $apres = $('#infowarehouse');
			if ($apres.length) {
				$apres.after(html);
			} else {
				$hote.append(html);
			}

			// Réapplique les états déjà connus (les sockets se connectent avant l'injection).
			for (var cle in tpcEtats) {
				tpcAppliquerEtat(cle, tpcEtats[cle]);
			}

			// Clic sur une pastille = reconnexion immédiate de l'appareil.
			$('.tpc-hwstatus .tpc-hw').on('click', function () {
				tpcForcerReconnexion($(this).data('cle'));
			});
		});

		// Vrai si l'action d'un bouton imprime le ticket de caisse (bouton « Ticket »
		// du menu ou après paiement), quel que soit le mode d'impression du core.
		// Ne correspond pas à l'envoi en cuisine (TakeposPrintingOrder), au ticket
		// cadeau (PrintByBrowser(id, 1)), à l'impression « sans détails » (PrintBox)
		// ni aux autres fonctions dont le nom contient « Print ».
		function tpcEstImpressionTicket(onclick) {
			return /^\s*(PrintByBrowser|PrintByESCPOS|PrintByESCPOSOld|PrintHTMLToSlashPrint|TakeposPrinting|DolibarrTakeposPrinting|TakeposConnector)\(\s*[^,()]*\)\s*;?\s*$/.test(onclick);
		}

		$(document).ready(function() {
			// Selectionne le noeud dont les mutations seront observées
			var targetNode = document.getElementById("poslines");
	
			// Options de l'observateur (quelles sont les mutations à observer)
			var config = { attributes: false, childList: true };
	
			// Fonction callback à éxécuter quand une mutation est observée
			var callback = function (mutationsList) {
				for (var mutation of mutationsList) {
					/*
					if (mutation.type == "childList") {
						console.log("Un noeud enfant a été ajouté ou supprimé.");
					} else if (mutation.type == "attributes") {
						console.log("L'attribut '" + mutation.attributeName + "' a été modifié.");
					}
					*/
					// Substitution des fonctions Javascript pour les boutons d'action
					var buttons = document.querySelectorAll(".actionbutton, .actionbuttondisabled");
					for (var button of buttons) {
						var onclick = button.getAttribute("onclick") || "";
						if (tpcEstImpressionTicket(onclick)) {
							button.setAttribute("onclick", "DirectPrintWHBDolibarrTakeposPrinting(placeid);");
						}
						if (onclick.includes("DolibarrOpenDrawer")) {
							button.setAttribute("onclick", "DirectPrintWHBDolibarrOpenDrawer();");
						}
						<?php if (getDolGlobalString('MAIN_MODULE_TAKEPOSASORDER')) { ?>
						// Activer ou désactiver le bouton SAVE_AS_ORDER
						if (onclick.includes("SaveAsCommand();") || onclick.includes("DirectPayment();")) {
							if ($("#tablelines")[0].tBodies[0].rows[1].childNodes[0].innerHTML.includes("<?php echo dol_escape_js($langs->trans("Empty")); ?>")) {
								button.disabled = true;
								button.classList.remove("actionbutton");
								button.classList.add("actionbuttondisabled");
							} else {
								button.disabled = false;
								button.classList.remove("actionbuttondisabled");
								button.classList.add("actionbutton");
							}
						}
						<?php } ?>
					}
					// Substitution pour le bouton d'impression après paiement. Le core
					// donne le même id "buttonprint" à plusieurs boutons (ticket, « sans
					// détails », ticket cadeau, créer un avoir) : seul celui du ticket
					// est envoyé au WHB, les autres gardent leur action d'origine.
					var buttonsPrint = document.querySelectorAll('[id="buttonprint"]');
					for (var buttonPrint of buttonsPrint) {
						if (tpcEstImpressionTicket(buttonPrint.getAttribute("onclick") || "")) {
							buttonPrint.setAttribute("onclick", "DirectPrintWHBDolibarrTakeposPrinting(placeid);");
							buttonPrint.setAttribute("class", "butAction");
							if (buttonPrint.nextElementSibling) {
								buttonPrint.nextElementSibling.setAttribute("class", "butAction");
							}
						}
					}
				}
			};
	
			// Créé une instance de l'observateur lié à la fonction de callback
			var observer = new MutationObserver(callback);
	
			// Commence à observer le noeud cible pour les mutations précédemment configurées
			observer.observe(targetNode, config);
		});

	}
} // window.tpcTakeposconnectorLoaded guard


	// Envoie un ticket (ou l'ouverture du tiroir) au whb dans le format attendu par le canal configuré.
	// Renvoie false (message déjà affiché) si rien n'a pu être envoyé.
	function tpcEnvoyerImpression(b64) {
		b64 = String(b64 || '').trim();
		if (!b64) {
			tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrintFailed', $langs->transnoentitiesnoconv('TPCPrintEmptyReceipt'))); ?>);
			return false;
		}
		// Not a ticket (URL-safe base64): typically the login page after the session
		// expired (HTTP 200), or a PHP error. The WHB decodes base64 leniently, so on
		// /printer it would print that HTML as garbage. Same check as core PR #42858.
		if (!/^[A-Za-z0-9_-]+$/.test(b64)) {
			console.log('takeposconnector: answer is not a ticket, print canceled');
			alert(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrintNotATicket')); ?>);
			window.location.reload();
			return false;
		}
		if (!printService.isConnected()) {
			tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrinterNotConnected')); ?>);
			return false;
		}
		try {
			if (TPC_PRINTER_IS_SERIAL) {
				printService.submitRaw(b64);
			} else {
				// base64 URL-safe sans remplissage accepté tel quel par le whb (commons-codec).
				printService.submit({"type": TPC_PRINTER_TYPE, "raw_content": b64});
			}
		} catch (e) {
			tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrintFailed', '')); ?> + e.message);
			return false;
		}
		return true;
	}

	// Message d'erreur renvoyé par ajax/ajax.php (texte brut déjà traduit), sinon le statut HTTP.
	function tpcErreurAjax(xhr) {
		var texte = xhr && xhr.responseText && xhr.responseText.length < 500 && xhr.responseText.indexOf('<') < 0 ? xhr.responseText : '';
		tpcAlerte(texte || <?php echo json_encode($langs->transnoentitiesnoconv('TPCPrintFailed', '')); ?> + 'HTTP ' + (xhr ? xhr.status : '?'));
	}

	function DirectPrintWHBDolibarrTakeposPrinting(id) {
		console.log("DolibarrTakeposPrinting Printing invoice ticket " + id)
		// Imprimante absente : inutile de générer le ticket (et d'en compter l'impression).
		if (!printService.isConnected()) {
			tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrinterNotConnected')); ?>);
			return;
		}
		$.ajax({
			type: "GET",
			data: {token: '<?php echo currentToken(); ?>'},
			url: "<?php print dol_buildpath('/takeposconnector', 1) . '/ajax/ajax.php?action=printinvoiceticket&term=' . urlencode($_SESSION["takeposterminal"]) . '&id='; ?>" + id,
			success: function (getdata) {
				if (!tpcEnvoyerImpression(getdata)) {
					return;
				}
				console.log('Call /blockedlog/ajax/block-add on output of receipt.php.');
				$.post('<?php echo DOL_URL_ROOT; ?>/blockedlog/ajax/block-add.php', {
					id: id,
					element: 'facture',
					action: 'DOC_PREVIEW',
					token: '<?php echo currentToken(); ?>'
				   }
				);
			},
			error: tpcErreurAjax
		});
	}

	function DirectPrintWHBDolibarrOpenDrawer() {
		console.log("DolibarrOpenDrawer call ajax url /ajax/ajax.php?action=opendrawer&term=<?php print urlencode($_SESSION["takeposterminal"]); ?>");
		if (!printService.isConnected()) {
			tpcAlerte(<?php echo json_encode($langs->transnoentitiesnoconv('TPCPrinterNotConnected')); ?>);
			return;
		}
		$.ajax({
			type: "GET",
			data: {token: '<?php echo currentToken(); ?>'},
			url: "<?php print dol_buildpath('/takeposconnector', 1) . '/ajax/ajax.php?action=opendrawer&term=' . urlencode($_SESSION["takeposterminal"]); ?>",
			success: function (getdata) {
				tpcEnvoyerImpression(getdata);
			},
			error: tpcErreurAjax
		});
	}

}
