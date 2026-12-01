# HU-21 — Consultar liquidaciones y recibos

> **Rol:** Propietario · **Alcance:** Final · **Prioridad:** P2 · **Story Points:** 3 · **Riesgo:** Bajo · **Dependencias:** HU-20

## Historia de usuario

Como propietario,

quiero consultar el historial de liquidaciones de mis alquileres,

para auditar los montos cobrados, la comisión deducida y los fondos netos acreditados.

## Criterios de aceptación

### Escenario 1: Listado y desglose

**Dado** que soy un propietario con liquidaciones generadas,

**cuando** consulto mis liquidaciones,

**entonces** el sistema muestra período, inmueble, monto bruto, comisión retenida (porcentaje e importe), monto neto, fecha de acreditación, número de operación y estado.

### Escenario 2: Descargar el recibo

**Dado** que una liquidación fue transferida,

**cuando** solicito su comprobante,

**entonces** el sistema permite imprimirlo o descargarlo.

### Escenario 3: Acceso a liquidaciones ajenas

**Dado** que intento consultar una liquidación de otro propietario,

**cuando** realizo la solicitud,

**entonces** el sistema deniega el acceso.

## Reglas de negocio

- Cada propietario solo accede a sus propias liquidaciones.
- Los estados posibles son "Pendiente de transferencia" y "Transferido".
- El recibo solo se emite para liquidaciones transferidas.

## Decisiones tomadas al implementar (01/12/2026)

Resuelven los puntos «Por definir» del issue [#46](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/46):

- **Pantalla:** PRO-04a «Liquidaciones» en `/propietario/liquidaciones`, con su entrada en el menú del propietario. Cada fila muestra período, inmueble, bruto cobrado, comisión retenida (importe y porcentaje), neto, estado, fecha de acreditación y número de operación. Arriba, lo acreditado, lo pendiente de transferencia y las comisiones de lo filtrado, y la cuenta receptora con el CBU enmascarado (HU-35).
- **Filtros:** por inmueble (solo los propios que tienen liquidaciones), período y estado. Un valor inválido o un inmueble ajeno se ignora con un mensaje junto al filtro; el listado nunca deja de limitarse al propietario de la sesión.
- **Pendientes:** se listan con «Pendiente de transferencia», «En proceso bancario» en lugar de la fecha, «—» como número de operación y sin recibo.
- **Recibo:** PRO-04b en `/propietario/liquidaciones/{id}/recibo`, una hoja blanca imprimible sin texturas. El botón «Imprimir o guardar como PDF» abre el diálogo de impresión del navegador, que permite guardarlo como PDF: no se genera el PDF en el servidor. Solo se emite para liquidaciones «Transferidas»; para una pendiente vuelve al listado con un aviso.
- **Liquidaciones ajenas (escenario 3):** una liquidación de otro propietario se responde igual que una inexistente («no existe o no es tuya»), para no revelar que existe.
- **Cuenta receptora en el recibo:** no se muestra. La liquidación no guarda a qué cuenta se transfirió, y mostrar la cuenta actual podría no ser la usada si el propietario la cambió después.
- **Estado:** «Transferida» (femenino, por «liquidación»), igual que HU-19 y HU-20.

## Definition of Done

- [x] El propietario puede consultar y filtrar sus liquidaciones.
- [x] El desglose de bruto, comisión y neto es correcto.
- [x] Se restringe el acceso a liquidaciones de otros propietarios.
- [x] Se prueban los escenarios de aceptación y los casos de error relevantes.
