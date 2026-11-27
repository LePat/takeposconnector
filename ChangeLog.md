# CHANGELOG TAKEPOSCONNECTOR FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 2.1

- Documentation: READMEs (5 languages) rewritten for 2.1: features, step-by-step setup (WHB, TakePOS constants, module), update procedure (deactivate/reactivate), troubleshooting.
- Weighing scale: the weight read on the scale is published to other modules as a `tpc:weight` browser event (weight, stability, and during a weighing the price per kg and the price), e.g. for a customer display showing the live weight on the customer screen (TakePOSCustomerDisplay).
- Security: the module script loaded by TakePOS (WebSocket URLs with the Webapp-Hardware-Bridge token, hardware setup) was served without login: anyone reaching the server could read the token. It now requires a logged-in user with the TakePOS right.
- Fix: saving a terminal in the TakePOS setup (core page) no longer breaks receipt printing on that terminal. The core page saves -1 (its empty choice) in the per-terminal receipt template when the terminal had none; the module took it as the template to use, printed with a template that doesn't exist and showed "Example" on its terminal tab. -1 now means "inherit the common value".
- Setup: warns when some TakePOS hook contexts of the module are not registered (module updated without being reactivated), which silently disables the related features.
- Free-price products: clicking a product whose price is 0 opens a popup asking the cashier for the price (per kg for a weighed product). The line is added at that price, weighed straight away if the product is sold by weight, and the customer display shows the typed price instead of 0.00. The module must be deactivated/reactivated once (new hook context).
- Weighing scale (continuous weight transmission): a negative weight (e.g. "-0.120kg", empty tared scale) was read as positive and could be added to the cart; it is now refused with a clear message. Weighing also works when the Webapp-Hardware-Bridge sends the serial data in packets (`readMultipleBytes` on): no weight was ever read in that case. The browser console no longer logs every character received (`TPC_DEBUG_BALANCE` to trace the weights again).
- Weighing scale: the "Weight" button on a selected line sends the scale the price of the line (typed or changed by hand) instead of the catalog price.
- Receipt: the unit price column prints the price of the line (typed by hand, or changed) instead of the catalog price, which printed 0.00 for free-price products and nothing at all without multiprices.
- Weighing scale: a zero or missing weight no longer deletes the selected line, and weighing errors are now shown to the cashier.
- Weighing scale: continuous weight transmission now works with the core "Weight" button (askForWeight was only defined for Dialog-06): the first stable, non-zero weight is used, with a clear message when the scale is missing or the weight is zero or unstable.
- Receipt printing: the format sent to the Webapp-Hardware-Bridge now depends on the WebSocket: raw ESC/POS bytes for `/serial/<TYPE>`, JSON `{type, raw_content}` for `/printer` (system printer mapped to the type, `INVOICE` by default). Printing to `/printer` silently did nothing before.
- Receipt printing: the default WebSocket name is now `/printer`; the former default `/print/INVOICE` did not exist in the WHB and is replaced when the module is reactivated.
- Setup: defaults aligned with a fresh Webapp-Hardware-Bridge 1.0.3 config (host 127.0.0.1, port 12212, `/printer` with type `INVOICE`, `/serial/WEIGH`, `/serial/DISPLAY`, `/serial/TICKET`), with help on the printer WebSocket name and type.
- Setup: new "Check with the WHB" button: from the till's browser, tells for the printer, the scale and the customer display whether the configured channel exists in the running WHB, whether a port/printer is selected and plugged in, or why the WHB can't be reached.
- Setup check: also warns when a scale or customer display is configured here but unused because of a switch (TakePOS "Weighing scale"/"Customer display" options, or "Route ... through WHB" off).
- Per-terminal settings are now applied in the payment popup too (pay.php runs in its own iframe and fell back to the common settings, e.g. the total sent to the wrong customer display), and no longer depend on the browser sending a Referer.
- Settings are picked up at the next page load (no more Ctrl+F5 / 1 hour wait), and each terminal gets its own cached script.
- Setup: new "Webapp-Hardware-Bridge token" setting (common, overridable per terminal), for a WHB with authentication enabled: appended to the printer, scale and display WebSockets and used by the "Check with the WHB" button, which now tells a missing token from a rejected one.
- Fix: a "&" or "<" in a value printed on the receipt (company, customer or vendor name, address...) or typed in the receipt template no longer cuts the receipt at that point: everything after it used to be missing.
- Fix: "Send order to kitchen" (bar/restaurant) printed the customer receipt instead of the kitchen order. Only the receipt buttons are now sent to the Webapp-Hardware-Bridge; "Print without details" and "Gift receipt" keep their own action.
- Fix: a TakePOS button without onclick (added by another module) stopped the redirection of the print and cash drawer buttons to the Webapp-Hardware-Bridge.
- Fix: with multiprices on, the TakePOS product tiles got no price (the module read a price level field that the core product list does not return). Free-price products then never opened the price popup, and the customer display got no price when a product was added again to an existing line. The tiles now keep the price given by TakePOS, which already applies the price level of the sale's customer.
- Fix: the first receipt printed after payment no longer says "DUPLICATA (no N)" when N temporary receipts were printed before it: like TakePOS, only receipts of a paid invoice increase the print counter.
- Fix: the customer display now shows the product when it is added again to a line already in the cart (TakePOS "group same products" option): the core sent two empty lines in that case.
- Fix: receipt printing errors are now shown to the cashier ("Receipt not printed: ..."), for a missing printer connection, an empty receipt or a server error; before, nothing happened, or an empty receipt was sent to the printer. A failed print is no longer recorded (DOC_PREVIEW in the unalterable log) nor counted (the next receipt printed no longer says "DUPLICATA"). Same check for the cash drawer button.
- Receipt printing: a print error reported by the Webapp-Hardware-Bridge on `/printer` (printer not found or offline...) is now shown to the cashier; it was only visible in the WHB notifications. With an up-to-date Webapp-Hardware-Bridge, a receipt whose printer type is not mapped (or whose printer is missing) is refused that way instead of being printed as garbage on the system default printer.
- Weighing scale (Checkout-Dialog): the protocol is now shown as "Checkout-Dialog 02/04" in the setup, as Dialog 06 (periodic checksum) is not implemented. A scale in Dialog 06 now gets a clear message (set it to Dialog 02 or 04) instead of a script error and a weighing that never ended; a scale error (NAK) now asks the scale for its reason and shows it, which also failed with a script error ("webSocketTakePOS is not defined").
- Receipt: new "Product lines on two lines" setting (common, overridable per terminal): items sold by the piece stay on one line (name, quantity, total) without the unit price, which leaves more room for the name on narrow receipts; a weighed item (weight unit, or decimal quantity) gets a second line with the detail ("0,452 Kg x 24,90/Kg").
- Fix: receipt product lines no longer cut quantities and amounts: a weight of 0,118 kg printed "0.11", 12,345 kg "12.3", and an amount wider than its column lost its last digit. Weights print with up to 3 decimals; an amount too wide shortens the name instead of being cut. The VAT code of a line could also be wrong when the receipt mixed VAT rates (a rate met again took the code of the last new rate).
- Fix: after the Dolibarr session expired, the login page returned instead of the receipt could be printed as garbage on a `/printer` WebSocket. Any answer that is not a receipt is now refused with a message and the page reloads (same check as core PR #42858 for the TakePOS Connector print method).
- Fix: a receipt template that no longer exists (deleted, or none chosen) printed an empty receipt; the built-in default receipt is now printed instead, and a warning is logged.
- Fix: a terminal without customer display no longer breaks the TakePOS page with "webSocketCustomerDisplay is not defined" when the core customer display option is on.

## 2.0

- Weighing scale: Dialog-06 protocol support (in addition to continuous weight transmission), with product unit/price enrichment (customer price-level aware) so the scale can be driven without a server round-trip per weighing.
- Hardware connections (scale, customer display, printer) now go over WebSockets via the Webapp-Hardware-Bridge; ESC/POS thermal printers get raw binary output.
- Per-terminal configuration with inheritance: every setting has one common value shared by all terminals, optionally overridden per terminal, presented in dedicated tabs (one per terminal, shown by name) grouped by device: scale, customer display, printer.
- Hardware connection status indicators in the TakePOS top bar (scale/customer display/printer/cash drawer), with automatic and fast WebSocket reconnection.
- Receipt printing: configurable characters-per-line width (per terminal), choice of receipt template, totals/VAT/print-count/invoice-status shown on the ticket.
- Compatibility fix for Dolibarr 22.
- Fix: ticket printing no longer fails with a browser security (CORS) error on some server setups.
- Fix: ticket printing no longer fails when a customer or company field is left empty.
- Fix: hardware connection icons could occasionally appear duplicated in the top bar.
- Setup screen fully translated (some help text used to stay in French regardless of the chosen language).

## 1.0

Initial version.
