# Auditoría de local_mcpconnector frente a Moodle 5.3

**Fecha:** 2026-10-11
**Versión auditada:** 1.3.5 (`$plugin->version = 2026092901`, commit `728dcb3`)
**Referencia:** Moodle 5.3.0 (`MOODLE_503_STABLE`, build 20261005) y 5.2 (`MOODLE_502_STABLE`), contrastados contra el código fuente real de ambos.
**Alcance:** compatibilidad con 5.3, seguridad y corrección, rendimiento y escalabilidad, y buenas prácticas de desarrollo de plugins (checklist del directorio de plugins).

---

## 0. Resumen ejecutivo

| Área | Estado | Lo más importante |
|---|---|---|
| Compatibilidad 5.3 | 🟢 **Funciona.** No hay nada fatal. | `user_create_user()`/`user_update_user()` están deprecadas en 5.3. El callback heredado `before_standard_top_of_body_html` emite un aviso de depuración. La dedup de tareas adhoc cambia de comportamiento. |
| Seguridad | 🟠 No hay nada crítico explotable sin precondiciones. | Hay dos posibles escaladas: la adopción de la cuenta del chat y el OAuth sin consentimiento. Además, `issue_badge` se salta las reglas de core, el invitado puede obtener un token y la capability `manage` puede tocar licencia y secreto. |
| Corrección | 🟠 | El fingerprint del panel está siempre vacío desde la 1.3.5, así que la detección de cambio de panel no funciona. `backup_course` falla para quien no es manager. `set_course_completion` borra el progreso de todos los alumnos. |
| Rendimiento | 🔴 en sitios grandes | `sync_users` recorre **todos** los usuarios cada 30 minutos con unas 10–13 consultas y un lock por usuario. Hay N+1 en la limpieza de claves y faltan índices. |
| Buenas prácticas | 🟠 | El truco `$_SERVER['DOCUMENT_ROOT']`, los ajustes hechos a mano, los textos en inglés escritos en el código, la falta de plantillas y eventos, y un `lib.php` monolítico de 3.060 líneas. |
| Estilo y CI | 🟢 | `phpcs` (moodle-cs 3.7.0) y `php -l` (PHP 8.4) pasan limpios contra 5.3. La matriz de CI no incluye 5.3. |

Moodle 5.3 exige **PHP ≥ 8.3**, **PostgreSQL 17**, **MariaDB 11.4** y **MySQL 8.4** (`public/admin/environment.xml`).

### Prioridades recomendadas

1. **Antes de declarar soporte de 5.3** (cambios pequeños):
   - Sustituir `user_create_user`/`user_update_user` (C1).
   - Añadir `db/hooks.php` (C2).
   - Añadir 5.3 al CI y a `version.php` (C9).
2. **Seguridad y corrección** (siguiente release):
   - Cuenta del chat (S1), OAuth (S2), insignias (S3), creación de módulos (S4), finalización del curso (S5), backup (S6).
   - Fingerprint del panel (K1), invitado en OAuth (S7), capability `manage` (S9).
3. **Rendimiento:**
   - Rehacer `sync_users` de forma incremental (P1) y quitar el N+1 de limpieza (P2).
   - Índices y retención (P7).
   - Observers más ligeros (P3).
4. **Refactor de buenas prácticas** (a medio plazo):
   - `config.php` (B1), Hooks, ajustes de administración (B4), cadenas (B5), plantillas y eventos.
   - Partir `lib.php` y subir `requires` a 4.5 LTS.

---

## 1. Compatibilidad con Moodle 5.3

**Método:**
- Lectura completa de la sección `## 5.3` de `UPGRADING.md` (líneas 9-1048) y de la sección 5.2.
- Inventario de todas las APIs core que usa el plugin y verificación de cada una en `moodle503/public/`.
- Diff de 5.2 a 5.3 de los ficheros core que usa el plugin.

**Resultado:** todos los `require_once($CFG->dirroot/libdir …)` resuelven en 5.3, no se usa ninguna clase ni función eliminada y no hay parámetros nullable implícitos ni propiedades dinámicas (PHP 8.4).

### C1 · ALTO · `user_create_user()` / `user_update_user()` deprecadas en 5.3 *(verificado)*
- **Dónde:** `lib.php:2655` y `lib.php:2693`, en la creación y reparación de la cuenta de servicio del chat.
- **Evidencia:**
  - `public/lib/deprecatedlib.php:736` y `:752` llevan `#[\core\attribute\deprecated('\core\user::create_user()', since: '5.3', mdl: 'MDL-82650')]`.
  - La eliminación definitiva está prevista para 6.0 (MDL-89001).
  - Referencia en `UPGRADING.md:210-240`.
- **Impacto:** aviso de depuración en cada creación o reparación. Cualquier test PHPUnit que pase por ahí falla por debugging inesperado.
- **Arreglo (compatible con 4.2):**
  ```php
  if (method_exists(\core\user::class, 'create_user')) {
      $userid = \core\user::create_user($record, false, true);
  } else {
      $userid = user_create_user($record, false, true);
  }
  // Ídem con \core\user::update_user($update, false, true).
  ```

### C2 · ALTO · Callback heredado `before_standard_top_of_body_html` sin hook *(verificado)*
- **Dónde:** `lib.php:1442`. No existe `db/hooks.php`.
- **Evidencia:**
  - `public/lib/classes/hook/output/before_standard_top_of_body_html_generation.php:29` declara `#[replaces_callbacks('before_standard_top_of_body_html')]`.
  - `public/lib/moodlelib.php:7180-7194` emite `debugging("Callback … should be migrated to new hook callback …")` en cada página con depuración de desarrollador.
  - El docblock de `lib.php:1430-1440` afirma que no hay aviso, y es **incorrecto**.
