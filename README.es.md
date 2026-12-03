<p align="center">
  <img src="pix/icon.svg" alt="" height="100">
</p>

<h1 align="center">Tresipunt Market</h1>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.0.0-informational" alt="Versión">
  <a href="https://moodle.org"><img src="https://img.shields.io/badge/Moodle-4.5%20--%205.3-orange?logo=moodle" alt="Moodle"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/License-GPL--3.0-green" alt="Licencia">
  <a href="https://tresipunt.com"><img src="https://img.shields.io/badge/made%20by-Tresipunt-F84015" alt="Hecho por Tresipunt"></a>
</p>

<p align="center"><b>Cursos de otros, en tu Moodle. Tus cursos, en los de otros.</b></p>

<p align="center"><a href="README.md">🇬🇧 English</a> · <b>🇪🇸 Español</b> · <a href="README.ca.md">Català</a></p>

Tresipunt Market trae a Moodle catálogos de cursos, de otros sitios Moodle o de
proveedores de contenidos como GoodHabitz, y convierte tu Moodle en un catálogo
para otros sitios:

- **Destino.** El administrador conecta **catálogos** (otro sitio Moodle o un
  proveedor de contenidos). Quien tiene permiso busca en ellos desde dentro de
  Moodle, elige cursos y los importa: cada uno se convierte en un curso normal de
  Moodle con una actividad LTI 1.3 que abre el contenido allí donde está. No se
  copia nada al sitio.
- **Origen.** Con **Compartir mis cursos**, el sitio ofrece una categoría de sus
  propios cursos a otros sitios Moodle que tienen Tresipunt Market, cada uno con
  su propio token.

Los catálogos los aportan los **conectores**, subplugins del tipo
`tresipuntmarket`. El plugin incluye el **conector Moodle**
(`tresipuntmarket_moodle`), que usa otros sitios Moodle como catálogos. Un
proveedor de contenidos se suma igual, con su propio conector: uno que ya exista,
como **GoodHabitz by Tresipunt** (`tresipuntmarket_goodhabitz`, disponible a
través de Tresipunt), o uno nuevo para cualquier otra fuente (ver *Desarrollo*). Un
**panel de gestión** reúne los catálogos, su uso, el registro de errores, la
auditoría, los ajustes y la salud de la configuración. No modifica el núcleo de
Moodle ni el tema.

---

## ✨ Qué hace

- **Catálogos** — cada catálogo es una conexión con una fuente, creada en el
  panel: su conector, sus datos de conexión, su herramienta LTI 1.3 y su aspecto
  (logotipo, color, descripción corta). Un conector puede tener varios
  catálogos, con otras cuentas u otros sitios.
- **Búsqueda y selección** — una página por catálogo con buscador, filtros
  (idioma, categoría y duración, cuando el catálogo los ofrece), resultados
  paginados y una selección de cursos, limitada por un ajuste. Un filtro en uso
  toma el color del catálogo. La duración es un rango: barras con los cursos
  encontrados, del más corto al más largo, y dos nodos; el botón dice cuántos
  cursos hay entre ellos antes de aplicarlo.
- **Importación en tres pasos** — eliges los cursos; eliges la categoría (y, si
  el conector los ofrece, el tipo de importación y el formato del curso) para
  todos a la vez o curso a curso; los cursos se crean uno a uno mientras la
  página sigue abierta.
- **Un curso listo por elemento** — un curso normal con una actividad de
  *Herramienta externa* (LTI 1.3) que usa la herramienta del catálogo y se abre
  como diga el catálogo: como diga la herramienta, en una ventana nueva o
  incrustada en la página del curso.
- **Finalización, si la quieres** — seguimiento de finalización en los cursos
  creados y finalización de la actividad por calificación cuando la herramienta
  LTI devuelve las notas.
- **Compartir mis cursos** — el sitio hace de catálogo para otros sitios Moodle:
  una categoría de cursos publicados como herramienta LTI, con un token de
  servicio web por sitio cliente.
