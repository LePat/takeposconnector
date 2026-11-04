<?php
/* Copyright (C) 2023		Laurent Destailleur			<eldy@users.sourceforge.net>
 * Copyright (C) 2025		pat <info@lia-concept.fr>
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
 * \file    takeposconnector/class/actions_takeposconnector.class.php
 * \ingroup takeposconnector
 * \brief   Hook overload: injects the module's JS/CSS into the TakePOS frontend
 *          (addHtmlHeader) and exposes fk_unit/price on rendered product tiles
 *          so TakePOS can auto-trigger the weighing scale (completeJSProductDisplay),
 *          and applies the price typed in the free-price popup (doActions,
 *          completeTakePosAddLine).
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

/**
 * Class ActionsTakeposConnector
 */
class ActionsTakeposConnector extends CommonHookActions
{
	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/**
	 * Constructor
	 *
	 *  @param	DoliDB	$db      Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Inject the module's JS/CSS into the TakePOS frontend page header.
	 *
	 * @param  array          $parameters   Hook parameters
	 * @param  CommonObject   $object       Hooked object
	 * @param  string         $action       Current action
	 * @param  HookManager    $hookmanager  Hook manager
	 * @return void
	 */
	public function addHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		// 'takeposfrontend' = index.php (page principale). 'takepospay' = pay.php, qui
		// s'ouvre dans sa PROPRE iframe ($.colorbox({..., iframe:"true"}) dans
		// index.php:701) : ce n'est pas le même document/scope JS que index.php, donc
		// webSocketCustomerDisplay/webSocketWeight (déclarés par ce script, référencés
		// directement par pay.php core) doivent y être redéclarés. invoice.php, lui, est
		// injecté en ajax dans le DOM d'index.php (#poslines.load(...)) : il partage déjà
		// son scope JS et n'a pas besoin de sa propre inclusion.
		if (in_array($parameters['currentcontext'], array('takeposfrontend', 'takepospay'))) {
			// Terminal passed explicitly (no more guessing from the Referer, wrong in pay.php's
			// iframe), plus a stamp of the configuration: the browser cache (1 h) is per terminal
			// and a saved setting is picked up at the next page load, without Ctrl+F5.
			dol_include_once('/takeposconnector/lib/takeposconnector.lib.php');
			$term = empty($_SESSION['takeposterminal']) ? 0 : (int) $_SESSION['takeposterminal'];
			$this->resprints = '<script src="' . DOL_URL_ROOT . '/custom/takeposconnector/js/takeposconnector.js.php?term=' . $term . '&v=' . takeposconnectorJsStamp() . '"></script>' . PHP_EOL;
			$this->resprints .= '<script src="' . DOL_URL_ROOT . '/custom/takeposconnector/js/dialog06-protocol.js"></script>' . PHP_EOL;
			$this->resprints .= '<link rel="stylesheet" type="text/css" href="' . DOL_URL_ROOT . '/custom/takeposconnector/css/takeposconnector.css">' . PHP_EOL;
			if ($parameters['currentcontext'] == 'takeposfrontend') {
				// Session-bound values for the free-price popup: takeposconnector.js.php is
				// browser-cached for an hour, so it can't carry the CSRF token nor the user's rights.
				global $user;
				$this->resprints .= '<script>var tpcPrixLibre = '.json_encode(array(
					'token' => currentToken(),
					'droitModifierPrix' => (bool) $user->hasRight('takepos', 'editlines'),
				)).';</script>'.PHP_EOL;
			}
		}
	}

	/**
	 * Free-price popup: a product added with a typed price must get its own line, even when
	 * TAKEPOS_GROUP_SAME_PRODUCT would merge it into an existing line of the same product
	 * (two weighed vegetables at different prices). Runtime-only override, nothing is saved.
	 *
	 * @param  array          $parameters   Hook parameters
	 * @param  CommonObject   $object       Hooked object
	 * @param  string         $action       Current action
	 * @param  HookManager    $hookmanager  Hook manager
	 * @return int                          0
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		if (in_array('takeposinvoice', explode(':', $parameters['context'])) && $action == 'addline' && GETPOST('tpcprice', 'alpha') !== '') {
			$conf->global->TAKEPOS_GROUP_SAME_PRODUCT = '';
		}
		return 0;
	}

	/**
	 * Free-price popup: apply the price typed by the cashier to the line TakePOS is about to
	 * add (invoice.php, action addline, parameter tpcprice), instead of the catalog price (0).
	 * Same rules as TakePOS's own "Price" button: right takepos/editlines and minimum price.
	 * The typed price is always TTC: it's the price per kg sent to the scale and shown to the
	 * customer, whatever TAKEPOS_CHANGE_PRICE_HT says.
	 *
	 * @param  array          $parameters   Hook parameters ('prod', 'line')
	 * @param  CommonObject   $object       Invoice
	 * @param  string         $action       Current action
	 * @param  HookManager    $hookmanager  Hook manager
	 * @return int                          0 = add the line (with ->results), 1 = don't add it
	 */
	public function completeTakePosAddLine($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->results = array();
		$typedPrice = GETPOST('tpcprice', 'alpha');
		if ($typedPrice === '') {
			return 0;
		}

		$langs->load('takeposconnector@takeposconnector');
		$priceTtc = (float) price2num($typedPrice, 'MU');
		if (!$user->hasRight('takepos', 'editlines')) {
			dol_htmloutput_errors($langs->trans('NotEnoughPermissions', 'TakePos'), [], 1);
			return 1;
		}
		if ($priceTtc <= 0) {
			dol_htmloutput_errors($langs->trans('TPCFreePriceInvalid'), [], 1);
			return 1;
		}

		$line = $parameters['line'];
		$vatRate = (float) preg_replace('/\s*\(.*\)$/', '', (string) $line['tva_tx']);
		$priceHt = (float) price2num($priceTtc / (1 + $vatRate / 100), 'MU');

		$prod = $parameters['prod'];
		if (!empty($prod->price_min) && $priceHt < (float) $prod->price_min) {
			$langs->load('products');
			dol_htmloutput_errors($langs->trans('CantBeLessThanMinPrice', price(price2num($prod->price_min, 'MU'))), [], 1);
			return 1;
		}

		$line['price'] = $priceHt;
		$line['price_ttc'] = $priceTtc;
		// HookManager hands ->results (not ->resArray) back to invoice.php as $hookmanager->resArray
		$this->results = $line;
		return 0;
	}

	/**
	 * Expose the product unit on rendered product tiles, so TakePOS can determine
	 * whether the product must be weighed.
	 *
	 * @param  array          $parameters   Hook parameters
	 * @param  CommonObject   $object       Hooked object
	 * @param  string         $action       Current action
	 * @param  HookManager    $hookmanager  Hook manager
	 * @return void
	 */
	public function completeJSProductDisplay($parameters, &$object, &$action, $hookmanager)
	{
		if ($parameters['caller'] == 'search2') {
			// Search results reuse the same #prodivN tiles: overwrite what a previous category
			// display left there, so the free-price popup reads this product's price. The
			// search endpoint returns no fk_unit: a stale "kg" would weigh the wrong product.
			$this->resprints = '
				$("#prodiv"+i).data("unit", data[i][\'fk_unit\']);
				$("#prodiv"+i).data("price-ttc", data[i][\'price_ttc\']);
				$("#prodiv"+i).data("label", data[i][\'label\']);
			';
		}
		if ($parameters['caller'] == 'loadProducts') {
			$term = empty($_SESSION['takeposterminal']) ? 1 : $_SESSION['takeposterminal'];
			$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY' . $term);

			$priceLevel = 0;
			if ($socid > 0) {
				global $db;
				$customer = new Societe($db);
				if ($customer->fetch($socid) > 0) {
					$priceLevel = $customer->price_level;
				}
			}

			if ($priceLevel) {
				$this->resprints = '
					$("#prodiv"+ishow).data("unit", data[idata][\'fk_unit\']);
					$("#prodiv"+ishow).data("price-ttc", data[idata][\'multiprices_ttc\'][' . $customer->price_level . ']);
					$("#prodiv"+ishow).data("label", data[idata][\'label\']);
				';
			} else {
				$this->resprints = '
					$("#prodiv"+ishow).data("unit", data[idata][\'fk_unit\']);
					$("#prodiv"+ishow).data("price-ttc", data[idata][\'price_ttc\']);
					$("#prodiv"+ishow).data("label", data[idata][\'label\']);
				';
			}
		}
	}
}
