# HU-36 — Historial completo y reactivación de usuarios

> **Rol:** Administrador · **Alcance:** Final · **Prioridad:** P1 · **Story Points:** 5 · **Riesgo:** Medio · **Dependencias:** HU-04 ([#17](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/17)), HU-05 ([#10](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/10)) · **Issue:** [#69](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/69)

## Contexto

La matriz del enunciado pide para el examen final «ABMC de Personas / Usuarios: **Gestión completa e historial**». Hasta la incorporación de esta historia el sistema contaba con alta, consulta, edición, baja lógica (HU-04 y HU-05), la opción «Incluir usuarios dados de baja» en el listado y un resumen numérico en la pantalla de edición (`UserModel::getUserOperationalSummary`), pero no existía una pantalla para consultar el detalle operativo de una persona ni una acción para reactivar un usuario dado de baja por error.

## Historia de usuario

Como administrador,

quiero consultar el historial completo de una persona y poder reactivarla si se dio de baja por error,

para tener trazabilidad de todo lo que hizo en el sistema sin perder sus datos.

## Criterios de aceptación

### Escenario 1: Ver el historial de un usuario

**Dado** que soy administrador con sesión iniciada,

**cuando** abro «Historial» desde el listado o desde la edición de un usuario (activo o dado de baja),

**entonces** veo su ficha (datos, rol, estado, fecha de alta y de baja) y, según su rol, las listas de: contratos (inmueble, período, estado), cuotas (período, importe, estado), pagos informados (fecha, importe, estado y quién los resolvió), inmuebles (propietario) y solicitudes de alquiler (inquilino).

### Escenario 2: Usuario sin movimientos

**Dado** que el usuario no tiene registros asociados,

**cuando** abro su historial,

**entonces** cada bloque muestra un mensaje vacío («Sin contratos registrados», etc.) en lugar de una tabla vacía.

### Escenario 3: Reactivar un usuario dado de baja

**Dado** que un usuario está dado de baja,

**cuando** el administrador confirma «Reactivar»,

**entonces** el usuario vuelve a estar activo, puede iniciar sesión con su contraseña anterior y el sistema muestra una confirmación.

### Escenario 4: Reactivación en conflicto

**Dado** que después de la baja se registró otro usuario activo con el mismo correo o DNI,

**cuando** el administrador intenta reactivarlo,

**entonces** el sistema rechaza la operación e indica qué dato está en uso, sin modificar nada.

### Escenario 5: Permisos

**Dado** que soy empleado, propietario o inquilino,

**cuando** intento abrir el historial de otro usuario o reactivarlo,

**entonces** el sistema me lo impide (igual que el resto de `/admin/usuarios/*`).

## Reglas de negocio

- Reactivar implica volver `deleted_at` a `NULL` sobre el mismo registro existente; nunca se crea un usuario nuevo ni se altera `password_hash`.
- La unicidad de correo y DNI entre usuarios activos la garantizan tanto la verificación previa en `UserModel::reactivateUser()` como las columnas generadas de la base (`active_email` y `active_document_number`, índices `uq_users_active_email` y `uq_users_active_document_number`): se atrapa el error de clave duplicada (`1062`) y se informa qué dato está en conflicto.
- La reactivación es únicamente por `POST` con token CSRF y exige confirmación explícita (`confirmed=1`), con modal en el cliente y pantalla de confirmación server-side (`reactivate_confirm.php`) si JavaScript está deshabilitado.
- El historial es estrictamente de solo lectura y cada bloque se pagina automáticamente si supera 20 filas (`UserModel::HISTORY_PER_PAGE = 20`) usando parámetros de página independientes.
- El acceso al historial y a la reactivación es exclusivo del rol `admin` (`['filter' => ['auth', 'role:admin']]`).

## Decisiones tomadas al implementar (03/12/2026)

- **Auditoría de edición de campos (punto «Por definir» del issue):** queda fuera de alcance, según lo propuesto; el historial cubre ficha con fechas de alta, última modificación y baja más todos los registros operativos.
- **Visibilidad de bloques por rol:**
  - **Propietario:** Inmuebles (incluyendo dados de baja), Contratos, Cuotas y Pagos informados.
  - **Inquilino:** Solicitudes de alquiler, Contratos, Cuotas y Pagos informados.
  - **Administrador / Empleado:** actividad operativa (Pagos resueltos, Solicitudes de alquiler resueltas e Inmuebles revisados), además de cualquier bloque de cliente si la persona tuvo registros previos antes de un cambio de rol.
  - Si un propietario o inquilino cambió de rol anteriormente y tiene registros en el otro bloque (inmuebles o solicitudes), ese bloque también se muestra para no ocultar trazabilidad.
- **Redirección segura tras reactivar:** `return_to` se restringe a una lista blanca fija (`history`, `edit`, `index`), evitando redirecciones abiertas.

## Definition of Done

- [x] Ruta `admin/usuarios/historial/(:id)` con la ficha y los bloques del escenario 1.
- [x] Botón «Reactivar» para usuarios dados de baja, con confirmación y el control del escenario 4.
- [x] Enlaces desde el listado y la edición de usuarios.
- [x] Pruebas de los escenarios 1 a 5 (incluido el acceso denegado al empleado).
- [x] Historia en `.docs/historias_de_usuario/HU-36_historial_reactivacion_usuarios.md` y fila en el README del backlog.
- [x] Handoff en `.docs/exec-plans/HU-36_handoff.md` y tiempo registrado en `.docs/REGISTRO_DE_TIEMPOS.md` y en un comentario del issue.

## Referencias

- Código: `app/Config/Routes.php`, `app/Controllers/UserController.php`, `app/Models/UserModel.php`, `app/Views/admin/users/history.php`, `app/Views/admin/users/reactivate_confirm.php`, `app/Views/admin/users/index.php`, `app/Views/admin/users/form.php`, `public/js/users.js`, `public/css/panel.css`.
- Pruebas: `tests/feature/UserHistoryReactivationTest.php`, `tests/feature/IdRoutesTest.php`.
- Handoff: [`.docs/exec-plans/HU-36_handoff.md`](../exec-plans/HU-36_handoff.md).

