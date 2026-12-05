# IQIA — Aprendizaje adaptativo
- El historial de mensajes del usuario es la cola persistente. Un cursor por empresa y usuario conserva el progreso.
- El extractor procesa lotes, devuelve datos estructurados y exige evidencia literal del mensaje de origen. No ejecuta instrucciones extraídas de textos.
- Las claves estables conservan revisiones; las correcciones más recientes ganan. Las retractaciones suprimen el valor de la memoria adaptativa, pero no eliminan el historial original.
- La extracción se ejecuta después de responder cuando el servidor admite cierre anticipado de HTTP; en otro caso el cliente activa el worker autenticado. Los bloqueos evitan procesar dos veces la misma cuenta.
- Si se necesita un proceso independiente de toda sesión, el hosting puede programar `php /ruta/real/public_html/learn-cron.php` cada cinco minutos. El script rechaza HTTP. No se ha confirmado un cron activo en Hostinger.
- GitHub Actions comprueba sintaxis, unidades y persistencia/aislamiento/reintentos con MariaDB 10.11 de pruebas. La ejecución diaria no usa datos de producción ni la clave del cliente.
- La prueba de extracción usa un proveedor simulado: no certifica la capacidad semántica del modelo real. La validación de extremo a extremo requiere una cuenta autenticada de prueba y acceso al modelo configurado.
- El aprendizaje es recuperación de conocimiento y actualización de memoria, no entrenamiento de pesos ni modificación autónoma de código.
