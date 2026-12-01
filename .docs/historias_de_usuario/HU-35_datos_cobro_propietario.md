# HU-35 — Datos de cobro del propietario

> **Rol:** Propietario / Administrador · **Alcance:** Final (insumo de HU-20) · **Prioridad:** P2 · **Story Points:** 2 · **Riesgo:** Bajo · **Dependencias:** HU-06, HU-20 · **Issue:** [#60](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/60)

## Contexto

El enunciado dice que la liquidación muestra el «monto neto transferido a su cuenta bancaria», pero el sistema no guardaba ninguna cuenta del propietario: HU-20 registraba la fecha y el número de operación de una transferencia sin saber a dónde se hizo. El prototipo del dashboard del propietario (PRO-01) ya traía el bloque «Cuenta receptora de fondos» y el botón «Cambiar datos de cobro».

## Historia de usuario

Como propietario,

quiero cargar y actualizar la cuenta bancaria donde recibo mis liquidaciones,

para que la inmobiliaria me transfiera a la cuenta correcta; y como administrador, quiero verla al registrar la transferencia.

## Criterios de aceptación

### Escenario 1: Cargar o actualizar los datos de cobro

**Dado** que soy un propietario con sesión iniciada,

**cuando** en «Mi perfil» completo banco, titular, CBU y, opcionalmente, alias, e informo mi contraseña actual,

**entonces** el sistema guarda los datos y muestra una confirmación.

### Escenario 2: Datos inválidos

**Dado** que ingreso un CBU que no tiene 22 dígitos, un alias con formato inválido, un titular vacío o una contraseña incorrecta,

**cuando** intento guardar,

**entonces** el sistema rechaza la operación e indica el error de cada campo, sin modificar la cuenta guardada.

### Escenario 3: La administración ve la cuenta

**Dado** que existe una liquidación pendiente de transferencia de un propietario con datos de cobro,

**cuando** el administrador abre el detalle de la liquidación (HU-20),

**entonces** ve el banco, el titular, el alias y el CBU del propietario para hacer la transferencia.

### Escenario 4: Propietario sin datos de cobro

**Dado** que el propietario no cargó su cuenta,

**cuando** el administrador abre una liquidación pendiente suya,

**entonces** el sistema muestra una advertencia «Sin cuenta de cobro cargada» (no bloquea el registro de la transferencia) y el propietario ve en su panel un aviso para completarla.

### Escenario 5: Privacidad

**Dado** que soy inquilino o un visitante,

**cuando** consulto cualquier pantalla,

**entonces** nunca veo datos de cobro de un propietario.

## Reglas de negocio

- El CBU son exactamente 22 dígitos numéricos; el alias, de 6 a 20 caracteres alfanuméricos con puntos o guiones. Banco y titular son obligatorios; el alias, opcional.
- Cambiar la cuenta de cobro redirige dinero, así que **exige la contraseña actual**, como el cambio de contraseña de HU-06.
- Solo el propietario dueño de los datos y el administrador los pueden ver. No aparecen en reportes, catálogo ni listados; si se muestran en una lista, se enmascara el CBU salvo los últimos 4 dígitos.
- Estos datos no se registran en los logs.
- Validaciones en el servidor y token CSRF.

## Modelo de datos

Tabla `owner_payout_accounts` (migración `2026-12-01-100000_CreateOwnerPayoutAccountsTable`): `id`, `user_id` (FK `users`, UNIQUE), `bank_name` (VARCHAR 100), `account_holder` (VARCHAR 150), `cbu` (CHAR 22), `alias` (VARCHAR 30, nulo), `created_at`, `updated_at`. La base también rechaza un CBU que no tenga 22 dígitos, un alias con formato inválido y un banco o titular vacíos (`CHECK`). Cubierta en `SchemaIntegrityTest`.

## Decisiones tomadas al implementar (01/12/2026)

Resuelven los puntos «Por definir» del issue:

- **Dígitos verificadores del CBU:** no se validan; solo el formato de 22 dígitos, como proponía el issue.
- **Permisos del empleado:** no ve los datos de cobro. Solo el administrador, igual que las liquidaciones (HU-19, HU-20), mientras no se definan los permisos del empleado.
- **Formulario:** sección «Datos de cobro» de «Mi perfil» (`POST /perfil/datos-cobro`, solo `role:owner`). Acepta el CBU pegado con espacios, puntos o guiones (se guardan solo los dígitos), colapsa los espacios de banco y titular y guarda el alias en mayúsculas, porque los bancos no distinguen mayúsculas. Un alias vacío se guarda como `NULL`.
- **Contraseña:** se pide en un campo propio (`payout_current_password`) y nunca vuelve al formulario ni a la sesión. Si es incorrecta, no se guarda nada aunque el resto sea válido.
- **Detalle de la liquidación (HU-20):** la cuenta (o la advertencia) se muestra arriba del formulario de transferencia, solo mientras la liquidación está pendiente. En una ya transferida no se muestra, porque la cuenta actual podría no ser la que se usó.
- **Aviso al propietario:** en su dashboard y en su listado de liquidaciones (HU-21), con un enlace a `perfil#datos-cobro`. El listado muestra la cuenta con el CBU enmascarado (`•••• 1042`).
- **Logs:** si falla el guardado, el log solo lleva el id del propietario y el código de error, nunca el mensaje de la base (que podría incluir el CBU).

## Definition of Done

- [x] «Mi perfil» del propietario tiene la sección «Datos de cobro» con las validaciones del escenario 2 y pide la contraseña actual.
- [x] El administrador ve la cuenta en el detalle de la liquidación y recibe la advertencia si falta.
- [x] Los datos de cobro no son visibles para inquilinos ni visitantes.
- [x] La migración cuenta con prueba de integridad.
- [x] Se prueban los escenarios de aceptación y los casos de error relevantes.
- [x] Handoff en `.docs/exec-plans/` y tiempo registrado en `.docs/REGISTRO_DE_TIEMPOS.md` (falta el comentario del issue).

## Referencias

- Prototipos: PRO-01 «Dashboard del propietario» (`dashboard_del_propietario_inmogesti_n_2026`), COM-01 «Mi perfil» (`mi_perfil_inmogesti_n_2026`) y ADM-14b «Liquidación: detalle y transferencia» (`liquidaci_n_detalle_y_transferencia_inmogesti_n_2026`), en `.docs/prototipos_pantallas/`.
- Handoff: [`.docs/exec-plans/HU-35_handoff.md`](../exec-plans/HU-35_handoff.md).
