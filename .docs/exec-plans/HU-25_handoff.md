# Informe de Avance y Traspaso (Handoff) — HU-25

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| Proyecto | InmoGestión 2026 |
| Historia / issue | HU-25 — Dashboard ejecutivo · [#50](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/50) |
| Rama / PR | `HU25` → `Sprint-2` ([#80](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/80), mergeado el 02/12) |
| Fecha | 2026-12-01 (implementación) · 2026-12-04 (pruebas y validación visual, [#71](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/71)) |
| Inicio | 2026-12-01 15:12 (horario informado por el usuario) |
| Fin / tiempo efectivo | 2026-12-01 15:46 · 34 min (34 min de reloj; sin pausas reportadas). La sesión del 04/12 se registra en la fila de #71 |
| Estado global | 🟢 Completada |
| Avance | 100 % |

Se implementaron los cuatro indicadores ejecutivos, el historial de recaudación de seis meses, alertas para pagos pendientes de revisión y una tabla de cuotas vencidas, con acceso para Administrador y Empleado. El 04/12 se ejecutaron las pruebas: tres fallaban por errores de las propias pruebas (no del dashboard) y se corrigieron; ahora pasan todas.

## 2. Criterios de aceptación

Referencia: [HU-25](../historias_de_usuario/HU-25_dashboard_ejecutivo.md).

| Criterio | Estado | Evidencia |
|---|---|---|
| Cuatro indicadores principales | ✅ | `DashboardExecutiveTest::testAdminSeesAccurateExecutiveMetricsForTheCurrentMonth`; revisión visual con los datos de demo |
| Cero cuando no hay datos | ✅ | `testAdminSeesZeroedExecutiveIndicatorsWithoutData` |
| Acceso de Administrador y Empleado; denegación a Propietario e Inquilino | ✅ | `testEmployeeCanAccessButOwnerAndTenantCannotAccessExecutiveDashboard` |
| Historial de cobros, alertas y tabla de mora | ✅ | `testDashboardShowsPendingPaymentAlertsAndOverdueInstallmentDetails`; revisión visual |

## 3. Cambios realizados

| Capa | Archivos | Cambio |
|---|---|---|
| Controller / rutas | `DashboardController.php`, `Routes.php` | Consulta KPI y limita el dashboard a administración (`admin`, `employee`) |
| Models | `PropertyModel.php` (reutilizado), `PaymentModel.php`, `InstallmentModel.php`, `SettlementModel.php` (reutilizados) | Ocupación, recaudación aprobada del mes, índice/monto de mora y saldo pendiente |
| View / CSS | `dashboard/executive.php`, `layouts/panel.php`, `panel.css` | Cuatro KPI, gráfico de seis meses, alertas y tabla de mora con tokens de diseño |
| Acceso | `UserModel.php` | El inicio del Empleado continúa en el dashboard ejecutivo |
| Tests | `DashboardExecutiveTest.php` y pruebas de acceso/navegación relacionadas | Pruebas para métricas, caso vacío, acceso de Empleado y denegación a roles externos |
| Documentación | HU-25 y modelo de datos | Fórmula del índice de mora, prototipo y permisos compartidos de Administración |

No se agregó ni modificó el esquema de base de datos. La tabla muestra solo cinco cuotas más antiguas y enlaza a su detalle; no se agrega una acción de reclamo sin un flujo funcional.

**Correcciones del 04/12 (solo en `DashboardExecutiveTest.php`):**

- `assertSee('0%', false)` pasaba `false` como selector y armaba una consulta XPath inválida (`ErrorException` en `DOMParser`). Ahora busca `0%` dentro de `#kpi-occupation`.
- `assertStatus()` devuelve `void`, así que encadenar `->assertSeeElement()` daba `Call to a member function ... on null`. Se separaron las dos aserciones.
- `assertSee('admin/pagos/N', '#system-alerts')` busca en el texto del bloque, y la ruta está en el `href` del botón «Revisar». Ahora se comprueba el texto «Revisar» en el bloque y el `href` completo en la página.

## 4. Verificación

| Verificación | Resultado |
|---|---|
| PHP syntax check | Correcto |
| PHPUnit (04/12) | ✅ `DashboardExecutiveTest` y `ReportsTest` juntos: 10 pruebas, 103 aserciones, sin fallas. `ContractExpiringAlertTest` (alerta de contratos que también muestra el dashboard): 5 pruebas, 115 aserciones |
| Revisión manual / navegador (04/12) | ✅ Con `DemoSeeder` y el administrador de demo: ocupación 57 % (4 de 7), morosidad 40 % (2 de 5 inquilinos, 4 cuotas), pendiente de liquidar $ 763.600, historial de seis meses, alerta de 1 pago y tabla de mora. A 390 px de ancho no hay desplazamiento horizontal |

**Sin verificar:** la suite completa no se corrió en esta sesión (solo las clases nombradas arriba).

## 5. Próximos pasos

Ninguno para esta historia. La corrida de la suite completa y el comprimido de entrega siguen en [#71](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/71).

## 6. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-01 | joaquincorbalan (Copilot SDK en VS Code) | 34 min | Implementación del dashboard y sus pruebas, sin ejecutar | `0b0746c` / #80 |
| 2026-12-04 | LauPerisse (con Claude Code) | Ver fila de #71 | Ejecución de las pruebas, corrección de tres pruebas mal escritas y revisión visual | rama `fix/71-preparar-entrega` |
