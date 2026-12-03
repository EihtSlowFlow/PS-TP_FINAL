# Informe de Avance y Traspaso (Handoff) — HU-35

> **Propósito:** Documento de trazabilidad del avance de la historia de usuario HU-35 (Datos de cobro del propietario) y traspaso de contexto entre agentes/sesiones.

---

## 1. Resumen Ejecutivo

| Campo | Valor |
|---|---|
| **Proyecto** | InmoGestión 2026 |
| **Historia de usuario / Issue** | HU-35 — Datos de cobro del propietario · [#60](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/60) (P2, 2 pts, riesgo bajo) |
| **Sprint / Hito** | Examen final |
| **Rama** | `feature/hu-35-21-datos-cobro-y-liquidaciones-propietario` (base `origin/Sprint-2` en `5e1177b`), junto con HU-21 (#46) y parte de #71 |
| **Último commit** | `29eae6e` |
| **Pull Request** | [#77](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/77), mergeado en `Sprint-2` el 01/12/2026 |
| **Fecha de cierre** | 2026-12-01 |
| **Inicio / Fin** | 2026-12-01 07:05 → 2026-12-01 08:55 (sesión conjunta con HU-21 y #71) |
| **Tiempo invertido** | Conjunto con HU-21 y #71; ver [`../REGISTRO_DE_TIEMPOS.md`](../REGISTRO_DE_TIEMPOS.md) |
| **Autor / Agente** | Lautaro Perissé (`LauPerisse`), con Claude Code |
| **Estado global** | 🟢 Completada y mergeada en `Sprint-2` (llega a `main` con #71) |
| **Avance estimado** | 100 % |

**Resumen:** el propietario carga en «Mi perfil» la cuenta donde recibe sus liquidaciones (banco, titular, CBU y alias opcional), confirmando con su contraseña actual. El administrador la ve en el detalle de cada liquidación pendiente (HU-20) o recibe la advertencia «Sin cuenta de cobro cargada», que no bloquea la transferencia. El propietario sin cuenta ve un aviso en su panel y en su listado de liquidaciones. Nueva tabla `owner_payout_accounts`.

---

## 2. Alcance y Criterios de Aceptación

Referencia: [`.docs/historias_de_usuario/HU-35_datos_cobro_propietario.md`](../historias_de_usuario/HU-35_datos_cobro_propietario.md) (creado en esta tarea a partir del issue). La sección «Decisiones tomadas al implementar» resuelve los puntos «Por definir».

| # | Criterio | Estado | Evidencia (`tests/feature/OwnerPayoutAccountTest.php`) |
|---|---|---|---|
| E-1 | Cargar o actualizar la cuenta con la contraseña actual; se guarda normalizada y se confirma | ✅ | `testTheOwnerSavesTheAccountWithTheCurrentPassword`, `testSavingAgainReplacesTheAccountAndAnEmptyAliasIsStoredAsNull`, `testTheOwnerSeesTheSectionAndAWarningWhileTheAccountIsMissing` |
| E-2 | CBU, alias, banco o titular inválidos, o contraseña incorrecta o vacía: error por campo y la cuenta guardada no cambia | ✅ | `testInvalidDataIsRejectedWithoutTouchingTheSavedAccount` (14 casos), `testEveryInvalidFieldIsReportedAndShownNextToItsInput` |
| E-3 | El administrador ve banco, titular, alias y CBU en la liquidación pendiente | ✅ | `testTheAdministratorSeesTheAccountInThePendingSettlement` |
| E-4 | Sin cuenta: advertencia que no bloquea la transferencia y aviso en el panel del propietario | ✅ | `testAMissingAccountWarnsButDoesNotBlockTheTransfer` |
| E-5 | Inquilinos y visitantes nunca ven datos de cobro | ✅ | `testTenantsAndVisitorsNeverSeeThePayoutData` (estado de cuenta, contratos, ficha del contrato, perfil, inicio y catálogo), `testOnlyTheOwnerCanLoadAPayoutAccount` (3 roles) |
| DoD | CSRF, visitante al login, migración con prueba de integridad | ✅ | `testTheFormRequiresTheCsrfToken`, `testAVisitorIsSentToTheLogin`, `SchemaIntegrityTest` (4 pruebas nuevas, 6 casos inválidos) |

**Fuera de alcance / diferido:** validar los dígitos verificadores del CBU, permisos del empleado, guardar en la liquidación a qué cuenta se transfirió.

---

## 3. Cambios Realizados

| Capa | Archivo | Tipo | Descripción |
|---|---|---|---|
| `[DB]` | `app/Database/Migrations/2026-12-01-100000_CreateOwnerPayoutAccountsTable.php` | Nuevo | Tabla `owner_payout_accounts`, UNIQUE en `user_id`, FK a `users` y `CHECK` del CBU, el alias, el banco y el titular |
| `[Model]` | `app/Models/OwnerPayoutAccountModel.php` | Nuevo | `findForOwner()`, `normalize()`, `validateAccount()`, `saveForOwner()` (log sin datos bancarios), `maskCbu()`, `formatCbu()` |
| `[Model]` | `app/Models/SettlementModel.php` | Modificado | `findDetail()` trae la cuenta del propietario (`payout_*`) con LEFT JOIN |
| `[Controller]` | `app/Controllers/ProfileController.php` | Modificado | `show()` pasa la cuenta al propietario; nuevo `updatePayoutAccount()` |
| `[Controller]` | `app/Controllers/DashboardController.php` | Modificado | `payoutAccountMissing` para el aviso del panel del propietario |
| `[Config]` | `app/Config/Routes.php` | Modificado | `POST perfil/datos-cobro` con `auth` y `role:owner` |
| `[View]` | `app/Views/profile/_payout_account.php` | Nuevo | Sección «Datos de cobro»: resumen de la cuenta o aviso, formulario y contraseña actual |
| `[View]` | `app/Views/profile/show.php` | Modificado | Incluye la sección solo para el propietario |
| `[View]` | `app/Views/partials/payout_account_missing_alert.php` | Nuevo | Aviso reutilizable (dashboard y listado de HU-21; sirve para HU-26) |
| `[View]` | `app/Views/dashboard/panel_placeholder.php` | Modificado | Incluye el aviso |
| `[View]` | `app/Views/admin/settlements/show.php` | Modificado | Cuenta de cobro o advertencia sobre el formulario de transferencia |
| `[CSS]` | `public/css/panel.css` | Modificado | `profile-card-tag-warning`, `profile-warning-notice`, `payout-summary`; solo tokens |
| `[Test]` | `tests/feature/OwnerPayoutAccountTest.php`, `tests/_support/Libraries/SettlementFixtures.php` | Nuevo | 27 pruebas; fixtures compartidas con HU-21 |
| `[Test]` | `tests/database/SchemaIntegrityTest.php` | Modificado | Tabla esperada, unicidad, FK, `CHECK` y conteo de datos de demo |
| `[DB]` | `app/Database/Seeds/demo_data.sql`, `.docs/base_de_datos/inmogestion_schema.sql`, `.docs/base_de_datos/MODELO_DE_DATOS.md` | Modificado | Dos cuentas de demo (el tercer propietario sin cuenta), esquema regenerado y documentación del modelo (ver #71) |
| `[Docs]` | `.docs/historias_de_usuario/HU-35_datos_cobro_propietario.md` | Nuevo | La historia, con decisiones y DoD |

**Cambios de esquema de BD:** tabla nueva `owner_payout_accounts` (requiere `php spark migrate`).
**Cambios de rutas / permisos:** `POST /perfil/datos-cobro`, solo propietario.

---

## 4. Decisiones Técnicas

| Decisión | Alternativas consideradas | Justificación |
|---|---|---|
| Tabla aparte con UNIQUE en `user_id` | Columnas en `users` | Lo pide el issue: `users` es común a los cuatro roles |
| `CHECK` con `REGEXP` en la base | Solo validar en la aplicación | Ningún otro camino (Workbench, otro código) puede guardar una cuenta que la pantalla rechazaría; `REGEXP` funciona en MySQL 8 y MariaDB |
| CBU pegado con espacios, puntos o guiones se acepta | Exigir 22 dígitos exactos al tipear | Así lo copian los bancos; se guardan solo los dígitos |
| Alias en mayúsculas | Guardarlo como se tipeó | Los bancos no distinguen mayúsculas; evita duplicados visuales |
| La cuenta se muestra solo en liquidaciones pendientes | Mostrarla siempre | En una transferida la cuenta actual podría no ser la que se usó |
| Validador estático `validateAccount()` | `validate()` | `validate()` ya existe en `BaseModel` y no puede ser estático |

**Seguridad aplicada:** contraseña actual obligatoria (sin volver a la sesión ni al formulario), `role:owner` en la ruta y comprobación del rol en el controlador, CSRF, validación en el servidor y en la base, escape de toda la salida, CBU enmascarado en listados y ningún dato bancario en los logs.

---

## 5. Verificación y Calidad

| Verificación | Comando / Método | Resultado |
|---|---|---|
| Lint PHP | `php -l` sobre los archivos tocados | ✅ Sin errores |
| Pruebas nuevas | `phpunit tests/feature/OwnerPayoutAccountTest.php tests/feature/OwnerSettlementsTest.php` | ✅ 40 pruebas, 315 aserciones (con HU-21) |
| Integridad | `phpunit tests/database/SchemaIntegrityTest.php` | ✅ 45 pruebas, 72 aserciones |
| Suite completa | `php -d extension=gd vendor/bin/phpunit --no-coverage` (ver el handoff de HU-21) | ✅ OK: 1009 pruebas, 8528 aserciones, 0 fallas (1 h 09 min 50 s, MySQL 8.4) |
| Prueba manual | MySQL 8.4 descartable con el esquema y los datos de demo, `php spark serve` | ✅ El propietario sin cuenta (Inversiones del Sur SA) ve el aviso en el panel y en «Liquidaciones». En «Mi perfil», un CBU de 12 dígitos mostró el error junto al campo, conservó lo escrito y vació la contraseña; con 22 dígitos separados por espacios guardó `03400123 45678901234567` y el alias en mayúsculas. El administrador ve banco, titular, alias y CBU en la liquidación #8. Consola sin errores; a 375 px el detalle no desborda |

---

## 6. Riesgos, Bloqueos y Deuda Técnica

| ID | Tipo | Descripción | Severidad | Acción sugerida |
|---|---|---|---|---|
| R-1 | Riesgo | La liquidación no guarda a qué cuenta se transfirió: si el propietario cambia la cuenta, no queda historial | Baja | Copiar banco y CBU a `settlements` al registrar la transferencia, si el equipo lo pide |
| R-2 | Pendiente | `.docs/historias_de_usuario/README.md` todavía no lista HU-35 (bloque C de #61) | Baja | Sumarlo al reacomodar la documentación |

---

## 7. Próximos Pasos

| Prioridad | Tarea | Archivos previstos |
|---|---|---|
| 1 | Llevar `Sprint-2` a `main` (#71, paso 5) | — |
| 2 | HU-26 (#51): el panel del propietario puede reutilizar `partials/payout_account_missing_alert` y `OwnerPayoutAccountModel::findForOwner()` | Dashboard del propietario |

---

## 8. Historial de Sesiones

| Fecha | Autor | Duración | Resumen | Commit / PR |
|---|---|---|---|---|
| 2026-12-01 | LauPerisse (con Claude Code) | Conjunta con HU-21 y #71 | Migración, modelo, perfil, detalle de la liquidación, avisos, pruebas, prueba manual y documentación | `29eae6e` ([#77](https://github.com/EihtSlowFlow/PS-TP_FINAL/pull/77)) |
