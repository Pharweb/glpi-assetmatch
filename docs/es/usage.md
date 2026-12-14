# Conciliación del parque

AssetMatch compara lo que GLPI dice de cada equipo (usuario asignado, lugar, estado) con lo que el agente de inventario ve realmente (persona conectada, último inventario), y relaciona tarjetas SIM, líneas y personas. Cada diferencia se convierte en una anomalía, con su motivo y la solución propuesta.

El plugin no cambia nada en GLPI sin un clic de un administrador y una confirmación.

## Las páginas

| Página | Qué muestra |
| --- | --- |
| Panel | Equipos controlados, porcentaje de equipos completos, anomalías abiertas por gravedad, material por recuperar, equipos mudos, garantías que vencen en 90 días; evolución en 30 días, 6 meses o 12 meses; reparto por regla, lugar y antigüedad; calidad de los datos (parte de los equipos con usuario, ubicación, n.º de serie utilizable, estado, inventario reciente y agente actualizado; cada línea abre la lista de los equipos afectados); por entidad, las anomalías en equipos y las de personas. Los mosaicos, las ubicaciones y las entidades abren la lista filtrada con un clic. Un aviso recuerda elegir los estados de los equipos en servicio mientras no se haya hecho, otro indica las propuestas de conciliación por validar. El botón «Informe PDF» descarga el informe de los equipos de las entidades activas. |
| Personas | Para cada persona: ordenadores, teléfonos, tarjetas SIM, líneas y anomalías. La ficha de una persona distingue los equipos **asignados** de aquellos en los que el agente la ve **conectada**. |
| Equipos | Todos los ordenadores y teléfonos con el usuario asignado, el usuario visto por el agente, el lugar, el estado, el último inventario y el agente de inventario (GLPI Agent o FusionInventory, con su versión). Filtros: anomalías (sin usuario, usado por otra persona, mudo, sesión genérica), calidad de los datos (completo, sin ubicación, sin n.º de serie utilizable, sin estado, agente obsoleto, FusionInventory), entidad, ubicación, estado. Orden por columna. |
| Anomalías | Lista con filtros (estado, regla, gravedad, tipo) y las acciones. |
| Propuestas | Tres pestañas: usuarios por asignar (equipos sin usuario o a nombre de una persona que se fue, con la persona que más probablemente los tiene y los indicios encontrados), ubicaciones por asignar (equipos sin ubicación, según la red de su dirección o la ubicación de su usuario) y estados por poner (equipos sin estado inventariados recientemente, equipos silenciosos desde hace más de un año). Para aceptar o rechazar. |
| Seguimiento | Registro de las acciones (quién, cuándo, antes y después), anomalías corregidas o resueltas, excepciones. |
| Configuración | Reglas y umbrales por entidad, accesos por persona, esta guía, licencia. |

También se añade una pestaña **Conciliación** en las fichas de usuarios, ordenadores, teléfonos y líneas.

## El análisis

La acción automática «Análisis del parque (conciliación)» se ejecuta cada noche, entre la 1 y las 6. También puede lanzarse desde el panel («Lanzar el análisis ahora»). Cada análisis guarda los contadores del día: los gráficos se llenan día a día.

El usuario visto por el agente procede del campo «Contacto» enviado por el inventario (`usuario`, `DOMINIO\usuario`, `usuario@dominio` o una dirección de correo), relacionado con el usuario o el correo de un usuario de GLPI. Una sesión a nombre de la persona (`Nombre Apellido@EQUIPO`, `N.Apellido@EQUIPO`) también se relaciona por el nombre y el apellido, sin tener en cuenta acentos ni mayúsculas, solo cuando una única persona activa lleva ese nombre.

La fecha del último inventario y la del último contacto del agente proceden del inventario nativo de GLPI: se tienen en cuenta los equipos inventariados tanto por GLPI Agent como por FusionInventory.

