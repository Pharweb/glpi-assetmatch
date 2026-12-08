# Conciliación del parque

AssetMatch compara lo que GLPI dice de cada equipo (usuario asignado, lugar, estado) con lo que el agente de inventario ve realmente (persona conectada, último inventario), y relaciona tarjetas SIM, líneas y personas. Cada diferencia se convierte en una anomalía, con su motivo y la solución propuesta.

El plugin no cambia nada en GLPI sin un clic de un administrador y una confirmación.

## Las páginas

| Página | Qué muestra |
| --- | --- |
| Panel | Equipos controlados, porcentaje de equipos completos, anomalías abiertas por gravedad, material por recuperar, equipos mudos, garantías que vencen en 90 días; evolución en 30 días, 6 meses o 12 meses; reparto por regla, lugar y antigüedad. |
| Personas | Para cada persona: ordenadores, teléfonos, tarjetas SIM, líneas y anomalías. La ficha de una persona distingue los equipos **asignados** de aquellos en los que el agente la ve **conectada**. |
| Equipos | Todos los ordenadores y teléfonos con el usuario asignado, el usuario visto por el agente, el lugar, el estado y el último inventario. |
| Anomalías | Lista con filtros (estado, regla, gravedad, tipo) y las acciones. |
| Seguimiento | Registro de las acciones (quién, cuándo, antes y después), anomalías corregidas o resueltas, excepciones. |
| Configuración | Reglas y umbrales por entidad, accesos por persona, esta guía, licencia. |

También se añade una pestaña **Conciliación** en las fichas de usuarios, ordenadores, teléfonos y líneas.

## El análisis

La acción automática «Análisis del parque (conciliación)» se ejecuta cada noche, entre la 1 y las 6. También puede lanzarse desde el panel («Lanzar el análisis ahora»). Cada análisis guarda los contadores del día: los gráficos se llenan día a día.

El usuario visto por el agente procede del campo «Contacto» enviado por el inventario (`usuario`, `DOMINIO\usuario`, `usuario@dominio` o una dirección de correo), relacionado con el usuario o el correo de un usuario de GLPI.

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

«Usuario real distinto» queda **en observación** durante el umbral ajustado (30 días por defecto) antes de abrirse: un préstamo de pocos días no genera nada.

Una persona que «se fue» es un usuario de GLPI desactivado o eliminado.

## Acciones sobre una anomalía

- **Corregir**: aplica la corrección en GLPI, tras una confirmación. Se comprueban los derechos GLPI de la persona y el cambio aparece en el historial del elemento.
- **Apartar › Ignorar**: la anomalía se aparta mientras la situación no cambie. Si cambia (otro usuario detectado, otro lugar), se abre una nueva anomalía.
- **Apartar › Excepción**: la regla deja de aplicarse a este elemento, sea cual sea la situación (ordenador compartido, persona autorizada a tener dos teléfonos). Las excepciones se quitan en Seguimiento › Excepciones.
- **Crear un ticket**: crea un ticket de GLPI con el motivo y la solución, vinculado al equipo. No se crea ningún ticket automáticamente.

Las casillas permiten corregir, ignorar o poner en excepción varias anomalías a la vez. Para apartar se necesita un motivo.

Una anomalía que el análisis ya no encuentra pasa a «Resuelta».

## Configuración

Los ajustes se hacen **por entidad** (un cliente por entidad). Una entidad sin ajustes propios sigue a su padre más cercano, y después los valores por defecto. «Volver a seguir al padre» quita los ajustes de la entidad.

- **Reglas**: cada regla se activa o desactiva, y se ajusta su gravedad.
- **Umbrales**: tipos de equipos controlados, plazo antes de la alerta «usuario real distinto», plazo antes de «equipo mudo», número de ordenadores y teléfonos permitidos por persona, sublugares contados como el mismo lugar.
- **Estados de GLPI**: estados de los equipos en uso (ninguno: todos), estados de los equipos compartidos (no se controla su usuario), estado puesto en el material por recuperar, estado puesto en los equipos mudos.
- **Alertas**: dirección que recibe, tras cada análisis, las nuevas anomalías de gravedad alta. Vacío: sin correo.

## Derechos

El derecho «Conciliación del parque» se ajusta en los perfiles de GLPI (Administración › Perfiles):

- **Lectura**: panel, personas, equipos, anomalías, seguimiento y pestañas de las fichas;
- **Escritura**: además, corregir, apartar, crear tickets, lanzar el análisis, configurar y gestionar los accesos por persona.

Los **accesos por persona** (Configuración › Accesos por persona) dan a una persona un nivel que sustituye al de su perfil.

## Licencia

El plugin funciona con una clave de licencia, introducida en Configuración › Licencia. Sin clave válida, solo se abre esa página.