- **Panel de gestión** — pestañas Catálogos, Uso y estadísticas, Registro de
  errores, Auditoría, Ajustes y Salud (ver *Panel de gestión* más abajo).
- **Moodle Workplace** — catálogos abiertos a todos los tenants o solo a
  algunos, que usa el administrador de cada tenant. Nada de esto aparece en
  Moodle LMS.

## 🧭 Casos de uso

### Un sitio central de contenidos que da servicio a varios campus

Una organización crea sus cursos una sola vez en un sitio de contenidos, los
publica como herramientas LTI y activa *Compartir mis cursos*. Cada campus añade
ese sitio como catálogo Moodle, busca en él e importa los cursos que necesita. El
alumnado abre el contenido en el sitio de contenidos mediante LTI 1.3, así que se
mantiene al día en un solo lugar.

### Socios que comparten sus catálogos

Varias organizaciones ofrecen parte de sus cursos desde sus propios sitios
Moodle. Un sitio crea un catálogo para cada una, con su logotipo y su color, y
los abre todos desde el mismo selector de catálogos.

### Un sitio de contenidos donde no se puede instalar nada

El sitio que tiene el contenido no puede instalar plugins. Su administrador añade
un campo personalizado de curso con el UUID de cada curso publicado como
herramienta LTI y crea un token de servicios web. Un catálogo Moodle en modo
*Solo el core de Moodle* lee los cursos con los servicios web del propio Moodle.

### Cursos de un proveedor de contenidos como GoodHabitz

Una organización que trabaja con GoodHabitz instala el conector **GoodHabitz by
Tresipunt** y crea un catálogo con su clave del API. Su equipo busca los cursos de
GoodHabitz desde Moodle, con sus filtros, e importa los que necesita. El API de
GoodHabitz devuelve el catálogo entero, así que el conector guarda una copia en la
caché de Moodle y lo filtra y pagina en Moodle.

### Un proveedor de contenidos con su propio catálogo

Un proveedor de contenidos de formación escribe un conector: un subplugin que
busca en su catálogo, enumera sus filtros y dice cómo se lanza cada elemento. Sus
clientes tienen las pantallas de catálogo, importación y panel sin que nadie
tenga que construirlas. Si su API no filtra, el conector lee el catálogo entero y
Tresipunt Market lo pagina; si filtra, el conector le pasa los filtros y pagina
allí.

## ⚙️ Cómo funciona

- **Conector, catálogo, contenido.** Un conector es un subplugin en
  `local/tresipuntmarket/provider/<nombre>/`. Un catálogo es una fila de
  `local_tresipuntmarket_catalog`, y el conector siempre se usa a través de un
  catálogo. Las páginas y los servicios web identifican cada contenido como
  `<catalogid>:<contentid>`.
- **Entrada.** `/local/tresipuntmarket/` muestra los catálogos activos que el
  usuario puede usar, con su logotipo, su proveedor y el último número conocido
  de cursos e idiomas (el selector nunca llama a la fuente). Con un solo
  catálogo, lo abre directamente; sin ninguno, avisa de que no hay ningún
  catálogo conectado.
- **Importación.** El plugin vuelve a leer del conector cada contenido elegido,
  comprueba la herramienta LTI del catálogo y los permisos del usuario en la
  categoría, y crea el curso, sus actividades y una fila de uso en una sola
  transacción: si algo falla, no queda nada. La imagen del curso se descarga
  antes (JPG, PNG o GIF de hasta 5 MB); si no sirve, el curso se crea sin ella y
  con un aviso.
- **Caché.** Cuando un conector devuelve su catálogo entero (el conector Moodle
  en modo *Solo el core de Moodle*), se guarda en la caché de Moodle durante el
  **Tiempo de caché** del catálogo (1 hora por defecto; 0 la desactiva). Guardar
  el catálogo o purgar las cachés de Moodle la vacía.
- **Comprobaciones.** El plugin y cada conector declaran sus comprobaciones con
  la Check API de Moodle: salen en la pestaña Salud y en **Informes › Estado del
  sistema**.
