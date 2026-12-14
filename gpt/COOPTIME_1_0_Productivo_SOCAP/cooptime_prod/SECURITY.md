# Seguridad COOPTIME

## Separación
AuditEvent = evidencia de acciones sobre datos laborales.  
TechnicalLog = diagnóstico de software/integraciones.

Nunca mezclar ambos como si fueran equivalentes.

## Integridad
AuditEvent:
- append-only
- previousHash
- hash SHA-256
- actor
- fecha/hora
- entidad
- antes/después
- motivo

## Autorización
RBAC por rol. En producción agregar autorización por sucursal/área y reglas de segregación.

## MFA
El modelo contempla mfaEnabled y mfaSecretEnc. Implementar TOTP/WebAuthn antes de producción.

## Cifrado
No guardar claves en código. Usar secret manager/KMS. El cifrado de evidencias debe estar en storage.

## Sesiones
UserSession permite revocación y expiración. En producción debe registrarse IP/user-agent y aplicarse políticas de sesión.

## Evidencias
SHA-256 para integridad. Validar extensión/MIME real, tamaño, antivirus, almacenamiento privado y control de descargas.

## Dispositivos
Credencial individual, rotación, rate limiting y preferentemente mTLS o HMAC por dispositivo.
