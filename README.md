# InmoGestión 2026

**Proyecto final** de Proyecto de Software (UNRN) – gestión integral de inmuebles, usuarios y contratos de alquiler.

## Tecnologías
- **Backend:** PHP ^8.2 con **CodeIgniter 4** (MVC). 
- **Base de datos:** MySQL (driver MySQLi). 
- **Frontend:** HTML5, CSS3 (responsive) y JavaScript ES6 vanilla.
- **Infraestructura:** LAMP/WAMP (Apache, PHP, MySQL) en entorno local.

## Dependencias de PHP (Composer)

El framework está versionado en `system/`, así que la aplicación arranca sin `vendor/`. La descarga de los reportes en PDF (HU-27) usa la librería `dompdf/dompdf`, que se instala con [Composer](https://getcomposer.org/):

- Para usar la aplicación: `composer install --no-dev`
- Para correr también las pruebas: `composer install`

Si el comprimido de entrega ya trae la carpeta `vendor/`, este paso no hace falta. Sin `dompdf`, el botón «Descargar PDF» vuelve al reporte con un aviso; «Imprimir» y la exportación a CSV siguen funcionando.

## Puesta en marcha de la base de datos

Requiere MySQL 8.0.16 o superior, o MariaDB (probado en MySQL 8.4 y MariaDB 11.4), con una cuenta que pueda crear bases de datos. Los comandos se ejecutan en la raíz del proyecto.

1. Copiar `.env.example` a `.env` y completar el usuario y la clave de la base (`database.default.*`) y los datos de los seeders (`seed.adminEmail`, `seed.adminPassword`, `seed.demoPassword`). El `.env` no se versiona.
2. Crear la base: `php spark db:create inmogestion2026`
3. Crear las tablas: `php spark migrate`
4. Cargar los roles y el administrador inicial: `php spark db:seed DatabaseSeeder`
5. Opcional, datos de prueba para desarrollo: `php spark db:seed DemoSeeder`

Otros comandos útiles:

- Revertir todo: `php spark migrate:rollback`
- Rehacer todo desde cero: `php spark migrate:refresh` y después los seeders de los pasos 4 y 5
- Ver el estado: `php spark migrate:status`

En Windows con WAMP, `php` suele no estar en el PATH. Se puede usar la ruta completa del PHP de WAMP, por ejemplo `C:\wamp64\bin\php\php8.2.29\php.exe spark migrate`, o agregarla al PATH.

Las pruebas de integridad (`composer test`) usan una base vacía y descartable distinta de la de desarrollo, definida en `database.tests.*`. Requieren `composer install` para instalar PHPUnit. Sin Composer sirve el PHPUnit 11 suelto (`phpunit-11.phar`, de https://phar.phpunit.de/phpunit-11.phar): `php phpunit-11.phar --no-coverage`. La base de pruebas se crea con `php spark db:create inmogestion2026_test`.

El diagrama, el modelo relacional, las decisiones, el esquema en SQL y los datos de prueba para MySQL Workbench están en [`.docs/base_de_datos/`](.docs/base_de_datos/MODELO_DE_DATOS.md).

### Instalación solo con los scripts (sin `php spark migrate`)

Es el camino del comprimido de entrega: la base se crea con dos archivos SQL, sin migraciones ni seeders. Sirve MySQL Workbench o el cliente `mysql`.

1. Copiar `.env.example` a `.env` y completar `database.default.*` con el usuario y la clave de MySQL. La aplicación lo necesita para conectarse.
2. Crear la base y las tablas con [`.docs/base_de_datos/inmogestion_schema.sql`](.docs/base_de_datos/inmogestion_schema.sql). Crea la base `inmogestion2026`, sus 14 tablas y la tabla `migrations` de CodeIgniter, ya completa: si después alguien corre `php spark migrate`, solo se ejecutan las migraciones nuevas.
   - Workbench: `File > Open SQL Script...`, elegir el archivo y ejecutarlo (rayo).
   - Consola (cmd): `mysql -u root -p < .docs\base_de_datos\inmogestion_schema.sql`
3. Elegir la clave de los usuarios de demostración y obtener su hash: `php -r "echo password_hash('ClaveDemo2026!', PASSWORD_BCRYPT), PHP_EOL;"`
4. Cargar los datos de demostración de [`app/Database/Seeds/demo_data.sql`](app/Database/Seeds/demo_data.sql), con el hash del paso 3 definido antes:
   - Workbench: seleccionar el esquema `inmogestion2026` (doble clic), abrir el archivo, agregar al principio `SET @demo_password_hash = '<hash del paso 3>';` y ejecutarlo.
   - Consola (cmd): `mysql -u root -p inmogestion2026 -e "SET @demo_password_hash = '<hash del paso 3>'; SOURCE app/Database/Seeds/demo_data.sql;"`
5. Si el comprimido no trae `vendor/`, instalar las dependencias de PHP: `composer install --no-dev` (ver «Dependencias de PHP»).
6. Iniciar sesión con cualquier cuenta de demostración (por ejemplo `admin.demo@example.com` o `owner1.demo@example.com`) y la clave del paso 3. Las cuentas por rol están en la [sección 8 del modelo de datos](.docs/base_de_datos/MODELO_DE_DATOS.md#8-datos-de-prueba).

Sin el paso 3, los usuarios de demostración quedan con una clave inutilizable y nadie puede ingresar. Ejecutar el esquema otra vez no cambia nada. Cargar los datos dos veces falla por las claves únicas: para recargarlos, el encabezado de `demo_data.sql` trae las sentencias de limpieza, que borran todos los datos de la base.

## Alcance y módulos principales
- Seguridad y autenticación (BCRYPT, filtros de sesión/rol). 
- ABMC de usuarios, inmuebles, contratos y pagos. 
- Generación automática de cuotas y recargos por mora. 
- Portal de inquilinos con carga de comprobantes. 
- Dashboard administrativo y reportes KPI. 
- Soporte y garantía post‑entrega (60 días).

## Cronograma resumido
- **Sprint 1 (Semana 1):** Seguridad, usuarios, inmuebles y contratos. 
- **Sprint 2 (Semana 2):** Cuotas, moras, portal de inquilinos, validación de pagos y demo cursada. 
- **Fase 2 (Examen final):** Liquidaciones, notificaciones y dashboard directivo. 
- **Fase 3 (Post‑entrega):** Mesa de ayuda, capacitación y mantenimiento.

## Presupuesto y tarifa
- **Carga horaria total estimada:** **83,33 HH** (Horas-Hombre / 42 SP):
  - **Fase 1 (Cursada regularizada):** 50,0 HH
  - **Fase 2 (Examen final):** 11,0 HH
  - **Fase 3 (Servicios post-entrega):** 22,33 HH
- **Tarifa profesional:** **$ 18.000 ARS / hora** (según el [análisis de requerimientos](.docs/ANALISIS_DE_REQUERIMIENTOS.md)). 
- **Presupuesto total límite:** **$ 1.500.000 ARS**.
- El desglose de horas y conceptos está detallado en el análisis de requerimientos (sujeto a cambios por el cliente). Los puntos del backlog de historias de usuario son otra escala; ver [`.docs/historias_de_usuario/README.md`](.docs/historias_de_usuario/README.md).

## Servicios post‑entrega
- Mesa de ayuda y resolución de incidencias (10 HH). 
- Capacitación y entrega de manual operativo (5 HH). 
- Mantenimiento preventivo y optimización LAMP (4 HH). 
- Back‑up diario de MySQL y políticas de resguardo (3,33 HH).

## Documentación
- [Análisis de requerimientos, estimación y presupuesto](.docs/ANALISIS_DE_REQUERIMIENTOS.md) 
- [Organización del proyecto](.docs/ORGANIZACION_DEL_PROYECTO.md) 
- [Historias de usuario](.docs/historias_de_usuario/)
- [Modelo de datos y base de datos](.docs/base_de_datos/MODELO_DE_DATOS.md)
- [Identidad visual «madera y melamina»](.docs/prototipos_pantallas/DESIGN.md) y su [guía de estilos](.docs/prototipos_pantallas/guia_de_estilos.html) (los colores y las fuentes viven una sola vez en `public/css/tokens.css`)
- [Presupuesto y planificación](.docs/PRESUPUESTO_Y_PLANIFICACION.md)
- [Informes de avance y traspaso (handoffs)](.docs/exec-plans/), incluido el [review de HU-01, HU-04 y HU-05](.docs/exec-plans/REVIEW-HU-01-04-05_handoff.md)
- [Notas de las reuniones del equipo](.docs/documentacion/)
