# Informe de Avance y Traspaso (Handoff) — HU-36

> **Propósito:** Documento de trazabilidad del avance de la historia de usuario HU-36 (Historial completo y reactivación de usuarios) y traspaso de contexto entre agentes/sesiones.

---

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-36 — Historial completo y reactivación de usuarios · [#69](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/69) (P1, 5 pts, riesgo medio) |
| **Sprint / Hito** | Examen final |
| **Rama** | `feature/hu-36-historial-reactivacion-usuarios` (base `Sprint-2` en `5644e92`) |
| **Último commit** | `feat: implementar historial completo y reactivación de usuarios (HU-36)` |
| **Pull Request** | PR hacia `Sprint-2` (vinculado a `#69`) |
| **Fecha de cierre** | 2026-12-03 10:49 |
| **Inicio / Fin** | 2026-12-03 09:42 → 2026-12-03 10:49 |
| **Tiempo invertido** | 1 h 07 min efectivos · 1 h 07 min de reloj · Medido (sin pausas mayores a 10 min; incluye testeo visual en Chrome y ajustes de pulido) |
| **Autor / Agente** | Ramiro (`EihtSlowFlow`), con Antigravity |
| **Estado global** | 🟢 Completada |
| **Avance estimado** | 100 % |

**Resumen:** se implementó la pantalla de historial completo de solo lectura por usuario (`GET /admin/usuarios/historial/(:id)`) con ficha completa, bloques filtrados según rol y paginación independiente a partir de 20 filas por bloque, además de la reactivación de usuarios dados de baja (`POST /admin/usuarios/reactivar/(:id)`) con confirmación en modal y fallback server-side (`reactivate_confirm.php`), detección de conflictos de correo/DNI activos y enlaces desde el listado y la edición de usuarios.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-36_historial_reactivacion_usuarios.md`](../historias_de_usuario/HU-36_historial_reactivacion_usuarios.md).

| # | Criterio de aceptación (Dado / Cuando / Entonces) | Estado | Evidencia |
|---|---|---|---|
| E-1 | Administrador abre «Historial» desde el listado o la edición de un usuario (activo o dado de baja) y ve su ficha (datos, rol, estado, fecha de alta y de baja) y los bloques según su rol (contratos, cuotas, pagos informados con quién los resolvió, inmuebles del propietario, solicitudes del inquilino y actividad operativa de admin/empleado) | ✅ | `UserHistoryReactivationTest::testScenario1AdminViewsTenantHistoryFromListAndEditForActiveAndDeactivatedUsers`, `testScenario1AdminViewsOwnerHistoryIncludingDeactivatedProperties`, `testScenario1AdminViewsOperatorActivityForEmployeeRole` |
| E-2 | Usuario sin registros asociados muestra mensajes vacíos («Sin contratos registrados», etc.) en lugar de tablas vacías | ✅ | `UserHistoryReactivationTest::testScenario2UserWithoutMovementsShowsEmptyStatesInsteadOfEmptyTables` |
| E-3 | Reactivar un usuario dado de baja pide confirmación, vuelve `deleted_at` a `NULL` en el mismo registro sin crear otro, mantiene la contraseña anterior permitiendo iniciar sesión y muestra confirmación | ✅ | `UserHistoryReactivationTest::testScenario3ReactivateRequiresConfirmationRestoresSameRecordAndAllowsLoginWithPreviousPassword`, `testScenario3ReactivationReturnTargetIsAllowlistedAndPreventsOpenRedirects` |
| E-4 | Si existe otro usuario activo con el mismo correo, mismo DNI o ambos, la reactivación se rechaza indicando qué dato está en uso, sin modificar el registro | ✅ | `UserHistoryReactivationTest::testScenario4ReactivationRejectsActiveEmailOrDniConflictsWithoutModifyingRecord` |
| E-5 | Empleado, propietario, inquilino y visitantes sin sesión no pueden abrir el historial ni reactivar usuarios (mismas reglas que `/admin/usuarios/*`) | ✅ | `UserHistoryReactivationTest::testScenario5NonAdminRolesCannotViewHistoryOrReactivateUsers`, `testScenario5UnauthenticatedVisitorIsRedirectedToLogin` |
| RN | Paginación por bloque al superar 20 filas, CSRF en POST y validación de `(:id)` sin HTTP 500 | ✅ | `UserHistoryReactivationTest::testHistoryPaginatesBlocksOverTwentyRowsAndClampsOutOfRangePages`, `testRejectsReactivatingAlreadyActiveOrMissingUserAndEnforcesCsrf`, `IdRoutesTest` |

**Fuera de alcance / diferido:** auditoría campo por campo de ediciones de usuarios (quién editó qué y cuándo), descartada según la propuesta del issue #69.

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| `[Routes]` | `app/Config/Routes.php` | Modificado | Agrega `GET admin/usuarios/historial/(:id)` y `POST admin/usuarios/reactivar/(:id)` dentro del grupo exclusivo `['filter' => ['auth', 'role:admin']]` |
| `[Model]` | `app/Models/UserModel.php` | Modificado | Agrega `HISTORY_PER_PAGE = 20`, `reactivateUser()` (actualiza `deleted_at = NULL` vía Query Builder con control previo y captura de MySQL `1062` sobre `uq_users_active_email`/`uq_users_active_document_number`), `findActiveReactivationConflicts()` y consultas paginadas de solo lectura para contratos, cuotas, pagos informados, inmuebles, solicitudes de alquiler y actividad operativa (`resolved_by` / `reviewed_by`) |
| `[Controller]` | `app/Controllers/UserController.php` | Modificado | Agrega acciones `history(int $id)` y `reactivate(int $id)` con confirmación server-side (`confirmed=1`), allowlist de `return_to` (`history`, `edit`, `index`) y mensajes específicos de conflicto |
| `[View]` | `app/Views/admin/users/history.php` | Nuevo | Vista de solo lectura del historial del usuario: ficha completa, KPIs, bloques condicionales por rol, estados vacíos sin tablas, paginación independiente por bloque y botón/modal de reactivación para usuarios dados de baja |
| `[View]` | `app/Views/admin/users/reactivate_confirm.php` | Nuevo | Pantalla de confirmación server-side cuando la reactivación llega sin `confirmed=1` (por ejemplo sin JavaScript) |
| `[View]` | `app/Views/admin/users/index.php` | Modificado | Agrega enlace «Historial» por fila, botón «Reactivar» en filas dadas de baja y modal `#reactivate-user-modal` |
| `[View]` | `app/Views/admin/users/form.php` | Modificado | Agrega botón «Ver historial» en encabezado y tarjeta lateral, botón «Reactivar usuario» para cuentas dadas de baja y modal `#reactivate-user-modal` |
| `[Asset]` | `public/js/users.js` | Modificado | Agrega manejo del modal de confirmación `#reactivate-user-modal` para formularios `.js-reactivate-form` con cierre por Escape y restauración de foco |
| `[Asset]` | `public/css/panel.css` | Modificado | Agrega clases reutilizables con tokens de `tokens.css` (`.action-icon-btn-success:hover`, `.section-stack`, `.section-header-row`, `.detail-meta-grid`, `.kpi-grid-auto`, `.table-card-empty`, `.audit-card-footer`), evita el quiebre en dos líneas de `.table-actions` (`flex-wrap: nowrap`) y ajusta el espaciado responsive móvil |
| `[Test]` | `tests/feature/UserHistoryReactivationTest.php` | Nuevo | 11 casos de prueba (con data provider por rol) cubriendo escenarios 1–5, paginación >20 filas, confirmación sin JS, conflictos email/DNI/ambos, CSRF y prevención de open redirect |
| `[Test]` | `tests/feature/IdRoutesTest.php` | Modificado | Incluye las dos nuevas rutas `(:id)` en la verificación de enteros de 64 bits (HTTP 404 ante desborde) |
| `[Docs]` | `.docs/historias_de_usuario/HU-36_historial_reactivacion_usuarios.md` | Nuevo | Documentación formal de la historia con criterios, reglas, decisiones y DoD tildada |
| `[Docs]` | `.docs/historias_de_usuario/README.md` | Modificado | Agrega HU-36 (#69, 5 pts) al backlog y actualiza los totales del Examen Final (48 SP) y del backlog (148 SP / 37 HUs) |
| `[Docs]` | `.docs/REGISTRO_DE_TIEMPOS.md` | Modificado | Agrega la fila de tiempo de HU-36 (#69) y actualiza el total acumulado |

**Cambios de esquema de BD:** Ninguno (se reutilizan las tablas existentes y los índices únicos `uq_users_active_email` y `uq_users_active_document_number` sobre columnas generadas virtuales).
**Cambios de rutas / permisos:** `GET /admin/usuarios/historial/(:id)` y `POST /admin/usuarios/reactivar/(:id)`, restringidos a `auth` + `role:admin`.

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| Reactivar usando `$this->builder()->update()` en `UserModel::reactivateUser()` | Agregar `deleted_at` a `$allowedFields` | Evita exponer `deleted_at` a asignación masiva y garantiza que se actualice el mismo registro sin interferencia del filtro soft-delete de CI4 |
| Verificación previa de conflictos + captura de error MySQL `1062` | Solo captura de excepción DB o solo pre-chequeo | El pre-chequeo informa ambos campos si correo y DNI chocan a la vez; la captura de `1062` cubre condiciones de carrera y respalda la regla de la base tanto con `DBDebug=true` como `false` |
| Parámetros de paginación independientes por bloque (`contracts_page`, `installments_page`, etc.) | Un único parámetro `page` | Permite recorrer páginas de un bloque sin resetear los demás y mantiene anclas directas (`#historial-*`) |
| `return_to` por tokens fijos (`history`, `edit`, `index`) | Pasar URL completa por POST | Elimina completamente el riesgo de open redirect manteniendo el regreso contextual al listado, edición o historial |

**Seguridad aplicada:** acceso exclusivo `auth` + `role:admin` en servidor, CSRF global en `POST`, confirmación server-side obligatoria (`confirmed=1`), escape con `esc()` en todas las vistas, consultas parametrizadas con Query Builder, allowlist de redirecciones y registro mínimo de errores en logs sin exponer datos sensibles ni SQL.

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Sintaxis PHP | `php -l` sobre los 8 archivos PHP creados/modificados | ✅ Sin errores de sintaxis |
| Sintaxis JS | `node --check public/js/users.js` | ✅ Sin errores |
| Tests nuevos + usuarios + rutas + auth | `vendor/bin/phpunit --no-coverage tests/feature/UserHistoryReactivationTest.php tests/feature/UserManagementTest.php tests/feature/UserDeactivationTest.php tests/feature/IdRoutesTest.php tests/feature/AuthAccessControlTest.php` | ✅ 67 tests, 771 assertions en verde |
| Integridad de esquema | `vendor/bin/phpunit --no-coverage tests/database/SchemaIntegrityTest.php` | ✅ 45 tests, 72 assertions en verde |
| Migraciones | Sin cambios de esquema | ✅ No requiere nuevas migraciones |
| Estilos | Revisión de diff y grep de literales hex/rgb/gradient | ✅ 0 literales fuera de `public/css/tokens.css`; clases de `DESIGN.md` y estados con ícono + texto + color |
| Prueba visual en navegador | Chrome DevTools en `http://localhost:8081` (`1440×900` y `390×844`) + Lighthouse móvil | ✅ Flujos completos verificados (listado, edición, historial de inquilino dado de baja, propietario con inmueble dado de baja, empleado y admin; modal de reactivación con Escape/Confirmar; bloqueo a empleado). Lighthouse móvil: Accesibilidad 100 / Best Practices 100. 0 errores de consola y 0 HTTP 4xx/5xx. Corregidos y re-verificados: alineación en 1 línea de `.table-actions`, grilla `.kpi-grid-auto` para operadores, íconos en botones del historial y margen del subtítulo móvil |

**Sin verificar:** ejecución de la suite completa del repositorio (~1 h en un solo proceso) — queda disponible para correr antes del merge/PR.

---

## 6. Riesgos, Bloqueos y Deuda Técnica

| ID | Tipo | Descripción | Severidad | Acción sugerida |
|---|---|---|---|---|
| R-1 | Seguimiento | El issue #69 figura como `closed` en GitHub desde el 27/11/2026 sin PR asociado | Baja | Reabrir o vincular el PR de esta rama con `#69` al hacer push |

---

## 7. Próximos Pasos

| Prioridad | Tarea | Archivos previstos | Skills a cargar |
|---|---|---|---|
| 1 | Revisar y mergear el PR de `feature/hu-36-historial-reactivacion-usuarios` hacia `Sprint-2` | Todos los archivos listados en sección 3 | — |

**Prerrequisitos del entorno:** base de datos de pruebas `inmogestion2026_test` configurada en `.env` y dependencias instaladas con `composer install`.

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-03 | Ramiro (`EihtSlowFlow`), con Antigravity | 20 min | Implementación completa de HU-36 (modelo, rutas, controlador, vistas, JS, CSS, 11 pruebas de aceptación/seguridad, documentación y registro de tiempos) | `feature/hu-36-historial-reactivacion-usuarios` |
| 2026-12-03 | Ramiro (`EihtSlowFlow`), con Antigravity | 44 min | Testeo visual completo en Chrome (`1440×900` y `390×844`), corrección de 3 detalles visuales (`.table-actions`, `.kpi-grid-auto`, íconos y espaciado móvil) y re-verificación | `feature/hu-36-historial-reactivacion-usuarios` |

---

## 9. Protocolo de Inicio para el Nuevo Agente

1. Leer `.agents/AGENTS.md` y cargar solo los skills indicados en la sección 7.
2. Leer este handoff y la HU referenciada en la sección 2.
3. Anotar la hora de inicio si se retoma el issue (`date '+%Y-%m-%d %H:%M'`).
4. Verificar con `git status` y `git log -n 5` que el estado coincide con lo documentado.
5. No releer código ajeno al alcance salvo necesidad demostrada.
6. Al terminar, actualizar este documento, completar [`../REGISTRO_DE_TIEMPOS.md`](../REGISTRO_DE_TIEMPOS.md) y actualizar el comentario del issue #69 si corresponde.

