# Requisitos y modelo de datos — Etapa 1

## 1. Objetivo

Definir el alcance de Econ View para investigadores que trabajen con datos de la
economía boliviana. La primera versión debe permitir localizar, importar,
limpiar, versionar y visualizar datos económicos sin perder trazabilidad ni
exponer información privada entre usuarios.

## 2. Alcance de la primera versión

### 2.1 Usuarios

- El rol `admin` administra usuarios y sus roles. También puede importar,
  organizar, limpiar y compartir sus propios conjuntos de datos, y usar proyectos.
- El rol `researcher` crea proyectos, importa conjuntos de datos y procesa sus
  datos.
- Todos los usuarios tienen una cuenta activa o suspendida.
- El sistema es multiusuario: los datos son privados y pueden compartirse de
  forma explícita.

### 2.2 Proyectos y visibilidad

- Un usuario propietario puede crear proyectos.
- Un proyecto puede tener miembros con permisos de lectura o edición.
- Los conjuntos de datos pertenecen a un usuario y opcionalmente a un proyecto.
- Un conjunto es visible para su propietario, miembros del proyecto o usuarios
  con una compartición explícita.
- La compartición no transfiere la propiedad.
- Con permiso de lectura se puede ver y descargar. Con permiso de edición también
  se puede limpiar, cambiar la versión en uso y crear gráficos. Solo el propietario
  cambia el nombre, mueve, borra o comparte sus conjuntos.
- Solo se comparte con usuarios activos, escribiendo su correo exacto. Un
  administrador también puede compartir, recibir datos y participar en proyectos.
- «Mis datos» indica si cada conjunto es privado, compartido o de un proyecto.
- Quien deja un proyecto se lleva sus conjuntos. Al borrar un proyecto, cada
  conjunto sigue con su propietario.
- Un administrador gestiona cuentas, pero no obtiene implícitamente acceso al
  contenido económico privado.

#### Carpetas personales

- Cada investigador o administrador tiene sus propias carpetas y subcarpetas
  privadas, con un máximo de 10 niveles y 1.000 carpetas.
- Las carpetas solo ordenan; compartir se hace con proyectos o comparticiones.
- Un administrador no puede abrir las carpetas de otros usuarios.
- Al borrar una carpeta, sus subcarpetas y conjuntos pasan a la carpeta superior.
  Si una subcarpeta coincide en nombre con otra, se le añade un número.

### 2.3 Asistente de búsqueda con Claude

Claude ayudará a buscar información económica en la web. Sustituye a los
conectores específicos por fuente y se entregará en dos versiones.

Reglas comunes:

- Solo estará disponible para usuarios autenticados.
- Bolivia será el país predeterminado, salvo que el usuario indique otro.
- Se dará prioridad a fuentes oficiales: Banco Mundial, FMI, Eurostat, BID, INE
  de Bolivia, Banco Central de Bolivia y Gaceta Oficial de Bolivia.
- Las cifras escritas por Claude son orientativas y no se guardan como datos.
  Para crear un conjunto, el usuario descarga el archivo original de la fuente y
  lo importa manualmente, indicando su URL de origen.

#### Versión 1: enlace a Claude.ai (proyecto Econ_View, sin chat)

- Un botón del panel abre Claude.ai en otra pestaña, sin API ni clave.
- El panel muestra una pregunta de ejemplo que el usuario puede copiar.
- Cada usuario utiliza su propia cuenta de Claude y los límites de su plan.
- Econ View no envía datos a Claude ni recibe sus respuestas.

#### Versión 2: chat integrado con la API (esta copia, Econ_View_Chat)

- El chat usará la herramienta de búsqueda web de la API de Claude.
- Cada respuesta basada en la web mostrará enlaces a sus fuentes.
- PHP llamará a la API desde el servidor. La clave se guardará en `.env` y nunca
  llegará al navegador, al código ni a la base de datos.
- Habrá límites de uso por usuario y de búsquedas por consulta para controlar el
  coste.
