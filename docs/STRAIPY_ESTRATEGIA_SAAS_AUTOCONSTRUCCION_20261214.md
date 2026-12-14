# Straipy — estrategia SaaS, voz y autoconstrucción empresarial
Fecha: 2026-12-14 | Estado: propuesta de producto y arquitectura; no implementación.

## 1. Visión acordada
Straipy es una inteligencia empresarial de uso general que construye su entorno de trabajo conforme comprende las necesidades del usuario. No es un generador de aplicaciones independientes ni exige saber qué es un CRM, ERP, módulo o base de datos. El usuario describe hechos y objetivos de su negocio, no instrucciones de programación. El sistema infiere las estructuras necesarias, las conecta, las reutiliza y ofrece interfaces manuales además de voz y texto.

Ejemplo: «Pancho compró $500 y quedó debiendo $200». Straipy infiere cliente, venta, pago de $300 si el contexto confirma que el resto fue pagado, y saldo pendiente de $200; crea o reutiliza estructuras de clientes, ventas y cobranza. Si hay ambigüedad pregunta únicamente lo imprescindible. «Quiero guardar una nota sobre Pancho» permite incorporar notas si faltan y registrar el dato. No inventar información ni duplicar clientes, módulos u operaciones.

## 2. Punto de partida y prioridad inmediata
Conservar el motor cognitivo actual de IQIA/Straipy, incluyendo investigación web, lectura de documentos, memoria, análisis, generación de documentos y ejecución de tareas, según lo reportado por el propietario. Verificar cada capacidad y las ramas existentes antes de tocar código; no asumir que todos los componentes están desplegados o estables.
La prioridad es lanzar un SaaS funcional con el motor actual, sin esperar a terminar la visión completa:
- Registro real, autenticación, empresas/espacios de trabajo, usuarios, roles y aislamiento de datos.
- Conversación de voz bidireccional en tiempo real, además del chat actual, reutilizando el mismo contexto y herramientas autorizadas. Evaluar WebRTC y credenciales efímeras emitidas por backend; nunca exponer secretos al navegador.
- Panel de administración de IQneting: clientes, suscripción, consumo por empresa, costos, cuotas, estado y auditoría.
- Conservar carga de documentos y ligas, investigación, memoria y generación de documentos.
- Suscripción única integral con límites de consumo transparentes; operación manual sin llamadas al modelo. Precio y cuotas sujetos a mediciones reales; desarrollos específicos aparte.
- Tareas programadas persistentes, correo y redes sociales como evolución; verificar capacidades existentes, permisos, APIs y ejecución en segundo plano sin depender de una pestaña abierta.

## 3. Arquitectura de autoconstrucción (propuesta)
Usar una extensión del motor existente, no una segunda IA ni generación de código arbitrario por interacción.
1. Intérprete de necesidades: recibe voz/texto y contexto mínimo; detecta intención, entidades, acciones, necesidades de interfaz, ambigüedades y capacidades faltantes. Devuelve un plan declarativo estructurado y validable.
2. Motor de estructuras: catálogo de entidades, campos tipados, relaciones, estados y reglas versionadas por empresa. Preferir metadatos y plantillas reutilizables sobre creación de tablas físicas por instrucción. Evaluar MariaDB y aprovechar el almacenamiento actual. Reutilizar estructuras equivalentes; migraciones compatibles, reversibles cuando proceda, y sin pérdida de registros.
3. Motor visual: renderiza formularios, tablas, fichas, paneles, catálogos y páginas con componentes profesionales responsivos. Plantillas visuales reutilizables; identidad comercial, fotos, colores y jerarquía. El usuario opera manualmente sin IA.
4. Motor de publicación: borrador, previsualización, aprobación inicial y publicación de una vista pública con URL estable, QR, revisión/versionado, actualización y despublicación. Exponer únicamente campos explícitamente públicos; nunca datos privados, costos internos o memoria de la empresa.
5. Motor de acciones: ejecuta operaciones tipadas (crear cliente, registrar venta/pago, tomar pedido, agendar cita, actualizar precio, etc.) con validación, permisos, transacciones, idempotencia, trazabilidad y confirmaciones proporcionales al riesgo. La IA decide; el software ejecuta.
6. Conectividad/autonomía: adaptadores de correo, redes, WhatsApp y tareas persistentes con autorización, límites, reintentos controlados, historial y cancelación. Distinguir enlace a WhatsApp de una integración API real.
7. Voz: canal de entrada/salida del mismo motor; utilizar herramientas operativas del backend, no permitir acceso directo a bases de datos desde el modelo o cliente web.

Flujo: entrada natural → router económico → recuperar contexto relevante y catálogo de capacidades → plan estructurado → validar permisos y reglas → crear/reutilizar estructuras → ejecutar → renderizar/publicar si corresponde → confirmar resultado real. Si falta información esencial, solicitarla. Operaciones irreversibles, sensibles o con efecto externo requieren controles apropiados.