- **Datos.** Cuatro tablas: `local_tresipuntmarket_catalog` (catálogos, con las
  claves y los tokens cifrados con la API de cifrado de Moodle),
  `local_tresipuntmarket_cat_tenant` (tenants de Workplace de un catálogo),
  `local_tresipuntmarket_import` (cursos creados desde un catálogo, para el uso)
  y `local_tresipuntmarket_errorlog` (registro de errores). La tarea programada
  `\local_tresipuntmarket\task\cleanup_errorlog` borra cada noche los errores
  antiguos. La auditoría lee el registro estándar de Moodle y no tiene tabla
  propia.
- **Los cursos son tuyos.** Son cursos normales de Moodle: renombrarlos,
  ocultarlos o borrarlos después queda en tus manos. Desactivar o borrar el
  catálogo no los toca.

### Permisos

| Capacidad | Qué permite | Se da por defecto a |
|---|---|---|
| `local/tresipuntmarket:view` | Abrir los catálogos y buscar en ellos | Ningún rol (en Workplace, *administrador de tenant*) |
| `local/tresipuntmarket:manage` | Importar: crear cursos desde un catálogo. Además exige `moodle/course:create`, `moodle/course:manageactivities` y `mod/lti:addinstance` en la categoría de destino | Ningún rol (en Workplace, *administrador de tenant*) |
| `local/tresipuntmarket:managecatalogs` | El panel de gestión: catálogos (direcciones y claves), errores, auditoría y salud. `RISK_CONFIG` | Ningún rol |
| `local/tresipuntmarket:consume` | Para el usuario del token de un sitio cliente: leer los cursos que comparte este sitio | Ningún rol |

Sin cambiar nada, solo los administradores del sitio usan Tresipunt Market; la
pestaña Salud lo indica.

### El conector Moodle

`tresipuntmarket_moodle`, en `provider/moodle/`, usa otros sitios Moodle como
catálogos. Cada sitio remoto es un catálogo (**Panel › Catálogos › Nuevo
catálogo › Moodle**) con estos campos de conexión:

| Campo | Qué poner | Por defecto |
|---|---|---|
| **URL del sitio Moodle** | La dirección del sitio remoto, como en su `$CFG->wwwroot`, sin `/login` ni `/my` | — |
| **Token** | Un token de servicios web del sitio remoto. Se guarda cifrado y no se vuelve a mostrar | — |
| **Catálogo del sitio remoto** | El modo (abajo) | *Tresipunt Market en el sitio remoto* |
| **Nombre corto del campo del UUID** | Modo *Solo el core de Moodle*: el campo personalizado de curso que tiene el UUID | `tmarket_uuid` |
| **Espera máxima (segundos)** | Lo que puede tardar cada llamada al sitio remoto | 20 |

Dos modos, a elegir en cada catálogo:

- **Tresipunt Market en el sitio remoto (recomendado)** — el sitio remoto tiene
  este plugin con *Compartir mis cursos* activado, y el token es de su servicio
  web «Tresipunt Market». El sitio remoto busca y pagina sus cursos compartidos.
- **Solo el core de Moodle** — el sitio remoto no instala nada. El conector lee
  sus cursos con `core_course_get_courses_by_field` (el servicio del token
  también necesita `core_webservice_get_site_info`), los guarda en la caché y
  busca en ellos aquí. Enumera los cursos visibles cuyo campo personalizado
  tiene un UUID válido de su publicación LTI; su idioma solo llega si el usuario
  del token tiene `moodle/course:view` en su categoría.

Para preparar el sitio remoto en *Solo el core de Moodle*:

1. En **Administración del sitio › Cursos › Campos personalizados del curso**,
   crea un campo de texto corto con el nombre corto del catálogo (`tmarket_uuid`
   por defecto) y **Visible para: Todos**: `core_course_get_courses_by_field`
   solo devuelve los campos que ve todo el mundo. Ponle una descripción para
   quien lo rellene, por ejemplo: «Copia aquí el `id` que Moodle da a este curso
   al publicarlo como herramienta LTI, en Curso › Más › Publicado como
   herramientas LTI. No te lo inventes».
