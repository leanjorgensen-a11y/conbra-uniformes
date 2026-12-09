# Uniforme — Vales de uniforme del personal

Reemplaza el vale de uniforme impreso. El vale (dos veces por año, monto fijo) se envía a todo el personal
por la plataforma de recibos, y en la tienda se registra el canje en este sistema.
URL: https://bragatex.com.ar/uniforme
Stack igual que RRHH y Muestras: PHP 7.4 + MySQL (towebs), Bootstrap 5 por CDN.

## Instalación en towebs

1. cPanel → Bases de datos MySQL: crear la base `leandr12_uniforme` y el usuario
   `leandr12_uUniforme`, darle todos los privilegios sobre la base.
2. phpMyAdmin → elegir la base → Importar → `sql/schema.sql`.
3. Subir el contenido de esta carpeta a `public_html/uniforme/` (sin `lanzador/`, `Leame.md` ni `Licencia.txt`).
4. Copiar `inc/config.example.php` como `inc/config.php` y poner la clave de la base.
5. Entrar con `admin` / `cambiar123`. Te va a pedir que cambies la contraseña.
6. Usuarios → crear un usuario para cada persona de la tienda que va a marcar canjes.
7. Copiar `lanzador/Uniforme.bat` en el escritorio de las PCs de la tienda.

### Licencia
Igual que RRHH y Muestras: tabla `licencia_sistema` con la fecha de vencimiento (arranca con 3 meses).
Vencida, el sistema muestra "Licencia vencida" con los datos de contacto en todas las páginas. Los admins ven un aviso 15 días antes.
La fecha se cambia solo desde el panel oculto (URL y clave en `Licencia.txt`, que no se sube al servidor).

### Actualizar una instalación anterior
- **Tarjeta en RRHH** (oct-2026): ejecutar `sql/migracion_005_rrhh.sql` y subir todos los archivos. En RRHH subir
  `uniforme_enlace.php` (raíz), `public/uniforme_ir.php` y `public/dashboard.php`. La clave de `inc/rrhh.php` y la de
  `RRHH/uniforme_enlace.php` tienen que ser iguales.
- **CUIL** (oct-2026): ejecutar `sql/migracion_004_cuil.sql` y subir todos los archivos. Después importar un archivo
  con Legajo, Apellido y nombre y CUIL en el período: completa el CUIL de cada legajo sin tocar PIN, sector ni monto.
- **PIN de 4 dígitos** (oct-2026): ejecutar `sql/migracion_003_pin.sql` y subir todos los archivos. Los beneficiarios
  ya importados reciben su PIN solos la primera vez que se abre Canjes con ese período.
- **Vigencia de los períodos** (oct-2026): ejecutar `sql/migracion_002_vigencia.sql` en phpMyAdmin y después subir
  todos los archivos (sin pisar `inc/config.php`). Los períodos ya creados quedan "sin vigencia" (no se puede canjear)
  hasta cargarles las fechas en Períodos → Modificar. La columna `Activo` de `periodos` ya no se usa (puede quedar).

`inc/`, `sql/` y `lanzador/` están bloqueadas por `.htaccess` (no se pueden abrir desde la web).

## Funcionamiento

- **Períodos** (admin): cada entrega de vales (cada 6 meses) es un período (ej. *2026-2º semestre*) con el monto
  del vale y su **vigencia desde / hasta** (inclusive). La única regla para canjear es que hoy esté dentro de la
  vigencia: antes o después, el período queda solo para consulta. El padrón se puede importar antes de que empiece.
- **Vaciar padrón** (admin, Períodos → botón rojo): borra todos los beneficiarios del período, con sus PIN, y también
  sus canjes y anulaciones. Muestra cuántos registros se van a borrar y pide escribir el nombre del período. El período
  queda creado, con su nombre, monto y vigencia. Si hay canjes, conviene bajar el Excel antes.
