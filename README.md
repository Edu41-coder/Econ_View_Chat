# Econ View

Aplicación PHP 8.2/Python para investigación con datos económicos, orientada
inicialmente a Bolivia.

## Configuración local

1. Cree la base de datos `econ_view` y ejecute
   `database/migrations/001_initial_schema.sql` y después
   `002_folders.sql`, `003_folder_permission.sql`, `004_admin_datasets.sql`,
   `005_admin_cleaning.sql`, `006_admin_sharing.sql`, `007_search.sql`,
   `008_chat.sql`, `009_chat_datasets.sql`, `010_documents.sql` y
   `011_chat_documents.sql`.
2. Copie `.env.example` como `.env`.
3. Genere una `APP_KEY` aleatoria y configure `DB_*` sin publicar secretos.
4. Instale las librerías (chat y Markdown) con Composer: `composer install --no-dev`.
   Después escriba la clave de la API de Claude en `ANTHROPIC_API_KEY` del
   `.env`. Sin clave, la app funciona pero el chat avisa de que no está
   configurado.
5. Configure Apache para que `public/` sea el directorio público. Para XAMPP con
   instalación en `htdocs`, use `http://localhost/Econ_View/public`.

El directorio `storage/` debe permanecer fuera del acceso público. `public/`
contiene el único front controller y los recursos estáticos públicos.

## Interfaz

La interfaz utiliza Bootstrap 5.3.3 y Bootstrap Icons 1.11.3 con recursos
locales, conservando los colores propios de la aplicación. La cuadrícula y las
utilidades de Bootstrap adaptan las páginas a distintos tamaños de pantalla.
Las tablas anchas se desplazan horizontalmente en pantallas pequeñas.
En pantallas pequeñas, la navegación se abre y cierra con el botón de menú.

Los recursos necesarios ya están en `public/assets/vendor/`. Para regenerarlos
tras instalar Node.js y npm, ejecute `npm install` y `npm run build:assets`.
No es necesario Node.js para ejecutar la aplicación.

## Requisitos documentales

El alcance funcional y el modelo de datos de la etapa 1 se describen en
`docs/requirements-and-data-model.md`.

El manual para las personas que usan la aplicación está en
[`docs/manual-de-uso.md`](docs/manual-de-uso.md).

## Autenticación y autorización

Las rutas protegidas aplican middleware de `app/Middleware`. `Authenticate`
recarga en cada solicitud el estado, los roles y los permisos del usuario;
`RequirePermission` aplica las capacidades definidas en `role_permissions`.
Todas las rutas mutables pasan por la protección CSRF global del router.

## Primer administrador

Desde la raíz, cree la cuenta administrativa inicial mediante:

```bash
php scripts/create-admin.php "Nombre" "admin@example.com" "contraseña-segura"
```

Use una contraseña propia de al menos 12 caracteres. Borre el historial de la
terminal si en su entorno conserva los argumentos de proceso. Las cuentas
posteriores pueden crearse desde Administración.

## Usuarios de prueba

En desarrollo, cree o restablezca las cuentas de prueba con:

```bash
php scripts/create-test-users.php
```

Credenciales de desarrollo:

- `admin.test@econview.local` / `user123`: administrador.
- `user.test@econview.local` / `user123`: investigador (`researcher`).

El script no se ejecuta fuera de `APP_ENV=development`. Elimine estas cuentas
antes de desplegar la aplicación.

## Componentes de Python

La limpieza de Excel y los gráficos necesitan estas bibliotecas (Ubuntu):

```
sudo apt install --no-install-recommends python3-openpyxl python3-xlrd python3-matplotlib
```