2. Publica como herramienta LTI 1.3 cada curso que quieras ofrecer (**Curso ›
   Más › Publicado como herramientas LTI**) y copia en el campo el valor que
   sigue a `id=` en sus *Propiedades personalizadas*.

El UUID no lo elige nadie: Moodle lo genera al publicar el curso, y la actividad
LTI lo devuelve en cada lanzamiento para que `enrol_lti` encuentre la
publicación. Un curso con el campo vacío o sin forma de UUID no sale en el
catálogo; uno con el UUID de otra publicación, o de una borrada, sale pero no se
abre.

En los dos modos:

- Importa cursos enteros, siempre como cursos de actividad única: la actividad
  LTI lanza el curso remoto con el parámetro personalizado `id=<uuid>`, que es
  como lo encuentra *Publicar como herramienta LTI* (`enrol_lti`). Los filtros
  son idioma, categoría y duración, del campo personalizado opcional
  `tmarket_duration` del curso remoto (en minutos); un curso sin él no sale al
  elegir una duración. En el modo origen, el filtro de duración necesita
  Tresipunt Market 2.0.0 en el sitio remoto: con uno anterior no se ofrece.
- **Probar conexión** dice cuántos cursos ve el catálogo o, si algo falla, qué
  hay que arreglar y en qué sitio.
- La herramienta LTI 1.3 se configura una vez por pareja de sitios, en las
  pantallas LTI del propio Moodle: en el sitio remoto, *Publicar como herramienta
  LTI › Registro de herramientas*; en este sitio, la herramienta de *Gestionar
  herramientas* de la Herramienta externa, que se elige en el catálogo. El
  plugin no la registra. Una comprobación de Salud confirma que la herramienta
  lanza `<URL del catálogo>/enrol/lti/launch.php`, y la ayuda LTI de la pestaña
  Salud enseña qué dato va de un sitio a otro y cuál falta.
- Las llamadas van por el cURL de Moodle: el token viaja en el cuerpo del POST
  (nunca en la URL), los certificados HTTPS se verifican y se aplica la lista de
  hosts bloqueados de cURL del sitio.

### Compartir mis cursos (origen)

El papel de origen forma parte del propio `local_tresipuntmarket`: cualquier
sitio con el plugin puede compartir sus cursos. El conector Moodle solo hace
falta en el sitio que importa.

1. **Panel › Ajustes › Compartir mis cursos**: activa **Ofrecer cursos a otros
   Moodles** y elige la **Categoría que se comparte**.
2. Publica cada curso con *Publicar como herramienta LTI* (LTI 1.3, el curso
   entero). Se ofrece un curso cuando es visible, está en la categoría compartida
   o en una de sus subcategorías, y su inscripción LTI está activada y dentro de
   sus fechas de matriculación. Las actividades publicadas sueltas no se ofrecen.
3. Para cada sitio cliente, un usuario con un rol que permita
   `local/tresipuntmarket:consume` en el contexto del sistema, y un token del
   servicio web **«Tresipunt Market»** para ese usuario (**Crear un token**).
   Con un token por cliente, puedes quitarle el acceso a uno sin tocar a los
   demás.
4. Envía al cliente la dirección del sitio, su token y los datos LTI. El cliente
   crea un catálogo Moodle en modo *Tresipunt Market en el sitio remoto*.

El servicio web «Tresipunt Market» (nombre corto `local_tresipuntmarket`) se
instala activado, con `core_webservice_get_site_info` y las tres funciones de
origen, que solo responden si *Compartir mis cursos* está activado y el usuario
tiene `:consume`. Con *Compartir mis cursos* activado, Salud comprueba todo lo
demás: servicios web, REST, el servicio, la inscripción y la autenticación LTI,
la categoría con cursos publicados y un rol con `:consume` asignado a algún
usuario. **Acceso de otros Moodles** enumera los tokens de ese servicio (sitio
cliente, usuario, último acceso, caducidad) con **Revocar**; nunca muestra el
valor de un token.

