# Informe de Avance y Traspaso (Handoff) — HU-25

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| Proyecto | InmoGestión 2026 |
| Historia / issue | HU-25 — Dashboard ejecutivo · #50 |
| Fecha | 2026-12-01 |
| Inicio | 2026-12-01 15:12 (horario informado por el usuario) |
| Fin / tiempo efectivo | 2026-12-01 15:46 · 34 min (34 min de reloj; sin pausas reportadas) |
| Estado global | 🟡 Implementación realizada; validación pendiente |
| Avance | 95 % |

Se implementaron los cuatro indicadores ejecutivos, el historial de recaudación de seis meses, alertas para pagos pendientes de revisión y una tabla de cuotas vencidas, con acceso para Administrador y Empleado. Las pruebas nuevas quedaron pendientes de ejecución.

## 2. Criterios de aceptación

Referencia: [HU-25](../historias_de_usuario/HU-25_dashboard_ejecutivo.md).

| Criterio | Estado | Evidencia |
|---|---|---|
| Cuatro indicadores principales | 🟡 | `app/Views/dashboard/executive.php`; prueba de datos en `DashboardExecutiveTest`, sin ejecutar |
| Cero cuando no hay datos | 🟡 | Cobertura creada en `DashboardExecutiveTest`, sin ejecutar |
| Acceso de Administrador y Empleado; denegación a Propietario e Inquilino | 🟡 | Filtro de rutas y pruebas de roles |
| Historial de cobros, alertas y tabla de mora | 🟡 | Consultas reales limitadas al período actual/seis meses y cinco cuotas; pruebas creadas, sin ejecutar |

## 3. Cambios realizados

| Capa | Archivos | Cambio |
|---|---|---|
| Controller / rutas | `DashboardController.php`, `Routes.php` | Consulta KPI y limita el dashboard a administración (`admin`, `employee`) |
| Models | `PropertyModel.php` (reutilizado), `PaymentModel.php`, `InstallmentModel.php`, `SettlementModel.php` (reutilizados) | Ocupación, recaudación aprobada del mes, índice/monto de mora y saldo pendiente |
| View / CSS | `dashboard/executive.php`, `layouts/panel.php`, `panel.css` | Cuatro KPI, gráfico de seis meses, alertas y tabla de mora con tokens de diseño |
| Acceso | `UserModel.php` | El inicio del Empleado continúa en el dashboard ejecutivo |
| Tests | `DashboardExecutiveTest.php` y pruebas de acceso/navegación relacionadas | Pruebas para métricas, caso vacío, acceso de Empleado y denegación a roles externos; ajustadas expectativas |
| Documentación | HU-25 y modelo de datos | Fórmula del índice de mora, prototipo y permisos compartidos de Administración |

No se agregó ni modificó el esquema de base de datos. La tabla muestra solo cinco cuotas más antiguas y enlaza a su detalle; no se agrega una acción de reclamo sin un flujo funcional.

## 4. Verificación

| Verificación | Resultado |
|---|---|
| PHP syntax check | Correcto en los cinco archivos PHP modificados |
| PHPUnit | Pendiente; no volver a ejecutarlo sin autorización |
| Revisión manual / navegador | Pendiente |

## 5. Próximos pasos

1. Ejecutar `phpunit --filter DashboardExecutiveTest` cuando se autorice.
2. Ejecutar las pruebas relacionadas de autorización, pagos, contratos por vencer y liquidaciones.
3. Corregir cualquier fallo y completar el registro de tiempo con inicio/fin medidos.
4. Verificar el dashboard en móvil/escritorio; actualizar el DoD y cerrar el handoff.