- **Efecto adicional:** como el callback vive en `lib.php`, core incluye `lib.php` (3.060 líneas) y `db/service_functions.php` (3.528 líneas) **en todas las páginas y para todos los usuarios**.
- **Arreglo:**
  - Crear `db/hooks.php` registrando `\core\hook\output\before_standard_top_of_body_html_generation`, con una clase `\local_mcpconnector\hook_callbacks` que llame a `$hook->add_html(...)`.
  - Mantener la función heredada mientras se soporten 4.2 y 4.3: core la ignora sin avisar si el hook está presente.
  - Al subir a 4.4+, borrar la función heredada.

### C3 · MEDIO · Cambio en la dedup de `queue_adhoc_task($task, true)`
- **Dónde:** `classes/observer.php:66,105,133,148`, `keys.php:136` y `users.php:181`.
- **Evidencia:**
  - MDL-86422, `UPGRADING.md:1045`.
  - `public/lib/classes/task/manager.php:308-405`: nueva columna `task_adhoc.identityhash` con índice único. La búsqueda de duplicados ya no excluye las tareas **en ejecución**.
- **Impacto (inferido de la lectura del código, no reproducido):** si `sync_user_adhoc` del usuario X está ejecutándose y llega otro `role_assigned` para X, el nuevo encolado se descarta. El cambio no se aplica hasta el siguiente `sync_users` (30 minutos). No es fatal.
- **Arreglo:** documentarlo. Si hace falta inmediatez, encolar sin `checkforexisting` y deduplicar dentro de la tarea.

### C4 · MEDIO · `update_assign` / `update_module` reinician la multicalificación
- **Dónde:** `classes/external/update_assign.php:170-239` y `classes/external/update_module.php:311/508` cuando el módulo es assign.
- **Evidencia:**
  - `mod/assign/locallib.php::update_instance()` solo conserva `markercount` si `advancedgradingmethod_submissions === ''`.
  - `get_moduleinfo_data()` lo rellena con el método activo, así que se entra en la rama que pone `markercount=1`, `optionalmarkercount=0` (nuevo en 5.3) y `multimarkmethod=null`.
  - Ver `UPGRADING.md:826-834`.
- **Impacto:** editar fechas o nota de una tarea con varios marcadores borra esa configuración.
- **Arreglo:** antes de `update_moduleinfo`, conservar `markercount`, `optionalmarkercount`, `multimarkmethod` y `multimarkrounding` del registro, comprobando cada uno con `property_exists`.

### C5 · BAJO · Rama muerta `external_generate_token()`
- **Dónde:** `lib.php:757-772`.
- **Situación:** en 5.3 `lib/externallib.php` está en deprecación final (lanza excepción, `UPGRADING.md:578`), pero esa rama nunca se ejecuta porque existe `\core_external\util::generate_token`.
- **Arreglo:** eliminarla al subir `requires`.

### C6 · BAJO · Web services con métodos de autenticación desactivados
- **Cambio en 5.3:** `\core_auth\validate_user::validate_before_external_login()` (`UPGRADING.md:440`) rechaza a los usuarios cuyo método de autenticación está **desactivado**.
- **Impacto:** la cuenta del chat (`manual`) no se ve afectada. Los usuarios reales con, por ejemplo, LDAP desactivado recibirán error de token.
- **Arreglo:** documentarlo en el README o la pestaña Health.

### C7 · BAJO · Bootstrap 4 y modo oscuro
- **Clases BS4 obsoletas:** `health.php:64-65` (`badge badge-success` y `badge-danger`) y `chat.php:303` (`mr-2`) dependen de `bs4-compat`. Sustituir por `text-bg-success`, `text-bg-danger` y `me-2`.
- **Modo oscuro:** `keys.php:376` (`bg-warning text-dark`) conviene cambiarlo por `text-bg-warning` (modo oscuro de Boost, `UPGRADING.md:15`).

### C8 · BAJO · Tests: `@covers`
- **Situación:** hay 39 anotaciones `@covers` en docblock. PHPUnit 11.5 (5.2 y 5.3) las da por obsoletas.
- **Arreglo:** añadir `#[\PHPUnit\Framework\Attributes\CoversClass]` / `CoversFunction`, manteniendo `@covers` mientras se soporte 4.x (PHPUnit 9).

### C9 · Versión y CI
- **`version.php:33`:** pasar a `$plugin->supported = [402, 503];` tras pasar el CI.
- **`.github/workflows/moodle-plugin-ci.yml:47-50`:**
  - Añadir `MOODLE_503_STABLE` con PHP 8.3 y 8.4 en `ubuntu-24.04`, contra `pgsql` (postgres:17) y `mariadb`.
  - Fijar la imagen a `mariadb:11.4`, ya que 5.3 exige ≥ 11.4.0.
  - Valorar cubrir también `MOODLE_500/501_STABLE`.
- **Pendiente de comprobar:** que `moodle-plugin-ci ^4` ya admite la rama 503.
- **Otros ficheros:** actualizar el comentario de la matriz y `scripts/ci.sh` (que da por hecho que 5.2 es el máximo).
- **`requires`:** 4.2 está fuera de soporte. Subir a **4.5 LTS (`2024100700`)** permitiría eliminar el callback heredado, la rama `external_generate_token` y parte de `classes/local/compat.php`.