Cada análisis guarda además, día a día, la cuenta de Windows vista en cada equipo (historial de 120 días): la persona vista con más frecuencia en 30 días se convierte en un indicio de las propuestas, aunque la sesión del día esté en otra cuenta. Donde la aceptación automática está activada, el análisis nocturno acepta después las propuestas seguras y se vuelve a ejecutar.

## Las reglas

| Regla | Controla | Gravedad por defecto | Corrección propuesta |
| --- | --- | --- | --- |
| Usuario real distinto del asignado | Ordenadores, teléfonos | Media | Asignar al usuario detectado |
| Equipo en uso sin usuario | Ordenadores, teléfonos | Media | Asignar al usuario detectado |
| Material de una persona que se fue | Ordenadores, teléfonos, tarjetas SIM, líneas | Alta | Quitar la asignación (estado «por recuperar») |
| Lugar distinto del del usuario | Ordenadores, teléfonos | Baja | Dar al equipo el lugar de su usuario |
| Tarjeta SIM sin línea | Tarjetas SIM | Media | — |
| Línea sin tarjeta SIM | Líneas | Media | — |
| Línea y teléfono a nombre de dos personas | Líneas | Alta | Dar a la línea el usuario del teléfono |
| Tarjeta SIM con línea pero en ningún dispositivo | Tarjetas SIM | Baja | — |
| Equipo mudo | Ordenadores, teléfonos enviados por el agente | Media | Poner el estado elegido para los equipos mudos |
| Varios equipos del mismo tipo | Personas | Baja | — |
| Mismo n.º de serie en varias fichas | Ordenadores, teléfonos | Alta | — |
| Nombre fuera de la regla de nombres | Ordenadores, teléfonos | Baja | Cambiar al nombre esperado |
| Cuentas cerradas, material aún asignado | Personas (con AccessLife) | Alta | — (lista de recuperación) |
| Dispositivo del MDM ausente de GLPI | Dispositivos MDM | Media | Crear la ficha de teléfono |
| Teléfono de GLPI ausente del MDM | Teléfonos (entidades cubiertas por un MDM) | Media | — |
| Agente de inventario obsoleto | Ordenadores, teléfonos en servicio | Baja | — |
| Sesión con una cuenta genérica | Ordenadores, teléfonos en servicio | Baja | — |
| Equipo sin estado | Ordenadores, teléfonos | Baja | Asignar el estado elegido para los equipos sin estado |
| Ubicación distinta de la de su red | Ordenadores, teléfonos en servicio (redes definidas) | Baja | Dar al equipo la ubicación de su red |
| Ubicación creada dos veces | Ubicaciones | Baja | — (fusionar las ubicaciones en GLPI) |
| Windows fuera de soporte | Ordenadores | Media | — (actualizar a Windows 11 o sustituir) |
| Ordenador que renovar | Ordenadores | Baja | — (prever la sustitución) |
| Fuera de servicio pero inventariado | Ordenadores, teléfonos | Media | Volver a poner en servicio |
| Dos agentes de inventario en el equipo | Ordenadores en servicio | Media | — (desinstalar FusionInventory Agent) |
| Agente sin despliegue | Ordenadores en servicio | Media | — (reinstalar GLPI Agent con el despliegue) |
| Agente con el nombre de otro equipo (desactivada por defecto) | Ordenadores en servicio | Baja | — |

«Usuario real distinto» queda **en observación** durante el umbral ajustado (30 días por defecto) antes de abrirse: un préstamo de pocos días no genera nada.

Una persona que «se fue» es un usuario de GLPI desactivado o eliminado.

«Agente de inventario obsoleto» señala los equipos inventariados por FusionInventory, que ya no se mantiene, o por un GLPI Agent más antiguo que la versión mínima elegida. «Sesión con una cuenta genérica» señala una sesión con una cuenta de Windows compartida (Utilisateur, Admin…): no se puede identificar a nadie como usuario del equipo.

