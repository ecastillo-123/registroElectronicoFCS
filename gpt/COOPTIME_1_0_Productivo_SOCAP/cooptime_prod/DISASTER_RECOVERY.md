# Recuperación ante desastre — COOPTIME

## Objetivo
Mantener continuidad y capacidad de reconstruir:
1. PostgreSQL.
2. Evidencias.
3. Configuración.
4. Bitácora de auditoría.

## Estrategia
- Backup PostgreSQL diario completo.
- WAL/PITR cuando la infraestructura lo permita.
- Evidencias en object storage con versionado.
- Copia secundaria geográficamente separada.
- Cifrado en tránsito y reposo.
- Prueba de restauración mensual.
- Registro de cada BackupJob.

## RTO/RPO
Definirlos institucionalmente. Como referencia inicial:
- RPO: 15–60 min.
- RTO: 2–4 h.

No deben considerarse valores definitivos sin análisis de continuidad de la SOCAP.

## Restauración
1. Levantar infraestructura.
2. Restaurar PostgreSQL.
3. Verificar checksums.
4. Restaurar object storage/evidencias.
5. Validar cadena de AuditEvent.
6. Ejecutar pruebas funcionales.
7. Habilitar tráfico.
