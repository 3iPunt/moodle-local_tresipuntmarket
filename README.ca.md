<p align="center">
  <img src="pix/icon.svg" alt="" height="100">
</p>

<h1 align="center">Tresipunt Market</h1>

<p align="center">
  <img src="https://img.shields.io/badge/version-2.0.0-informational" alt="Versió">
  <a href="https://moodle.org"><img src="https://img.shields.io/badge/Moodle-4.5%20--%205.3-orange?logo=moodle" alt="Moodle"></a>
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white" alt="PHP">
  <img src="https://img.shields.io/badge/License-GPL--3.0-green" alt="Llicència">
  <a href="https://tresipunt.com"><img src="https://img.shields.io/badge/made%20by-Tresipunt-F84015" alt="Fet per Tresipunt"></a>
</p>

<p align="center"><b>Cursos d'altres, al teu Moodle. Els teus cursos, als d'altres.</b></p>

<p align="center"><a href="README.md">🇬🇧 English</a> · <a href="README.es.md">🇪🇸 Español</a> · <b>Català</b></p>

Tresipunt Market porta a Moodle catàlegs de cursos, d'altres llocs Moodle o de
proveïdors de continguts com GoodHabitz, i converteix el teu Moodle en un catàleg
per a altres llocs:

- **Destinació.** L'administrador connecta **catàlegs** (un altre lloc Moodle o
  un proveïdor de continguts). Qui té permís hi cerca des de dins de Moodle, tria
  cursos i els importa: cadascun es converteix en un curs normal de Moodle amb
  una activitat LTI 1.3 que obre el contingut allà on és. No es copia res al
  lloc.
- **Origen.** Com a **Proveïdor de catàleg**, el lloc ofereix una categoria dels
  seus propis cursos a altres llocs Moodle que tenen Tresipunt Market, i
  gestiona cada lloc client: el seu accés, el que veu i la seva activitat.

Els catàlegs els aporten els **connectors**, subplugins del tipus
`tresipuntmarket`. El plugin inclou el **connector Moodle**
(`tresipuntmarket_moodle`), que fa servir altres llocs Moodle com a catàlegs. Un
proveïdor de continguts s'hi suma igual, amb el seu propi connector: un que ja
existeixi, com **GoodHabitz by Tresipunt** (`tresipuntmarket_goodhabitz`,
disponible a través de Tresipunt), o un de nou per a qualsevol altra font (vegeu
*Desenvolupament*). Un
**tauler de gestió** aplega els catàlegs, el seu ús, el registre d'errors,
l'auditoria, la configuració i la salut de tot plegat. No modifica el nucli de
Moodle ni el tema.

---

## ✨ Què fa

- **Catàlegs** — cada catàleg és una connexió amb una font, creada al tauler: el
  seu connector, les seves dades de connexió, la seva eina LTI 1.3 i el seu
  aspecte (logotip, color, descripció curta). Un connector pot tenir diversos
  catàlegs, amb altres comptes o altres llocs.
- **Cerca i selecció** — una pàgina per catàleg amb cercador, filtres (idioma,
  categoria i durada, quan el catàleg els ofereix), resultats paginats i una
  selecció de cursos, limitada per un paràmetre. Un filtre en ús pren el color
  del catàleg. La durada és un interval: barres amb els cursos trobats, del més
  curt al més llarg, i dos nodes; el botó diu quants cursos hi ha entre tots dos
  abans d'aplicar-lo.
