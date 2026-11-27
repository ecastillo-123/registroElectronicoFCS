# COOPTIME 1.0 institucional

**COOPTIME — Sistema de Gestión y Registro Electrónico de la Jornada Laboral**  
**Control · Trazabilidad · Evidencia · Auditoría**

Starter de aplicación institucional basado en Next.js + React + PostgreSQL + Prisma.

## Incluye FASE 2

1. Módulos visuales completos de navegación institucional.
2. CRUD de trabajadores con baja lógica.
3. Catálogo de sucursales.
4. Jornadas y horarios.
5. Calendario laboral.
6. Motor de cálculo de jornada.
7. Motor de horas extraordinarias.
8. Solicitudes formales de corrección.
9. Flujo de autorización.
10. Expediente electrónico.
11. Modo Exhibición de solo lectura.
12. Modelo de firma/acuse mediante SignatureReceipt.
13. Evidencias con SHA-256.
14. Dashboard Dirección.
15. Dashboard RH.
16. Dashboard Auditoría.
17. Catálogo de dispositivos.
18. Arquitectura de adaptadores por fabricante.
19. Importación masiva CSV.
20. PDF y Excel.
21. MFA preparado en modelo; producción debe integrar TOTP/WebAuthn.
22. Cifrado preparado para secretos MFA; producción debe aplicar KMS/secret manager.
23. Modelo de backups y variables de almacenamiento.
24. Recuperación ante desastre documentada.
25. TechnicalLog separado de AuditEvent.
26. UserSession para control de sesiones.
27. Alertas.
28. RuleSet versionado por vigencia.

## Motor de reglas

Las reglas se almacenan como datos versionados:

- effectiveFrom
- effectiveTo
- weeklyHours
- dailyOrdinaryHours
- overtimeThresholdMin
- overtimeMultiplier
- lateToleranceMin
- maxDailyHours
- parameters JSON

El cálculo consulta la regla vigente para la fecha del evento. Esto permite introducir una nueva regla sin recompilar el sistema.

**Importante:** los valores jurídicos de ejemplo no deben considerarse una interpretación legal definitiva. Antes de producción deben validarse contra la normativa vigente y las condiciones particulares de la SOCAP.

## Instalación

Requisitos: Node.js 20+, Docker.

```bash
cp .env.example .env
docker compose up -d
npm install
npm run db:migrate
npm run db:seed
npm run dev
```

Abrir http://localhost:3000

Demo:
- rh@cooptime.local / Cambiar123!
- admin@cooptime.local / Cambiar123!
- auditor@cooptime.local / Cambiar123!

## Arquitectura

```text
Dispositivos
    ↓
Adapters por fabricante
    ↓
Attendance API
    ↓
Validación + motor de reglas
    ↓
PostgreSQL / Prisma
    ├── Attendance (original)
    ├── Incident
    ├── CorrectionRequest
    ├── Evidence
    ├── SignatureReceipt
    ├── Alert
    └── AuditEvent (append-only + hash chain)

Usuarios
    ↓
Next.js / React
    ↓
RBAC
    ↓
Dashboards / Expedientes / Exhibición / Reportes
```

## Producción

Antes de datos reales:
- HTTPS obligatorio
- MFA real TOTP/WebAuthn
- KMS/secret manager para secretos
- PostgreSQL gestionado y cifrado
- backups automáticos + pruebas de restauración
- réplica/DRP según RTO/RPO
- antivirus para evidencias
- object storage cifrado
- rate limiting/WAF
- auditoría de accesos
- segregación de funciones
- revisión de privacidad y aviso correspondiente
- pruebas de penetración
- monitoreo y alertas
- validación jurídica de reglas laborales y retención documental
- adaptadores certificados/probados para cada marca de reloj

## COOPTIME 1.0 Productivo — Fase 2

Esta versión amplía el Starter hacia una arquitectura institucional:
- Frontend operativo: CRUD de trabajadores, búsqueda/filtros, expedientes y bandejas de autorización.
- Motor laboral: cálculo diario y semanal, descansos, incidencias, retardos, permisos/vacaciones como catálogo de eventos, extraordinario y reglas por vigencia.
- Correcciones: el registro original no se elimina; una aprobación crea un `AttendanceCorrectionEffect` y una `CorrectionAction`.
- Evidencia: almacenamiento con SHA-256, vinculación al expediente y auditoría.
- Firma/acuse: `SignatureReceipt` con hash documental.
- Exhibición: expediente de solo lectura + exportación PDF/Excel.
- Integridad: verificación de cadena de `AuditEvent` mediante `/api/audit/verify`.

### Regla parametrizable
No codificar valores legales en el frontend. Use `RuleSet` con `version`, `effectiveFrom`, `effectiveTo` y `parameters`. Una nueva disposición debe crear una nueva versión con vigencia; los cálculos históricos conservan la versión aplicada.

### Producción
Antes de operar con datos reales: configurar TLS, gestor de secretos, MFA real (TOTP/WebAuthn), almacenamiento de evidencias tipo objeto con retención, KMS, backups cifrados, pruebas de restauración, monitoreo, WAF/rate limiting y revisión jurídica de los parámetros normativos.
