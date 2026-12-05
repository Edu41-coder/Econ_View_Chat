# Manual de uso de Econ View

Econ View sirve para guardar, ordenar, limpiar, versionar y visualizar datos
económicos, con especial atención a Bolivia. Este manual explica cómo usarlo
paso a paso.

## Índice

1. [Primeros pasos](#1-primeros-pasos)
2. [Conceptos básicos](#2-conceptos-básicos)
3. [Mis datos: carpetas y archivos](#3-mis-datos-carpetas-y-archivos)
4. [Subir archivos](#4-subir-archivos)
5. [La página de un conjunto de datos](#5-la-página-de-un-conjunto-de-datos)
6. [Limpiar datos](#6-limpiar-datos)
7. [Versiones](#7-versiones)
8. [Gráficos](#8-gráficos)
9. [Documentos](#9-documentos)
10. [Descargar en ZIP](#10-descargar-en-zip)
11. [Compartir y proyectos](#11-compartir-y-proyectos)
12. [Buscar](#12-buscar)
13. [Buscar datos con Claude](#13-buscar-datos-con-claude)
14. [Papelera](#14-papelera)
15. [Administración (solo administradores)](#15-administración-solo-administradores)
16. [Límites](#16-límites)
17. [Preguntas frecuentes](#17-preguntas-frecuentes)

## 1. Primeros pasos

### Entrar

1. Abre la dirección de Econ View que te haya dado el administrador.
2. Escribe tu correo electrónico y tu contraseña y pulsa **Continuar**.
   El botón **Mostrar** enseña la contraseña mientras la escribes.

No hay registro libre: las cuentas las crea el administrador. Si olvidas la
contraseña o tu cuenta está suspendida, habla con él.

Para salir, pulsa **Cerrar sesión** en el menú.

### El menú

| Opción | Para qué sirve |
|---|---|
| **Inicio** | Resumen, tus últimos archivos y el acceso a Claude. |
| **Mis datos** | Tus carpetas, conjuntos de datos y documentos. |
| **Proyectos** | Trabajo en grupo con otras personas. |
| **Compartido conmigo** | Lo que otras personas te dejan usar. |
| **Buscar** | Encontrar archivos por nombre, país, año, formato o fuente. |
| **Chat** | Preguntar a Claude dónde encontrar datos económicos. |
| **Administración** | Solo administradores: gestionar las cuentas. |

### Las tablas

Todas las tablas se ordenan pulsando el título de una columna (otra vez para
invertir el orden). Con más de 10 filas aparecen abajo los botones de página y
la opción **Mostrar … filas**.

## 2. Conceptos básicos

- **Conjunto de datos**: una tabla de datos (por ejemplo, un CSV o un Excel)
  con su historia: el archivo original, sus versiones limpias, sus gráficos, su
  país, sus años y su fuente. Cuando subes un archivo de datos se crea un
  conjunto.
- **Versión**: cada estado del conjunto. La versión 1 es el archivo original;
  cada limpieza crea una versión nueva. Nunca se pierde ninguna.
- **Documento**: un archivo que acompaña a los datos (PDF, texto, Markdown,
  Python o Jupyter). Se lee, pero nunca se ejecuta.
- **Carpeta**: sirve solo para ordenar. Es siempre privada.
- **Proyecto**: un grupo de personas que ven los datos que se ponen en él.
- **Compartir**: dar acceso a una persona concreta a un conjunto o documento.
  Compartir no cambia el propietario.

Tus datos son privados: nadie los ve si no los compartes o los pones en un
proyecto. Tampoco el administrador.

## 3. Mis datos: carpetas y archivos

En **Mis datos** ves, a la izquierda, el árbol de carpetas y, a la derecha, el
contenido de la carpeta abierta. La tabla muestra primero las carpetas, después
los conjuntos de datos y por último los documentos. Cada tipo tiene su icono:
carpeta, archivo de datos (gris claro) y documento (azul).

La columna **Visibilidad** indica quién más puede ver cada elemento:

| Etiqueta | Significado |
|---|---|
| **Privado** | Solo tú. Las carpetas siempre son privadas. |
| **Compartido** | Lo has compartido con alguna persona. |
| **En proyecto** | Está en un proyecto: lo ven sus miembros. |
| **Vía su conjunto** | Documento ligado a un conjunto: lo ve quien puede ver ese conjunto. |

La visibilidad no se cambia aquí, sino en la página de cada conjunto o documento
(secciones **Compartir** y **Proyecto**).

### Crear, renombrar, mover y borrar carpetas

- **Crear**: escribe el nombre en **Nueva carpeta** y pulsa **Crear carpeta**.
  Se crea dentro de la carpeta abierta.
- **Renombrar, mover o borrar**: abre la carpeta y pulsa **Opciones** (arriba)
  o el enlace **Opciones** de su fila.
- **Mover arrastrando**: arrastra una fila de la tabla hasta una carpeta de la
  tabla o del árbol de la izquierda.
- **Borrar una carpeta** no borra nada de su contenido: las subcarpetas, los
  conjuntos y los documentos pasan a la carpeta superior. Si allí ya existe una
  subcarpeta con el mismo nombre, se le añade un número.

Puedes tener hasta 10 niveles de subcarpetas y 1.000 carpetas en total.

## 4. Subir archivos

En **Mis datos**, en el recuadro **Subir archivos**:

1. Pulsa el botón de elegir archivos y selecciona uno o varios. También puedes
   arrastrarlos desde tu ordenador a la página (o directamente sobre una
   carpeta).
2. Opcionalmente, escribe la **Dirección web de origen**: el enlace de donde
   descargaste los datos. Queda guardado como procedencia.
3. Pulsa **Subir**.

Los archivos se guardan en la carpeta abierta.

### Formatos admitidos

| Tipo | Formatos | Qué se crea |
|---|---|---|
| Datos | CSV, Excel (`.xls`, `.xlsx`), JSON, XML, SQL | Un conjunto de datos |
| Documentos | PDF, texto (`.txt`), Markdown (`.md`), Python (`.py`), Jupyter (`.ipynb`) | Un documento |
| Paquete | ZIP | Lo que contenga, en subcarpetas |

Detalles útiles:

- **Excel con varias hojas**: las hojas con datos se juntan en una sola tabla.
  Las columnas con el mismo título se unen y una primera columna **Hoja**
  indica de qué hoja viene cada fila. Las fórmulas y macros no se ejecutan.
- **SQL**: el archivo se lee como datos exportados, nunca se ejecuta. Si
  contiene varias tablas, se usa la que tiene más filas.
- **Extensión equivocada**: si un archivo dice ser `.xlsx` pero es otra cosa,
  Econ View te avisa y te dice cómo corregirlo.

### Subir un ZIP

Un ZIP se descomprime al subirlo: las tablas se importan como conjuntos, los
documentos como documentos, y sus carpetas internas se crean como subcarpetas.
Se ignoran (y se te avisa) los archivos de otros tipos, los cifrados con
contraseña, los ZIP dentro del ZIP y los que tengan rutas peligrosas.

## 5. La página de un conjunto de datos

Al abrir un conjunto ves, de arriba abajo:

- **Datos del archivo**: nombre del archivo, tamaño, filas, columnas, hojas y
  nombres de columnas. El botón **Descargar** baja la versión en uso.
- **Limpieza de datos**: ver el capítulo [6](#6-limpiar-datos).
- **Gráficos**: ver el capítulo [8](#8-gráficos).
- **Documentos**: los documentos ligados a este conjunto.
- **Preguntar a Claude sobre estos datos**: ver el capítulo [13](#13-buscar-datos-con-claude).
- **Versiones**: ver el capítulo [7](#7-versiones).
- **País, años y fuente**: rellénalos para que el conjunto aparezca en el
  buscador. La fuente se elige de una lista (Banco Mundial, FMI, Eurostat, BID,
  INE de Bolivia, Banco Central de Bolivia, Gaceta Oficial de Bolivia, u «Otra o
  sin indicar»).
- **Compartir** y **Proyecto**: ver el capítulo [11](#11-compartir-y-proyectos).
- **Cambiar nombre**, **Mover** y **Borrar datos** (lleva el conjunto a la
  papelera).

Lo que puedes hacer depende de tu acceso:

| Acción | Propietario | Permiso de edición | Permiso de lectura |
|---|:---:|:---:|:---:|
| Ver y descargar | ✔ | ✔ | ✔ |
| Limpiar, cambiar la versión en uso, crear gráficos | ✔ | ✔ | |
| Cambiar país, años y fuente | ✔ | | |
| Renombrar, mover, borrar, compartir, poner en un proyecto | ✔ | | |

## 6. Limpiar datos

La limpieza nunca cambia tus datos sin tu confirmación y nunca borra la versión
anterior: crea una versión nueva.

1. En la sección **Limpieza de datos**, indica el porcentaje a partir del cual
   una columna se considera con demasiados datos faltantes (50 % por defecto).
2. Pulsa **Buscar problemas**. Econ View detecta:
   - filas repetidas;
   - columnas con el nombre vacío o repetido;
   - columnas a las que les faltan muchos datos;
   - columnas con datos faltantes;
   - columnas numéricas con valores que no son números.
3. Para cada problema, elige qué hacer en **¿Qué hacemos?**:
   - **No cambiar nada**;
   - borrar las filas afectadas o la columna entera;
   - dejar solo la primera o la última de cada fila repetida;
   - rellenar los huecos con un valor que escribas, con la media, con la
     mediana, con el valor más frecuente, o copiando el dato anterior o el
     siguiente;
   - cambiar el nombre de una columna.
4. Pulsa **Aplicar limpieza** y confirma. Se crea una versión nueva (limpia) y
   pasa a ser la versión en uso.

Si dejas una limpieza a medias, el botón **Continuar la limpieza pendiente** la
retoma. **Cancelar** la descarta sin cambiar nada.

## 7. Versiones

La tabla **Versiones** muestra todas las versiones del conjunto: número, tipo
(original, limpia o derivada), filas y columnas.

- **Descargar**: baja esa versión en CSV (UTF-8) o en su formato original.
- **Usar esta**: la convierte en la versión en uso (la que se descarga, se
  limpia y se dibuja). La versión en uso aparece marcada como **En uso**.

Las versiones no se modifican nunca: cada cambio crea una nueva.

## 8. Gráficos

1. En la sección **Gráficos**, pulsa **Crear un gráfico**.
2. Econ View te recomienda un tipo de gráfico y explica por qué (por ejemplo,
   «La columna Año contiene fechas o años y PIB contiene números»). Es solo una
   recomendación.
3. Elige:
   - **Tipo de gráfico**: líneas (cambios en el tiempo), barras (comparar
     grupos), puntos o dispersión (relación entre dos números) o histograma
     (qué valores se repiten más);
   - **Eje horizontal** y **Datos que quieres dibujar** (hasta varias series en
     líneas y barras; una en puntos e histograma);
   - qué hacer **si un valor del eje horizontal se repite**: hacer la media o
     sumar;
   - el **Título del gráfico**.
4. Pulsa **Crear gráfico**.

Cada gráfico queda ligado a la versión exacta con la que se hizo, y lo indica
al pie. Se puede descargar como imagen o borrar con **Borrar gráfico** (tus
datos no cambian).

## 9. Documentos

Los documentos (PDF, texto, Markdown, Python y Jupyter) se suben como cualquier
archivo y aparecen en **Mis datos** con un icono azul. Al abrir uno:

- **PDF**: **Abrir** lo muestra en el navegador; **Descargar** lo guarda.
- **Texto y Python**: se muestra el contenido en solo lectura. El código nunca
  se ejecuta.
- **Markdown**: se muestra con formato (títulos, listas, tablas, enlaces).
  **Ver el texto original** enseña el texto sin formato. Por seguridad no se
  cargan imágenes externas.
- **Cuaderno de Jupyter**: se muestran sus celdas, las salidas de texto y las
  imágenes guardadas en el archivo. Las celdas no se ejecutan y las salidas
  interactivas no se muestran.

En la página de un documento propio puedes:

- **Conjunto relacionado**: ligarlo a uno de tus conjuntos. Quien pueda ver el
  conjunto también podrá leer el documento, y aparecerá en la sección
  **Documentos** de ese conjunto.
- **Compartir** con una persona o ponerlo en un **Proyecto**: en ambos casos
  solo podrán leerlo y descargarlo.
- Cambiar el nombre, moverlo de carpeta o **Borrar documento** (va a la
  papelera).

## 10. Descargar en ZIP

En **Mis datos** o en cualquier carpeta, arriba a la derecha:

- **Descargar en ZIP** baja la carpeta abierta con todas sus subcarpetas.
- Si marcas casillas en la primera columna de la tabla, el botón pasa a ser
  **Descargar selección en ZIP (n)** y baja solo lo marcado. Una subcarpeta
  marcada entra con todo su contenido. La casilla de la cabecera marca todo.

El ZIP contiene, con la misma estructura de carpetas:

- la versión en uso de cada conjunto (y, si marcas **Incluir todas las
  versiones**, también las demás, en una subcarpeta por conjunto);
- los documentos;
- un archivo `LEEME.txt` con la procedencia de cada conjunto: versión, archivo
  original, país, años, fuente y dirección de origen.

Solo incluye lo que es tuyo. Un ZIP descargado se puede volver a subir y se
reconstruyen las carpetas.

## 11. Compartir y proyectos

### Compartir con una persona

En la página de un conjunto o documento propio, sección **Compartir**:

1. Escribe el **Correo de la persona** exactamente (debe tener una cuenta
   activa).
2. En un conjunto, elige el **Permiso**: **Leer** (ver y descargar) o
   **Editar** (además, limpiar, cambiar la versión en uso y crear gráficos).
   Un documento compartido solo se lee.
3. Pulsa **Guardar**. Para cambiar el permiso, vuelve a guardar el mismo correo.

**Quitar acceso** retira el permiso. Lo que la persona ya haya descargado sigue
en su ordenador.

Lo que otros comparten contigo aparece en **Compartido conmigo**. Allí puedes
usar **Quitar de mi lista** si ya no lo necesitas.

### Proyectos

Un proyecto reúne personas y datos: todos sus miembros ven los datos que se
ponen en él.

1. En **Proyectos**, escribe el nombre (y, si quieres, una descripción) y pulsa
   **Crear proyecto**.
2. En la página del proyecto, añade **Miembros** por su correo, con permiso de
   lectura o de edición.
3. Para poner datos tuyos en el proyecto, abre el conjunto o documento y elige
   el proyecto en la sección **Proyecto**.

Reglas importantes:

- Poner datos en un proyecto no cambia su propietario.
- **Sacar del proyecto** retira un conjunto o documento; sigue con su dueño.
- Quien sale de un proyecto (**Salir del proyecto**) o es quitado de él se
  lleva sus datos.
- **Borrar proyecto** no borra datos: cada archivo sigue con su propietario.

## 12. Buscar

En **Buscar** puedes filtrar por **Nombre**, **País**, **Año**, **Formato** y
**Fuente**. Solo aparecen los archivos a los que tienes acceso: los tuyos, los
compartidos contigo y los de tus proyectos.

Bolivia es el país por defecto. Al buscar Bolivia también aparecen los
conjuntos sin país. Elige **Todos los países** para no filtrar por país.

Para que un conjunto se encuentre bien, rellena su **País, años y fuente** en
su página.

## 13. Buscar datos con Claude

Claude es un asistente de inteligencia artificial que busca información
económica en la web. Por defecto busca datos de Bolivia y da prioridad a las
fuentes oficiales (Banco Mundial, FMI, Eurostat, BID, INE de Bolivia, Banco
Central de Bolivia y Gaceta Oficial de Bolivia).

> Las cifras que escribe Claude son orientativas y no se guardan como datos.
> Para trabajar con ellas, descarga el archivo original de la fuente e
> impórtalo en **Mis datos**, indicando su dirección web de origen.

### El chat general

1. Pulsa **Chat** en el menú (o **Abrir el chat** en **Inicio**).
2. Escribe tu pregunta, o pulsa uno de los ejemplos para copiarlo, y pulsa
   **Enviar**. Por ejemplo: «¿Dónde descargo la inflación mensual de Bolivia de
   los últimos 10 años?».
3. Espera: buscar en la web puede tardar uno o dos minutos. No cierres la
   página.
4. Cada respuesta muestra debajo las **Fuentes consultadas**, con sus enlaces.
   Puedes seguir preguntando en la misma conversación.

Tus conversaciones aparecen en la lista **Tus conversaciones**. Son
privadas: ni el administrador las ve. **Borrar conversación** la elimina.

Lo que escribes se envía a Claude, junto con los últimos mensajes de esa
conversación. Nunca se envían tus datos, tu nombre ni tu correo, así que no
escribas datos privados en la pregunta.

### Preguntar sobre un conjunto de datos

En la página de un conjunto, la sección **Preguntar a Claude sobre estos
datos** permite que Claude interprete los datos y los gráficos, y haga
cálculos. Por ejemplo: «Calcula la tasa de crecimiento anual de la variable
principal y explica la tendencia».

Pueden usarla el propietario del conjunto y los miembros de su proyecto. Quien
solo lo recibió compartido no puede, porque los datos no son suyos.

1. Marca la casilla que confirma que aceptas enviar los datos a Anthropic (la
   empresa de Claude).
2. Si quieres, adjunta un gráfico del conjunto y hasta 3 documentos ligados a
   él (se leen, no se ejecutan).
3. Escribe la pregunta y pulsa **Enviar**. El análisis puede tardar unos
   minutos.

Se envían la descripción del conjunto, un resumen de cada columna, sus primeras
filas, la tabla completa (si no es demasiado grande) y el gráfico y los
documentos que elijas. Nunca se envían nombres ni correos. Los cálculos de
Claude son orientativos: no crean versiones, limpiezas ni gráficos.

Cada conversación queda ligada a la versión en uso cuando la empezaste. Para
hablar de otra versión, pulsa **Nueva conversación**.

### Límite diario

Cada persona tiene un número máximo de preguntas al día, compartido entre el
chat general y el de los conjuntos. Junto al formulario ves cuántas te
quedan.

## 14. Papelera

Cuando borras un conjunto o un documento va a la **Papelera** (enlace al pie
del árbol de carpetas en **Mis datos**). Desde allí puedes:

- **Recuperar**: vuelve a su sitio.
- **Borrar para siempre**: tras confirmarlo, se eliminan el archivo, todas sus
  versiones y sus gráficos. No se puede deshacer.

Los archivos de la papelera siguen ocupando espacio de tu cuota.

## 15. Administración (solo administradores)

En **Administración** se gestiona la lista de **Usuarios**:

- **Crear usuario**: nombre, correo, contraseña (mínimo 12 caracteres), estado
  y roles.
- **Editar**: cambiar esos datos. Para suspender una cuenta, cambia su
  **Estado** a **Suspendido**.
- **Eliminar**: desactiva la cuenta. Las cuentas con datos no se borran
  físicamente.

Roles:

- **researcher** (investigador): trabaja con sus datos, proyectos y búsquedas.
- **admin** (administrador): lo mismo, y además gestiona las cuentas. Solo un
  administrador puede dar o quitar el rol de administrador.

Un administrador **no** ve los datos, carpetas ni conversaciones privadas de
otras personas: solo lo que le compartan o lo de sus proyectos.

## 16. Límites

Valores por defecto; el administrador del servidor puede cambiarlos.

| Límite | Valor |
|---|---|
| Archivo de datos | 25 MB |
| Filas por conjunto | 200.000 |
| Hojas de un Excel | 20 |
| Documento | 20 MB |
| ZIP subido | 200 archivos y 200 MB descomprimido |
| ZIP descargado | 200 MB |
| Espacio por persona (incluida la papelera) | 500 MB |
| Carpetas | 10 niveles, 1.000 en total |
| Preguntas a Claude | 30 al día |
| Tabla completa enviada a Claude | 20 MB |
| Documentos en el chat de un conjunto | 3 (PDF hasta 5 MB; el resto, hasta 300 KB de texto) |

## 17. Preguntas frecuentes

**¿Un conjunto de datos es un archivo?**
Casi: un conjunto es el archivo original más todo lo que cuelga de él
(versiones, gráficos, país, años, fuente). En **Mis datos** aparece como una
sola fila.

**¿Puedo compartir una carpeta?**
No. Las carpetas solo sirven para ordenar. Comparte los conjuntos o documentos,
o ponlos en un proyecto. Quien recibe un conjunto lo ve, pero no ve tu carpeta.

**He limpiado mal los datos. ¿Los he perdido?**
No. En **Versiones**, pulsa **Usar esta** en la versión anterior.

**¿Por qué no encuentro un conjunto al buscar?**
Revisa los filtros (país, año, fuente) y que el conjunto tenga rellenado su
**País, años y fuente**. Recuerda que solo aparecen los archivos a los que
tienes acceso.

**¿Se ejecuta el código de mis cuadernos o archivos Python?**
No, nunca: ni en Econ View ni en Claude. Solo se leen.

**¿El administrador puede ver mis datos?**
No, salvo que se los compartas o estéis en el mismo proyecto.
