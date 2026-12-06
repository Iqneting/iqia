# Arquitectura económica de Straipy (0.3.33)

## Objetivo y criterio de aceptación
Menor costo por resultado correcto, no menor inteligencia ni límites artificiales. Un trabajo cotidiano no necesita una investigación extensa. Una investigación compleja mantiene su alcance, evidencia, revisión y posibilidad de profundizar. No atribuir disminuciones de saldo a una solicitud sin conciliación del proveedor.

## Flujo completo
- Coordinador semántico decide alcance, perfil de ejecución, necesidad de memoria y esfuerzo; no usa palabras clave como intención.
- Consulta pública autónoma: un trabajo persistente ejecuta búsqueda y respuesta en una llamada; el guardado y la interfaz no requieren síntesis de pago. Si no hay fuentes citadas, se informa que no se pudo comprobar; puede solicitarse más profundidad. El asunto público no incluye el historial privado. Las consultas mixtas, decisiones y documentos conservan el proceso amplio.
- Contexto proporcional: conversación reciente, recuperación relevante o contexto extendido según dependencias semánticas; sin truncar globalmente la capacidad de razonar. Las investigaciones profundas conservan el razonamiento configurado y los checkpoints.
- Mantener caché de documentos e investigaciones cuando se integren adjuntos. No repetir consultas sólo para regenerar la presentación.
- Todas las entradas antiguas de cron se redirigen al planificador compartido; los trabajadores de aprendizaje comparten la misma condición de lote/antigüedad bajo bloqueo. El cursor y los registros existentes permanecen.
- Medición: cada intento se registra con ID de solicitud, operación, modelo, tokens de entrada, salida, caché y razonamiento, llamadas de búsqueda, resultado e ID del proveedor cuando está disponible. Los trabajadores correlacionan por request_key persistente. Los datos del proveedor se conservan como números sin almacenar prompts en el ledger. Las solicitudes de mantenimiento o evaluación previas pueden no tener correlación.
- No inventar tarifas del modelo. Conciliar la telemetría por intervalo/modelo con el panel de Usage/Costs; los tokens de caché y razonamiento son subconjuntos, no sumarlos nuevamente. Las llamadas sin uso reportado son inciertas.
- Modelo auxiliar opcional ya existente: validar acceso y medir calidad antes de asignarlo; no reemplazar automáticamente el modelo principal ni asumir un SKU. Próxima fase: configuración y tarifas verificadas, pruebas comparativas con datos reales.
- La versión 0.3.32 de adjuntos sigue en su rama independiente hasta aprobar sus pruebas. No mezclar cambios no validados.

## Pruebas y puerta de producción
Pruebas de regresión existentes más consulta local sin investigación extensa, recuperación del resultado tras cerrar el navegador, correlación de consumo desde la ruta hasta el trabajador, privacidad, aprendizaje agrupado por todas las entradas. Los proveedores simulados verifican arquitectura y número de llamadas, no calidad ni dólares facturados. No declarar porcentaje de ahorro sin comparación real de solicitudes equivalentes con métricas del proveedor.

Una consulta directa sin fuentes citadas no se considera satisfactoria: conserva el primer intento y amplía a una estrategia de búsqueda distinta. Se agregan recibos idempotentes para solicitudes guardadas; una retransmisión con la misma clave recupera el resultado sin volver a consumir API. El chat directo guarda mensaje y recibo en una transacción; trabajos persistentes conservan su clave propia, aunque aún existe una ventana de fallo entre su commit y el recibo HTTP.