- El contenido web se tratará como no confiable: se escapará al mostrarlo y no
  podrá ejecutar acciones en la aplicación.
- El chat general no enviará a Claude conjuntos de datos privados. Solo lo hace
  el chat de un conjunto, con las reglas de abajo.
- Implementado: página `/chat` con permiso `chat.use` (investigador y
  administrador), migración `008_chat.sql` y SDK oficial de Anthropic instalado
  con Composer (`vendor/`, fuera de git).
- En el chat general solo se envía lo que el usuario escribe y los últimos 20
  mensajes de esa conversación; nunca correos, nombres ni archivos.
- Cada conversación es privada de su usuario; un administrador no la ve.
- Variables de `.env`: `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`
  (`claude-opus-5-5` por defecto), `CHAT_DAILY_LIMIT` (preguntas por usuario y
  día, compartido con el chat de los conjuntos), `CHAT_MAX_SEARCHES` (búsquedas
  web por pregunta) y `CHAT_DATA_MAX_MB` (tamaño máximo de la tabla completa).
- La auditoría registra cada pregunta sin su texto, solo con el número de
  búsquedas.

#### Chat sobre un conjunto de datos (página `/datasets/{id}`)

- Claude interpreta los datos y los gráficos de un conjunto. Pueden usarlo su
  propietario y el propietario o los miembros aceptados (lectores o editores) de
  su proyecto. Una compartición directa no basta: quien la recibe no envía a
  terceros datos que no son suyos.
- Cada conversación queda ligada al conjunto y a la versión exacta en uso al
  crearla (migración `009_chat_datasets.sql`). Para hablar de otra versión se
  empieza una conversación nueva.
- Antes de la primera pregunta, el usuario confirma que acepta enviar los datos a
  Anthropic.
- Se envían: la descripción del conjunto (título, versión, país, años, fuente y
  enlace de origen); un resumen por columna calculado con Python (`context.py`);
  las primeras 200 filas, hasta 50 KB; la tabla completa en CSV, hasta
  `CHAT_DATA_MAX_MB`, para que Claude calcule con la herramienta de ejecución de
  código; el gráfico que el usuario adjunta a cada pregunta (se reenvían como
  máximo los 5 más recientes); y los documentos ligados al conjunto que marque,
  hasta 3 contando los reenviados (migración `011_chat_documents.sql`). Un PDF
  va tal cual, hasta 5 MB; el resto, como texto, hasta 300 KB; de un cuaderno van
  las celdas y las salidas de texto. Claude los lee, no los ejecuta. Nunca se
  envían el nombre ni el correo del propietario.
- El CSV se sube con la API de archivos, caduca en una hora y se borra al recibir
  la respuesta.
- Los cálculos de Claude son orientativos: no crean versiones, limpiezas ni
  gráficos. Las celdas y los títulos se tratan como datos, no como instrucciones.
- Cuando se envía la tabla completa, la búsqueda web usa `web_search_20250305`:
  la versión más reciente ejecuta código en su propio entorno y dos entornos de
  ejecución a la vez confunden al modelo. Sin tabla completa se usa
  `web_search_20260209`.
- La auditoría (`chat.dataset_question`) guarda el conjunto, la versión, el
  gráfico, cuántos documentos se enviaron, si se envió la tabla completa y
  cuántas veces se ejecutó código; nunca el contenido.
- Al borrar el conjunto para siempre se borran también sus conversaciones.

### 2.4 Importación y búsqueda

- Importación manual de CSV, JSON, Excel, SQL exportado, Parquet y XML.
- Búsqueda por nombre, formato, país y año, además del origen del dato.
- Bolivia será el país predeterminado de las búsquedas, aunque podrá seleccionarse
  otro país. Los conjuntos sin país también aparecen al buscar Bolivia.
- El propietario indica el país, los años y la fuente de cada conjunto. Cada
  usuario solo encuentra los conjuntos a los que tiene acceso.
