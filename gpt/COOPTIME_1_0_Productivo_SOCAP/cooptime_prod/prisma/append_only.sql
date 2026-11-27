-- Ejecutar como usuario propietario/administrador de PostgreSQL.
-- Refuerza la inmutabilidad de la bitácora laboral.
REVOKE UPDATE, DELETE ON "AuditEvent" FROM PUBLIC;

CREATE OR REPLACE FUNCTION cooptime_prevent_audit_mutation()
RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'AuditEvent es append-only: UPDATE/DELETE no permitido';
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS audit_no_update_delete ON "AuditEvent";
CREATE TRIGGER audit_no_update_delete
BEFORE UPDATE OR DELETE ON "AuditEvent"
FOR EACH ROW EXECUTE FUNCTION cooptime_prevent_audit_mutation();
