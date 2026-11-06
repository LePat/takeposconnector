<?php
/* Copyright (C) 2022 pat <info@lia-concept.fr>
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
 */

/**
 * \file    takeposconnector/lib/takeposconnector.lib.php
 * \ingroup takeposconnector
 * \brief   Library files with common functions for TakeposConnector
 */

/**
 * Prepare admin pages header: one tab for the common parameters, one per configured
 * terminal (both pointing to setup.php with a different ?scope=N), then About. Same head
 * array whichever page calls it (setup.php or about.php) — only the active tab differs.
 *
 * @return array
 */
function takeposconnectorAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load("takeposconnector@takeposconnector");

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath("/takeposconnector/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("TakeposconnCommonParameters");
	$head[$h][2] = 'scope0';
	$h++;

	$numTerminals = getDolGlobalInt('TAKEPOS_NUM_TERMINALS');
	for ($indexTerminal = 1; $indexTerminal <= $numTerminals; $indexTerminal++) {
		$terminalLabel = $langs->trans('Terminal').' '.$indexTerminal;
		$terminalName = getDolGlobalString('TAKEPOS_TERMINAL_NAME_'.$indexTerminal);
		if ($terminalName !== '') {
			$terminalLabel .= ': '.$terminalName;
		}

		$head[$h][0] = dol_buildpath("/takeposconnector/admin/setup.php", 1).'?scope='.$indexTerminal;
		$head[$h][1] = $terminalLabel;
		$head[$h][2] = 'scope'.$indexTerminal;
		$h++;
	}

	$head[$h][0] = dol_buildpath("/takeposconnector/admin/about.php", 1);
	$head[$h][1] = $langs->trans("About");
	$head[$h][2] = 'about';
	$h++;

	// Show more tabs from modules
	// Entries must be declared in modules descriptor with line
	//$this->tabs = array(
	//	'entity:+tabname:Title:@takeposconnector:/takeposconnector/mypage.php?id=__ID__'
	//); // to add new tab
	//$this->tabs = array(
	//	'entity:-tabname:Title:@takeposconnector:/takeposconnector/mypage.php?id=__ID__'
	//); // to remove a tab
	complete_head_from_modules($conf, $langs, null, $head, $h, 'takeposconnector@takeposconnector');

	complete_head_from_modules($conf, $langs, null, $head, $h, 'takeposconnector@takeposconnector', 'remove');

	return $head;
}

/**
 * Get a terminal-aware configuration value.
 *
 * Each parameter has a common value stored under its bare name (e.g. DIRECTPRINTWHB_PORT)
 * and an optional per-terminal override stored under the suffixed name (e.g. DIRECTPRINTWHB_PORT2).
 * A terminal that has no override (constant absent, empty or -1) inherits the common value.
 *
 * -1 counts as "no override": it's the empty choice of Dolibarr's selectarray(), which the
 * core TakePOS terminal page (takepos/admin/terminal.php) saves into the same constants
 * (e.g. TAKEPOS_TEMPLATE_TO_USE_FOR_INVOICES<n>) when the terminal had no value of its own.
 * Taken as a real value, it pointed the receipt at a template that doesn't exist.
 *
 * @param 	mixed 	$value 		Value of the per-terminal constant (null if absent)
 * @return 	bool 				True if the terminal really overrides the common value
 */
function takeposconnectorIsOverride($value)
{
	return $value !== null && $value !== '' && (string) $value !== '-1';
}

/**
 * Get a terminal-aware configuration value (see takeposconnectorIsOverride()).
 *
 * @param 	string 	$name 		Bare constant name (the common value)
 * @param 	int 	$terminal 	Terminal index (0 = no specific terminal, returns the common value)
 * @return 	string 				The override value if defined, otherwise the common value
 */
function takeposconnectorGetConf($name, $terminal = 0)
{
	global $conf;

	if ($terminal) {
		$override = $name.$terminal;
		if (takeposconnectorIsOverride($conf->global->$override ?? null)) {
			return $conf->global->$override;
		}
	}

	return isset($conf->global->$name) ? $conf->global->$name : '';
}