## 📋 Requisitos

| Requisito | Versión |
|---|---|
| Moodle | 4.5 o posterior (`requires` 2024100705). Ramas soportadas que declara `version.php`: 4.5 – 5.3 |
| Moodle Workplace | El mismo código; el ámbito por tenants solo aparece si Workplace está instalado |
| PHP | 8.1+ |
| Otros plugins | Ninguno. Al menos un conector: el conector Moodle va incluido |
| En el sitio que importa | Una *Herramienta externa* (LTI 1.3) de sitio para cada catálogo |
| En un sitio Moodle remoto | Servicios web y REST, *Publicar como herramienta LTI* (`enrol_lti`) y la autenticación LTI (`auth_lti`) activados, y un token. Además, o Tresipunt Market con *Compartir mis cursos*, o un campo personalizado de curso con el UUID (modo *Solo el core de Moodle*) |

## 🚀 Instalación

1. Copia el código en `local/tresipuntmarket/` (en Moodle 5.1 y posteriores,
   `public/local/tresipuntmarket/`), o sube el ZIP con el instalador de
   extensiones de Moodle (**Administración del sitio › Extensiones**). El
   conector Moodle va dentro, en `provider/moodle/`. Cualquier otro conector se
   instala aparte en `provider/<nombre>/`, como `tresipuntmarket_goodhabitz`
   (GoodHabitz by Tresipunt), que no forma parte de este plugin.
2. Completa la instalación desde **Administración del sitio › Notificaciones**
   (o por CLI: `php admin/cli/upgrade.php --non-interactive`).
3. Purga las cachés (**Administración del sitio › Desarrollo › Purgar cachés**
   o `php admin/cli/purge_caches.php`).
4. Da `local/tresipuntmarket:view` y `local/tresipuntmarket:manage` a los roles
   que vayan a importar cursos, y `local/tresipuntmarket:managecatalogs` a quien
   gestione los catálogos sin ser administrador del sitio.
5. Crea la herramienta LTI 1.3 y el primer catálogo en el panel de gestión, y
   prueba su conexión.

Actualizar desde la 1.0.x crea las cuatro tablas; un conector que tenía ajustes
globales los pasa a un primer catálogo en su propia actualización.

| Qué | Dónde | Quién |
|---|---|---|
| Panel de gestión | **Administración del sitio › Extensiones › Extensiones locales › Tresipunt Market › Panel de gestión**, o `/local/tresipuntmarket/panel/` | `:managecatalogs` |
| Buscar e importar | `/local/tresipuntmarket/`. La entrada de menú **Buscar contenido**, en la misma categoría, la ven los usuarios con `:view` en el contexto del sistema | `:view` (`:manage` para importar) |
| Ajustes | **Panel › Ajustes**, o la página de ajustes del plugin en **… › Tresipunt Market** | `moodle/site:config` |
| Panel de un tenant (Workplace) | Ajustes de la categoría del tenant › **Tresipunt Market: catálogos y uso** | Administrador del tenant |

## 🔧 Configuración

### Ajustes generales

En la pestaña **Ajustes** del panel, o en la página de ajustes del plugin, en
**Administración del sitio › Extensiones › Extensiones locales › Tresipunt
Market**:

