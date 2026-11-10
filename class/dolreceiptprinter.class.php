<?php
/* Copyright (C) 2015-2021  Frédéric France     <frederic.france@netlogic.fr>
 * Copyright (C) 2020       Andreu Bisquerra    <jove@bisquerra.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 *  \file           htdocs/core/class/dolreceiptprinter.class.php
 *  \brief          Print receipt ticket on various ESC/POS printer
 */

/*
 * Tags for ticket template
 *
 * {dol_align_left}                                 Left align text
 * {dol_align_center}                               Center text
 * {dol_align_right}                                Right align text
 * {dol_use_font_a}                                 Use font A of printer
 * {dol_use_font_b}                                 Use font B of printer
 * {dol_use_font_c}                                 Use font C of printer
 * {dol_bold}                                       Text Bold
 * {dol_bold_disabled}                              Disable Text Bold
 * {dol_double_height}                              Text double height
 * {dol_double_width}                               Text double width
 * {dol_default_height_width}                       Text default height and width
 * {dol_underline}                                  Underline text
 * {dol_underline_disabled}                         Disable underline text
 * {dol_cut_paper_full}                             Cut ticket completely
 * {dol_cut_paper_partial}                          Cut ticket partially
 * {dol_open_drawer}                                Open cash drawer
 * {dol_beep}                                       Activate buzzer
 * {separator}										Write a line
 * {dol_print_barcode}                              Print barcode
 * {dol_print_logo}                                 Print logo stored on printer. Example : <print_logo>32|32
 * {dol_print_logo_old}                             Print logo stored on printer. Must be followed by logo code. For old printers.
 * {dol_value_object_status}						Print state of object (Temporary, original (no text), Duplicata with number)
 * {dol_print_object_lines}                         Print object lines
 * {dol_print_object_tax}                           Print object total tax
 * {dol_print_object_local_tax}                     Print object local tax
 * {dol_print_object_total}                         Print object total
 * {dol_print_object_total_ht}                      Print object total HT
 * {dol_print_object_total_vat}                     Print object total VAT
 * {dol_print_object_total_ttc}                     Print object total TTC
 * {dol_print_order_lines}                          Print order lines for Printer
 * {dol_print_object_lines_with_notes}              Print object lines with notes
 * {dol_print_payment}                              Print payment method
 *
 * Code which can be placed everywhere
 * <dol_value_date>                                 Replaced by date AAAA-MM-DD
 * <dol_value_date_time>                            Replaced by date and time AAAA-MM-DD HH:MM:SS
 * <dol_value_year>                                 Replaced by Year
 * <dol_value_month_letters>                        Replaced by month in letters (example : november)
 * <dol_value_month>                                Replaced by month number
 * <dol_value_day>                                  Replaced by day number
 * <dol_value_day_letters>                          Replaced by day number
 * <dol_value_currentdate>                          Replaced by current date
 * <dol_object_id>                                  Replaced by object id
 * <dol_object_ref>                                 Replaced by object ref
 * <dol_value_customer_firstname>                   Replaced by customer firstname
 * <dol_value_customer_lastname>                    Replaced by customer name
 * <dol_value_customer_mail>                        Replaced by customer mail
 * <dol_value_customer_phone>                       Replaced by customer phone
 * <dol_value_customer_mobile>                      Replaced by customer mobile
 * <dol_value_customer_skype>                       Replaced by customer skype
 * <dol_value_customer_tax_number>                  Replaced by customer VAT number
 * <dol_value_customer_account_balance>             Replaced by customer account balance
 * <dol_value_mysoc_name>                           Replaced by mysoc name
 * <dol_value_mysoc_address>                        Replaced by mysoc address
 * <dol_value_mysoc_zip>                            Replaced by mysoc zip
 * <dol_value_mysoc_town>                           Replaced by mysoc town
 * <dol_value_mysoc_country>                        Replaced by mysoc country
 * <dol_value_mysoc_idprof1>                        Replaced by mysoc idprof1
 * <dol_value_mysoc_idprof2>                        Replaced by mysoc idprof2
 * <dol_value_mysoc_idprof3>                        Replaced by mysoc idprof3
 * <dol_value_mysoc_idprof4>                        Replaced by mysoc idprof4
 * <dol_value_mysoc_idprof5>                        Replaced by mysoc idprof5
 * <dol_value_mysoc_idprof6>                        Replaced by mysoc idprof6
 * <dol_value_vendor_lastname>                      Replaced by vendor name
 * <dol_value_vendor_firstname>                     Replaced by vendor firstname
 * <dol_value_vendor_mail>                          Replaced by vendor mail
 * <dol_value_customer_points>                      Replaced by customer points
 * <dol_value_object_points>                        Replaced by number of points for this object
 *
 * Conditional code at line start (if then Print)
 * <dol_print_if_customer>                          Print the line IF a customer is affected to the object
 * <dol_print_if_vendor>                            Print the line IF a vendor is affected to the object
 * <dol_print_if_happy_hour>                        Print the line IF Happy Hour
 * <dol_print_if_num_object_unique>                 Print the line IF object is validated
 * <dol_print_if_customer_points>                   Print the line IF customer points > 0
 * <dol_print_if_object_points>                     Print the line IF points of the object > 0
 * <dol_print_if_customer_tax_number>               Print the line IF customer has vat number
 * <dol_print_if_customer_account_balance_positive> Print the line IF customer balance > 0
 *
 */

require_once DOL_DOCUMENT_ROOT.'/includes/mike42/escpos-php/autoload.php';
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\PrintConnectors\CupsPrintConnector;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\Printer;
use Mike42\Escpos\EscposImage;

/**
 * Class to manage Receipt Printers
 */
class dolReceiptPrinter extends Printer
{
	/**
	 * Column widths of the product lines (characters): quantity up to "12,345", prices
	 * up to "999,99" (6) + 1 space, VAT code. Wider values overflow into the name column.
	 */
	const RECEIPT_COL_QTY = 7;
	/** Two-line layout: count of a non-weighed item, up to 99 (wider overflows into the name). */
	const RECEIPT_COL_COUNT = 4;
	const RECEIPT_COL_PRICE = 7;
	const RECEIPT_COL_TAX = 2;

	const CONNECTOR_DUMMY = 1;
	const CONNECTOR_FILE_PRINT = 2;
	const CONNECTOR_NETWORK_PRINT = 3;
	const CONNECTOR_WINDOWS_PRINT = 4;
	const CONNECTOR_CUPS_PRINT = 5;

	/**
	 * @var DoliDB Database handler.
	 */
	public $db;

	/*
	 * @var string[] array of tags
	 */
	public $tags;
	public $printer;
	public $template;

	/**
	 * Number of order printer
	 * @var int
	 */
	public $orderprinter;

	/**
	 * @var string Error code (or message)
	 */
	public $error = '';

	/**
	 * @var string[] Error codes (or messages)
	 */
	public $errors = array();

