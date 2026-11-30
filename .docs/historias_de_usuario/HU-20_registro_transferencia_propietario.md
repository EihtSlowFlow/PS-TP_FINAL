# HU-20 — Registrar la transferencia al propietario

> **Rol:** Administrador · **Alcance:** Final · **Prioridad:** P2 · **Story Points:** 3 · **Riesgo:** Medio · **Dependencias:** HU-19

## Historia de usuario

Como administrador,

quiero registrar la transferencia bancaria realizada al propietario,

para asentar la acreditación efectiva y cerrar la liquidación.

## Criterios de aceptación

### Escenario 1: Registrar una transferencia

**Dado** que existe una liquidación "Pendiente de transferencia",

**cuando** el administrador registra la fecha de transferencia y el número de operación,

**entonces** la liquidación pasa a "Transferido".

Además, el monto deja de contarse en el saldo pendiente de liquidación.

### Escenario 2: Datos incompletos o inválidos

**Dado** que el administrador omite la fecha o el número de operación, o informa una fecha futura,

**cuando** intenta registrar la transferencia,

**entonces** el sistema rechaza la operación e indica los errores.

### Escenario 3: Liquidación ya transferida

**Dado** que una liquidación ya está "Transferido",

**cuando** el administrador intenta registrar otra transferencia,

**entonces** el sistema rechaza la operación.

## Reglas de negocio

- Solo se pueden transferir liquidaciones en estado "Pendiente de transferencia".
- La fecha y el número de operación son obligatorios.
- Una liquidación transferida no puede volver a modificarse.

## Decisiones tomadas al implementar (30/11/2026)

Resuelven los puntos «Por definir» del issue [#45](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/45):

- **Comprobante:** no se adjunta. Se registran solo la fecha y el número de operación, como pide la historia.
- **Sin anulación ni corrección:** una liquidación «Transferida» no se puede volver a transferir ni modificar. Si se cargó un dato mal, se resuelve fuera del sistema.
- **Fecha:** obligatoria, una fecha real (`AAAA-MM-DD`), no futura y **no anterior al día en que se generó la liquidación** (la transferencia paga lo que la liquidación calculó). El mismo día de la generación y el día de hoy se aceptan.
- **Número de operación:** obligatorio, hasta 100 caracteres (el tamaño de la columna), sin caracteres de control; se guarda sin espacios al principio ni al final. No se exige que sea único: una misma transferencia bancaria puede pagar varias liquidaciones del mismo propietario.
- **Repetidas y concurrencia:** la liquidación se bloquea (`FOR UPDATE`) y el estado se vuelve a comprobar sobre la fila bloqueada; el `UPDATE` además exige `status = pending_transfer`. Si llega una segunda transferencia (doble clic, otra pestaña u otro administrador), se rechaza con el mensaje del escenario 3, aunque venga con datos incompletos.
- **Saldo pendiente:** es la suma del neto de las liquidaciones «Pendiente de transferencia» (`SettlementModel::pendingBalance()`, total o por propietario). Al transferir, la liquidación deja de contarse.
- **Estado:** se muestra como «Transferida» (femenino, por «liquidación»), la etiqueta que ya usaba HU-19.
- **Pantallas:** ADM-14a «Liquidaciones» en `/admin/liquidaciones` (listado con búsqueda por propietario, DNI o inmueble, filtros por estado y período, totales y saldo pendiente) y ADM-14b en `/admin/liquidaciones/{id}` (desglose, cuotas liquidadas, contrato y partes, y el formulario de transferencia mientras está pendiente). La entrada «Liquidaciones» del menú ahora abre el listado, que enlaza a «Generar liquidaciones».
- **Datos bancarios del propietario:** todavía no existen (los agrega HU-35, #60), así que el detalle muestra su contacto pero no la cuenta de destino.
- **Permisos:** solo el Administrador, igual que HU-19.

## Definition of Done

- [x] El administrador puede registrar la transferencia de una liquidación.
- [x] El estado y el saldo pendiente se actualizan correctamente.
- [x] Se evita registrar transferencias repetidas.
- [x] Se verifican los permisos de acceso.
- [x] Se prueban los escenarios de aceptación y los casos de error relevantes.
