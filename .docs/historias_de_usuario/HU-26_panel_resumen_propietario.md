# HU-26 — Consultar el panel resumen del propietario

> **Rol:** Propietario · **Alcance:** Final · **Prioridad:** P3 · **Story Points:** 3 · **Riesgo:** Medio · **Dependencias:** HU-08, HU-21

## Historia de usuario

Como propietario,

quiero ver un resumen consolidado de mis propiedades,

para conocer cuántas están alquiladas y el total de ingresos que recibí.

## Criterios de aceptación

### Escenario 1: Resumen de propiedades

**Dado** que soy un propietario con inmuebles registrados,

**cuando** accedo a mi panel,

**entonces** el sistema muestra el total de mis inmuebles y cuántos están alquilados y cuántos disponibles.

### Escenario 2: Ingresos acreditados

**Dado** que tengo liquidaciones transferidas en el último año,

**cuando** accedo a mi panel,

**entonces** el sistema muestra el total acreditado en ese período.

Además, muestra el monto de sus liquidaciones pendientes de transferencia.

### Escenario 3: Contratos por vencer

**Dado** que tengo contratos que vencen en los próximos 60 días,

**cuando** accedo a mi panel,

**entonces** el sistema muestra las alertas correspondientes.

### Escenario 4: Sin inmuebles

**Dado** que no tengo inmuebles registrados,

**cuando** accedo a mi panel,

**entonces** el sistema muestra los indicadores en cero y un mensaje informativo.

## Reglas de negocio

- El propietario solo ve datos de sus propios inmuebles y liquidaciones.
- El total acreditado incluye únicamente liquidaciones en estado "Transferido".
- El monto pendiente de transferencia suma únicamente liquidaciones en estado "Pendiente de transferencia".
- Los inmuebles dados de baja no se cuentan como disponibles.

## Implementación

- El panel está en `/propietario/dashboard` y cada consulta de inmuebles, contratos y liquidaciones queda limitada al propietario autenticado.
- El total cuenta sus inmuebles activos registrados; los contadores de alquilados y disponibles consideran inmuebles aprobados. Los demás estados se informan aparte.
- El total acreditado suma el neto de las liquidaciones transferidas durante los últimos 12 meses hasta la fecha actual, inclusive. El pendiente suma liquidaciones aún no transferidas.
- Se muestran hasta tres inmuebles y tres liquidaciones recientes; las alertas de vencimiento reutilizan el alcance de 60 días de HU-24.

## Definition of Done

- [x] El panel muestra inmuebles totales, alquilados y disponibles.
- [x] Se muestra el total acreditado en el último año y el monto pendiente de transferencia.
- [x] Se muestran las alertas de contratos por vencer.
- [x] El propietario solo accede a sus propios datos.
- [x] Se prueban los escenarios de aceptación y los casos de error relevantes (`OwnerDashboardTest` y `ContractExpiringAlertTest`, 04/12/2026).