	/**
	 * Constructor
	 *
	 * @param   DoliDB      $db         database
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->tags = array(
			'dol_line_feed' => 'DOL_LINE_FEED',
			'dol_line_feed_reverse' => 'DOL_LINE_FEED_REVERSE',
			'dol_align_left' => 'DOL_ALIGN_LEFT',
			'dol_align_center' => 'DOL_ALIGN_CENTER',
			'dol_align_right' => 'DOL_ALIGN_RIGHT',
			'dol_use_font_a' => 'DOL_USE_FONT_A',
			'dol_use_font_b' => 'DOL_USE_FONT_B',
			'dol_use_font_c' => 'DOL_USE_FONT_C',
			'dol_bold' => 'DOL_BOLD',
			'dol_bold_disabled' => 'DOL_BOLD_DISABLED',
			'dol_double_height' => 'DOL_DOUBLE_HEIGHT',
			'dol_double_width' => 'DOL_DOUBLE_WIDTH',
			'dol_default_height_width' => 'DOL_DEFAULT_HEIGHT_WIDTH',
			'dol_underline' => 'DOL_UNDERLINE',
			'dol_underline_disabled' => 'DOL_UNDERLINE_DISABLED',
			'dol_cut_paper_full' => 'DOL_CUT_PAPER_FULL',
			'dol_cut_paper_partial' => 'DOL_CUT_PAPER_PARTIAL',
			'dol_open_drawer' => 'DOL_OPEN_DRAWER',
			'dol_beep' => 'DOL_BEEP',
			'separator' => 'SEPARATOR',
			'dol_print_text' => 'DOL_PRINT_TEXT',
			'dol_print_barcode' => 'DOL_PRINT_BARCODE',
			'dol_value_date' => 'DateInvoice',
			'dol_value_date_time' => 'DateInvoiceWithTime',
			'dol_value_year' => 'YearInvoice',
			'dol_value_month_letters' => 'DOL_VALUE_MONTH_LETTERS',
			'dol_value_month' => 'DOL_VALUE_MONTH',
			'dol_value_day' => 'DOL_VALUE_DAY',
			'dol_value_day_letters' => 'DOL_VALUE_DAY',
			'dol_value_currentdate' => 'DOL_VALUE_CURRENTDATE',
			'dol_print_payment' => 'DOL_PRINT_PAYMENT',
			'dol_print_logo' => 'DOL_PRINT_LOGO',
			'dol_print_logo_old' => 'DOL_PRINT_LOGO_OLD',
			'dol_value_object_id' => 'InvoiceID',
			'dol_value_object_ref' => 'InvoiceRef',
			'dol_value_object_status' => 'InvoiceStatus',
			'dol_print_object_lines' => 'DOL_PRINT_OBJECT_LINES',
			'dol_print_object_lines_with_notes' => 'DOL_PRINT_OBJECT_LINES_WITH_NOTES',
			'dol_print_object_tax' => 'TotalVAT',
			'dol_print_object_local_tax1' => 'TotalLT1',
			'dol_print_object_local_tax2' => 'TotalLT2',
			'dol_print_object_total' => 'Total',
			'dol_print_object_total_ht' => 'Total HT',
			'dol_print_object_total_vat' => 'Total VAT',
			'dol_print_object_total_ttc' => 'Total TTC',
			'dol_print_object_number' => 'DOL_PRINT_OBJECT_NUMBER',
			//'dol_value_object_points' => 'DOL_VALUE_OBJECT_POINTS',
			'dol_print_order_lines' => 'DOL_PRINT_ORDER_LINES',
			'dol_value_customer_firstname' => 'DOL_VALUE_CUSTOMER_FIRSTNAME',
			'dol_value_customer_lastname' => 'DOL_VALUE_CUSTOMER_LASTNAME',
			'dol_value_customer_mail' => 'DOL_VALUE_CUSTOMER_MAIL',
			'dol_value_customer_phone' => 'DOL_VALUE_CUSTOMER_PHONE',
			'dol_value_customer_skype' => 'DOL_VALUE_CUSTOMER_SKYPE',
			'dol_value_customer_tax_number' => 'DOL_VALUE_CUSTOMER_TAX_NUMBER',
			//'dol_value_customer_account_balance' => 'DOL_VALUE_CUSTOMER_ACCOUNT_BALANCE',
			//'dol_value_customer_points' => 'DOL_VALUE_CUSTOMER_POINTS',
			'dol_value_mysoc_name' => 'DOL_VALUE_MYSOC_NAME',
			'dol_value_mysoc_address' => 'Address',
			'dol_value_mysoc_zip' => 'Zip',
			'dol_value_mysoc_town' => 'Town',
			'dol_value_mysoc_country' => 'Country',
			'dol_value_mysoc_idprof1' => 'ProfId1',
			'dol_value_mysoc_idprof2' => 'ProfId2',
			'dol_value_mysoc_idprof3' => 'ProfId3',
			'dol_value_mysoc_idprof4' => 'ProfId4',
			'dol_value_mysoc_idprof5' => 'ProfId5',
			'dol_value_mysoc_idprof6' => 'ProfId6',
			'dol_value_mysoc_tva_intra' => 'VATIntra',
			'dol_value_mysoc_capital' => 'Capital',
			'dol_value_mysoc_url' => 'Web',
			'dol_value_vendor_lastname' => 'VendorLastname',
			'dol_value_vendor_firstname' => 'VendorFirstname',
			'dol_value_vendor_mail' => 'VendorEmail',
			'dol_value_place' => 'DOL_VALUE_PLACE',
		);
	}

	/**
	 * list printers
	 *
	 * @return  int                     0 if OK; >0 if KO
	 */
	public function listPrinters()
	{
		global $conf;
		$error = 0;
		$line = 0;
		$obj = array();
		$sql = 'SELECT rowid, name, fk_type, fk_profile, parameter';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'printer_receipt';
		$sql .= ' WHERE entity = '.$conf->entity;
		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			while ($line < $num) {
				$row = $this->db->fetch_array($resql);
				switch ($row['fk_type']) {
					case 1:
						$row['fk_type_name'] = 'CONNECTOR_DUMMY';
						break;
					case 2:
						$row['fk_type_name'] = 'CONNECTOR_FILE_PRINT';
						break;
					case 3:
						$row['fk_type_name'] = 'CONNECTOR_NETWORK_PRINT';
						break;
					case 4:
						$row['fk_type_name'] = 'CONNECTOR_WINDOWS_PRINT';
						break;
					case 5:
						$row['fk_type_name'] = 'CONNECTOR_CUPS_PRINT';
						break;
					default:
						$row['fk_type_name'] = 'CONNECTOR_UNKNOWN';
						break;
				}
				switch ($row['fk_profile']) {
					case 0:
						$row['fk_profile_name'] = 'PROFILE_DEFAULT';
						break;
					case 1:
						$row['fk_profile_name'] = 'PROFILE_SIMPLE';
						break;
					case 2:
						$row['fk_profile_name'] = 'PROFILE_EPOSTEP';
						break;
					case 3:
						$row['fk_profile_name'] = 'PROFILE_P822D';
						break;
					default:
						$row['fk_profile_name'] = 'PROFILE_STAR';
						break;
				}
				$obj[] = $row;
				$line++;
			}
		} else {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		$this->listprinters = $obj;
		return $error;
	}


