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
 * Spanish language pack for Studio LXD
 *
 * @package    local_mcpconnector
 * @category   string
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['authorize_allow'] = 'Permitir';
$string['authorize_denied'] = 'No se ha autorizado al cliente MCP.';
$string['authorize_deny'] = 'Cancelar';
$string['authorize_error_delivery'] = 'El panel MCP no ha podido recibir la autorización. Vuelve a intentarlo dentro de unos minutos.';
$string['authorize_error_guest'] = 'Inicia sesión con tu propia cuenta para conectar un cliente MCP: no se puede usar la cuenta de invitado.';
$string['authorize_error_invalid_state'] = 'Esta solicitud de autorización no es válida o ha caducado. Vuelve a iniciar la conexión desde tu cliente MCP.';
$string['authorize_error_no_service'] = 'El servicio MCP de tu rol no está configurado en este sitio. Contacta con el administrador del sitio.';
$string['authorize_error_not_assigned'] = 'Tu cuenta todavía no tiene acceso MCP en este sitio. Pide al administrador del sitio que te dé acceso y vuelve a conectar.';
$string['authorize_error_not_eligible'] = 'Tu cuenta no tiene permiso para usar el servicio MCP.';
$string['authorize_heading'] = 'Conectar un cliente MCP';
$string['authorize_intro'] = 'Un cliente MCP (un asistente de IA) solicita acceder a {$a->site} como {$a->name}, con los permisos del rol «{$a->role}».';
$string['authorize_scope'] = 'Si lo permites, el asistente podrá consultar y modificar en Moodle todo lo que pueda tu cuenta, hasta que se revoque la clave. Continúa solo si has iniciado tú esta conexión.';
$string['auto_email'] = 'Enviar claves MCP automáticamente por email';
$string['auto_email_desc'] = 'Cuando está habilitado, Studio LXD envía las claves la primera vez que se crean.';
$string['auto_sync_admin'] = 'Sincronización automática de admins';
$string['auto_sync_admin_desc'] = 'Sincronizar automáticamente cuando se asigna o quita el rol de administrador del sitio.';
$string['auto_sync_editingteacher'] = 'Sincronización automática de editingteachers';
$string['auto_sync_editingteacher_desc'] = 'Sincronizar automáticamente cuando se asigna o quita el rol de profesor con permiso de edición.';
$string['auto_sync_manager'] = 'Sincronización automática de managers';
$string['auto_sync_manager_desc'] = 'Sincronizar automáticamente cuando se asigna o quita el rol de manager.';
$string['auto_sync_section'] = 'Sincronización automática';
$string['auto_sync_student'] = 'Sincronización automática de students';
$string['auto_sync_student_desc'] = 'Sincronizar automáticamente cuando se matricula o desmatricula a un estudiante.';
$string['auto_sync_teacher'] = 'Sincronización automática de teachers';
$string['auto_sync_teacher_desc'] = 'Sincronizar automáticamente cuando se asigna o quita el rol de profesor sin permiso de edición.';
$string['auto_sync_user'] = 'Sincronización automática de usuarios';
$string['auto_sync_user_desc'] = 'Sincronizar automáticamente cuando se crea un nuevo usuario en la plataforma.';
$string['chat_auth_broken'] = 'Método de autenticación «{$a}»: Moodle lo lee como una cuenta DESHABILITADA y rechaza su token en TODAS las llamadas a servicios web, así que el chat no puede hablar con Moodle. Regenera la identidad para arreglarlo.';
$string['chat_auth_ok'] = 'Método de autenticación «{$a}»: habilitado, así que los servicios web aceptan su token. Sigue sin poder iniciar sesión: la cuenta no tiene contraseña utilizable.';
$string['chat_check'] = 'Comprobar ahora';
$string['chat_create'] = 'Crear la identidad del chat';
$string['chat_create_confirm'] = 'Se creará la identidad del chat con el rol «{$a}» asignado a nivel de sistema, así que el asistente podrá hacer todo lo que ese rol permita en todo el sitio, y cualquier miembro de tu organización en el panel chateará con ella. ¿Continuar?';
$string['chat_error_auth_disabled'] = 'Este sitio tiene deshabilitado el método de autenticación «manual», así que la cuenta de servicio no se puede crear con él, y toda cuenta que Moodle considere deshabilitada tiene su token de servicios web rechazado. Habilítalo en Administración del sitio > Extensiones > Autenticación > Gestionar autenticación y vuelve a intentarlo.';
$string['chat_error_invalid_license'] = 'La licencia no está validada, así que la clave no se puede registrar en el panel.';
$string['chat_error_missing_service'] = 'El servicio web de ese rol no existe en Moodle. Abre la pestaña Servicios y vuelve a intentarlo.';
$string['chat_error_panel_error'] = 'El panel ha rechazado el registro de la clave.';
$string['chat_error_role_not_available'] = 'Ese rol ya no existe en este sitio.';
$string['chat_error_token_failed'] = 'No se ha podido crear el token de servicios web de Moodle.';
$string['chat_error_user_create_failed'] = 'No se ha podido crear la cuenta de servicio en Moodle. Revisa la salida de depuración del sitio para saber por qué.';
$string['chat_error_username_taken'] = 'El nombre de usuario mcpconnector_chat ya lo tiene una cuenta que no creó este plugin, así que no se puede usar como identidad del chat. Renombra o elimina esa cuenta y vuelve a intentarlo.';
$string['chat_heading'] = 'Identidad del chat';
$string['chat_intro'] = 'El chat del panel habla con Moodle a través de una cuenta de servicio propia: un usuario de Moodle que no puede iniciar sesión, que tiene el rol que elijas aquí y que es el dueño del token que usa el asistente. No se crea nada hasta que lo pidas abajo.';
$string['chat_key_never_shown'] = 'La clave se registra directamente en el panel: no se muestra aquí, no se envía por correo y no se guarda en Moodle.';
$string['chat_missing_license'] = 'Valida antes la licencia en la pestaña Licencia: sin ella no se puede registrar la clave en el panel.';
$string['chat_no_roles'] = 'Este sitio no tiene ninguno de los roles que entiende el panel (gestor, profesor con permiso de edición, profesor sin permiso de edición, estudiante, usuario autenticado), así que no hay nada que asignar.';
$string['chat_panel_checked_at'] = 'Última comprobación contra el panel: {$a}';
$string['chat_panel_foreign'] = 'La clave se registró para OTRO panel y ya no funciona. Regenérala.';
$string['chat_panel_gone'] = 'El panel ya no conoce esta clave: allí se ha borrado o revocado. Regenérala.';
$string['chat_panel_missing'] = 'No hay ninguna clave registrada en el panel.';
$string['chat_panel_ok'] = 'Clave registrada en el panel y viva (termina en {$a}).';
$string['chat_panel_unknown'] = 'Clave registrada en el panel (termina en {$a}); pulsa «Comprobar ahora» para confirmar que sigue viva allí.';
$string['chat_provision_failed'] = 'No se ha podido preparar la identidad del chat: {$a}';
$string['chat_provision_success'] = 'Identidad del chat lista: la cuenta, su rol, su token y la clave del panel están en su sitio.';
$string['chat_regenerate'] = 'Regenerar la identidad del chat';
$string['chat_regenerate_confirm'] = 'Se rehará la identidad del chat con el rol «{$a}» asignado a nivel de sistema: la cuenta se recrea si ya no está, se retira su token anterior y se registra una clave nueva en el panel, que revoca la anterior. El chat deja de funcionar con las credenciales viejas en cuanto se ejecute. ¿Continuar?';
$string['chat_registered_at'] = 'Registrada en el panel: {$a}';
$string['chat_role_label'] = 'Rol de la identidad del chat';
$string['chat_role_missing'] = 'La cuenta ha PERDIDO el rol «{$a}» a nivel de sistema. Regenera para volver a asignárselo.';
$string['chat_role_none'] = 'Todavía no hay ningún rol elegido.';
$string['chat_role_ok'] = 'Rol «{$a}» asignado a nivel de sistema.';
$string['chat_role_select'] = 'Rol y creación';
$string['chat_role_select_help'] = 'Solo se ofrecen roles que ya existen en este sitio: el plugin no define un rol propio. Elige el más pequeño que permita al asistente hacer lo que necesitas.';
$string['chat_scope_narrow'] = 'El alcance se puede recortar después desde el panel: solo lectura, herramientas concretas o cursos concretos.';
$string['chat_scope_warning'] = 'Léelo antes de crearla: el rol se asigna A NIVEL DE SISTEMA, así que el asistente verá y hará lo que ese rol permita en TODO el sitio, no dentro de un curso. Y CUALQUIER miembro de tu organización en el panel usará esta identidad cuando chatee: el chat no funciona con la cuenta de Moodle de cada persona.';
$string['chat_service_missing'] = 'La cuenta NO está autorizada en el servicio web de su rol.';
$string['chat_service_ok'] = 'Autorizada en el servicio web de su rol.';
$string['chat_status_heading'] = 'Estado';
$string['chat_status_incomplete'] = 'La identidad del chat está incompleta: el chat no funcionará hasta que la regeneres.';
$string['chat_status_none'] = 'La identidad del chat todavía no se ha creado.';
$string['chat_status_ready'] = 'La identidad del chat está lista.';
$string['chat_token_broken'] = 'Su token NO funciona: una llamada real a servicios web con él fue rechazada ({$a}). Regenera la identidad.';
$string['chat_token_missing'] = 'NO tiene token de servicios web de Moodle.';
$string['chat_token_ok'] = 'Tiene un token de servicios web de Moodle vivo.';
$string['chat_token_untested'] = 'Su token todavía no se ha probado: pulsa «Comprobar ahora» para hacer una llamada real a servicios web con él.';
$string['chat_token_works'] = 'Verificado contra el propio Moodle: una llamada real a servicios web con ese token funciona.';
$string['chat_user_missing'] = 'La cuenta de servicio de Moodle no existe (no se creó nunca, o se ha borrado).';
$string['chat_user_ok'] = 'Cuenta de servicio en Moodle: {$a->name} ({$a->username}, {$a->email}), sin acceso interactivo.';
$string['deprovision'] = 'Desprovisionar';
$string['deprovision_confirm'] = 'Esto revocará todas las claves MCP en el panel y eliminará permanentemente todos los servicios, tokens y autorizaciones de usuario creados por Studio LXD. Esta acción no se puede deshacer. ¿Continuar?';
$string['deprovision_help'] = 'Revoca todas las claves MCP en el panel y elimina todos los servicios, tokens y autorizaciones creados por este plugin en Moodle. La licencia y la conexión con el panel se conservan, para que el plugin pueda volver a autoaprovisionarse después.';
$string['deprovision_panel_warning'] = 'Se eliminaron los servicios y tokens en Moodle, pero el panel no pudo confirmar la revocación de las claves: {$a}. Revísalo manualmente en el panel.';
$string['deprovision_success'] = 'Desprovisión completada: se eliminaron {$a} servicio(s) y se revocaron todas las claves del panel.';
$string['editfunctions'] = 'Editar funciones';
$string['email_body'] = 'Cuerpo del email';
$string['email_body_default'] = 'Hola, {$a->firstname}:' . "

