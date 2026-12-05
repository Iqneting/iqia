# IQIA 0.3.6 — Consolidación del motor
## Iniciativa y adaptación
El motor selecciona señales explícitas y transitorias de reparación, preocupación o urgencia. No diagnostica emociones ni guarda perfiles emocionales. Solo sugiere riesgos u oportunidades directamente relacionados cuando la solicitud admite iniciativa; no agrega sugerencias a respuestas de formato estricto. La decisión sigue estando a cargo del usuario cuando implica compromisos externos.
## Experiencias
La recuperación de resultados reportados normaliza acentos y excluye términos genéricos, recuerdos retractados y hechos sin coincidencia temática. La memoria no implica causalidad ni entrenamiento de pesos.
## Autonomía
El trabajador CLI unificado `scheduler.php` procesa una etapa de tareas, un lote de aprendizaje y, dentro de su presupuesto, una evaluación pendiente. Usa bloqueos MariaDB y guarda la última actividad y los errores. Solo ejecuta las evaluaciones automáticamente en la instalación de una empresa. Para ejecución con la aplicación cerrada se requiere un cron real de Hostinger cada cinco minutos con la ruta privada del servidor a `public_html/scheduler.php`. El acceso HTTP al trabajador está deshabilitado. No se ha podido activar ni verificar ese cron desde GitHub. No programar simultáneamente los cron anteriores si se utiliza el unificado.
## Validación
CI ejecuta pruebas de sintaxis, motor de decisiones, aprendizaje, tareas, evaluación y estrés/concurrencia en MariaDB ficticia. La suite privada del modelo real conserva 16 escenarios, incluyendo seis nuevas pruebas; los anteriores no se repiten. Requiere la sesión del propietario o un cron activo. Las pruebas del evaluador y de los proveedores simulados no equivalen a una puntuación de inteligencia real.