| Sección | Ajuste | Por defecto | Efecto |
|---|---|---|---|
| Catálogo | **Cursos por página** (`perpage`) | 9 | Cursos en cada página de resultados |
| | **Cursos por selección** (`limit`) | 10 | Máximo de cursos que se crean de una vez; 0 es sin límite |
| Finalización | **Seguimiento de finalización en los cursos que se creen** (`enablecompletiononimport`) | Desactivado | La actividad se completa al verla, y el curso se completa con ella |
| | **Completar por calificación** (`enablegradecompletion`) | Desactivado | Completa la actividad al llegar a la nota para aprobar. Solo si la herramienta LTI devuelve las notas; si no, se completa al verla |
| | **Nota para aprobar** (`minimumpassinggrade`) | 50 | Sobre 100, con punto para los decimales. Solo se usa con *Completar por calificación* |
| Importación | **Formatos disponibles** (`import_formats`) | *Secciones personalizadas* (`topics`) | Formatos que se ofrecen cuando un conector importa cursos de varias actividades. El conector Moodle no los usa |
| Registro de errores | **Retención del registro de errores (días)** (`errorretention`) | 90 | De 1 a 365. La tarea programada borra cada noche los errores más antiguos |
| Compartir mis cursos | **Ofrecer cursos a otros Moodles** (`share_enabled`) | Desactivado | Convierte el sitio en un catálogo para otros sitios |
| | **Categoría que se comparte** (`share_category`) | Ninguna | Se ofrecen sus cursos visibles y los de sus subcategorías |
| | **Acceso de otros Moodles** | — | Tokens de los sitios cliente, con **Crear un token** y **Revocar** |

Los conectores con página de ajustes propia la añaden en **Proveedores de
contenido**, dentro de la misma categoría. El conector Moodle no tiene: su
conexión va en cada catálogo.

### Catálogos

**Panel › Catálogos › Nuevo catálogo**: elige el proveedor y rellena el
formulario.

| Sección | Campo | Qué hace |
|---|---|---|
| Identidad | **Nombre** | El nombre que ve quien busca |
| | **Descripción corta** | Sale bajo el nombre, en la cabecera del catálogo y de los pasos de la importación. HTML con enlaces, hasta 160 caracteres de texto, con las variables `{limit}` (cursos por importación), `{name}` (el catálogo) y `{site}` (tu sitio) |
| | **Nombre en la cabecera** | Muestra el nombre bajo el logotipo. Activado por defecto; desactívalo si el logotipo ya lo dice (los lectores de pantalla lo siguen leyendo) |
| | **Logotipo del catálogo** | PNG, WebP, JPG o GIF de hasta 512 KB. Sin él, el logotipo del conector (el de Moodle en un catálogo Moodle) |
| | **Color primario** | `#rrggbb` para los botones, enlaces y paginación de las páginas del catálogo, con vista previa y aviso de contraste AA. Vacío: el naranja de Tresipunt, `#F84015` |
| Ámbito (solo Workplace) | **Quién lo usa** | Todos los tenants, o solo los tenants elegidos |
| Conexión | Campos del conector | Dirección, clave o token y opciones del conector. Las claves y los tokens se guardan cifrados y no se vuelven a mostrar: deja el campo vacío para conservarlos. Si cambia la dirección, hay que volver a escribirlos: los guardados nunca se envían a otra dirección. **Probar conexión** los comprueba antes de guardar |
| | **Tiempo de caché** | Cuánto se guardan los cursos del catálogo antes de volver a pedirlos a la fuente. 1 hora por defecto; con 0 se pregunta siempre |
| Herramienta LTI | **Herramienta LTI** | Obligatoria: una herramienta LTI 1.3 de sitio |
| | **Cómo se abren los cursos** | *Como diga la herramienta LTI (recomendado)*, *Ventana nueva* o *Incrustado en la página del curso*. Se aplica a la actividad de cada curso que se crea; el profesorado puede cambiarlo después en los ajustes de la actividad. Elige *Ventana nueva* para las fuentes que no se dejan incrustar |
| Estado | **Activo** | Un catálogo activo sale en el buscador y se comprueba en Salud |

Desactivar un catálogo lo saca del buscador. Borrarlo pide confirmación y dice
cuántos cursos se importaron de él: siguen funcionando, pero dejan de contar
como su uso. La herramienta LTI no se toca.

## 🛒 Uso

1. **Elige un catálogo.** *¿De qué catálogo quieres traer cursos?* muestra una
   tarjeta por catálogo con su logotipo, su proveedor, su descripción y el último
   número conocido de cursos e idiomas.