## 4. Primer piloto de publicación universal: restaurante
El usuario se registra, carga PDF, imágenes, documentos, precios o URL de su restaurante y dice: «Quiero que mis clientes vean lo que vendo y hagan pedidos».
- Extraer platillos, categorías, precios, moneda, fotos autorizadas y otros datos relevantes; respetar permisos de acceso y verificar información faltante o contradictoria.
- Generar menú digital de alto impacto, adaptable a móvil, con identidad del negocio. Vista previa y publicación en una URL pública estable, compartible y con QR.
- Panel público con tres canales: chat de texto, llamada por internet con IA en tiempo real (sin número telefónico tradicional) y WhatsApp (enlace inicialmente; automatización API solo si se configura).
- La IA pública consulta únicamente el menú autorizado y disponibilidad; toma pedido, calcula total mediante backend, confirma con cliente y registra una orden real. El personal recibe la orden en su pantalla, puede actualizar estado y atender manualmente. No prometer pagos, entregas o integraciones no implementadas.
- El propietario puede decir «sube el precio de los tacos a $35»; identificar producto, validar autorización, actualizar datos y reflejar cambios en la misma URL conforme a su política de publicación.
- Reutilizar el mismo motor para catálogos de comercio, propiedades, servicios, citas y otros giros. No crear una aplicación distinta por cliente.

## 5. Economía técnica y seguridad
IA únicamente para interpretación, extracción, síntesis y decisiones no deterministas. Router barato, contexto selectivo, caché, recuperación de capacidades ya creadas, modelos avanzados solo cuando sean necesarios. Renderizado, cálculos, persistencia, validaciones y CRUD a cargo del software. Registrar tokens, minutos de voz, búsquedas y herramientas por empresa, con presupuestos y alertas. Medir facturación real, costos de voz y tareas autónomas antes de fijar precio comercial.
Aislamiento multiempresa en cada operación y consulta; secretos exclusivamente en backend; límites de solicitudes y voz; auditoría; protección frente a instrucciones maliciosas en documentos/URLs y solicitudes públicas; validar URLs para evitar acceso a red privada; no publicar contenido sin autorización; minimización de datos y retención configurables.

## 6. Secuencia recomendada de implementación
- Fase 0: inventario técnico de ramas, rutas, autenticación, memoria, herramientas, almacenamiento, métricas, voz y tareas existentes; pruebas base y mapa de puntos de extensión. Registrar hallazgos reales y brechas.
- Fase 1: SaaS mínimo, registro real, aislamiento, voz integrada al motor actual, control de consumo y panel de administración. Prueba de dos empresas independientes y regresión de funcionalidades actuales.
- Fase 2: contratos de acciones y metadatos, componentes visuales y publicación universal; piloto de restaurante con fuentes y URL/QR.
- Fase 3: chat y llamada pública, pedidos reales, pantalla operativa, cambios de precio por voz y edición manual. Pruebas de consistencia, duplicados, permisos, latencia, costos y fallos.
- Fase 4: autoconstrucción implícita de clientes/ventas/cobranza y evolución de estructuras; generalización a otros giros, integraciones y autonomía persistente.
- Desarrollar en rama independiente, con migraciones controladas, pruebas y despliegue solo después de validar. No eliminar ni sustituir funciones actuales. La documentación no confirma implementación ni despliegue.

## 7. Criterios de aceptación del piloto
1. Dos empresas se registran y no pueden acceder a información de la otra.
2. Voz y texto ejecutan la misma operación autorizada y comparten contexto permitido.
3. Cargar un menú real desde un documento o una URL genera un borrador editable con datos verificables; publicar produce URL y QR funcionales.
4. Un cliente público puede consultar y pedir por chat o voz; se crea exactamente una orden confirmada en el panel de personal.
5. Actualizar un precio autorizado por voz o manualmente se refleja en la misma URL sin perder datos.
6. Operación manual sin llamadas de IA; medir costos reales por conversación, voz y tarea.
7. Las funciones de investigación, documentos y memoria existentes conservan su comportamiento.

## 8. Instrucción para retomar en otro hilo
«Retoma IQIA/Straipy en Iqneting/iqia. Lee docs/STRAIPY_ESTRATEGIA_SAAS_AUTOCONSTRUCCION_20261214.md. Audita la implementación y ramas reales antes de modificar. Prioriza conectar voz al motor actual y habilitar el SaaS con registros reales. Después implementa el motor universal de publicación con piloto de restaurante y evoluciona hacia autoconstrucción implícita. No dupliques motores, no inventes funcionalidades existentes y no reemplaces el núcleo. Documenta avances, pruebas, costos y pendientes en GitHub».
