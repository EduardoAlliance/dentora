# Despliegue del SaaS dental en Dokploy

26 de noviembre de 2026

**Configuración recomendada para empezar.** Un proyecto de Dokploy para el SaaS, con una aplicación Next.js, una aplicación Laravel y una instancia MySQL privada. Cada consultorio se da de alta en la central y recibe su dominio, usuarios y base de datos. Todos usan el mismo despliegue. Un dominio propio del cliente puede apuntar al mismo frontend cuando la aplicación admita dominios personalizados.

## Qué admite el código hoy

| Escenario | Estado actual |
| --- | --- |
| `sonrisa.dominio-del-saas.com` y `dentalnorte.dominio-del-saas.com` | Compatible con el modelo actual. Registrar cada dominio en la central y configurar un sufijo común en Laravel y Next.js. |
| `consultorio1.com` y `consultorio2.com` | Viable con una sola instancia de Next.js. Hoy el proxy de Next.js exige un sufijo común, el alta de Laravel restringe el dominio a ese sufijo y la API interna reconstruye el dominio a partir del slug. Agregar DNS y HTTPS en Dokploy por sí solo deja pendiente la resolución dentro de la app. |
| Un Next.js por consultorio | Técnicamente viable con configuración adicional. Útil como excepción para un cliente que contrate infraestructura o despliegue dedicado. Para el producto compartido multiplica publicaciones, configuración y soporte. |
| Next.js en un VPS y API/MySQL en otro | Viable. El servidor de Next.js sigue hablando con Laravel por una conexión privada o HTTPS restringido. La base solo se conecta desde los servicios autorizados. El navegador del paciente sigue usando el mismo host que cargó. |

Referencias locales. [Resolución de dominio en Next.js](apps/web/src/lib/env.ts), [middleware tenant de Laravel](apps/api/app/Http/Middleware/InitializeTenancy.php), [validación de alta de consultorio](apps/api/app/Http/Requests/SuperAdmin/StoreTenantRequest.php).

## Proyecto y servicios en Dokploy

```mermaid
flowchart LR
    U["Usuarios de todos los consultorios"] --> E["Traefik · DNS y HTTPS por dominio"]
    S["Superadmin"] --> E
    E -->|"dominios de consultorios"| W["Next.js compartido"]
    E -->|"central.dominio-del-saas.com"| A["Laravel · Central y API"]
    W -->|"red privada + credencial de servicio"| A
    A --> D["MySQL privado"]
    J["Worker y scheduler Laravel"] --> D
    D --> C["Base central"]
    D --> T["Una base por tenant"]
```

| Servicio en el mismo proyecto | Función |
| --- | --- |
| `web` | Compilar `apps/web` y servir Next.js con su runtime de Node. Los dominios de consultorio apuntan aquí. La aplicación usa rutas de servidor para autenticación y proxy de API. |
| `api` | Compilar `apps/api` con PHP, Composer y los assets de Inertia. Sirve el panel central y la API interna. Publicar solo los hosts y rutas que correspondan. |
| `mysql` | Instancia privada con volumen persistente. Aloja la central y las bases separadas de los tenants. Evitar publicar MySQL en Internet. |
| `worker` y `scheduler` | Usar la misma imagen de Laravel y su configuración. Ejecutar el worker de cola y una sola ejecución programada de tareas. Los servicios deben poder reiniciarse o actualizarse junto con la API. |
| Tiempo real e integraciones | Añadir Reverb, proveedores de mensajes o Redis según las funciones efectivamente activadas. |