/**
 * Unit price TTC of an invoice line, before discount: the price actually sold on that line
 * (typed by hand or catalog), not the product's catalog price.
 *
 * subprice_ttc only holds the typed TTC price while the line was last saved in TTC mode
 * (updateqty saves in HT mode and resets it to 0) and doesn't exist before v20, hence
 * the fallback computed from subprice.
 *
 * @param 	FactureLigne 	$line 	Invoice line
 * @return 	float|string 			Unit price TTC (price2num 'MU')
 */
function takeposconnectorLineUnitPriceTtc($line)
{
	if (!empty($line->subprice_ttc) && (float) $line->subprice_ttc != 0) {
		return price2num($line->subprice_ttc, 'MU');
	}
	return price2num((float) $line->subprice * (1 + (float) $line->tva_tx / 100), 'MU');
}

/**
 * Build the product data sent back to TakePOS's WeighingScale() (protocol diag06) for an
 * invoice line: fk_unit tells it whether to weigh, and the price is the unit price per kg
 * sent to the scale before weighing.
 *
 * The price is the one of the LINE, not the catalog one: a generic weighed product
 * (weighed vegetables at 0) gets its price typed by the cashier on the line, then the
 * "Poids" button weighs it. Core reads multiprices_ttc[1] (hardcoded level), so every
 * price field is overwritten with the line price. Discount is left out: the scale shows
 * the gross price, TakePOS applies remise_percent afterwards.
 *
 * Only the fields consumed by the scale JS are returned: the full Product object also
 * carries cost prices, margins, accountancy codes, supplier data, etc.
 *
 * @param 	FactureLigne 	$line 		Invoice line
 * @param 	Product 		$product 	Product of the line
 * @return 	array 						Data for WeighingScale()
 */
function takeposconnectorScaleProductOfLine($line, $product)
{
	$priceTtc = takeposconnectorLineUnitPriceTtc($line);

	$multipricesTtc = array(1 => $priceTtc);
	foreach (array_keys((array) $product->multiprices_ttc) as $level) {
		$multipricesTtc[$level] = $priceTtc;
	}

	return array(
		'id' => $product->id,
		'ref' => $product->ref,
		'label' => $product->label,
		'fk_unit' => $product->fk_unit,
		'price_ttc' => $priceTtc,
		'multiprices_ttc' => $multipricesTtc,
	);
}

/**
 * Build (and add to $formSetup) the item for one parameter of the current scope: a plain
 * common-value field on the "Commun" tab (scope 0), or a terminal override widget (inherit
 * or specific value) on a "Terminal N" tab. Used by admin/setup.php for both the standalone
 * SSL field and every field of every device section.
 *
 * A field marked `'globalonly' => 1` in $def (e.g. the WHB-routing checkboxes, read by core
 * as bare global constants with no per-terminal suffix support) is only ever built on the
 * "Commun" tab: no per-terminal override item is created for it, so it simply doesn't appear
 * on a Terminal N tab (nothing to print — see takeposconnectorSetupPrintItem()'s isset check).
 *
 * @param 	FormSetup 	$formSetup 		The setup form
 * @param 	Translate 	$langs 			Translations
 * @param 	int 		$scope 			Current scope (0 = common, N = terminal N)
 * @param 	string 		$scopeSuffix 	'' for scope 0, else (string) $scope
 * @param 	string 		$base 			Bare constant name
 * @param 	array 		$def 			Field definition (type/placeholder/css/mandatory/help/choices/globalonly)
 * @return 	void
 */
function takeposconnectorSetupBuildItem($formSetup, $langs, $scope, $scopeSuffix, $base, $def)
{
	if ($scope != 0 && !empty($def['globalonly'])) {
		return;
	}

	$key = $base.$scopeSuffix;

	if ($scope == 0) {
		// Common parameters: default value used by every terminal unless overridden.
		$item = $formSetup->newItem($key);
		$item->nameText = $langs->trans($base);
		if (!empty($def['css'])) {
			$item->cssClass = $def['css'];
		}
		if (!empty($def['placeholder'])) {
			$item->fieldAttr['placeholder'] = $def['placeholder'];
		}
		if (!empty($def['mandatory'])) {
			$item->fieldParams['isMandatory'] = 1;
		}
		if (!empty($def['help'])) {
			$item->helpText = $langs->trans($def['help']);
		}
		if ($def['type'] == 'select') {
			$item->setAsSelect($def['choices']);
		} elseif ($def['type'] == 'number') {
			$item->setAsNumber();
		} elseif ($def['type'] == 'yesno') {
			$item->setAsYesNo();
		} elseif ($def['type'] == 'genericpassword') {
			// Masked on display; setAsGenericPassword() (no Dolibarr password rules) may be missing on old versions.
			if (method_exists($item, 'setAsGenericPassword')) {
				$item->setAsGenericPassword();
			} else {
				$item->setAsString();
			}
		}
	} else {
		// Terminal parameters: inherit the common value or define a specific one. The override
		// widget itself (checkbox + input) is NOT built here: this function runs before the
		// Actions section (which saves the POSTed value into $conf->global), so any HTML baked
		// in now would show the pre-save value. It's resolved instead by
		// takeposconnectorSetupPrintItem(), called at print time, i.e. after Actions ran.
		$item = $formSetup->newItem($key);
		$item->nameText = $langs->trans($base);
		$item->setSaveCallBack('takeposconnectorSaveOverrideItem');
	}
}

