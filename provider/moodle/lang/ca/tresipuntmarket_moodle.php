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
 * Plugin strings are defined here 'ca'.
 *
 * @package     tresipuntmarket_moodle
 * @category    string
 * @copyright   2026 Tresipunt (contacte@tresipunt.com)
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['catalog_desc'] = 'Cursos d\'un altre lloc Moodle. Es connecta amb un token de servei web d\'aquell lloc i obre cada curs des d\'allà, així l\'alumnat el fa sense sortir d\'aquest lloc.';
$string['check_remotestatus'] = 'Accés d\'aquest lloc al Moodle de {$a}';
$string['check_remotestatus_expired'] = 'L\'accés d\'aquest lloc al lloc remot va caducar el {$a}: demana al seu administrador que el renovi i escriu el token nou al catàleg.';
$string['check_remotestatus_expiring'] = 'L\'accés d\'aquest lloc al lloc remot caduca el {$a->date} ({$a->days} dies): demana al seu administrador que el renovi i escriu el token nou al catàleg.';
$string['check_remotestatus_frames'] = 'El catàleg obre els cursos dins de la pàgina, però el lloc remot no permet incrustar en marcs: cada curs mostra un enllaç per obrir-lo en una finestra nova.';
$string['check_remotestatus_help'] = 'Segons l\'última prova de connexió del catàleg. Per renovar l\'accés, l\'administrador del lloc remot el renova a Proveïdor de catàleg › Clients i et dona el token nou. Per als marcs, obre els cursos en una finestra nova («Com s\'obren els cursos», al catàleg) o demana al lloc remot que permeti incrustar en marcs.';
$string['check_remotestatus_none'] = 'Encara no hi ha res a comprovar: prova la connexió del catàleg. Un lloc remot anterior al proveïdor de catàleg no ho diu.';
$string['check_remotestatus_ok'] = 'L\'accés d\'aquest lloc no caduca aviat i els cursos s\'obren com demana el catàleg. Última prova: {$a}.';
$string['check_remotestatus_problem'] = 'L\'accés al Moodle remot necessita atenció';
$string['check_remotetool'] = 'L\'eina LTI de {$a} obre el seu lloc Moodle';
$string['check_remotetool_help'] = 'Al lloc remot, publica els cursos amb la inscripció LTI i registra aquest lloc a Administració del lloc › Connectors › Inscripcions › Publica com a eina LTI › Registre d\'eines. Després, aquí, tria al catàleg l\'eina LTI que ha creat aquest registre. L\'URL de l\'eina ha de ser {$a}.';
$string['check_remotetool_notool'] = 'El catàleg encara no té eina LTI.';
$string['check_remotetool_ok'] = 'L\'eina LTI {$a->tool} obre {$a->url}.';
$string['check_remotetool_other'] = 'L\'eina LTI {$a->tool} obre {$a->toolurl}, no {$a->url}: els cursos d\'aquest catàleg s\'obririen en un altre lloc.';
$string['check_remotetool_problem'] = 'L\'eina LTI del catàleg no obre el seu lloc Moodle';
$string['connection_note_expiry'] = 'L\'accés d\'aquest lloc caduca el {$a->date} ({$a->days} dies): demana a l\'administrador del lloc remot que el renovi i escriu-hi el token nou.';
$string['connection_note_forcelogin'] = 'El lloc remot exigeix identificar-se per veure qualsevol cosa, així que les imatges dels cursos no es veuran ni es copiaran.';
$string['connection_note_frames'] = 'El lloc remot no es pot incrustar en marcs, així que cada curs s\'obre des d\'un enllaç «Obre l\'eina». Activa-hi «Permet incrustar en marcs» (Administració del lloc › General › Seguretat › Seguretat HTTP).';
$string['connection_note_invalid'] = '{$a} cursos tenen al camp un valor que no és un UUID, així que es deixen fora.';
$string['connection_note_nolang'] = 'Cap curs porta el seu idioma, així que el catàleg no filtrarà per idioma. El lloc remot només dona l\'idioma forçat d\'un curs a qui hi pot entrar: dona a l\'usuari del token moodle/course:view a la categoria dels cursos.';
$string['connection_ok_core'] = 'La connexió funciona: {$a->site} té {$a->count} cursos amb el camp {$a->field}.';
$string['connection_ok_core_none'] = 'La connexió funciona, però cap curs visible de {$a->site} té el camp {$a->field} omplert, o l\'usuari del token no el veu. Copia-hi l\'UUID de cada curs publicat amb la inscripció LTI i fes que el camp sigui visible per a tothom.';
$string['connection_ok_origin'] = 'La connexió funciona: {$a->site} comparteix {$a->count} cursos.';
$string['connection_ok_origin_none'] = 'La connexió funciona, però {$a->site} encara no comparteix cap curs. En aquell lloc, publica els cursos de la categoria compartida a Participants › Mètodes d\'inscripció › Publica com a eina LTI (LTI 1.3) i comprova que són visibles.';
$string['deploy_desc'] = 'Cada curs es crea aquí amb una activitat que obre el curs de l\'altre lloc. Deixa aquesta pàgina oberta fins que acabi.';
$string['deploy_title'] = 'Creant els teus cursos';
$string['error_access'] = 'L\'usuari del token no pot fer servir els serveis web del lloc remot. Allà, comprova que el servei extern del token està activat i que l\'usuari té el permís webservice/rest:use.';
$string['error_blocked'] = 'Aquest lloc no permet connectar amb {$a} (Administració del lloc › General › Seguretat › Seguretat HTTP › Llista de hosts bloquejats de cURL).';
$string['error_consume'] = 'A l\'usuari del token li falta el permís local/tresipuntmarket:consume al lloc remot. Dona-li un rol amb aquest permís en el context del sistema.';
$string['error_function'] = 'El token no pot fer servir {$a}. Afegeix la funció al servei extern del token al lloc remot (Administració del lloc › Servidor › Serveis web › Serveis externs).';
$string['error_http'] = '{$a->host} ha respost HTTP {$a->code}: l\'URL no porta a un lloc Moodle. Fes servir l\'adreça del lloc, sense /login ni /my.';
$string['error_missingfunctions'] = 'Al servei extern del token li falta {$a}. Afegeix-les al lloc remot (Administració del lloc › Servidor › Serveis web › Serveis externs).';
$string['error_missingorigin'] = 'El token no és del servei «Tresipunt Market»: li falta {$a}. Si el lloc remot té Tresipunt Market, crea-hi el token d\'aquest servei (Ajustos › Comparteix els meus cursos › Crea un token); si no, fes servir el mode «Només el nucli de Moodle».';
$string['error_nofunction'] = 'El lloc remot no té {$a}. Comprova que la seva versió de Moodle és la 4.5 o posterior.';
$string['error_noorigin'] = 'El lloc remot no té Tresipunt Market (falta {$a}). Instal·la\'l allà i activa Comparteix els meus cursos, o fes servir el mode «Només el nucli de Moodle».';
$string['error_notconfigured'] = 'El catàleg no té URL o token. Escriu-los als ajustos del catàleg.';
$string['error_notjson'] = 'La resposta de {$a} no és la dels serveis web de Moodle. Revisa l\'URL: l\'adreça del lloc, sense /login ni /my.';
$string['error_permission'] = 'A l\'usuari del token li falta un permís al lloc remot: {$a}';
$string['error_remote'] = 'El lloc remot ha respost amb un error: {$a}';
$string['error_remote_client_expired'] = 'L\'accés d\'aquest lloc al lloc remot ha caducat. Demana al seu administrador que el renovi i escriu-hi el token nou.';
$string['error_remote_client_pending'] = 'El lloc remot espera el registre LTI d\'aquest lloc. Obre l\'URL de registre del kit d\'accés a Administració del lloc › Extensions › Mòduls d\'activitat › Eina externa › Gestiona les eines, o demana al seu administrador una de nova si ja no funciona.';
$string['error_remote_client_revoked'] = 'El lloc remot ha revocat l\'accés d\'aquest lloc. Demana al seu administrador un accés nou.';
$string['error_remote_client_suspended'] = 'El lloc remot ha suspès l\'accés d\'aquest lloc. Demana al seu administrador que el reactivi.';
$string['error_remote_clientinactive'] = 'El lloc remot ara no deixa aquest lloc llegir el seu catàleg: {$a}';
$string['error_remote_lti'] = 'El lloc remot té desactivada la inscripció LTI o l\'autenticació LTI, així que els seus cursos no es poden obrir des d\'aquí. Activa-les totes dues allà, a Administració del lloc › Connectors › Inscripcions i › Autenticació.';
$string['error_remote_nocategory'] = 'El lloc remot comparteix els seus cursos, però no té cap categoria triada o ja no existeix. Tria-la allà, als ajustos de Tresipunt Market › Comparteix els meus cursos.';
$string['error_remote_notsharing'] = 'El lloc remot no comparteix els seus cursos. Activa-hi Comparteix els meus cursos, als ajustos de Tresipunt Market.';
$string['error_rest'] = 'Els serveis web o el protocol REST estan desactivats a {$a}. Activa\'ls a Administració del lloc › Servidor › Serveis web › Visió general.';
$string['error_servicedisabled'] = 'El servei extern del token està desactivat al lloc remot, o l\'usuari del token no és un dels seus usuaris autoritzats.';
$string['error_timeout'] = '{$a->host} no ha respost en {$a->seconds} s. Comprova que el lloc funciona o apuja l\'espera màxima.';
$string['error_tls'] = 'El certificat de {$a} no és vàlid per a aquest lloc, així que es rebutja la connexió. El lloc remot necessita un certificat en què confiï aquest servidor.';
$string['error_token'] = 'El token no és vàlid o ha caducat. Crea\'n un de nou al lloc remot.';
$string['error_unreachable'] = 'No respon cap lloc Moodle a {$a}. Revisa l\'URL i que aquest servidor hi pot arribar.';
$string['import_desc'] = 'Tria la categoria dels cursos nous. Cadascun porta una activitat que obre el curs de l\'altre lloc.';
$string['import_title'] = 'On van els cursos';
$string['mode'] = 'Catàleg del lloc remot';
$string['mode_core'] = 'Només el nucli de Moodle: un camp personalitzat del curs amb l\'UUID';
$string['mode_help'] = 'Amb Tresipunt Market al lloc remot, aquí surten els cursos que comparteix. Sense, només els cursos el camp personalitzat dels quals té l\'UUID de la seva publicació LTI.';
$string['mode_origin'] = 'Tresipunt Market al lloc remot (recomanat)';
$string['plugin_desc'] = 'Tria <strong>fins a {$a} cursos</strong> de l\'altre lloc Moodle i afegeix-los al teu: l\'alumnat els fa aquí i el contingut segueix allà.';
$string['plugin_subtitle'] = 'Cursos d\'un altre lloc Moodle';
$string['pluginname'] = 'Moodle';
$string['privacy:metadata:moodle_remote'] = 'Per mostrar i importar els cursos d\'un altre lloc Moodle, el connector crida els seus serveis web amb un token d\'aquell lloc. No envia dades personals ni en desa cap: els cursos s\'obren amb activitats LTI 1.3, la privadesa de les quals declara mod_lti.';
$string['privacy:metadata:moodle_remote:query'] = 'Les paraules escrites a la cerca del catàleg.';
$string['timeout'] = 'Espera màxima (segons)';
$string['timeout_help'] = 'Temps que pot trigar cada crida al lloc remot abans de fallar.';
$string['token'] = 'Token';
$string['url'] = 'URL del lloc Moodle';
$string['url_help'] = 'Adreça del lloc remot, com al seu $CFG->wwwroot: https://campus.example.com';
$string['uuidfield'] = 'Nom curt del camp de l\'UUID';
$string['uuidfield_help'] = 'Només el nucli de Moodle: camp personalitzat de curs del lloc remot que té l\'UUID del curs publicat com a eina LTI (l\'«id» de les seves propietats personalitzades, a Curs › Més › Publicat com a eines LTI). Perquè surti l\'idioma dels cursos, l\'usuari del token necessita moodle/course:view a la seva categoria.';