- Ya se admiten CSV, XLS, XLSX, JSON, XML y SQL; Parquet llegará después. De un
  SQL con varias tablas se usa la que tiene más filas.
- Se validará extensión, MIME real, tamaño máximo y número máximo de filas/hojas.
- Los archivos SQL se procesarán como datos exportados, no se ejecutarán
  directamente sobre la base de datos principal.
- La ingestión conserva el archivo original y crea un perfil técnico.
- Cada importación produce un trabajo con estado y mensajes auditables.
- El contenido se almacena en `storage/`, nunca bajo `public/`.

#### Documentos y ZIP

- Además de los datos, se suben documentos: PDF, texto (`.txt`), Markdown
  (`.md`), Python (`.py`) y cuadernos de Jupyter (`.ipynb`), hasta
  `DOCUMENT_MAX_MB` cada uno (migración `010_documents.sql`). Se comprueba que
  el contenido corresponde a la extensión.
- Los documentos nunca se ejecutan, ni en la aplicación ni con Claude. Se leen en
  la página `/documents/{id}` en solo lectura: el texto se escapa, el Markdown
  (`.md` y celdas de texto de los cuadernos) se muestra con formato sin HTML,
  imágenes ni enlaces peligrosos y, de un
  cuaderno, se muestran sus celdas, las salidas de texto y las imágenes PNG o
  JPEG guardadas; las salidas HTML o JavaScript se descartan. Un PDF se abre en el
  visor del navegador o se descarga.
- Un documento es de su propietario y está en una de sus carpetas. Puede ligarse
  a un conjunto propio: quien puede ver el conjunto también puede leer el
  documento. También puede ponerse en un proyecto o compartirse por correo; en
  ambos casos solo se lee y se descarga. Va a la papelera como los conjuntos y
  cuenta para la misma cuota.
- Un ZIP subido se descomprime: las tablas se importan como conjuntos y los
  documentos como documentos, en subcarpetas como las del ZIP. Se ignoran los
  archivos de otros tipos, cifrados, enlaces simbólicos, rutas absolutas o con
  `..` y los ZIP dentro del ZIP. Límites: `ZIP_MAX_FILES` archivos y `ZIP_MAX_MB`
  descomprimidos, contados también al extraer.
- Una carpeta, o «Mis datos» entera, se descarga en ZIP con sus subcarpetas: la
  versión en uso de cada conjunto (y, si se marca, todas sus versiones), los
  documentos y un `LEEME.txt` con la procedencia de cada conjunto. Solo incluye
  lo que es del usuario y no pasa de `ZIP_MAX_MB`.
- También se descarga solo lo que se marca en la tabla de una carpeta: subcarpetas
  (con todo su contenido), conjuntos y documentos de esa carpeta.

### 2.5 Limpieza de datos

El sistema detectará:

- valores nulos o faltantes;
- duplicados completos y, posteriormente, duplicados por columnas seleccionadas;
- columnas con más de un porcentaje configurable de valores faltantes;
- nombres o tipos de columna incompatibles;
- filas y columnas con problemas básicos de formato.

Antes de ejecutar cambios, el usuario recibirá una propuesta que permita:

- eliminar filas o columnas;
- rellenar valores faltantes con una estrategia explícita;
- conservar las filas con faltantes;
- conservar o eliminar duplicados;
- indicar un umbral de columnas para supresión.

El resultado se guarda como CSV en UTF-8. Un Excel con varias hojas con datos
se usa como una sola tabla: las hojas se apilan, las columnas con el mismo título
se juntan y una primera columna «Hoja» indica de dónde viene cada fila (perfil
`combined`). Los Excel importados antes de este cambio siguen usando solo la
primera hoja con datos hasta que se vuelvan a importar. El propietario puede
descargar cualquier versión o volver a usarla.

No se aplicará ninguna limpieza irreversible sin confirmación. Cada operación
confirmada crea una versión nueva; la versión anterior continúa disponible.

### 2.6 Visualización