" .
    'Tu acceso a LMS MCP está listo. Hay dos formas de conectar tu asistente de IA:' . "

" .
    '1) Claude Desktop o ChatGPT (recomendado). Añade un conector con la siguiente URL, elige autenticación OAuth e inicia sesión:' . "

" .
    '   {$a->mcpurl}' . "

" .
    '2) Herramientas que aceptan un token (Cursor, scripts, CLI). Usa la URL anterior y envía esta clave como cabecera:' . "

" .
    '   Authorization: Bearer {$a->mcpkey}' . "

" .
    'Mantén esta clave en un lugar seguro y contacta con tu administrador si necesitas una nueva.' . "

" .
    'Puedes consultar la documentación completa sobre cómo configurar el MCP en: {$a->docsurl}';
$string['email_body_desc'] = 'Plantilla del cuerpo del email con la clave MCP. Placeholders: {$a->firstname}, {$a->lastname}, {$a->username}, {$a->email}, {$a->mcpkey}, {$a->mcpurl} (el endpoint MCP), {$a->docsurl} (la guía de conexión).';
$string['email_section'] = 'Envío de claves por email';
$string['email_subject'] = 'Asunto del email';
$string['email_subject_default'] = 'Tu acceso a LMS MCP';
$string['email_subject_desc'] = 'Asunto del email con la clave MCP.';
$string['error_aggregationinvalid'] = 'La agregación {$a->value} no es un método de agregación válido (permitidos: {$a->allowed})';
$string['error_attemptreopenmethod'] = 'attemptreopenmethod debe ser «none», «manual» o «untilpass»';
$string['error_availabilitydisabled'] = 'El acceso restringido está desactivado en todo el sitio: activa primero el ajuste enableavailability (Administración del sitio > Características avanzadas)';
$string['error_availabilityinvalid'] = 'Árbol de disponibilidad no válido: {$a}';
$string['error_availabilitynotjson'] = 'availability debe ser un árbol de disponibilidad en JSON (p. ej. {"op":"&","c":[{"type":"completion","cm":123,"e":1}],"showc":[true]}) o una cadena vacía para quitar todas las restricciones';
$string['error_backupnofile'] = 'La copia de seguridad no ha generado ningún fichero';
$string['error_badgeissuerrole'] = 'No puedes conceder la insignia {$a}: no tienes en el contexto de la insignia ninguno de los roles que acepta su criterio «Concesión manual por rol»';
$string['error_badgenotactive'] = 'La insignia {$a} no está activa: actívala primero en la configuración de la insignia';
$string['error_badgenotmanual'] = 'La insignia {$a} no se puede conceder manualmente: no tiene el criterio «Concesión manual por rol» (añádelo primero en los criterios de la insignia)';
$string['error_badgerecipientnotenrolled'] = 'El usuario {$a->userid} no está matriculado en el curso {$a->courseid}, así que no puede recibir su insignia de curso';
$string['error_badgesdisabled'] = 'Las insignias están desactivadas en todo el sitio (enablebadges)';
$string['error_bookfirstsubchapter'] = 'El primer capítulo no puede ser un subcapítulo';
$string['error_booknochapters'] = 'Un libro necesita al menos un capítulo';
$string['error_captiondefaults'] = 'Como mucho una pista de subtítulos puede ser la predeterminada (isdefault=1)';
$string['error_captioninvalid'] = 'La pista de subtítulos «{$a->label}» no es válida: {$a->reason}';
$string['error_captionlabel'] = 'captions[{$a}].label es obligatorio (máximo 255 caracteres)';
$string['error_captionlanguage'] = 'Pista «{$a->label}»: «{$a->language}» no es una etiqueta de idioma BCP 47 válida (p. ej. es, en, pt-BR)';
$string['error_captionsneedupload'] = 'Las pistas de subtítulos y la transcripción necesitan un vídeo subido (esta actividad reproduce desde «{$a}»): indica videourl para subir uno';
$string['error_captiontoolarge'] = 'La pista de subtítulos «{$a->label}» ocupa más de {$a->max}';
$string['error_certificatetoolmissing'] = 'Los certificados de curso necesitan la herramienta Gestor de certificados (tool_certificate), que no está instalada en este sitio';
$string['error_certtemplatehasissues'] = 'La plantilla no se puede cambiar: esta actividad ya ha emitido {$a} certificado(s) con la actual (igual que en el formulario de ajustes)';
$string['error_certtemplatenotavailable'] = 'La plantilla de certificado {$a->id} no existe o no se puede usar en este curso. Plantillas disponibles: {$a->valid}';
$string['error_cmnocompletion'] = 'cmid {$a} no tiene configurado el seguimiento de finalización: configúralo primero con local_mcpconnector_update_module';
$string['error_cmnotincourse'] = 'cmid {$a->cmid} no pertenece al curso {$a->courseid}';
$string['error_completionaggregation'] = 'La agregación debe ser «all» o «any»';
$string['error_completionlocked'] = 'Los criterios de finalización del curso {$a} están bloqueados porque ya hay estudiantes con datos de finalización del curso. Guardarlos borraría esos datos: vuelve a llamar con unlock=true para hacerlo (como el botón «Desbloquear criterios y eliminar los datos de finalización existentes» del formulario)';
$string['error_completionnothingtorequire'] = 'Nada que exigir: no hay actividades con seguimiento en el curso y no se ha indicado gradepass';
$string['error_completionpercentrange'] = 'completionpercent debe estar entre 0 y 100 (recibido {$a})';
$string['error_completionscormstatus'] = 'completionscormstatus debe ser «passed», «completed», «passedorcompleted» o «none»';
$string['error_contentbankcontext'] = 'El banco de contenido no está disponible en este contexto (el sitio restringe dónde se puede usar)';
$string['error_contentbankrejected'] = 'El banco de contenido no ha aceptado el fichero (¿tipo no admitido?)';
$string['error_contentbankunsupported'] = 'El banco de contenido no puede guardar «{$a->filename}»: su extensión falta o no está admitida para ti aquí. Extensiones admitidas: {$a->supported}';
$string['error_contentpageonly'] = 'content solo se admite en mod_page (recibido «{$a}»); el cuerpo de una etiqueta es su descripción (intro)';
$string['error_coursebadgesdisabled'] = 'Las insignias de curso están desactivadas en todo el sitio (badges_allowcoursebadges)';
$string['error_coursecategorydelete'] = 'No se borra la categoría de nivel de curso (eliminaría todo el árbol del libro de calificaciones)';
$string['error_coursecompletiondisabled'] = 'El curso tiene desactivado el seguimiento de finalización: actívalo primero (lo hace local_mcpconnector_set_course_completion, o core_course_update_courses con enablecompletion=1)';
$string['error_downloadempty'] = 'La descarga ha fallado: el fichero está vacío';
$string['error_downloadfailed'] = 'La descarga ha fallado: {$a}';
$string['error_downloadnofile'] = 'La descarga no ha generado ningún fichero';
$string['error_enrolpluginmissing'] = 'El método de matriculación "{$a}" no está instalado en este sitio, así que no se pueden quitar sus matrículas';
$string['error_externalurlinvalid'] = 'externalurl debe ser una URL http(s) válida (obligatoria para mod_url)';
$string['error_filetoolarge'] = 'El fichero supera el límite de 512 MiB';
$string['error_formsectionunknown'] = 'El formulario de ajustes no tiene la sección «{$a->name}»; sus secciones son: {$a->valid}';
$string['error_gradecategorynotincourse'] = 'Categoría de calificación {$a->id} no encontrada en el curso {$a->courseid}';
$string['error_gradeitemnotincourse'] = 'Elemento de calificación {$a->id} no encontrado en el curso {$a->courseid}';
$string['error_grademaxitemtype'] = 'grademax no se admite en elementos de tipo «{$a}»';
$string['error_grademaxpositive'] = 'grademax debe ser mayor que 0';
$string['error_grademaxquizonly'] = 'grademax solo se admite en elementos de módulos de cuestionario (este elemento pertenece a mod_{$a}); cambia en su lugar el ajuste de calificación de esa actividad';
$string['error_gradeorscale'] = 'Indica grade (puntos) O scaleid, no ambos';
$string['error_httpsurlrequired'] = '{$a} debe ser una URL https://';
$string['error_idnumbertaken'] = 'El número de ID «{$a->idnumber}» ya se usa en el curso {$a->courseid} (en otra actividad o elemento de calificación)';
$string['error_importcmtype'] = 'cmid debe ser un cuestionario o un módulo de banco de preguntas (recibido «{$a}»)';
$string['error_importfailed'] = 'La importación de preguntas ha fallado: {$a}';
$string['error_importformat'] = 'format debe ser uno de: {$a}';
$string['error_importonesource'] = 'Indica exactamente uno de questions (texto en línea) o fileurl';
$string['error_importonetarget'] = 'Indica exactamente uno de cmid (cuestionario o banco de preguntas) o courseid (banco del curso)';
$string['error_jobnotfound'] = 'No se encuentra el trabajo {$a} (solo puede consultarlo quien lo inició, y se conserva 30 días)';
$string['error_limitnegative'] = 'limit debe ser 0 (sin límite) o un número positivo de preguntas';
$string['error_ltineedstool'] = 'Una actividad Herramienta externa (lti) se crea a partir de una herramienta preconfigurada: pasa settings {"typeid": N} con un id de local_mcpconnector_list_lti_tools (Moodle ya no crea herramientas configuradas a mano)';
$string['error_matchgrades'] = 'matchgrades debe ser «error» o «nearest»';
$string['error_moduledisabled'] = 'El módulo «{$a}» está desactivado en este sitio (Administración del sitio > Extensiones > Módulos de actividad > Gestionar actividades)';
$string['error_moduleformmissing'] = 'El módulo «{$a}» no tiene formulario de ajustes (mod_form.php), así que sus ajustes no se pueden leer ni cambiar por esta vía';
$string['error_moduleformredirects'] = 'La página de ajustes de «{$a}» redirige a otro sitio en lugar de mostrar un formulario (las subsecciones se editan como secciones del curso: usa local_mcpconnector_update_section), así que no se puede usar aquí';
$string['error_moduleformtarget'] = 'Indica cmid (una actividad existente) o courseid y modname (una nueva)';
$string['error_notcoursebackup'] = 'El archivo no es una copia de seguridad de curso de Moodle (no hay moodle_backup.xml)';
$string['error_noth5ppackage'] = 'El fichero no es un paquete H5P (no hay h5p.json en el zip)';
$string['error_notmbz'] = 'El fichero no es un archivo .mbz válido';
$string['error_notmodtype'] = 'El módulo {$a->cmid} no existe o no es una actividad {$a->modname}';
$string['error_notscormpackage'] = 'El fichero no es un paquete SCORM (no hay imsmanifest.xml en el zip)';
$string['error_notvideo'] = 'El fichero no es un vídeo (tipo detectado: {$a}); usa MP4, M4V o WebM';
$string['error_nouserenrolment'] = 'El usuario {$a->userid} no tiene ninguna matrícula en el curso {$a->courseid} con el método "{$a->enrol}" y la instancia {$a->instanceid}: core_enrol_get_course_enrolment_methods lista los métodos del curso';
$string['error_purgeonetarget'] = 'Indica exactamente uno de categoryid o questionids';
$string['error_quizgrademaxrequires42'] = 'Cambiar la calificación máxima del cuestionario requiere Moodle 4.2 o posterior';
$string['error_quizrulesonly'] = 'completionpassorattemptsexhausted/completionminattempts solo sirven para mod_quiz (recibido «{$a}»)';
$string['error_randomcountrange'] = 'count debe estar entre 1 y 100';
$string['error_requirescategorymanager'] = '{$a} requiere Moodle 4.5 o posterior (este sitio ejecuta una versión anterior)';
$string['error_requiresqbankmodel'] = '{$a} requiere Moodle 5.0 o posterior (los bancos de preguntas son módulos de curso desde la 5.0; este sitio ejecuta una versión anterior)';
$string['error_restoreprecheck'] = 'La comprobación previa de la restauración ha fallado: {$a}';
$string['error_scalenotincourse'] = 'La escala {$a->id} no se puede usar en el curso {$a->courseid}: debe ser una escala del sitio (estándar) o una de las escalas propias de este curso';
$string['error_scaletooshort'] = 'La escala debe tener al menos 2 valores separados por comas (el peor primero)';
$string['error_scormnothingtoupdate'] = 'Nada que actualizar: indica packageurl y/o al menos un ajuste';
$string['error_scormrulesonly'] = 'completionscormstatus/completionstatusallscos solo sirven para mod_scorm (recibido «{$a}»)';
$string['error_sectionnothingtoupdate'] = 'Nada que actualizar: indica al menos uno de name, summary, summaryformat o visible';
$string['error_sectionnumoutofrange'] = 'El número de sección {$a->sectionnum} está fuera de rango: las secciones nuevas deben estar entre 0 y {$a->max} (el máximo del sitio, moodlecourse/maxsections)';
$string['error_settinglocked'] = 'El ajuste «{$a->name}» de esta actividad {$a->modname} está bloqueado ahora mismo por su formulario de ajustes (bloqueo del administrador, datos existentes…), así que no se puede cambiar';
$string['error_settingnotallowed'] = '{$a->name} debe ser uno de: {$a->allowed} (recibido «{$a->value}»)';
$string['error_settingsinvalid'] = 'El formulario de ajustes de {$a->modname} rechazó los valores y no se guardó nada: {$a->errors}';
$string['error_settingsnotjson'] = 'settings debe ser un objeto JSON en una cadena, p. ej. {"timeopen": 1767225600, "attempts": 2} (local_mcpconnector_get_module_form enumera los campos)';
$string['error_settingstored'] = '{$a->name}: {$a->message} (un valor guardado previamente que esta llamada no cambió y que el formulario de Moodle ya no acepta; corrígelo en la misma llamada, p. ej. settings {$a->fix})';
$string['error_settingunknown'] = 'El formulario de ajustes de {$a->modname} no tiene el campo «{$a->name}» (local_mcpconnector_get_module_form enumera los campos)';
$string['error_settingvalue'] = 'Valor no válido para «{$a->name}»: {$a->reason}';
$string['error_shortnametaken'] = 'El nombre corto «{$a}» ya lo usa otro curso: elige otro, u omítelo para derivar uno único de la copia de seguridad';
$string['error_sitecompletiondisabled'] = 'El seguimiento de finalización está desactivado en todo el sitio (Administración del sitio > Características avanzadas)';
$string['error_supervideonotcreated'] = 'La actividad Super Video no ha quedado como se pidió y se ha borrado: {$a}';
$string['error_supervideonothingtoupdate'] = 'Nada que actualizar: indica videourl, captions, captionsmode=replace y/o al menos un ajuste';
$string['error_supervideoversion'] = 'Hace falta Super Video (mod_supervideo) {$a->required} (3.4.2) o posterior; este sitio tiene {$a->installed}';
$string['error_tempfilewrite'] = 'No se puede escribir el fichero temporal de la descarga';
$string['error_toomanycaptions'] = 'Una actividad admite como mucho {$a->max} pistas de subtítulos ({$a->existing} que se conservan + {$a->given} nuevas)';
$string['error_transcriptneedscaptions'] = 'La transcripción (transcriptenabled=1) necesita al menos una pista de subtítulos';
$string['error_unenrolnocapability'] = 'Para quitar la matrícula {$a->ueid} (método "{$a->enrol}", instancia {$a->instanceid}) hace falta la capacidad enrol/{$a->enrol}:unenrol en el curso {$a->courseid}';
$string['error_unenrolnotallowed'] = 'El método de matriculación "{$a->enrol}" no permite quitar a mano la matrícula {$a->ueid} (instancia {$a->instanceid}): la gestiona el propio método (p. ej. una cohorte, un metaenlace o una base de datos externa)';
$string['error_unknownmodule'] = 'Tipo de módulo desconocido «{$a}»';
$string['error_uploadfailed'] = 'La subida ha fallado: {$a}';
$string['error_uploadurlhttps'] = 'uploadurl debe ser una URL https:// (genera una con moodle_request_file_upload)';
$string['error_urlonlyparams'] = 'externalurl/display solo sirven para mod_url (recibido «{$a}»)';
$string['error_usernotfound'] = 'Usuario {$a} no encontrado';
$string['error_weightrange'] = 'weight debe ser un porcentaje entre 0 y 100';
$string['event_chat_identity_provisioned'] = 'Identidad del chat aprovisionada';
$string['event_key_activated'] = 'Clave MCP reactivada';
$string['event_key_regenerated'] = 'Clave MCP regenerada';
$string['event_key_revoked'] = 'Clave MCP revocada';
$string['event_key_suspended'] = 'Clave MCP suspendida';
$string['event_license_updated'] = 'Licencia del MCP Connector actualizada';
$string['event_oauth_token_issued'] = 'Cliente MCP autorizado (OAuth)';
$string['event_services_deprovisioned'] = 'Servicios MCP desaprovisionados';
$string['existing_users'] = 'Usuarios existentes';
$string['field_automaticsend'] = 'Envío automático';
$string['fixhint_or'] = 'o';
$string['health_auto_sync'] = 'Servicios con auto-sync';
$string['health_heading'] = 'Salud de la conexión';
$string['health_keys'] = 'Claves MCP';
$string['health_keys_detail'] = '{$a->active} activas · {$a->suspended} suspendidas · {$a->revoked} revocadas · {$a->expired} caducadas';
$string['health_last_sync'] = 'Última sincronización de usuarios';
$string['health_panel_checked'] = 'Última verificación de licencia';
$string['health_panel_status'] = 'Conectividad con el panel (cacheada)';
$string['health_telemetry'] = 'Telemetría (opt-in)';
$string['health_telemetry_failed'] = 'La telemetría falló: {$a}';
$string['health_telemetry_hint'] = 'Activa la telemetría en la pestaña Configuración para compartir versiones y número de claves con el panel (ayuda al soporte — nunca datos personales).';
$string['health_telemetry_last'] = 'último envío:';
$string['health_telemetry_send'] = 'Enviar ahora';
$string['health_telemetry_sent'] = 'Telemetría enviada al panel.';
$string['health_versions'] = 'Versiones';
$string['invalidservice'] = 'Servicio desconocido.';
$string['key_action_for'] = '{$a->action} ({$a->user})';
$string['key_activate'] = 'Activar';
$string['key_activate_failed'] = 'No se pudo activar la clave.';
$string['key_activated'] = 'Clave activada.';
$string['key_lifetime_days'] = 'Vigencia de la clave (días)';
$string['key_lifetime_days_desc'] = 'Cuánto tiempo es válida una clave MCP recién emitida. 0 significa sin caducidad. Las claves se renuevan automáticamente antes de caducar (se envía una nueva por email al usuario).';
$string['key_regen_failed'] = 'No se pudo regenerar la clave.';
$string['key_regenerate_confirm'] = '¿Regenerar la clave MCP de {$a}? La clave actual se revoca y se envía una nueva por email.';
$string['key_regenerate_email'] = 'Regenerar y enviar clave';
$string['key_regenerated'] = 'Clave regenerada.';
$string['key_revoke'] = 'Revocar';
$string['key_revoke_confirm'] = '¿Revocar la clave MCP de {$a}? Esta acción es permanente y no se puede deshacer.';
$string['key_revoke_failed'] = 'No se pudo revocar la clave.';
$string['key_revoked'] = 'Clave revocada.';
$string['key_send_failed'] = 'No se pudo enviar el email con la clave.';
$string['key_send_queued'] = 'Clave regenerada. El correo se está enviando en segundo plano.';
$string['key_sent'] = 'Email de clave enviado.';
$string['key_status_active'] = 'Activa';
$string['key_status_other_panel'] = 'Otro panel';
$string['key_status_other_panel_help'] = 'Esta clave se emitió para otro panel y dejó de funcionar cuando el sitio se emparejó con el actual. Regenérala para emitir una clave válida.';
$string['key_status_revoked'] = 'Revocada';
$string['key_status_suspended'] = 'Suspendida';
$string['key_suspend'] = 'Suspender';
$string['key_suspend_failed'] = 'No se pudo suspender la clave.';
$string['key_suspended'] = 'Clave suspendida.';
$string['keys_actions'] = 'Acciones';
$string['keys_created'] = 'Creada';
$string['keys_empty'] = 'Aún no hay claves registradas para esta licencia.';
$string['keys_key'] = 'Clave';
$string['keys_missing_license'] = 'Configura una licencia antes de gestionar las claves.';
$string['keys_refresh'] = 'Actualizar desde el panel';
$string['keys_refresh_failed'] = 'No se pudieron actualizar las claves desde el panel: {$a}';
$string['keys_refreshed'] = 'Estados de las claves actualizados desde el panel.';
$string['keys_regenerate_all'] = 'Regenerar todas las claves y enviarlas por correo';
$string['keys_regenerate_all_confirm'] = '¿Regenerar las claves MCP de todos los usuarios afectados? Usuarios afectados: {$a}. Cada clave actual se revoca y se sustituye, y cada usuario recibe por correo una clave nueva: la anterior deja de funcionar de inmediato.';
$string['keys_regenerate_all_done'] = 'Claves regeneradas y enviadas: {$a}.';
$string['keys_regenerate_all_failed'] = 'Claves que no se han podido regenerar: {$a}.';
$string['keys_regenerate_all_none'] = 'Todas las claves pertenecen ya al panel actual.';
$string['keys_regenerate_all_queued'] = 'Las claves se están regenerando en segundo plano (usuarios afectados: {$a}). Cada usuario recibirá por correo su clave nueva según se emita.';
$string['keys_role'] = 'Roles';
$string['keys_section'] = 'Claves MCP';
$string['keys_sent'] = 'Enviado';
$string['keys_status'] = 'Estado';
$string['keys_user'] = 'Usuario';
$string['license_admin_notice'] = 'MCP Connector necesita una licencia válida para funcionar. Configúrala en {$a}.';
$string['license_checked_at'] = 'Última comprobación: {$a}';
$string['license_config_required'] = 'Para cambiar la licencia o el secreto del panel hace falta la capacidad de configuración del sitio (moodle/site:config).';
$string['license_empty'] = 'La clave de licencia es obligatoria.';
$string['license_error'] = 'La licencia es incorrecta o no se pudo verificar.';
$string['license_heading'] = 'Licencia';
$string['license_help'] = 'Introduce tu clave de licencia y valídala.';
$string['license_label'] = 'Clave de licencia';
$string['license_ok'] = 'Licencia verificada.';
$string['license_ok_panel_changed'] = 'Licencia verificada, pero contra un panel distinto del que se venía usando. Las claves emitidas para el panel anterior ya no funcionan: regenéralas.';
$string['license_recheck'] = 'Verificar ahora';
$string['license_required'] = 'Se requiere una licencia válida para activar Studio LXD.';
$string['license_save'] = 'Validar licencia';
$string['license_status_error'] = 'Incorrecta';
$string['license_status_label'] = 'Estado de licencia: {$a}';
$string['license_status_missing'] = 'No configurada';
$string['license_status_ok'] = 'Configurada';
$string['mcpconnector:manage'] = 'Gestionar MCP Connector';
$string['missing'] = 'Falta';
$string['missingservice'] = 'Falta el registro del servicio.';
$string['ok'] = 'OK';
$string['panel_changed_warning'] = 'Claves MCP emitidas para otro panel: {$a}. Dejaron de funcionar cuando el sitio se emparejó con el panel actual y seguirán sin funcionar hasta que se regeneren. Al regenerarlas se revoca cada una y se envía por correo una clave nueva a su usuario.';
$string['panel_error_email_failed'] = 'La clave se regeneró, pero no se pudo enviar el correo.';
$string['panel_error_invalid_body'] = 'El panel rechazó la solicitud por malformada.';
$string['panel_error_invalid_credentials'] = 'El panel rechazó la clave de licencia o el secreto del panel.';
$string['panel_error_invalid_license'] = 'Configura y valida una licencia antes de realizar esta acción.';
$string['panel_error_invalid_user'] = 'El usuario de Moodle de esta clave ya no existe.';
$string['panel_error_key_revoked'] = 'La clave está revocada y ya no puede modificarse.';
$string['panel_error_missing_panel_secret'] = 'El secreto del panel no está configurado. Introduce el par clave de licencia + secreto emitido por tu panel.';
$string['panel_error_missing_signature'] = 'Faltaba la firma de la solicitud o no se pudo verificar. Revisa el secreto del panel.';
$string['panel_error_no_service'] = 'El usuario ya no está asignado a ningún servicio MCP.';
$string['panel_error_not_found'] = 'La clave no se encontró en el panel.';
$string['panel_error_rate_limited'] = 'Demasiadas solicitudes al panel. Inténtalo de nuevo en un minuto.';
$string['panel_error_regenerate_failed'] = 'No se ha podido regenerar la clave.';
$string['panel_error_revoke_failed'] = 'No se ha podido revocar la clave anterior en el panel.';
$string['panel_error_server_error'] = 'El panel notificó un error interno.';
$string['panel_error_unknown'] = 'El panel devolvió un error inesperado.';
$string['panel_error_url_mismatch'] = 'La URL de este sitio no coincide con la registrada en el panel.';
$string['panel_pair_notice'] = 'El par clave de licencia + secreto del panel se muestra solo UNA VEZ al crear la conexión en el panel. Si pierdes el secreto no se puede recuperar: rota (regenera) el par en el panel e introduce aquí los nuevos valores.';
$string['panel_secret'] = 'Secreto del panel';
$string['panel_secret_help'] = 'Secreto compartido con el que se firma cada petición que el plugin envía al panel.';
$string['panel_secret_missing'] = 'El secreto del panel no está configurado. Introduce el par clave de licencia + secreto emitido por tu panel.';
$string['panel_url'] = 'URL del panel';
$string['pluginname'] = 'MCP Connector for Moodle';
$string['potential_users'] = 'Usuarios potenciales';
$string['privacy:metadata:jobs'] = 'Trabajos en segundo plano (copia de seguridad o restauración de cursos) que un usuario inició mediante los servicios web.';
$string['privacy:metadata:jobs:error'] = 'Por qué falló el trabajo, si falló.';
$string['privacy:metadata:jobs:params'] = 'Los parámetros del trabajo (curso, categoría, nombres y URL de transferencia), que se borran al terminar.';
$string['privacy:metadata:jobs:result'] = 'El resultado del trabajo (nombre y tamaño de la copia, o el curso restaurado).';
$string['privacy:metadata:jobs:status'] = 'El estado del trabajo.';
$string['privacy:metadata:jobs:timecreated'] = 'Cuándo se inició el trabajo.';
$string['privacy:metadata:jobs:timemodified'] = 'Cuándo cambió por última vez el estado del trabajo.';
$string['privacy:metadata:jobs:type'] = 'El tipo de trabajo (copia o restauración).';
$string['privacy:metadata:jobs:userid'] = 'El usuario que inició el trabajo.';
$string['privacy:metadata:localkeys'] = 'Metadata de claves MCP almacenada localmente (nunca valores de claves ni tokens).';
$string['privacy:metadata:localkeys:expiresat'] = 'Cuándo caduca la clave, si tiene caducidad.';
$string['privacy:metadata:localkeys:keylast4'] = 'Los últimos 4 caracteres de la clave, para identificarla.';
$string['privacy:metadata:localkeys:panelfingerprint'] = 'Un hash que identifica la conexión del panel que emitió la clave.';
$string['privacy:metadata:localkeys:panelkeyid'] = 'El identificador de la clave en el panel.';
$string['privacy:metadata:localkeys:roles'] = 'Los roles de Moodle con los que puede actuar la clave.';
$string['privacy:metadata:localkeys:sentat'] = 'Cuándo se envió la clave por email al usuario.';
$string['privacy:metadata:localkeys:status'] = 'El estado de la clave (activa, suspendida o revocada).';
$string['privacy:metadata:localkeys:timecreated'] = 'Cuándo se creó la clave.';
$string['privacy:metadata:localkeys:timemodified'] = 'Cuándo se modificó por última vez el registro de la clave.';
$string['privacy:metadata:localkeys:userid'] = 'El usuario al que pertenece la clave MCP.';
$string['privacy:metadata:moodlemcp'] = 'Datos enviados al panel del MCP Connector (el servicio de Studio LXD) para crear y gestionar las claves MCP del usuario. Con esa clave, el asistente de IA que conecte el usuario puede consultar y modificar en Moodle todo lo que permita su token de servicios web.';
$string['privacy:metadata:moodlemcp:expiresat'] = 'Cuándo caduca la clave, si tiene caducidad.';
$string['privacy:metadata:moodlemcp:fullname'] = 'El nombre completo del usuario y su rol principal, usados como etiqueta de la clave en el panel.';
$string['privacy:metadata:moodlemcp:roles'] = 'Los roles del usuario mapeados a servicios MCP.';
$string['privacy:metadata:moodlemcp:token'] = 'El token de servicios web generado para el usuario, con el que el panel llama a Moodle en su nombre.';
$string['privacy:metadata:moodlemcp:userid'] = 'El ID de usuario de Moodle.';
$string['privacy:metadata:preference:optout'] = 'Los servicios MCP de los que un administrador quitó al usuario, para que la sincronización automática no lo vuelva a añadir.';
$string['secret_keep_blank'] = 'Déjalo en blanco para mantener el valor actual.';
$string['service_edit_heading'] = 'Editar funciones del servicio "{$a}"';
$string['service_functions'] = 'Funciones permitidas';
$string['service_name_admin'] = 'Administrador';
$string['service_name_editingteacher'] = 'Profesor';
$string['service_name_manager'] = 'Gestor';
$string['service_name_student'] = 'Estudiante';
$string['service_name_teacher'] = 'Profesor sin permiso de edición';
$string['service_name_user'] = 'Usuario identificado';
$string['service_restore'] = 'Restaurar servicio';
$string['service_restore_confirm'] = '¿Restaurar el servicio "{$a}" a su lista de funciones base? Esto sobrescribe la lista actual.';
$string['service_restore_failed'] = 'No se pudo restaurar la configuración base del servicio.';
$string['service_restored'] = 'Servicio "{$a}" restaurado a la configuración base.';
$string['service_updated'] = 'Servicio "{$a}" actualizado.';
$string['services_created'] = 'Se crearon {$a} servicio(s) de Studio LXD.';
$string['services_heading'] = 'Servicios';
$string['services_table_actions'] = 'Acciones';
$string['services_table_service'] = 'Servicio';
$string['services_table_status'] = 'Estado';
$string['tab_chat'] = 'Chat';
$string['tab_health'] = 'Salud';
$string['tab_keys'] = 'Claves';
$string['tab_license'] = 'Licencia';
$string['tab_services'] = 'Servicios';
$string['tab_settings'] = 'Configuración';
$string['tab_users'] = 'Usuarios';
$string['task_course_transfer'] = 'Trabajo de copia/restauración de cursos del MCP Connector';
$string['task_sync_users'] = 'Sincronizar usuarios de Studio LXD';
$string['taskfailed'] = 'Ha fallado una tarea del MCP Connector: {$a}';
$string['telemetry_enabled'] = 'Enviar telemetría al panel';
$string['telemetry_enabled_desc'] = 'Opt-in: comparte con el panel las versiones de plugin/Moodle/PHP y el NÚMERO de claves aproximadamente una vez al día (nunca datos personales). Ayuda al soporte a diagnosticar problemas de forma proactiva.';
$string['telemetry_section'] = 'Telemetría';
$string['users_add'] = 'Añadir';
$string['users_add_failed_plural'] = '{$a} usuarios no se pudieron añadir.';
$string['users_add_failed_singular'] = '1 usuario no se pudo añadir.';
$string['users_added_email_queued'] = 'Las claves se están enviando por correo en segundo plano.';
$string['users_added_plural'] = 'Se añadieron {$a} usuarios.';
$string['users_added_singular'] = 'Se añadió 1 usuario.';
$string['users_assigned'] = 'Usuarios asignados';
$string['users_available'] = 'Usuarios disponibles';
$string['users_bulk_queued'] = 'Se procesarán {$a} usuarios en segundo plano durante los próximos minutos (cron). Sus claves se envían por correo a medida que se crean.';
$string['users_manage'] = 'Gestionar usuarios';
$string['users_remove'] = 'Quitar';
$string['users_removed_plural'] = 'Se quitaron {$a} usuarios.';
$string['users_removed_singular'] = 'Se quitó 1 usuario.';
$string['users_sync_all'] = 'Sincronizar todo';
$string['users_sync_queued'] = 'Sincronización en cola. Se ejecutará en segundo plano.';
$string['warning_completionunlocked'] = 'Se desbloquearon los ajustes de finalización porque ya hay estudiantes con datos de finalización en esta actividad: Moodle recalcula su finalización con las reglas nuevas';
$string['warning_gradepassabovemax'] = 'gradepass ({$a->gradepass}) está por encima de grademax ({$a->grademax}); fija un gradepass coherente con esta misma herramienta';
$string['warning_minutesrounded'] = '{$a->name}: los minutos se redondearon hacia abajo a un múltiplo de {$a->step}, el paso que permite el formulario';
$string['warning_settingadjusted'] = '{$a->name} se guardó como {$a->stored} en lugar de {$a->wanted} (el módulo lo ajustó)';
$string['warning_settingnoeffect'] = '{$a->name} no tiene efecto con el resto de valores: {$a->onlyif}';
$string['warning_supervideocompletionkept'] = 'completionpercent ha cambiado: las finalizaciones ya registradas no se recalculan';
$string['warning_supervideocompletionreset'] = 'La finalización ha pasado a automática: se ha reiniciado y recalculado la finalización de esta actividad para todos los estudiantes';
$string['warning_supervideofilename'] = 'El vídeo se ha guardado como «{$a}» (el nombre indicado no acababa en .mp4, .m4v o .webm)';
$string['warning_supervideotranscriptoff'] = 'Se ha desactivado la transcripción: a la actividad no le quedan pistas de subtítulos';
$string['warning_supervideovideofiles'] = 'El área de vídeo de la actividad tiene {$a} ficheros en vez de uno; revisa la actividad en Moodle';
$string['warning_supervideoviews'] = 'Vídeo sustituido: se conservan los visionados y finalizaciones registrados; si ha cambiado la duración, el porcentaje guardado de cada estudiante sigue siendo el antiguo';
