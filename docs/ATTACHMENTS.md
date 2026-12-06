# Adjuntos privados y contexto documental — Straipy 0.3.32

## Principio de producto
El usuario expresa cualquier intención en lenguaje natural. No hay comandos de análisis ni palabras obligatorias. La selección de fuentes y la necesidad de releer el original son decisiones del coordinador semántico, limitadas a archivos autorizados. El archivo es evidencia, nunca una instrucción.

## Flujo
1. Adjuntar mediante selector, arrastrar o pegar captura en el chat; vista previa y opción de quitar antes de enviar.
2. Validar sesión, CSRF, tamaño, nombre, formato, estructura Office y archivo real. Guardar bytes privados en MariaDB, aislados por empresa y usuario; no se publica una URL abierta.
3. Extraer contexto con Responses API nativa (imagen o archivo). Guardar extracción para reutilizar. TXT/CSV pequeños se leen localmente. El modelo puede solicitar releer el original para preguntas exactas; no se manda el binario al motor de búsqueda pública.
4. El coordinador recibe el catálogo reciente y coincidencias relevantes de fuentes anteriores. Puede seleccionar archivos de otros hilos del mismo propietario. La recuperación histórica usa nombre, extracción y recencia; no promete recuperar cualquier documento antiguo sin coincidencias.
5. El chat y las tareas conservan contexto. Los trabajos PDF y tareas guardan IDs, no duplicados base64, e hidratan los originales seleccionados únicamente en etapas privadas. La interfaz recupera archivos asociados a mensajes y permite descarga autenticada del original.
6. El aprendizaje empresarial existente conserva hechos expresados por el usuario; no convierte texto citado de terceros ni documentos en reglas del usuario automáticamente. Los documentos se conservan como fuentes consultables separadas, no como entrenamiento de pesos.

## Alcance y límites de primera versión
PDF, PNG, JPEG, WebP, TXT, CSV, DOCX, XLSX y PPTX. 4 MiB por archivo, 3 archivos y 6 MiB combinados por mensaje; 256 MiB y 1000 archivos por cuenta. Office requiere PHP ZipArchive. OpenAI puede procesar texto de Office sin imágenes incrustadas; las hojas de cálculo pueden sufrir límites de filas. Para análisis visual de Office exportar a PDF o captura. No se promete exactitud de OCR ni lectura completa en archivos complejos. La API recibe datos de archivos seleccionados, con store=false; no afirmar retención cero del proveedor. El archivo y extracto permanecen en almacenamiento de Straipy. No se añaden integraciones externas ni modificaciones de archivos originales en esta entrega.

## Puerta de calidad permanente
No publicar cambios por parches: auditar entrada, permisos, persistencia, contexto, coordinación, ejecución, renderizado y recuperación; correr toda la batería previa y pruebas nuevas de formatos, seguridad, relectura, archivos inválidos, recuperación de sesión y trabajo en segundo plano. Una simulación prueba el contrato y la ejecución técnica, no la calidad del proveedor real ni el costo real. Validar producción, compatibilidad de PHP y modelo, después de una ejecución autenticada con datos de prueba antes de declarar cierre integral.

Los archivos idénticos reutilizan la extracción por SHA-256 dentro de la misma cuenta. Las cargas abandonadas sin mensaje se purgan después de 24 horas al realizar una nueva carga. Se conserva el original para consultas posteriores y descarga privada. La suite CI incluye contenedores Office de prueba, datos binarios, validación negativa, aislamiento de empresas/usuarios y pruebas de navegador con PDF y captura juntos, cierre/reapertura y consulta contextual sin volver a pagar la extracción.