### Comprobado en 5.3 sin impacto
- **API externa:** las 24 clases de `classes/external/*` usan `core_external\*`, así que la deprecación de `\external_api` no les afecta.
- **Funciones WS de `db/service_functions.php`:** ninguna desaparece entre 5.2 y 5.3. Como opción, se pueden añadir `mod_assign_save_overrides`, `mod_assign_get_overrides`, `mod_assign_delete_overrides` y `mod_quiz_get_users_in_report`.
- **Clases de administración y salida:** `admin_category`, `admin_externalpage`, `moodle_url`, `html_writer`, `html_table`, `tabobject`, `single_select` y `moodle_exception` siguen funcionando mediante `legacyclasses.php`, sin aviso.
- **Banco de preguntas y quiz, calificaciones, insignias, copia de seguridad y restauración, cursos y módulos, SCORM, H5P, banco de contenido y libro:** sin roturas. La mayoría de esos ficheros son idénticos entre 5.2 y 5.3.
- **Otros:** privacidad, `scheduled_task`, `\core\encryption`, `\core\lock`, `user_selector_base` y `moodleform` no cambian. Las 16 capabilities y las cadenas core que usa el plugin siguen existiendo.

---

## 2. Seguridad

**Verificado sin problemas:**
- El `state` de OAuth se valida con HMAC, `hash_equals` y caducidad.
- Las llamadas al panel van firmadas y no registran el cuerpo.
- La clave se cifra con `\core\encryption` en la cola.
- Las acciones de administración llevan sesskey y confirmación.
- No hay SQL concatenado.
- Los externals llaman a `validate_parameters`, `validate_context` y `require_capability`.
- La protección SSRF de `url_file` también comprueba las redirecciones.
- Los zip y mbz se extraen con el packer de core.
- Los servicios usan `restrictedusers=1`.

### S1 · ALTO · Adopción de cualquier cuenta llamada `mcpconnector_chat` *(verificado)*
- **Dónde:** `lib.php:2617-2632` (`local_mcpconnector_chat_ensure_user`). Si no encuentra el id guardado, adopta **cualquier** usuario con ese username sin comprobar email, auth ni origen.
- **Escenario:**
  1. Con auto-registro activo, un atacante crea esa cuenta antes de que se cree la del chat, o después de borrarla.
  2. Al pulsar «Crear» en la pestaña Chat, `chat_repair_user` cambia su auth y contraseña y `chat_assign_role` le asigna **manager a nivel de sistema**.
  3. Sus sesiones abiertas y sus tokens de otros servicios (por ejemplo, la app móvil) no se invalidan, así que heredan el rol.
  4. Además, su nombre se pinta sin escapar en `chat_user_ok`.
- **Arreglo:**
  - Adoptar solo si `email === LOCAL_MCPCONNECTOR_CHAT_EMAIL` y `password === AUTH_PASSWORD_NOT_CACHED`. Si no, fallar o usar otro username.
  - Al adoptar, llamar a `\core\session\manager::kill_user_sessions()` y borrar todos los `external_tokens` del usuario.

### S2 · ALTO (PLAUSIBLE) · OAuth sin consentimiento, sin POST ni sesskey
- **Dónde:** `authorize.php:44-92`. Con un `state` válido, emite y entrega el token sin interacción del usuario.
- **Escenario:**
  1. El atacante inicia el flujo en el panel con su propio cliente MCP.
  2. Envía `authorize.php?state=…` a una víctima que tiene sesión en Moodle (incluso un administrador).
  3. Se entrega el token de la víctima a la sesión OAuth del atacante.
- **Por qué es PLAUSIBLE:** depende de si el panel ata el `state` al navegador que lo inició.
- **Arreglo:** pantalla de consentimiento (cliente, rol y alcance) con POST y `require_sesskey()`, y atar el `state` a la sesión.

### S3 · ALTO · `issue_badge` se salta las reglas de concesión de core
- **Dónde:** `classes/external/issue_badge.php:74-93` llama directamente a `$badge->issue()`.
- **Qué se salta:** `badges_allowcoursebadges`, la existencia de un criterio manual, el rol emisor permitido y la matriculación del destinatario (comprobaciones de `badges/award.php`).
- **Escenario:** un profesor sin permisos de edición concede una insignia automática a cualquiera, incluido él mismo.
- **Arreglo:** replicar esas comprobaciones, exigir `is_enrolled()` y usar `award_manager::process_manual_award()`.

### S4 · ALTO · La creación de módulos no comprueba `mod/X:addinstance`
- **Dónde:** `classes/external/create_module.php:257/285`. Afecta también a `create_quiz`, `create_scorm`, `create_resource`, `create_h5p` y `create_book`.
- **Problema:** solo exigen `moodle/course:manageactivities`.
- **Escenario:** el admin deshabilita un módulo o retira `:addinstance`, y el profesor lo crea igualmente por web service.
- **Arreglo:** llamar a `can_add_moduleinfo($course, $modname, $sectionnum)`.

### S5 · ALTO · `set_course_completion` borra el progreso de todos los alumnos
- **Dónde:** `classes/external/set_course_completion.php:138-174`.
- **Problema:** `clear_criteria()` se ejecuta sin respetar `is_course_locked()`, al contrario que core (`course/completion.php:90`). Los `timecompleted` se pierden de forma irreversible.
- **Arreglo:** rechazar la operación salvo con un parámetro explícito `unlock`, y envolverla en una transacción delegada.

