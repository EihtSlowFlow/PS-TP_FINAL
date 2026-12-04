# HU-27 — Generar reportes de recaudación y morosidad

> **Rol:** Administrador y Empleado · **Alcance:** Final · **Prioridad:** P3 · **Story Points:** 5 · **Riesgo:** Medio · **Dependencias:** HU-25

## Historia de usuario

Como administrador,

quiero generar e imprimir listados de cobranzas, morosidad y contratos,

para respaldar auditorías, balances contables y el control operativo.

## Criterios de aceptación

### Escenario 1: Reporte de morosidad

**Dado** que existen cuotas vencidas,

**cuando** el Administrador o el Empleado filtran por rango de fechas o días de atraso,

**entonces** el sistema muestra los inquilinos con deuda, el inmueble, las cuotas impagas, los recargos calculados y el teléfono de contacto.

### Escenario 2: Reporte de recaudación

**Dado** que existen pagos aprobados,

**cuando** el Administrador o el Empleado filtran por período,

**entonces** el sistema muestra los pagos cobrados con sus totales.

### Escenario 3: Imprimir o exportar

**Dado** que el Administrador o el Empleado visualizan un reporte,

**cuando** solicita imprimirlo o exportarlo,

**entonces** puede descargar el reporte directamente como PDF o exportar los datos a CSV, y también imprimir una versión limpia, sin elementos de navegación innecesarios.

### Escenario 4: Sin resultados o filtros inválidos

**Dado** que no hay datos para los filtros aplicados o el rango de fechas es inválido,

**cuando** se genera el reporte,

**entonces** el sistema informa que no hay resultados o indica el error del filtro.

## Reglas de negocio

- Solo el Administrador y el Empleado pueden generar reportes.
- Los reportes reflejan los datos vigentes al momento de la consulta.
- Los importes de recargo coinciden con el cálculo de mora del sistema.
- La descarga en PDF usa `dompdf/dompdf` (Composer). Si no está instalado, el botón vuelve al reporte con un aviso; imprimir y exportar a CSV siguen disponibles.

## Definition of Done

- [x] El Administrador y el Empleado pueden generar reportes de morosidad y recaudación con filtros.
- [x] El reporte puede imprimirse o exportarse correctamente.
- [x] Se manejan los casos sin resultados y filtros inválidos.
- [x] Se verifican los permisos de acceso.
- [x] Se prueban los escenarios de aceptación y los casos de error relevantes (`ReportsTest`, 04/12/2026; ver el [handoff](../exec-plans/HU-27_handoff.md)).