/**
 * Print one setup line, resolving a per-terminal override widget (if any) right before
 * printing it.
 *
 * Deliberately NOT using FormSetupItem::$fieldInputCallBack for this: that property only
 * exists starting with Dolibarr 24.0 (core commit 758f0a54820) and was silently ignored on
 * older versions the module used to declare as its minimum (no error, the callback is just
 * never invoked) — on those the item then fell through to its default type ('string'), so
 * every per-terminal field (the protocol select included) rendered as a plain text input
 * instead of its real widget, and the "specific value" checkbox never appeared at all.
 *
 * $item->fieldInputOverride (a plain string property, not a callback) has existed since long
 * before Dolibarr 23 and is checked by FormSetupItem::generateInputField() on every version.
 * Setting it here — called from the print loop, so still after the Actions section ran —
 * gets the same "reflect the just-saved value without a second save" behavior across all
 * supported versions.
 *
 * @param 	FormSetup 	$formSetup 	The setup form
 * @param 	int 		$scope 		Current scope (0 = common, N = terminal N)
 * @param 	string 		$key 		Item key, already scope-suffixed
 * @param 	string 		$base 		Bare constant name
 * @param 	array 		$def 		Field definition (type/choices/placeholder/...)
 * @return 	void
 */
function takeposconnectorSetupPrintItem($formSetup, $scope, $key, $base, $def)
{
	if (!isset($formSetup->items[$key])) {
		return;
	}
	$item = $formSetup->items[$key];

	if ($scope != 0) {
		$options = array();
		if (!empty($def['choices'])) {
			$options['choices'] = $def['choices'];
		}
		if (!empty($def['placeholder'])) {
			$options['placeholder'] = $def['placeholder'];
		}
		$item->fieldInputOverride = takeposconnectorTerminalField($key, $base, $def['type'], $options);
	} elseif ($def['type'] == 'genericpassword') {
		// Core password input is required="required" (would make the token mandatory) and has no
		// autocomplete hint (the browser may fill in the Dolibarr login password). Own input in
		// edit mode; the item type still masks the value in view mode.
		global $conf;
		$value = isset($conf->global->$key) ? $conf->global->$key : '';
		$item->fieldInputOverride = '<input type="password" class="flat minwidth200" name="'.$key.'" id="'.$key.'" value="'.dol_escape_htmltag((string) $value).'" autocomplete="new-password">';
	}

	print $formSetup->generateLineOutput($item, true);
}

/**
 * Build the edit-mode HTML for a per-terminal parameter that can either inherit the
 * common value or define a specific one. Renders a "specific value" checkbox followed
 * by the input widget, greyed out (disabled) as long as the terminal inherits the common value.
 *
 * Intended to be assigned to FormSetupItem::$fieldInputOverride.
 *
 * @param 	string 	$key 		Terminal constant name (e.g. DIRECTPRINTWHB_PORT2)
 * @param 	string 	$commonKey 	Common constant name (e.g. DIRECTPRINTWHB_PORT)
 * @param 	string 	$type 		Widget type: 'text', 'number' or 'select'
 * @param 	array 	$options 	Optional 'choices' (array for select) and 'placeholder'
 * @return 	string 				HTML for the value cell
 */