### S6 · ALTO (corrección) · `backup_course` falla para quien no es manager
- **Dónde:** `classes/external/backup_course.php:135-142`.
- **Problema:** `set_value()` sobre ajustes bloqueados por permisos lanza `setting_locked_by_permission`. Afecta a quien no tiene `backup:userinfo` ni `backup:anonymise`.
- **Arreglo:** llamar a `set_value()` solo si `get_status() == NOT_LOCKED`.

### S7 · MEDIO · El invitado puede obtener un token
- **Dónde:** `authorize.php:44` usa `require_login(0, false)`, que deja pasar al invitado. Su rol efectivo es `user`, que siempre es elegible.
- **Impacto:** si el sitio tiene botón de invitado, un anónimo obtiene un token `mcpconnector_user`, compartido por todos los invitados.
- **Arreglo:** `if (isguestuser()) throw …` en `authorize.php` y en `user_is_eligible_for_service`.

### S8 · MEDIO · `authorize.php` se salta el modelo de aprovisionamiento
- **Dónde:** `authorize.php:65-83` asigna el servicio del rol principal aunque el admin no lo haya hecho o tenga el auto-sync desactivado.
- **Consecuencias:**
  - La asignación persiste.
  - El siguiente `sync_all_users` acuña una clave (que consume plaza de licencia y se envía por email).
  - `recalculate_user_key` puede rotar el token entregado por OAuth.
- **Arreglo:** exigir asignación previa o un flag explícito «OAuth habilitado» por servicio.

### S9 · MEDIO (PLAUSIBLE escalada) · `local/mcpconnector:manage` con arquetipo manager
- **Dónde:** `db/access.php:29-36` combinado con `index.php:54-65` y `chat.php`.
- **Escenario:**
  1. Un manager sin `moodle/site:config` cambia `license_key` y `panel_secret` para emparejar el sitio con su propio panel.
  2. Fuerza la sincronización de administradores, con lo que sus tokens WS se envían a su conexión.
  3. También puede asignar roles de curso a nivel de sistema a la cuenta del chat.
- **Arreglo:** exigir `moodle/site:config` para licencia, secreto y chat, o quitar el arquetipo.

### S10 · MEDIO · `restore_course`
- **Problemas:**
  - (a) No exige `moodle/restore:uploadfile`.
  - (b) Si falla `execute_plan()`, queda un curso a medio restaurar.
  - (c) El `shortname` se fuerza sin comprobar que sea único.
  - (d) El directorio temporal no se borra.
- **Arreglo:** añadir la capability, un try/catch con `delete_course()`, la comprobación de unicidad y `fulldelete()` en un `finally`.

### S11 · MEDIO · `url_file` comprueba el límite de 512 MiB después de descargar
- **Dónde:** `classes/local/url_file.php:106-117`.
- **Impacto:** un servidor malicioso puede llenar el disco temporal.
- **Arreglo:** `CURLOPT_MAXFILESIZE` o una función de progreso que aborte la descarga.

### S12 · MEDIO · `create_module`: `sectionnum` sin límite
- **Dónde:** `classes/external/create_module.php:257`.
- **Impacto:** `course_create_sections_if_missing()` puede crear millones de secciones (DoS).
- **Arreglo:** acotarlo a `get_config('moodlecourse', 'maxsections')`.

### S13 · MEDIO · `add_to_content_bank`
- **Dónde:** `classes/external/add_to_content_bank.php:88-110`.
- **Problemas:**
  - Un nombre sin extensión, o con una extensión no soportada, provoca un fatal (`\contenttype_\contenttype`).
  - Falta `is_context_allowed()`.

### S14 · MEDIO · La revocación manual no se mantiene con auto-sync
- **Dónde:** `keys.php` (revocar) y `users.php` (quitar).
- **Problema:** el siguiente `sync_users` o `role_assigned` reasigna el servicio y envía una clave nueva por email.
- **Arreglo:** guardar una marca de «revocado por el admin» que el sync respete.

### S15 · BAJO · Varios
- **Escritura antes del control de acceso:** `users.php:40` llama a `ensure_services()` **antes** de `admin_externalpage_setup()`, así que un anónimo provoca escrituras en la BD. Moverla detrás.
- **GET con efectos:** `chat.php?check=1` hace llamadas salientes y escribe configuración por GET sin sesskey.
- **Salida sin escapar** (defensa en profundidad): `panel_error_message` en notificaciones, y `fullname()` en `key_revoke_confirm` y `chat_user_ok`.
- **Comprobaciones de capability y validación ausentes:**
  - `update_module.php:301` y `update_section.php:145` cambian la visibilidad sin `course:activityvisibility` / `sectionvisibility`.
  - `scaleid` acepta escalas de otro curso (`update_assign`, `update_grade_category`).
  - `aggregation` no se valida.
  - `idnumber` no se comprueba como único.
- **`list_question_banks` / `import_questions`:** comprueban la capability en el contexto del curso, no en el del banco.
- **`create_book`:** no usa transacción. **`update_assign.php:235`:** fuerza el seguimiento automático también al desactivar `completionsubmit`.

---

## 3. Corrección funcional