Cada versión, original o limpia, podrá generar gráficos con Matplotlib o Seaborn.
La primera entrega admitirá al menos gráficos de líneas, barras, dispersión e histogramas.
Los archivos visuales se asociarán al conjunto y a la versión exacta usados para
generarlos. La selección automática del gráfico solo será una recomendación y
deberá mostrar su razón técnica.

### 2.7 Administración y auditoría

- El administrador puede crear, editar, suspender y eliminar lógicamente
  investigadores.
- No se elimina físicamente una cuenta con datos históricos; se desactiva.
- Se registran accesos de escritura, cambios de roles, comparticiones,
  importaciones y operaciones de limpieza.
- La interfaz se entrega inicialmente en español y todo texto visible usa claves
  de traducción para facilitar futuros idiomas.

## 3. Requisitos no funcionales

### 3.1 Seguridad

- PHP 8.2 o superior y consultas SQL parametrizadas.
- Contraseñas con `password_hash` mediante algoritmo compatible y configurable.
- `.env` en la raíz, fuera de `public/`, excluido del control de versiones.
- Un `.env.example` documentará variables sin secretos reales.
- Cabeceras de seguridad, protección CSRF, cookies `HttpOnly`, `Secure` cuando
  corresponda y `SameSite=Lax`.
- Regeneración de identificador de sesión tras autenticar.
- Permisos comprobados en servidor en todas las operaciones.
- Límites de tamaño y tiempo para cargas y procesos Python.
- El acceso a archivos privados se realizará mediante controladores PHP, nunca
  mediante rutas web directas.
- Las fórmulas o macros presentes en Excel no se ejecutarán.

### 3.2 Integración Python

- PHP ejecutará Python mediante procesos locales controlados.
- El proceso se lanzará con argumentos estructurados y sin construir comandos a
  partir de entrada sin escapar.
- El código Python recibirá rutas internas validadas, no rutas elegidas
  libremente por el cliente.
- Cada trabajo tendrá límites de tiempo, memoria, salida, filas y columnas.
- Python escribirá resultados solo dentro del directorio privado del trabajo.
- PHP validará el manifiesto de salida antes de registrar archivos o versiones.

### 3.3 Rendimiento y conservación

- Los metadatos, estados y relaciones permanecen en MySQL/MariaDB.
- Los datos tabulares y las imágenes permanecen en almacenamiento de ficheros;
  no se modelan como miles de filas en tablas MySQL.
- Parquet se prioriza para resultados procesados cuando esté disponible.
- El original cargado y cada versión confirmada tienen checksum.
- El borrado suave mantiene historial; una tarea de retención podrá purgar
  archivos sin referencias.

## 4. Modelo lógico

### 4.1 Identidad y autorización

- `roles`: catálogo `admin` y `researcher`.
- `permissions`: capacidades granulares para autenticar futuras pantallas.
- `role_permissions`: capacidades de cada rol.
- `users`: identidad, contraseña y estado de una cuenta.
- `user_roles`: asociación muchos a muchos.
- `password_resets`: solicitudes de recuperación.

### 4.2 Organización

- `projects`: agrupación de trabajo.
- `project_members`: usuarios y nivel `viewer` o `editor`.
- `folders`: carpetas privadas de un usuario, con subcarpetas.
- `countries`: catálogo ISO para filtros coherentes.
- `data_sources`: catálogo de procedencia de los datos importados.

### 4.3 Conjuntos de datos

- `datasets`: identidad, propietario, proyecto, origen, país, descripción,
  rango de años y estado.
- `dataset_shares`: acceso explícito a usuarios fuera del proyecto.
- `dataset_versions`: archivos versionados, origen, perfil y checksums.
- `documents`: documentos de un propietario, con su carpeta, su proyecto y el
  conjunto propio al que están ligados (opcionales), formato y checksum.
- `document_shares`: lectura de un documento por personas concretas.

Un conjunto puede pertenecer a un proyecto o quedar fuera de él. La versión
actual se referencia desde el conjunto; la primera versión representa el
original y versiones posteriores contienen resultados confirmados.

