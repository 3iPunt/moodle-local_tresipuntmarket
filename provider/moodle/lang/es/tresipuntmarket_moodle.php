<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here 'es'.
 *
 * @package     tresipuntmarket_moodle
 * @category    string
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['catalog_desc'] = 'Cursos de otro sitio Moodle. Se conecta con un token de servicio web de ese sitio y abre cada curso desde allí, así el alumnado lo hace sin salir de este sitio.';
$string['check_remotestatus'] = 'Acceso de este sitio al Moodle de {$a}';
$string['check_remotestatus_expired'] = 'El acceso de este sitio al sitio remoto caducó el {$a}: pide a su administrador que lo renueve y escribe el token nuevo en el catálogo.';
$string['check_remotestatus_expiring'] = 'El acceso de este sitio al sitio remoto caduca el {$a->date} ({$a->days} días): pide a su administrador que lo renueve y escribe el token nuevo en el catálogo.';
$string['check_remotestatus_frames'] = 'El catálogo abre los cursos dentro de la página, pero el sitio remoto no permite incrustar en marcos: cada curso muestra un enlace para abrirlo en una ventana nueva.';
$string['check_remotestatus_help'] = 'Según la última prueba de conexión del catálogo. Para renovar el acceso, el administrador del sitio remoto lo renueva en Proveedor de catálogo › Clientes y te da el token nuevo. Para los marcos, abre los cursos en una ventana nueva («Cómo se abren los cursos», en el catálogo) o pide al sitio remoto que permita incrustar en marcos.';
$string['check_remotestatus_none'] = 'Aún no hay nada que comprobar: prueba la conexión del catálogo. Un sitio remoto anterior al proveedor de catálogo no lo dice.';
$string['check_remotestatus_ok'] = 'El acceso de este sitio no caduca pronto y los cursos se abren como pide el catálogo. Última prueba: {$a}.';
$string['check_remotestatus_problem'] = 'El acceso al Moodle remoto necesita atención';
$string['check_remotetool'] = 'La herramienta LTI de {$a} abre su sitio Moodle';
$string['check_remotetool_help'] = 'En el sitio remoto, publica los cursos con la inscripción LTI y registra este sitio en Administración del sitio › Extensiones › Matriculaciones › Publicar como herramienta LTI › Registro de herramientas. Después, aquí, elige en el catálogo la herramienta LTI que ha creado ese registro. La URL de la herramienta tiene que ser {$a}.';
$string['check_remotetool_notool'] = 'El catálogo aún no tiene herramienta LTI.';
$string['check_remotetool_ok'] = 'La herramienta LTI {$a->tool} abre {$a->url}.';
$string['check_remotetool_other'] = 'La herramienta LTI {$a->tool} abre {$a->toolurl}, no {$a->url}: los cursos de este catálogo se abrirían en otro sitio.';
$string['check_remotetool_problem'] = 'La herramienta LTI del catálogo no abre su sitio Moodle';
$string['connection_note_expiry'] = 'El acceso de este sitio caduca el {$a->date} ({$a->days} días): pide al administrador del sitio remoto que lo renueve y escribe aquí el token nuevo.';
$string['connection_note_forcelogin'] = 'El sitio remoto exige identificarse para ver cualquier cosa, así que las imágenes de los cursos no se verán ni se copiarán.';
$string['connection_note_frames'] = 'El sitio remoto no se puede incrustar en marcos, así que cada curso se abre desde un enlace «Abrir herramienta». Activa allí «Permitir incrustar en marcos» (Administración del sitio › General › Seguridad › Seguridad HTTP).';
$string['connection_note_invalid'] = '{$a} cursos tienen en el campo un valor que no es un UUID, así que se dejan fuera.';
$string['connection_note_nolang'] = 'Ningún curso trae su idioma, así que el catálogo no filtrará por idioma. El sitio remoto solo da el idioma forzado de un curso a quien puede entrar en él: da al usuario del token moodle/course:view en la categoría de los cursos.';
$string['connection_ok_core'] = 'La conexión funciona: {$a->site} tiene {$a->count} cursos con el campo {$a->field}.';
$string['connection_ok_core_none'] = 'La conexión funciona, pero ningún curso visible de {$a->site} tiene el campo {$a->field} relleno, o el usuario del token no lo ve. Copia en él el UUID de cada curso publicado con la inscripción LTI y haz que el campo sea visible para todos.';
$string['connection_ok_origin'] = 'La conexión funciona: {$a->site} comparte {$a->count} cursos.';
$string['connection_ok_origin_none'] = 'La conexión funciona, pero {$a->site} aún no comparte ningún curso. En ese sitio, publica los cursos de la categoría compartida en Participantes › Métodos de matriculación › Publicar como herramienta LTI (LTI 1.3) y comprueba que son visibles.';
$string['deploy_desc'] = 'Cada curso se crea aquí con una actividad que abre el curso del otro sitio. Deja esta página abierta hasta que termine.';
$string['deploy_title'] = 'Creando tus cursos';
$string['error_access'] = 'El usuario del token no puede usar los servicios web del sitio remoto. Allí, comprueba que el servicio externo del token está activado y que el usuario tiene el permiso webservice/rest:use.';
$string['error_blocked'] = 'Este sitio no permite conectar con {$a} (Administración del sitio › General › Seguridad › Seguridad HTTP › Lista de hosts bloqueados de cURL).';
$string['error_consume'] = 'Al usuario del token le falta el permiso local/tresipuntmarket:consume en el sitio remoto. Dale un rol con ese permiso en el contexto del sistema.';
$string['error_function'] = 'El token no puede usar {$a}. Añade la función al servicio externo del token en el sitio remoto (Administración del sitio › Servidor › Servicios web › Servicios externos).';
$string['error_http'] = '{$a->host} ha respondido HTTP {$a->code}: la URL no lleva a un sitio Moodle. Usa la dirección del sitio, sin /login ni /my.';
$string['error_missingfunctions'] = 'Al servicio externo del token le falta {$a}. Añádelas en el sitio remoto (Administración del sitio › Servidor › Servicios web › Servicios externos).';
$string['error_missingorigin'] = 'El token no es del servicio «Tresipunt Market»: le falta {$a}. Si el sitio remoto tiene Tresipunt Market, crea allí el token de ese servicio (Ajustes › Compartir mis cursos › Crear un token); si no, usa el modo «Solo el core de Moodle».';
$string['error_nofunction'] = 'El sitio remoto no tiene {$a}. Comprueba que su versión de Moodle es la 4.5 o posterior.';
$string['error_noorigin'] = 'El sitio remoto no tiene Tresipunt Market (falta {$a}). Instálalo allí y activa Compartir mis cursos, o usa el modo «Solo el core de Moodle».';
$string['error_notconfigured'] = 'El catálogo no tiene URL o token. Escríbelos en los ajustes del catálogo.';
$string['error_notjson'] = 'La respuesta de {$a} no es la de los servicios web de Moodle. Revisa la URL: la dirección del sitio, sin /login ni /my.';
$string['error_permission'] = 'Al usuario del token le falta un permiso en el sitio remoto: {$a}';
$string['error_remote'] = 'El sitio remoto ha respondido con un error: {$a}';
$string['error_remote_client_expired'] = 'El acceso de este sitio al sitio remoto ha caducado. Pide a su administrador que lo renueve y escribe aquí el token nuevo.';
$string['error_remote_client_pending'] = 'El sitio remoto espera el registro LTI de este sitio. Abre la URL de registro del kit de acceso en Administración del sitio › Extensiones › Módulos de actividad › Herramienta externa › Administrar herramientas, o pide a su administrador una nueva si ya no funciona.';
$string['error_remote_client_revoked'] = 'El sitio remoto ha revocado el acceso de este sitio. Pide a su administrador un acceso nuevo.';
$string['error_remote_client_suspended'] = 'El sitio remoto ha suspendido el acceso de este sitio. Pide a su administrador que lo reactive.';
$string['error_remote_clientinactive'] = 'El sitio remoto no deja ahora a este sitio leer su catálogo: {$a}';
$string['error_remote_lti'] = 'El sitio remoto tiene desactivada la inscripción LTI o la autenticación LTI, así que sus cursos no se pueden abrir desde aquí. Activa las dos allí, en Administración del sitio › Extensiones › Matriculaciones y › Autenticación.';
$string['error_remote_nocategory'] = 'El sitio remoto comparte sus cursos, pero no tiene categoría elegida o ya no existe. Elígela allí, en los ajustes de Tresipunt Market › Compartir mis cursos.';
$string['error_remote_notsharing'] = 'El sitio remoto no comparte sus cursos. Activa allí Compartir mis cursos, en los ajustes de Tresipunt Market.';
$string['error_rest'] = 'Los servicios web o el protocolo REST están desactivados en {$a}. Actívalos en Administración del sitio › Servidor › Servicios web › Vista general.';
$string['error_servicedisabled'] = 'El servicio externo del token está desactivado en el sitio remoto, o el usuario del token no es uno de sus usuarios autorizados.';
$string['error_timeout'] = '{$a->host} no ha respondido en {$a->seconds} s. Comprueba que el sitio funciona o sube la espera máxima.';
$string['error_tls'] = 'El certificado de {$a} no es válido para este sitio, así que se rechaza la conexión. El sitio remoto necesita un certificado en el que confíe este servidor.';
$string['error_token'] = 'El token no es válido o ha caducado. Crea uno nuevo en el sitio remoto.';
$string['error_unreachable'] = 'No responde ningún sitio Moodle en {$a}. Revisa la URL y que este servidor puede llegar a ella.';
$string['import_desc'] = 'Elige la categoría de los cursos nuevos. Cada uno lleva una actividad que abre el curso del otro sitio.';
$string['import_title'] = 'Dónde van los cursos';
$string['mode'] = 'Catálogo del sitio remoto';
$string['mode_core'] = 'Solo el core de Moodle: un campo personalizado del curso con el UUID';
$string['mode_help'] = 'Con Tresipunt Market en el sitio remoto, aquí salen los cursos que comparte. Sin él, solo los cursos cuyo campo personalizado tiene el UUID de su publicación LTI.';
$string['mode_origin'] = 'Tresipunt Market en el sitio remoto (recomendado)';
$string['plugin_desc'] = 'Elige <strong>hasta {$a} cursos</strong> del otro sitio Moodle y añádelos al tuyo: el alumnado los hace aquí y el contenido sigue allí.';
$string['plugin_subtitle'] = 'Cursos de otro sitio Moodle';
$string['pluginname'] = 'Moodle';
$string['privacy:metadata:moodle_remote'] = 'Para mostrar e importar los cursos de otro sitio Moodle, el conector llama a sus servicios web con un token de ese sitio. No envía datos personales ni guarda ninguno: los cursos se abren con actividades LTI 1.3, cuya privacidad declara mod_lti.';
$string['privacy:metadata:moodle_remote:query'] = 'Las palabras escritas en la búsqueda del catálogo.';
$string['timeout'] = 'Espera máxima (segundos)';
$string['timeout_help'] = 'Tiempo que puede tardar cada llamada al sitio remoto antes de fallar.';
$string['token'] = 'Token';
$string['url'] = 'URL del sitio Moodle';
$string['url_help'] = 'Dirección del sitio remoto, como en su $CFG->wwwroot: https://campus.example.com';
$string['uuidfield'] = 'Nombre corto del campo del UUID';
$string['uuidfield_help'] = 'Solo el core de Moodle: campo personalizado de curso del sitio remoto que tiene el UUID del curso publicado como herramienta LTI (el «id» de sus propiedades personalizadas, en Curso › Más › Publicado como herramientas LTI). Para que salga el idioma de los cursos, el usuario del token necesita moodle/course:view en su categoría.';
