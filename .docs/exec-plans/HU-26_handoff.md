# Informe de Avance y Traspaso (Handoff) — HU-26

> Handoff armado el 04/12/2026 a partir del commit, la historia y las pruebas, porque la historia se entregó sin uno. Solo registra hechos verificables en el repositorio y en la corrida de pruebas del 04/12.

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-26 — Panel resumen del propietario · [#51](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/51) (cerrado) |
| **Sprint / Hito** | Examen final |
| **Rama** | `HU25` (junto con HU-25 y HU-27) |
| **Último commit** | `d6c39ed` — HU26 + actualizacion de hu y registro de tiempos (2026-12-01 16:26) |
| **Pull Request** | [#80](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/80) «HU-25 y otros» → `Sprint-2`, mergeado el 02/12 |
| **Inicio / Fin** | 2026-12-01 15:54 → 2026-12-01 16:03 (horarios informados por el usuario) |
| **Tiempo invertido** | 9 min efectivos · 9 min de reloj · Medido. Ver [`../REGISTRO_DE_TIEMPOS.md`](../REGISTRO_DE_TIEMPOS.md) |
| **Autor / Agente** | joaquincorbalan (Copilot SDK en VS Code); handoff y verificación del 04/12: LauPerisse (con Claude Code) |
| **Estado global** | 🟢 Completada |
| **Avance estimado** | 100 % |

**Resumen:** el propietario tiene en `/propietario/dashboard` sus inmuebles (totales, alquilados y disponibles), el neto acreditado en los últimos 12 meses, lo pendiente de transferir, sus últimas liquidaciones y las alertas de contratos por vencer. Todas las consultas quedan limitadas al propietario autenticado.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-26_panel_resumen_propietario.md`](../historias_de_usuario/HU-26_panel_resumen_propietario.md)

| # | Criterio de aceptación | Estado | Evidencia |
|---|---|---|---|
| CA-1 | Resumen de propiedades: total, alquilados y disponibles | ✅ | `OwnerDashboardTest::testOwnerDashboardShowsTheirPropertiesAndSettlementSummaryOnly`, `testOwnerDashboardLabelsAvailableMaintenanceAndReviewProperties` |
| CA-2 | Ingresos acreditados en el último año y pendiente de transferencia | ✅ | `testOwnerDashboardShowsTheirPropertiesAndSettlementSummaryOnly` |
| CA-3 | Alertas de contratos que vencen en los próximos 60 días | ✅ | `ContractExpiringAlertTest` (HU-24), que recorre `/propietario/dashboard` |
| CA-4 | Sin inmuebles: indicadores en cero y mensaje informativo | ✅ | `testOwnerWithoutPropertiesOrSettlementsSeesZeroIndicatorsAndHelpfulEmptyStates` |
| — | El propietario solo ve sus propios datos | ✅ | Primera prueba de CA-1: crea datos de otro propietario y comprueba que no aparecen |

**Fuera de alcance / diferido:** ninguno.

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| Controller | `app/Controllers/DashboardController.php` | Modificado | `ownerDashboard()` arma el panel con los datos del propietario de la sesión |
| Model | `app/Models/PropertyModel.php` | Modificado | `getOwnerDashboardStatusCounts()` y `findForOwnerDashboard()` |
| Model | `app/Models/SettlementModel.php` | Modificado | `transferredSummaryForOwner()` (últimos 12 meses, hoy inclusive) y `findRecentForOwner()` |
| View / CSS | `app/Views/dashboard/owner.php`, `public/css/panel.css` | Nuevo / Modificado | Indicadores, inmuebles, últimas liquidaciones y estados vacíos |
| Test | `tests/feature/OwnerDashboardTest.php` | Nuevo | Tres pruebas de aceptación |

**Cambios de esquema de BD:** Ninguno.
**Cambios de rutas / permisos:** Ninguno (la ruta `/propietario/dashboard` ya existía, con los filtros `auth` y `role:owner`).

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| El total acreditado suma el neto de las liquidaciones transferidas en los 12 meses anteriores, hoy inclusive | Año calendario | Así lo fija la sección «Implementación» de la historia |
| Alquilados y disponibles cuentan solo inmuebles aprobados; los demás estados se informan aparte | Contar todo junto | Así lo fija la sección «Implementación» de la historia; los inmuebles pendientes o rechazados vienen de HU-32/33 |

**Seguridad aplicada:** el id del propietario sale de la sesión, nunca de la URL; filtros `auth` y `role:owner`; salida escapada con `esc()`.

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Tests automatizados (04/12) | `phpunit --filter "/(OwnerDashboardTest|...)/"` y `--filter ContractExpiringAlertTest` | ✅ `OwnerDashboardTest`: 3 pasan. `ContractExpiringAlertTest`: 5 pasan, 115 aserciones |
| Prueba manual (04/12) | Propietario de demo (`owner1.demo@example.com`) con `DemoSeeder` | ✅ 4 inmuebles (1 con otros estados), 2 alquilados y 1 disponible, $ 2.514.400 acreditados en 8 liquidaciones, $ 574.600 pendientes, alerta de 1 contrato por vencer |
| Regresión | Dashboard ejecutivo (HU-25), alertas de contratos (HU-24) | ✅ |

**Sin verificar:** la suite completa no se corrió en esta sesión.

---

## 6. Riesgos, Bloqueos y Deuda Técnica

Ninguno abierto.

---

## 7. Próximos Pasos

Ninguno para esta historia. Entrega: [#71](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/71).

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-01 | joaquincorbalan (Copilot SDK en VS Code) | 9 min | Implementación y pruebas | `d6c39ed` / #80 |
| 2026-12-04 | LauPerisse (con Claude Code) | Ver fila de #71 | Ejecución de las pruebas, revisión en el navegador y este handoff | rama `fix/71-preparar-entrega` |