### 4.4 Trabajos de adquisición

- `ingestion_jobs`: importaciones manuales de archivos.
- Cada trabajo guarda origen declarado, estado, progreso y error seguro.
- Al terminar con éxito, crea una versión inicial ligada al conjunto.
- Un reintento crea un trabajo nuevo; no reutiliza ni borra el anterior.

### 4.5 Propuestas y limpieza

- `processing_jobs`: ejecución Python sobre una versión de entrada.
- `cleaning_findings`: problemas detectados por fila, columna o conjunto.
- `cleaning_decisions`: decisión del usuario sobre un hallazgo.

Una ejecución puede quedar en `awaiting_confirmation` después del análisis.
Cuando la confirmación es válida, el mismo trabajo puede crear otra versión.

### 4.6 Visualización

- `visualizations`: tipo de gráfico, configuración serializada, imagen de salida
  y versión exacta utilizada.

### 4.7 Auditoría

- `audit_events`: actor, acción, entidad, identificador, metadatos seguros y
  marca temporal.

Nunca se registrarán contraseñas, tokens, contenido de archivos ni credenciales
en los metadatos de auditoría.

## 5. Reglas e invariantes

1. `users.email` es único respecto de todas las cuentas, incluidas las
   suspendidas.
2. Solo un administrador puede conceder o retirar el rol `admin`.
3. Todo conjunto tiene un propietario activo al crearse.
4. Un archivo de versión pertenece exactamente a un conjunto.
5. Las versiones son inmutables; una revisión crea una versión nueva.
6. `current_version_id`, cuando existe, debe pertenecer al mismo conjunto.
7. La combinación conjunto/número de versión es única.
8. Una decisión se aplica a un hallazgo del mismo trabajo.
9. Un trabajo finalizado no se modifica para representar un reintento.
10. Un usuario puede abrir un conjunto únicamente si es propietario, miembro de
    su proyecto con acceso suficiente o receptor de una compartición activa.
11. Borrar un conjunto lo lleva a la papelera y bloquea nuevas operaciones. Su
    propietario puede recuperarlo o, tras confirmarlo, borrarlo para siempre con
    sus versiones, gráficos y archivos. Se conservan la auditoría y el registro
    de importación.
12. Los ficheros deben validarse con checksum antes de promover una versión.
13. Los estados se transicionan únicamente mediante operaciones definidas.
14. La capa de aplicación debe comprobar que las versiones de entrada, salida,
    visualización y versión actual pertenecen al conjunto indicado; MariaDB no
    puede imponer todas estas referencias compuestas sin impedir los borrados
    suaves usados por el modelo.

## 6. Estados principales

### Importación

`queued` → `running` → `completed | failed | cancelled`

### Procesamiento

`queued` → `running` → `awaiting_confirmation` → `running` →
`completed | failed | cancelled`

### Visualización

`queued` → `running` → `completed | failed | cancelled`

## 7. Entidades no previstas para almacenamiento

Los siguientes elementos son derivables o temporales y no necesitan una tabla
propia:

- filas de los conjuntos económicos;
- credenciales de la API de Claude;
- contenido completo de errores técnicos;
- ficheros descargados temporalmente;
- resultados intermedios de Python no confirmados.

## 8. Criterios de aceptación de la etapa

La etapa 1 se considerará completa cuando:

- estén definidas las funciones de investigador y administrador;
- estén fijados formatos, asistente de búsqueda, visibilidad y flujo de
  limpieza;
- exista un modelo relacional coherente con esos requisitos;
- el esquema SQL pueda desplegarse en MySQL/MariaDB moderno;
- las rutas y procesos sensibles estén separados de `public/`;
- las etapas siguientes puedan implementar la estructura sin redefinir las
  entidades principales.

El esquema inicial correspondiente está en
[`database/migrations/001_initial_schema.sql`](../database/migrations/001_initial_schema.sql).

