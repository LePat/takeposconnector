# TAKEPOSCONNECTOR PARA [DOLIBARR ERP CRM](https://www.dolibarr.org)

## Funcionalidades

El módulo TakePOSConnector permite a TakePOS usar el hardware de la caja:
- balanza
- impresora térmica de tickets
- pantalla del cliente
- cajón portamonedas

a través del [Webapp-Hardware-Bridge](https://github.com/LePat/webapp-hardware-bridge) (WHB), un pequeño
programa que se ejecuta en el ordenador de la caja y al que el navegador accede por WebSockets.

### Balanza

- **Transmisión continua del peso** (la balanza envía su peso permanentemente, p. ej. Dibal, AWH): se
  usa el primer peso estable y no nulo, al pulsar un producto vendido al peso como con el botón «Peso» de
  TakePOS en una línea seleccionada. Un peso negativo, nulo o inestable se rechaza con un mensaje al
  cajero.
- **Protocolo Checkout-Dialog 02/04** (Bizerba, elegido en la balanza por la velocidad del puerto
  serie): el precio unitario se envía a la balanza, que devuelve el peso. Se muestra como
  «Checkout-Dialog 02/04 (Bizerba)» en la configuración (valor guardado `diag06`). Dialog 06 en sí (suma
  de control periódica) no es compatible: una balanza configurada en Dialog 06 recibe un mensaje claro.
- **Productos de precio libre**: al pulsar un producto cuyo precio es 0 se abre una ventana que pide el
  precio (por kg para un producto vendido al peso); la línea se añade a ese precio y se pesa enseguida.

### Impresora de tickets y cajón portamonedas

- Tickets ESC/POS generados por Dolibarr y enviados al WHB, a una impresora instalada en el sistema
  operativo (`/printer`) o a una impresora en un puerto serie (`/serial/<TYPE>`).
- Elección de la plantilla de ticket (plantillas del módulo Impresora de tickets del core), del ancho del
  ticket (caracteres por línea) y de la longitud del nombre de producto, por terminal.
- Líneas de producto en una línea (nombre, cantidad, precio unitario, total) o en dos líneas: los
  artículos por unidad quedan en una línea con más espacio para el nombre, los artículos pesados tienen
  una línea de detalle «0,452 Kg x 24,90/Kg». Las cantidades y los importes nunca se cortan.
- Los errores de impresión se muestran al cajero (impresora no conectada, impresora no encontrada por el
  WHB, sesión caducada, error del servidor); una impresión fallida no se cuenta (contador de duplicados)
  ni se registra.

### Pantalla del cliente

- Pantalla de cliente serie de dos líneas: producto, precio y total, acentos transliterados.

### Configuración

- **Configuración por terminal con herencia**: cada ajuste tiene un valor común a todos los terminales,
  que puede modificarse por terminal desde una página de configuración con pestañas.
- **Botón «Verificar con el WHB»**: desde el navegador de la caja, indica para la impresora, la balanza y
  la pantalla del cliente si el canal configurado existe en el WHB en marcha, si hay un puerto o una
  impresora elegidos y conectados, o por qué no se puede contactar con el WHB.
- **Token del WHB** (común, modificable por terminal), para un WHB con la autenticación activada.
- **Indicadores de estado de las conexiones** en la barra superior de TakePOS (balanza, pantalla del
  cliente, impresora, cajón), con reconexión automática de los WebSockets.
![Panel de estado](img/state_panel-es_ES.png "Estados de las conexiones")

## Compatibilidad

- **Dolibarr >= 24.0.1** (exigido por el módulo): TakePOS solo envía la balanza y la pantalla del
  cliente a través del WHB desde la 24.0.1 (`TAKEPOS_CONNECTOR_TO_WHB_SCALE` /
  `TAKEPOS_CONNECTOR_TO_WHB_CUSTOMER_DISPLAY`).
- **Webapp-Hardware-Bridge >= 1.0.3** ([LePat/webapp-hardware-bridge](https://github.com/LePat/webapp-hardware-bridge)),
  cuya configuración nueva ya declara los tipos usados por defecto por este módulo. La versión original
  de [imTigger](https://github.com/imTigger/webapp-hardware-bridge) ya no se mantiene.
- PHP >= 7.2.

## Configuración del módulo

### 1. Webapp-Hardware-Bridge, en cada ordenador de caja

Instale el WHB desde sus [versiones publicadas](https://github.com/LePat/webapp-hardware-bridge/releases)
y abra su interfaz web (`http://127.0.0.1:12212`). Una configuración nueva declara:

| Tipo | WebSocket | Dispositivo a elegir en el WHB |
|---|---|---|
| `INVOICE` | `/printer` | impresora de tickets instalada en el sistema |
| `WEIGH` | `/serial/WEIGH` | puerto serie de la balanza |
| `DISPLAY` | `/serial/DISPLAY` | puerto serie de la pantalla del cliente |
| `TICKET` | `/serial/TICKET` | puerto serie de una impresora de tickets serie |

Elija la impresora y los puertos serie realmente usados; los demás pueden quedar vacíos.

### 2. TakePOS

TakePOS no ofrece este método de impresión en sus páginas de configuración: añada estas constantes en
Configuración > Otras configuraciones:

- `TAKEPOS_PRINT_METHOD` = `takeposconnector`
- `TAKEPOS_PRINT_SERVER` = `http://127.0.0.1:12212` (una URL completa)

Active el módulo **Impresora de tickets** del core: sus plantillas de ticket las usa este módulo.

Después, en la configuración de TakePOS, pestaña «Orden», active **Balanza** y/o **Pantalla cliente** si
la caja los tiene (ambas opciones solo aparecen una vez añadidas las dos constantes anteriores).

### 3. Este módulo (Configuración > Módulos > TakePOSConnector)

Active el módulo y, en su página de configuración (pestaña común, y una pestaña por terminal para lo que
difiera):

- **Balanza**: «Enrutar la balanza a través de WHB» activado, WebSocket
  `ws://127.0.0.1:12212/serial/WEIGH`, protocolo («NONE» = transmisión continua del peso, o
  Checkout-Dialog 02/04). «Activar las unidades de producto» debe estar activado, y los productos
  vendidos al peso deben tener la unidad KG.
- **Pantalla del cliente**: «Enrutar la pantalla del cliente a través de WHB» activado, WebSocket
  `ws://127.0.0.1:12212/serial/DISPLAY`.
- **Impresora**: host `127.0.0.1`, puerto `12212`, nombre del WebSocket según cómo esté conectada la
  impresora:
  - `/printer` (por defecto): impresora instalada en el sistema (USB, red...). El ticket se envía en JSON
    `{type, raw_content}` y el WHB lo imprime en la impresora del sistema asociada al tipo (`INVOICE`
    por defecto);
  - `/serial/<TYPE>`: impresora en un puerto serie declarado en el WHB, los bytes ESC/POS en bruto se
    envían tal cual;
  - `/posprinter`: pruebas en la whb-console del WHB (ticket mostrado en HTML).
- Plantilla de ticket, ancho del ticket, longitud del nombre de producto y líneas de producto en dos
  líneas.
- Token del WHB, solo si la autenticación está activada en el WHB.

Pulse después **Verificar con el WHB** desde el navegador de la caja.

Con Dolibarr en HTTPS, los navegadores aceptan normalmente los WebSockets `ws://127.0.0.1`. Si el WHB se
ejecuta en otro ordenador (impresora compartida...), use WSS, un token y los orígenes permitidos del WHB:
vea su [configuración](https://github.com/LePat/webapp-hardware-bridge/blob/master/CONFIGURATION.md).

### Captura de pantalla de la configuración del módulo TakePOSConnector

![Captura takeposconnector](img/setup-es_ES.png "TakeposConnector")

> Nota: esta captura es anterior a la página de configuración con pestañas por terminal y debe
> rehacerse.

## Actualización del módulo

Tras instalar una nueva versión, **desactive y vuelva a activar el módulo** (Configuración > Módulos):
una nueva versión puede engancharse a nuevas páginas de TakePOS, que solo se registran al activarlo. La
página de configuración muestra un aviso mientras falten algunas. Los ajustes se conservan.

## Solución de problemas

- **Dispositivo mostrado como desconectado en la barra superior de TakePOS**: pulse «Verificar con el
  WHB» en la configuración del módulo, desde el navegador de la caja. Un canal serie sin puerto elegido
  en el WHB permanece cerrado.
- **«Ticket no impreso: ...»**: el mensaje da el motivo (impresora no conectada al WHB, ninguna
  impresora para el tipo, plantilla de ticket vacía, sesión caducada).
- **El pesaje no hace nada**: compruebe que el producto tiene la unidad KG («Activar las unidades de
  producto»), y la opción «Balanza» de TakePOS.
- **No cambia nada tras una actualización**: desactive y vuelva a activar el módulo.

## Otros conectores

El módulo también puede usar los conectores antiguos, que reciben peticiones HTTP en lugar de
WebSockets:

- [New TakePOS Connector PHP](https://github.com/andreubisquerra/TakePOS-connector-PHP) (puerto 12212,
  protocolo de balanza «$», impresora, cajón, pantalla del cliente): añade `/print/index.php`,
  `/print/drawer.php`, `/display/index.php` y `/scale/index.php` a `TAKEPOS_PRINT_SERVER`. Se usa cuando
  «Enrutar ... a través de WHB» está desactivado.
- [TakePOS Connector Java](https://github.com/andreubisquerra/TakePOS-Connector-Java) (puerto 8111, solo
  impresora): ponga `TAKEPOS_PRINT_SERVER` en `localhost` o `127.0.0.1`; un valor que no es una URL
  completa se convierte en `http://<TAKEPOS_PRINT_SERVER>:8111/print`.

## Créditos

Este módulo es un fork del módulo Dolibarr original
[TakePOS-Connector](https://github.com/andreubisquerra/TakePOS-Connector) de Andreu Bisquerra, ahora
mantenido de forma independiente. Los avisos de copyright originales se conservan en los archivos fuente
correspondientes.

## Historial de cambios

Vea [ChangeLog.md](ChangeLog.md).

## Traducciones

El módulo está traducido al inglés, francés, alemán, español e italiano. Las traducciones pueden
completarse editando los archivos del directorio *langs*. Para más información, vea la
[documentación del traductor](https://wiki.dolibarr.org/index.php/Translator_documentation).

## Instalación

### Desde el archivo ZIP y la interfaz gráfica

- Si dispone del módulo en forma de archivo zip (por ejemplo, al descargarlo desde el
  marketplace [Dolistore](https://www.dolistore.com)), vaya al menú
  `Inicio - Configuración - Módulos - Desplegar un módulo externo` y suba el archivo zip.

Nota: si esta pantalla le indica que no existe un directorio custom, compruebe que su
configuración es correcta:

- En su directorio de instalación de Dolibarr, edite el archivo `htdocs/conf/conf.php` y
  compruebe que las siguientes líneas no están comentadas:

    ```php
    //$dolibarr_main_url_root_alt ...
    //$dolibarr_main_document_root_alt ...
    ```

- Descoméntelas si es necesario (elimine el `//` inicial) y asígneles un valor coherente con
  su instalación de Dolibarr

    Por ejemplo:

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

### Desde un repositorio GIT

- Clone el repositorio en `$dolibarr_main_document_root_alt/takeposconnector`

```sh
cd ....../custom
git clone https://github.com/LePat/takeposconnector.git takeposconnector
```

### <a name="final_steps"></a>Pasos finales

Desde su navegador:

  - Inicie sesión en Dolibarr como superadministrador
  - Vaya a "Configuración" -> "Módulos"
  - Ahora debería poder encontrar y activar el módulo


## Licencias

### Código principal

GPLv3 o (a su elección) cualquier versión posterior. Consulte el archivo COPYING para más
información.

### Documentación

Todos los textos y archivos readme están bajo licencia GFDL.