«Windows fuera de soporte» señala un ordenador con Windows 7, 8.1 o 10: Microsoft terminó el soporte de Windows 7 el 14 de enero de 2020, de Windows 8.1 el 10 de enero de 2023 y de Windows 10 el 14 de octubre de 2025 (fuente: microsoft.com/windows/end-of-support). Un Windows 10 con actualizaciones de seguridad extendidas (ESU) no se señala hasta la fecha de fin indicada en la configuración. La versión viene del nombre del sistema en el inventario, si no de su versión, si no de su núcleo (10.0.22000 y posterior: Windows 11). Windows Server, macOS y Linux no se evalúan. «Ordenador que renovar» señala un ordenador más antiguo que la edad elegida (6 años por defecto, según la fecha de compra, si no la de puesta en servicio, si no la creación de la ficha) o con menos memoria que el mínimo elegido (8 GB por defecto). El panel los agrupa por lugar para preparar el presupuesto. Para un Windows fuera de soporte, el procesador indica si puede pasar a Windows 11, según las listas publicadas por Microsoft (learn.microsoft.com, «Windows 11 supported Intel / AMD processors»): Intel Core de 8.ª generación y posteriores, AMD Ryzen 2000 de escritorio y posteriores (salvo los Ryzen 2000 con gráficos integrados). El TPM 2.0 no está en el inventario. Un ordenador Windows con procesador no aceptado también cuenta como «que renovar» (opción de la configuración). Estas dos reglas no hacen incompleto un equipo: tratan de su edad, no de sus datos. El botón «Plan de renovación (CSV)» exporta estos ordenadores con la edad, la memoria, el sistema, el procesador, la entidad, el lugar y el usuario. «Fuera de servicio pero inventariado» señala un equipo cuyo estado no está en servicio (inactivo, en stock…) pero que envió un inventario dentro del plazo del material silencioso: está en uso y fuera de todos los controles. La corrección le da el estado del material sin estado, si no el primer estado en servicio. En la configuración, «Cuentas de los técnicos» lista los identificadores de GLPI cuyas sesiones (mantenimiento) nunca sirven para proponer un usuario, y «Un equipo asignado tiene el lugar de su usuario» sirve para las personas que se desplazan entre sedes: la red solo da entonces el lugar del material sin usuario. Cuando se elige una regla en Anomalías, su explicación aparece una vez sobre la lista. En Seguimiento › Por recuperar, cada equipo muestra su último inventario y, si otra persona presente lo usa, que hay que asignárselo en lugar de recuperarlo. El panel también agrupa los agentes de inventario que actualizar, con un enlace a DeskPolicy si está instalado. En Anomalías, la vista «Por equipo» muestra una línea por equipo, con todas sus anomalías, las más graves primero. «Dos agentes de inventario en el equipo» señala un ordenador cuya lista de programas contiene a la vez FusionInventory Agent y GLPI Agent: GLPI conserva un agente por ficha, cada inventario de uno elimina al otro y las tareas de GLPI Inventory que esperaban al agente eliminado se cancelan. «Agente sin despliegue» señala un GLPI Agent, inventariado dentro del plazo del material silencioso, que indica no tener módulo de despliegue (GLPI copia este ajuste en cada contacto del agente): ningún paquete de GLPI Inventory puede alcanzarlo. «Agente con el nombre de otro equipo», desactivada por defecto, compara el nombre del agente, fijado en su instalación (NOMBRE-AAAA-MM-DD-hh-mm-ss), con el nombre de la ficha: equipo renombrado, reasignado o procedente de una imagen copiada. No hace incompleto un equipo.

## Acciones sobre una anomalía

Sin filtro, la página Anomalías empieza con una pantalla de clasificación: una tarjeta por regla, con el número de anomalías abiertas, las encontradas en los últimos 7 días y un solo botón. «Corregir los N» cuando todas tienen una corrección automática que solo cambia un estado (equipo mudo, sin estado, fuera de servicio pero inventariado; se pide confirmación), «Tratar» para las demás correcciones (persona que se fue, lugar…), a decidir fila por fila, «Ver» cuando la regla no tiene corrección. Encima, una línea resume los últimos 7 días: anomalías resueltas, acciones realizadas, anomalías nuevas. El interruptor «Nuevas» deja solo las anomalías encontradas en los últimos 7 días. En la lista, cada fila tiene un solo botón visible, «Corregir»; las demás acciones están en el menú «⋯».

