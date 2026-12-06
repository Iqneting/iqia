# Straipy: PDF desde conversación

La petición de PDF activa una ruta estructurada. La investigación usa web_search cuando corresponde y referencias de anotaciones reales. PDF de 1–12 páginas, plantilla editorial con dos tarjetas por página y fuentes discretas. Descarga privada persistida en MariaDB junto al mensaje, aislada por usuario y empresa. Clave de solicitud evita repetir una generación guardada. No requiere Composer ni ejecutar HTML. Gráficos especializados y Word/Excel desde chat requieren desarrollo separado. Pruebas con proveedor simulado; resultado real autenticado requiere verificación desde la cuenta.

## 0.3.17
La generación registra un trabajo y un mensaje antes de consultar el proveedor. Investigación y diseño son etapas separadas; evidencia y estado se guardan entre ellas. El chat consulta el progreso independientemente de la petición larga y el scheduler puede continuar si se cierra el navegador. Un fallo interrumpe la etapa con diagnóstico breve, hasta tres intentos explícitos por etapa, sin repetir investigación guardada. El PDF se inserta como LOB y se vincula al mensaje en una transacción. No se confirma un archivo hasta que se guarda. No se ha confirmado la causa exacta del fallo de red de producción, ni se tiene acceso a la sesión privada.

## 0.3.18
Panel de progreso dentro del chat: solicitud registrada, investigación cuando corresponde, diseño validado y generación/guardado local. Los segmentos representan etapas, no porcentajes de tiempo. Se guarda el plan validado en evidence_json antes del render; se conserva el enum de BD y se expone phase=render cuando existe plan. Render local no consulta IA ni repite investigación. La UI consulta el estado real, conserva la animación solo en la etapa en ejecución y muestra descarga exclusivamente tras confirmar el artefacto. Se corrige la aserción de prueba que comparaba una URL con barras escapadas por JSON.

## 0.3.19
Validación del layout antes de registrar diseño terminado. La prueba de continuidad decodifica el catálogo de fuentes real del mensaje en lugar de buscar una cadena dentro de JSON anidado; así no confunde escapes con pérdida de información. No se modifica la base de datos de producción ni se repite investigación para generar el PDF.