2. **Busca y selecciona.** Buscador, filtros y páginas de resultados. Cada
   tarjeta dice si el contenido ya se usa en cursos del sitio (*En N cursos*, con
   la lista). **Añadir** pone el curso en la selección, hasta *Cursos por
   selección*; la selección se guarda en la pestaña del navegador, una por
   catálogo.
3. **Importa.** La categoría donde se crearán los cursos (solo aquellas en las
   que el usuario puede crear cursos; en Workplace, las de su tenant) y, si el
   conector los ofrece, el tipo de importación (*Actividad única* o *Varias
   actividades*) y el formato del curso, para todos los cursos o curso a curso.
4. **Crea.** Los cursos se crean uno a uno desde la página, que tiene que seguir
   abierta. Cada uno termina en *Creado*, con **Ir al curso**, o en un error, con
   **Reintentar**.

Cada curso importado es visible, está en la categoría elegida, lleva el nombre,
la descripción y la imagen del contenido, y tiene una actividad de *Herramienta
externa* (LTI 1.3) calificada sobre 100 que usa la herramienta del catálogo. La
finalización sigue los ajustes de arriba.

## 📊 Panel de gestión

`/local/tresipuntmarket/panel/`, para `local/tresipuntmarket:managecatalogs`. Se
abre en **Catálogos**.

| Pestaña | Qué muestra |
|---|---|
| **Catálogos** | Cada catálogo con su estado, cursos importados, última importación y última prueba de conexión, con filtro por estado. **Nuevo catálogo**, editar, probar, activar o desactivar, abrir en el buscador y borrar. La guía *¿Cómo funciona Tresipunt Market?* explica los dos papeles |
| **Uso y estadísticas** | Cursos importados por catálogo, contenidos más usados y últimas importaciones, por periodo (Siempre, Últimos 30 días, Este año), con descarga |
| **Registro de errores** | Errores de conexión, de la API del proveedor, de despliegue, de imagen y de la herramienta LTI. Filtros (catálogo, también *Sin catálogo*; tipo; desde; hasta), **Descargar CSV**, y **Vaciar el registro** o, con filtros, **Borrar estos N errores**, tras una página de confirmación. El mismo error del mismo catálogo se anota una vez por hora: el registro dice que algo falla y desde cuándo. Nunca guarda claves ni tokens |
| **Auditoría** | Quién ha hecho qué en los últimos 12 meses, según el registro estándar de Moodle: catálogos creados, cambiados, borrados o probados, cursos importados o fallidos, registro de errores vaciado y ajustes cambiados (una clave o un token solo como cambiado, nunca su valor). Filtros (catálogo, usuario, acción, desde, hasta) y **Descargar CSV**. No se vacía desde el panel; cuánto dura lo decide la conservación del registro estándar (`loglifetime`) |
| **Ajustes** | Los ajustes generales (exige `moodle/site:config`) |
| **Salud** | Qué falla o qué falta, cada cosa con **Arreglar** y *Cómo se arregla*: permisos, limpieza del registro de errores, cron, *Compartir mis cursos* y, para cada catálogo activo, conexión, herramienta LTI, errores de las últimas 24 horas y las comprobaciones propias del conector. **Comprobar ahora** vuelve a probar todos los catálogos activos |

Las fechas se leen *Hoy, 09:58* y *Ayer, 11:15*, y los números llevan el
separador de miles del idioma del usuario, aquí y en las páginas del buscador
(*Mostrando 1–9 de 3.147 resultados*).

En Moodle Workplace, el administrador de un tenant abre el panel desde los
ajustes de la categoría de su tenant y solo ve **Catálogos** (en consulta) y
**Uso y estadísticas**, los dos limitados a su tenant.

## 🗑️ Desinstalación

Desinstala el plugin desde la lista de extensiones (**Administración del sitio ›
Extensiones**); Moodle desinstala con él sus conectores y borra sus tablas
(catálogos, uso y registro de errores), sus ajustes y sus servicios web. Los
cursos y actividades que creó son cursos normales de Moodle y se quedan en el
sitio, igual que las herramientas LTI.