- **Corregir**: aplica la corrección en GLPI, tras una confirmación. Se comprueban los derechos GLPI de la persona y el cambio aparece en el historial del elemento.
- **⋯ › Ignorar**: la anomalía se aparta mientras la situación no cambie. Si cambia (otro usuario detectado, otro lugar), se abre una nueva anomalía.
- **⋯ › Excepción**: la regla deja de aplicarse a este elemento, sea cual sea la situación (ordenador compartido, persona autorizada a tener dos teléfonos). Las excepciones se quitan en Seguimiento › Excepciones.
- **⋯ › Crear un ticket**: crea un ticket de GLPI con el motivo y la solución, vinculado al equipo. No se crea ningún ticket automáticamente.

Las casillas permiten corregir, ignorar o poner en excepción varias anomalías a la vez. Para apartar se necesita un motivo. Cuando el filtro cuenta más anomalías que la página, la casilla «Las N anomalías del filtro» aplica la acción a todas (2.000 como máximo a la vez). Los filtros de las listas se aplican en cuanto cambia una opción, y medio segundo después de la última tecla en el campo de búsqueda.

Una anomalía que el análisis ya no encuentra pasa a «Resuelta».

## Configuración

Los ajustes se hacen **por entidad** (un cliente por entidad). Una entidad sin ajustes propios sigue a su padre más cercano, y después los valores por defecto. «Volver a seguir al padre» quita los ajustes de la entidad.

- **Reglas**: cada regla se activa o desactiva, y se ajusta su gravedad.
- **Umbrales**: tipos de equipos controlados, plazo antes de la alerta «usuario real distinto», plazo antes de «equipo mudo», número de ordenadores y teléfonos permitidos por persona, sublugares contados como el mismo lugar.
- **Estados de GLPI**: estados de los equipos en uso (ninguno: todos), estados de los equipos compartidos (no se controla su usuario), estado puesto en el material por recuperar, estado puesto en los equipos mudos, estado puesto en los equipos sin estado. Las dos listas ofrecen «(Sin estado)»: elíjalo con sus estados en servicio si el inventario crea fichas sin estado; si no, esos equipos quedan fuera de los controles.
- **Agentes de inventario y sesiones**: FusionInventory contado como obsoleto (sí por defecto), versión mínima de GLPI Agent (vacío: todas), cuentas genéricas de Windows (una por línea).
- **Ciclo de vida de los ordenadores**: fecha de fin de las actualizaciones de seguridad extendidas de Windows 10 (vacío: sin suscripción), edad a partir de la cual un ordenador debe renovarse, memoria mínima. 0: no se comprueba el criterio.
- **Alertas**: dirección que recibe, tras cada análisis, las nuevas anomalías de gravedad alta. Vacío: sin correo.
- **Redes de las ubicaciones**: rangos de direcciones (`192.168.10.0/24`, o una sola dirección) y la ubicación de cada uno. Prevalece la red más precisa. Sirven para las propuestas de ubicación y la regla «Ubicación distinta de la de su red». La dirección viene de las tarjetas de red del inventario, o de la última dirección del agente. Con el plugin Addressing, sus rangos también se leen (Configuración › Integraciones): la ubicación es la del rango, o si no la ubicación de GLPI con el nombre del rango; la lista muestra los rangos leídos y los que no tienen ubicación encontrada. Solo cuentan las direcciones de los equipos inventariados recientemente (plazo de los equipos silenciosos). Dos ubicaciones de GLPI con el mismo nombre completo se tratan como una sola.
- **Informe mensual**: direcciones (separadas por comas) que reciben el día 1 de cada mes el informe PDF de la entidad y sus subentidades. Vacío: sin envío.
- **Aceptación automática de las propuestas**: asignar los usuarios propuestos con confianza alta (solo sin indicio antiguo ni otra persona cercana) y poner las ubicaciones propuestas (solo cuando la red y el usuario no se contradicen). Una ubicación ya registrada nunca se cambia automáticamente. Desactivada por defecto. Cada cambio queda en Seguimiento › Acciones («Propuesta aceptada automáticamente») y en el historial del equipo; se envía un resumen a la dirección de las alertas.

