# Informe de Avance y Traspaso (Handoff) — HU-21

> **Propósito:** Documento de trazabilidad del avance de la historia de usuario HU-21 (Consulta de liquidaciones y recibos del propietario) y traspaso de contexto entre agentes/sesiones.

---

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-21 — Consulta de liquidaciones y recibos del propietario · [#46](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/46) (P2, 3 pts, riesgo bajo) |
| **Sprint / Hito** | Examen final |
| **Rama** | `feature/hu-35-21-datos-cobro-y-liquidaciones-propietario` (base `origin/Sprint-2` en `5e1177b`), junto con HU-35 (#60) y parte de #71 |
| **Último commit** | `29eae6e` |
| **Pull Request** | [#77](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/77), mergeado en `Sprint-2` el 01/12/2026 |
| **Fecha de cierre** | 2026-12-01 |
| **Inicio / Fin** | 2026-12-01 07:05 → 2026-12-01 08:55 (sesión conjunta con HU-35 y #71) |
| **Tiempo invertido** | Conjunto con HU-35 y #71; ver [`../REGISTRO_DE_TIEMPOS.md`](../REGISTRO_DE_TIEMPOS.md) |
| **Autor / Agente** | Lautaro Perissé (`LauPerisse`), con Claude Code |
| **Estado global** | 🟢 Completada y mergeada en `Sprint-2` (llega a `main` con #71) |
| **Avance estimado** | 100 % |

**Resumen:** el propietario tiene «Liquidaciones» en su menú (`/propietario/liquidaciones`, PRO-04a). Ve solo las suyas, con período, inmueble, bruto, comisión (importe y porcentaje), neto, estado, fecha de acreditación y número de operación, más lo acreditado, lo pendiente y las comisiones, filtrable por inmueble, período y estado. Las transferidas tienen un recibo imprimible (PRO-04b) que se imprime o se guarda como PDF desde el navegador. Una liquidación ajena se responde como inexistente. Sin cambios de esquema.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-21_consulta_liquidaciones_propietario.md`](../historias_de_usuario/HU-21_consulta_liquidaciones_propietario.md). La sección «Decisiones tomadas al implementar» resuelve los puntos «Por definir».

| # | Criterio | Estado | Evidencia (`tests/feature/OwnerSettlementsTest.php`) |
|---|---|---|---|
| E-1 | Listado con período, inmueble, bruto, comisión (% e importe), neto, acreditación, n.º de operación y estado, solo propias | ✅ | `testTheOwnerSeesTheBreakdownOfTheirOwnSettlements` (incluye 8,5 % con centavos y los totales) |
| E-2 | Recibo imprimible o descargable de una transferida; no se emite para una pendiente | ✅ | `testTheReceiptOfATransferredSettlementIsPrintable`, `testAPendingSettlementHasNoReceipt` |
| E-3 | Una liquidación ajena se deniega | ✅ | `testAnotherOwnersReceiptIsDenied` (ajena e inexistente, mismo mensaje) |
| DoD | Filtros (inmueble, período, estado), inválidos e inmueble ajeno, listado vacío | ✅ | `testTheOwnerFiltersByStatusPeriodAndProperty`, `testInvalidFiltersAndAnotherOwnersPropertyAreIgnoredWithAMessage`, `testAnOwnerWithoutSettlementsSeesAnEmptyListing` |
| DoD | Solo el propietario: administrador, empleado e inquilino redirigidos; visitante al login; entrada del menú | ✅ | `testOnlyOwnersReachTheirSettlements` (3 casos), `testAVisitorIsSentToTheLogin`, `testTheOwnerMenuLeadsToTheListing` |
| — | Cuenta receptora enmascarada (HU-35) | ✅ | `testTheListingShowsTheMaskedPayoutAccount` |

**Fuera de alcance / diferido:** exportar a Excel o un «resumen fiscal» (el prototipo los muestra, la historia no los pide), PDF generado en el servidor, cuenta receptora en el recibo (ver decisiones), notificación al propietario cuando se transfiere.

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| `[Model]` | `app/Models/SettlementModel.php` | Modificado | Filtros `owner_id` y `property_id` en el listado; `periodsWithSettlements()` por propietario; `propertiesWithSettlements()`; `findForOwner()` (null si no existe o es ajena) |
| `[Controller]` | `app/Controllers/SettlementController.php` | Modificado | `ownerIndex()` (listado, filtros y totales) y `ownerReceipt()` (recibo, solo transferidas y propias) |
| `[Config]` | `app/Config/Routes.php` | Modificado | `GET propietario/liquidaciones` y `GET propietario/liquidaciones/(:id)/recibo` en el grupo `role:owner` |
| `[View]` | `app/Views/owner/settlements/index.php` | Nuevo | PRO-04a: KPIs, cuenta receptora, filtros, tabla, totales y paginación |
| `[View]` | `app/Views/owner/settlements/receipt.php` | Nuevo | PRO-04b: hoja imprimible independiente del panel |
| `[View]` | `app/Views/layouts/panel.php` | Modificado | Entrada «Liquidaciones» en el menú del propietario |
| `[CSS]` | `public/css/receipt.css`, `public/css/panel.css` | Nuevo / Modificado | Estilos del recibo (A4, `@media print`, móvil) y `kpi-value-compact`; solo tokens |
| `[JS]` | `public/js/receipt.js` | Nuevo | Botón «Imprimir o guardar como PDF» (`window.print()`); sin JavaScript sirve el imprimir del navegador |
| `[Test]` | `tests/feature/OwnerSettlementsTest.php` | Nuevo | 13 pruebas |

**Cambios de esquema de BD:** ninguno.
**Cambios de rutas / permisos:** dos rutas nuevas, solo propietario.

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| Reutilizar `paginateForListing()` y `summarizeListing()` con el filtro `owner_id` | Consultas propias del propietario | El mismo desglose y los mismos totales que ve el administrador (HU-20) |
| Recibo como página HTML imprimible | PDF generado en el servidor (librería nueva) | El navegador ya guarda como PDF; no suma dependencias |
| Ajena = inexistente | Mensaje «no tenés permiso» | No revela que la liquidación existe |
| Sin búsqueda libre en el listado del propietario | Reusar la del administrador | Todo lo listado ya es suyo; alcanza con inmueble, período y estado |
| Sin cuenta receptora en el recibo | Mostrar la cuenta actual (HU-35) | La liquidación no guarda la cuenta usada; la actual podría ser otra |

**Seguridad aplicada:** rutas con `role:owner`, el id del propietario sale siempre de la sesión (nunca de la URL), filtro de inmueble limitado a los propios, escape de toda la salida.

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Lint PHP | `php -l` sobre los archivos tocados | ✅ Sin errores |
| Pruebas nuevas | `phpunit tests/feature/OwnerSettlementsTest.php tests/feature/OwnerPayoutAccountTest.php` | ✅ 40 pruebas, 315 aserciones (con HU-35) |
| Suite completa | `php -d extension=gd vendor/bin/phpunit --no-coverage` contra MySQL 8.4 descartable | ✅ OK: 1009 pruebas, 8528 aserciones, 0 fallas (1 h 09 min 50 s, MySQL 8.4) |
| Prueba manual | MySQL 8.4 descartable con el esquema y los datos de demo, `php spark serve` | ✅ Inversiones del Sur SA ve 2 liquidaciones transferidas (acreditado $ 739.200, comisiones $ 100.800 al 12 %); el recibo LQ-000010 muestra el desglose ($ 420.000 − $ 50.400 = $ 369.600), la acreditación y el n.º de operación; pedir el recibo #1 (de otra propietaria) volvió al listado con «no existe o no es tuya». Consola sin errores |

**Sin verificar:** el diálogo de impresión real y la vista impresa en papel (solo se revisó la hoja en pantalla y el CSS `@media print`).

---

## 6. Riesgos, Bloqueos y Deuda Técnica

| ID | Tipo | Descripción | Severidad | Acción sugerida |
|---|---|---|---|---|
| R-1 | Resuelto | En los datos de demo, las liquidaciones figuraban «generadas» el día de la carga, después de su acreditación (y solo admitían transferencias con fecha de hoy, R-2 de HU-20) | — | `demo_data.sql` ahora las fecha el 15 del mes siguiente a su período |

---

## 7. Próximos Pasos

| Prioridad | Tarea | Archivos previstos |
|---|---|---|
| 1 | Llevar `Sprint-2` a `main` (#71, paso 5) | — |
| 2 | HU-26 (#51): el panel del propietario puede resumir `summarizeListing(['owner_id' => …])` y `pendingBalance($ownerId)` | Dashboard del propietario |

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-01 | LauPerisse (con Claude Code) | Conjunta con HU-35 y #71 | Listado, filtros, recibo imprimible, menú, pruebas, prueba manual y documentación | `29eae6e` ([#77](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/77)) |