### K1 · MEDIO-ALTO · Fingerprint del panel siempre vacío desde la 1.3.5 *(verificado)*
- **Dónde:** `lib.php:1472-1481`. `local_mcpconnector_panel_fingerprint()` lee `panel_url` directamente de la configuración y devuelve `''` si está vacío.
- **Por qué ahora:** desde la 1.3.5 `panel_url` ya no se pide en la interfaz, y `local_mcpconnector_api_base_url()` (`lib.php:55`) usa `https://lmsmcp.slxd.app` por defecto. En producción el fingerprint es **siempre `''`**.
- **Lo que deja de funcionar:**
  - `note_panel_fingerprint` no detecta el cambio de panel o licencia.
  - `foreign_keys_select` degenera en `1 = 2`.
  - El aviso de «regenerar todas» no aparece.
  - Falla el `foreign` del chat.
  - Falla el backfill de `upgrade.php` (paso 2026091400).
  - Las claves se guardan con fingerprint `''`.
- **Mismo fallo:** el `docsurl` del email (`lib.php:1216`) sale vacío.
- **Por qué no lo detectan los tests:** fijan `panel_url`.
- **Arreglo:**
  - Usar `local_mcpconnector_api_base_url()` en ambos sitios.
  - Añadir un test sin `panel_url`.
  - Valorar un paso de upgrade que recalcule el fingerprint de las claves con `''`.

### K2 · MEDIO · Privacy API incompleta
- **Metadatos de la ubicación externa:** `classes/privacy/provider.php:63-70` declara `email`, `firstname` y `lastname`. Lo que realmente se envía al panel es `name`, `moodleToken`, `moodleRoles`, `expiresAt` y `moodleUserId` (`lib.php:154-160` y `1774-1781`).
- **Campos de tabla no declarados ni exportados:** `expiresat`, `panelfingerprint`, `timecreated` y `timemodified`.
- **Borrado incompleto:** `delete_data_for_all_users_in_context` (`provider.php:157-167`) borra las filas locales **sin revocar las claves en el panel**, que quedan vivas y sin gestión.

### K3 · BAJO · Tareas que se reintentan indefinidamente
- **Dónde:** `delete_user_keys_adhoc`, `sync_all_users_adhoc`, `regenerate_keys_adhoc.php:52` y `send_key_email.php:84`.
- **Problema:** lanzan una excepción cuando la licencia no es válida, que es un error permanente. Moodle las reintenta con fail delay y repite la sincronización completa.
- **Arreglo:** en errores permanentes, hacer `mtrace` y `return`. En los transitorios, usar `set_attempts_available()` (4.4+).
- **Caso relacionado:** con todo el auto-sync apagado, nunca se suspenden las claves de los usuarios suspendidos.

### K4 · BAJO · Selector de usuarios: se pierden administradores
- **Dónde:** `classes/selector/potential_users.php:155-159`.
- **Problema:** para el servicio admin se filtra en PHP **después** del `LIMIT 100`. Los administradores que no estén entre los 100 primeros por apellido no aparecen nunca.
- **Arreglo:** filtrar en SQL con `get_in_or_equal(explode(',', $CFG->siteadmins))`.

### K5 · BAJO · El upgrade sobrescribe la configuración del admin
- **Dónde:** `db/upgrade.php`. Varios pasos llaman a `sync_all_service_functions()`, que **sobrescribe** las listas de funciones personalizadas por el admin.
- **Además:** el paso 2026091400 hace una llamada HTTP durante el upgrade.

---

## 4. Rendimiento y escalabilidad

**Lo que ya está bien:**
- Las llamadas HTTP tienen timeout (8 s en web y 15 s en cron).
- La licencia se cachea 10 minutos en `index.php`.
- Las descargas van a disco, no a memoria.
- Se usan recordsets con `close()`.
- La dedup adhoc está indexada.
- La paginación de `keys.php` es correcta.
- El callback de página corta con `is_siteadmin()` antes de consultar la BD.

### P1 · ALTO · `sync_users` recorre todos los usuarios cada 30 minutos
- **Dónde:** `classes/task/sync_users.php:70` → `lib.php:2215-2262`.
- **Coste por usuario activo:**
  - `get_effective_roles`: 5 consultas `record_exists_sql`.
  - Un SELECT en `external_services_users`.
  - `recalculate_user_key`: un lock, más SELECTs y un DELETE en `external_tokens` aunque no haya nada que borrar.
  - Los usuarios sin servicio también reciben un DELETE.
- **Impacto:** con 100k usuarios, unas **1–1,3 M de consultas, 100k DELETE y 100k locks cada 30 minutos**. La tarea puede durar más que su propio intervalo. No hay cursor: si se corta por `rate_limited` (`lib.php:2256`), vuelve a empezar desde el id 1.
- **Arreglo:**
  - Que sea incremental y dirigido por SQL. Solo hay que procesar:
    - usuarios en `external_services_users` de los servicios del plugin;
    - usuarios con una clave no revocada;
    - usuarios con `role_assignments.timemodified > lastruntime`;
    - claves con `expiresat < time()+DAYSECS`.
  - Calcular los roles en **una** consulta (`SELECT DISTINCT r.shortname …`).
  - Hacer el DELETE solo si existe algún token.
  - Guardar un cursor (`set_config('sync_cursor', …)`) y un presupuesto de tiempo por ejecución.
  - Opcional: trocear en tareas adhoc de unos 500 usuarios.

### P2 · ALTO · N+1 al revocar claves de usuarios borrados
- **Dónde:** `lib.php:2152-2154`. `get_records_select(... "status <> 'revoked'")` carga todas las claves en memoria y hace un `record_exists('user')` por fila, en cada sync.
- **Arreglo:** una sola consulta con recordset:
  ```sql
  SELECT k.* FROM {local_mcpconnector_keys} k
  LEFT JOIN {user} u ON u.id = k.userid AND u.deleted = 0
  WHERE k.status <> 'revoked' AND u.id IS NULL
  ```