## Propuestas de conciliación

La página Propuestas busca, para cada equipo en servicio sin usuario o todavía a nombre de una persona que se fue, la persona que más probablemente lo tiene. Se apoya en indicios, cada uno con un peso:

| Indicio | Peso |
| --- | --- |
| Sesión vista por el agente, por usuario o correo | 60 |
| Sesión con una cuenta de la persona en AccessLife (usuario o correo de Microsoft 365, Google…) | 60 |
| Usuario del teléfono o del ordenador en el MDM (Knox, Intune…) | 55 |
| Persona vista con más frecuencia en 30 días (al menos 10 días) | 50 |
| Persona vista con más frecuencia en 30 días (de 3 a 9 días) | 30 |
| Sesión a nombre de la persona | 45 |
| Equipo nombrado exactamente con el apellido (una sola persona lo lleva) | 40 |
| Apellido en el nombre del equipo (una sola persona lo lleva) | 30 |
| Usuario anterior en el historial del equipo | 20 |
| Misma ubicación que el equipo (además de otro indicio) | 10 |
| Ningún otro equipo de este tipo (además de otro indicio) | 10 |

Una propuesta aparece a partir de 30 puntos. La confianza es alta a partir de 70, media a partir de 45, baja por debajo. También es baja cuando una segunda persona queda a menos de 10 puntos, o cuando un indicio apunta a otra persona («Indicio contradictorio», con el indicio en cuestión). Cuando el último inventario es más antiguo que el umbral de equipos mudos, la confianza no pasa de «media» y una insignia «Indicio antiguo» lo señala.

Nunca se proponen: las personas que se fueron, las cuentas marcadas como compartidas y las cuentas cuyo apellido es también el nombre de una entidad (por ejemplo «Accueil» + nombre del cliente).

- **Aceptar** asigna el equipo a la persona en GLPI (derechos comprobados, historial del elemento conservado) y cierra las anomalías «sin usuario», «persona que se fue» y «usuario real distinto» de ese equipo. Con el interruptor «Dar también al equipo la ubicación de la persona», el equipo recibe a la vez la ubicación de la persona. Tras una aceptación, un enlace lleva al acta de entrega de la persona.
- La pestaña **Ubicaciones por asignar** propone, para los equipos sin ubicación, la ubicación de la red de su dirección (Configuración › Redes de las ubicaciones), o si no la de su usuario. Cuando la ubicación del usuario es distinta, se indica. Los equipos compartidos (ordenador de una sala, de una recepción, ordenador técnico) también reciben una propuesta. Los equipos de préstamo (Configuración › Estados de los equipos de préstamo) se desplazan: no se usa su red, reciben su ubicación de préstamo, es decir la ubicación citada en su nombre («PC-Prestamo-Lyon2» → ubicación «Lyon»); sin ubicación en su nombre, no se propone nada. El control «Ubicación distinta de la de su red» no se aplica a los equipos de préstamo. Un equipo reservable se trata como un equipo de préstamo.
- La pestaña **Estados por poner** propone el estado elegido para los equipos sin estado (equipos inventariados recientemente) y el elegido para los equipos silenciosos (sin inventario desde hace más de un año). También propone el «estado de los equipos dados de baja» (desecho, por ejemplo) para un equipo ya fuera de servicio que no ha enviado inventario desde el número de años elegido (3 por defecto); sin estado elegido, no se propone nada. Aceptar pone el estado y cierra la anomalía correspondiente. Una ficha dada de baja conserva su historial; la papelera y la purga conviene reservarlas a fichas duplicadas o creadas por error.
- **Rechazar**: esa persona ya no se propone para ese equipo. Un enlace al pie de la página vuelve a hacer las propuestas rechazadas.
- Las casillas aceptan o rechazan varias propuestas a la vez. Cada decisión queda en Seguimiento › Acciones.