function takeposconnectorTerminalField($key, $commonKey, $type = 'text', $options = array())
{
	global $conf, $langs;

	$hasOverride = takeposconnectorIsOverride($conf->global->$key ?? null);
	$commonVal = isset($conf->global->$commonKey) ? $conf->global->$commonKey : '';
	$value = $hasOverride ? $conf->global->$key : $commonVal;
	$disabled = $hasOverride ? '' : ' disabled';
	$fieldId = 'setup-'.$key;

	$overrideTitle = dol_escape_htmltag($langs->trans('TakeposconnSpecificValue'));
	$out = '<input type="checkbox" class="takeposconn-override-cb valignmiddle" name="'.$key.'_override" value="1" data-target="'.$fieldId.'" title="'.$overrideTitle.'"'.($hasOverride ? ' checked' : '').'> ';
	$out .= img_picto($langs->trans('TakeposconnSpecificValue'), 'help', '', false, 0, 0, '', 'paddingright').' ';

	$cssClass = 'flat minwidth200';
	if ($type == 'select') {
		$out .= '<select class="'.$cssClass.'" name="'.$key.'" id="'.$fieldId.'"'.$disabled.'>';
		foreach ($options['choices'] as $optkey => $optlabel) {
			$out .= '<option value="'.dol_escape_htmltag((string) $optkey).'"'.((string) $optkey === (string) $value ? ' selected' : '').'>'.dol_escape_htmltag($optlabel).'</option>';
		}
		$out .= '</select>';
	} else {
		$inputType = ($type == 'number') ? 'number' : (($type == 'genericpassword') ? 'password' : 'text');
		$placeholder = empty($options['placeholder']) ? '' : ' placeholder="'.dol_escape_htmltag($options['placeholder']).'"';
		// new-password: keeps the browser from filling in the Dolibarr login password here.
		$autocomplete = ($type == 'genericpassword') ? ' autocomplete="new-password"' : '';
		$out .= '<input type="'.$inputType.'" class="'.$cssClass.'" name="'.$key.'" id="'.$fieldId.'" value="'.dol_escape_htmltag((string) $value).'"'.$placeholder.$autocomplete.$disabled.'>';
	}

	return $out;
}

/**
 * Shared JavaScript that enables/disables the per-terminal input when its
 * "specific value" checkbox is toggled. Print once, after the setup form.
 *
 * @return 	string 	The <script> block
 */
function takeposconnectorOverrideJs()
{
	return '<script>
	jQuery(document).ready(function() {
		jQuery(".takeposconn-override-cb").on("change", function() {
			var field = jQuery("#" + jQuery(this).data("target"));
			if (jQuery(this).is(":checked")) {
				field.prop("disabled", false).focus();
			} else {
				field.prop("disabled", true);
			}
		});
	});
	</script>';
}

/**
 * FormSetup save callback for a per-terminal override item. Stores the value as a
 * specific override when the "specific value" checkbox is ticked (and not empty),
 * otherwise deletes the constant so the terminal inherits the common value.
 *
 * @param 	FormSetupItem 	$item 	The setup item being saved
 * @return 	int 					1 if OK, -1 if KO
 */
function takeposconnectorSaveOverrideItem($item)
{
	global $db, $conf;

	$key = $item->confKey;
	$override = GETPOST($key.'_override', 'int');
	$value = GETPOST($key, 'alphanohtml');

	if ($override && takeposconnectorIsOverride($value)) {
		$res = dolibarr_set_const($db, $key, $value, 'chaine', 0, '', $conf->entity);
	} else {
		$res = dolibarr_del_const($db, $key, $conf->entity);
	}

	return ($res < 0) ? -1 : 1;
}

/**
 * CSS for the setup page: keeps the title/field column widths consistent across every table
 * (one per device section, see admin/setup.php). No JS needed: switching scope (common
 * parameters / terminal N) is a real Dolibarr tab built by takeposconnectorAdminPrepareHead(),
 * not a client-side toggle — each scope is its own page load.
 *
 * @return 	string 	The <style> block
 */
function takeposconnectorSetupStyle()
{
	return <<<'HTML'
<style>
.takeposconn-setup table.noborder { margin-top:0; }
.takeposconn-setup .col-setup-title { width:400px; max-width:400px; }
.takeposconn-setup input[type="text"],
.takeposconn-setup input[type="number"],
.takeposconn-setup select { width:400px; min-width:0; max-width:100%; box-sizing:border-box; }
</style>
HTML;
}

