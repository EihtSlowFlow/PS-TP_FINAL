# Informe de Avance y Traspaso (Handoff) — HU-20

> **Propósito:** Documento de trazabilidad del avance de la historia de usuario HU-20 (Registro de transferencia a propietarios) y traspaso de contexto entre agentes/sesiones.

---

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-20 — Registro de transferencia a propietarios · [#45](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/45) (P2, 3 pts, riesgo medio) |
| **Sprint / Hito** | Examen final |
| **Rama** | `feature/hu-20-registro-transferencia-propietario` (base `origin/Sprint-2` en `76ff15d`) |
| **Último commit** | `c8312a1` |
| **Pull Request** | [#76](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/76), mergeado en `Sprint-2` el 01/12/2026 |
| **Fecha de cierre** | 2026-11-30 |
| **Inicio / Fin** | 2026-11-30 09:58 → 2026-11-30 11:25 |
| **Tiempo invertido** | 1 h 27 min efectivos · 1 h 27 min de reloj · Medido (sin pausas de más de 10 min; incluye la suite completa, que tardó 1 h 09 min en un solo proceso y durante la que se hizo la prueba manual y la documentación) |
| **Autor / Agente** | Lautaro Perissé (`LauPerisse`), con Claude Code |
| **Estado global** | 🟢 Completada y mergeada en `Sprint-2` (llega a `main` con #71) |
| **Avance estimado** | 100 % |

**Resumen:** se agregaron el listado de liquidaciones (ADM-14a, `/admin/liquidaciones`) y el detalle de cada una (ADM-14b, `/admin/liquidaciones/{id}`), solo para el administrador. Desde el detalle se registra la transferencia bancaria al propietario con fecha y número de operación: la liquidación pasa de «Pendiente de transferencia» a «Transferida», deja de contarse en el saldo pendiente y ya no se puede modificar. La base de datos no cambió: `settlements` ya tenía `status`, `transferred_at` y `operation_number`, con su `CHECK`.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-20_registro_transferencia_propietario.md`](../historias_de_usuario/HU-20_registro_transferencia_propietario.md). La sección «Decisiones tomadas al implementar» resuelve los puntos «Por definir» del issue.

| # | Criterio | Estado | Evidencia |
|---|---|---|---|
| E-1 | Una liquidación «Pendiente de transferencia» con fecha y número de operación pasa a «Transferida» y deja de contarse en el saldo pendiente | ✅ | `SettlementTransferTest::testRegisteringTheTransferClosesTheSettlementAndTakesItOutOfThePendingBalance`, `testThePendingBalanceOnlyCountsTheSettlementsNotTransferred`, `testTheTransferMayBeDatedTheDayTheSettlementWasGenerated` |
| E-2 | Sin fecha, sin número de operación, fecha inválida o futura (o anterior a la generación): se rechaza e indica los errores | ✅ | `testIncompleteOrInvalidDataIsRejected` (10 casos), `testBothFieldsMissingReportsBothErrorsOnTheForm` |
| E-3 | Una liquidación ya «Transferida» no admite otra transferencia ni se modifica | ✅ | `testATransferredSettlementCannotBeTransferredAgain` (por HTTP, con datos incompletos y llamando al modelo) |
| DoD | Permisos: solo el administrador; empleado, propietario (incluido el dueño de la liquidación) e inquilino son redirigidos; un visitante va al login; CSRF obligatorio | ✅ | `testOtherRolesCannotSeeNorTransferSettlements` (3 casos), `testTheOwnerOfTheSettlementCannotTransferIt`, `testAVisitorIsSentToTheLogin`, `testTheTransferFormRequiresTheCsrfToken`, `testTheMenuEntryLeadsToTheListing` |
| — | Listado: filtros por propietario/DNI/inmueble, estado y período; filtros inválidos; listado vacío; totales y KPIs | ✅ | `testTheListingFiltersByOwnerStatusAndPeriod`, `testTheListingWithoutSettlementsSaysSo` |
| — | Detalle: desglose, cuotas liquidadas y formulario; liquidación inexistente | ✅ | `testTheDetailShowsTheBreakdownTheInstallmentsAndTheForm`, `testAnUnknownSettlementGoesBackToTheListing` |

**Fuera de alcance / diferido:** comprobante adjunto de la transferencia, anulación o corrección de una transferencia, cuenta bancaria de destino (HU-35, #60), notificación al propietario y recibo (HU-21, #46).

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| `[Model]` | `app/Models/SettlementModel.php` | Modificado | `registerTransfer()` (transacción con `FOR UPDATE`, escenario 3 antes que la validación, `UPDATE … WHERE status = pending_transfer`), `validateTransfer()`, `pendingBalance()`, `paginateForListing()`, `summarizeListing()`, `periodsWithSettlements()`, `findDetail()`, `findSettledInstallments()` |
| `[Controller]` | `app/Controllers/SettlementController.php` | Modificado | `index()` (listado y filtros), `show()` (detalle) y `transfer()` (POST) |
| `[Config]` | `app/Config/Routes.php` | Modificado | `GET admin/liquidaciones`, `GET admin/liquidaciones/(:num)` y `POST admin/liquidaciones/(:num)/transferencia` en el grupo `role:admin` |
| `[View]` | `app/Views/admin/settlements/index.php` | Nuevo | Listado ADM-14a: KPIs (pendiente de transferencia, transferido, comisiones), filtros, tabla, totales y paginación |
| `[View]` | `app/Views/admin/settlements/show.php` | Nuevo | Detalle ADM-14b: desglose, cuotas liquidadas, contrato y partes; formulario de transferencia o datos de la transferencia ya registrada |
| `[View]` | `app/Views/admin/settlements/generate.php` | Modificado | Botón «Ver liquidaciones», número de las liquidaciones generadas enlazado al detalle y badge de estado propio |
| `[View]` | `app/Views/layouts/panel.php` | Modificado | La entrada «Liquidaciones» del menú abre el listado |
| `[CSS]` | `public/css/panel.css` | Modificado | Badges `badge-settlement-pending_transfer` y `badge-settlement-transferred` (ícono + texto + color, solo tokens). `form-layout.has-sidebar` en móvil usa `minmax(0, 1fr)` para que una tabla ancha no desborde la página |
| `[JS]` | `public/js/settlements.js` | Modificado | Confirmación antes de registrar la transferencia y botón desactivado al enviarla. Sin JavaScript todo funciona y el servidor rechaza un segundo envío |
| `[Test]` | `tests/feature/SettlementTransferTest.php` | Nuevo | 26 pruebas, 236 aserciones |
| `[Test]` | `tests/feature/SettlementGenerationTest.php` | Modificado | La prueba del menú apunta al listado |
| `[Docs]` | `.docs/historias_de_usuario/HU-20_registro_transferencia_propietario.md` | Modificado | Decisiones de implementación y DoD tildada |
| `[Docs]` | `.docs/REGISTRO_DE_TIEMPOS.md` | Modificado | Fila de tiempo de HU-20 |

**Cambios de esquema de BD:** Ninguno.
**Cambios de rutas / permisos:** tres rutas nuevas, solo administrador (ver arriba).

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| La fecha no puede ser anterior a la generación de la liquidación | Solo «no futura» | La transferencia paga el neto que calculó la liquidación; evita fechas absurdas. Se acepta el mismo día |
| Número de operación sin unicidad | Único en la tabla | Una transferencia bancaria puede cubrir varias liquidaciones del mismo propietario |
| Escenario 3 se comprueba antes que los datos | Validar primero | Un segundo envío siempre informa «ya transferida», que es lo que importa |
| Validación en el modelo (`validateTransfer()`) | En el controlador | Un único lugar que también protege cualquier otro llamador de `registerTransfer()` |
| KPIs del listado sobre lo filtrado | KPIs globales fijos | Coherente con Cobranzas (HU-14); sin filtros es el total general y se avisa cuando hay filtros |

**Seguridad aplicada:** rutas solo para `role:admin`, CSRF en el POST, validación del lado del servidor, bloqueo de fila y `UPDATE` condicionado al estado, escape de toda la salida (`esc()`, `old(…, false)` para no escapar dos veces).

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Lint PHP | `php -l` sobre los archivos PHP tocados | ✅ Sin errores |
| Pruebas nuevas | `phpunit tests/feature/SettlementTransferTest.php` contra MySQL 8.4 aislado (puerto 3307) | ✅ 26 pruebas, 236 aserciones |
| Suite completa | `phpunit` (misma base aislada) | 🟡 960 pruebas, 8147 aserciones: 954 en verde y 6 errores, todos en `PropertyImagesTest` por `imagecreatetruecolor()` (este PHP local no tiene la extensión GD). Con `php -d extension=gd` esas 6 pasan (6 pruebas, 66 aserciones). Ninguna falla tiene relación con HU-20 |
| Prueba manual | Copia con `DemoSeeder` en un MySQL descartable, `php spark serve`, administrador demo | ✅ Listado con saldo pendiente $ 763.600 (3 liquidaciones). En la #8, enviar sin número de operación mostró el error junto al campo y el aviso general; con `TRF-HU20-0001` pasó a «Transferida», mostró los datos de la transferencia sin formulario, y el listado quedó con 2 pendientes. Consola sin errores |
| Estilos | Tokens únicamente; badges con ícono + texto + color; revisado a ~1024 px y a 375 px | ✅ A 375 px el detalle desbordaba (542 px) por la tabla de cuotas; se corrigió en `panel.css` y quedó en 375 px en el detalle y el listado |

**Sin verificar:** a 1440 px solo se vio con el ancho del panel (~1024 px). La confirmación `window.confirm` se reemplazó en el navegador para automatizar la prueba manual.

---

## 6. Riesgos, Bloqueos y Deuda Técnica

| ID | Tipo | Descripción | Severidad | Acción sugerida |
|---|---|---|---|---|
| R-1 | Deuda | `SettlementModel::generate()` usa `date()` y no `Time::now()` para `created_at`, así que en pruebas con `Time::setTestNow()` la fecha de generación es la real. Las pruebas de HU-20 insertan la liquidación directamente para fijarla | Baja | Pasar `generate()` a `Time::now()` en otra tarea |
| R-2 | Riesgo | Con datos cargados a mano (como el `DemoSeeder`), las liquidaciones «generadas hoy» solo aceptan transferencias con fecha de hoy | Baja | Comportamiento esperado por la regla de la fecha; revisar si el equipo prefiere solo «no futura» |

---

## 7. Próximos Pasos

| Prioridad | Tarea | Archivos previstos | Skills a cargar |
|---|---|---|---|
| 1 | Llevar `Sprint-2` a `main` (#71, paso 5) | — | — |
| 2 | HU-21 (#46): consulta y recibo del propietario; puede reutilizar `findDetail()` y `findSettledInstallments()` | `app/Controllers/SettlementController.php`, vistas del propietario | ci4-core, ci4-data-layer |
| 3 | HU-25 (#50): el saldo pendiente sale de `SettlementModel::pendingBalance()` (total o por propietario) | Dashboard | ci4-core |
| 4 | HU-35 (#60): mostrar los datos de cobro del propietario en el detalle | `app/Views/admin/settlements/show.php` | ci4-data-layer |

**Siguiente HU sugerida:** HU-21 — Consulta y recibo de liquidaciones (propietario).
**Prerrequisitos del entorno:** ninguno nuevo (sin migraciones).

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-11-30 | LauPerisse (con Claude Code) | 1 h 27 min | Listado, detalle y registro de la transferencia; pruebas, prueba manual y documentación | `c8312a1` ([#76](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/76)) |