Nada cambia en GLPI mientras no se acepte una propuesta. La ficha de una persona muestra también las propuestas que le conciernen, con los mismos botones.

## Cuentas compartidas

Algunas cuentas de GLPI no son personas (ANIMATION, ATELIER, Accueil…, sindicatos, administrador). En la página Personas, el filtro «Cuentas probablemente compartidas» lista las cuentas sin nombre de pila, con un nombre genérico o el nombre de una entidad; «Marcar como compartida» (también en la ficha de la persona) las saca de las propuestas y de la regla «Varios equipos del mismo tipo». «No compartida» lo anula.

## Exportación

Las páginas Equipos, Anomalías y Propuestas se exportan en CSV (separador punto y coma, UTF-8), con los filtros en uso.

## Material por recuperar

Seguimiento › Por recuperar lista las personas que se fueron (desactivadas o eliminadas en GLPI) y aquellas cuyas cuentas de AccessLife están todas cerradas, con todo lo que aún está a su nombre. «Recuperado» quita el usuario del elemento en GLPI y pone el estado elegido para el material por recuperar; «Todo recuperado» hace lo mismo para toda la persona. La lista se puede imprimir.

## Actas de entrega y devolución

Desde la ficha de una persona (o la pestaña Conciliación de su ficha de usuario, o la lista de recuperación), «Acta de entrega» y «Acta de devolución» crean un PDF para firmar con el material a su nombre: ordenadores, teléfonos, tarjetas SIM y líneas, con marca y modelo, n.º de serie y n.º de inventario, y una columna «Estado / observaciones».

- Los elementos se marcan uno a uno; la fecha y una observación se imprimen en el acta.
- El PDF puede guardarse en los documentos del usuario en GLPI.
- Para una devolución, una casilla quita además el usuario de los elementos devueltos.

Configuración › Actas de entrega ajusta, por entidad: logotipo (PNG o JPEG), nombre y dirección de la organización, color, títulos y textos de las dos actas, textos de las firmas y pie de página. Los textos admiten las variables `{person}`, `{date}`, `{organisation}`, `{entity}`. Dos botones dan una vista previa antes de guardar.

## Reglas de nombres

En Configuración › Reglas y umbrales, una regla de nombres fija el nombre esperado de un tipo de equipo con variables: `{LASTNAME}` (apellido en mayúsculas), `{Lastname}`, `{lastname}`, `{FIRSTNAME}`, `{Firstname}`, `{firstname}`, `{F}` (inicial del nombre), `{LOGIN}`, `{login}`, `{LOCATION}` (lugar del equipo), `{N}` (un número), `{*}` (cualquier cosa). Alias en francés: `{NOM}`, `{Nom}`, `{nom}`, `{PRENOM}`, `{Prenom}`, `{prenom}`, `{P}`, `{p}`, `{IDENTIFIANT}`, `{identifiant}`, `{LIEU}`.

Ejemplos: `{LASTNAME}` da «DUPONT»; `PC-{LASTNAME}-{N}` acepta «PC-DUPONT-1», «PC-DUPONT-2»… Por defecto se quitan los acentos y los espacios se cambian por guiones. Cuando el nombre esperado es único (sin `{N}` ni `{*}`) y libre, la anomalía propone «Cambiar al nombre esperado».

## Enlaces con los otros plugins

AssetMatch funciona solo. Cuando estos plugins están activos, lee sus datos sin escribir nunca en ellos (Configuración › Integraciones permite cortar cada enlace):