/**
 * "Check with the WHB" panel of the setup page: from the browser (like the till will), asks the
 * Webapp-Hardware-Bridge(s) for their version, config and serial ports, and tells for each device
 * whether the configured WebSocket channel really exists there. Catches the classic mistakes that
 * leave a device silently dead: wrong channel name (e.g. the former default /print/INVOICE), type
 * missing in the WHB, mapping without a port/printer, device unplugged, WHB not running.
 *
 * Uses the HTTP API of the WHB (/system/version.json, /config.json, /system/serials.json), which
 * allows any origin (CORS), with the effective values of the given scope (terminal, or common).
 *
 * @param	Translate	$langs	Translations
 * @param	int			$scope	0 = common parameters, N = terminal N
 * @return	string				HTML + JS
 */
function takeposconnectorWhbCheckHtml($langs, $scope)
{
	$secure = (takeposconnectorGetConf('DIRECTPRINTWHB_SECURE', $scope) == 'oui');
	$host = takeposconnectorGetConf('DIRECTPRINTWHB_IPADDRESS', $scope);
	$port = takeposconnectorGetConf('DIRECTPRINTWHB_PORT', $scope);
	$service = takeposconnectorGetConf('DIRECTPRINTWHB_PRINTER_SERVICE_NAME', $scope);
	$type = takeposconnectorGetConf('DIRECTPRINTWHB_TPPRINTERID', $scope);

	$params = array(
		// Same defaults as js/takeposconnector.js.php.
		'printerUrl' => ($secure ? 'wss://' : 'ws://').($host ? $host : '127.0.0.1').':'.($port ? $port : '12212').($service ? $service : '/printer'),
		'printerType' => $type ? $type : 'INVOICE',
		// Sent as "Authorization: Bearer" to the WHB HTTP API (allowed by its CORS preflight).
		'token' => takeposconnectorGetConf('DIRECTPRINTWHB_TOKEN', $scope),
		'scaleUrl' => takeposconnectorGetConf('WEIGHINGSCALE_WEBSOCKET_URL', $scope),
		'displayUrl' => takeposconnectorGetConf('CUSTOMERDISPLAY_WEBSOCKET_URL', $scope),
		// Device configured here but never used, because of a switch elsewhere (all global
		// constants, read as is by the core): shown under the device's channel check.
		'notes' => array('scale' => array(), 'display' => array()),
	);
	$coreSwitches = array(
		// [device, constant, label of the switch (core TakePOS setup, "Receipt" tab, or this page)]
		array('scale', 'TAKEPOS_WEIGHING_SCALE', 'TakeposconnWhbCheckCoreScaleOff'),
		array('scale', 'TAKEPOS_CONNECTOR_TO_WHB_SCALE', 'TakeposconnWhbCheckWhbScaleOff'),
		array('display', 'TAKEPOS_CUSTOMER_DISPLAY', 'TakeposconnWhbCheckCoreDisplayOff'),
		array('display', 'TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY', 'TakeposconnWhbCheckWhbDisplayOff'),
	);
	foreach ($coreSwitches as $sw) {
		$url = $params[$sw[0] == 'scale' ? 'scaleUrl' : 'displayUrl'];
		if (!empty($url) && !getDolGlobalString($sw[1])) {
			$params['notes'][$sw[0]][] = $langs->transnoentitiesnoconv($sw[2]);
		}
	}
	$keys = array('Reachable', 'Unreachable', 'NotConfigured', 'PrinterMapped', 'PrinterDefault', 'PrinterNoMapping',
		'PrinterDisabled', 'SerialOk', 'SerialNoPort', 'SerialPortAbsent', 'SerialMissing', 'SerialDisabled',
		'TestChannel', 'UnknownChannel', 'Running', 'AuthRequired', 'TokenRejected', 'OriginNotAllowed');
	$msg = array();
	foreach ($keys as $k) {
		$msg[$k] = $langs->transnoentitiesnoconv('TakeposconnWhbCheck'.$k);
	}
	$msg['scale'] = $langs->transnoentitiesnoconv('TakeposconnSectionScale');
	$msg['display'] = $langs->transnoentitiesnoconv('TakeposconnSectionDisplay');
	$msg['printer'] = $langs->transnoentitiesnoconv('TakeposconnSectionPrinter');

	$out = load_fiche_titre($langs->trans('TakeposconnWhbCheckTitle'), '', '');
	$out .= '<div class="opacitymedium">'.dol_escape_htmltag($langs->trans('TakeposconnWhbCheckIntro')).'</div><br>';
	$out .= '<button type="button" class="button smallpaddingimp" id="tpcWhbCheckButton">'.dol_escape_htmltag($langs->trans('TakeposconnWhbCheckButton')).'</button>';
	$out .= '<div id="tpcWhbCheckResult" class="margintoponly"></div>';
	$out .= '<script>
(function () {
	var P = '.json_encode($params).';
	var M = '.json_encode($msg).';
	function fmt(s) { var a = Array.prototype.slice.call(arguments, 1); return s.replace(/%s/g, function () { return a.length ? a.shift() : ""; }); }
	function esc(s) { return $("<div>").text(s).html(); }
	// ws(s)://host:port/path -> {base: "http(s)://host:port", path: "/path"}
	function parse(url) {
		var m = /^(wss?):\/\/([^\/?#]+)([^?#]*)/i.exec(String(url || "").trim());
		return m ? {base: (m[1].toLowerCase() === "wss" ? "https://" : "http://") + m[2], path: m[3] || "/"} : null;
	}
	var cache = {};
	function whb(base) {
		if (!cache[base]) {
			var opts = {cache: "no-store"};
			if (P.token) { opts.headers = {"Authorization": "Bearer " + P.token}; }
			var get = function (p) { return fetch(base + p, opts).then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); }); };
			cache[base] = Promise.all([get("/system/version.json"), get("/config.json"), get("/system/serials.json")])
				.then(function (r) { return {version: r[0], config: r[1], ports: r[2].map(function (p) { return p.name; })}; });
		}
		return cache[base];
	}
	function serial(w, channel, kind) {
		var t = channel.substring("/serial/".length);
		var s = w.config.serial || {};
		if (!s.enabled) { return ["error", M.SerialDisabled]; }
		var m = (s.mappings || []).filter(function (x) { return x.type === t; })[0];
		if (!m) { return ["error", fmt(M.SerialMissing, channel, t)]; }
		if (!m.name) { return ["warning", fmt(M.SerialNoPort, channel)]; }
		if (w.ports.indexOf(m.name) < 0) { return ["warning", fmt(M.SerialPortAbsent, channel, m.name)]; }
		return ["ok", fmt(M.SerialOk, channel, m.name)];
	}
	function check(kind, url) {
		var u = parse(url);
		if (!u) { return Promise.resolve([kind, "info", M.NotConfigured]); }
		return whb(u.base).then(function (w) {
			var r;
			if (u.path.indexOf("/serial/") === 0) {
				r = serial(w, u.path, kind);
			} else if (kind === "printer" && u.path === "/printer") {
				var pr = w.config.printer || {};
				var m = (pr.mappings || []).filter(function (x) { return x.type === P.printerType; })[0];
				if (!pr.enabled) { r = ["error", M.PrinterDisabled]; }
				else if (m && m.name) { r = ["ok", fmt(M.PrinterMapped, P.printerType, m.name)]; }
				else if (pr.fallbackToDefault) { r = ["warning", fmt(M.PrinterDefault, P.printerType)]; }
				else { r = ["error", fmt(M.PrinterNoMapping, P.printerType, P.printerType)]; }
			} else if (["/posprinter", "/takepos", "/balance", "/console"].indexOf(u.path) >= 0) {
				r = ["info", fmt(M.TestChannel, u.path)];
			} else {
				r = ["error", fmt(M.UnknownChannel, u.path)];
			}
			return [kind, r[0], r[1], fmt(M.Reachable, w.version.version, u.base)];
		}, function (e) {
			// Réponse HTTP du whb (il est donc lancé) : 401 = authentification activée,
			// 403 = origine de ce Dolibarr absente de server.allowedOrigins. Sinon : injoignable.
			if (e && e.message === "401") { return [kind, P.token ? "error" : "warning", fmt(P.token ? M.TokenRejected : M.AuthRequired, u.base)]; }
			if (e && e.message === "403") { return [kind, "error", fmt(M.OriginNotAllowed, u.base, window.location.origin)]; }
			return [kind, "error", fmt(M.Unreachable, u.base, u.base)];
		});
	}
	var picto = {ok: "fa-check-circle font-status4", warning: "fa-exclamation-triangle font-status1", error: "fa-times-circle font-status8", info: "fa-info-circle opacitymedium"};
	$("#tpcWhbCheckButton").on("click", function () {
		var $res = $("#tpcWhbCheckResult").html("<span class=\"opacitymedium\">" + esc(M.Running) + "</span>");
		cache = {};
		Promise.all([check("printer", P.printerUrl), check("scale", P.scaleUrl), check("display", P.displayUrl)]).then(function (rows) {
			var seen = {}, html = "<table class=\"noborder centpercent\">";
			rows.forEach(function (r) {
				html += "<tr class=\"oddeven\"><td class=\"titlefield\">" + esc(M[r[0]]) + "</td><td><span class=\"fa " + picto[r[1]] + " paddingright\"></span>" + esc(r[2]);
				(P.notes[r[0]] || []).forEach(function (n) {
					html += "<br><span class=\"fa " + picto.warning + " paddingright\"></span>" + esc(n);
				});
				html += "</td></tr>";
				if (r[3]) { seen[r[3]] = true; }
			});
			html += "</table>";
			Object.keys(seen).forEach(function (s) { html = "<div class=\"marginbottomonly\"><span class=\"fa " + picto.ok + " paddingright\"></span>" + esc(s) + "</div>" + html; });
			$res.html(html);
		});
	});
})();
</script>';
	return $out;
}

