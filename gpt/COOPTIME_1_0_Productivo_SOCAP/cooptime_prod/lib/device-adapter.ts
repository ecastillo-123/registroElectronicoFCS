export type DevicePunch = {
  deviceSerial:string; employeeNumber:string;
  type:"ENTRY"|"BREAK_START"|"BREAK_END"|"EXIT";
  occurredAt:string; externalId?:string; metadata?:Record<string,unknown>;
};

export interface DeviceAdapter {
  provider:string;
  normalize(payload:unknown):DevicePunch;
}

export class GenericHttpAdapter implements DeviceAdapter {
  provider="GENERIC_HTTP";
  normalize(payload:any):DevicePunch {
    return {
      deviceSerial:String(payload.deviceSerial),
      employeeNumber:String(payload.employeeNumber),
      type:payload.type,
      occurredAt:new Date(payload.occurredAt).toISOString(),
      externalId:payload.externalId,
      metadata:payload.metadata ?? {}
    };
  }
}

/**
 * Para cada fabricante:
 * 1) implementar DeviceAdapter;
 * 2) normalizar a DevicePunch;
 * 3) enviar al mismo servicio de persistencia.
 *
 * Esto evita acoplar COOPTIME a un proveedor.
 */
