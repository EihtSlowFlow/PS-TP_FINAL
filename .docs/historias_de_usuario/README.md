# Product Backlog & Matriz de Historias de Usuario
## InmoGestión 2026 - Plataforma Integral de Gestión Inmobiliaria

Este documento consolida el **Product Backlog priorizado**, alineado a las directrices de la cátedra **Proyecto de Software (UNRN)**, el modelo de negocio inmobiliario y las técnicas ágiles explicadas en clase (Planning Poker con sucesión de Fibonacci, evaluación de riesgo técnico/flujo y valoración del Product Owner).

---

### 🏛️ Estrategia de Priorización y Modelo de Negocio
Siguiendo lo analizado en clase:
1. **Riesgo para el Flujo del Proyecto:** Los módulos de **Autenticación y Filtros de Sesión/Roles** se ejecutan en primer término (Sprint 1), ya que posponer la seguridad obligaría a intervenir todas las entidades y rutas a mitad del desarrollo, frenando el avance del equipo.
2. **Valor para el Product Owner (Inmobiliaria):** El mayor valor de negocio para una inmobiliaria radica en **controlar el estado de los contratos de alquiler y la cobranza de cuotas**. Para alcanzar este núcleo rápidamente, se prioriza la cadena de dependencias:
   $$\text{Usuarios (Clientes)} \longrightarrow \text{Inmuebles} \longrightarrow \text{Contratos Locativos} \longrightarrow \text{Emisión de Cuotas y Pagos}$$
3. **Estimación Ágil (Story Points - Fibonacci):** Se utiliza la serie $1, 2, 3, 5, 8, 13$ para cuantificar el esfuerzo relativo de diseño, backend (MVC CodeIgniter 4), frontend (HTML5/CSS3/JS) y pruebas de validación.

### 🧩 Ampliación del 17/11/2026 (HU-28 a HU-35)

El 17/11 el equipo notó que casi todo el sistema nacía en el administrador: faltaban la página pública, que un inquilino pueda solicitar un alquiler y que un propietario pueda proponer un inmueble. Se crearon los issues #44 a #60. El 18/11 se repartieron por etapa ([#61](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/61)):

