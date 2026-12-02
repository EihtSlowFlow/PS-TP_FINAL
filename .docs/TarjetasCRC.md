### 1. Módulo de Usuarios y Seguridad

#### Tarjeta CRC: `Usuario`

| **Usuario**                                                                                             |                   |
| ------------------------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                                   | **Colaboradores** |
| • Representar la entidad genérica de persona en el sistema (Nombre, DNI, Email, Teléfono, Rol, Estado). Los roles son Administrador, Empleado, Propietario e Inquilino. | • `AuthService`   |
| • Autenticarse mediante verificación de clave BCRYPT.                                                   |                   |
| • Actualizar sus datos de perfil y contraseña.                                                          |                   |
| • Aplicar baja lógica (_Soft Delete_).                                                                  |                   |

#### Tarjeta CRC: `AuthService`

| **AuthService**                                                                           |                   |
| ----------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                     | **Colaboradores** |
| • Gestionar el inicio, mantenimiento y cierre de sesión.                                  | • `Usuario`       |
| • Interceptar peticiones para validar autenticación y roles (`AuthFilter`, `RoleFilter`). |                   |
| • Gestionar el flujo de recuperación y restablecimiento de contraseña mediante tokens.    |                   |

---

### 2. Módulo de Propiedades y Contratos

#### Tarjeta CRC: `Inmueble`

| **Inmueble**                                                                              |                           |
| ----------------------------------------------------------------------------------------- | ------------------------- |
| **Responsabilidades**                                                                     | **Colaboradores**         |
| • Guardar características del inmueble (Dirección, Tipo, Ambientes, Precio base, Estado). | • `Usuario` (Propietario) |
| • Validar disponibilidad para nuevos contratos.                                           | • `Contrato`              |
| • Cambiar de estado (`Disponible`, `Alquilado`, `En Mantenimiento`).                      |                           |
| • Restringir su eliminación si posee contrato vigente.                                    |                           |

#### Tarjeta CRC: `Contrato`

| **Contrato**                                                                                                  |                                       |
| ------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| **Responsabilidades**                                                                                         | **Colaboradores**                     |
| • Vincular un inmueble con un inquilino y fijar condiciones de locación (Monto, Comisión, Mora, Vencimiento). | • `Inmueble`                          |
| • Controlar el estado del acuerdo (`Vigente`, `Finalizado`, `Rescindido`).                                    | • `Usuario` (Inquilino y Propietario) |
| • Desencadenar el cambio de estado del inmueble asociado.                                                     |                                       |

---

### 2b. Ampliación del 17/11: portal público, publicación de inmuebles y solicitudes de alquiler

#### Tarjeta CRC: `PortalPublico`

| **PortalPublico** (HU-28, HU-29)                                                                                         |                           |
| ------------------------------------------------------------------------------------------------------------------------ | ------------------------- |
| **Responsabilidades**                                                                                                    | **Colaboradores**         |
| • Mostrar la página de inicio y el catálogo a visitantes sin cuenta.                                                     | • `Inmueble`              |
| • Mostrar el detalle público de un inmueble con sus fotos, sin datos del propietario ni del contrato.                    | • `FotoInmueble`          |
| • Exponer solo inmuebles activos y aprobados (`approval_status = 'approved'`); un inmueble pendiente o rechazado no existe para el público. | • `SolicitudAlquiler` |
| • Llevar al visitante a registrarse o iniciar sesión, y al inquilino a solicitar el alquiler.                            |                           |

#### Tarjeta CRC: `FotoInmueble`

| **FotoInmueble**                                                                          |                   |
| ----------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                     | **Colaboradores** |
| • Guardar las fotos de un inmueble con su orden y la portada.                             | • `Inmueble`      |
| • Servir una foto solo si el inmueble es público o si quien la pide puede ver el inmueble. | • `PortalPublico` |

#### Tarjeta CRC: `RevisionInmueble`

| **RevisionInmueble** (HU-32, HU-33)                                                                                     |                           |
| ----------------------------------------------------------------------------------------------------------------------- | ------------------------- |
| **Responsabilidades**                                                                                                   | **Colaboradores**         |
| • Recibir el inmueble que publica un propietario en estado de revisión `Pendiente` (quién lo cargó queda en `submitted_by`). | • `Inmueble`          |
| • Permitir que la administración lo apruebe o lo rechace; el rechazo exige un motivo, que ve el propietario.            | • `Usuario` (Propietario y Administrador / Empleado) |
| • Mantener la revisión independiente del estado comercial (`Disponible`, `Alquilado`) y de la baja lógica.              |                           |
| • Volver a `Pendiente` cuando el propietario corrige un inmueble rechazado.                                             |                           |

#### Tarjeta CRC: `SolicitudAlquiler`

| **SolicitudAlquiler** (HU-30, HU-31)                                                                                    |                                       |
| ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| **Responsabilidades**                                                                                                   | **Colaboradores**                     |
| • Registrar el pedido de un inquilino sobre un inmueble disponible y aprobado: fecha de inicio y meses deseados, y un mensaje opcional. | • `Usuario` (Inquilino) |
| • Admitir una sola solicitud `Pendiente` por inquilino e inmueble; pedirla no reserva el inmueble.                      | • `Inmueble`                          |
| • Gestionar su estado (`Pendiente`, `Aprobada`, `Rechazada` con motivo, `Cancelada` por el inquilino).                  | • `Contrato`                          |
| • Precargar el alta del contrato desde la solicitud; al crearse el contrato, la solicitud queda `Aprobada`.             |                                       |