- **Importar padrón** (admin): .xlsx (primera hoja), .csv o .txt con encabezado. Columnas: Legajo, Apellido y nombre
  (obligatorias), DNI, CUIL, Sector y Monto. El CUIL va con o sin guiones; se controla el dígito verificador y que
  coincida con el DNI (si falta el DNI, se toma del CUIL). Muestra una vista previa antes de grabar. Sin monto se usa el del período.
  A cada beneficiario se le genera un **PIN de 4 números** único dentro del período (1000-9999, sin PINs fáciles
  como 1111 o 1234). Reimportar actualiza los datos de cada legajo (solo las columnas que trae el archivo) y agrega los nuevos. No cambia los PIN ya
  emitidos ni toca canjes.
- **Agregar / modificar beneficiario** (admin, desde Canjes): botón **Agregar beneficiario** para sumar a alguien al
  período sin importar un archivo (períodos vigentes o futuros); el PIN se genera solo y se muestra al guardar. El lápiz
  de cada fila permite corregir sus datos (el PIN no cambia) y, si nunca tuvo un canje, quitarlo del período.
- **Vales PDF** (admin, desde Canjes): *Muestra* (4 vales, o los legajos que se escriban) o *Todos los vales* en un ZIP, un PDF por persona con el
  CUIL como nombre (ej. `27175238641.pdf`) para la plataforma de recibos. Los que no tienen CUIL van a `sin_cuil/` con
  el legajo como nombre. El botón PDF de cada fila muestra el vale de esa persona. El mes del encabezado sale de la
  fecha desde del período y el "válido hasta", de la fecha hasta. Logo y firma: `inc/vale/logo.png` y `inc/vale/firma.png`
  (se reemplazan con el mismo nombre). El local se cambia con `define('VALE_LOCAL', '...')` en `inc/config.php`.
- **Exportar a Excel** (admin, desde Canjes): padrón con el CUIL y el PIN de cada uno, estado, fecha, hora, usuario,
  usuario de Windows, equipo, IP y anulaciones. Ese archivo sirve para armar los vales de la plataforma de recibos (por CUIL, con el PIN). El filtro **Sin CUIL** muestra a quién le falta.
- **Canjes con PIN**: el empleado le dice su PIN a la cajera, que lo tipea en **Canjear con PIN**. El sistema muestra
  nombre, legajo, CUIL (o DNI), sector y monto; la cajera verifica que sea la persona y aprieta **Confirmar canje**.
  El rol **Usuario** (cajeras) solo puede canjear con PIN y no ve los PIN en el listado. El **Admin** ve los PIN y
  también puede marcar desde el listado (buscando por legajo, DNI, CUIL, PIN o apellido), por si el empleado no tiene su PIN.
  Se graban la fecha y la hora del servidor, el usuario del sistema, el usuario de Windows, el equipo, la IP y el navegador.
  Un vale no se puede canjear dos veces, aunque dos personas lo marquen al mismo tiempo.
- **Anular canje** (admin, dentro de la vigencia): motivo obligatorio. El vale vuelve a quedar pendiente y la anulación queda en el historial.
- **Desde RRHH**: los Admin de RRHH ven la tarjeta *Vales de Uniforme* en su panel (al lado de Vacaciones Central),
  con el resumen del período, y con **Administrar Uniformes** entran como Admin sin otra contraseña. Uniforme les crea
  un usuario `rrhh.<usuario>` (marcado RRHH en Usuarios) para que los canjes y anulaciones queden a su nombre. No se
  puede editar ni entrar con contraseña; desactivarlo en Usuarios le corta el acceso. Las cajeras entran como siempre.
- **Usuarios** (admin): alta, modificación, activar/desactivar y reseteo de clave.
  Cuando un admin crea o resetea una clave, el usuario la tiene que cambiar en su próximo ingreso.

### Usuario de Windows
Un sitio web publicado en internet no puede leer el usuario de Windows de la PC. Por eso:
- Quien marca el canje queda identificado por **su usuario del sistema** (cada persona tiene el suyo).
- `lanzador/Uniforme.bat` abre el sitio pasando `DOMINIO\usuario` y el nombre del equipo. El sistema los guarda
  en una cookie de ese navegador y los graba con cada canje. Si se entra sin el acceso directo, el sistema avisa
  "Equipo sin identificar" y el canje se graba igual, pero sin esos datos.
