# IA en WordPress con IONOS Cloud: Ollama, Open WebUI y AI Model Hub

Material del webinar **«Ollama y AI Model Hub»** (Aleix Martí · [aleixmarti.dev](https://aleixmarti.dev)).

Este repositorio contiene:

- Una **guía paso a paso** para instalar **Ollama** y **Open WebUI** en un servidor modesto (2 vCPU, 8 GB de RAM, sin GPU), como el de la demo.
- Las **notas para un servidor más potente** (con GPU).
- Dos **plugins de WordPress** que conectan un chatbot con Ollama o con el AI Model Hub de IONOS.
- Los **ficheros de configuración** usados en la demo.

```
ia-wordpress-ionos/
├── README.md                        ← esta guía
├── config/
│   ├── ollama-override-8gb.conf     ← configuración de Ollama para 8 GB de RAM
│   ├── ollama-override-gpu.conf     ← configuración de Ollama para un servidor con GPU
│   ├── nginx-ollama.conf            ← HTTPS + clave delante de la API de Ollama
│   ├── nginx-openwebui.conf         ← publicar Open WebUI (solo servidores potentes)
│   └── Modelfile                    ← asistente «recepcion-olivar» (casa rural de ejemplo)
├── ejemplos/
│   └── protocolo-casa-rural-el-olivar.pdf   ← documento ficticio para pruebas
└── plugins/
    ├── casa-rural-chatbot/          ← chatbot de recepción para un alojamiento rural
    └── model-hub-chatbot/           ← chatbot genérico compatible con OpenAI
```

> Todos los datos de la casa rural (nombres, teléfonos, correos y precios) son **inventados**.

---

## Índice

1. [Conceptos en dos minutos](#1-conceptos-en-dos-minutos)
2. [Qué servidor necesito](#2-qué-servidor-necesito)
3. [Instalación paso a paso en un servidor pequeño](#3-instalación-paso-a-paso-en-un-servidor-pequeño)
4. [Open WebUI](#4-open-webui)
5. [Un asistente fiable con un modelo pequeño](#5-un-asistente-fiable-con-un-modelo-pequeño)
6. [Conectar WordPress](#6-conectar-wordpress)
7. [Si tienes un servidor más potente](#7-si-tienes-un-servidor-más-potente)
8. [Problemas frecuentes](#8-problemas-frecuentes)
9. [Seguridad: lo imprescindible](#9-seguridad-lo-imprescindible)
10. [Enlaces](#10-enlaces)

---

## 1. Conceptos en dos minutos

| Pieza | Qué es |
| --- | --- |
| **Ollama** | El motor: descarga modelos abiertos y los ejecuta en tu máquina. Ofrece una API compatible con OpenAI en el puerto `11434`. |
| **Modelo** | El «cerebro»: un fichero de varios GB (Llama, Qwen, Gemma…). El nombre indica la familia y el tamaño: `gemma3:4b` = Gemma 3 con 4.000 millones de parámetros. |
| **Open WebUI** | La interfaz: un chat web con usuarios, documentos y asistentes, que se conecta a Ollama. |
| **AI Model Hub** | Servicio gestionado de IONOS: modelos abiertos por API, pago por tokens y datos procesados en Alemania. Sin servidores que mantener. |

Ollama y el AI Model Hub hablan **el mismo protocolo (OpenAI)**: un plugin puede usar uno u otro cambiando solo la URL, la clave y el nombre del modelo.

---

## 2. Qué servidor necesito

La regla que más importa: **el modelo tiene que caber entero en la memoria**. Un modelo cuantizado en 4 bits (el formato por defecto en Ollama) ocupa unos **0,6 GB por cada 1.000 millones de parámetros**, más 1-2 GB para el sistema y el contexto.

| Tamaño | Ejemplos | Memoria aprox. | Máquina orientativa |
| --- | --- | --- | --- |
| 1-2B | `qwen3:1.7b`, `llama3.2:1b` | ~1,5 GB | 4 GB de RAM |
| 3-4B | `gemma3:4b`, `qwen3:4b` | ~3 GB | **8 GB de RAM (esta guía)** |
| 7-8B | `qwen3:8b`, `llama3.1:8b` | ~5-6 GB | 16 GB de RAM o GPU de 8 GB |
| 12-14B | `gemma3:12b`, `qwen3:14b` | ~9-11 GB | GPU de 12-16 GB |
| 20-32B | `gpt-oss:20b`, `qwen3:32b` | ~14-22 GB | GPU de 24 GB |
| 70-120B | `llama3.3:70b`, `gpt-oss:120b` | ~43-65 GB | GPU grande (p. ej. H200) |

Son cifras aproximadas: comprueba el tamaño de cada versión en [ollama.com/library](https://ollama.com/library).

- **Sin GPU** funciona, pero lento: cuenta con respuestas de varios segundos a más de un minuto.
- **Con GPU**, si el modelo cabe en su memoria (VRAM), la velocidad se multiplica.

---

## 3. Instalación paso a paso en un servidor pequeño

Probado en un servidor de **IONOS Cloud (DCD)** con **Ubuntu 24.04, 2 vCPU, 8 GB de RAM y 100 GB de disco**. Calcula unas 2 horas, la mayor parte esperando descargas.

### Paso 0 · Antes de empezar

- [ ] Servidor Ubuntu 24.04 creado en el DCD, con tu **clave SSH pública** añadida al crearlo.
- [ ] En el **firewall de la tarjeta de red** (DCD), abiertos **solo** los puertos `22`, `80` y `443`.
- [ ] Un **subdominio** para Ollama (p. ej. `ollama.tudominio.com`) con un registro DNS **A** hacia la IP pública del servidor. Lo necesitarás en el paso 6; créalo ya, porque la propagación puede tardar.

### Paso 1 · Preparar el sistema y añadir swap

```bash
ssh root@IP_DEL_SERVIDOR
apt update && apt -y upgrade
apt -y install curl git htop jq
timedatectl set-timezone Europe/Madrid

# 4 GB de swap: evita que el servidor se cuelgue si se queda sin RAM
fallocate -l 4G /swapfile && chmod 600 /swapfile
mkswap /swapfile && swapon /swapfile
echo '/swapfile none swap sw 0 0' >> /etc/fstab
free -h   # comprobación: Swap 4.0Gi
```

> El swap no sirve para ejecutar modelos más grandes (sería lentísimo): solo evita que el sistema se bloquee.

### Paso 2 · Instalar Ollama

```bash
curl -fsSL https://ollama.com/install.sh | sh
ollama -v
systemctl status ollama   # debe salir «active (running)»
```

El script avisará de que no encuentra GPU y funcionará en modo CPU. Es normal.

### Paso 3 · Configurar Ollama para 8 GB de RAM

Escribe directamente el fichero de configuración del servicio (es lo mismo que hace `systemctl edit ollama`, pero sin pelearse con el editor):

```bash
mkdir -p /etc/systemd/system/ollama.service.d
cat > /etc/systemd/system/ollama.service.d/override.conf <<'EOF'
[Service]
Environment="OLLAMA_MAX_LOADED_MODELS=1"
Environment="OLLAMA_NUM_PARALLEL=1"
Environment="OLLAMA_CONTEXT_LENGTH=4096"
Environment="OLLAMA_KEEP_ALIVE=30m"
Environment="OLLAMA_FLASH_ATTENTION=1"
Environment="OLLAMA_KV_CACHE_TYPE=q8_0"
EOF

systemctl daemon-reload && systemctl restart ollama
systemctl show ollama | grep Environment   # deben salir las variables anteriores
```

| Variable | Valor | Por qué |
| --- | --- | --- |
| `OLLAMA_MAX_LOADED_MODELS` | `1` | Un solo modelo en memoria. Si se pide otro, descarga el anterior. |
| `OLLAMA_NUM_PARALLEL` | `1` | Una petición a la vez: cada petición en paralelo reserva memoria para su contexto. |
| `OLLAMA_CONTEXT_LENGTH` | `4096` | Cuánto texto «recuerda» (en tokens). Con 8 GB, entre 4.096 y 8.192. |
| `OLLAMA_KEEP_ALIVE` | `30m` | Mantiene el modelo cargado 30 minutos: evita esperas al volver a preguntar. |
| `OLLAMA_FLASH_ATTENTION` y `OLLAMA_KV_CACHE_TYPE` | `1` y `q8_0` | Reducen la memoria que ocupa el contexto. |

> Si usas `systemctl edit ollama`, el contenido va **encima** de la línea `### Edits below this comment will be discarded`. Lo que escribas debajo se pierde.

### Paso 4 · Descargar los modelos

```bash
ollama pull gemma3:4b         # ~3,3 GB · respuestas rápidas, no razona antes de responder
ollama pull qwen3:4b          # ~2,5 GB · razona antes de responder (más lento en CPU)
ollama pull qwen3:1.7b        # ~1,5 GB · el más ágil
ollama pull nomic-embed-text  # ~0,3 GB · embeddings para buscar en documentos
ollama list                   # comprobación
```

### Paso 5 · Probarlo

```bash
ollama run gemma3:4b --verbose "Explica en dos frases qué es WordPress"
# «eval rate» = tokens por segundo

ollama ps   # en un servidor sin GPU debe mostrar «100% CPU»

# La API compatible con OpenAI (la que usarán los plugins)
curl -s http://localhost:11434/v1/chat/completions \
  -H "Content-Type: application/json" \
  -d '{"model":"gemma3:4b","messages":[{"role":"user","content":"Hola"}]}' \
  | jq -r '.choices[0].message.content'
```

> Los modelos `qwen3` **razonan** antes de responder y en CPU eso alarga mucho la espera. Para respuestas rápidas usa `gemma3:4b`, o desactiva el razonamiento (en Open WebUI: parámetro `think` = desactivado).

### Paso 6 · HTTPS y clave delante de Ollama (Nginx)

La API de Ollama **no tiene autenticación**. Nunca abras el puerto `11434` a Internet: pon Nginx delante, con HTTPS y una clave. Es exactamente lo que necesitan los plugins de WordPress, que envían la clave en la cabecera `Authorization: Bearer`.

```bash
dig +short ollama.tudominio.com      # debe devolver la IP del servidor
apt -y install nginx certbot python3-certbot-nginx
openssl rand -hex 32                 # copia el resultado: será la clave de tu API
nano /etc/nginx/sites-available/ollama
```

Pega el contenido de [`config/nginx-ollama.conf`](config/nginx-ollama.conf), cambiando el dominio y la clave:

```nginx
server {
    listen 80;
    server_name ollama.tudominio.com;

    location / {
        if ($http_authorization != "Bearer LA_CLAVE_GENERADA") { return 401; }
        proxy_pass http://127.0.0.1:11434;
        proxy_set_header Host localhost;
        proxy_read_timeout 600s;   # en CPU, algunas respuestas tardan más de un minuto
        proxy_buffering off;
    }
}
```

```bash
ln -s /etc/nginx/sites-available/ollama /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
certbot --nginx -d ollama.tudominio.com   # añade HTTPS automáticamente
```

Comprobación desde tu ordenador:

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://ollama.tudominio.com/v1/models   # 401 (sin clave)
curl -s -H "Authorization: Bearer LA_CLAVE_GENERADA" https://ollama.tudominio.com/v1/models
```

---

## 4. Open WebUI

[Open WebUI](https://docs.openwebui.com) es un chat web con aspecto de ChatGPT: usuarios y roles, historial, documentos y asistentes propios. Se instala con Docker en el **mismo servidor** y habla con Ollama por `localhost`.

### Instalación

```bash
curl -fsSL https://get.docker.com | sh

docker run -d --network=host \
  -v open-webui:/app/backend/data \
  -e OLLAMA_BASE_URL=http://127.0.0.1:11434 \
  -e RAG_EMBEDDING_ENGINE=ollama \
  -e RAG_EMBEDDING_MODEL=nomic-embed-text \
  --name open-webui --restart always \
  ghcr.io/open-webui/open-webui:main
```

- Las variables `RAG_EMBEDDING_*` hacen que Open WebUI use Ollama para los embeddings en lugar de cargar su propio modelo en memoria. Con 8 GB de RAM se nota.
- La primera vez tarda unos minutos en arrancar. `docker logs -f open-webui` se queda «escuchando» el registro: eso no significa que esté colgado (sal con `Ctrl+C`).
- Para saber si ya está listo: `curl -s http://localhost:8080/health` debe devolver `{"status":true}`.

### Acceder desde tu ordenador (túnel SSH)

En un servidor pequeño **no publiques Open WebUI en Internet**: accede con un túnel SSH. Desde **tu ordenador** (no desde el servidor):

```bash
ssh -N -L 8080:localhost:8080 root@IP_DEL_SERVIDOR
```

El terminal se queda quieto sin mostrar nada: es normal, el túnel funciona mientras esté abierto. Abre **http://localhost:8080** en el navegador. **La primera cuenta que crees será la de administrador.**

> Si sale `Permission denied (publickey)`, usa la misma clave que usas normalmente para entrar al servidor: `ssh -i ~/.ssh/tu_clave -N -L 8080:localhost:8080 root@IP`.

### Dónde está cada cosa

| Pieza | Qué es | Dónde |
| --- | --- | --- |
| Modelos | Un modelo base con instrucciones, documentos y parámetros propios | Workspace › Models |
| Knowledge | Colecciones de documentos para consultar (se citan con `#`) | Workspace › Knowledge |
| Prompts | Plantillas de texto reutilizables (se insertan con `/`) | Workspace › Prompts |
| Skills | Instrucciones sobre cómo hacer una tarea (se activan con `$`) | Workspace › Skills |
| Tools | Código Python que el modelo puede ejecutar | Workspace › Tools |
| Functions | Plugins que cambian Open WebUI (Pipes, Filters, Actions) | Panel de administración |

> **Workspace › Models aparece vacío al principio.** Ahí solo salen los modelos *personalizados*. Los modelos de Ollama aparecen en el **selector de modelo** de un chat nuevo. Si el selector también está vacío, revisa **Admin Panel › Settings › Connections › Ollama API**: debe apuntar a `http://127.0.0.1:11434` y estar activada.

---

## 5. Un asistente fiable con un modelo pequeño

Lección aprendida en la demo: **con un modelo de 4B en CPU, buscar en documentos (RAG) no es fiable**. Si la búsqueda no encuentra el fragmento correcto, el modelo se inventa el dato (en nuestras pruebas, un teléfono que no existía).

La solución fiable: **poner la información dentro de las instrucciones del modelo**. Con un documento corto cabe entero, y el modelo siempre tiene el dato delante.

### Opción A · Con un Modelfile (disponible para cualquier aplicación)

Un **Modelfile** es una receta: indica el modelo base (`FROM`), los parámetros (`PARAMETER`) y las instrucciones del sistema (`SYSTEM`). Con él, Ollama crea un modelo nuevo con nombre propio. El de este repositorio está en [`config/Modelfile`](config/Modelfile):

```
FROM gemma3:4b
PARAMETER temperature 0
PARAMETER num_ctx 4096
SYSTEM """Eres el recepcionista virtual de la Casa Rural El Olivar.
Responde SIEMPRE en español, en 1-3 frases, usando SOLO los datos de la FICHA.
...
FICHA
- Alojamientos: ...
"""
```

**1. Lleva el Modelfile al servidor.** Elige una de estas tres formas:

```bash
# a) Clonar el repositorio en el servidor
git clone https://github.com/TU_USUARIO/ia-wordpress-ionos.git ~/ia-wordpress-ionos
mkdir -p ~/demo && cp ~/ia-wordpress-ionos/config/Modelfile ~/demo/

# b) Copiarlo desde tu ordenador (ejecútalo en tu ordenador, no en el servidor)
scp config/Modelfile root@IP_DEL_SERVIDOR:~/demo/Modelfile

# c) Crearlo a mano en el servidor y pegar el contenido
mkdir -p ~/demo && nano ~/demo/Modelfile
```

Si usas la opción b, crea antes la carpeta en el servidor con `mkdir -p ~/demo`.

**2. Comprueba que tienes el modelo base** (el de la línea `FROM`):

```bash
ollama list | grep gemma3   # si no aparece: ollama pull gemma3:4b
```

**3. Crea el modelo:**

```bash
ollama create recepcion-olivar -f ~/demo/Modelfile
ollama list                  # debe aparecer recepcion-olivar:latest
```

Es muy rápido: no descarga nada, reutiliza `gemma3:4b` y solo guarda las instrucciones y los parámetros.

**4. Pruébalo:**

```bash
ollama run recepcion-olivar "¿Hay algún teléfono de contacto?"   # 600 000 111
ollama run recepcion-olivar "¿Puedo llevar mi perro a la Casa Grande?"   # no, solo en El Pajar
ollama run recepcion-olivar "¿Tenéis wifi?"   # debe responder que no dispone de esa información
```

**5. Úsalo:** el modelo `recepcion-olivar` vive en Ollama. Aparece en el selector de modelos de Open WebUI (en un chat nuevo) y cualquier aplicación lo puede usar por la API:

```bash
curl -s http://localhost:11434/v1/chat/completions \
  -H "Content-Type: application/json" \
  -d '{"model":"recepcion-olivar","messages":[{"role":"user","content":"¿A qué hora es el check-out?"}]}' \
  | jq -r '.choices[0].message.content'
```

#### Ver, modificar o borrar el modelo

```bash
ollama show recepcion-olivar --modelfile    # el Modelfile completo
ollama show recepcion-olivar --system       # solo las instrucciones
ollama show recepcion-olivar --parameters   # temperatura, num_ctx…
```

Para **modificarlo**, edita el fichero y vuelve a crear el modelo con el **mismo nombre** (sustituye al anterior):

```bash
nano ~/demo/Modelfile
ollama create recepcion-olivar -f ~/demo/Modelfile
```

Si ya no tienes el fichero, recupéralo del modelo con `ollama show recepcion-olivar --modelfile > ~/demo/Modelfile`. Antes de volver a crearlo, cambia la línea `FROM`: el fichero recuperado apunta a una ruta interna (`FROM /usr/share/ollama/.ollama/models/blobs/sha256-…`); sustitúyela por `FROM gemma3:4b`.

Para **borrarlo**: `ollama rm recepcion-olivar` (el modelo base `gemma3:4b` no se borra).

> Para adaptarlo a tu alojamiento, cambia solo el bloque `FICHA`. Mantén la instrucción de responder «No dispongo de esa información…» cuando falte un dato: es lo que evita que el modelo se invente respuestas.

### Opción B · Desde Open WebUI (sin terminal)

En **Workspace › Models › +**:

| Campo | Valor |
| --- | --- |
| Modelo base | `gemma3:4b` |
| Indicaciones del sistema | Las instrucciones y la ficha (el bloque `SYSTEM` del [Modelfile](config/Modelfile)) |
| Parámetros avanzados | Temperatura `0` · `num_ctx (Ollama)` `4096` · `think (Ollama)` desactivado |
| Preguntas sugeridas | Cámbialas a «Personalizado» y añade 3-4 preguntas |
| Knowledge y Tools | Ninguno |

**Capacidades** (muy importante con modelos pequeños):

| Capacidad | Valor | Por qué |
| --- | --- | --- |
| Herramientas integradas | **Desactivada** | Si está activa, el modelo recibe herramientas de calendario y automatizaciones y se confunde |
| Intérprete de código, Terminal, Memoria | Desactivadas | Añaden instrucciones que no hacen falta |
| Contexto del archivo | **Activada** | Solo si adjuntas documentos: sin ella, su contenido no llega al modelo |
| Citas | Activada | Muestra de dónde sale la respuesta |

Este modelo solo existe dentro de Open WebUI: no lo pueden usar otras aplicaciones por la API.

### Por qué `gemma3:4b` y no otro

Las etiquetas de [ollama.com/search](https://ollama.com/search) indican capacidades **extra**; todos los modelos de chat siguen instrucciones.

- **Sin «thinking»:** responde directamente, sin razonar antes. En CPU, la diferencia es de segundos frente a más de un minuto.
- **Sin «tools»:** no se distrae intentando usar herramientas.
- **Con «vision»:** además entiende imágenes (útil para generar textos alternativos).

---

## 6. Conectar WordPress

Los dos plugins usan la **API compatible con OpenAI**, así que funcionan igual con Ollama y con el AI Model Hub.

| Campo | Ollama (tu servidor) | AI Model Hub (IONOS) |
| --- | --- | --- |
| URL base | `https://ollama.tudominio.com/v1` | `https://openai.inference.de-txl.ionos.com/v1` |
| Clave | La generada con `openssl` (paso 6) | Token del DCD (Token Manager) |
| Modelo | `gemma3:4b` | p. ej. `mistralai/Mistral-Small-24B-Instruct` |

> Para probar desde un WordPress local sin configurar Nginx, abre un túnel desde tu ordenador (`ssh -N -L 11434:localhost:11434 root@IP`) y usa `http://localhost:11434/v1` como URL, con cualquier texto como clave.

### Plugin «Chatbot Casa Rural» (`plugins/casa-rural-chatbot`)

Chat de recepción para un alojamiento rural.

1. Copia la carpeta en `wp-content/plugins/` (o súbela comprimida en **Plugins › Añadir nuevo › Subir plugin**) y actívala.
2. En **Ajustes › Chatbot Casa Rural**: URL, clave y modelo. Pulsa **«Probar conexión»**: muestra los modelos disponibles y avisa si el configurado no está.
3. Edita la **ficha del alojamiento**: es todo lo que sabe el asistente. Si un dato no está, responde con el mensaje que definas.
4. Inserta el chat con el shortcode `[casa_rural_chatbot]`.

Características: la clave nunca llega al navegador, temperatura 0 por defecto, tiempo de espera configurable (120 s por defecto), preguntas sugeridas como botones, límite de 20 preguntas cada 10 minutos por visitante, y solo acepta turnos de usuario y asistente en el historial.

Usa como modelo `gemma3:4b` (no `recepcion-olivar`): la ficha ya la envía el plugin.

### Plugin «Model Hub Chatbot» (`plugins/model-hub-chatbot`)

Chat genérico, pensado inicialmente para el AI Model Hub. Se configura en **Ajustes › Model Hub Chatbot** y se inserta con `[mhc_chatbot]`.

### Llamar a la API desde tu propio código

```php
// wp-config.php
define('OLLAMA_URL', 'https://ollama.tudominio.com');
define('OLLAMA_KEY', 'tu-clave-larga');

// En tu plugin
$res = wp_remote_post(OLLAMA_URL . '/v1/chat/completions', [
    'timeout' => 120,
    'headers' => [
        'Authorization' => 'Bearer ' . OLLAMA_KEY,
        'Content-Type'  => 'application/json',
    ],
    'body' => wp_json_encode([
        'model'    => 'gemma3:4b',
        'messages' => [['role' => 'user', 'content' => $prompt]],
    ]),
]);
if (!is_wp_error($res)) {
    $data = json_decode(wp_remote_retrieve_body($res), true);
    echo esc_html($data['choices'][0]['message']['content'] ?? '');
}
```

---

## 7. Si tienes un servidor más potente

Todo lo anterior sigue valiendo: mismos comandos, misma API. Cambia esto:

### Hardware y drivers (servidor con GPU)

En IONOS Cloud, la **Cloud GPU VM H200-S** tiene 1 GPU NVIDIA H200 con 141 GB de VRAM, 15 núcleos y 267 GB de RAM. Comprueba el precio y la disponibilidad en tu cuenta antes de crearla.

```bash
nvidia-smi                          # si no existe, instala el driver:
apt -y install ubuntu-drivers-common
ubuntu-drivers install --gpgpu
reboot
nvidia-smi                          # debe mostrar la GPU
curl -fsSL https://ollama.com/install.sh | sh   # instala Ollama después del driver
ollama ps                           # con un modelo cargado: «100% GPU»
```

### Qué cambiar

| | Servidor pequeño (esta guía) | Servidor potente |
| --- | --- | --- |
| Swap | 4 GB | No hace falta |
| `OLLAMA_NUM_PARALLEL` | `1` | `4` o más (cada petición en paralelo reserva memoria) |
| `OLLAMA_CONTEXT_LENGTH` | `4096` | `16384` o más (necesario para documentos largos y agentes) |
| `OLLAMA_MAX_LOADED_MODELS` | `1` | Sin definir (por defecto, varios modelos a la vez) |
| Configuración completa | [`ollama-override-8gb.conf`](config/ollama-override-8gb.conf) | [`ollama-override-gpu.conf`](config/ollama-override-gpu.conf) |
| Modelos | `gemma3:4b`, `qwen3:4b` | `qwen3:8b`, `qwen3:14b`, `gemma3:12b`, `gpt-oss:20b`; con una GPU grande, `llama3.3:70b` o `gpt-oss:120b` |
| Documentos (RAG) | Poco fiable: mejor la ficha dentro de las instrucciones | Fiable con modelos de 12B o más y `nomic-embed-text` |
| Razonamiento («thinking») | Mejor desactivado | Se puede dejar activo |
| Timeout de los plugins | 120 s o más | 30-60 s suelen bastar |
| Open WebUI | Por túnel SSH, para pocas personas | Publicado con HTTPS para todo el equipo |
| Agentes de código (`ollama launch`) | No caben | Posibles (contexto de 64.000 tokens o más) |

### Publicar Open WebUI para el equipo

1. Crea un subdominio (p. ej. `chat.tudominio.com`) y usa [`config/nginx-openwebui.conf`](config/nginx-openwebui.conf) (incluye el soporte de WebSockets que necesita Open WebUI). Después: `certbot --nginx -d chat.tudominio.com`.
2. Arranca Open WebUI **sin registro libre**: añade `-e ENABLE_SIGNUP=false` al `docker run`, y crea las cuentas desde el panel de administración.
3. Revisa en el panel qué modelos puede ver cada grupo de usuarios.

### Cuándo compensa el AI Model Hub en lugar de más servidor

- Uso variable o esporádico: pagas por tokens y no por horas de GPU.
- Modelos muy grandes que no caben ni en una GPU grande.
- Audio (Whisper), imágenes (FLUX), OCR o reranking sin montar nada.

Con la misma API puedes combinarlos: datos sensibles a Ollama, el resto al AI Model Hub.

---

## 8. Problemas frecuentes

| Síntoma | Causa | Solución |
| --- | --- | --- |
| `systemctl show ollama` no muestra las variables nuevas | El texto quedó debajo de «Edits below this comment will be discarded», o falta el `daemon-reload` | Escribe el fichero con `cat > … <<'EOF'` (paso 3) y reinicia |
| `docker logs -f open-webui` parece colgado | Es el modo «seguir»: espera nuevas líneas | `Ctrl+C` y comprueba con `curl -s http://localhost:8080/health` |
| `http://IP:8080` no carga | El puerto 8080 no está abierto (y no debe estarlo) | Usa el túnel SSH y abre `http://localhost:8080` |
| `Permission denied (publickey)` al abrir el túnel | El ordenador usa otra clave SSH | Añade `-i ~/.ssh/tu_clave` o autoriza tu clave en `/root/.ssh/authorized_keys` |
| Workspace › Models vacío | Ahí solo salen modelos personalizados | Los modelos de Ollama están en el selector del chat |
| El modelo habla de calendarios o automatizaciones | Herramientas integradas activas | Desactívalas en las capacidades del modelo |
| Responde con datos inventados | Modelo pequeño + búsqueda en documentos | Ficha en las instrucciones, temperatura 0 y un mensaje para «no lo sé» |
| Las respuestas tardan mucho | Modelo que razona («thinking») en CPU | `gemma3:4b`, o `think` desactivado |
| La primera respuesta tarda más | El modelo se está cargando en memoria | Normal; `OLLAMA_KEEP_ALIVE=30m` evita recargas |
| Error 401 desde WordPress | Clave distinta de la de Nginx | Revisa la clave del plugin y la línea `if ($http_authorization …)` |
| Error de timeout en WordPress | Respuesta lenta en CPU | Sube el timeout del plugin (120 s) y `proxy_read_timeout` en Nginx |
| `ollama ps` muestra «CPU» en un servidor con GPU | Driver NVIDIA no cargado | `nvidia-smi`, reinstala el driver y reinicia |
| El disco se llena | Muchos modelos descargados | `ollama list`, `ollama rm modelo`, `df -h` |

Registros de Ollama: `journalctl -u ollama -f`.

---

## 9. Seguridad: lo imprescindible

- **Nunca abras el puerto `11434` a Internet.** La API de Ollama no tiene contraseña.
- Delante de Ollama: **Nginx con HTTPS y una clave larga** (`openssl rand -hex 32`).
- En el firewall del DCD, abre solo `22`, `80` y `443`.
- **Las claves nunca van al navegador.** En WordPress, la llamada a la API se hace siempre desde PHP, en el servidor. No pases la clave al JavaScript con `wp_localize_script`.
- Open WebUI: túnel SSH en servidores pequeños; con HTTPS y registro desactivado si lo publicas.
- Tools y Functions de Open WebUI ejecutan código Python en tu servidor: instala solo los de fuentes de confianza.
- Revisa la licencia de cada modelo antes de usarlo con clientes. Tener los datos en tu servidor ayuda con el RGPD, pero sigue siendo un tratamiento de datos.

---

## 10. Enlaces

| Herramienta | Enlace |
| --- | --- |
| Ollama | [ollama.com](https://ollama.com) · [documentación](https://docs.ollama.com) |
| Biblioteca de modelos | [ollama.com/library](https://ollama.com/library) |
| Open WebUI | [docs.openwebui.com](https://docs.openwebui.com) |
| IONOS Cloud (DCD) | [docs.ionos.com/cloud](https://docs.ionos.com/cloud) |
| AI Model Hub | [docs.ionos.com/cloud/ai/ai-model-hub](https://docs.ionos.com/cloud/ai/ai-model-hub/ai-model-hub.md) |
| Docker | [docs.docker.com](https://docs.docker.com) |
| Nginx | [nginx.org](https://nginx.org) |
| Let's Encrypt | [letsencrypt.org](https://letsencrypt.org) |

---

Los plugins se distribuyen bajo licencia **GPL v2 o posterior**, como WordPress.