/**
 * Stamp of everything js/takeposconnector.js.php depends on, used as a cache-busting URL
 * parameter: module version, file date, and the constants it reads (module settings, common and
 * per terminal, plus the TakePOS/product core options it tests).
 *
 * @return string	Short hash
 */
function takeposconnectorJsStamp()
{
	global $conf;

	$values = array(@filemtime(dol_buildpath('/takeposconnector/js/takeposconnector.js.php')));
	$prefixes = '/^(DIRECTPRINTWHB_|WEIGHINGSCALE_|CUSTOMERDISPLAY_|TAKEPOS_|RECEIPT_PRINTER_|PRODUCT_USE_UNITS|MAIN_MODULE_TAKEPOS)/';
	foreach ((array) $conf->global as $name => $value) {
		if (preg_match($prefixes, $name) && is_scalar($value)) {
			$values[$name] = $value;
		}
	}
	ksort($values);

	return substr(md5(serialize($values)), 0, 10);
}

/**
 * WebSocket URL of a WHB channel with the WHB authentication token of the terminal appended
 * (?token=..., as expected by the WHB when its authentication is enabled), unless the URL
 * already carries one (typed by hand in a scale/display URL before this setting existed).
 *
 * @param	string	$url		ws(s)://host:port/channel
 * @param	int		$terminal	Terminal (0 = common value)
 * @return	string				URL to open
 */