Puedes usar un proyecto con entornos **Producción** y **Pruebas** y servicios separados por entorno. Si más adelante mueves MySQL o Laravel a otro servidor, el dominio de las clínicas puede seguir apuntando al mismo Next.js. Dokploy organiza proyectos, entornos y servicios de forma independiente del aislamiento de clínicas que implementa Laravel. [Proyectos, entornos y servicios en Dokploy](https://docs.dokploy.com/docs/core/multi-tenancy)

## Primera versión con subdominios

1. **Elegir el dominio del SaaS.** Por ejemplo, usar `central.dominio-del-saas.com` para el superadmin y `nueva-clinica.dominio-del-saas.com` para el consultorio. Dar de alta el host interno de Laravel como un nombre separado, accesible desde Next.js. Mantener privada la comunicación si ambos están en la misma red.
2. **Desplegar los servicios.** Configurar contextos de compilación en `apps/web` y `apps/api`. Verificar que cada imagen incluye sus dependencias, el servidor correcto y sus assets. En Laravel, preparar la configuración y migraciones centrales y tenant. Guardar `APP_KEY`, credenciales de base y secretos como variables privadas. [Aplicaciones y Compose en Dokploy](https://docs.dokploy.com/docs/core/docker-compose)
3. **Configurar hosts y certificados.** Para las primeras clínicas, agregar cada host a la misma aplicación Next.js en **Domains** y activar HTTPS. Para automatizar subdominios de una zona controlada, configurar DNS wildcard y una regla Traefik para esos hosts. Verificar el certificado wildcard con DNS-01 y el alcance del host principal por separado. Aunque Traefik acepte un wildcard, Laravel debe validar que el host pertenezca a una clínica registrada. [Dominios en Dokploy](https://docs.dokploy.com/docs/core/domains), [ACME y wildcard en Traefik](https://doc.traefik.io/traefik/https/acme/)
4. **Alinear variables.** `TENANT_DOMAIN_SUFFIX` y `NEXT_PUBLIC_TENANT_DOMAIN_SUFFIX` corresponden al mismo dominio. `TENANT_CENTRAL_DOMAIN` y `NEXT_PUBLIC_CENTRAL_DOMAIN` señalan la central. El hostname de `NEXT_PUBLIC_API_URL` debe coincidir con `TENANT_INTERNAL_API_HOST` en Laravel y ser alcanzable desde Next.js. Configurar el mismo `TENANT_INTERNAL_API_SECRET` en los dos servidores, como variable privada. Mantener el host original al encaminar rutas públicas tenant de Laravel como la confirmación de cita. En el ingreso, aceptar solo los hosts esperados y descartar encabezados de selección provenientes del público.
5. **Verificar con dos clínicas ficticias.** Hacer login, comprobar que cada host carga sus datos, probar confirmación y recuperación de acceso, revisar colas y scheduler y verificar que un token de una clínica se rechaza en la otra. Programar copias externas y ensayar una restauración de la central y de un tenant. Verificar que la política de backups incluye cada base nueva, puesto que la configuración de Dokploy puede seleccionar una base por nombre. [Copias de base en Dokploy](https://docs.dokploy.com/docs/core/databases/backups)

Si API y MySQL viven en otro VPS, usar red privada, VPN o HTTPS con acceso restringido para la conexión de Next.js a Laravel. Colocar API, workers y MySQL en la misma red privada del backend reduce la cantidad de servicios expuestos. Un segundo VPS separa cargas, por sí solo no proporciona alta disponibilidad. Para comenzar en un solo VPS, medir CPU, RAM, disco, tiempos de consultas y colas antes de decidir qué mover.

## Cómo vender y dar de alta un consultorio

1. **Vender una suscripción por consultorio.** La activación asigna acceso al mismo SaaS, base propia, usuarios y funciones según su plan. Puedes incluir subdominio en el plan base y ofrecer conexión de un dominio del cliente como opción comercial cuando esté lista.
2. **Crear el tenant en el superadmin.** Capturar el nombre, plan, dominio y administrador inicial. Confirmar que quedó lista la base con sus migraciones, roles y datos iniciales. El alta recuperable ante fallos se sigue en T13. [Backlog técnico, T13](BACKLOG_IMPLEMENTACION_CODEX.md)
3. **Habilitar acceso.** Agregar DNS y HTTPS si todavía es manual. Entregar la URL y las instrucciones de acceso al administrador. Confirmar la zona horaria, el consultorio y su primera cita con datos de prueba.
4. **Operar en una sola plataforma.** Actualizar el código una vez y ejecutar las migraciones correspondientes para la central y los tenants. Administrar suscripciones, adeudos y suspensiones desde la central según las reglas vigentes.
5. **Al cancelar.** Definir exportación, desactivación y cuándo retirar el host. Mantener las copias y restauraciones de acuerdo con la política de retención que establezcas para el servicio.

## Tareas para habilitar dominios propios

1. **Administrar aliases en Laravel.** Reusar la tabla central `domains` y añadir datos de verificación si hacen falta. Un tenant puede conservar el subdominio inicial y asociar `consultorio1.com` o `agenda.consultorio1.com`. Guardar host normalizado, único, estado de verificación y dominio canónico. Mantener el ID de tenant y su base cuando cambia la marca o el dominio.
2. **Verificar propiedad.** Desde el superadmin generar un desafío TXT y activar el dominio solo cuando se valide. En un subdominio, dar instrucciones para un CNAME hacia un destino bajo control del SaaS. En el dominio raíz, usar A/AAAA o ALIAS/ANAME si el proveedor lo ofrece y coincide con la arquitectura. Si ya existe una web en el dominio raíz, usar `agenda.consultorio1.com` permite conservarla. Gestionar `www` como alias explícito o redirigirlo al host canónico, con reglas compatibles con la reserva actual de hosts.
3. **Resolver el host completo.** Hacer que Next.js, en servidor, consulte un resolver interno autenticado por host normalizado o envíe el host original a Laravel por el canal interno de confianza. Laravel resuelve la coincidencia exacta en `domains` y acepta únicamente aliases activos y verificados. El frontend debe reutilizar el mismo resultado en login, proxy, layout y logout, y rechazar hosts desconocidos. Revisar cambios de dominio e invalidación de caché.
4. **Agregar DNS y HTTPS al mismo Next.js.** En Dokploy agregar el host personalizado a la aplicación compartida y emitir su certificado. Puedes empezar con altas manuales para medir cuántos dominios llegan antes de automatizar. Un certificado wildcard del SaaS cubre su propia zona, de modo que los dominios de terceros necesitan cobertura TLS propia. [Dominios y HTTPS en Dokploy](https://docs.dokploy.com/docs/core/domains), [Certificados Traefik](https://doc.traefik.io/traefik/reference/install-configuration/tls/certificate-resolvers/acme/)
5. **Usar dominio canónico en enlaces.** Actualizar recuperación de contraseña, confirmaciones, redirects de cobro e integraciones OAuth de cada clínica. Conservar las cookies de sesión ligadas al host. Si el cliente cambia de subdominio a dominio propio, inicia sesión en el nuevo host.
6. **Criterio de aceptación.** Crear dos clínicas con dominios distintos usando los mismos servicios. Probar HTTPS, login, sesión, enlaces y separación de datos en ambas. Verificar que un alias pendiente o retirado queda rechazado y que cambiar el dominio canónico no crea una nueva base.

La ruta más corta para vender es lanzar primero con subdominios. Los dominios propios se agregan como capacidad del mismo producto y se pueden habilitar por consultorio cuando el flujo anterior esté probado.