	/**
	 * List printers templates
	 *
	 * @return  int                     0 if OK; >0 if KO
	 */
	public function listPrintersTemplates()
	{
		global $conf;
		$error = 0;
		$line = 0;
		$obj = array();
		$sql = 'SELECT rowid, name, template';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'printer_receipt_template';
		$sql .= ' WHERE entity = '.$conf->entity;
		$resql = $this->db->query($sql);
		if ($resql) {
			$num = $this->db->num_rows($resql);
			while ($line < $num) {
				$obj[] = $this->db->fetch_array($resql);
				$line++;
			}
		} else {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		$this->listprinterstemplates = $obj;
		return $error;
	}


	/**
	 *  Form to Select type printer
	 *
	 *  @param    string    $selected       Id printer type pre-selected
	 *  @param    string    $htmlname       select html name
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function selectTypePrinter($selected = '', $htmlname = 'printertypeid')
	{
		global $langs;

		$options = array(
			1 => $langs->trans('CONNECTOR_DUMMY'),
			2 => $langs->trans('CONNECTOR_FILE_PRINT'),
			3 => $langs->trans('CONNECTOR_NETWORK_PRINT'),
			4 => $langs->trans('CONNECTOR_WINDOWS_PRINT'),
			5 => $langs->trans('CONNECTOR_CUPS_PRINT'),
		);

		$this->resprint = Form::selectarray($htmlname, $options, $selected);

		return 0;
	}


	/**
	 *  Form to Select Profile printer
	 *
	 *  @param    string    $selected       Id printer profile pre-selected
	 *  @param    string    $htmlname       select html name
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function selectProfilePrinter($selected = '', $htmlname = 'printerprofileid')
	{
		global $langs;

		$options = array(
			0 => $langs->trans('PROFILE_DEFAULT'),
			1 => $langs->trans('PROFILE_SIMPLE'),
			2 => $langs->trans('PROFILE_EPOSTEP'),
			3 => $langs->trans('PROFILE_P822D'),
			4 => $langs->trans('PROFILE_STAR'),
		);

		$this->profileresprint = Form::selectarray($htmlname, $options, $selected);
		return 0;
	}


	/**
	 *  Function to Add a printer in db
	 *
	 *  @param    string    $name           Printer name
	 *  @param    int       $type           Printer type
	 *  @param    int       $profile        Printer profile
	 *  @param    string    $parameter      Printer parameter
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function addPrinter($name, $type, $profile, $parameter)
	{
		global $conf;
		$error = 0;
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."printer_receipt";
		$sql .= " (name, fk_type, fk_profile, parameter, entity)";
		$sql .= " VALUES ('".$this->db->escape($name)."', ".((int) $type).", ".((int) $profile).", '".$this->db->escape($parameter)."', ".((int) $conf->entity).")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}

	/**
	 *  Function to Update a printer in db
	 *
	 *  @param    string    $name           Printer name
	 *  @param    int       $type           Printer type
	 *  @param    int       $profile        Printer profile
	 *  @param    string    $parameter      Printer parameter
	 *  @param    int       $printerid      Printer id
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function updatePrinter($name, $type, $profile, $parameter, $printerid)
	{
		global $conf;
		$error = 0;

		$sql = "UPDATE ".MAIN_DB_PREFIX."printer_receipt";
		$sql .= " SET name='".$this->db->escape($name)."'";
		$sql .= ", fk_type=".((int) $type);
		$sql .= ", fk_profile=".((int) $profile);
		$sql .= ", parameter='".$this->db->escape($parameter)."'";
		$sql .= " WHERE rowid=".((int) $printerid);

		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}

	/**
	 *  Function to Delete a printer from db
	 *
	 *  @param    int       $printerid      Printer id
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function deletePrinter($printerid)
	{
		global $conf;
		$error = 0;
		$sql = 'DELETE FROM '.MAIN_DB_PREFIX.'printer_receipt';
		$sql .= ' WHERE rowid='.((int) $printerid);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}

	/**
	 *  Function to add a printer template in db
	 *
	 *  @param    string    $name           Template name
	 *  @param    int       $template       Template
	 *  @return   int                       0 if OK; >0 if KO
	 */
	public function addTemplate($name, $template)
	{
		global $conf;
		$error = 0;
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."printer_receipt_template";
		$sql .= " (name, template, entity) VALUES ('".$this->db->escape($name)."'";
		$sql .= ", '".$this->db->escape($template)."', ".$conf->entity.")";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}

	/**
	 *  Function to delete a printer template in db
	 *
	 *  @param    int       $templateid     Template ID
	 *  @return   int                       0 if OK; >0 if KO
	 */
	public function deleteTemplate($templateid)
	{
		global $conf;
		$error = 0;
		$sql = 'DELETE FROM '.MAIN_DB_PREFIX.'printer_receipt_template';
		$sql .= " WHERE rowid = ".((int) $templateid);
		$sql .= " AND entity = ".$conf->entity;
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}

	/**
	 *  Function to Update a printer template in db
	 *
	 *  @param    string    $name           Template name
	 *  @param    int       $template       Template
	 *  @param    int       $templateid     Template id
	 *  @return   int                       0 if OK; >0 if KO
	 */
	public function updateTemplate($name, $template, $templateid)
	{
		global $conf;
		$error = 0;

		$sql = "UPDATE ".MAIN_DB_PREFIX."printer_receipt_template";
		$sql .= " SET name='".$this->db->escape($name)."'";
		$sql .= ", template='".$this->db->escape($template)."'";
		$sql .= " WHERE rowid=".((int) $templateid);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		return $error;
	}


	/**
	 *  Function to Send Test page to Printer
	 *
	 *  @param    int       $printerid      Printer id
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function sendTestToPrinter($printerid)
	{
		global $conf;

		$error = 0;
		$img = EscposImage::load(DOL_DOCUMENT_ROOT.'/theme/dolibarr_logo_bw.png');
		//$this->profile = CapabilityProfile::load("TM-T88IV");
		$ret = $this->initPrinter($printerid);
		if ($ret > 0) {
			setEventMessages($this->error, $this->errors, 'errors');
		} else {
			try {
				$this->printer->bitImage($img);
				$this->printer->text("Hello World!\n");
				$testStr = "1234567890";
				$this->printer->barcode($testStr);
				//$this->printer->qrcode($testStr, Printer::QR_ECLEVEL_M, 5, Printer::QR_MODEL_1);
				$this->printer->text("Most simple example\n");
				$this->printer->feed();
				$this->printer->cut();

				// If is DummyPrintConnector send to log to debugging
				if ($this->printer->connector instanceof DummyPrintConnector) {
					$data = $this->printer->connector->getData();
					dol_syslog($data);
				}
				$this->printer->close();
			} catch (Exception $e) {
				$this->errors[] = $e->getMessage();
				$error++;
			}
		}
		return $error;
	}

	/**
	 *  Escape a value substituted into the receipt template ({dol_value_xxx}).
	 *  The template is parsed as XML once {} are turned into <>: a raw "&" or "<"
	 *  in a value (company, customer or vendor name...) made the parser stop there
	 *  and the rest of the receipt was not printed. Braces are escaped too, since
	 *  they would become tags. The parser decodes the entities back.
	 *
	 *  @param	mixed	$value	Value to insert
	 *  @return	string			Value safe to insert in the template
	 */
	private function templateValue($value)
	{
		return str_replace(array('{', '}'), array('&#123;', '&#125;'), htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
	}

	/**
	 *  Pad or truncate a string to an exact display width, counted in characters
	 *  (mb_strlen) rather than bytes (strlen/str_pad). A ticket column built with the
	 *  byte-based str_pad()/substr() ends up too wide by one byte per multi-byte UTF-8
	 *  character (accents, etc.), even though it "fits" $length bytes: the printer only
	 *  renders one column per character, so every accented character in a column silently
	 *  shifts everything printed after it to the left by (byte length - char length).
	 *
	 *  @param   string   $str      String to pad/truncate (any encoding artifact from the DB is treated as UTF-8)
	 *  @param   int      $length   Target width, in characters
	 *  @param   string   $padStr   Single padding character (kept ASCII: '.', ' ', '0', ...)
	 *  @param   int      $padType  STR_PAD_RIGHT or STR_PAD_LEFT
	 *  @return  string
	 */
	private function mbStrPad($str, $length, $padStr = ' ', $padType = STR_PAD_RIGHT)
	{
		$str = (string) $str;
		$length = (int) $length;
		$strLen = mb_strlen($str, 'UTF-8');
		if ($strLen >= $length) {
			return mb_substr($str, 0, $length, 'UTF-8');
		}
		$padding = str_repeat($padStr, $length - $strLen);
		return ($padType == STR_PAD_LEFT) ? ($padding.$str) : ($str.$padding);
	}

	/**
	 * Right-align a number in a column of $length characters, with at least one space
	 * before it, never cutting it: an amount too wide for its column overflows (the
	 * product name gets shorter) instead of being printed wrong ("12 345,67" cut to
	 * "12 345,6"). Also used for the column headers, cut to fit.
	 *
	 * @param	string	$str	Formatted number
	 * @param	int		$length	Column width
	 * @return	string
	 */
	private function padNumber($str, $length)
	{
		$str = (string) $str;
		$strLen = mb_strlen($str, 'UTF-8');
		return ($strLen >= $length) ? ' '.$str : str_repeat(' ', $length - $strLen).$str;
	}

	/**
	 * Quantity as typed or weighed, up to 3 decimals (weight in kg to the gram), without
	 * trailing zeros: 3, 0,42, 0,452, 12,345.
	 *
	 * @param	float|string	$qty	Quantity
	 * @return	string
	 */
	private function formatQty($qty)
	{
		global $langs;
		$dec = $langs->transnoentitiesnoconv('SeparatorDecimal');
		if ($dec === 'SeparatorDecimal' || $dec === '') {
			$dec = ',';
		}
		$str = number_format((float) $qty, 3, $dec, '');
		return rtrim(rtrim($str, '0'), $dec);
	}

	/**
	 * Type of a unit (weight, size, qty...) from the units dictionary, cached.
	 *
	 * @param	int		$fkUnit		Unit id (c_units.rowid)
	 * @return	string				Unit type, '' if unknown
	 */
	private function unitType($fkUnit)
	{
		static $cache = array();
		$fkUnit = (int) $fkUnit;
		if (!isset($cache[$fkUnit])) {
			$cache[$fkUnit] = '';
			$resql = $this->db->query("SELECT unit_type FROM ".$this->db->prefix()."c_units WHERE rowid = ".$fkUnit);
			if ($resql && ($obj = $this->db->fetch_object($resql))) {
				$cache[$fkUnit] = (string) $obj->unit_type;
			}
		}
		return $cache[$fkUnit];
	}

	/**
	 * Print one product/free line of the receipt, in the layout chosen for the terminal.
	 *
	 * One line:   name, quantity, unit price, total, VAT code.
	 * Two lines:  name, count, total, VAT code, on one line for an item sold by the
	 *             piece; a weighed item leaves the count empty and gets a detail line
	 *             "  0,452 Kg x 24,90/Kg".
	 *
	 * @param	string	$label				Product label or line description
	 * @param	float	$qty				Quantity
	 * @param	float	$unitPrice			Unit price incl. tax of the line
	 * @param	float	$totalTtc			Total incl. tax of the line
	 * @param	string	$taxCode			VAT code printed in the last column
	 * @param	string	$unit				Short unit label ('' if none)
	 * @param	bool	$weighed			Sold by weight (or by a decimal quantity)
	 * @param	int		$nbcharactbyline	Characters per line
	 * @param	int		$lineDescMaxLength	Max length of the name
	 * @param	bool	$twoLines			Two-line layout
	 * @return	void
	 */
	private function printReceiptLine($label, $qty, $unitPrice, $totalTtc, $taxCode, $unit, $weighed, $nbcharactbyline, $lineDescMaxLength, $twoLines)
	{
		$label = strip_tags(htmlspecialchars_decode((string) $label));
		$label = trim(preg_replace('/\s+/u', ' ', $label));
		$right = $this->padNumber(price($totalTtc), self::RECEIPT_COL_PRICE).$this->padNumber($taxCode, self::RECEIPT_COL_TAX);
		if (!$twoLines) {
			$right = $this->padNumber($this->formatQty($qty), self::RECEIPT_COL_QTY).$this->padNumber(price($unitPrice), self::RECEIPT_COL_PRICE).$right;
		} else {
			$right = $this->padNumber($weighed ? '' : $this->formatQty($qty), self::RECEIPT_COL_COUNT).$right;
		}
		// $right starts with a space (padNumber), which separates it from the name.
		$nameWidth = max(1, min($lineDescMaxLength, $nbcharactbyline - mb_strlen($right, 'UTF-8')));
		$name = $this->mbStrPad($label, $nameWidth, ' ', STR_PAD_RIGHT);
		$spaces = str_repeat(' ', max(0, $nbcharactbyline - $nameWidth - mb_strlen($right, 'UTF-8')));
		$this->printer->text($name.$spaces.$right."\n");

		if ($twoLines && $weighed) {
			$detail = '  '.$this->formatQty($qty).($unit !== '' ? ' '.$unit : '').' x '.price($unitPrice).($unit !== '' ? '/'.$unit : '');
			$this->printer->text(mb_substr($detail, 0, $nbcharactbyline, 'UTF-8')."\n");
		}
	}

	/**
	 *  Function to Print Receipt Ticket
	 *
	 *  @param   Facture|Commande   $object         Order or invoice object
	 *  @param   int       			$templateid     Template id
	 *  @param   int       			$printerid      Printer id
	 *  @return  int                				0 if OK; >0 if KO
	 */
	public function sendToPrinter($object, $templateid, $printerid)
	{
		global $conf, $db, $mysoc, $langs, $user;
		$langs->loadLangs(array("main", "bills", "cashdesk", "companies", "takeposconnector@takeposconnector"));
		$error = 0;
		$ret = $this->loadTemplate($templateid);

		// The template text itself is parsed as XML too (tags are written {...}):
		// escape a raw "&" (not already an entity), "<" and ">" typed in it, e.g.
		// "Merci & à bientôt", which would otherwise truncate the receipt there.
		$this->template = preg_replace('/&(?!#?[a-zA-Z0-9]+;)/', '&amp;', (string) $this->template);
		$this->template = str_replace(array('<', '>'), array('&lt;', '&gt;'), $this->template);

		// tags to replace with their value before parsing (dol_value_xxx)
		$this->template = str_replace('{dol_value_object_id}', $this->templateValue($object->id), $this->template);
		$this->template = str_replace('{dol_value_object_ref}', $this->templateValue($object->ref), $this->template);
		//$this->template = str_replace('<dol_value_object_points>', $object->points, $this->template);
		$this->template = str_replace('{dol_value_date}', $this->templateValue(dol_print_date($object->date, 'day')), $this->template);
		$this->template = str_replace('{dol_value_date_time}', $this->templateValue(dol_print_date($object->date, 'dayhour')), $this->template);
		$this->template = str_replace('{dol_value_year}', $this->templateValue(dol_print_date($object->date, '%Y')), $this->template);
		$this->template = str_replace('{dol_value_month_letters}', $this->templateValue($langs->trans("Month".dol_print_date($object->date, '%m'))), $this->template);
		$this->template = str_replace('{dol_value_month}', $this->templateValue(dol_print_date($object->date, '%m')), $this->template);
		$this->template = str_replace('{dol_value_day}', $this->templateValue(dol_print_date($object->date, '%d')), $this->template);
		$this->template = str_replace('{dol_value_day_letters}', $this->templateValue($langs->trans("Day".dol_print_date($object->date, '%m')[1])), $this->template);
		$this->template = str_replace('{dol_value_currentdate}', $this->templateValue(dol_print_date(dol_now(), 'dayhour')), $this->template);

		$this->template = str_replace('{dol_value_customer_firstname}', $this->templateValue($object->thirdparty->firstname), $this->template);
		$this->template = str_replace('{dol_value_customer_lastname}', $this->templateValue($object->thirdparty->lastname), $this->template);
		$this->template = str_replace('{dol_value_customer_mail}', $this->templateValue($object->thirdparty->email), $this->template);
		$this->template = str_replace('{dol_value_customer_phone}', $this->templateValue($object->thirdparty->phone), $this->template);
		//$this->template = str_replace('<dol_value_customer_mobile>', $object->thirdparty->mobile, $this->template);
		$this->template = str_replace('{dol_value_customer_tax_number}', $this->templateValue($object->thirdparty->tva_intra), $this->template);
		//$this->template = str_replace('<dol_value_customer_account_balance>', $object->customer_account_balance, $this->template);
		//$this->template = str_replace('<dol_value_customer_points>', $object->customer_points, $this->template);

		$this->template = str_replace('{dol_value_mysoc_name}', $this->templateValue($mysoc->name), $this->template);
		$this->template = str_replace('{dol_value_mysoc_address}', $this->templateValue($mysoc->address), $this->template);
		$this->template = str_replace('{dol_value_mysoc_zip}', $this->templateValue($mysoc->zip), $this->template);
		$this->template = str_replace('{dol_value_mysoc_town}', $this->templateValue($mysoc->town), $this->template);
		$this->template = str_replace('{dol_value_mysoc_mail}', $this->templateValue($mysoc->email), $this->template);
		$this->template = str_replace('{dol_value_mysoc_phone}', $this->templateValue($mysoc->phone), $this->template);
		$this->template = str_replace('{dol_value_mysoc_phone_mobile}', $this->templateValue($mysoc->phone_mobile), $this->template);
		$this->template = str_replace('{dol_value_mysoc_phone_perso}', $this->templateValue($mysoc->phone_perso), $this->template);
		$this->template = str_replace('{dol_value_mysoc_phone_pro}', $this->templateValue($mysoc->phone_pro), $this->template);
		$this->template = str_replace('{dol_value_mysoc_url}', $this->templateValue($mysoc->url), $this->template);
		$this->template = str_replace('{dol_value_mysoc_country}', $this->templateValue($mysoc->country), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof1}', $this->templateValue($mysoc->idprof1), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof2}', $this->templateValue($mysoc->idprof2), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof3}', $this->templateValue($mysoc->idprof3), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof4}', $this->templateValue($mysoc->idprof4), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof5}', $this->templateValue($mysoc->idprof5), $this->template);
		$this->template = str_replace('{dol_value_mysoc_idprof6}', $this->templateValue($mysoc->idprof6), $this->template);
		$this->template = str_replace('{dol_value_mysoc_tva_intra}', $this->templateValue($mysoc->tva_intra), $this->template);
		$this->template = str_replace('{dol_value_mysoc_capital}', $this->templateValue($mysoc->capital), $this->template);

		// Vendor = seller stamped on the invoice by the takeposfacade seller buttons
		// (extrafield takeposfacade_seller) when present, else the logged-in user.
		// Read only if the field exists: no code dependency on takeposfacade.
		$vendor = $user;
		if (!isset($object->array_options['options_takeposfacade_seller']) && !empty($object->id) && method_exists($object, 'fetch_optionals')) {
			$object->fetch_optionals();
		}
		$sellerid = (int) ($object->array_options['options_takeposfacade_seller'] ?? 0);
		if ($sellerid > 0) {
			require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
			$seller = new User($db);
			if ($seller->fetch($sellerid) > 0) {
				$vendor = $seller;
			}
		}
		$this->template = str_replace('{dol_value_vendor_firstname}', $this->templateValue($vendor->firstname), $this->template);
		$this->template = str_replace('{dol_value_vendor_lastname}', $this->templateValue($vendor->lastname), $this->template);
		$this->template = str_replace('{dol_value_vendor_mail}', $this->templateValue($vendor->email), $this->template);

		// parse template
		$this->template = str_replace("{", "<", $this->template);
		$this->template = str_replace("}", ">", $this->template);
		$p = xml_parser_create();
		xml_parse_into_struct($p, $this->template, $vals, $index);
		xml_parser_free($p);
		//print '<pre>'.print_r($index, true).'</pre>';
		//print '<pre>'.print_r($vals, true).'</pre>';
		// print ticket
		$level = 0;
		$terminal = $_SESSION["takeposterminal"];

		dol_include_once('/takeposconnector/lib/takeposconnector.lib.php');
		$nbcharactbyline = (takeposconnectorGetConf('RECEIPT_PRINTER_NB_CHARACT_BY_LINE', $terminal) !== '' ? takeposconnectorGetConf('RECEIPT_PRINTER_NB_CHARACT_BY_LINE', $terminal) : 48);
		$lineDescMaxLength = (takeposconnectorGetConf('TAKEPOS_INVOICE_LINE_DESC_MAX_LENGTH', $terminal) !== '' ? takeposconnectorGetConf('TAKEPOS_INVOICE_LINE_DESC_MAX_LENGTH', $terminal) : 30);
		// Les colonnes qté(4) + PU(8) + total TTC(8) + TVA(3) + 1 séparateur = 24 caractères
		// fixes sur la ligne produit/en-tête (DOL_PRINT_LINES_HEADER / DOL_PRINT_OBJECT_LINES),
		// quelle que soit la désignation. Si TAKEPOS_INVOICE_LINE_DESC_MAX_LENGTH est réglé trop
		// large pour RECEIPT_PRINTER_NB_CHARACT_BY_LINE, $spacestoadd devient négatif et est
		// ramené à 0 plus bas : la ligne déborde alors silencieusement de la largeur imprimante
		// au lieu d'être raccourcie. On borne donc ici la désignation à la place réellement
		// disponible, pour que la ligne ne dépasse jamais $nbcharactbyline.
		// Two-line layout: quantity and unit price go on a second line, the name only shares
		// its line with the total and the VAT code.
		$twoLines = (bool) takeposconnectorGetConf('RECEIPT_PRINTER_TWO_LINES', $terminal);
		$fixedColumns = ($twoLines ? self::RECEIPT_COL_COUNT : self::RECEIPT_COL_QTY + self::RECEIPT_COL_PRICE) + self::RECEIPT_COL_PRICE + self::RECEIPT_COL_TAX;
		$lineDescMaxLength = min((int) $lineDescMaxLength, max(1, $nbcharactbyline - $fixedColumns));

		$socid = getDolGlobalInt('CASHDESK_ID_THIRDPARTY' . $terminal);
		$customer = new Societe($db);
		$customer->fetch($socid);

		$incrementPrintCounter = false;
		$ret = $this->initPrinter($printerid);
		if ($ret > 0) {
			setEventMessages($this->error, $this->errors, 'errors');
			$error++;
		} else {
			// Bytes of an empty receipt (printer initialisation only), to detect a
			// template that printed nothing.
			$emptyData = ($this->printer->connector instanceof DummyPrintConnector) ? $this->printer->connector->getData() : null;
			$nboflines = count($vals);
			for ($tplline = 0; $tplline < $nboflines; $tplline++) {
				switch ($vals[$tplline]['tag']) {
					case 'DOL_PRINT_TEXT':
						// xml_parse_into_struct() omits the 'value' key entirely when the tag has
						// zero characters of text content — e.g. {dol_print_text}{dol_value_xxx}
						// where {dol_value_xxx} was substituted with an empty string (field not
						// filled for this customer/company). Printer::text() requires a string.
						$this->printer->text((string) ($vals[$tplline]['value'] ?? ''));
						break;
					case 'DOL_VALUE_OBJECT_STATUS':
						// Compteur d'impressions incrémenté ici (plus par blockedlog/ajax/block-add.php
						// comme avant), mais seulement pour une facture payée, comme takepos/receipt.php
						// (core) : les tickets provisoires imprimés avant le paiement ne comptent pas,
						// sinon le premier ticket payé sortait en « DUPLICATA (n° N) », N = nombre de
						// tickets provisoires imprimés avant lui.
						// The counter itself is only saved once the receipt has really been
						// generated (end of this function): a failed print no longer counts.
						$print_counter = (int) $object->pos_print_counter;
						if ($object->status == $object::STATUS_CLOSED) {
							$incrementPrintCounter = true;
							$print_counter++;
						}
						$isADuplicata = ($print_counter >= 2);
						if ($object->status == $object::STATUS_CLOSED) {
							if ($isADuplicata) {
								$this->printer->text('*** DUPLICATA ('.$langs->tr('number').' '.($print_counter - 1).') ***');	// Hard coded string
							}
						} else {
							$this->printer->text('*** '.strtoupper($langs->trans("TemporaryReceipt")).' ***');	// Hard coded string
						}
						break;
					case 'DOL_PRINT_LINES_HEADER':
						// Each header is cut to its column minus the separating space.
						$headerCell = function ($label, $width) {
							return $this->padNumber(mb_substr($label, 0, $width - 1, 'UTF-8'), $width);
						};
						$strHeaderRight = $headerCell($langs->tr("Total"), self::RECEIPT_COL_PRICE).$headerCell('T', self::RECEIPT_COL_TAX);
						if ($twoLines) {
							$strHeaderRight = $headerCell($langs->tr("Qty"), self::RECEIPT_COL_COUNT).$strHeaderRight;
						} else {
							$strHeaderRight = $headerCell($langs->tr("Qty"), self::RECEIPT_COL_QTY).$headerCell($langs->tr("UnitPriceShort"), self::RECEIPT_COL_PRICE).$strHeaderRight;
						}
						$nameWidth = max(1, min($lineDescMaxLength, $nbcharactbyline - mb_strlen($strHeaderRight, 'UTF-8')));
						$strHeaderDesignation = $this->mbStrPad($langs->tr("Designation"), $nameWidth, ' ', STR_PAD_RIGHT);
						$spaces = str_repeat(' ', max(0, $nbcharactbyline - $nameWidth - mb_strlen($strHeaderRight, 'UTF-8')));
						$this->printer->text($strHeaderDesignation.$spaces.$strHeaderRight."\n");
						break;
					case 'DOL_PRINT_OBJECT_LINES':
						$tva_map = array();
						$tva_index = 0;
						foreach ($object->lines as $line) {
							if (!isset($tva_map[$line->tva_tx])) {
								$tva_index++;
								$tva_map[$line->tva_tx] = $tva_index;
							}
							if ($line->fk_product) {
								$line->fetch_product();
								// Unit of the line, else of the product: TakePOS doesn't store it
								// on the lines it creates.
								$unitObject = !empty($line->fk_unit) ? $line : (!empty($line->product->fk_unit) ? $line->product : null);
								$unit = $unitObject ? (string) $unitObject->getLabelOfUnit('short', $langs, 1) : '';
								// Weighed: unit of the weight type (kg, g...), or a decimal quantity.
								$weighed = ($unitObject && $this->unitType($unitObject->fk_unit) == 'weight') || (float) $line->qty != floor((float) $line->qty);
								// Prix de la ligne, pas le prix catalogue : un prix saisi à la main (produit à prix
								// libre, prix modifié) imprimait 0,00 ou l'ancien prix, et sans Multiprix
								// multiprices_ttc est vide, donc PU toujours vide.
								$this->printReceiptLine($line->product_label, $line->qty, takeposconnectorLineUnitPriceTtc($line), $line->total_ttc, $tva_map[$line->tva_tx], ($unit === '-1' ? '' : $unit), $weighed, $nbcharactbyline, $lineDescMaxLength, $twoLines);
							} else {
								$this->printReceiptLine($line->desc, $line->qty, takeposconnectorLineUnitPriceTtc($line), $line->total_ttc, $tva_map[$line->tva_tx], '', ((float) $line->qty != floor((float) $line->qty)), $nbcharactbyline, $lineDescMaxLength, $twoLines);
							}
						}
						break;
					case 'DOL_PRINT_OBJECT_LINES_WITH_NOTES':
						foreach ($object->lines as $line) {
							if ($line->fk_product) {
								$spacestoadd = $nbcharactbyline - mb_strlen($line->name, 'UTF-8') - mb_strlen((string) $line->qty, 'UTF-8') - 10 - 1;
								$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
								$this->printer->text($line->name.$spaces.$line->qty.' '.$this->mbStrPad(price($line->total_ttc), 10, ' ', STR_PAD_LEFT)."\n");
								$this->printer->text(strip_tags(htmlspecialchars_decode($line->product_label))."\n");
								$spacestoadd = $nbcharactbyline - mb_strlen($line->desc, 'UTF-8') - mb_strlen((string) $line->qty, 'UTF-8') - 10 - 1;
								$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
								$this->printer->text($line->desc."\n");
							} else {
								$spacestoadd = $nbcharactbyline - mb_strlen($line->desc, 'UTF-8') - mb_strlen((string) $line->qty, 'UTF-8') - 10 - 1;
								$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
								$this->printer->text($line->desc.$spaces.$line->qty.' '.$this->mbStrPad(price($line->total_ttc), 10, ' ', STR_PAD_LEFT)."\n");
							}
						}
						break;
					case 'DOL_PRINT_OBJECT_TAX':
						//var_dump($object);
						$vatarray = array();
						foreach ($object->lines as $line) {
							$vatarray[$line->tva_tx] += $line->total_tva;
						}
						foreach ($vatarray as $vatkey => $vatvalue) {
							$spacestoadd = $nbcharactbyline - mb_strlen(price($vatkey), 'UTF-8') - 30;
							$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
							$this->printer->text('   ('.$tva_map[$vatkey].')'.$spaces.price($vatkey).'% '.$this->mbStrPad(price($vatvalue), 8, ' ', STR_PAD_LEFT)."\n");
						}
						break;
					case 'DOL_PRINT_OBJECT_TAX1':
						//var_dump($object);
						$total_localtax1 = 0;
						foreach ($object->lines as $line) {
							$total_localtax1 += $line->total_localtax1;
						}
						$this->printer->text($this->mbStrPad(price($total_localtax1), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_PRINT_OBJECT_TAX2':
						//var_dump($object);
						$total_localtax2 = 0;
						foreach ($object->lines as $line) {
							$total_localtax2 += $line->total_localtax2;
						}
						$this->printer->text($this->mbStrPad(price($total_localtax2), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_PRINT_OBJECT_TOTAL_HT':
						$title = $langs->trans('TotalHT');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_ht), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_PRINT_OBJECT_TOTAL_VAT':
						$title = $langs->trans('TotalVAT');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_tva), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_PRINT_OBJECT_TOTAL_TTC':
						$title = $langs->trans('TotalTTC');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_ttc), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_PRINT_OBJECT_TOTAL':
						$title = $langs->trans('TotalHT');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_ht), 10, ' ', STR_PAD_LEFT)."\n");
						$title = $langs->trans('TotalVAT');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_tva), 10, ' ', STR_PAD_LEFT)."\n");
						$title = $langs->trans('TotalTTC');
						$spacestoadd = $nbcharactbyline - mb_strlen($title, 'UTF-8') - 10;
						$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
						$this->printer->text($title.$spaces.$this->mbStrPad(price($object->total_ttc), 10, ' ', STR_PAD_LEFT)."\n");
						break;
					case 'DOL_LINE_FEED':
						$this->printer->feed();
						break;
					case 'DOL_LINE_FEED_REVERSE':
						$this->printer->feedReverse();
						break;
					case 'DOL_ALIGN_CENTER':
						$this->printer->setJustification(Printer::JUSTIFY_CENTER);
						break;
					case 'DOL_ALIGN_RIGHT':
						$this->printer->setJustification(Printer::JUSTIFY_RIGHT);
						break;
					case 'DOL_ALIGN_LEFT':
						$this->printer->setJustification(Printer::JUSTIFY_LEFT);
						break;
					case 'DOL_OPEN_DRAWER':
						$this->printer->pulse();
						break;
					case 'DOL_ACTIVATE_BUZZER':
						//$this->printer->buzzer();
						break;
					case 'DOL_PRINT_BARCODE':
						// $vals[$tplline]['value'] -> barcode($content, $type)
						// var_dump($vals[$tplline]['value']);
						try {
							$this->printer->barcode($vals[$tplline]['value']);
						} catch (Exception $e) {
							$this->errors[] = 'Invalid Barcode value: '.$vals[$tplline]['value'];
							$error++;
						}
						break;
					case 'DOL_PRINT_LOGO':
						$img = EscposImage::load(DOL_DATA_ROOT.'/mycompany/logos/'.$mysoc->logo);
						$this->printer->graphics($img);
						break;
					case 'DOL_PRINT_LOGO_OLD':
						$img = EscposImage::load(DOL_DATA_ROOT.'/mycompany/logos/'.$mysoc->logo);
						$this->printer->bitImage($img);
						break;
					case 'DOL_PRINT_QRCODE':
						// $vals[$tplline]['value'] -> qrCode($content, $ec, $size, $model)
						$this->printer->qrcode($vals[$tplline]['value']);
						break;
					case 'DOL_CUT_PAPER_FULL':
						$this->printer->cut(Printer::CUT_FULL);
						break;
					case 'DOL_CUT_PAPER_PARTIAL':
						$this->printer->cut(Printer::CUT_PARTIAL);
						break;
					case 'DOL_USE_FONT_A':
						$this->printer->setFont(Printer::FONT_A);
						break;
					case 'DOL_USE_FONT_B':
						$this->printer->setFont(Printer::FONT_B);
						break;
					case 'DOL_USE_FONT_C':
						$this->printer->setFont(Printer::FONT_C);
						break;
					case 'DOL_BOLD':
						$this->printer->setEmphasis(true);
						break;
					case 'DOL_BOLD_DISABLED':
						$this->printer->setEmphasis(false);
						break;
					case 'DOL_DOUBLE_HEIGHT':
						$this->printer->setTextSize(1, 2);
						break;
					case 'DOL_DOUBLE_WIDTH':
						$this->printer->setTextSize(2, 1);
						break;
					case 'DOL_DEFAULT_HEIGHT_WIDTH':
						$this->printer->setTextSize(1, 1);
						break;
					case 'DOL_UNDERLINE':
						$this->printer->setUnderline(true);
						break;
					case 'DOL_UNDERLINE_DISABLED':
						$this->printer->setUnderline(false);
						break;
					case 'DOL_BEEP':
						$this->printer->getPrintConnector() -> write("\x1e");
						break;
					case 'SEPARATOR':
						$this->printer->setUnderline(true);
						$this->printer->text(str_repeat(" ", $nbcharactbyline));
						$this->printer->setUnderline(false);
						$this->printer->text("\n");
						break;
					case 'SEPARATOR_THIN':
						$this->printer->text(str_repeat("_", $nbcharactbyline));
						$this->printer->text("\n");
						break;
					case 'DOL_PRINT_ORDER_LINES':
						foreach ($object->lines as $line) {
							if ($line->special_code == $this->orderprinter) {
								$spacestoadd = $nbcharactbyline - mb_strlen($line->name, 'UTF-8') - mb_strlen((string) $line->qty, 'UTF-8') - 13 - 1;
								$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
								$this->printer->text($line->name.$spaces.$line->qty.' '.$this->mbStrPad(price($line->total_ttc), 13, ' ', STR_PAD_LEFT)."\n");
								$this->printer->text(strip_tags(htmlspecialchars_decode($line->desc))."\n");
							}
						}
						break;
					case 'DOL_PRINT_PAYMENT':
						$sql = "SELECT p.pos_change as pos_change, p.datep as date, p.fk_paiement, p.num_paiement as num, pf.amount as amount, pf.multicurrency_amount,";
						$sql .= " cp.code";
						$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."paiement as p";
						$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_paiement as cp ON p.fk_paiement = cp.id";
						$sql .= " WHERE pf.fk_paiement = p.rowid AND pf.fk_facture = ".((int) $object->id);
						$sql .= " ORDER BY p.datep";
						$resql = $this->db->query($sql);
						if ($resql) {
							$num = $this->db->num_rows($resql);
							$i = 0;
							while ($i < $num) {
								$row = $this->db->fetch_object($resql);
								$spacestoadd = $nbcharactbyline - mb_strlen($langs->transnoentitiesnoconv("PaymentTypeShort".$row->code), 'UTF-8') - 12;
								$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
								$amount_payment = (!empty($conf->multicurrency->enabled) && $object->multicurrency_tx != 1) ? $row->multicurrency_amount : $row->amount;
								if ($row->code == "LIQ") {
									$amount_payment = $amount_payment + $row->pos_change; // Show amount with excess received if is cash payment
								}
								$this->printer->text($spaces.$langs->transnoentitiesnoconv("PaymentTypeShort".$row->code).' '.$this->mbStrPad(price($amount_payment), 10, ' ', STR_PAD_LEFT)."\n");
								if ($row->code == "LIQ" && $row->pos_change > 0) { // Print change only in cash payments
									$spacestoadd = $nbcharactbyline - mb_strlen($langs->trans("Change"), 'UTF-8') - 12;
									$spaces = str_repeat(' ', $spacestoadd > 0 ? $spacestoadd : 0);
									$this->printer->text($spaces.$langs->trans("Change").' '.$this->mbStrPad(price($row->pos_change), 10, ' ', STR_PAD_LEFT)."\n");
								}
								$i++;
							}
						}
						break;
					case 'DOL_VALUE_PLACE':
							$sql = "SELECT floor, label FROM ".MAIN_DB_PREFIX."takepos_floor_tables where rowid=".((int) str_replace(")", "", str_replace("(PROV-POS".$terminal."-", "", $object->ref)));
							$resql = $this->db->query($sql);
							$obj = $this->db->fetch_object($resql);
						if ($obj) {
							$this->printer->text($obj->label);
						}
						break;
					default:
						$this->printer->text($vals[$tplline]['tag']);
						$this->printer->text((string) ($vals[$tplline]['value'] ?? ''));
						$this->errors[] = 'UnknowTag: &lt;'.strtolower($vals[$tplline]['tag']).'&gt;';
						$error++;
						break;
				}
			}
			// If is DummyPrintConnector send to log to debugging
			$generated = true;
			if ($this->printer->connector instanceof DummyPrintConnector || $conf->global->TAKEPOS_PRINT_METHOD == "takeposconnector") {
				$data = $this->printer->connector->getData();
				if ($conf->global->TAKEPOS_PRINT_METHOD == "takeposconnector") {
					// Nothing printable (template parsed to nothing): report it instead of
					// sending an empty receipt to the browser.
					if ((string) $data === '' || $data === $emptyData) {
						$this->errors[] = 'TPCPrintEmptyReceipt';
						$error++;
						$generated = false;
					} else {
						echo rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
					}
				}
				dol_syslog($data);
			}
			// Close and print
			$this->printer->close();

			// Print counter (duplicata), saved only for a receipt actually generated.
			if ($generated && $incrementPrintCounter) {
				$sql = "UPDATE ".MAIN_DB_PREFIX."facture SET pos_print_counter = pos_print_counter + 1";
				$sql .= " WHERE rowid = ".((int) $object->id);
				$this->db->query($sql);
			}
		}
		return $error;
	}

	/**
	 *  Pulse the cash drawer (ESC/POS "kick" command), without a full receipt template.
	 *  Mirrors the DOL_OPEN_DRAWER case of sendToPrinter()'s template parsing. When
	 *  TAKEPOS_PRINT_METHOD is 'takeposconnector', nothing is physically printed here: the raw
	 *  ESC/POS bytes are echoed (URL-safe base64) for the browser to submit over the WHB
	 *  WebSocket, exactly like sendToPrinter() does at the end.
	 *
	 *  @param   int       $printerid       Printer id (unused in 'takeposconnector' mode)
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function openDrawer($printerid)
	{
		global $conf;
		$error = 0;

		$ret = $this->initPrinter($printerid);
		if ($ret > 0) {
			setEventMessages($this->error, $this->errors, 'errors');
			return 1;
		}

		$this->printer->pulse();

		// If is DummyPrintConnector send to log to debugging
		if ($this->printer->connector instanceof DummyPrintConnector || $conf->global->TAKEPOS_PRINT_METHOD == "takeposconnector") {
			$data = $this->printer->connector->getData();
			if ($conf->global->TAKEPOS_PRINT_METHOD == "takeposconnector") {
				echo rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
			}
			dol_syslog($data);
		}
		// Close and print
		$this->printer->close();

		return $error;
	}

	/**
	 *  Function to load Template
	 *
	 *  Falls back to the built-in default receipt when the template can't be read
	 *  or doesn't exist (deleted template, id of another entity, 0 when none was
	 *  chosen...): the receipt used to come out empty in those cases.
	 *
	 *  @param   int       $templateid          Template id
	 *  @return  int                            0 if OK; >0 if KO
	 */
	public function loadTemplate($templateid)
	{
		global $conf;
		$error = 0;
		$this->template = '';
		if ((int) $templateid > 0) {
			$sql = 'SELECT template';
			$sql .= ' FROM '.MAIN_DB_PREFIX.'printer_receipt_template';
			$sql .= ' WHERE rowid = '.((int) $templateid);
			$sql .= ' AND entity = '.((int) $conf->entity);
			$resql = $this->db->query($sql);
			if ($resql) {
				$obj = $this->db->fetch_array($resql);
				if (is_array($obj)) {
					$this->template = (string) $obj['0'];
				}
				$this->db->free($resql);
			}
		}
		if (trim($this->template) === '') {
			dol_syslog(__METHOD__.' receipt template '.((int) $templateid).' not found or empty, using the default receipt', LOG_WARNING);
			$this->template = "{dol_align_center}\r\n{dol_double_height}{dol_bold}{dol_print_text}{dol_value_mysoc_name}{dol_default_height_width}{dol_bold_disabled}{dol_line_feed}{dol_print_text}{dol_value_mysoc_address}{dol_line_feed}{dol_print_text}{dol_value_mysoc_zip} {dol_value_mysoc_town}{dol_line_feed}{dol_print_text}Tel: {dol_value_mysoc_phone}{dol_line_feed}{dol_print_text}Mail: {dol_value_mysoc_mail}{dol_line_feed}{dol_print_text}{dol_value_mysoc_url}{dol_line_feed}{dol_line_feed}{dol_print_text}Date: {dol_value_currentdate}{dol_line_feed}{dol_print_text}Facture {dol_value_object_ref}{dol_line_feed}{dol_value_object_status}{dol_line_feed}{dol_align_left}{separator}{dol_print_lines_header}{separator_thin}{dol_line_feed}{dol_print_object_lines}{separator}\r\n{dol_line_feed}{dol_print_object_tax}\r\n{dol_line_feed}\r\n{dol_print_object_total_ht}\r\n{dol_print_object_total_vat}\r\n{dol_double_height}{dol_bold}{dol_print_object_total_ttc}{dol_default_height_width}{dol_bold_disabled}\r\n{dol_line_feed}{dol_print_payment}{dol_line_feed}{dol_line_feed}{dol_align_center}{dol_print_text}Tous nos prix sont en EUR{dol_line_feed}{dol_print_text}sauf indication contraire{dol_line_feed}{dol_print_text}SIRET: {dol_value_mysoc_idprof2} - NAF: {dol_value_mysoc_idprof3}{dol_line_feed}{dol_print_text}TVA Intracom: {dol_value_mysoc_tva_intra}{dol_line_feed}{dol_print_text}Merci de votre visite{dol_line_feed}{dol_cut_paper_full}";
		}

		return $error;
	}


	/**
	 *  Function Init Printer
	 *
	 *  @param   int       $printerid       Printer id
	 *  @return  int                        0 if OK; >0 if KO
	 */
	public function initPrinter($printerid)
	{
		global $conf;
		if (getDolGlobalString('TAKEPOS_PRINT_METHOD') == "takeposconnector") {
			$this->connector = new DummyPrintConnector();
			$this->printer = new Printer($this->connector, $this->profile);
			return;
		}
		$error = 0;
		$sql = 'SELECT rowid, name, fk_type, fk_profile, parameter';
		$sql .= ' FROM '.MAIN_DB_PREFIX.'printer_receipt';
		$sql .= ' WHERE rowid = '.((int) $printerid);
		$sql .= ' AND entity = '.((int) $conf->entity);
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_array($resql);
		} else {
			$error++;
			$this->errors[] = $this->db->lasterror;
		}
		if (empty($obj)) {
			$error++;
			$this->errors[] = 'PrinterDontExist';
		}
		if (!$error) {
			$parameter = $obj['parameter'];
			try {
				switch ($obj['fk_type']) {
					case 1:
						$this->connector = new DummyPrintConnector();
						break;
					case 2:
						$this->connector = new FilePrintConnector($parameter);
						break;
					case 3:
						$parameters = explode(':', $parameter);
						$this->connector = new NetworkPrintConnector($parameters[0], $parameters[1]);
						break;
					case 4:	// LPT1, smb://...
						$this->connector = new WindowsPrintConnector(dol_sanitizePathName($parameter));
						break;
					case 5:
						$this->connector = new CupsPrintConnector($parameter);
						break;
					default:
						$this->connector = 'CONNECTOR_UNKNOWN';
						break;
				}
				$this->printer = new Printer($this->connector, $this->profile);
			} catch (Exception $e) {
				$this->errors[] = $e->getMessage();
				$error++;
			}
		}
		return $error;
	}
}