function takeposconnectorWhbUrl($url, $terminal = 0)
{
	$token = takeposconnectorGetConf('DIRECTPRINTWHB_TOKEN', $terminal);
	if ($url === '' || $token === '' || preg_match('/[?&]token=/', $url)) {
		return $url;
	}
	return $url.(strpos($url, '?') === false ? '?' : '&').'token='.rawurlencode($token);
}

/**
 * Warning shown on the setup page when hook contexts declared by the module descriptor
 * are not registered in the database (MAIN_MODULE_TAKEPOSCONNECTOR_HOOKS). Dolibarr only
 * writes them when the module is activated: a module updated (or copied) without being
 * reactivated keeps the old list, and its hook class is silently never called there.
 *
 * @param	DoliDB		$db		Database handler
 * @param	Translate	$langs	Output language
 * @return	string				HTML warning, or '' when everything is registered
 */
function takeposconnectorHooksWarning($db, $langs)
{
	global $conf;

	require_once dol_buildpath('/takeposconnector/core/modules/modTakeposConnector.class.php');
	$descriptor = new modTakeposConnector($db);
	$declared = (array) ($descriptor->module_parts['hooks']['data'] ?? array());
	$registered = (array) ($conf->modules_parts['hooks']['takeposconnector'] ?? array());
	$missing = array_diff($declared, $registered);
	if (empty($missing)) {
		return '';
	}
	return info_admin($langs->trans('ModuleHooksNotRegistered', implode(', ', $missing)), 0, 0, 'warning');
}