| Plugin | Qué aporta |
| --- | --- |
| AccessLife | Cuentas de la persona (Microsoft 365, Google Workspace, servidores, Keycloak, GLPI) en su ficha; regla «Cuentas cerradas, material aún asignado». |
| Annuaire | Servicios de la persona en su ficha. |
| PlaceMap | Distintivo «En el plano» que abre el plano del lugar centrado en el equipo. |
| Addressing | Rangos de direcciones de cada ubicación, leídos como redes de las ubicaciones. |
| DeskPolicy | Conformidad de cada ordenador con las directivas de puestos. |
| Reservas (GLPI, ResaPlanner) | Los equipos abiertos a reservas se tratan como compartidos: sin anomalía «sin usuario». |

## MDM (Samsung Knox Manage, Microsoft Intune, archivo exportado)

Configuración › MDM enlaza una herramienta de gestión de teléfonos. AssetMatch la lee sin escribir nunca en ella y relaciona cada dispositivo con un teléfono de GLPI por su IMEI o n.º de serie (en el n.º de serie o de inventario de la ficha). El usuario conocido por el MDM cuenta como el usuario visto en el teléfono: las reglas «Usuario real distinto» y «Equipo en uso sin usuario» lo usan.

- **Samsung Knox Manage**: cree un cliente API en Knox Manage (Setting › Open API) y escriba la región del servidor (eu01 a eu07, us01, us02, ap01, ap02, u otra dirección https), el ID de cliente seguido de @ y el nombre del tenant, y la contraseña (guardada cifrada con la clave de GLPI). «Probar la conexión» muestra el número de dispositivos y los campos enviados por su servidor, para comprobar que se leen el IMEI, el n.º de serie y el usuario. Los dispositivos se vuelven a leer cada noche antes del análisis, o bajo demanda.
- **Archivo exportado de un MDM** (Headwind, TinyMDM u otro): importe un CSV (separador ; o ,). Las columnas se reconocen por su nombre: IMEI, n.º de serie, modelo, usuario (usuario o correo), número de teléfono, última sincronización. Una nueva importación sustituye la lista.
- **Microsoft Intune (con AccessLife)**: Intune se lee con la aplicación de una conexión Microsoft 365 de AccessLife; nada se guarda en AssetMatch. La aplicación necesita el permiso `DeviceManagementManagedDevices.Read.All` (Microsoft Graph, aplicación, consentimiento de un administrador). Los teléfonos se emparejan por IMEI o número de serie, los ordenadores por número de serie: el usuario de Intune cuenta como indicio de las propuestas.

Una conexión pertenece a la entidad activa y puede cubrir sus subentidades. En la página Equipos y en la ficha de una persona, un distintivo «MDM» señala los teléfonos gestionados.

## Informe mensual

El informe PDF recoge, para una entidad y sus subentidades: el número de equipos, de anomalías abiertas y de propuestas, la calidad de los datos, la evolución en seis meses (último análisis de cada mes), las anomalías abiertas por control y las anomalías altas más recientes. Toma el logotipo, el color y el nombre de la organización de las actas de entrega.

Se puede descargar en cualquier momento desde el panel («Informe PDF»). La acción automática «Informe mensual de los equipos» también lo envía el día 1 de cada mes a las direcciones elegidas en la configuración de la entidad (remitente: la dirección de administración de GLPI).

## Derechos

El derecho «Conciliación del parque» se ajusta en los perfiles de GLPI (Administración › Perfiles):

- **Lectura**: panel, personas, equipos, anomalías, seguimiento y pestañas de las fichas;
- **Escritura**: además, corregir, apartar, crear tickets, lanzar el análisis, configurar y gestionar los accesos por persona.

Los **accesos por persona** (Configuración › Accesos por persona) dan a una persona un nivel que sustituye al de su perfil.

## Licencia

El plugin funciona con una clave de licencia, introducida en Configuración › Licencia. Sin clave válida, solo se abre esa página.
