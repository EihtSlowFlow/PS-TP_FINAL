# Informe de Avance y Traspaso (Handoff) — HU-27

> Handoff armado el 04/12/2026 a partir de los commits, la historia y las pruebas, porque la historia se entregó sin uno. Solo registra hechos verificables en el repositorio y en la corrida de pruebas del 04/12.

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-27 — Reportes de recaudación y morosidad · [#52](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/52) (cerrado) |
| **Sprint / Hito** | Examen final |
| **Rama** | `HU25` (junto con HU-25 y HU-26); correcciones del 04/12 en `fix/71-preparar-entrega` |
| **Último commit** | `570fd0d` — Implementacion del HU27 (2026-12-01 17:26) y `e43c6ee` (roles de accesibilidad, 18:38) |
| **Pull Request** | [#80](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/80) «HU-25 y otros» → `Sprint-2`, mergeado el 02/12 |
| **Inicio / Fin** | 2026-12-01 16:34 → 2026-12-01 17:21 (horarios informados por el usuario) |
| **Tiempo invertido** | 37 min efectivos · 47 min de reloj · Medido, pausa de 10 min descontada. Ver [`../REGISTRO_DE_TIEMPOS.md`](../REGISTRO_DE_TIEMPOS.md) |
| **Autor / Agente** | joaquincorbalan (Copilot SDK en VS Code); handoff, correcciones y verificación del 04/12: LauPerisse (con Claude Code) |
| **Estado global** | 🟢 Completada |
| **Avance estimado** | 100 % |

**Resumen:** el Administrador y el Empleado tienen el reporte de morosidad (`/admin/reportes/morosidad`) y el de recaudación (`/admin/reportes/recaudacion`), con filtros, impresión limpia, exportación a CSV y descarga en PDF con `dompdf/dompdf`. El 04/12 se corrigió una prueba y se agregó una salida amable cuando `dompdf` no está instalado.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-27_reportes_recaudacion_morosidad.md`](../historias_de_usuario/HU-27_reportes_recaudacion_morosidad.md)

| # | Criterio de aceptación | Estado | Evidencia |
|---|---|---|---|
| CA-1 | Reporte de morosidad filtrado por fechas o días de atraso, con inquilino, inmueble, cuotas, recargos y teléfono | ✅ | `ReportsTest::testMorosityReportAppliesDueDateAndMinimumDaysFiltersWithCurrentLateFees`; revisión visual |
| CA-2 | Reporte de recaudación por período, con totales | ✅ | `testCollectionsReportIncludesOnlyApprovedPaymentsAndSupportsMethodFilter`; revisión visual |
| CA-3 | Imprimir, descargar PDF y exportar CSV | ✅ | `testBothPdfReportsDownloadAValidPdfDocument`; en el navegador el PDF respondió 200 con `%PDF-` y el CSV 200 con `text/csv` |
| CA-4 | Sin resultados o filtros inválidos | ✅ | `testInvalidFiltersAreReported` |
| — | Solo Administrador y Empleado | ✅ | `testEmployeeCanAccessBothReportsAndSeesTheMenuEntry`, `testOwnerAndTenantCannotAccessReports` |

**Fuera de alcance / diferido:** el enunciado de la historia nombra también «listados de contratos», pero los criterios de aceptación y el DoD solo piden morosidad y recaudación. El listado de contratos de HU-11 (`/admin/contratos`) ya tiene filtros.

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| Controller | `app/Controllers/ReportController.php` | Nuevo | Reportes, CSV (con protección contra inyección de fórmulas) y PDF. El 04/12: si `Dompdf` no existe, vuelve al reporte con los mismos filtros, un aviso y un registro en el log, en lugar de un error 500 |
| Model | `app/Models/InstallmentModel.php` | Modificado | `findMorosityReport()`: actualiza los recargos y agrupa por inquilino e inmueble |
| Model | `app/Models/PaymentModel.php` | Modificado | `findApprovedCollectionsForReport()` con subtotales por mes |
| Routes | `app/Config/Routes.php` | Modificado | Seis rutas `GET` bajo `admin/reportes`, con `auth` y `role:admin,employee` |
| View | `app/Views/admin/reports/{morosity,collections,pdf}.php`, `layouts/panel.php` | Nuevo / Modificado | Pantallas, versión para PDF y entrada «Reportes» en el menú |
| Dependencia | `composer.json`, `composer.lock` | Modificado | `dompdf/dompdf ~3.1` |
| Test | `tests/feature/ReportsTest.php` | Nuevo | Seis pruebas. El 04/12: el pago rechazado de la prueba ahora trae `rejection_reason`, que exige la restricción `chk_payments_rejection_reason` |
| Docs | `README.md` | Modificado (04/12) | Sección «Dependencias de PHP (Composer)» y paso `composer install --no-dev` en la instalación con scripts |

**Cambios de esquema de BD:** Ninguno.
**Cambios de rutas / permisos:** las seis rutas de `admin/reportes`, para Administrador y Empleado.

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| PDF con `dompdf/dompdf` | Solo `window.print()` | El criterio 3 pide «descargar el reporte directamente como PDF» |
| Sin `dompdf`, redirección con aviso | Error 500 | `system/` está versionado y la aplicación arranca sin `vendor/`; el comprimido de entrega podría no traerlo |

**Seguridad aplicada:** filtros validados del lado del servidor (fechas, meses, días y medio de pago de una lista cerrada), CSV con celdas que empiezan con `= + - @` neutralizadas, `isRemoteEnabled` desactivado en `dompdf`, cabeceras `nosniff` y `no-store`.

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Tests automatizados (04/12) | `phpunit --filter "/(ReportsTest|DashboardExecutiveTest)/"` | ✅ 10 pruebas, 103 aserciones (antes de la corrección, la prueba de recaudación fallaba por la restricción de la base) |
| Prueba manual (04/12) | Administrador de demo con `DemoSeeder` | ✅ Morosidad: 2 inquilinos, 4 cuotas, $ 1.894.080. Recaudación: el período por defecto (mes anterior y actual) muestra 1 pago de $ 210.000. PDF y CSV descargan bien. A 390 px no hay desplazamiento horizontal |
| Sin `vendor/` (04/12) | Carpeta `vendor/` renombrada temporalmente | ✅ «Descargar PDF» vuelve a `/admin/reportes/morosidad?days=30` con el aviso y deja `PDF export unavailable` en el log |

**Sin verificar:** la suite completa no se corrió en esta sesión.

---

## 6. Riesgos, Bloqueos y Deuda Técnica

| ID | Tipo | Descripción | Severidad | Acción sugerida |
|---|---|---|---|---|
| R-1 | Riesgo | Si el comprimido de entrega no trae `vendor/`, la descarga en PDF queda deshabilitada (con aviso) hasta correr `composer install --no-dev` | Media | Decidir en [#71](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/71) si el comprimido incluye `vendor/` |

---

## 7. Próximos Pasos

| Prioridad | Tarea | Archivos previstos | Skills a cargar |
|---|---|---|---|
| 1 | Decidir si el comprimido de entrega lleva `vendor/` | — | — |

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-01 | joaquincorbalan (Copilot SDK en VS Code) | 37 min | Implementación y pruebas | `570fd0d`, `e43c6ee` / #80 |
| 2026-12-04 | LauPerisse (con Claude Code) | Ver fila de #71 | Corrección de una prueba, salida sin `dompdf`, README, revisión visual y este handoff | rama `fix/71-preparar-entrega` |