- **Importació en tres passos** — tries els cursos; tries la categoria (i, si el
  connector els ofereix, el tipus d'importació i el format del curs) per a tots
  alhora o curs a curs; els cursos es creen un a un mentre la pàgina continua
  oberta.
- **Un curs a punt per element** — un curs normal amb una activitat d'*Eina
  externa* (LTI 1.3) que fa servir l'eina del catàleg i s'obre com digui el
  catàleg: com digui l'eina, en una finestra nova o incrustada a la pàgina del
  curs.
- **Compleció, si la vols** — seguiment de compleció als cursos creats i
  compleció de l'activitat per qualificació quan l'eina LTI retorna les notes.
- **Proveïdor de catàleg** — el lloc fa de catàleg per a altres llocs Moodle
  sense que ningú configuri a mà serveis web, rols, tokens ni LTI: prepara el
  lloc, crea cada client amb un kit per enviar-li, decideix què veu cadascun i
  quins cursos s'ofereixen, i avisa abans que caduqui un accés.
- **Tauler de gestió** — pestanyes Catàlegs, Ús i estadístiques, Registre
  d'errors, Auditoria, Configuració i Salut (vegeu *Tauler de gestió* més avall).
- **Moodle Workplace** — catàlegs oberts a tots els tenants o només a alguns,
  que fa servir l'administrador de cada tenant. Res d'això no apareix a Moodle
  LMS.

## 🧭 Casos d'ús

### Un lloc central de continguts que dona servei a diversos campus

Una organització crea els seus cursos un sol cop en un lloc de continguts, el
prepara com a *Proveïdor de catàleg* i crea un client per campus. Cada campus
afegeix aquest lloc com a catàleg Moodle amb el seu kit, hi cerca i importa els
cursos que necessita. L'alumnat obre el contingut al lloc de continguts
mitjançant LTI 1.3, així que es manté al dia en un sol lloc. Un campus pot veure
només algunes categories, i el que deixa de pagar se suspèn sense tocar els
altres.

### Socis que comparteixen els seus catàlegs

Diverses organitzacions ofereixen part dels seus cursos des dels seus propis
llocs Moodle. Un lloc crea un catàleg per a cadascuna, amb el seu logotip i el
seu color, i els obre tots des del mateix selector de catàlegs.

### Un lloc de continguts on no es pot instal·lar res

El lloc que té el contingut no pot instal·lar plugins. El seu administrador
afegeix un camp personalitzat de curs amb l'UUID de cada curs publicat com a
eina LTI i crea un token de serveis web. Un catàleg Moodle en mode *Només el
nucli de Moodle* llegeix els cursos amb els serveis web del mateix Moodle.

### Cursos d'un proveïdor de continguts com GoodHabitz

Una organització que treballa amb GoodHabitz instal·la el connector **GoodHabitz
by Tresipunt** i crea un catàleg amb la seva clau de l'API. El seu equip cerca els
cursos de GoodHabitz des de Moodle, amb els seus filtres, i importa els que
necessita. L'API de GoodHabitz retorna el catàleg sencer, així que el connector en
desa una còpia a la memòria cau de Moodle i el filtra i pagina a Moodle.

### Un proveïdor de continguts amb el seu propi catàleg

Un proveïdor de continguts de formació escriu un connector: un subplugin que
cerca al seu catàleg, n'enumera els filtres i diu com es llança cada element.
Els seus clients tenen les pantalles de catàleg, importació i tauler sense que
ningú les hagi de construir. Si la seva API no filtra, el connector llegeix el
catàleg sencer i Tresipunt Market el pagina; si filtra, el connector li passa els
filtres i pagina allà.

## ⚙️ Com funciona

- **Connector, catàleg, contingut.** Un connector és un subplugin a
  `local/tresipuntmarket/provider/<nom>/`. Un catàleg és una fila de
  `local_tresipuntmarket_catalog`, i el connector sempre es fa servir a través
  d'un catàleg. Les pàgines i els serveis web identifiquen cada contingut com a
  `<catalogid>:<contentid>`.
- **Entrada.** `/local/tresipuntmarket/` mostra els catàlegs actius que l'usuari
  pot fer servir, amb el seu logotip, el seu proveïdor i l'últim nombre conegut
  de cursos i idiomes (el selector mai no crida la font). Amb un sol catàleg,
  l'obre directament; sense cap, avisa que no hi ha cap catàleg connectat.
- **Importació.** El plugin torna a llegir del connector cada contingut triat,
  comprova l'eina LTI del catàleg i els permisos de l'usuari a la categoria, i
  crea el curs, les seves activitats i una fila d'ús en una sola transacció: si
  alguna cosa falla, no en queda res. La imatge del curs es baixa abans (JPG, PNG
  o GIF de fins a 5 MB); si no serveix, el curs es crea sense imatge i amb un
  avís.
- **Memòria cau.** Quan un connector retorna el catàleg sencer (el connector
  Moodle en mode *Només el nucli de Moodle*), es desa a la memòria cau de Moodle
  durant el **Temps de memòria cau** del catàleg (1 hora per defecte; 0 la
  desactiva). Desar el catàleg o purgar les memòries cau de Moodle la buida.
- **Comprovacions.** El plugin i cada connector declaren les seves
  comprovacions amb la Check API de Moodle: surten a la pestanya Salut i a
  **Informes › Estat del sistema**.
- **Dades.** Sis taules: `local_tresipuntmarket_catalog` (catàlegs, amb les
  claus i els tokens xifrats amb l'API de xifratge de Moodle),
  `local_tresipuntmarket_cat_tenant` (tenants de Workplace d'un catàleg),
  `local_tresipuntmarket_import` (cursos creats des d'un catàleg, per a l'ús),
  `local_tresipuntmarket_errorlog` (registre d'errors),
  `local_tresipuntmarket_client` (llocs client del proveïdor: mai el seu token,
  només els seus 4 últims caràcters) i `local_tresipuntmarket_client_scope` (el
  que veu un client amb una selecció). La tasca programada
  `\local_tresipuntmarket\task\cleanup_errorlog` esborra cada nit els errors
  antics, i `\local_tresipuntmarket\task\notify_client_expiry` avisa cada matí
  dels accessos a punt de caducar. L'auditoria llegeix el registre estàndard de
  Moodle i no té taula pròpia.
- **Els cursos són teus.** Són cursos normals de Moodle: canviar-los el nom,
  amagar-los o esborrar-los després queda a les teves mans. Desactivar o esborrar
  el catàleg no els toca.

### Permisos

| Capacitat | Què permet | Es dona per defecte a |
|---|---|---|
| `local/tresipuntmarket:view` | Obrir els catàlegs i cercar-hi | Cap rol (a Workplace, *administrador del tenant*) |
| `local/tresipuntmarket:manage` | Importar: crear cursos des d'un catàleg. A més, demana `moodle/course:create`, `moodle/course:manageactivities` i `mod/lti:addinstance` a la categoria de destinació | Cap rol (a Workplace, *administrador del tenant*) |
| `local/tresipuntmarket:managecatalogs` | El tauler de gestió: catàlegs (adreces i claus), errors, auditoria i salut. `RISK_CONFIG` | Cap rol |
| `local/tresipuntmarket:manageprovider` | El proveïdor de catàleg: els clients (els seus usuaris de servei, tokens, registres LTI i contacte), el que veuen i els cursos oferts. `RISK_CONFIG` i `RISK_PERSONAL`. *Preparar aquest lloc* i Proveïdor › Configuració demanen a més `moodle/site:config`; preparar, oferir o retirar un curs, els permisos de *Publica com a eina LTI* en aquest curs | Cap rol (mai l'administrador del tenant de Workplace) |
| `local/tresipuntmarket:consume` | Per a l'usuari del token d'un lloc client: llegir els cursos que comparteix aquest lloc. El dona, amb `webservice/rest:use`, el rol «Tresipunt Market · Lloc client» que crea *Preparar aquest lloc* | Cap rol |

Sense canviar res, només els administradors del lloc fan servir Tresipunt
Market; la pestanya Salut ho indica.

### El connector Moodle

`tresipuntmarket_moodle`, a `provider/moodle/`, fa servir altres llocs Moodle com
a catàlegs. Cada lloc remot és un catàleg (**Tauler › Catàlegs › Catàleg nou ›
Moodle**) amb aquests camps de connexió:

| Camp | Què cal posar | Per defecte |
|---|---|---|
| **URL del lloc Moodle** | L'adreça del lloc remot, com al seu `$CFG->wwwroot`, sense `/login` ni `/my` | — |
| **Token** | Un token de serveis web del lloc remot. Es desa xifrat i no es torna a mostrar | — |
| **Catàleg del lloc remot** | El mode (a sota) | *Tresipunt Market al lloc remot* |
| **Nom curt del camp de l'UUID** | Mode *Només el nucli de Moodle*: el camp personalitzat de curs que té l'UUID | `tmarket_uuid` |
| **Espera màxima (segons)** | El que pot trigar cada crida al lloc remot | 20 |

Dos modes, a triar per a cada catàleg:

- **Tresipunt Market al lloc remot (recomanat)** — el lloc remot té aquest
  plugin com a *Proveïdor de catàleg*, i el token és el del kit que va enviar
  (un token del seu servei web «Tresipunt Market»). El lloc remot cerca i
  pagina els cursos que veu aquest client.
- **Només el nucli de Moodle** — el lloc remot no instal·la res. El connector en
  llegeix els cursos amb `core_course_get_courses_by_field` (el servei del token
  també necessita `core_webservice_get_site_info`), els desa a la memòria cau i
  fa la cerca en aquest lloc. Enumera els cursos visibles el camp personalitzat dels quals té
  un UUID vàlid de la seva publicació LTI; el seu idioma només arriba si
  l'usuari del token té `moodle/course:view` a la seva categoria.

Per preparar el lloc remot a *Només el nucli de Moodle*:

1. A **Administració del lloc › Cursos › Camps personalitzats del curs**, crea
   un camp de text curt amb el nom curt del catàleg (`tmarket_uuid` per defecte)
   i **Visible per a: Tothom**: `core_course_get_courses_by_field` només
   retorna els camps que veu tothom. Posa-hi una descripció per a qui l'ompli,
   per exemple: «Copia aquí l'`id` que Moodle dona a aquest curs en publicar-lo
   com a eina LTI, a Curs › Més › Publicada com a eina LTI. No te'l inventis».
2. Publica com a eina LTI 1.3 cada curs que vulguis oferir (**Curs › Més ›
   Publicada com a eina LTI**) i copia al camp el valor que segueix `id=` a les
   seves propietats personalitzades (*Custom properties*).

L'UUID no el tria ningú: Moodle el genera en publicar el curs, i l'activitat LTI
el retorna a cada llançament perquè `enrol_lti` trobi la publicació. Un curs amb
el camp buit o sense forma d'UUID no surt al catàleg; un amb l'UUID d'una altra
publicació, o d'una d'esborrada, hi surt però no s'obre.

En els dos modes:

- Importa cursos sencers, sempre com a cursos d'activitat única: l'activitat LTI
  llança el curs remot amb el paràmetre personalitzat `id=<uuid>`, que és com el
  troba *Publica com a eina LTI* (`enrol_lti`). Els filtres són idioma,
  categoria i durada, del camp personalitzat opcional `tmarket_duration` del
  curs remot (en minuts); un curs sense aquest camp no surt en triar una durada.
  En el mode origen, el filtre de durada necessita Tresipunt Market 2.0.0 al
  lloc remot: amb un d'anterior no s'ofereix.
- **Prova la connexió** diu quants cursos veu el catàleg o, si alguna cosa falla,
  què cal arreglar i a quin lloc. Contra un proveïdor de catàleg, a més, avisa
  si el token caduca en menys de 30 dies i diu per què l'accés no està actiu
  (suspès, caducat o revocat). El nom, la descripció curta i el color del
  proveïdor omplen els del catàleg nou si són buits, i una comprovació de Salut
  avisa si el catàleg s'obre incrustat i el proveïdor no permet la incrustació
  en marcs, o si el token és a punt de caducar.
- L'eina LTI 1.3 es configura un cop per parella de llocs, a les pantalles LTI
  del mateix Moodle: al lloc remot, *Publica com a eina LTI › Registre d'eines*;
  en aquest lloc, l'eina de *Gestiona les eines* de l'Eina externa, que es tria
  al catàleg. El plugin no la registra. Una comprovació de Salut confirma que
  l'eina llança `<URL del catàleg>/enrol/lti/launch.php`, i l'ajuda LTI de la
  pestanya Salut mostra quina dada va d'un lloc a l'altre i quina falta.
- Les crides passen pel cURL de Moodle: el token viatja al cos del POST (mai a
  l'URL), els certificats HTTPS es verifiquen i s'aplica la llista de hosts
  bloquejats de cURL del lloc.

### Proveïdor de catàleg (origen)

El paper d'origen forma part del mateix `local_tresipuntmarket`: qualsevol lloc
amb el plugin pot oferir els seus cursos. El connector Moodle només cal al lloc
que importa. Sota el títol del tauler, **Els teus catàlegs** i **Proveïdor de
catàleg** canvien d'un paper a l'altre; qui només té `:manageprovider` entra
directament al proveïdor.

| Pestanya | Pàgina | Què mostra |
|---|---|---|
| **Resum** | `panel/origin.php` | Clients actius (els pendents, a part), cursos oferts, alumnes que han arribat i llançaments, i *Requereix atenció*: accessos caducats o a punt de caducar, connexions LTI sense completar, clients sense activitat o amb la selecció buida, i cursos oferts que no estan a punt |
| **Clients** | `panel/origin_clients.php` | Cada client amb el seu estat, el que veu, el darrer accés i la caducitat, i **Client nou** |
| **Cursos oferts** | `panel/origin_courses.php` | Els cursos de la categoria compartida amb el seu semàfor, i **Preparar**, **Oferir** i **Retirar**, d'un en un o diversos alhora |
| **Configuració** | `panel/origin_settings.php` | *Configuració del proveïdor* (vegeu *Configuració*) |
| **Salut** | `panel/origin_health.php` | El que impedeix o empitjora que els clients vegin i obrin els cursos, amb el seu arranjament |

Per començar:

1. **Preparar aquest lloc**, des del Resum (demana `moodle/site:config`). Una
   pàgina enumera només el que falta i el que canvia a tot el lloc: serveis
   web, REST, el servei «Tresipunt Market», *Publica com a eina LTI*
   (`enrol_lti`), l'autenticació LTI (`auth_lti`), el rol «Tresipunt Market ·
   Lloc client» (sense arquetip, al context del sistema, amb
   `local/tresipuntmarket:consume` i `webservice/rest:use`), la categoria
   compartida (una que existeixi o una de nova) amb *Comparteix els meus
   cursos* activat, i el camp personalitzat de curs `tmarket_duration` (minuts).
   Opcionals: *Permet la incrustació dins el marc*, per als clients que obren
   els cursos incrustats, i publicar els cursos visibles de la categoria. En
   confirmar ho fa tot, no toca el que ja està bé, continua encara que falli un
   pas (amb un enllaç per fer-lo a mà) i deixa cada canvi a l'auditoria i a
   l'informe de canvis de configuració de Moodle. Després, **Revisar i reparar
   la configuració** troba el que ha canviat des d'aleshores i ho torna a
   deixar bé.
2. **Cursos oferts.** Cada curs té un semàfor: el que el deixa fora del catàleg
   (ocult, sense publicar, publicació desactivada o fora de dates) i el que
   l'empitjora (sense durada, imatge, resum, idioma o activitats). **Preparar**
   el publica com a LTI 1.3 (el curs sencer) amb els valors de la
   configuració, el fa visible i hi posa durada i idioma; **Oferir** i
   **Retirar** activen i desactiven la seva publicació. *El veuen* compta els
   clients actius que el veuen. Al curs, **Més › Oferir al catàleg**
   (`origin_course.php`) fa el mateix.
3. **Client nou**, en tres passos: qui és (nom, adreça del seu Moodle i
   contacte), el seu accés (un usuari de servei nou o un que ja existeixi, mai
   un administrador; caducitat de 3, 6, 12 o 24 mesos o sense caducitat, 12 per
   defecte; restricció d'IP; tota l'oferta o una selecció) i el **kit**:
   l'adreça d'aquest lloc, el token i l'URL de registre LTI, amb **Copiar** i
   **Copiar-ho tot (dades i instruccions)**. El token només es mostra
   aleshores: Market en desa els 4 últims caràcters, mai el token. Envia'l per
   un canal segur.
4. **El client** enganxa l'URL de registre a **Eina externa › Gestiona les
   eines** del seu Moodle (l'eina LTI es configura sola; l'URL serveix un cop)
   i després crea un catàleg al seu Tresipunt Market (**Catàleg nou › Moodle**,
   mode *Tresipunt Market al lloc remot*) amb l'adreça, el token i aquesta
   eina, i prova la connexió. Fins que es registra, el client surt com a
   *Pendent del registre LTI* i no pot llegir el catàleg; després, com a
   *Actiu*.

La fitxa d'un client (`panel/origin_client.php`) té quatre seccions:

- **Accés** — estat, token (`••••a1b2`), caducitat i restricció d'IP, amb
  **Renovar el token** (l'anterior continua valent 0, 1, 7, 15 o 30 dies; 7 per
  defecte), **Suspendre**, **Reactivar** i **Revocar** (escrivint-ne el nom).
- **Què pot veure** — tota l'oferta, o categories (amb les seves
  subcategories) i cursos, amb exclusions dins d'una categoria inclosa. Una
  selecció sense regles no veu res, i Salut ho avisa.
- **Connexió LTI** — si el seu registre és complet i, mentre no ho sigui, una
  URL de registre nova.
- **Activitat** — darrer accés, alumnes que han arribat (en total i als últims
  30 dies) i llançaments per setmana i per curs.

Què fa cada acció:

- Un client suspès, caducat o revocat deixa de llegir el catàleg (els serveis
  d'origen responen `origin_clientinactive`, i el seu *Prova la connexió* diu
  per què) i el seu alumnat deixa d'obrir els cursos: el plugin talla els seus
  llançaments a `/enrol/lti/login.php` i `launch.php`, amb un missatge. No
  s'esborra res: reactivar o renovar els torna a obrir.
- Revocar esborra els seus tokens i, si el registre LTI no és complet, el
  registre. Un de complet es conserva, perquè esborrar-lo desinscriuria el seu
  alumnat. Un client revocat no es reactiva: crea'n un de nou.
- Retirar un curs desactiva la seva publicació LTI i mai no l'esborra: l'UUID
  es conserva, així que el que els clients ja havien importat es torna a obrir
  quan el curs s'ofereix de nou. El que veu un client també val per als
  llançaments: un curs que deixa de veure deixa d'obrir-se per a ell, encara
  que l'hagués importat abans.
- Els *Llançaments* surten de les visualitzacions de curs del registre estàndard
  de Moodle, perquè Moodle no registra els llançaments LTI: sense el registre
  estàndard, surten com a «—».
- Abans que caduqui un token, els administradors (o els usuaris que es triïn a
  la configuració) reben un avís, un cop per token.

**A mà, sense el proveïdor.** Un lloc client es pot continuar configurant com
en versions anteriors:

1. Activa *Comparteix els meus cursos*, tria la categoria que es comparteix
   (Proveïdor › Configuració) i publica cada curs amb *Publica com a eina LTI*
   (LTI 1.3, el curs sencer). S'ofereix un curs quan és visible, és a la
   categoria compartida o en una de les seves subcategories, i la seva
   inscripció LTI està activada i dins de les seves dates d'inscripció. Les
   activitats publicades soles no s'ofereixen.
2. Per a cada lloc client, un usuari i un token del servei web **«Tresipunt
   Market»** per a aquest usuari (**Crea un token**). Assigna a l'usuari, al
   context del sistema, un rol sense arquetip (perquè les actualitzacions no li
   afegeixin permisos) que permeti `local/tresipuntmarket:consume` i
   `webservice/rest:use`. Sense el segon, el servei web rebutja el token
   (`accessexception`). Activar el servei web per a mòbils dona
   `webservice/rest:use` a tots els usuaris autenticats, però se'ls pot treure
   al seu rol: amb el permís al rol del client, el token no en depèn. A l'usuari
   no se l'inscriu a cap curs: el token només consulta el catàleg.
3. Envia al client l'adreça del lloc, el seu token i les dades LTI.

Un token creat a mà no és de cap client: veu tota l'oferta, i Salut l'enumera
com a token sense client.

El servei web «Tresipunt Market» (nom curt `local_tresipuntmarket`) s'instal·la
activat, amb `core_webservice_get_site_info` i les tres funcions d'origen.
Només responen si *Comparteix els meus cursos* està activat i l'usuari té
`:consume`, i només amb els cursos que veu el client del token.

## 📋 Requisits

| Requisit | Versió |
|---|---|
| Moodle | 4.5 o posterior (`requires` 2024100705). Branques compatibles que declara `version.php`: 4.5 – 5.3 |
| Moodle Workplace | El mateix codi; l'àmbit per tenants només apareix si Workplace està instal·lat |
| PHP | 8.1+ |
| Altres plugins | Cap. Almenys un connector: el connector Moodle hi va inclòs |
| Al lloc que importa | Una *Eina externa* (LTI 1.3) de lloc per a cada catàleg |
| En un lloc Moodle remot | Serveis web i REST, *Publica com a eina LTI* (`enrol_lti`) i l'autenticació LTI (`auth_lti`) activats, i un token. A més, o bé Tresipunt Market com a *Proveïdor de catàleg* (el seu *Preparar aquest lloc* ho deixa tot a punt), o bé un camp personalitzat de curs amb l'UUID (mode *Només el nucli de Moodle*) |

## 🚀 Instal·lació

1. Copia el codi a `local/tresipuntmarket/` (a Moodle 5.1 i posteriors,
   `public/local/tresipuntmarket/`), o puja el ZIP amb l'instal·lador de
   connectors de Moodle (**Administració del lloc › Connectors**). El connector
   Moodle hi va a dins, a `provider/moodle/`. Qualsevol altre connector
   s'instal·la a part a `provider/<nom>/`, com ara `tresipuntmarket_goodhabitz`
   (GoodHabitz by Tresipunt), que no forma part d'aquest plugin.
2. Completa la instal·lació des d'**Administració del lloc › Notificacions**
   (o per CLI: `php admin/cli/upgrade.php --non-interactive`).
3. Purga les memòries cau (**Administració del lloc › Desenvolupament › Purga
   les memòries cau** o `php admin/cli/purge_caches.php`).
4. Dona `local/tresipuntmarket:view` i `local/tresipuntmarket:manage` als rols
   que hagin d'importar cursos, `local/tresipuntmarket:managecatalogs` a qui
   gestioni els catàlegs sense ser administrador del lloc, i
   `local/tresipuntmarket:manageprovider` a qui gestioni el proveïdor de
   catàleg.
5. Crea l'eina LTI 1.3 i el primer catàleg al tauler de gestió, i prova'n la
   connexió.

> ⚠️ **Actualitzar Market amb un ZIP elimina els altres connectors.**
> L'instal·lador de connectors de Moodle esborra la carpeta sencera
> `local/tresipuntmarket/` abans de descomprimir la versió nova
> (`core_plugin_manager::install_plugins()` crida `remove_plugin_folder()`).
> Els connectors que no hi van a dins, com ara `tresipuntmarket_goodhabitz` a
> `provider/goodhabitz/`, desapareixen del disc i surten com a «Falta al disc»:
>
> - torna'ls a instal·lar just després;
> - no premis **Desinstal·la**;
> - Moodle desa una còpia de la versió anterior, amb els connectors, a
>   `moodledata/temp/core_plugin/code_manager/archive/`.

Actualitzar des de la 1.0.x crea les sis taules; un connector que tenia
paràmetres globals els passa a un primer catàleg en la seva pròpia
actualització. Res del proveïdor de catàleg no es configura en instal·lar ni en
actualitzar: ho fa *Preparar aquest lloc* quan el lloc comença a oferir cursos.

| Què | On | Qui |
|---|---|---|
| Tauler de gestió | **Administració del lloc › Connectors › Connectors locals › Tresipunt Market › Tauler de gestió**, o `/local/tresipuntmarket/panel/` | `:managecatalogs` |
| Cercar i importar | `/local/tresipuntmarket/`. L'entrada de menú **Cerca contingut**, a la mateixa categoria, la veuen els usuaris amb `:view` al context del sistema | `:view` (`:manage` per importar) |
| Configuració | **Tauler › Configuració**, o la pàgina de paràmetres del plugin a **… › Tresipunt Market** | `moodle/site:config` |
| Proveïdor de catàleg | **Tauler › Proveïdor de catàleg**, o **… › Tresipunt Market › Proveïdor de catàleg** (`/local/tresipuntmarket/panel/origin.php`) | `:manageprovider` |
| Oferir un curs | Al curs, **Més › Oferir al catàleg** | `:manageprovider` i `moodle/course:update` al curs |
| Tauler d'un tenant (Workplace) | Paràmetres de la categoria del tenant › **Tresipunt Market: catàlegs i ús** | Administrador del tenant |

## 🔧 Configuració

### Configuració general

A la pestanya **Configuració** del tauler, o a la pàgina de paràmetres del
plugin, a **Administració del lloc › Connectors › Connectors locals › Tresipunt
Market**:

| Secció | Paràmetre | Per defecte | Efecte |
|---|---|---|---|
| Catàleg | **Cursos per pàgina** (`perpage`) | 9 | Cursos a cada pàgina de resultats |
| | **Cursos per selecció** (`limit`) | 10 | Màxim de cursos que es creen d'un cop; 0 vol dir sense límit |
| Compleció | **Seguiment de compleció als cursos que es creïn** (`enablecompletiononimport`) | Desactivat | L'activitat es completa en veure-la, i el curs es completa amb ella |
| | **Completa per qualificació** (`enablegradecompletion`) | Desactivat | Completa l'activitat en arribar a la nota per aprovar. Només si l'eina LTI retorna les notes; si no, es completa en veure-la |
| | **Nota per aprovar** (`minimumpassinggrade`) | 50 | Sobre 100, amb punt per als decimals. Només s'usa amb *Completa per qualificació* |
| Importació | **Formats disponibles** (`import_formats`) | *Seccions personalitzades* (`topics`) | Formats que s'ofereixen quan un connector importa cursos de diverses activitats. El connector Moodle no els fa servir |
| Registre d'errors | **Retenció del registre d'errors (dies)** (`errorretention`) | 90 | D'1 a 365. La tasca programada esborra cada nit els errors més antics |

Els connectors amb pàgina de paràmetres pròpia l'afegeixen a **Proveïdors de
contingut**, dins de la mateixa categoria. El connector Moodle no en té: la seva
connexió va a cada catàleg.

### Configuració del proveïdor

A **Proveïdor de catàleg › Configuració**, o a **… › Tresipunt Market ›
Configuració del proveïdor de catàleg** (`moodle/site:config`):

| Secció | Paràmetre | Per defecte | Efecte |
|---|---|---|---|
| Comparteix els meus cursos | **Oferir cursos a altres Moodles** (`share_enabled`) | Desactivat | Converteix el lloc en un catàleg per a altres llocs. *Preparar aquest lloc* l'activa |
| | **Categoria que es comparteix** (`share_category`) | Cap | S'ofereixen els seus cursos visibles i els de les seves subcategories. Abans de desar-ne una altra, la pàgina diu a quants cursos oferts i clients actius afecta el canvi |
| Accés dels Moodles client | **Caducitat dels tokens** (`origin_expiry`) | 12 mesos | 3, 6, 12 o 24 mesos, o sense caducitat. **Renovar el token** torna a donar el mateix temps |
| | **Avisar abans que caduqui un token (dies)** (`origin_expirywarn`) | 30 | Per correu i notificació; amb 0 no avisa |
| | **Qui rep l'avís** (`origin_expirynotify`) | `admins` | `admins` per als administradors del lloc, i els ids d'altres usuaris, separats per comes |
| | **Avisar si un Moodle client està inactiu (dies)** (`origin_inactivedays`) | 90 | Surt a *Requereix atenció* |
| Publicació dels cursos | **Rol dels professors** i **Rol dels alumnes** (`origin_roleinstructor`, `origin_rolelearner`) | Professor i Estudiant | Rol al curs de qui l'obre des d'un lloc client. *Preparar* fa servir aquests valors |
| | **Comptes dels alumnes** (`origin_provisioning`) | Es creen soles | O preguntar si vol enllaçar un compte que ja tingui en aquest lloc |
| | **Enviar les qualificacions al Moodle client** (`origin_gradesync`) i **Només amb el curs completat** (`origin_gradesynccompletion`) | Activat i desactivat | Les qualificacions tornen al curs del lloc client |
| | **Mantenir les inscripcions al dia** (`origin_membersync`) | Activat | Qui deixa el curs al lloc client també es desinscriu aquí |
| Identitat del proveïdor | **Nom**, **Descripció curta** i **Color** (`origin_name`, `origin_description`, `origin_color`) | Nom del lloc, buida, buit | El que reben els llocs client en crear el catàleg: n'omple el nom, la descripció (fins a 160 caràcters) i el color (contrast AA sobre blanc). Amb visualització prèvia |

### Catàlegs

**Tauler › Catàlegs › Catàleg nou**: tria el proveïdor i omple el formulari.

| Secció | Camp | Què fa |
|---|---|---|
| Identitat | **Nom** | El nom que veu qui cerca |
| | **Descripció curta** | Surt sota el nom, a la capçalera del catàleg i dels passos de la importació. HTML amb enllaços, fins a 160 caràcters de text, amb les variables `{limit}` (cursos per importació), `{name}` (el catàleg) i `{site}` (el teu lloc) |
| | **Nom a la capçalera** | Mostra el nom sota el logotip. Activat per defecte; desactiva'l si el logotip ja ho diu (els lectors de pantalla el continuen llegint) |
| | **Logotip del catàleg** | PNG, WebP, JPG o GIF de fins a 512 KB. Sense logotip, el del connector (el de Moodle en un catàleg Moodle) |
| | **Color primari** | `#rrggbb` per als botons, enllaços i paginació de les pàgines del catàleg, amb visualització prèvia i avís de contrast AA. Buit: el taronja de Tresipunt, `#F84015` |
| Àmbit (només Workplace) | **Qui el fa servir** | Tots els tenants, o només els tenants triats |
| Connexió | Camps del connector | Adreça, clau o token i opcions del connector. Les claus i els tokens es desen xifrats i no es tornen a mostrar: deixa el camp buit per conservar-los. Si canvia l'adreça, cal tornar-los a escriure: els desats no s'envien mai a una altra adreça. **Prova la connexió** els comprova abans de desar |
| | **Temps de memòria cau** | Quant temps es desen els cursos del catàleg abans de tornar-los a demanar a la font. 1 hora per defecte; amb 0 es pregunta sempre |
| Eina LTI | **Eina LTI** | Obligatòria: una eina LTI 1.3 de lloc |
| | **Com s'obren els cursos** | *Com digui l'eina LTI (recomanat)*, *Finestra nova* o *Incrustat a la pàgina del curs*. S'aplica a l'activitat de cada curs que es crea; el professorat ho pot canviar després als paràmetres de l'activitat. Tria *Finestra nova* per a les fonts que no es deixen incrustar |
| Estat | **Actiu** | Un catàleg actiu surt al cercador i es comprova a Salut |

Desactivar un catàleg el treu del cercador. Esborrar-lo demana confirmació i diu
quants cursos s'hi van importar: continuen funcionant, però deixen de comptar
com el seu ús. L'eina LTI no es toca.

## 🛒 Ús

1. **Tria un catàleg.** *De quin catàleg vols portar cursos?* mostra una targeta
   per catàleg amb el seu logotip, el seu proveïdor, la seva descripció i
   l'últim nombre conegut de cursos i idiomes.
2. **Cerca i selecciona.** Cercador, filtres i pàgines de resultats. Cada
   targeta diu si el contingut ja es fa servir en cursos del lloc (*En N cursos*,
   amb la llista). **Afegeix** posa el curs a la selecció, fins a *Cursos per
   selecció*; la selecció es desa a la pestanya del navegador, una per catàleg.
3. **Importa.** La categoria on es crearan els cursos (només aquelles on
   l'usuari pot crear cursos; a Workplace, les del seu tenant) i, si el connector
   els ofereix, el tipus d'importació (*Activitat única* o *Diverses activitats*)
   i el format del curs, per a tots els cursos o curs a curs.
4. **Crea.** Els cursos es creen un a un des de la pàgina, que ha de continuar
   oberta. Cadascun acaba a *Creat*, amb **Ves al curs**, o en un error, amb
   l'opció de tornar-ho a provar.

Cada curs importat és visible, és a la categoria triada, porta el nom, la
descripció i la imatge del contingut, i té una activitat d'*Eina externa*
(LTI 1.3) qualificada sobre 100 que fa servir l'eina del catàleg. La compleció
segueix la configuració d'aquí dalt.

## 📊 Tauler de gestió

`/local/tresipuntmarket/panel/`, per a `local/tresipuntmarket:managecatalogs`.
S'obre a **Catàlegs**.

| Pestanya | Què mostra |
|---|---|
| **Catàlegs** | Cada catàleg amb el seu estat, cursos importats, darrera importació i darrera prova de connexió, amb filtre per estat. **Catàleg nou**, editar, provar, activar o desactivar, obrir al cercador i esborrar. La guia *Com funciona Tresipunt Market?* explica els dos papers |
| **Ús i estadístiques** | Cursos importats per catàleg, continguts més utilitzats i últimes importacions, per període (Sempre, Darrers 30 dies, Aquest any), amb baixada |
| **Registre d'errors** | Errors de connexió, de l'API del proveïdor, de desplegament, d'imatge i de l'eina LTI. Filtres (catàleg, també *Sense catàleg*; tipus; des de; fins a), **Baixa el CSV**, i **Buida el registre** o, amb filtres, **Esborra aquests N errors**, després d'una pàgina de confirmació. El mateix error del mateix catàleg s'anota un cop per hora: el registre diu que alguna cosa falla i des de quan. Mai no desa claus ni tokens |
| **Auditoria** | Qui ha fet què en els darrers 12 mesos, segons el registre estàndard de Moodle: catàlegs creats, canviats, esborrats o provats, cursos importats o fallits, registre d'errors buidat i paràmetres canviats (una clau o un token només com a canviat, mai el seu valor). Filtres (catàleg, usuari, acció, des de, fins a) i **Baixa el CSV**. No es buida des del tauler; quant dura ho decideix la conservació del registre estàndard (`loglifetime`) |
| **Configuració** | La configuració general (demana `moodle/site:config`) |
| **Salut** | Què falla o què falta, cada cosa amb **Arregla** i *Com s'arregla*: permisos, neteja del registre d'errors, cron i, per a cada catàleg actiu, connexió, eina LTI, errors de les darreres 24 hores i les comprovacions pròpies del connector. **Comprova-ho ara** torna a provar tots els catàlegs actius. Les comprovacions del proveïdor són a la seva pròpia Salut |

Les dates es llegeixen *Avui, 09:58* i *Ahir, 11:15*, i els nombres porten el
separador de milers de l'idioma de l'usuari, aquí i a les pàgines del cercador
(*Es mostren 1–9 de 3.147 resultats*).

Amb `:manageprovider`, el commutador sota el títol porta al **Proveïdor de
catàleg** i les seves pestanyes (vegeu *Proveïdor de catàleg (origen)*).

A Moodle Workplace, l'administrador d'un tenant obre el tauler des dels
paràmetres de la categoria del seu tenant i només hi veu **Catàlegs** (en
consulta) i **Ús i estadístiques**, tots dos limitats al seu tenant. El
proveïdor de catàleg és de tot el lloc: no surt al tauler d'un tenant.

## 🗑️ Desinstal·lació

Desinstal·la el plugin des de la llista de connectors (**Administració del lloc
› Connectors**); Moodle desinstal·la amb ell els seus connectors i n'esborra les
taules (catàlegs, ús, registre d'errors i llocs client), els paràmetres i els
serveis web, amb els seus tokens. Els cursos i activitats que va crear són
cursos normals de Moodle i es queden al lloc, igual que les eines LTI, les
publicacions i els registres LTI, el rol «Tresipunt Market · Lloc client» i els
usuaris de servei dels clients: esborra'ls a mà si ja no calen.

## 🔒 Privadesa

El plugin desa qui va importar cada curs (ús), qui treballava quan va passar un
error (registre d'errors), qui va canviar per últim cop cada catàleg i, com a
proveïdor de catàleg, l'usuari de servei, el contacte i qui va canviar per últim
cop cada lloc client, tot al context del sistema, i ho declara amb la Privacy
API. Davant d'una petició d'esborrament, s'esborren els errors de l'usuari i
se'l treu de les files d'ús, dels catàlegs i dels clients, que es queden. Un
client l'usuari de servei del qual s'esborra queda revocat, sense l'usuari ni el
contacte: s'esborren els seus tokens del servei «Tresipunt Market» i el seu
registre LTI si no era complet. El proveïdor envia als llocs client els seus
cursos i la seva identitat, mai dades d'un usuari; l'alumnat que arriba per LTI
el desa *Publica com a eina LTI*, que el declara. Els connectors llegeixen els
catàlegs sense enviar dades d'usuaris: el connector Moodle només envia al lloc
remot les paraules que s'escriuen a la cerca. Les dades de l'alumnat només
arriben a la font quan un alumne obre una activitat importada, mitjançant
l'activitat LTI 1.3 estàndard de Moodle, que les declara a les seves pròpies
metadades de privadesa.

## 🛠️ Desenvolupament

Un connector és un subplugin del tipus `tresipuntmarket` a `provider/<nom>/`,
amb el component `tresipuntmarket_<nom>`. La seva classe principal,
`\tresipuntmarket_<nom>\<nom>`, estén `\local_tresipuntmarket\provider`
(`classes/provider.php`) i sempre es construeix amb el seu catàleg. Implementa
`search()`, `get_contents_by_ids()` i `get_available_filters()`, i pot definir
els seus camps de connexió (`get_config_definition()`), els seus tipus
d'importació (`get_import_types()`), els paràmetres personalitzats LTI
(`get_lti_custom_parameters()`), les activitats de cada curs
(`get_deploy_activities()`), la prova de connexió (`test_connection()`), les
seves comprovacions (`get_status_checks()`), si admet diversos catàlegs
(`supports_multiple_catalogs()`) i què oblida quan s'esborra un catàleg
(`on_catalog_deleted()`). El connector Moodle, a `provider/moodle/`, n'és
un exemple complet; [`provider/README.md`](provider/README.md) explica com
instal·lar-ne un altre.

Per al filtre de durada, `get_available_filters()` dona quants continguts de la
cerca duren cada nombre de segons (0 els que no tenen durada), sigui quina sigui
la durada triada, o `null` si el connector no pot filtrar per durada; Tresipunt
Market dibuixa les mateixes barres per a tots els connectors. `search()` deixa
els continguts que accepta `search_filter::matches_duration()`.

| Servei web | Per a què | Capacitat |
|---|---|---|
| `local_tresipuntmarket_content_search` | Cercar en un catàleg amb filtres i paginació (AJAX) | `:view` |
| `local_tresipuntmarket_content_items` | Llegir els continguts seleccionats (AJAX) | `:view` |
| `local_tresipuntmarket_content_deploy` | Crear un curs (AJAX) | `:manage` i `moodle/course:create` |
| `local_tresipuntmarket_catalog_test_connection` | Provar un catàleg, desat o des del seu formulari (AJAX) | `:managecatalogs` |
| `local_tresipuntmarket_origin_get_status`, `local_tresipuntmarket_origin_search_courses`, `local_tresipuntmarket_origin_get_courses` | Proveïdor de catàleg: estat, cerca i cursos per UUID, per als llocs client (REST), filtrats pel que veu el client del token. `get_status` afegeix, opcionals, `client` (estat, caducitat del token i abast) i `identity` (nom, descripció i color) | `:consume` |
| `local_tresipuntmarket_origin_scope_courses` | Cercar els cursos de l'oferta per a *Què pot veure* (AJAX) | `:manageprovider` |
| `local_tresipuntmarket_origin_category_impact` | Què faria canviar la categoria compartida amb l'oferta i els clients (AJAX) | `:manageprovider` |

Esdeveniments: `catalog_created`, `catalog_updated`, `catalog_deleted`,
`catalog_connection_tested`, `course_imported`, `import_failed` i
`errorlog_cleared`; del proveïdor de catàleg, `site_prepared`,
`site_repaired`, `client_created`, `client_updated`, `client_scope_updated`,
`client_token_renewed`, `client_suspended`, `client_reactivated`,
`client_revoked`, `client_registration_regenerated`, `course_prepared`,
`course_offered` i `course_withdrawn`. Cap no porta un token. Tots surten a
l'Auditoria.

Els tests de PHPUnit són a `tests/` i `provider/moodle/tests/`. La CI passa
`moodle-plugin-ci` a GitHub Actions (`.github/workflows/ci.yml`) i a Bitbucket
Pipelines (`bitbucket-pipelines.yml`).

```bash
# JavaScript, després de canviar alguna cosa a amd/src/ (des d'aquesta carpeta)
npx grunt amd
```

Canvis per versió: [CHANGES.md](CHANGES.md).

## 📄 Llicència

[GNU GPL v3 o posterior](https://www.gnu.org/copyleft/gpl.html) — 2025-2026 [Tresipunt](https://tresipunt.com) (contacte@tresipunt.com)

---

<p align="center">
  <a href="https://tresipunt.com"><img src="pix/tresipunt_logo.png" alt="Tresipunt" height="100"></a>
</p>