### P3 · MEDIO · Observers síncronos en eventos muy frecuentes
- **Dónde:** `classes/observer.php:46-66`.
- **Problema:** `role_assigned` y `role_unassigned` hacen `get_record('user')` y `get_effective_roles` (5 consultas) dentro de la transacción del enrol.
- **Impacto:** una sincronización de cohortes de 20k matrículas suma más de 120k consultas.
- **Arreglo:** filtrar barato primero (¿hay algún auto-sync activo?, ¿el `roleid` es relevante?) y encolar `sync_user_adhoc` directamente.
- **Caso relacionado:** `user_deleted` (`observer.php:141-148`) encola siempre. Comprobar antes si el usuario tiene claves o tokens.

### P4 · MEDIO · Sync filtrado por servicio («syncall» de `users.php:178`)
- **Dónde:** `lib.php:2196-2238`.
- **Problema:** recorre todos los usuarios y llama a `user_is_eligible_for_service` por cada uno. Además, `lib.php:2208` carga todas las asignaciones del servicio.
- **Arreglo:** expresar la elegibilidad en SQL (el mismo `EXISTS` que `potential_users.php:115-141`).

### P5 · MEDIO · Llamadas HTTP síncronas por usuario en `users.php`
- **Dónde:** `users.php:89-107` y `138-150`.
- **Problema:** añadir 100 usuarios supone entre 100 y 200 llamadas al panel (8 s de timeout cada una) en una sola petición web.
- **Arreglo:** por encima de unos 10 usuarios, encolarlo, como ya se hace con `LOCAL_MCPCONNECTOR_REGENERATE_SYNC_MAX`.

### P6 · MEDIO · `regenerate_keys_adhoc`: una sola tarea con todos los userids
- **Dónde:** `keys.php:126-136` → `classes/task/regenerate_keys_adhoc.php:66`.
- **Problema:** puede durar horas. Si el worker muere, la tarea se reintenta entera y **reenvía claves** a quien ya las recibió.
- **Arreglo:** lotes de unos 100 usuarios, que se vuelvan a encolar mientras queden claves ajenas (idempotente).

### P7 · MEDIO · Faltan índices y la tabla de claves crece sin límite
- **Dónde:** `db/install.xml`. Solo hay índices en `userid` y en `panelkeyid` (único).
- **Consultas sin índice que las sirva:**
  - `status = 'active'` (`lib.php:1024,2431` y `health.php:84`).
  - `GROUP BY status`.
  - `ORDER BY timecreated DESC` (`keys.php:336`, en cada carga de página).
  - Filtros por `panelfingerprint`.
- **Crecimiento:** las filas `revoked` nunca se purgan y cada rotación añade una fila nueva.
- **Arreglo:**
  - Índices `(userid, status)`, `(status)` y `(timecreated)` mediante un paso de upgrade.
  - Reescribir `status <> 'revoked'` como `status IN ('active','suspended')`.
  - Retención de las filas `revoked` de más de 365 días en la tarea programada.

### P8 · MEDIO · `set_service_functions` en install y upgrade
- **Dónde:** `lib.php:317-331`, llamada desde 14 pasos de upgrade y desde `install.php`.
- **Problema:** por cada una de las unas 3.450 entradas se hace un `record_exists` y un `insert_record`. Son decenas de miles de consultas por upgrade.
- **Arreglo:**
  - Precargar las funciones válidas con `get_fieldset_select` + `array_flip`.
  - Insertar con `insert_records()` en bloque.
  - Sincronizar solo una vez al final del upgrade.

### P9 · MEDIO · Backup y restore síncronos dentro del web service
- **Dónde:** `backup_course.php:123-165` y `restore_course.php:167-201`.
- **Problema:** usan `MODE_GENERAL` con 300 s, más hasta 512 MiB de transferencia, todo en la misma petición.
- **Arreglo:** `\backup::MODE_ASYNC` y devolver el id para consultar el progreso (`core_backup_get_async_backup_progress` ya está en el servicio).

### P10 · BAJO · Otros
- **Borrado síncrono:** `purge_questions.php:152-168` borra pregunta a pregunta en la propia petición. Poner un límite por llamada o pasarlo a una tarea adhoc.
- **N+1 en el listado de bancos:** `list_question_banks.php:75-90` hace una consulta por cm y un `count_records` por categoría. Sustituir por un JOIN con `GROUP BY`.
- **`keys.php:62-79` (refresh):** `get_records` de la tabla entera y 3 consultas por cambio. Usar un recordset filtrado.
- **`keys.php:351`:** un `get_record('user')` por fila. Usar un JOIN con `\core_user\fields::for_name()`.
- **Carga y definiciones:** `lib.php` y `service_functions.php` se cargan en cada página (ver C2), y `get_service_definitions()` reconstruye unos 3.450 elementos en cada llamada. Moverlo a una clase autoload con memo `static`.
- **`ensure_services()`:** hace 6 `record_exists` por carga de página. Memoizarlo.
- **`note_panel_fingerprint`:** llama a `set_config` aunque no haya cambio.
- **`chat_probe_token` (`lib.php:2827`):** es un loopback HTTP de 15 s y ocupa un segundo worker PHP-FPM.

---

## 5. Buenas prácticas de desarrollo de plugins

