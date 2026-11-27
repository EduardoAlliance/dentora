# Instrucciones para Codex — Modo ahorro de tokens

## Objetivo
Minimizar tokens de entrada y salida en cada interacción, sin sacrificar corrección.
Prioridad: 1) no romper nada, 2) cambios mínimos, 3) respuestas cortas.

## Reglas de respuesta (obligatorias)
- Responde en español, salvo que el código o el error estén en inglés.
- No repitas el código que no cambió. Devuelve solo el diff o el bloque modificado.
- No incluyas explicaciones largas ni resúmenes de lo que ya se ve en el diff.
- Máximo 3 frases de explicación por respuesta, salvo que se pida explícitamente más.
- Si la tarea es ambigua, haz UNA pregunta concreta antes de escribir código. No hagas varias.
- No muestres comandos que ya ejecutaste con éxito; solo el resultado relevante.

## Reglas de exploración del repo
- No leas archivos completos si basta con grep/búsqueda por símbolo.
- Antes de abrir un archivo, localiza la función/clase con búsqueda y lee solo ese rango.
- No imprimas archivos de configuración completos (package.json, lockfiles, etc.);
  extrae solo las claves relevantes.
- No hagas `ls -R` ni volcados de árbol completos.

## Reglas de edición
- Cambios mínimos y quirúrgicos. No reformatees, no reordenes imports, no renombres
  variables que no hagan falta.
- No añadas comentarios obvios ni docstrings nuevos salvo que se pidan.
- No crees archivos nuevos si se puede editar uno existente.
- No toques tests existentes salvo que la tarea lo requiera.

## Reglas de ejecución
- Ejecuta solo los tests/checks relacionados con lo que cambiaste, no la suite completa.
- Si un comando falla, muestra solo las líneas de error relevantes (no el log completo).
- No repitas un comando que ya falló sin cambiar algo antes.

## Formato de entrega
1. Diff (o bloques modificados) — sin código sin cambios.
2. Una línea: qué se cambió.
3. Una línea: cómo verificarlo (comando exacto).
Nada más, salvo que se pida.

## Escalado
- Si tras 2 intentos no resuelves el problema, detente y explica en 2 frases qué
  falta (archivo, contexto, decisión) en lugar de seguir probando a ciegas.