- **Sprint 2 de la cursada:** HU-28 a HU-34 (#53 a #59), que se suman a HU-13 a HU-18.
- **Examen final:** HU-19 a HU-27 (#44 a #52, ya estaban en el backlog pero sin issue) y HU-35 (#60, nueva).

Del issue #44 al #60 la numeración es regular: **HU-N = #(N+25)**.

---

### 📊 Tabla Maestra del Product Backlog (Priorizada)

| ID | Historia de Usuario | Rol Principal | Valor PO (1-5) | Riesgo | Story Points | Prioridad | Dependencias | Hito | Issue |
| :--- | :--- | :--- | :---: | :---: | :---: | :---: | :--- | :--- | :---: |
| **HU-01** | Inicio de Sesión y Control de Acceso | Usuario registrado | 5 | **Alto (Flujo)** | 5 | **P1 (Alta)** | Ninguna | **Cursada (Sprint 1)** | [#21](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/21) |
| **HU-02** | Registro de Clientes Externos | Visitante (Inquilino / Prop.) | 4 | Medio | 3 | **P1 (Alta)** | HU-01 | **Cursada (Sprint 1)** | [#20](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/20) |
| **HU-03** | Cierre de Sesión Seguro | Usuario autenticado | 3 | Bajo | 1 | **P1 (Alta)** | HU-01 | **Cursada (Sprint 1)** | [#19](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/19) |
| **HU-03b** | Restablecer la Contraseña | Usuario registrado | 5 | **Alto (Seguridad)** | 3 | **P1 (Alta)** | HU-01 | **Cursada (Sprint 1)** | [#18](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/18) |
| **HU-04** | ABMC de Personas / Usuarios | Administrador | 5 | Medio | 5 | **P1 (Alta)** | HU-01 | **Cursada (Sprint 1) / Final** | [#17](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/17) |
| **HU-05** | Baja Lógica (*Soft Delete*) de Usuarios | Administrador | 4 | Medio | 2 | **P1 (Alta)** | HU-04 | **Cursada (Sprint 1)** | [#10](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/10) |
| **HU-06** | Gestión y Edición de Perfil de Usuario | Inquilino / Prop. | 3 | Bajo | 2 | **P2 (Media)**| HU-02 | **Cursada (Sprint 1)** | [#11](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/11) |
| **HU-07** | Alta y Edición de Inmuebles | Administrador | 5 | Medio | 5 | **P1 (Alta)** | HU-04 | **Cursada (Sprint 1)** | [#12](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/12) |
| **HU-08** | Catálogo y Filtrado de Inmuebles | Admin / Propietario / Público | 4 | Bajo | 3 | **P1 (Alta)** | HU-07 | **Cursada (Sprint 1)** | [#3](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/3) |
| **HU-09** | Baja Lógica de Inmuebles | Administrador | 4 | Medio | 2 | **P1 (Alta)** | HU-07 | **Cursada (Sprint 1)** | [#13](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/13) |
| **HU-10** | Alta y Vinculación de Contratos | Administrador | 5 | **Alto (Core)** | 8 | **P1 (Alta)** | HU-04, HU-07 | **Cursada (Sprint 1)** | [#15](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/15) |
| **HU-11** | Consulta de Contratos y Estados | Admin / Propietario | 5 | Medio | 3 | **P1 (Alta)** | HU-10 | **Cursada (Sprint 1)** | [#16](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/16) |
| **HU-12** | Rescisión o Finalización de Contratos | Administrador | 4 | Medio | 3 | **P2 (Media)**| HU-10 | **Cursada (Sprint 1)** | [#9](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/9) |
| **HU-13** | Emisión Masiva de Cuotas Mensuales | Administrador | 5 | **Alto (Core)** | 5 | **P1 (Alta)** | HU-10 | **Cursada (Sprint 2)** | [#6](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/6) |
| **HU-14** | Cálculo Automático de Recargo por Mora | Sistema / Admin | 5 | Medio | 5 | **P1 (Alta)** | HU-13 | **Cursada (Sprint 2)** | [#8](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/8) |
| **HU-15** | Estado de Cuenta del Inquilino | Inquilino | 5 | Medio | 3 | **P1 (Alta)** | HU-13, HU-14 | **Cursada (Sprint 2)** | [#7](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/7) |
| **HU-16** | Registro de Pago y Carga de Comprobante| Inquilino | 5 | **Alto (Core)** | 8 | **P1 (Alta)** | HU-15 | **Cursada (Sprint 2)** | [#5](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/5) |
| **HU-17** | Verificación y Aprobación de Pagos | Administrador | 5 | **Alto (Core)** | 5 | **P1 (Alta)** | HU-16 | **Cursada (Sprint 2)** | [#4](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/4) |
| **HU-18** | Historial y Comprobantes de Pagos | Inquilino | 4 | Bajo | 2 | **P2 (Media)**| HU-17 | **Cursada (Sprint 2)** | [#14](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/14) |
| **HU-28** | Página de Inicio Pública | Público (visitante) | — | Bajo | 3 | **P1 (Alta)** | HU-08 | **Cursada (Sprint 2)** | [#53](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/53) |
| **HU-29** | Detalle Público de un Inmueble | Público / Inquilino | — | Bajo | 3 | **P1 (Alta)** | HU-08 | **Cursada (Sprint 2)** | [#54](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/54) |
| **HU-30** | Solicitar el Alquiler de un Inmueble | Inquilino | — | Medio | 5 | **P1 (Alta)** | HU-29 | **Cursada (Sprint 2)** | [#55](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/55) |
| **HU-31** | Gestionar Solicitudes y Crear el Contrato | Admin / Empleado | — | Medio | 5 ¹ | **P1 (Alta)** | HU-30 | **Cursada (Sprint 2)** | [#56](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/56) |
| **HU-32** | Publicar un Inmueble Propio | Propietario | — | Medio | 5 | **P1 (Alta)** | HU-07, HU-08, HU-09 | **Cursada (Sprint 2)** | [#57](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/57) |
| **HU-33** | Aprobar o Rechazar Inmuebles Publicados | Admin / Empleado | — | Bajo | 3 | **P1 (Alta)** | HU-32 | **Cursada (Sprint 2)** | [#58](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/58) |
| **HU-34** | Consultar Mis Contratos | Inquilino | — | Bajo | 3 | **P2 (Media)**| HU-10, HU-11, HU-12 | **Cursada (Sprint 2)** | [#59](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/59) |
| **HU-19** | Liquidación Financiera con Comisión | Administrador | 5 | **Alto (Cálculo)**| 8 | **P2 (Media)**| HU-17 | **Final** | [#44](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/44) |
| **HU-20** | Registro de Transferencia a Propietarios| Administrador | 4 | Medio | 3 | **P2 (Media)**| HU-19 | **Final** | [#45](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/45) |
| **HU-21** | Consulta de Liquidaciones y Recibos | Propietario | 4 | Bajo | 3 | **P2 (Media)**| HU-20 | **Final** | [#46](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/46) |
| **HU-22** | Notificaciones de Pagos y Validaciones | Inquilino / Admin | 4 | Medio | 5 | **P3 (Baja)** | HU-17 | **Final** | [#47](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/47) |
| **HU-23** | Alertas de Vencimiento de Cuotas | Inquilino | 3 | Bajo | 3 | **P3 (Baja)** | HU-13 | **Final** | [#48](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/48) |
| **HU-24** | Alertas de Vencimiento de Contratos | Admin / Prop. | 3 | Bajo | 3 | **P3 (Baja)** | HU-10 | **Final** | [#49](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/49) |
| **HU-25** | Dashboard Ejecutivo de la Inmobiliaria | Administrador | 5 | **Alto (Métricas)**| 8 | **P2 (Media)**| HU-11, 14, 17, 19 | **Final** | [#50](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/50) |
| **HU-26** | Panel de Control del Propietario | Propietario | 4 | Medio | 3 | **P3 (Baja)** | HU-08, HU-21 | **Final** | [#51](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/51) |
| **HU-27** | Reportes de Recaudación y Morosidad | Administrador | 4 | Medio | 5 | **P3 (Baja)** | HU-25 | **Final** | [#52](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/52) |
| **HU-35** | Datos de Cobro del Propietario | Propietario / Admin | — | Bajo | 2 | **P2 (Media)**| HU-06, HU-20 | **Final** | [#60](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/60) |
| **HU-36** | Historial Completo y Reactivación de Usuarios | Administrador | — | Medio | 5 | **P1 (Alta)** | HU-04, HU-05 | **Final** | [#69](https://github.com/EihtSlowFlow/PS-TP_FINAL/issues/69) |

«—» en Valor PO: las historias de la ampliación no pasaron por esa valoración; su prioridad sale del issue.

¹ **HU-31:** el issue #56 y el tablero dicen 5 puntos; el archivo de la historia, 3. Queda por definir en el equipo (#61, «Por definir», punto 2). Si vale 3, la cursada suma 98 y el backlog 146.

---

### 📦 Resumen de Esfuerzo (Story Points)
* **Alcance Cursada (Regularización):** 100 Story Points (26 Historias de Usuario).
  * **Sprint 1:** 45 SP (HU-01 a HU-12 y HU-03b).
  * **Sprint 2:** 55 SP (HU-13 a HU-18, 28 SP, más la ampliación HU-28 a HU-34, 27 SP).
* **Alcance Examen Final:** 48 Story Points (11 Historias de Usuario: HU-19 a HU-27, HU-35 y HU-36 - Liquidaciones, Notificaciones, Dashboards, Reportes, Datos de cobro e Historial y reactivación de usuarios).
* **Esfuerzo Total del Backlog:** 148 Story Points (37 Historias de Usuario).

### 🔗 Relación con la estimación del Análisis de Requerimientos

La estimación vigente para presupuesto, facturación y cronograma es la del [Análisis de Requerimientos](../ANALISIS_DE_REQUERIMIENTOS.md) (sección 8): **42 SP, 83,33 HH y $ 1.500.000 ARS** (Fase 1: 33 SP; Fase 2: 9 SP). Los puntos de este backlog son una estimación de equipo más fina, por historia: sirven para ordenar el trabajo y repartirlo (tablero de GitHub), y **no se suman ni se convierten a horas** con los del análisis. La tabla muestra qué historias componen cada módulo del presupuesto:

| Módulo del análisis (sección 8) | SP análisis | Historias | SP backlog |
| :--- | :---: | :--- | :---: |
| Seguridad y login (objetivos 1 y 3; esfuerzo agrupado en Sprint 1) | — | HU-01, HU-03, HU-03b | 9 |
| Gestión de Personas / Usuarios (Admin) | 3 | HU-04, HU-05 | 7 |
| Registro y Perfil (Propietario 3 SP + Inquilino 2 SP) | 5 | HU-02, HU-06 | 5 |
| Gestión de Inmuebles y Catálogo (Admin) | 5 | HU-07, HU-08, HU-09 | 10 |
| Consulta de Inmuebles y Contratos (Propietario) | 2 | Incluida en HU-08 y HU-11 | — |
| Gestión de Contratos de Alquiler (Admin) | 5 | HU-10, HU-11, HU-12 | 14 |
| Cobro y Emisión de Cuotas / Moras (Admin) | 3 | HU-13, HU-14 | 10 |
| Estado de Cuenta y Detalle de Cuotas (Inquilino) | 5 | HU-15 | 3 |
| Registro de Pagos y Carga de Comprobante (Inquilino) | 5 | HU-16, HU-17, HU-18 | 15 |
| **Fase 1 - Cursada (estimación original)** | **33** | HU-01 a HU-18 y HU-03b | **73** |
| Liquidación Financiera a Propietarios | 2 | HU-19, HU-20 | 11 |
| Dashboard y Panel de Control Directivo | 5 | HU-25, HU-26, HU-27 | 16 |
| Consulta y Recibos de Liquidación (Propietario) | 2 | HU-21 | 3 |
| Notificaciones automáticas (detalle de la Fase 2; esfuerzo agrupado en sus 9 SP) | — | HU-22, HU-23, HU-24 | 11 |
| **Fase 2 - Examen Final (estimación original)** | **9** | HU-19 a HU-27 | **41** |

**Ampliación del 17/11.** La sección 8 del análisis todavía no tiene filas para estas historias: sus SP del análisis dependen de cómo entre la ampliación en el presupuesto (#61, «Por definir», punto 1). Mientras tanto, figuran solo con sus puntos de backlog:

| Funcionalidad nueva | SP análisis | Historias | SP backlog |
| :--- | :---: | :--- | :---: |
| Portal público (inicio y detalle de un inmueble) | Por definir | HU-28, HU-29 | 6 |
| Solicitud de alquiler y creación del contrato | Por definir | HU-30, HU-31 | 10 ¹ |
| Publicación de inmuebles por el propietario y aprobación | Por definir | HU-32, HU-33 | 8 |
| Contratos del inquilino | Por definir | HU-34 | 3 |
| **Ampliación de la cursada (Sprint 2)** | **Por definir** | HU-28 a HU-34 | **27** |
| Datos de cobro del propietario (Fase 2) | Por definir | HU-35 | 2 |
| Historial completo y reactivación de usuarios (Fase 2) | Por definir | HU-36 | 5 |

Con la ampliación, la cursada suma 73 + 27 = **100** SP de backlog y el final 41 + 2 + 5 = **48**.

---

### 📑 Documentos de Detalle por Historia
* **Seguridad y autenticación:** [HU-01](HU-01_iniciar_sesion_control_acceso.md) · [HU-02](HU-02_registro_clientes_externos.md) · [HU-03](HU-03_cierre_sesion.md) · [HU-03b](HU-03b_restablecer_contrasena.md)
* **Usuarios:** [HU-04](HU-04_gestion_usuarios.md) · [HU-05](HU-05_baja_logica_usuario.md) · [HU-06](HU-06_gestion_perfil_propio.md) · [HU-36](HU-36_historial_reactivacion_usuarios.md)
* **Inmuebles:** [HU-07](HU-07_alta_edicion_inmueble.md) · [HU-08](HU-08_catalogo_filtros_inmuebles.md) · [HU-09](HU-09_baja_logica_inmueble.md)
* **Contratos:** [HU-10](HU-10_alta_contrato_alquiler.md) · [HU-11](HU-11_consulta_contratos.md) · [HU-12](HU-12_rescision_finalizacion_contrato.md)
* **Cuotas y mora:** [HU-13](HU-13_emision_masiva_cuotas.md) · [HU-14](HU-14_calculo_recargo_mora.md) · [HU-15](HU-15_estado_cuenta_inquilino.md)
* **Pagos:** [HU-16](HU-16_registro_pago_comprobante.md) · [HU-17](HU-17_verificacion_aprobacion_pagos.md) · [HU-18](HU-18_historial_pagos_comprobantes.md)
* **Portal público:** [HU-28](HU-28_pagina_inicio_publica.md) · [HU-29](HU-29_detalle_publico_inmueble.md)
* **Solicitudes de alquiler:** [HU-30](HU-30_solicitar_alquiler_inquilino.md) · [HU-31](HU-31_gestionar_solicitudes_contrato.md)
* **Publicación de inmuebles por el propietario:** [HU-32](HU-32_publicar_inmueble_propietario.md) · [HU-33](HU-33_aprobar_rechazar_inmuebles.md)
* **Contratos del inquilino:** [HU-34](HU-34_consultar_contratos_inquilino.md)
* **Liquidaciones:** [HU-19](HU-19_calculo_liquidacion_propietarios.md) · [HU-20](HU-20_registro_transferencia_propietario.md) · [HU-21](HU-21_consulta_liquidaciones_propietario.md) · [HU-35](HU-35_datos_cobro_propietario.md)
* **Notificaciones:** [HU-22](HU-22_notificaciones_pagos.md) · [HU-23](HU-23_alertas_vencimiento_cuotas.md) · [HU-24](HU-24_alertas_vencimiento_contratos.md)
* **Dashboard y reportes:** [HU-25](HU-25_dashboard_ejecutivo.md) · [HU-26](HU-26_panel_resumen_propietario.md) · [HU-27](HU-27_reportes_recaudacion_morosidad.md)