**Lo que ya cumple:**
- Los externals extienden `\core_external\external_api` con parámetros y retornos correctos.
- `db/services.php` declara `type` y `capabilities`.
- `service.php` usa `moodleform` y `users.php` usa `user_selector_base`.
- Las acciones destructivas se confirman con `$OUTPUT->confirm`.
- Todas las páginas usan `admin_externalpage_setup`.
- Las tareas usan clases y custom data.
- Los tests usan `resetAfterTest` y hay test del provider de privacidad.

### B1 · ALTO · Carga de `config.php` mediante `$_SERVER['DOCUMENT_ROOT']` *(verificado)*
- **Dónde:** `index.php:31-36`, `keys.php`, `users.php`, `services.php`, `service.php`, `chat.php`, `settings_page.php` y `authorize.php`. `health.php` ya lo hace bien.
- **Problema:** los revisores del directorio de plugins rechazan este patrón. En 5.x, `public/config.php` existe y la ruta relativa funciona.
- **Arreglo:** `require(__DIR__ . '/../../config.php');`. Para desarrollar con enlaces simbólicos, usar un bind mount, no código en el paquete.

### B2 · ALTO · Escritura en BD antes de comprobar el acceso
Es el mismo problema que S15: `users.php:40` llama a `ensure_services()` antes de `admin_externalpage_setup()`.

### B3 · ALTO · Hooks API
Ver C2.

### B4 · ALTO · Ajustes hechos a mano en lugar de la API de administración
- **Dónde:** `settings_page.php:43-233` e `index.php:54-90` / `181-229` usan `html_writer`, `optional_param` y `set_config`. `email_body` se recoge con `PARAM_RAW`.
- **Consecuencias:** no hay `config_log`, los ajustes no aparecen en la búsqueda del admin, no hay valores por defecto (de ahí los `set_config` de `install.php`) y no se avisa de ajustes nuevos al actualizar.
- **Arreglo:**
  - Crear un `admin_settingpage` con `configcheckbox`, `configtext` (`PARAM_INT`) y `configtextarea`.
  - Usar `configpasswordunmask` para la licencia y el secreto, con `set_updatedcallback()`.
  - Eliminar `settings_page.php`.

### B5 · ALTO · Textos en inglés escritos en el código
- **Dónde:**
  - Más de 50 frases pasan por `reject::because()` (`classes/local/reject.php:40`, cadena `errordetail = '{$a}'`), en `import_questions`, `update_module`, `update_grade_item`, `create_book`, `purge_questions`, `issue_badge`, `restore_course`, `url_file`, `scorm_package` y `compat`.
  - `authorize.php:52-87` muestra `'MCP authorize: …'` al usuario final.
- **Arreglo:** una cadena por caso de error. Convertir `reject::because(string $identifier, $a = null)` en un envoltorio de `get_string`.

### B6 · MEDIO · Arquitectura
- **`lib.php` monolítico:** unas 100 funciones globales en 3.060 líneas. Dejar en `lib.php` solo los callbacks y repartir el resto en clases autocargadas, por ejemplo:
  - `classes/local/panel_client`
  - `key_manager`
  - `service_manager`
  - `chat_identity`
  - `license`

  Así desaparecen los `require_once(lib.php)` de las clases (observer, tasks, privacy y selectors).
- **Archivo no estándar en `db/`:** `db/service_functions.php` debería pasar a `classes/local/service_definitions.php`.
- **Tablas core escritas a mano:** se escribe directamente en `external_services*` y `external_tokens` (`lib.php:196,248-254,320-327,381,675,688,716,735` y `users.php:140`), sin los eventos `webservice_service_created`, `webservice_service_updated`, `webservice_service_user_added` ni `webservice_service_user_removed`. Usar los métodos de la clase `webservice`.
- **Upgrade:** los pasos antiguos de `db/upgrade.php` llaman a funciones vivas de `lib.php`. Deben ser autocontenidos, con la sincronización idempotente una sola vez al final.

### B7 · MEDIO · Salida
- **Sin plantillas ni renderers:** no existen `templates/` ni `classes/output/`. Todo se construye con `echo html_writer` en `index.php`, `chat.php`, `keys.php`, `health.php` y `settings_page.php`. Migrar a `renderable` / `templatable` con Mustache, como mínimo para la licencia, el chat, la página de salud y la tabla de claves.
- **CSS en línea:** `style=` en `index.php:185`, `keys.php:315` y `services.php:183`. Usar utilidades de Bootstrap o un `styles.css`.
- **Formularios a mano:** en `index.php`, `settings_page.php`, `chat.php:257-280` y `render_key_action`. Usar `$OUTPUT->single_button(..., 'post')`, `moodleform` o `\core_form\dynamic_form`.
- **Escrituras en GET:** `index.php` escribe configuración en cada GET (`ensure_services()`, y la licencia cada 10 minutos). El estado de ejecución (`license_status`, `license_checked_at`, etc.) debería ir a una caché MUC declarada en `db/caches.php`, no a `config_plugins`.

### B8 · MEDIO · Eventos y auditoría
- **Situación:** no existe `classes/event/`, así que no queda registro de:
  - revocar, suspender, activar o regenerar claves;
  - cambiar la licencia o el secreto;
  - desaprovisionar;
  - aprovisionar el chat;
  - emitir tokens por OAuth.
- **Arreglo:** crear eventos `key_created`, `key_revoked`, `key_suspended`, `key_regenerated`, `license_updated` y `services_deprovisioned`, con `relateduserid`.