## 🔒 Privacidad

El plugin guarda quién importó cada curso (uso), quién estaba trabajando cuando
ocurrió un error (registro de errores) y quién cambió por última vez cada
catálogo, todo en el contexto del sistema, y lo declara con la Privacy API. Ante
una petición de borrado, se borran los errores del usuario y se le quita de las
filas de uso y de los catálogos, que se quedan. Los conectores leen los
catálogos sin enviar datos de usuarios: el conector Moodle solo envía al sitio
remoto las palabras que se escriben en la búsqueda. Los datos del alumnado solo
llegan a la fuente cuando un alumno abre una actividad importada, mediante la
actividad LTI 1.3 estándar de Moodle, que los declara en sus propios metadatos de
privacidad.

## 🛠️ Desarrollo

Un conector es un subplugin del tipo `tresipuntmarket` en `provider/<nombre>/`,
con el componente `tresipuntmarket_<nombre>`. Su clase principal,
`\tresipuntmarket_<nombre>\<nombre>`, extiende `\local_tresipuntmarket\provider`
(`classes/provider.php`) y siempre se construye con su catálogo. Implementa
`search()`, `get_contents_by_ids()` y `get_available_filters()`, y puede definir
sus campos de conexión (`get_config_definition()`), sus tipos de importación
(`get_import_types()`), los parámetros personalizados LTI
(`get_lti_custom_parameters()`), las actividades de cada curso
(`get_deploy_activities()`), la prueba de conexión (`test_connection()`), sus
comprobaciones (`get_status_checks()`) y si admite varios catálogos
(`supports_multiple_catalogs()`). El conector Moodle, en `provider/moodle/`, es
un ejemplo completo; [`provider/README.md`](provider/README.md) explica cómo
instalar otro.

Para el filtro de duración, `get_available_filters()` da cuántos contenidos de
la búsqueda duran cada número de segundos (0 los que no tienen duración), sea
cual sea la duración elegida, o `null` si el conector no puede filtrar por
duración; Tresipunt Market dibuja las mismas barras para todos los conectores.
`search()` deja los contenidos que acepta `search_filter::matches_duration()`.

| Servicio web | Para qué | Capacidad |
|---|---|---|
| `local_tresipuntmarket_content_search` | Buscar en un catálogo con filtros y paginación (AJAX) | `:view` |
| `local_tresipuntmarket_content_items` | Leer los contenidos seleccionados (AJAX) | `:view` |
| `local_tresipuntmarket_content_deploy` | Crear un curso (AJAX) | `:manage` y `moodle/course:create` |
| `local_tresipuntmarket_catalog_test_connection` | Probar un catálogo, guardado o desde su formulario (AJAX) | `:managecatalogs` |
| `local_tresipuntmarket_origin_get_status`, `local_tresipuntmarket_origin_search_courses`, `local_tresipuntmarket_origin_get_courses` | *Compartir mis cursos*: estado, búsqueda y cursos por UUID, para los sitios cliente (REST) | `:consume` |

Eventos: `catalog_created`, `catalog_updated`, `catalog_deleted`,
`catalog_connection_tested`, `course_imported`, `import_failed` y
`errorlog_cleared`.

Los tests de PHPUnit están en `tests/` y `provider/moodle/tests/`. El CI pasa
`moodle-plugin-ci` en GitHub Actions (`.github/workflows/ci.yml`) y en Bitbucket
Pipelines (`bitbucket-pipelines.yml`).

```bash
# JavaScript, después de cambiar algo en amd/src/ (desde esta carpeta)
npx grunt amd
```

Cambios por versión: [CHANGES.md](CHANGES.md).

## 📄 Licencia

[GNU GPL v3 o posterior](https://www.gnu.org/copyleft/gpl.html) — 2025-2026 [Tresipunt](https://tresipunt.com) (contacte@tresipunt.com)

---

<p align="center">
  <a href="https://tresipunt.com"><img src="pix/tresipunt_logo.png" alt="Tresipunt" height="100"></a>
</p>
