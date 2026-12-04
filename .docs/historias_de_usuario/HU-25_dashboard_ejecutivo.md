# HU-25 — Consultar el dashboard ejecutivo

> **Rol:** Administrador / Empleado · **Alcance:** Final · **Prioridad:** P2 · **Story Points:** 8 · **Riesgo:** Alto (métricas consolidadas) · **Dependencias:** HU-11, HU-14, HU-17, HU-19

## Historia de usuario

Como integrante de la administración,

quiero acceder a un panel con las métricas clave del negocio,

para evaluar de un vistazo la ocupación, la cobranza, la morosidad y las obligaciones pendientes con propietarios.

## Criterios de aceptación

### Escenario 1: Indicadores principales

**Dado** que el Administrador o el Empleado accede al dashboard,

**cuando** se carga el panel,

**entonces** el sistema muestra el porcentaje de ocupación del catálogo, el monto recaudado en el mes, el índice y monto de morosidad, y el saldo pendiente de liquidación a propietarios.

### Escenario 2: Sin datos

**Dado** que no existen inmuebles, pagos o cuotas vencidas,

**cuando** se carga el panel,

**entonces** los indicadores se muestran en cero sin producir errores ni divisiones por cero.

### Escenario 3: Acceso restringido

**Dado** que un Propietario, Inquilino o usuario no autenticado intenta acceder al dashboard,

**cuando** realiza la solicitud,

**entonces** el sistema deniega el acceso.

## Reglas de negocio

- Ocupación = inmuebles alquilados ÷ inmuebles activos totales × 100.
- El monto recaudado suma únicamente los pagos aprobados del mes en curso.
- La morosidad considera las cuotas en estado "Vencida".
- Índice de morosidad = inquilinos con cuotas vencidas ÷ inquilinos con cuotas emitidas × 100; el monto suma el capital y recargo de las cuotas vencidas.
- El saldo pendiente suma las liquidaciones aún no transferidas.
- Los inmuebles dados de baja no se incluyen en la ocupación.

## Implementación

- El dashboard ejecutivo está en `/admin/dashboard` y lo pueden consultar el Administrador y el Empleado. El Propietario y el Inquilino no tienen acceso.
- Las cuatro tarjetas muestran datos persistidos del mes y del estado actual; los casos sin registros devuelven cero.
- Como en el prototipo, el panel incluye además el historial de recaudación de los últimos seis meses, las alertas de pagos pendientes de revisión y la tabla de las cinco cuotas vencidas más antiguas, con enlace a su detalle.
- Referencia visual: `.docs/prototipos_pantallas/dashboard_ejecutivo_inmogesti_n_2026/code.html` y el prompt ADM-01 de `PROMPTS_STITCH_PROTOTIPOS.md`. Se reutilizan las tarjetas KPI existentes y los tokens del diseño vigente, no los datos de muestra del prototipo.

## Definition of Done

- [x] El dashboard muestra los cuatro indicadores con valores correctos.
- [x] Los casos sin datos se manejan sin errores.
- [x] Solo el Administrador y el Empleado pueden acceder.
- [x] Se incorporan el historial de recaudación, las alertas y el detalle de cuotas vencidas con enlaces funcionales.
- [x] Se ejecutan las pruebas automatizadas y se completa la validación visual (04/12/2026, ver el [handoff](../exec-plans/HU-25_handoff.md)).