### B9 · MEDIO · Tests
- **Externals sin tests (15 de 24):**
  - `add_random_questions`
  - `add_to_content_bank`
  - `create_h5p`
  - `create_module`
  - `create_quiz`
  - `create_resource`
  - `create_scale`
  - `delete_grade_category`
  - `get_grade_categories`
  - `import_questions`
  - `list_question_banks`
  - `purge_questions`
  - `set_course_completion`
  - `update_assign`
  - `update_grade_category`
- **Tampoco tienen tests:** el observer, `sync_users`, `sync_user_adhoc`, `delete_user_keys_adhoc` y `regenerate_keys_adhoc`.
- **Sin Behat:** no hay ninguna feature para las 8 páginas de administración.
- **Organización:** mover los tests de externals a `tests/external/` con namespace `local_mcpconnector\external`. Ver también C8.

### B10 · BAJO · Varios
- **Cadenas:**
  - Sin usar: `adminpage` y `key_regenerated`.
  - Claves construidas por concatenación (`auto_sync_`, `key_status_`, `panel_error_`, `chat_error_` y `service_name_`): conviene listarlas explícitamente.
  - `taskfailed` dice «Studio LXD task failed», cuando el nombre del plugin es «MCP Connector for Moodle».
  - `lang/es`: ya se excluye del zip. Pasarlo a AMOS tras la aprobación.
- **Accesibilidad:**
  - Saltos de encabezado de h1 a h3/h4 en `index.php:137`, `chat.php:160` y `settings_page.php`.
  - Botones «Revocar», «Suspender», etc. sin `aria-label` por fila (`keys.php:395-412`).
  - Tabla de `health.php:136` sin `th`.
- **Código:**
  - Observer, tareas, formularios y selectores no son `final`.
  - Faltan `: void` en los métodos del observer y del provider.
  - `'file' =>` sobra en los selectores (`users.php:67,70`).
  - `lib.php:1946` lanza un `Exception` genérico.
  - `authorize.php` no llama a `set_pagelayout`.
- **Desinstalación:** `db/uninstall.php` repite limpiezas que ya hace core y suspende al usuario del chat con `set_field`. Usar `\core\user::update_user` para que se dispare el evento.
- **Secretos:** `license_key` y `panel_secret` se guardan en texto plano. Valorar `\core\encryption`, que el plugin ya usa en `send_key_email`.
- **Repositorio:** añadir `.gitattributes` con `export-ignore` (`.github`, `scripts`, `TESTING.md`) y sacar los zips locales a `dist/`.

---

## 6. Verificaciones ejecutadas

- `MOODLE_ROOT=<moodle 5.3.0> scripts/ci.sh`: **phpcs sin violaciones** (moodle-cs v3.7.0, PHP_CodeSniffer 3.13.5) y **`php -l` sin errores** (PHP 8.4.22).
- Revisados en el código fuente de 5.3 y confirmados: C1 (`deprecatedlib.php:736/752`), C2 (`moodlelib.php:7180-7194`), C3 (`task/manager.php`, identityhash), K1 (`lib.php:55` frente a `lib.php:1472`), S1 (`lib.php:2617-2632`), S2/S7 (`authorize.php`) y B1.
- El resto de los hallazgos proceden de lectura de código, no de ejecución. Los marcados **PLAUSIBLE** dependen de condiciones externas (comportamiento del panel o configuración del sitio).
- **No ejecutado:** PHPUnit contra 5.3. Requiere instalar un sitio 5.3 con PHP 8.3+ y PostgreSQL 17. Se recomienda hacerlo al añadir 5.3 a la matriz de CI, porque C1 debería hacer fallar cualquier test que cree la cuenta del chat.

---

## 7. Estado tras las correcciones (rama `audit/moodle-5.3`, versión 1.4.0)

Verificado: phpcs sin violaciones y **154 tests PHPUnit en verde sobre Moodle 5.3.0** (PHP 8.4, MariaDB), sin avisos ni deprecaciones. No probado en local contra 4.2: las APIs con alternativa para 4.2 se han comprobado en el código de `MOODLE_402_STABLE`, y la matriz de CI cubre 4.2, 5.2 y 5.3.

**Corregido:**
- **Compatibilidad 5.3:** C1–C4 y C7–C9. C5, la rama `external_generate_token`, sigue ahí porque solo se puede quitar al subir `requires`.
- **Seguridad:** S1–S7, S9–S15.
- **Corrección:** K1–K4.
- **Rendimiento:** P1–P10. Backup/restore asíncronos (`async` + `get_job`) y `limit` en `purge_questions`, ambos opcionales.
- **Buenas prácticas:** B1–B5, B8, B9 y B10. De B10 quedan pendientes el cifrado de secretos y la limpieza redundante de `uninstall`.
- **Extra encontrado al probar:** `create_module` emitía un aviso PHP al crear foros.

- **S8 (decidido: sin autoservicio):** OAuth solo para usuarios asignados por el admin o cubiertos por la sincronización automática.

**Pendiente:**
- **S2 (lado panel):** atar el `state` de OAuth al navegador. Especificado para el equipo del panel junto con los cambios de catálogo (async, `get_job`, `limit`, `unlock`, códigos de error).
- **B6 y B7 (hechos en 1.5.0):** `lib.php` repartido en clases de `classes/local/` y páginas con plantillas Mustache. Queda solo la caché MUC del estado de licencia.
- **K5:** pasos antiguos de upgrade que sobrescriben listas.
- **Subir `requires` a 4.5 LTS:** descartado por ahora (se mantiene 4.2–4.4).