---

### 3. Módulo Financiero: Cuotas y Moras

#### Tarjeta CRC: `Cuota`

| **Cuota**                                                                                                                    |                    |
| ---------------------------------------------------------------------------------------------------------------------------- | ------------------ |
| **Responsabilidades**                                                                                                        | **Colaboradores**  |
| • Almacenar período, fechas de vencimiento, monto base, recargos y estado (`Pendiente`, `Vencida`, `En Revisión`, `Pagada`). | • `Contrato`       |
| • Calcular automáticamente recargos por mora en función de los días transcurridos.                                           | • `CalculadorMora` |

#### Tarjeta CRC: `CalculadorMora`

| **CalculadorMora**                                                                      |                   |
| --------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                   | **Colaboradores** |
| • Calcular días de atraso (`DATEDIFF`) entre la fecha actual y la fecha de vencimiento. | • `Cuota`         |
| • Aplicar el porcentaje diario pactado en el contrato sobre el monto base.              | • `Contrato`      |

#### Tarjeta CRC: `GestorEmisionCuotas`

| **GestorEmisionCuotas**                                            |                   |
| ------------------------------------------------------------------ | ----------------- |
| **Responsabilidades**                                              | **Colaboradores** |
| • Consultar los contratos vigentes para un período determinado.    | • `Contrato`      |
| • Generar masivamente los registros de cuotas evitando duplicados. | • `Cuota`         |

---

### 4. Módulo de Pagos y Validaciones

#### Tarjeta CRC: `Pago`

| **Pago**                                                                                       |                   |
| ---------------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                          | **Colaboradores** |
| • Registrar los datos del pago (Monto transferido, Fecha, Medio de pago, Referencia bancaria). | • `Cuota`         |
| • Almacenar el estado del pago (`Pendiente de Validación`, `Aprobado`, `Rechazado`).           | • `Comprobante`   |
| • Mantener el motivo de rechazo en caso de no ser aprobado.                                    |                   |

#### Tarjeta CRC: `Comprobante`

| **Comprobante**                                                                          |                   |
| ---------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                    | **Colaboradores** |
| • Validar extensión (PDF, JPG, PNG) y peso (máx. 5MB) del archivo digital.               | • `Pago`          |
| • Almacenar el archivo físico de forma segura en `writable/uploads/comprobantes/` con hash aleatorio.|                   |
| • Servir la descarga del archivo mediante controladores protegidos.                      |                   |

---

### 5. Módulo de Liquidaciones

#### Tarjeta CRC: `Liquidacion`

| **Liquidacion**                                                                                     |                           |
| --------------------------------------------------------------------------------------------------- | ------------------------- |
| **Responsabilidades**                                                                               | **Colaboradores**         |
| • Calcular el monto bruto, la comisión de la inmobiliaria y el neto a transferir.                   | • `Cuota`                 |
| • Gestionar el estado de la rendición al propietario (`Pendiente de Transferencia`, `Transferido`). | • `Contrato`              |
| • Registrar los datos de la transferencia bancaria realizada al propietario.                        | • `Usuario` (Propietario) |
| • Emitir el recibo imprimible de una liquidación transferida, solo para su propietario.             | • `CuentaCobro`           |

#### Tarjeta CRC: `CuentaCobro`

| **CuentaCobro** (HU-35)                                                                                   |                           |
| --------------------------------------------------------------------------------------------------------- | ------------------------- |
| **Responsabilidades**                                                                                     | **Colaboradores**         |
| • Guardar una sola cuenta por propietario: banco, titular, CBU (22 dígitos) y alias opcional (6 a 20 caracteres). | • `Usuario` (Propietario) |
| • Exigir la contraseña actual del propietario para cargarla o cambiarla.                                  | • `AuthService`           |
| • Mostrarse completa solo al propietario y al administrador; en listados, el CBU va enmascarado.          | • `Liquidacion`           |
| • Avisar al administrador, en una liquidación pendiente, si el propietario no la cargó (sin bloquear la transferencia). |                |

---

### 6. Módulo de Notificaciones y Reportes

#### Tarjeta CRC: `ServicioNotificaciones`

| **ServicioNotificaciones**                                                             |                   |
| -------------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                                  | **Colaboradores** |
| • Generar y mostrar alertas de recepción y resolución de pagos.                        | • `Pago`          |
| • Emitir avisos preventivos de vencimiento de cuotas a inquilinos.                     | • `Cuota`         |
| • Alertar a administradores y propietarios sobre vencimientos inminentes de contratos. | • `Contrato`      |
| • Registrar cada alerta una sola vez como notificación, con estado leída / no leída.   |                   |

#### Tarjeta CRC: `DashboardReportes`

| **DashboardReportes**                                                           |                   |
| ------------------------------------------------------------------------------- | ----------------- |
| **Responsabilidades**                                                           | **Colaboradores** |
| • Consolidar métricas de ocupación, recaudación, morosidad y saldos a liquidar. | • `Inmueble`      |
| • Generar resúmenes patrimoniales para el portal del propietario.               | • `Cuota`         |
| • Exportar informes de morosos y balances para auditoría contable.              | • `Liquidacion`   |
