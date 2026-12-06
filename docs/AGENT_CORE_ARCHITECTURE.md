# Straipy — arquitectura de agentes y estabilidad
Fecha: 2026-12-06. Base: a29550e27d93ee3e0adc6b1b3c1a980a1687883a (0.3.24). Diseño propuesto, no implementado en producción.

## Referencias y alcance
Se estudió la documentación pública de Manuel de León (Sinergéticos):
- https://manueldeleonm.com/recursos/oficina-virtual-ia/
- https://manueldeleonm.com/recursos/equipo-de-agentes-para-tu-negocio/

El patrón útil es especialización mediante instrucciones versionadas, coordinación, transferencia de resultados, revisión y control de gasto. Su ejemplo usa Codex, Claude y OpenRouter; es una guía didáctica, no evidencia de disponibilidad industrial. No se copia código externo ni se añade proveedor sin autorización. Se conserva OpenAI, PHP/MariaDB, diseño, chat, archivos y datos de Straipy.

## Diagnóstico comprobado por inspección
1. orchestrator.php usa expresiones regulares para activar búsqueda. La expresión busca(?:r|me)? no incluye búscame con acento; la petición real «A ver búscame información de la empresa arte taco tacos de canasta» no coincide con esa regla. El modelo puede responder que no tiene búsqueda porque no recibe la herramienta.
2. pdf-engine.php: iqia_pdf_research sustituye todo input por el último mensaje. La continuación «Haz una investigación profunda» pierde su referente. El contexto sí existe en chat.php antes de llegar a esa función.
3. La investigación exige salida completed, texto y citas en cada bloque. La ausencia de citas o respuesta incompleta se convierte en error genérico, aunque hay que distinguir evidencia insuficiente, tema ambiguo, proveedor interrumpido y ausencia real de resultados. La captura no determina cuál ocurrió.
4. Las consultas normales, decisiones, investigación persistente, tareas y archivos no comparten un contrato de ejecución único. Los mecanismos ya existentes de persistencia, bloqueo, reintento y PDF son reutilizables; no se deben duplicar.
5. CI con proveedor simulado no prueba la disponibilidad real ni la calidad de búsquedas. El marcador release.json no prueba el flujo autenticado.

## Arquitectura objetivo
Un coordinador recibe el mensaje y contexto reciente. Produce un contrato validado: objetivo, tema resuelto, requisitos, necesidad de fuentes externas, profundidad, tipo de entregable, restricciones y pasos. La clasificación semántica se combina con reglas deterministas de seguridad y capacidades disponibles; las palabras clave son apoyo, no puerta única. Saludos y operaciones locales no requieren búsqueda. Un seguimiento conserva el referente anterior; si no puede resolverse, pide una aclaración concreta. No trasladar indiscriminadamente el historial privado a consultas públicas.

Módulos especializados, no agentes simultáneos por defecto:
- Coordinador: resuelve intención, dependencias, contexto, límites y modalidad.
- Investigador: consulta herramientas reales, registra evidencia por bloque con procedencia y fechas cuando existan. No sustituye una búsqueda por un enlace genérico ni inventa resultados.
- Analista: organiza evidencia, identifica discrepancias y separa hechos, estimaciones y vacíos.
- Documental: genera entregables desde evidencia guardada, comprueba formato, cantidad de páginas, imágenes y archivo íntegro.
- Verificador: comprueba requisitos, coherencia, citas y estado real del entregable; devuelve defectos concretos al módulo correspondiente. Usar validación determinista antes que llamadas adicionales.
- Presentación: chat breve y natural; tarjeta de investigación y modal, archivos reales descargables. La futura voz reutiliza el mismo coordinador.

## Contrato de ejecución
Una ejecución persistente por solicitud con identificador, empresa, usuario, conversación, tipo de salida, versión de habilidad, plan, etapas, intentos, referencias, presupuesto, estado y resultado. Reutilizar tablas existentes mediante migraciones compatibles o adaptadores, sin eliminar registros.
Estados explícitos: registrada, aclaración necesaria, lista, ejecutando, esperando recuperación, parcial con evidencia, completada, fallo recuperable, fallo definitivo. No marcar completada antes de confirmar persistencia.
Bloqueo/lease y control de concurrencia. Una operación remota incierta no se repite indefinidamente. Reintentos acotados con espera, clasificación de cuota, autenticación, errores de transporte, evidencia incompleta y datos inválidos. Registrar métricas sin claves, contenido sensible ni credenciales. Limitar consumo por encargo. Guardar fuentes antes de síntesis; si una fase posterior falla, conservar evidencia y ofrecer salida parcial claramente marcada. Si no hay fuentes, no presentar hechos como verificados.
Adaptadores de proveedor y herramientas con capacidades declaradas. No añadir Google Places, OpenRouter ni otros cargos como requisito de esta etapa. Si el usuario deshabilita internet, respetarlo.

## Implementación y puerta de publicación
Trabajar en esta rama, conservar main y datos. Primero consolidar coordinador y resolver contexto; luego adaptar los caminos existentes a un contrato y validadores comunes. Integrar revisión de resultado y observabilidad; evitar llamadas redundantes. Mantener contratos actuales de chat y PDF. No lanzar cada modificación a producción. Validar en entorno aislado y entregar una única versión coherente.

Criterios de aceptación (casos de regresión en research-regression-cases.json):
- «búscame» con acentos, errores comunes, entidades, solicitudes implícitas y seguimientos conservan la intención correcta.
- Continuaciones retoman el asunto, no investigan literalmente instrucciones vagas ni un tema anterior no relacionado.
- Consulta sin internet, saludo, cálculo y redacción no disparan búsquedas innecesarias.
- Pérdida de red y proveedor incompleto conservan evidencia y muestran estado real; no se repiten cobros sin control.
- Cuota y credenciales fallidas detienen el ciclo; jamás se generan fuentes ficticias.
- Investigación normal y profunda, PDF con y sin imágenes, tarjeta/modal, recarga, privacidad por empresa y usuario siguen funcionando.
- Verificar JavaScript y PHP, integración MariaDB, archivos reales en lector, recarga y concurrencia.
- Prueba autenticada con proveedor real en entorno de pruebas autorizado, costo acotado, sin datos reales de clientes. Pruebas simuladas por sí solas no autorizan afirmar estabilidad de producción.
- No cambiar DNS, hosting, credenciales, modelo ni voz hasta que el núcleo pase las comprobaciones.

## Límites actuales
La guía pública no contiene una solución lista para instalar en Straipy. No se ha inspeccionado el repositorio externo de skills porque el acceso público devolvió error. Esta rama documenta el rediseño y casos de aceptación; todavía no modifica la ejecución. Se requiere acceso a entorno autenticado para certificación real. No se promete disponibilidad absoluta de servicios externos.

## Implementación inicial en rama de arquitectura
Referencia primaria: guía pública de Manuel de León, secciones 4–7: habilidades separadas, descripción, cadena de entregables, revisión y control de consumo. Se crean cinco SKILL.md locales originales; el coordinador produce un contrato JSON validado, y la investigación recibe el asunto resuelto en vez de solo la última frase. La selección semántica usa el proveedor configurado, sin instalar OpenRouter ni copiar la interfaz de OficinaIA. OficinaIA V61.5 (cbed4345f187d4a9bf7e72ccfd1c59c35323b9ab) confirma un patrón útil de etapas persistentes, pero su QA real falló. No se porta su índice público ni se declara disponible. Pendiente: recuperación de evidencia parcial, presupuesto agregado, integración real y puerta de publicación. Producción permanece intacta.

## Prioridad semántica del chat
El contrato del coordinador ahora incluye modo y revisión. La decisión semántica reemplaza la clasificación léxica del chat, incluso si la frase contiene palabras de búsqueda o edición. Las restricciones explícitas, validación del asunto público y presupuesto permanecen en código. Si el planificador no devuelve un contrato válido, el chat conserva razonamiento contextual sin habilitar búsqueda por palabras clave. Las rutas explícitas de tareas y PDF y otros ejecutores todavía requieren consolidación; no se afirma autonomía integral. Las pruebas nuevas usan proveedor simulado; falta evaluación autenticada real.

## Investigación autónoma y revisión de suficiencia (candidato 0.3.26)
Todos los turnos de chat que requieren evidencia externa, incluidas decisiones, usan el mismo trabajo persistente. El modelo evalúa la evidencia después de cada búsqueda, decide una nueva consulta pública o termina si es suficiente o no hay más vías útiles. Tres rondas como máximo, cada una con revisión separada y evidencia persistente. No se fuerza un número de fuentes. Sin fuentes no se afirma verificación. Se muestran vacíos y se conservan los conteos al finalizar. Las tareas explícitas y el reconocimiento de entregables aún tienen ejecutores propios; no se declara autonomía universal ni disponibilidad de herramientas no integradas. Validación real autenticada pendiente.

### Consolidación de ejecutores
Las tareas persistentes nuevas también utilizan el mismo ciclo de evidencia y evaluación que chat y PDF, con checkpoints independientes. El contexto privado se separa de la consulta pública. Se conservan compatibilidad y pruebas de trabajos antiguos. Una operación interrumpida en las tareas nuevas se pausa antes de repetir una llamada incierta. No se añaden proveedores ni herramientas externas de escritura.

## Regla obligatoria: autoridad semántica (0.3.31)
Se prohíben listas de frases, palabras clave o regex para determinar intención, seleccionar herramientas, formato, tono, memoria o crear tareas. Un único contrato estructurado del modelo interpreta el mensaje, contexto, restricciones, objetivo, herramientas y parámetros. El backend acepta exclusivamente capacidades implementadas, valida tipos, permisos, límites técnicos, procedencia, persistencia y resultado. No existe fallback de activación por palabras si el planificador falla. Regex para validación de seguridad, formatos técnicos, extracción de enlaces y tokenización de búsqueda interna no son clasificadores de intención. El usuario puede expresarse libremente. Los resultados simulados prueban el contrato y ejecución, no la comprensión del modelo real; ésta requiere una batería independiente con el proveedor real, sin afirmar que se realizó si falta acceso o saldo. Los cambios no deben degradar funciones actuales.

La batería de navegador incorpora un encargo contextual posterior al resultado, descarga autenticada del PDF, inspección de páginas y resaltado real, y confirma que no se repitan búsquedas. El proveedor de CI devuelve contratos por escenario, no por coincidencias de palabras. La prueba de comprensión del proveedor real debe distinguirse de las pruebas de ejecución.
